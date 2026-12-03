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
use App\Modules\Results\Models\GradeBand;
use App\Modules\Results\Models\Result;
use App\Modules\Results\Models\ResultTemplate;
use App\Modules\Results\Services\ResultConfiguration;
use App\Modules\Results\Services\ResultEntryMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Calculation\Calculation;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Protection;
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
        $sheet = $book->getSheet(0);
        $this->assertSame('Class: Primary 3', $sheet->getCell('D6')->getValue());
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
            'contact_email' => 'office@example.test', 'contact_phone' => '+2349121927331',
        ]);
        $this->student('Pupil Three', 'pupil-three-r1@example.test', $f['arm']);
        foreach (range(4, 42) as $number) {
            $this->student('Pupil '.$number, 'pupil-'.$number.'-r1@example.test', $f['arm']);
        }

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
        $this->assertSame('office@example.test', $sheet->getCell('B3')->getValue());
        $this->assertSame('+2349121927331', $sheet->getCell('B4')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B4')->getDataType());
        $this->assertArrayHasKey('A1:A4', $sheet->getMergeCells());
        $this->assertSame('TERMLY REPORT, FIRST TERM 2026/2027', $sheet->getCell('E4')->getValue());
        $this->assertSame("Total\nScore\n(100)", $sheet->getCell('D8')->getValue());
        $this->assertSame("Subject\nAverage\n(%)", $sheet->getCell('E8')->getValue());
        $this->assertSame('=IF(COUNT(B9:C9)=0,"",SUM(B9:C9))', $sheet->getCell('D9')->getValue());
        $this->assertSame('=IF(COUNT(E9,E10)=0,"",ROUND(AVERAGE(E9,E10),1))', $sheet->getCell('E12')->getValue());
        $this->assertStringContainsString('ROUND(E12,0)', $sheet->getCell('F13')->getValue());
        $this->assertSame('A9', $sheet->getFreezePane());
        $this->assertSame('FFA5A5A5', $sheet->getStyle('A8')->getFill()->getStartColor()->getARGB());
        $this->assertSame('FFFFFFFF', $sheet->getStyle('A8')->getFont()->getColor()->getARGB());
        $this->assertSame('FFF2F2F2', $sheet->getStyle('A9')->getFill()->getStartColor()->getARGB());
        $this->assertSame('FFF2F2F2', $sheet->getStyle('B9')->getFill()->getStartColor()->getARGB());
        $this->assertSame('FF92D050', $sheet->getStyle('A13')->getFill()->getStartColor()->getARGB());
        $this->assertSame(36.0, $sheet->getRowDimension(8)->getRowHeight());
        $this->assertSame(5.5, $sheet->getColumnDimension('B')->getWidth());
        $this->assertSame(9.0, $sheet->getColumnDimension('E')->getWidth());
        $this->assertSame('portrait', $sheet->getPageSetup()->getOrientation());
        $classAverageFormula = (string) $sheet->getCell('A7')->getValue();
        $this->assertStringContainsString("'02 Pupil Three'!E12", $classAverageFormula);
        $this->assertStringNotContainsString("'01 Pupil One'!E12", $classAverageFormula);
        $this->assertLessThan(8192, strlen($classAverageFormula));
        $this->assertNotNull($this->rowContaining($sheet, "Class Manager's Comment:"));
        $this->assertNotNull($this->rowContaining($sheet, "Head Teacher's Comment:"));
        $nextTermRow = $this->rowContaining($sheet, 'Next Term Begins:');
        $this->assertSame('unprotected', $sheet->getStyle('B'.$nextTermRow)->getProtection()->getLocked());
        $this->assertSame(
            ['B9', 'B10', 'B14', 'B15', 'B16', 'C9', 'C10'],
            $this->unlockedCells($sheet),
        );
        $this->assertSame(
            Worksheet::SHEETSTATE_VERYHIDDEN,
            $book->getSheetByName('_oakfield_identity')->getSheetState(),
        );
        $sheet->setCellValue('B9', 0);
        $sheet->setCellValue('C9', 40);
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

    public function test_class_manager_excel_grade_and_remark_formulas_evaluate_every_scale_boundary(): void
    {
        $f = $this->fixture();
        $f['section']->update(['result_entry_mode' => ResultEntryMode::CLASS_MANAGERS]);

        $primary = [
            [0, 40, 'F'], [41, 50, 'E'], [51, 60, 'D'], [61, 65, 'C'], [66, 70, 'C+'],
            [71, 80, 'B'], [81, 89, 'B+'], [90, 95, 'A'], [96, 100, 'A+'],
        ];
        $junior = [
            [0, 44, 'F'], [45, 49, 'P'], [50, 54, 'E'], [55, 59, 'D'], [60, 64, 'C'],
            [65, 69, 'C+'], [70, 74, 'B'], [75, 79, 'B+'], [80, 89, 'A'], [90, 100, 'A+'],
        ];
        $short = [[0, 49, 'F'], [50, 100, 'P']];

        $this->assertWorkbookScale($f, $primary, [40 => 'F', 41 => 'E', 50 => 'E', 51 => 'D', 60 => 'D', 61 => 'C', 65 => 'C', 66 => 'C+', 70 => 'C+', 71 => 'B', 80 => 'B', 81 => 'B+', 89 => 'B+', 90 => 'A', 95 => 'A', 96 => 'A+', 100 => 'A+']);
        $this->assertWorkbookScale($f, $junior, [44 => 'F', 45 => 'P', 49 => 'P', 50 => 'E', 54 => 'E', 55 => 'D', 59 => 'D', 60 => 'C', 64 => 'C', 65 => 'C+', 69 => 'C+', 70 => 'B', 74 => 'B', 75 => 'B+', 79 => 'B+', 80 => 'A', 89 => 'A', 90 => 'A+', 100 => 'A+']);
        $this->assertWorkbookScale($f, $short, [0 => 'F', 49 => 'F', 50 => 'P', 100 => 'P']);
    }

    public function test_class_manager_excel_grading_box_balances_seven_nine_and_ten_bands_without_an_inner_grid(): void
    {
        $f = $this->fixture();
        $f['section']->update(['result_entry_mode' => ResultEntryMode::CLASS_MANAGERS]);

        foreach ([7, 9, 10] as $count) {
            app(TenantContext::class)->set($f['school']->id);
            GradeBand::where('grading_scheme_id', $f['template']->grading_scheme_id)->delete();
            $minimum = 0;
            foreach (range(1, $count) as $index) {
                $maximum = $index === $count ? 100 : (int) floor(($index * 101) / $count) - 1;
                GradeBand::create([
                    'grading_scheme_id' => $f['template']->grading_scheme_id,
                    'min_score' => $minimum,
                    'max_score' => $maximum,
                    'grade' => 'G'.$index,
                    'remark' => 'Remark '.$index,
                ]);
                $minimum = $maximum + 1;
            }

            $book = $this->downloadClassWorkbook($f);
            $sheet = $book->getSheet(0);
            $titleRow = $this->rowContaining($sheet, 'GRADING SYSTEM');
            $bandCells = [];
            for ($row = $titleRow + 1; $row <= $sheet->getHighestDataRow(); $row++) {
                for ($column = 1; $column <= Coordinate::columnIndexFromString($sheet->getHighestDataColumn()); $column++) {
                    $coordinate = Coordinate::stringFromColumnIndex($column).$row;
                    if (preg_match('/^\d+ - \d+ = G\d+$/', (string) $sheet->getCell($coordinate)->getValue())) {
                        $bandCells[] = $coordinate;
                    }
                }
            }

            $this->assertCount($count, $bandCells, 'Band text count for '.$count.' bands');
            $columns = collect($bandCells)->map(fn (string $cell): string => preg_replace('/\d+$/', '', $cell))->countBy();
            $this->assertSame([(int) ceil($count / 2), (int) floor($count / 2)], $columns->values()->all());
            $this->assertSame(Border::BORDER_NONE, $sheet->getStyle($bandCells[0])->getBorders()->getBottom()->getBorderStyle());
            $this->assertSame(Border::BORDER_NONE, $sheet->getStyle($bandCells[0])->getBorders()->getRight()->getBorderStyle());
            $book->disconnectWorksheets();
        }
    }

    public function test_class_manager_excel_keeps_group_order_and_compacts_blank_profile_lines(): void
    {
        $f = $this->fixture();
        $f['section']->update(['result_entry_mode' => ResultEntryMode::CLASS_MANAGERS]);
        $groups = [
            'MATHEMATICS' => ['Mathematics', 'Further Mathematics', 'Quantitative Reasoning', 'Mental Mathematics'],
            'ENGLISH LANGUAGE' => ['English', 'Literature', 'Verbal Reasoning', 'Spelling'],
            'SCIENCE' => ['Basic Science', 'Computer Studies', 'Health Education', 'Agricultural Science'],
            'R.N.V' => ['Religious Studies', 'Civic Education', 'Social Studies', 'History'],
            'SKILLS' => ['Creative Arts', 'Music', 'Physical Education', 'Handwriting'],
        ];
        $displayOrder = 1;
        foreach ($groups as $group => $names) {
            foreach ($names as $name) {
                $subject = Subject::firstOrCreate(
                    ['section_id' => $f['section']->id, 'name' => $name],
                    ['group_label' => $group, 'display_order' => $displayOrder],
                );
                $subject->update(['group_label' => $group, 'display_order' => $displayOrder++]);
                ClassSubject::firstOrCreate(['class_id' => $f['class']->id, 'subject_id' => $subject->id]);
            }
        }

        $book = $this->downloadClassWorkbook($f);
        $sheet = $book->getSheet(0);
        $this->assertNull($sheet->getCell('B2')->getValue());
        $this->assertNull($sheet->getCell('B3')->getValue());
        $this->assertNull($sheet->getCell('B4')->getValue());
        $this->assertArrayHasKey('A1:A4', $sheet->getMergeCells());
        $this->assertSame([22.0, 17.0, 17.0, 22.0], collect(range(1, 4))->map(fn (int $row): float => $sheet->getRowDimension($row)->getRowHeight())->all());
        $this->assertSame('TERMLY REPORT, FIRST TERM 2026/2027', $sheet->getCell('E4')->getValue());
        $this->assertSame('Student Name: Pupil One', $sheet->getCell('A6')->getValue());
        $rows = [];
        foreach (array_keys($groups) as $group) {
            $rows[$group] = $this->rowContaining($sheet, $group);
            $this->assertSame('FF92D050', $sheet->getStyle('A'.$rows[$group])->getFill()->getStartColor()->getARGB());
        }
        $this->assertSame(array_values($rows), collect($rows)->sort()->values()->all());
        foreach ($groups as $group => $names) {
            $subjectRows = collect($names)->map(fn (string $name): int => $this->rowContaining($sheet, $name));
            $this->assertTrue($subjectRows->every(fn (int $row): bool => $row > $rows[$group]));
            $this->assertSame($subjectRows->sort()->values()->all(), $subjectRows->values()->all());
        }
        $averageRow = $this->rowContaining($sheet, 'Student average');
        $formula = (string) $sheet->getCell('E'.$averageRow)->getValue();
        foreach ($rows as $groupRow) {
            $this->assertStringNotContainsString('E'.$groupRow, $formula);
        }
        $book->disconnectWorksheets();

        app(TenantContext::class)->set($f['school']->id);
        SchoolSetting::create(['address' => '1 Address Only Road']);
        $addressOnlyBook = $this->downloadClassWorkbook($f);
        $addressOnlySheet = $addressOnlyBook->getSheet(0);
        $this->assertSame('1 Address Only Road', $addressOnlySheet->getCell('B2')->getValue());
        $this->assertNull($addressOnlySheet->getCell('B3')->getValue());
        $this->assertNull($addressOnlySheet->getCell('B4')->getValue());
        $this->assertArrayHasKey('A1:A4', $addressOnlySheet->getMergeCells());
        $this->assertSame([22.0, 17.0, 17.0, 22.0], collect(range(1, 4))->map(fn (int $row): float => $addressOnlySheet->getRowDimension($row)->getRowHeight())->all());
        $addressOnlyBook->disconnectWorksheets();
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

    private function assertWorkbookScale(array $fixture, array $bands, array $expected): void
    {
        app(TenantContext::class)->set($fixture['school']->id);
        GradeBand::where('grading_scheme_id', $fixture['template']->grading_scheme_id)->delete();
        foreach ($bands as [$minimum, $maximum, $grade]) {
            GradeBand::create([
                'grading_scheme_id' => $fixture['template']->grading_scheme_id,
                'min_score' => $minimum,
                'max_score' => $maximum,
                'grade' => $grade,
                'remark' => $grade.' remark',
            ]);
        }
        $book = $this->downloadClassWorkbook($fixture);
        $sheet = $book->getSheet(0);
        $subjectRow = $this->rowContaining($sheet, 'English');
        $overallGradeRow = $this->rowContaining($sheet, 'Overall student grade');
        $gradeCell = 'F'.$subjectRow;
        $remarkCell = 'G'.$subjectRow;
        foreach ($expected as $score => $grade) {
            $sheet->setCellValue('B'.$subjectRow, min(50, $score));
            $sheet->setCellValue('C'.$subjectRow, max(0, $score - 50));
            Calculation::getInstance($book)->clearCalculationCache();
            $this->assertSame($grade, $sheet->getCell($gradeCell)->getCalculatedValue(), 'Grade at '.$score);
            $this->assertSame($grade.' remark', $sheet->getCell($remarkCell)->getCalculatedValue(), 'Remark at '.$score);
            $this->assertSame($grade, $sheet->getCell('F'.$overallGradeRow)->getCalculatedValue(), 'Overall grade at '.$score);
        }
        $sheet->setCellValue('B'.$subjectRow, null)->setCellValue('C'.$subjectRow, null);
        Calculation::getInstance($book)->clearCalculationCache();
        $this->assertSame('', $sheet->getCell($gradeCell)->getCalculatedValue());
        $this->assertSame('', $sheet->getCell($remarkCell)->getCalculatedValue());
        $this->assertSame('', $sheet->getCell('F'.$overallGradeRow)->getCalculatedValue());
        $book->disconnectWorksheets();
    }

    private function downloadClassWorkbook(array $fixture): Spreadsheet
    {
        $download = $this->actingAs($fixture['manager'])
            ->get(route('results.class-manager.excel.template', $fixture['arm']))
            ->assertOk()->getContent();
        $path = tempnam(sys_get_temp_dir(), 'class-result-xlsx-');
        file_put_contents($path, $download);
        $book = IOFactory::load($path);
        unlink($path);

        return $book;
    }

    private function rowContaining(Worksheet $sheet, string $value): int
    {
        for ($row = 1; $row <= $sheet->getHighestDataRow(); $row++) {
            for ($column = 1; $column <= Coordinate::columnIndexFromString($sheet->getHighestDataColumn()); $column++) {
                if ((string) $sheet->getCell([$column, $row])->getValue() === $value) {
                    return $row;
                }
            }
        }

        $this->fail('Could not find "'.$value.'" in the sheet.');
    }

    /** @return list<string> */
    private function unlockedCells(Worksheet $sheet): array
    {
        $cells = [];
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        for ($row = 1; $row <= $sheet->getHighestDataRow(); $row++) {
            for ($column = 1; $column <= $lastColumn; $column++) {
                $coordinate = Coordinate::stringFromColumnIndex($column).$row;
                if ($sheet->getStyle($coordinate)->getProtection()->getLocked() === Protection::PROTECTION_UNPROTECTED) {
                    $cells[] = $coordinate;
                }
            }
        }

        natsort($cells);

        return array_values($cells);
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
