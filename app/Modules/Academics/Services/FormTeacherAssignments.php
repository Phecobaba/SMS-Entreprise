<?php

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Models\ClassArm;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditRecorder;
use App\Modules\Notifications\Services\InAppNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class FormTeacherAssignments
{
    public function dashboardArms(User $actor)
    {
        return ClassArm::with(['schoolClass.level.section', 'schoolClass.classSubjects'])
            ->where('form_teacher_user_id', $actor->id)->orderBy('id')->get();
    }

    public function assign(int $armId, int $userId, User $actor): ClassArm
    {
        Gate::forUser($actor)->authorize('manage_attendance');
        app(SectionAccess::class)->assertClassArm($actor, $armId);

        return DB::transaction(function () use ($armId, $userId, $actor): ClassArm {
            $arm = ClassArm::with('schoolClass')->lockForUpdate()->findOrFail($armId);
            $user = User::find($userId);
            $section = app(SectionAccess::class)->sectionForArm($arm->id);
            $allowOtherTeacher = $actor->can('view_all_sections');
            if (! $user || ! $section || ! app(SectionTeacherDirectory::class)->isEligible($user, $section->id, SectionTeacherDirectory::FORM_PERMISSION, $allowOtherTeacher)) {
                throw ValidationException::withMessages(['user_id' => 'Choose an active staff member allowed for this section.']);
            }

            $previousTeacherId = $arm->form_teacher_user_id;
            if ((int) $previousTeacherId === (int) $user->id) {
                return $arm;
            }

            $arm->update(['form_teacher_user_id' => $user->id]);
            $action = $previousTeacherId ? 'class_manager_changed' : 'class_manager_assigned';
            app(AuditRecorder::class)->record($actor, $action, $arm, [
                'class_arm_id' => $arm->id,
                'previous_class_manager_user_id' => $previousTeacherId,
                'class_manager_user_id' => $user->id,
            ], 'Academics', $previousTeacherId ? 'Changed the Class manager.' : 'Assigned the Class manager.');

            $label = app(TeacherFacingLabel::class)->arm($arm->schoolClass?->name, $arm->name);
            $url = route('academics.class-managers.index', [], false);
            app(InAppNotifications::class)->send([$user->id], 'Class manager assignment', "You are now the Class manager for {$label}.", $url);
            if ($previousTeacherId) {
                app(InAppNotifications::class)->send([(int) $previousTeacherId], 'Class manager assignment changed', "You are no longer the Class manager for {$label}.", $url);
            }

            return $arm->refresh()->load(['schoolClass', 'formTeacher']);
        });
    }

    public function unassign(int $armId, User $actor): ClassArm
    {
        Gate::forUser($actor)->authorize('manage_attendance');
        app(SectionAccess::class)->assertClassArm($actor, $armId);

        return DB::transaction(function () use ($armId, $actor): ClassArm {
            $arm = ClassArm::with('schoolClass')->lockForUpdate()->findOrFail($armId);
            $previousTeacherId = $arm->form_teacher_user_id;
            if (! $previousTeacherId) {
                return $arm;
            }

            $arm->update(['form_teacher_user_id' => null]);
            app(AuditRecorder::class)->record($actor, 'class_manager_unassigned', $arm, [
                'class_arm_id' => $arm->id,
                'previous_class_manager_user_id' => $previousTeacherId,
                'class_manager_user_id' => null,
            ], 'Academics', 'Unassigned the Class manager.');

            $label = app(TeacherFacingLabel::class)->arm($arm->schoolClass?->name, $arm->name);
            app(InAppNotifications::class)->send(
                [(int) $previousTeacherId],
                'Class manager assignment changed',
                "You are no longer the Class manager for {$label}.",
                route('academics.class-managers.index', [], false),
            );

            return $arm->refresh()->load(['schoolClass', 'formTeacher']);
        });
    }

    public function assertMayMark(ClassArm $arm, User $actor): void
    {
        Gate::forUser($actor)->authorize('mark_attendance');
        if ($arm->form_teacher_user_id === $actor->id) {
            return;
        }
        if (Gate::forUser($actor)->allows('manage_attendance')) {
            app(SectionAccess::class)->assertClassArm($actor, $arm->id);
        } else {
            throw ValidationException::withMessages(['class_arm_id' => 'You are not this class arm’s Class manager.']);
        }
    }

    public function isFormTeacher(int $armId, User $actor): bool
    {
        return ClassArm::whereKey($armId)->where('form_teacher_user_id', $actor->id)->exists();
    }

    public function armsFor(User $actor)
    {
        $query = ClassArm::with(['schoolClass.level.section', 'formTeacher']);
        if (Gate::forUser($actor)->allows('manage_attendance')) {
            app(SectionAccess::class)->scopeArms($query, $actor);
        } else {
            $query->where('form_teacher_user_id', $actor->id);
        }

        return $query->orderBy('id')->paginate(20);
    }
}
