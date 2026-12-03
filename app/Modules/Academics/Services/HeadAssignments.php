<?php

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Models\Section;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditRecorder;
use App\Modules\Core\Services\SessionRevoker;
use App\Modules\Core\TenantContext;
use App\Modules\Notifications\Services\InAppNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class HeadAssignments
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionRevoker $sessions,
    ) {}

    public function setSectionHead(Section $section, ?User $head, User $actor, bool $confirmReplacement = false): Section
    {
        Gate::forUser($actor)->authorize('view_all_sections');
        if ($head && ((int) $head->school_id !== (int) $section->school_id || $head->status !== User::STATUS_ACTIVE)) {
            throw ValidationException::withMessages(['head_user_id' => 'Choose an active staff account from this school.']);
        }

        $current = $section->heads()->orderBy('users.name')->first();
        if ($current && (! $head || ! $current->is($head)) && ! $confirmReplacement) {
            $replacement = $head?->name ?? 'no Head';
            throw ValidationException::withMessages([
                'confirm_replace_head' => "{$current->name} is currently Head of {$section->name}. Confirm replacing them with {$replacement}.",
            ]);
        }

        $changes = DB::transaction(function () use ($section, $head, $actor): array {
            $before = $section->heads()->get();
            $newIds = $head ? [$head->id] : [];
            $removed = collect();

            if ($head) {
                foreach ($head->headSections()->whereKeyNot($section->id)->get() as $otherSection) {
                    $this->setScope($head, $otherSection, false, $actor);
                }
            }

            foreach ($before->reject(fn (User $user): bool => in_array($user->id, $newIds, true)) as $previous) {
                $this->setScope($previous, $section, false, $actor);
                $removed->push($previous);
            }
            if ($head && ! $before->contains(fn (User $user): bool => $user->is($head))) {
                $this->setScope($head, $section, true, $actor);
            }

            if ($removed->isNotEmpty() && $head) {
                $this->audit->record($actor, 'section_head_replaced', $section, [
                    'previous_head_user_ids' => $removed->pluck('id')->all(),
                    'new_head_user_id' => $head->id,
                ], 'Academics', $removed->pluck('name')->join(', ').' replaced by '.$head->name.' as Head of '.$section->name.'.');
            }

            return [
                'section' => $section->refresh()->load('heads'),
                'removed' => $removed,
                'assigned' => $head && ! $before->contains(fn (User $user): bool => $user->is($head)) ? $head : null,
            ];
        });

        foreach ($changes['removed'] as $removed) {
            app(InAppNotifications::class)->send(
                [$removed->id],
                'Head assignment changed',
                'You are no longer Head of '.$section->name.'.',
                '/dashboard',
            );
        }
        if ($changes['assigned']) {
            app(InAppNotifications::class)->send(
                [$changes['assigned']->id],
                'Head assignment changed',
                'You are now Head of '.$section->name.'.',
                '/dashboard',
            );
        }

        return $changes['section'];
    }

    public function syncUser(User $user, int|string|null $sectionId, User $actor, bool $confirmReplacement = false): User
    {
        Gate::forUser($actor)->authorize('view_all_sections');
        $sectionId = filled($sectionId) ? (int) $sectionId : null;
        if ($sectionId !== null && ! Section::whereKey($sectionId)->exists()) {
            throw ValidationException::withMessages(['head_section_id' => 'Choose one Head Section from this school.']);
        }

        if ($sectionId === null) {
            foreach ($user->headSections()->get() as $section) {
                $this->setSectionHead($section, null, $actor, true);
            }
        } else {
            $this->setSectionHead(Section::findOrFail($sectionId), $user, $actor, $confirmReplacement);
        }

        return $user->refresh()->load(['roles', 'sections', 'headSections']);
    }

    private function setScope(User $user, Section $section, bool $assigned, User $actor): void
    {
        $role = Role::where('name', 'Head')->firstOrFail();
        $existing = DB::table('section_user')
            ->where('school_id', app(TenantContext::class)->id())
            ->where('section_id', $section->id)
            ->where('user_id', $user->id);

        if ($assigned) {
            if ($existing->exists()) {
                $existing->update(['is_head' => true, 'updated_at' => now()]);
            } else {
                DB::table('section_user')->insert([
                    'school_id' => app(TenantContext::class)->id(),
                    'section_id' => $section->id,
                    'user_id' => $user->id,
                    'is_head' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $user->roles()->syncWithoutDetaching([$role->id => ['school_id' => $user->school_id]]);
            $action = 'section_head_assigned';
            $description = $user->name.' was assigned as Head of '.$section->name.'.';
        } else {
            $existing->update(['is_head' => false, 'updated_at' => now()]);
            $remaining = DB::table('section_user')->where('school_id', $user->school_id)
                ->where('user_id', $user->id)->where('is_head', true)->exists();
            if (! $remaining) {
                $user->roles()->detach($role->id);
            }
            $action = 'section_head_removed';
            $description = $user->name.' was removed as Head of '.$section->name.'.';
        }

        $this->audit->record($actor, $action, $section, [
            'head_user_id' => $user->id,
            'head_role_present' => $assigned || $user->roles()->whereKey($role->id)->exists(),
        ], 'Academics', $description);
        $this->sessions->all($user);
    }
}
