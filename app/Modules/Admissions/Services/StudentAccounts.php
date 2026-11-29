<?php

namespace App\Modules\Admissions\Services;

use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Services\ClassPlacement;
use App\Modules\Admissions\Models\Student;
use App\Modules\Assignments\Models\ParentProfile;
use App\Modules\Assignments\Models\ParentStudent;
use App\Modules\Assignments\Services\ParentDirectory;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditRecorder;
use App\Modules\Core\Services\SchoolFeatures;
use App\Modules\Core\Services\TemporaryCredentials;
use App\Modules\Core\Services\UsernameRules;
use App\Modules\Core\TenantContext;
use App\Modules\Payments\Services\FeeInvoicingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentAccounts
{
    public function create(array $data, User $actor): array
    {
        abort_unless($actor->can('create_students'), 403);
        if (isset($data['class_id'])) {
            $data['class_arm_id'] = app(ClassPlacement::class)->resolve(
                SchoolClass::findOrFail((int) $data['class_id']),
                $data['class_arm_id'] ?? null,
            )->id;
        } else {
            ClassArm::findOrFail((int) $data['class_arm_id']);
        }
        $username = filled($data['username'] ?? null)
            ? app(UsernameRules::class)->validateAvailable($data['username'])
            : $this->availableUsername((string) $data['name']);
        $studentPassword = app(TemporaryCredentials::class)->generate();
        $parentPassword = ($data['parent_mode'] ?? 'none') === 'new'
            ? app(TemporaryCredentials::class)->generate() : null;
        $parentUsername = $parentPassword
            ? app(UsernameRules::class)->validateAvailable($data['parent_username']) : null;
        if ($parentUsername && $parentUsername === $username) {
            throw ValidationException::withMessages(['parent_username' => 'The parent and student need different usernames.']);
        }

        return DB::transaction(function () use ($data, $actor, $username, $studentPassword, $parentPassword, $parentUsername): array {
            $studentUser = $this->createUser($data['name'], $username, $data['email'] ?? null, $studentPassword, 'Student');
            $student = Student::create([
                'user_id' => $studentUser->id,
                'class_arm_id' => (int) $data['class_arm_id'],
                'status' => Student::STATUS_ACTIVE,
                'admission_date' => today(),
                'date_of_birth' => $data['date_of_birth'] ?? null,
            ]);

            if (app(SchoolFeatures::class)->usesRegistrationNumbers()) {
                if (($data['registration_mode'] ?? 'automatic') === 'typed') {
                    abort_unless($actor->can('manage_registration_numbers'), 403);
                    app(RegistrationNumbers::class)->change($student, (string) $data['registration_number'], $actor);
                } else {
                    app(RegistrationNumbers::class)->assignAutomatic($student, $actor);
                }
            }

            $parentUser = null;
            $parent = null;
            if (($data['parent_mode'] ?? 'none') === 'new') {
                $parentUser = $this->createUser($data['parent_name'], $parentUsername, $data['parent_email'] ?? null, $parentPassword, 'Parent');
                $parent = ParentProfile::create(['user_id' => $parentUser->id]);
                ParentStudent::create(['parent_id' => $parent->id, 'student_id' => $student->id]);
            } elseif (($data['parent_mode'] ?? 'none') === 'existing') {
                $parent = app(ParentDirectory::class)->activeParent((int) $data['parent_id']);
                ParentStudent::firstOrCreate(['parent_id' => $parent->id, 'student_id' => $student->id]);
            }
            if ($parent) {
                app(AuditRecorder::class)->record($actor, 'parent_child_linked', $parent, [
                    'student_id' => $student->id,
                ], 'Accounts');
            }

            app(FeeInvoicingService::class)->automaticallyInvoice($student, $actor);
            app(AuditRecorder::class)->record($actor, 'student_account_created', $student, [
                'parent_created' => (bool) $parentUser,
                'parent_linked' => ($data['parent_mode'] ?? 'none') !== 'none',
            ]);

            return [
                'student' => $student->refresh(),
                'student_user' => $studentUser,
                'student_password' => $studentPassword,
                'parent_user' => $parentUser,
                'parent_password' => $parentPassword,
            ];
        });
    }

    public function update(Student $student, array $data, User $actor): Student
    {
        abort_unless($actor->can('manage_student_accounts'), 403);
        $username = app(UsernameRules::class)->validateAvailable($data['username'], $student->user_id);
        $email = filled($data['email'] ?? null) ? strtolower(trim($data['email'])) : null;
        if ($email && User::whereRaw('LOWER(email) = ?', [$email])->whereKeyNot($student->user_id)->exists()) {
            throw ValidationException::withMessages(['email' => 'That email is already in use.']);
        }

        DB::transaction(function () use ($student, $data, $actor, $username, $email): void {
            $user = $student->user()->lockForUpdate()->firstOrFail();
            $before = $user->only(['name', 'username', 'email']) + ['class_arm_id' => $student->class_arm_id];
            $user->forceFill([
                'name' => trim($data['name']),
                'username' => $username,
                'email' => $email,
                'email_verified_at' => $email ? now() : null,
            ])->save();
            if (isset($data['class_arm_id'])) {
                $student->update(['class_arm_id' => (int) $data['class_arm_id']]);
            }
            app(AuditRecorder::class)->record($actor, 'student_identity_changed', $student, [
                'before' => $before,
                'after' => $user->only(['name', 'username', 'email']) + ['class_arm_id' => $student->class_arm_id],
            ]);
        });

        return $student->refresh();
    }

    public function resetStudent(Student $student, User $actor): array
    {
        abort_unless($actor->can('manage_student_accounts'), 403);

        return app(TemporaryCredentials::class)->reset($student->user, $actor, 'student_password_reset');
    }

    public function resetParent(ParentProfile $parent, User $actor): array
    {
        abort_unless($actor->can('manage_student_accounts'), 403);

        return app(TemporaryCredentials::class)->reset($parent->user, $actor, 'parent_password_reset');
    }

    private function createUser(string $name, string $username, ?string $email, string $password, string $roleName): User
    {
        $user = new User;
        $user->fill([
            'name' => trim($name),
            'username' => $username,
            'email' => filled($email) ? strtolower(trim($email)) : null,
            'must_change_password' => true,
            'status' => 'active',
        ]);
        $user->setRawAttributes(array_merge($user->getAttributes(), [
            'password' => app(TemporaryCredentials::class)->hash($password),
            'email_verified_at' => filled($email) ? now() : null,
        ]));
        $user->save();
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user->roles()->syncWithoutDetaching([$role->id => ['school_id' => app(TenantContext::class)->id()]]);

        return $user;
    }

    private function availableUsername(string $name): string
    {
        $rules = app(UsernameRules::class);
        $base = str($name)->lower()->replaceMatches('/[^a-z0-9]+/', '.')->trim('.')->limit(30, '')->toString();
        $base = strlen($base) >= 3 ? $base : 'student';
        if (! $rules->isTaken($base)) {
            return $rules->validateAvailable($base);
        }

        return $rules->validateAvailable((string) $rules->suggestions($base, 1)->first());
    }
}
