<?php

namespace Tests\Feature\Results;

use App\Modules\Academics\Models\AcademicLevel;
use App\Modules\Academics\Models\AcademicSession;
use App\Modules\Academics\Models\AcademicTerm;
use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\ClassSubject;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Section;
use App\Modules\Academics\Models\Subject;
use App\Modules\Academics\Models\TeacherSubjectAssignment;
use App\Modules\Academics\Services\ClassPlacement;
use App\Modules\Academics\Services\TeacherFacingLabel;
use App\Modules\Admissions\Models\Student;
use App\Modules\Core\Models\Permission;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\School;
use App\Modules\Core\Models\SchoolSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\TenantContext;
use App\Modules\Results\Models\Result;
use App\Modules\Results\Models\ResultTemplate;
use App\Modules\Results\Services\ResultConfiguration;
use App\Modules\Results\Services\ResultEntryMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ResultEntryModesTest extends TestCase
{
    use RefreshDatabase;

    public function test_entry_mode_defaults_is_scoped_audited_and_locks_after_current_term_result(): void
    {
        $f = $this->fixture();
        $this->assertSame(ResultEntryMode::SUBJECT_TEACHERS, $f['section']->fresh()->result_entry_mode);

        $this->actingAs($f['other'])->put(route('results.entry-mode.update', $f['section']), [
            'result_entry_mode' => ResultEntryMode::CLASS_MANAGERS,
        ])->assertForbidden();
        $this->actingAs($f['head'])->put(route('results.entry-mode.update', $f['otherSection']), [
            'result_entry_mode' => ResultEntryMode::CLASS_MANAGERS,
        ])->assertForbidden();
        $this->actingAs($f['head'])->put(route('results.entry-mode.update', $f['section']), [
            'result_entry_mode' => ResultEntryMode::CLASS_MANAGERS,
        ])->assertRedirect();
        app(TenantContext::class)->set($f['school']->id);
        $this->assertSame(ResultEntryMode::CLASS_MANAGERS, $f['section']->fresh()->result_entry_mode);
        $this->assertDatabaseHas('audit_logs', ['action' => 'result_entry_mode_changed', 'user_id' => $f['head']->id]);

        Result::create($this->resultAttributes($f, $f['student'], 'Draft'));
        $this->actingAs($f['admin'])->put(route('results.entry-mode.update', $f['section']), [
            'result_entry_mode' => ResultEntryMode::SUBJECT_TEACHERS,
        ])->assertSessionHasErrors('result_entry_mode');
        app(TenantContext::class)->set($f['school']->id);
        $this->assertSame(ResultEntryMode::CLASS_MANAGERS, $f['section']->fresh()->result_entry_mode);
    }

    public function test_class_manager_grid_is_exact_arm_scoped_and_preserves_blank_and_zero(): void
    {
        $f = $this->fixture();
        $f['section']->update(['result_entry_mode' => ResultEntryMode::CLASS_MANAGERS]);

        $this->actingAs($f['manager'])->get(route('results.class-manager.grid', [$f['arm'], $f['subject']]))
            ->assertOk()->assertSee('Blank')->assertSee('0');
        $this->actingAs($f['other'])->get(route('results.class-manager.grid', [$f['arm'], $f['subject']]))->assertForbidden();
        $this->actingAs($f['subjectTeacher'])->get(route('results.teacher.pair', [$f['class'], $f['subject']]))->assertForbidden();
        $this->actingAs($f['manager'])->post(route('results.class-manager.grid.draft', [$f['otherArm'], $f['subject']]), [
            'scores' => [$f['otherStudent']->id => [$f['component']->id => 20]],
        ])->assertForbidden();

        $this->actingAs($f['manager'])->post(route('results.class-manager.grid.draft', [$f['arm'], $f['subject']]), [
            'scores' => [$f['student']->id => [$f['component']->id => 0, $f['secondComponent']->id => '']],
        ])->assertRedirect();
        app(TenantContext::class)->set($f['school']->id);
        $result = Result::where('student_id', $f['student']->id)->firstOrFail();
        $this->assertDatabaseHas('result_items', ['result_id' => $result->id, 'assessment_component_id' => $f['component']->id, 'score' => 0]);
        $this->assertDatabaseMissing('result_items', ['result_id' => $result->id, 'assessment_component_id' => $f['secondComponent']->id]);

        foreach ([-1, 50.5, 'wrong', 10.25] as $bad) {
            $this->post(route('results.class-manager.grid.draft', [$f['arm'], $f['subject']]), [
                'scores' => [$f['student']->id => [$f['component']->id => $bad]],
            ])->assertSessionHasErrors();
        }
    }

    public function test_pupil_submit_warns_for_blanks_and_review_changes_only_submitted_rows(): void
    {
        $f = $this->fixture();
        $studentName = $f['student']->user->name;
        $f['section']->update(['result_entry_mode' => ResultEntryMode::CLASS_MANAGERS]);
        $this->actingAs($f['manager'])->post(route('results.class-manager.grid.draft', [$f['arm'], $f['subject']]), [
            'scores' => [$f['student']->id => [$f['component']->id => 30, $f['secondComponent']->id => '']],
        ])->assertRedirect();

        $this->post(route('results.class-manager.pupil.submit', [$f['arm'], $f['student']]))
            ->assertSessionHasErrors('blank_confirmation');
        $this->post(route('results.class-manager.pupil.submit', [$f['arm'], $f['student']]), ['confirm_blanks' => 1])
            ->assertRedirect();
        $this->assertDatabaseHas('results', ['student_id' => $f['student']->id, 'status' => 'Submitted']);

        $this->actingAs($f['head'])->get(route('results.review.pupils'))->assertOk()->assertSee($studentName);
        $this->post(route('results.review.pupil.return', $f['student']), ['rejection_reason' => 'Correct the missing component.'])
            ->assertRedirect();
        $this->assertDatabaseHas('results', ['student_id' => $f['student']->id, 'status' => 'Rejected', 'rejection_reason' => 'Correct the missing component.']);
        $this->assertDatabaseHas('notifications', ['user_id' => $f['manager']->id, 'title' => 'Result returned for correction']);
    }

    public function test_class_manager_can_use_an_armless_class_as_one_group(): void
    {
        $f = $this->fixture();
        $f['section']->update(['result_entry_mode' => ResultEntryMode::CLASS_MANAGERS]);
        $class = SchoolClass::create([
            'academic_level_id' => $f['class']->academic_level_id,
            'name' => 'Primary 3',
        ]);
        ClassSubject::create(['class_id' => $class->id, 'subject_id' => $f['subject']->id]);
        $group = app(ClassPlacement::class)->wholeClassGroup($class);
        $group->update(['form_teacher_user_id' => $f['manager']->id]);
        $student = $this->student('Pupil Without Arm', 'no-arm-r1@example.test', $group);
        $studentName = $student->user->name;

        $this->assertTrue($group->is_whole_class);
        $this->assertTrue($class->arms()->doesntExist());
        $this->assertSame('Primary 3', app(TeacherFacingLabel::class)->arm($class->name, $group->name));
        $this->actingAs($f['manager'])->get(route('results.class-manager.grid', [$group, $f['subject']]))
            ->assertOk()->assertSee($studentName)->assertSee('Primary 3')->assertDontSee(ClassPlacement::WHOLE_CLASS_NAME);
        $this->get(route('results.teacher.class', $group))->assertOk()->assertSee($studentName);
        $download = $this->get(route('results.class-manager.excel.template', $group))->assertOk()->getContent();
        $path = tempnam(sys_get_temp_dir(), 'armless-result-xlsx-');
        file_put_contents($path, $download);
        $book = IOFactory::load($path);
        $this->assertSame('Primary 3', $book->getSheet(0)->getCell('E7')->getValue());
        $book->disconnectWorksheets();
        unlink($path);
        $this->actingAs($f['other'])->get(route('results.class-manager.grid', [$group, $f['subject']]))->assertForbidden();
        app(TenantContext::class)->set($f['school']->id);
    }

    public function test_class_manager_excel_round_trip_uses_formulas_styles_and_hidden_ids(): void
    {
        $f = $this->fixture();
        $f['section']->update(['result_entry_mode' => ResultEntryMode::CLASS_MANAGERS]);
        Storage::fake('public');
        Storage::disk('public')->put('school-logos/test.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        SchoolSetting::create([
            'logo_path' => 'school-logos/test.png', 'address' => '1 Oakfield Road',
            'contact_email' => 'office@example.test', 'contact_phone' => '0800 000 0000',
        ]);

        $download = $this->actingAs($f['manager'])
            ->get(route('results.class-manager.excel.template', $f['arm']))
            ->assertOk()
            ->getContent();
        $this->actingAs($f['other'])->get(route('results.class-manager.excel.template', $f['arm']))->assertForbidden();

        $path = tempnam(sys_get_temp_dir(), 'class-result-xlsx-');
        file_put_contents($path, $download);
        $book = IOFactory::load($path);
        $sheet = $book->getSheet(0);
        $this->assertCount(1, $sheet->getDrawingCollection());
        $this->assertSame('Oakfield', $sheet->getCell('B1')->getValue());
        $this->assertSame('1 Oakfield Road', $sheet->getCell('B2')->getValue());
        $this->assertSame('office@example.test · 0800 000 0000', $sheet->getCell('B3')->getValue());
        $this->assertSame('=IF(COUNT(B11:C11)=0,"",SUM(B11:C11))', $sheet->getCell('D11')->getValue());
        $this->assertSame('=IF(COUNT(E11,E12)=0,"",ROUND(AVERAGE(E11,E12),1))', $sheet->getCell('E14')->getValue());
        $this->assertStringContainsString('ROUND(E14,0)', $sheet->getCell('F15')->getValue());
        $this->assertSame('A11', $sheet->getFreezePane());
        $this->assertSame('FFA5A5A5', $sheet->getStyle('A10')->getFill()->getStartColor()->getARGB());
        $this->assertSame('FF92D050', $sheet->getStyle('A15')->getFill()->getStartColor()->getARGB());
        $this->assertSame(
            Worksheet::SHEETSTATE_VERYHIDDEN,
            $book->getSheetByName('_oakfield_identity')->getSheetState(),
        );
        $sheet->setCellValue('B11', 0);
        $sheet->setCellValue('C11', 40);
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
        $contents = file_get_contents($path);
        unlink($path);

        $preview = $this->actingAs($f['manager'])->post(route('results.class-manager.excel.preview', $f['arm']), [
            'file' => UploadedFile::fake()->createWithContent('class-sheet.xlsx', $contents),
        ])->assertOk()->viewData('uploadPreview');
        $this->assertSame(0, $preview['error_count']);
        $this->assertSame(2, $preview['scores_to_save']);
        $this->post(route('results.class-manager.excel.apply', $f['arm']), ['upload_token' => $preview['token']])
            ->assertRedirect()->assertSessionHasNoErrors();

        app(TenantContext::class)->set($f['school']->id);
        $result = Result::where('student_id', $f['student']->id)->where('subject_id', $f['otherSubject']->id)->firstOrFail();
        $this->assertSame('40.00', $result->total_score);
        $this->assertDatabaseHas('result_items', ['result_id' => $result->id, 'assessment_component_id' => $f['component']->id, 'score' => 0]);
        $this->assertDatabaseHas('result_items', ['result_id' => $result->id, 'assessment_component_id' => $f['secondComponent']->id, 'score' => 40]);
    }

    public function test_class_manager_excel_download_has_a_clear_message_when_no_template_applies(): void
    {
        $f = $this->fixture();
        $f['section']->update(['result_entry_mode' => ResultEntryMode::CLASS_MANAGERS]);
        app(TenantContext::class)->set($f['school']->id);
        ResultTemplate::query()->delete();

        $this->actingAs($f['manager'])
            ->from(route('results.teacher.class', $f['arm']))
            ->get(route('results.class-manager.excel.template', $f['arm']))
            ->assertRedirect(route('results.teacher.class', $f['arm']))
            ->assertSessionHasErrors([
                'file' => 'No result template applies to Primary 4. Ask your head or the school office to set one up.',
            ]);
    }

    private function fixture(): array
    {
        $school = School::create(['name' => 'Oakfield']);
        config()->set('tenancy.default_school_id', $school->id);
        app(TenantContext::class)->set($school->id);
        foreach (['manage_result_settings', 'view_all_sections', 'manage_section_result_settings', 'approve_results', 'enter_results'] as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $admin = $this->userWith('Admin', 'admin-r1@example.test', ['manage_result_settings', 'view_all_sections', 'approve_results']);
        $head = $this->userWith('Head', 'head-r1@example.test', ['manage_section_result_settings', 'approve_results']);
        $manager = $this->userWith('Manager', 'manager-r1@example.test', ['enter_results']);
        $subjectTeacher = $this->userWith('Subject Teacher', 'subject-r1@example.test', ['enter_results']);
        $other = $this->userWith('Other', 'other-r1@example.test', ['enter_results']);

        $section = Section::create(['name' => 'Primary', 'head_title' => 'Head Teacher']);
        $otherSection = Section::create(['name' => 'Secondary', 'head_title' => 'Principal']);
        $section->heads()->attach($head->id, ['school_id' => $school->id, 'is_head' => true]);
        $level = AcademicLevel::create(['section_id' => $section->id, 'name' => 'Primary 4']);
        $class = SchoolClass::create(['academic_level_id' => $level->id, 'name' => 'Primary 4']);
        $arm = ClassArm::create(['class_id' => $class->id, 'name' => 'A', 'form_teacher_user_id' => $manager->id]);
        $otherArm = ClassArm::create(['class_id' => $class->id, 'name' => 'B', 'form_teacher_user_id' => $other->id]);
        $subject = Subject::create(['section_id' => $section->id, 'name' => 'Mathematics']);
        $otherSubject = Subject::create(['section_id' => $section->id, 'name' => 'English']);
        ClassSubject::create(['class_id' => $class->id, 'subject_id' => $subject->id]);
        ClassSubject::create(['class_id' => $class->id, 'subject_id' => $otherSubject->id]);
        TeacherSubjectAssignment::create(['user_id' => $subjectTeacher->id, 'class_id' => $class->id, 'subject_id' => $subject->id]);
        $student = $this->student('Pupil One', 'pupil-one-r1@example.test', $arm);
        $otherStudent = $this->student('Pupil Two', 'pupil-two-r1@example.test', $otherArm);
        $session = AcademicSession::create(['name' => '2026/2027', 'start_date' => today('Africa/Lagos')->subMonth(), 'end_date' => today('Africa/Lagos')->addMonths(8)]);
        $term = AcademicTerm::create(['session_id' => $session->id, 'name' => 'First Term', 'start_date' => today('Africa/Lagos')->subMonth(), 'end_date' => today('Africa/Lagos')->addMonth()]);
        $configuration = app(ResultConfiguration::class);
        $component = $configuration->addComponent($section->id, 'CA', 50);
        $secondComponent = $configuration->addComponent($section->id, 'Exam', 50);
        $scheme = $configuration->addScheme($section->id, 'Primary scale');
        $configuration->addBand($scheme->id, 0, 49, 'F', 'Retry');
        $configuration->addBand($scheme->id, 50, 100, 'P', 'Pass');
        $template = $configuration->addTemplate('Primary template', $section->id, null, null, $scheme->id, [$component->id, $secondComponent->id]);

        return compact('school', 'admin', 'head', 'manager', 'subjectTeacher', 'other', 'section', 'otherSection', 'class', 'arm', 'otherArm', 'subject', 'otherSubject', 'student', 'otherStudent', 'term', 'component', 'secondComponent', 'template');
    }

    private function userWith(string $name, string $email, array $permissions): User
    {
        $role = Role::create(['name' => $name.' role']);
        $role->permissions()->attach(Permission::whereIn('name', $permissions)->pluck('id'));
        $user = User::create(['name' => $name, 'email' => $email, 'password' => 'long-password-here', 'status' => 'active']);
        $user->roles()->attach($role);

        return $user;
    }

    private function student(string $name, string $email, ClassArm $arm): Student
    {
        $user = User::create(['name' => $name, 'email' => $email, 'password' => 'long-password-here', 'status' => 'active']);

        return Student::create(['user_id' => $user->id, 'class_arm_id' => $arm->id, 'admission_date' => today()]);
    }

    private function resultAttributes(array $f, Student $student, string $status): array
    {
        return ['student_id' => $student->id, 'class_arm_id' => $student->class_arm_id, 'subject_id' => $f['subject']->id,
            'term_id' => $f['term']->id, 'result_template_id' => $f['template']->id, 'status' => $status];
    }
}
