<?php

namespace App\Modules\Core\Services;

use App\Modules\Academics\Models\Section;
use App\Modules\Academics\Services\HeadAssignments;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Notifications\Services\InAppNotifications;
use App\Modules\StaffHR\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class StaffCredentials
{
    private const TEMPORARY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';

    public function create(array $data, User $actor): array
    {
        $role = Role::findOrFail((int) $data['role_id']);
        app(RoleAuthority::class)->assertMayAssign($actor, $role);
        $username = app(UsernameRules::class)->validateAvailable((string) $data['username']);
        $headSectionId = $role->name === 'Head' ? $this->validatedHeadSection($data['head_section_id'] ?? null) : null;
        $sectionIds = $role->name === 'Head' ? [] : $this->validatedSections($role, $data['section_ids'] ?? []);
        $temporaryPassword = $this->temporaryPassword();

        $user = DB::transaction(function () use ($data, $role, $username, $sectionIds, $headSectionId, $temporaryPassword, $actor): User {
            $user = new User;
            $user->fill([
                'name' => trim((string) $data['name']),
                'username' => $username,
                'email' => filled($data['email'] ?? null) ? strtolower(trim((string) $data['email'])) : null,
                'must_change_password' => true,
                'status' => 'active',
            ]);
            $user->setRawAttributes(array_merge($user->getAttributes(), [
                'password' => Hash::make($temporaryPassword, ['rounds' => config('accounts.temporary_bcrypt_rounds')]),
                'email_verified_at' => filled($data['email'] ?? null) ? now() : null,
            ]));
            $user->save();
            if ($role->name === 'Head') {
                app(HeadAssignments::class)->syncUser(
                    $user,
                    $headSectionId,
                    $actor,
                    (bool) ($data['confirm_replace_head'] ?? false),
                );
            } else {
                $user->roles()->syncWithPivotValues([$role->id], ['school_id' => $user->school_id]);
                $user->sections()->syncWithPivotValues($sectionIds, ['school_id' => $user->school_id]);
            }
            app(AuditRecorder::class)->record($actor, 'staff_account_created', $user, [
                'role' => $role->name,
                'section_ids' => $role->name === 'Head' ? [$headSectionId] : $sectionIds,
            ]);

            return $user;
        });

        if ($role->name === 'School Admin') {
            $this->notifyOtherAdmins($actor, $user, 'Admin account created', $actor->name.' created an Admin account for '.$user->name.'.');
        }

        return ['user' => $user->load(['roles', 'sections']), 'temporary_password' => $temporaryPassword];
    }

    /**
     * Create one account and its employment record for the checked staff workbook.
     *
     * @return array{user: User, temporary_password: string}
     */
    public function createImported(array $data, User $actor): array
    {
        abort_unless($actor->can('create_staff'), 403);
        $roleNames = array_values(array_unique($data['roles']));
        $roles = Role::whereIn('name', $roleNames)->get();
        if ($roles->count() !== count($roleNames)) {
            throw ValidationException::withMessages(['roles' => 'Choose only Teacher, Head or Bursar.']);
        }
        foreach ($roles as $role) {
            app(RoleAuthority::class)->assertMayAssign($actor, $role);
        }
        $username = app(UsernameRules::class)->validateAvailable($data['username']);
        $sectionIds = array_values(array_unique(array_map('intval', $data['section_ids'])));
        if (Section::whereIn('id', $sectionIds)->count() !== count($sectionIds)) {
            throw ValidationException::withMessages(['sections' => 'Choose Sections from this school only.']);
        }
        $headSectionId = $data['head_section_id'] ? (int) $data['head_section_id'] : null;
        if ($headSectionId && ! in_array($headSectionId, $sectionIds, true)) {
            throw ValidationException::withMessages(['head_section' => 'The Head Section must also be a work Section.']);
        }
        $temporaryPassword = $this->temporaryPassword();

        $user = DB::transaction(function () use ($data, $roles, $username, $sectionIds, $headSectionId, $temporaryPassword, $actor): User {
            $user = new User;
            $user->fill([
                'name' => trim($data['name']),
                'username' => $username,
                'email' => $data['email'],
                'must_change_password' => true,
                'status' => User::STATUS_ACTIVE,
            ]);
            $user->setRawAttributes(array_merge($user->getAttributes(), [
                'password' => Hash::make($temporaryPassword, ['rounds' => config('accounts.temporary_bcrypt_rounds')]),
                'email_verified_at' => null,
            ]));
            $user->save();

            $ordinaryRoleIds = $roles->where('name', '!=', 'Head')->pluck('id')->all();
            if ($ordinaryRoleIds !== []) {
                $user->roles()->syncWithPivotValues($ordinaryRoleIds, ['school_id' => $user->school_id]);
            }
            $user->sections()->syncWithPivotValues($sectionIds, ['school_id' => $user->school_id, 'is_head' => false]);
            if ($headSectionId !== null) {
                app(HeadAssignments::class)->syncUser($user, $headSectionId, $actor, false);
            }
            Staff::create([
                'user_id' => $user->id,
                'role_title' => $data['role_title'],
                'employment_date' => $data['employment_date'],
                'contract_type' => $data['contract_type'],
                'status' => 'Active',
            ]);
            app(AuditRecorder::class)->record($actor, 'staff_account_created', $user, [
                'roles' => $roles->pluck('name')->sort()->values()->all(),
                'section_ids' => $sectionIds,
                'head_section_id' => $headSectionId,
                'source' => 'staff_import',
            ]);

            return $user;
        });

        return ['user' => $user->load(['roles', 'sections', 'headSections']), 'temporary_password' => $temporaryPassword];
    }

    public function reset(User $target, User $actor): array
    {
        if ($target->is($actor)) {
            throw ValidationException::withMessages(['account' => 'Use your Account page to change your own password.']);
        }
        app(RoleAuthority::class)->assertMayManage($actor, $target);
        $temporaryPassword = $this->temporaryPassword();

        DB::transaction(function () use ($target, $actor, $temporaryPassword): void {
            $target->setRawAttributes(array_merge($target->getAttributes(), [
                'password' => Hash::make($temporaryPassword, ['rounds' => config('accounts.temporary_bcrypt_rounds')]),
                'must_change_password' => true,
            ]));
            $target->save();
            app(SessionRevoker::class)->all($target);
            app(AuditRecorder::class)->record($actor, 'staff_password_reset', $target);
        });

        if (app(RoleAuthority::class)->primaryRole($target)?->name === 'School Admin') {
            $this->notifyOtherAdmins($actor, $target, 'Admin password reset', $actor->name.' reset the password for '.$target->name.'.');
        }

        return ['user' => $target->load(['roles', 'sections']), 'temporary_password' => $temporaryPassword];
    }

    public function changeAccess(
        User $target,
        Role $role,
        array $sectionIds,
        int|string|null $headSectionId,
        bool $confirmReplacement,
        User $actor,
    ): User {
        if ($target->is($actor)) {
            throw ValidationException::withMessages(['account' => 'Use your Account page for your own account.']);
        }
        app(RoleAuthority::class)->assertMayManage($actor, $target);
        app(RoleAuthority::class)->assertMayAssign($actor, $role, "You can't give a role above your own.");
        if ($role->name !== 'Head') {
            app(LastActiveAdminGuard::class)->assertCanLoseAdminRole($target, $role->name);
        }
        $selectedHeadSectionId = $role->name === 'Head' ? $this->validatedHeadSection($headSectionId) : null;
        $sectionIds = $role->name === 'Head' ? [] : $this->validatedSections($role, $sectionIds);

        return DB::transaction(function () use ($target, $role, $sectionIds, $selectedHeadSectionId, $confirmReplacement, $actor): User {
            $beforeBase = app(RoleAuthority::class)->primaryBaseRole($target);
            if ($role->name === 'Head') {
                app(HeadAssignments::class)->syncUser($target, $selectedHeadSectionId, $actor, $confirmReplacement);
            } else {
                if ($beforeBase && ! $beforeBase->is($role)) {
                    $target->roles()->detach($beforeBase->id);
                }
                $target->roles()->syncWithoutDetaching([$role->id => ['school_id' => $target->school_id]]);
                app(HeadAssignments::class)->syncUser($target, null, $actor, true);
                $target->sections()->syncWithPivotValues($sectionIds, ['school_id' => $target->school_id]);
            }
            $effectiveHeadIds = $target->headSections()->pluck('sections.id')->all();
            app(AuditRecorder::class)->record($actor, 'staff_access_changed', $target, [
                'before_role' => $beforeBase?->name,
                'after_role' => $role->name,
                'work_section_ids' => $target->sections()->pluck('sections.id')->all(),
                'head_section_ids' => array_values(array_map('intval', $effectiveHeadIds)),
            ]);
            if (! $beforeBase?->is($role)) {
                app(SessionRevoker::class)->all($target);
            }

            return $target->load(['roles.permissions', 'sections', 'headSections']);
        });
    }

    private function validatedSections(Role $role, array $sectionIds): array
    {
        $sectionIds = array_values(array_unique(array_map('intval', $sectionIds)));
        $count = Section::whereIn('id', $sectionIds)->count();
        if ($count !== count($sectionIds)) {
            throw ValidationException::withMessages(['section_ids' => 'Choose Sections from this school only.']);
        }
        if ($role->name === 'Teacher' && count($sectionIds) < 1) {
            throw ValidationException::withMessages(['section_ids' => 'A Teacher must have at least one Section.']);
        }
        if (in_array($role->name, ['School Admin', 'Bursar'], true) && $sectionIds !== []) {
            throw ValidationException::withMessages(['section_ids' => 'Admin and Bursar accounts do not have a Section assignment.']);
        }

        return $sectionIds;
    }

    private function validatedHeadSection(mixed $sectionId): int
    {
        if (! filled($sectionId) || ! Section::whereKey((int) $sectionId)->exists()) {
            throw ValidationException::withMessages(['head_section_id' => 'Choose exactly one Section for this Head.']);
        }

        return (int) $sectionId;
    }

    private function temporaryPassword(): string
    {
        $value = '';
        for ($index = 0; $index < 12; $index++) {
            $value .= self::TEMPORARY_ALPHABET[random_int(0, strlen(self::TEMPORARY_ALPHABET) - 1)];
        }

        return $value;
    }

    private function notifyOtherAdmins(User $actor, User $subject, string $title, string $body): void
    {
        $adminIds = User::where('id', '!=', $actor->id)
            ->whereHas('roles', fn ($query) => $query->where('roles.name', 'School Admin'))
            ->pluck('id')->all();
        app(InAppNotifications::class)->send($adminIds, $title, $body, '/staff/access/'.$subject->id);
    }
}
