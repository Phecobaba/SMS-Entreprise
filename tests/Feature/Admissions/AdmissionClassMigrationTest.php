<?php

namespace Tests\Feature\Admissions;

use App\Modules\Academics\Models\AcademicLevel;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Section;
use App\Modules\Admissions\Models\Application;
use App\Modules\CBT\Models\Exam;
use App\Modules\CBT\Models\ExamType;
use App\Modules\Core\Models\School;
use App\Modules\Core\Models\User;
use App\Modules\Core\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AdmissionClassMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_application_remains_readable_and_level_exam_links_expand_to_every_class(): void
    {
        $school = School::create(['name' => 'Oakfield']);
        config()->set('tenancy.default_school_id', $school->id);
        app(TenantContext::class)->set($school->id);
        $section = Section::create(['name' => 'Secondary', 'head_title' => 'Principal']);
        $level = AcademicLevel::create(['section_id' => $section->id, 'name' => 'Junior Secondary']);
        $first = SchoolClass::create(['academic_level_id' => $level->id, 'name' => 'JSS 1']);
        $second = SchoolClass::create(['academic_level_id' => $level->id, 'name' => 'JSS 2']);
        $creator = User::create(['name' => 'Admin', 'username' => 'admin', 'password' => 'password']);
        $type = ExamType::create(['name' => 'Entrance', 'feeds_results' => false, 'active' => true]);
        $exam = Exam::create([
            'exam_type_id' => $type->id, 'created_by' => $creator->id, 'title' => 'Legacy entrance',
            'duration' => 30, 'status' => 'Draft', 'pass_mark' => 50, 'result_release_type' => 'Immediate',
        ]);
        $exam->levels()->attach($level, ['school_id' => $school->id]);

        $migration = require app_path('Modules/Admissions/Database/Migrations/2026_11_21_000100_use_classes_for_admissions.php');
        $migration->backfillExamClasses();
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $exam->admissionClasses()->pluck('classes.id')->all());

        $application = Application::create([
            'public_reference' => 'APP-LEGACY', 'child_first_name' => 'Legacy', 'child_surname' => 'Pupil',
            'date_of_birth' => '2017-05-10', 'gender' => 'Female', 'applied_level_id' => $level->id,
            'guardian_name' => 'Parent', 'guardian_relationship' => 'Mother', 'guardian_phone' => '08000000000',
            'guardian_email' => 'legacy@example.test', 'guardian_address' => 'Lagos', 'username' => 'legacy.pupil',
            'status' => 'Registered', 'fee_amount_kobo' => 0, 'currency' => 'NGN',
            'access_token_hash' => hash('sha256', 'legacy'), 'consented_at' => now(), 'consent_version' => 'test',
            'expires_at' => now()->addDays(7), 'registered_at' => now(),
        ]);
        $url = URL::temporarySignedRoute('applications.status.signed', now()->addHour(), ['application' => $application->public_reference]);
        $this->get($url)->assertOk()->assertSee('Junior Secondary');
        $this->assertNull($application->fresh()->class_id);
    }
}
