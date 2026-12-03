<?php

namespace App\Modules\Results\Services;

use App\Modules\CBT\Models\Exam;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditRecorder;
use App\Modules\Core\Services\CurrentSchoolProfile;
use App\Modules\Core\Services\ExcelIdentity;
use App\Modules\Core\Services\SchoolExcel;
use App\Modules\Core\TenantContext;
use App\Modules\Results\Models\Result;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ResultExcel
{
    public const VERSION = 'oakfield-results-1';

    private const EXPIRY_MINUTES = 30;

    private bool $schoolProfileLoaded = false;

    private array $schoolProfile = [];

    private bool $logoPathLoaded = false;

    private ?string $logoPath = null;

    public function subjectTemplate(User $actor, int $classId, int $subjectId): array
    {
        return $this->buildSubject(app(ResultEntryGrid::class)->subject($actor, $classId, $subjectId));
    }

    public function classTemplate(User $actor, int $armId): array
    {
        $context = app(ResultEntryGrid::class)->overview($actor, $armId);
        if (! $context['term']) {
            throw ValidationException::withMessages(['term' => 'No current Term is configured.']);
        }
        $template = app(ResultTemplateResolver::class)->forClassArm($armId)?->loadMissing(['components.component', 'scheme.bands']);
        if (! $template || $template->components->isEmpty()) {
            $className = $context['arm']->schoolClass?->name ?? 'this class';
            throw ValidationException::withMessages([
                'file' => "No result template applies to {$className}. Ask your head or the school office to set one up.",
            ]);
        }
        if ($context['students']->count() > 59) {
            throw ValidationException::withMessages(['file' => 'A class sheet can contain at most 59 pupil tabs plus its hidden identity sheet.']);
        }
        $book = app(SchoolExcel::class)->workbook();
        $book->removeSheetByIndex(0);
        $identityRows = [];
        $usedNames = [];
        $context['template'] = $template;
        $context['cbtComponentKeys'] = Exam::where('class_id', $context['arm']->class_id)
            ->where('term_id', $context['term']->id)
            ->whereNotNull('assessment_component_id')
            ->whereIn('subject_id', $context['subjects']->pluck('id'))
            ->whereHas('type', fn ($query) => $query->where('feeds_results', true))
            ->get(['subject_id', 'assessment_component_id'])
            ->mapWithKeys(fn (Exam $exam): array => [$exam->subject_id.':'.$exam->assessment_component_id => true]);
        $prototype = new Worksheet($book, '_pupil_template');
        $book->addSheet($prototype);
        $prototypeContext = array_merge($context, [
            'student' => $context['students']->first(),
            'results' => collect(),
        ]);
        $discardedIdentity = [];
        $layout = $this->buildPupilSheet($prototype, $prototypeContext, $discardedIdentity, false);
        $pupilSheets = [];
        foreach ($context['students'] as $index => $student) {
            $name = $this->tabName($student->user?->name ?? 'Pupil '.$student->id, $index + 1, $usedNames);
            $sheet = clone $prototype;
            $sheet->setTitle($name);
            $book->addSheet($sheet);
            $pupilSheets[] = $sheet;
            $this->addLogo($sheet);
            $pupilContext = array_merge($context, [
                'student' => $student,
                'results' => $context['results']->get($student->id, collect())->keyBy('subject_id'),
            ]);
            $this->populatePupilScores($sheet, $pupilContext, $identityRows, $layout);
        }
        $book->removeSheetByIndex(0);
        $this->setClassAverageFormulas($pupilSheets, $layout['student_average_cell'], $layout['class_average_cell']);
        $sectionName = $context['arm']->schoolClass?->level?->section?->name ?? '';
        $book->getProperties()->setTitle($context['armLabel'].' class results · '.$context['term']->name);
        app(SchoolExcel::class)->addInstructions($book, [
            'Class: '.$context['armLabel'],
            'Subject: All offered Subjects',
            'Term: '.$context['term']->name,
            'Session: '.($context['term']->session?->name ?? ''),
            'Section: '.$sectionName,
            'Enter only whole or half marks in the score cells.',
            'Leave a cell blank to keep its current score unchanged.',
            'Grey cells are already submitted or approved and cannot be changed here.',
            'Do not rename sheets or change headings. Upload the completed .xlsx file and review the preview before applying.',
        ]);
        app(ExcelIdentity::class)->add($book, $this->signedMetadata($this->metadata('class', $context['arm']->class_id, $context['term']->id, [
            'arm_id' => $armId,
            'session_id' => $context['term']->session_id,
            'section_id' => $context['arm']->schoolClass?->level?->section_id,
        ]), $identityRows), $identityRows);

        return app(SchoolExcel::class)->download($book, Str::slug($context['armLabel'].' '.$context['term']->name).'-class-sheet.xlsx');
    }

    public function previewSubject(User $actor, int $classId, int $subjectId, UploadedFile $file): array
    {
        $context = app(ResultEntryGrid::class)->subject($actor, $classId, $subjectId);

        return $this->stageAndParse($actor, $file, 'subject', $classId, $subjectId, null, $context);
    }

    public function previewClass(User $actor, int $armId, UploadedFile $file): array
    {
        $context = app(ResultEntryGrid::class)->overview($actor, $armId);

        return $this->stageAndParse($actor, $file, 'class', $context['arm']->class_id, null, $armId, $context);
    }

    public function apply(User $actor, string $token, string $expectedMode, int $expectedClassOrArmId, ?int $expectedSubjectId = null): array
    {
        $stage = Session::get($this->sessionKey($token));
        if (! is_array($stage) || (int) ($stage['owner_id'] ?? 0) !== $actor->id) {
            throw new AuthorizationException('This Excel upload does not belong to you.');
        }
        $matchesRoute = $stage['mode'] === $expectedMode
            && ($expectedMode === 'class'
                ? (int) ($stage['arm_id'] ?? 0) === $expectedClassOrArmId
                : (int) ($stage['class_id'] ?? 0) === $expectedClassOrArmId
                    && (int) ($stage['subject_id'] ?? 0) === (int) $expectedSubjectId);
        if (! $matchesRoute) {
            throw new AuthorizationException('This Excel upload belongs to a different result-entry page.');
        }
        if ((int) ($stage['expires_at'] ?? 0) < now()->timestamp || ! Storage::disk('local')->exists($stage['path'])) {
            $this->consume($token, $stage);
            throw ValidationException::withMessages(['file' => 'This Excel upload has expired. Upload it again.']);
        }
        $path = Storage::disk('local')->path($stage['path']);
        if (! hash_equals((string) $stage['hash'], hash_file('sha256', $path))) {
            $this->consume($token, $stage);
            throw ValidationException::withMessages(['file' => 'This staged Excel file changed. Upload it again.']);
        }
        $context = $stage['mode'] === 'class'
            ? app(ResultEntryGrid::class)->overview($actor, (int) $stage['arm_id'])
            : app(ResultEntryGrid::class)->subject($actor, (int) $stage['class_id'], (int) $stage['subject_id']);
        $report = $this->parse($path, $stage['mode'], $context);
        if ($report['errors'] !== []) {
            $this->consume($token, $stage);
            throw ValidationException::withMessages(['file' => collect($report['errors'])->pluck('message')->implode(' ')]);
        }

        try {
            DB::transaction(function () use ($actor, $stage, $context, $report): void {
                foreach ($report['changes'] as $change) {
                    $method = $stage['mode'] === 'class' ? 'saveClassManagerDraft' : 'saveDraft';
                    app(ResultWorkflow::class)->{$method}(
                        $change['student_id'], $change['subject_id'], $context['term']->id, $change['scores'], $actor,
                    );
                }
                app(AuditRecorder::class)->record($actor, 'result_excel_applied', null, [
                    'mode' => $stage['mode'], 'class_id' => $stage['class_id'], 'arm_id' => $stage['arm_id'],
                    'term_id' => $context['term']->id, 'pupils' => $report['pupils_found'], 'scores' => $report['scores_to_save'],
                ]);
            });
        } finally {
            $this->consume($token, $stage);
        }

        return $report;
    }

    private function buildSubject(array $context): array
    {
        if (! $context['term'] || ! $context['template']) {
            throw ValidationException::withMessages(['file' => 'A current Term and Result template are required.']);
        }
        $book = app(SchoolExcel::class)->workbook();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Scores');
        $components = $context['template']->components;
        $headers = ['Pupil'];
        foreach ($components as $entry) {
            $headers[] = $entry->component->name.' ('.app(SchoolExcel::class)->number($entry->component->max_score).')';
        }
        $headers[] = 'Status';
        $headerRow = $this->schoolHeader(
            $sheet,
            count($headers),
            $this->termTitle($context['term']),
            $context['pairLabel'],
        );
        $sheet->fromArray($headers, null, 'A'.$headerRow);
        $identityRows = [];
        foreach ($context['students'] as $rowIndex => $student) {
            $row = $rowIndex + $headerRow + 1;
            $sheet->setCellValueExplicit('A'.$row, app(SchoolExcel::class)->safeText($student->user?->name ?? 'Pupil'), DataType::TYPE_STRING);
            $result = $context['resultsByStudent']->get($student->id);
            $items = $result?->items?->keyBy('assessment_component_id') ?? collect();
            foreach ($components as $componentIndex => $entry) {
                $column = Coordinate::stringFromColumnIndex($componentIndex + 2);
                $cell = $column.$row;
                $componentId = $entry->assessment_component_id;
                $locked = in_array($result?->status, ['Submitted', 'Approved'], true) || $context['cbtComponentIds']->contains($componentId);
                if ($items->has($componentId)) {
                    $sheet->setCellValue($cell, (float) $items[$componentId]->score);
                }
                if (! $locked) {
                    $sheet->getStyle($cell)->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
                    app(SchoolExcel::class)->decimalValidation($sheet, $cell, (float) $entry->component->max_score);
                }
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_GENERAL);
                if ($locked) {
                    $sheet->getStyle($cell)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE7E9E7');
                }
                $identityRows[] = [$sheet->getTitle(), $student->id, $context['subject']->id, $componentId, $cell, $entry->component->max_score, $locked ? 'locked' : ''];
            }
            $statusCell = Coordinate::stringFromColumnIndex(count($headers)).$row;
            if (in_array($result?->status, ['Submitted', 'Approved'], true) || $context['cbtComponentIds']->isNotEmpty()) {
                $sheet->setCellValue($statusCell, 'Locked');
                $sheet->getStyle($statusCell)->getFont()->setItalic(true);
            }
        }
        $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
        app(SchoolExcel::class)->styleTable($sheet, 'A'.$headerRow.':'.$lastColumn.max($headerRow + 1, $context['students']->count() + $headerRow), $headerRow);
        $sheet->getColumnDimension('A')->setWidth(31);
        for ($index = 2; $index <= count($headers); $index++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setWidth($index === count($headers) ? 14 : 12);
        }
        $sheet->getProtection()->setSheet(true);
        $book->getProperties()->setTitle($context['pairLabel'].' · '.$context['term']->name);
        app(SchoolExcel::class)->addInstructions($book, [
            'Class: '.$context['class']->name,
            'Subject: '.$context['subject']->name,
            'Term: '.$context['term']->name,
            'Session: '.($context['term']->session?->name ?? ''),
            'Section: '.($context['class']->level?->section?->name ?? ''),
            'Enter only whole or half marks in the score cells.', 'Leave a cell blank to keep its current score unchanged.',
            'Grey cells are already submitted or approved and cannot be changed here.',
            'Do not rename sheets or change headings. Upload the completed .xlsx file and review the preview before applying.',
        ]);
        app(ExcelIdentity::class)->add($book, $this->signedMetadata($this->metadata('subject', $context['class']->id, $context['term']->id, [
            'subject_id' => $context['subject']->id, 'session_id' => $context['term']->session_id,
            'section_id' => $context['class']->level?->section_id,
        ]), $identityRows), $identityRows);

        return app(SchoolExcel::class)->download($book, Str::slug($context['pairLabel'].' '.$context['term']->name).'-scores.xlsx');
    }

    private function buildPupilSheet(Worksheet $sheet, array $context, array &$identityRows, bool $includeLogo = true): array
    {
        $components = $context['subjects']->isNotEmpty() ? $context['template']->components : collect();
        $subjectTotal = max(1, (float) $context['arm']->schoolClass?->level?->section?->result_subject_total);
        $headers = ['Subject'];
        foreach ($components as $entry) {
            $headers[] = $entry->component->name."\n(".app(SchoolExcel::class)->number($entry->component->max_score).')';
        }
        $headers[] = "Total\nScore\n(".app(SchoolExcel::class)->number($subjectTotal).')';
        $headers[] = "Subject\nAverage\n(%)";
        $headers[] = 'Grade';
        $headers[] = "Teacher's\ncomment";
        $lastColumnNumber = count($headers);
        $lastColumn = Coordinate::stringFromColumnIndex($lastColumnNumber);
        $infoRow = $this->classSchoolHeader($sheet, $lastColumnNumber, $this->classTermTitle($context['term']), $includeLogo);
        $summaryRow = $infoRow + 1;
        $headerRow = $infoRow + 2;
        [$firstWide, $secondWide, $thirdWide] = $this->summaryRanges($lastColumnNumber, $infoRow);
        [$firstSummary, $secondSummary, $thirdSummary] = $this->summaryRanges($lastColumnNumber, $summaryRow);
        $studentNameCell = Coordinate::coordinateFromString(explode(':', $firstWide)[0])[0].$infoRow;
        $classCell = Coordinate::coordinateFromString(explode(':', $secondWide)[0])[0].$infoRow;
        $populationCell = Coordinate::coordinateFromString(explode(':', $thirdWide)[0])[0].$infoRow;
        $classAverageCell = Coordinate::coordinateFromString(explode(':', $firstSummary)[0])[0].$summaryRow;
        $studentAverageDisplayCell = Coordinate::coordinateFromString(explode(':', $secondSummary)[0])[0].$summaryRow;
        $gradeDisplayCell = Coordinate::coordinateFromString(explode(':', $thirdSummary)[0])[0].$summaryRow;
        foreach ([$firstWide, $secondWide, $thirdWide, $firstSummary, $secondSummary, $thirdSummary] as $range) {
            $sheet->mergeCells($range);
        }
        $sheet->setCellValue($studentNameCell, 'Student Name: '.app(SchoolExcel::class)->safeText($context['student']?->user?->name ?? 'Pupil'));
        $sheet->setCellValue($classCell, 'Class: '.app(SchoolExcel::class)->safeText($context['armLabel']));
        $sheet->setCellValue($populationCell, 'Class Population: '.$context['students']->count());
        $sheet->setCellValue($classAverageCell, 'Overall Class Average:');
        $sheet->setCellValue($studentAverageDisplayCell, 'Student Average:');
        $sheet->setCellValue($gradeDisplayCell, 'Overall Student Grade:');
        $summaryRange = 'A'.$infoRow.':'.$lastColumn.$summaryRow;
        $sheet->getStyle($summaryRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFA6A6A6');
        $sheet->getStyle($summaryRange)->getFont()->setName('Bahnschrift Condensed')->setSize(9)->setBold(true);
        $sheet->getStyle($summaryRange)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $sheet->getStyle($summaryRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFD9D9D9');
        $sheet->getRowDimension($infoRow)->setRowHeight(18);
        $sheet->getRowDimension($summaryRow)->setRowHeight(18);
        $sheet->fromArray($headers, null, 'A'.$headerRow);
        $row = $headerRow + 1;
        $lastGroup = null;
        $scoreRows = [];
        $template = $context['template'];
        $bands = $template?->scheme?->bands?->sortBy('min_score')->values() ?? collect();
        foreach ($context['subjects'] as $subject) {
            if (filled($subject->group_label) && $subject->group_label !== $lastGroup) {
                $sheet->setCellValue('A'.$row, app(SchoolExcel::class)->safeText($subject->group_label));
                app(SchoolExcel::class)->styleGroupRow($sheet, $row, count($headers));
                $lastGroup = $subject->group_label;
                $row++;
            }
            $scoreRows[] = $row;
            $sheet->setCellValue('A'.$row, app(SchoolExcel::class)->safeText($subject->name));
            $result = $context['results']->get($subject->id);
            $items = $result?->items?->keyBy('assessment_component_id') ?? collect();
            $componentColumns = [];
            foreach ($components as $componentIndex => $entry) {
                $column = Coordinate::stringFromColumnIndex($componentIndex + 2);
                $cell = $column.$row;
                $componentColumns[] = $cell;
                $componentId = $entry->assessment_component_id;
                $locked = in_array($result?->status, ['Submitted', 'Approved'], true)
                    || $context['cbtComponentKeys']->has($subject->id.':'.$componentId);
                if ($items->has($componentId)) {
                    $sheet->setCellValue($cell, (float) $items[$componentId]->score);
                }
                if (! $locked) {
                    $sheet->getStyle($cell)->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
                    app(SchoolExcel::class)->decimalValidation($sheet, $cell, (float) $entry->component->max_score);
                }
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_GENERAL);
                if ($locked) {
                    $sheet->getStyle($cell)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE7E9E7');
                }
                $identityRows[] = [$sheet->getTitle(), $context['student']->id, $subject->id, $componentId, $cell, $entry->component->max_score, $locked ? 'locked' : ''];
            }
            $totalColumn = Coordinate::stringFromColumnIndex(count($components) + 2);
            $averageColumn = Coordinate::stringFromColumnIndex(count($components) + 3);
            $gradeColumn = Coordinate::stringFromColumnIndex(count($components) + 4);
            $commentColumn = Coordinate::stringFromColumnIndex(count($components) + 5);
            $componentRange = $componentColumns[0].':'.end($componentColumns);
            $sheet->setCellValue($totalColumn.$row, '=IF(COUNT('.$componentRange.')=0,"",SUM('.$componentRange.'))');
            $sheet->setCellValue($averageColumn.$row, '=IF('.$totalColumn.$row.'="","",ROUND('.$totalColumn.$row.'/'.$subjectTotal.'*100,1))');
            $sheet->getStyle($averageColumn.$row)->getNumberFormat()->setFormatCode('0.0');
            $roundedPercentage = 'ROUND('.$averageColumn.$row.',0)';
            $sheet->setCellValue($gradeColumn.$row, $this->bandFormula($roundedPercentage, $bands, 'grade', $averageColumn.$row));
            $sheet->setCellValue($commentColumn.$row, $this->bandFormula($roundedPercentage, $bands, 'remark', $averageColumn.$row));
            $row++;
        }
        $totalColumn = Coordinate::stringFromColumnIndex(count($components) + 2);
        $averageColumn = Coordinate::stringFromColumnIndex(count($components) + 3);
        $gradeColumn = Coordinate::stringFromColumnIndex(count($components) + 4);
        $totalReferences = implode(',', array_map(fn ($scoreRow) => $totalColumn.$scoreRow, $scoreRows));
        $averageReferences = implode(',', array_map(fn ($scoreRow) => $averageColumn.$scoreRow, $scoreRows));
        $sheet->setCellValue('A'.$row, 'Overall student score')->setCellValue($totalColumn.$row, $scoreRows === [] ? '=""' : '=IF(COUNT('.$totalReferences.')=0,"",SUM('.$totalReferences.'))');
        app(SchoolExcel::class)->styleGroupRow($sheet, $row, count($headers));
        $row++;
        $averageRow = $row;
        $averageCell = $averageColumn.$row;
        $sheet->setCellValue('A'.$row, 'Student average')->setCellValue($averageCell, $scoreRows === [] ? '=""' : '=IF(COUNT('.$averageReferences.')=0,"",ROUND(AVERAGE('.$averageReferences.'),1))');
        $sheet->getStyle($averageCell)->getNumberFormat()->setFormatCode('0.0');
        app(SchoolExcel::class)->styleGroupRow($sheet, $row, count($headers));
        $row++;
        $gradeCell = $gradeColumn.$row;
        $sheet->setCellValue('A'.$row, 'Overall student grade')
            ->setCellValue($gradeCell, $this->bandFormula('ROUND('.$averageCell.',0)', $bands, 'grade', $averageCell));
        app(SchoolExcel::class)->styleGroupRow($sheet, $row, count($headers));
        app(SchoolExcel::class)->styleTable($sheet, 'A'.$headerRow.':'.$lastColumn.$row, $headerRow);
        $sheet->getStyle('A'.$headerRow.':'.$lastColumn.$headerRow)->getFont()->getColor()->setARGB('FFFFFFFF');
        $sheet->getRowDimension($headerRow)->setRowHeight(36);
        foreach ($scoreRows as $scoreRow) {
            $scoreRange = 'A'.$scoreRow.':'.$lastColumn.$scoreRow;
            $sheet->getStyle($scoreRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF2F2F2');
            $sheet->getStyle($scoreRange)->getFont()->setBold(true);
            $sheet->getStyle('B'.$scoreRow.':'.$lastColumn.$scoreRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getRowDimension($scoreRow)->setRowHeight(12.75);
        }
        foreach (array_diff(range($headerRow + 1, $row), $scoreRows) as $compactRow) {
            $sheet->getRowDimension($compactRow)->setRowHeight(11.25);
        }

        $row++;
        $sheet->setCellValue('A'.$row, "Class Manager's Comment:")->mergeCells('B'.$row.':'.$lastColumn.$row);
        $sheet->getStyle('B'.$row)->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $this->styleFooterBox($sheet, $row, $lastColumn);
        $row++;
        $headTitle = trim((string) ($context['arm']->schoolClass?->level?->section?->head_title ?: 'Head'));
        $sheet->setCellValue('A'.$row, $headTitle."'s Comment:")->mergeCells('B'.$row.':'.$lastColumn.$row);
        $sheet->getStyle('B'.$row)->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $this->styleFooterBox($sheet, $row, $lastColumn);
        $row++;
        $sheet->setCellValue('A'.$row, 'Next Term Begins:')->mergeCells('B'.$row.':'.$lastColumn.$row);
        $sheet->getStyle('B'.$row)->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $this->styleFooterBox($sheet, $row, $lastColumn);
        $row++;
        $row = $this->buildSignatureAndGradingBand($sheet, $row, $lastColumnNumber, $bands, $headTitle);
        $sheet->setCellValue($studentAverageDisplayCell, '=IF('.$averageCell.'="","Student Average:","Student Average: "&TEXT('.$averageCell.',"0.0"))');
        $sheet->setCellValue($gradeDisplayCell, '=IF('.$gradeCell.'="","Overall Student Grade:","Overall Student Grade: "&'.$gradeCell.')');
        $sheet->getStyle('A'.$headerRow.':'.$lastColumn.$row)->getFont()->setName('Bahnschrift Condensed')->setSize(9);
        $sheet->getColumnDimension('A')->setWidth(31);
        $componentWidths = $components->values()->map(
            fn ($entry): float => $this->componentColumnWidth((string) $entry->component->name),
        )->all();
        for ($column = 2; $column <= count($headers); $column++) {
            $width = match (true) {
                $column === count($headers) => 23,
                $column === count($components) + 4 => 6,
                $column === count($components) + 3 => 9,
                $column <= count($components) + 1 => $componentWidths[$column - 2],
                default => 5.5,
            };
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->setWidth($width);
        }
        $sheet->freezePane('A'.($headerRow + 1));
        $sheet->getPageSetup()->setOrientation('portrait')->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(1);
        $sheet->getPageSetup()->setPrintArea('A1:'.$lastColumn.$row);
        $sheet->getProtection()->setSheet(true);

        return [
            'student_name_cell' => $studentNameCell,
            'student_average_cell' => $averageCell,
            'class_average_cell' => $classAverageCell,
            'first_score_row' => $headerRow + 1,
        ];
    }

    /** @return array{string, string, string} */
    private function summaryRanges(int $lastColumnNumber, int $row): array
    {
        $firstEnd = max(2, (int) ceil($lastColumnNumber * 0.4));
        $secondEnd = max($firstEnd + 1, (int) ceil($lastColumnNumber * 0.7));

        return [
            'A'.$row.':'.Coordinate::stringFromColumnIndex($firstEnd).$row,
            Coordinate::stringFromColumnIndex($firstEnd + 1).$row.':'.Coordinate::stringFromColumnIndex($secondEnd).$row,
            Coordinate::stringFromColumnIndex($secondEnd + 1).$row.':'.Coordinate::stringFromColumnIndex($lastColumnNumber).$row,
        ];
    }

    private function styleFooterBox(Worksheet $sheet, int $row, string $lastColumn): void
    {
        $range = 'A'.$row.':'.$lastColumn.$row;
        $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFD9D9D9');
        $sheet->getStyle($range)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $sheet->getStyle('A'.$row)->getFont()->setBold(true);
        $sheet->getRowDimension($row)->setRowHeight(24);
    }

    private function buildSignatureAndGradingBand(Worksheet $sheet, int $row, int $lastColumnNumber, $bands, string $headTitle): int
    {
        $lastColumn = Coordinate::stringFromColumnIndex($lastColumnNumber);
        $leftEnd = max(2, (int) floor($lastColumnNumber * 0.3));
        $middleEnd = min($lastColumnNumber - 2, max($leftEnd + 2, (int) ceil($lastColumnNumber * 0.7)));
        $middleStart = $leftEnd + 1;
        $rightStart = $middleEnd + 1;
        $gradingRows = max(1, (int) ceil($bands->count() / 2));
        $lastRow = $row + $gradingRows;

        $leftRange = 'A'.$row.':'.Coordinate::stringFromColumnIndex($leftEnd).$lastRow;
        $middleRange = Coordinate::stringFromColumnIndex($middleStart).$row.':'.Coordinate::stringFromColumnIndex($middleEnd).$lastRow;
        $rightRange = Coordinate::stringFromColumnIndex($rightStart).$row.':'.$lastColumn.$lastRow;
        $sheet->mergeCells($leftRange)->setCellValue('A'.$row, "____________________\nClass manager's Signature");
        $rightCell = Coordinate::stringFromColumnIndex($rightStart).$row;
        $sheet->mergeCells($rightRange)->setCellValue($rightCell, '____________________'."\n".$headTitle."'s Signature");

        $middleStartColumn = Coordinate::stringFromColumnIndex($middleStart);
        $middleEndColumn = Coordinate::stringFromColumnIndex($middleEnd);
        $sheet->mergeCells($middleStartColumn.$row.':'.$middleEndColumn.$row)->setCellValue($middleStartColumn.$row, 'GRADING SYSTEM');
        $middleWidth = $middleEnd - $middleStart + 1;
        $leftBandEnd = $middleStart + max(0, (int) floor($middleWidth / 2) - 1);
        $rightBandStart = $leftBandEnd + 1;
        foreach ($bands->values() as $index => $band) {
            $columnStart = $index < $gradingRows ? $middleStart : $rightBandStart;
            $columnEnd = $index < $gradingRows ? $leftBandEnd : $middleEnd;
            $bandRow = $row + 1 + ($index % $gradingRows);
            $start = Coordinate::stringFromColumnIndex($columnStart).$bandRow;
            $end = Coordinate::stringFromColumnIndex($columnEnd).$bandRow;
            if ($start !== $end) {
                $sheet->mergeCells($start.':'.$end);
            }
            $sheet->setCellValue($start, app(SchoolExcel::class)->number($band->min_score).' - '.app(SchoolExcel::class)->number($band->max_score).' = '.$band->grade);
        }

        foreach ([$leftRange, $middleRange, $rightRange] as $range) {
            $sheet->getStyle($range)->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFD9D9D9');
            $sheet->getStyle($range)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        }
        $sheet->getStyle($leftRange)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle($rightRange)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle($middleStartColumn.$row.':'.$middleEndColumn.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle($middleStartColumn.$row.':'.$middleEndColumn.$row)->getFont()->setBold(true);
        for ($bandRow = $row; $bandRow <= $lastRow; $bandRow++) {
            $sheet->getRowDimension($bandRow)->setRowHeight($bandRow === $row ? 14 : 11);
        }

        return $lastRow;
    }

    private function componentColumnWidth(string $name): float
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $longestWord = collect($words)->map(fn (string $word): int => mb_strlen($word))->max() ?? 0;

        return min(12.0, max(5.5, $longestWord + 0.5));
    }

    private function populatePupilScores(Worksheet $sheet, array $context, array &$identityRows, array $layout): void
    {
        $sheet->setCellValue($layout['student_name_cell'], 'Student Name: '.app(SchoolExcel::class)->safeText($context['student']?->user?->name ?? 'Pupil'));
        $components = $context['template']->components;
        $results = $context['results'];
        $row = $layout['first_score_row'];
        $lastGroup = null;

        foreach ($context['subjects'] as $subject) {
            if (filled($subject->group_label) && $subject->group_label !== $lastGroup) {
                $lastGroup = $subject->group_label;
                $row++;
            }

            $result = $results->get($subject->id);
            $items = $result?->items?->keyBy('assessment_component_id') ?? collect();
            foreach ($components as $componentIndex => $entry) {
                $cell = Coordinate::stringFromColumnIndex($componentIndex + 2).$row;
                $componentId = $entry->assessment_component_id;
                $locked = in_array($result?->status, ['Submitted', 'Approved'], true)
                    || $context['cbtComponentKeys']->has($subject->id.':'.$componentId);

                $sheet->setCellValue($cell, $items->has($componentId) ? (float) $items[$componentId]->score : null);
                $sheet->getStyle($cell)->getProtection()->setLocked(
                    $locked ? Protection::PROTECTION_PROTECTED : Protection::PROTECTION_UNPROTECTED,
                );
                $sheet->getStyle($cell)->getFill()->setFillType(Fill::FILL_SOLID);
                $sheet->getStyle($cell)->getFill()->getStartColor()->setARGB($locked ? 'FFE7E9E7' : 'FFF2F2F2');
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_GENERAL);
                $identityRows[] = [
                    $sheet->getTitle(),
                    $context['student']->id,
                    $subject->id,
                    $componentId,
                    $cell,
                    $entry->component->max_score,
                    $locked ? 'locked' : '',
                ];
            }
            $row++;
        }
    }

    /** @param list<Worksheet> $sheets */
    private function setClassAverageFormulas(array $sheets, string $studentAverageCell, string $classAverageCell): void
    {
        foreach ($sheets as $sheet) {
            $references = collect($sheets)->reject(fn (Worksheet $other): bool => $other === $sheet)
                ->map(fn (Worksheet $other): string => "'".str_replace("'", "''", $other->getTitle())."'!{$studentAverageCell}")
                ->values()->all();
            $formula = $references === []
                ? '="Overall Class Average:"'
                : '=IF(COUNT('.implode(',', $references).')=0,"Overall Class Average:","Overall Class Average: "&TEXT(ROUND(AVERAGE('.implode(',', $references).'),1),"0.0"))';
            $sheet->setCellValue($classAverageCell, $formula);
        }
    }

    private function stageAndParse(User $actor, UploadedFile $file, string $mode, int $classId, ?int $subjectId, ?int $armId, array $context): array
    {
        $this->cleanupExpired($actor);
        $book = app(SchoolExcel::class)->load($file);
        $book->disconnectWorksheets();
        $token = Str::random(48);
        $path = 'result-excel-imports/'.$actor->school_id.'/'.$token.'.xlsx';
        Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
        $stage = ['owner_id' => $actor->id, 'mode' => $mode, 'class_id' => $classId, 'subject_id' => $subjectId,
            'arm_id' => $armId, 'path' => $path, 'hash' => hash_file('sha256', Storage::disk('local')->path($path)),
            'expires_at' => now()->addMinutes(self::EXPIRY_MINUTES)->timestamp];
        Session::put($this->sessionKey($token), $stage);
        $report = $this->parse(Storage::disk('local')->path($path), $mode, $context);

        return $report + ['token' => $token];
    }

    private function parse(string $path, string $mode, array $context): array
    {
        $book = app(SchoolExcel::class)->load($path);
        $identity = app(ExcelIdentity::class)->read($book);
        $expected = $this->metadata($mode, $mode === 'class' ? $context['arm']->class_id : $context['class']->id, $context['term']?->id ?? 0, [
            'arm_id' => $mode === 'class' ? $context['arm']->id : null,
            'subject_id' => $mode === 'subject' ? $context['subject']->id : null,
        ]);
        $errors = [];
        foreach (['version', 'mode', 'school_id', 'class_id', 'term_id'] as $key) {
            if ((string) ($identity['metadata'][$key] ?? '') !== (string) $expected[$key]) {
                $errors[] = ['message' => 'This Excel file was made for a different class, term or format version. Download a fresh sheet.'];
                break;
            }
        }
        foreach (['arm_id', 'subject_id'] as $key) {
            if (($expected[$key] ?? null) !== null && (string) ($identity['metadata'][$key] ?? '') !== (string) $expected[$key]) {
                $errors[] = ['message' => 'The hidden '.$key.' does not match this page. Download a fresh sheet.'];
            }
        }
        $signature = (string) ($identity['metadata']['identity_signature'] ?? '');
        if ($signature === '' || ! hash_equals($signature, $this->identitySignature($identity['rows']))) {
            $errors[] = ['message' => 'The hidden workbook ids were changed. Download a fresh sheet.'];
        }
        $allowedStudents = $context['students']->keyBy('id');
        $allowedSubjects = $mode === 'class' ? $context['subjects']->keyBy('id') : collect([$context['subject']->id => $context['subject']]);
        $expectedComponents = [];
        $template = $mode === 'class' ? app(ResultTemplateResolver::class)->forClassArm($context['arm']->id) : $context['template'];
        foreach ($template?->components ?? [] as $entry) {
            $expectedComponents[$entry->assessment_component_id] = (float) $entry->component->max_score;
        }
        $changes = [];
        $pupils = [];
        $scores = 0;
        $skipped = 0;
        foreach ($identity['rows'] as $record) {
            [$sheetName, $studentId, $subjectId, $componentId, $cell, $maximum, $locked] = array_pad($record, 7, null);
            $studentId = (int) $studentId;
            $subjectId = (int) $subjectId;
            $componentId = (int) $componentId;
            if (! $allowedStudents->has($studentId) || ! $allowedSubjects->has($subjectId)
                || ! isset($expectedComponents[$componentId]) || (float) $maximum !== $expectedComponents[$componentId]) {
                $errors[] = ['message' => 'The hidden pupil, Subject or component ids were changed. Download a fresh sheet.'];

                continue;
            }
            $sheet = $book->getSheetByName((string) $sheetName);
            if (! $sheet || ! preg_match('/^[A-Z]{1,3}\d+$/', (string) $cell)) {
                $errors[] = ['message' => 'A hidden sheet or cell reference was changed. Download a fresh sheet.'];

                continue;
            }
            $valueCell = $sheet->getCell((string) $cell);
            $value = $valueCell->getValue();
            if ($locked) {
                if ($value !== null && $value !== '') {
                    $skipped++;
                }

                continue;
            }
            if ($value === null || trim((string) $value) === '') {
                continue;
            }
            if ($valueCell->isFormula() || app(SchoolExcel::class)->isFormulaLike($value)) {
                $errors[] = ['message' => ($allowedStudents[$studentId]->user?->name ?? 'Pupil').' · '.$allowedSubjects[$subjectId]->name.': formulas and formula-like text are not accepted in score cells.'];

                continue;
            }
            if (! is_numeric($value) || fmod((float) $value * 2, 1.0) !== 0.0 || (float) $value < 0 || (float) $value > $expectedComponents[$componentId]) {
                $errors[] = ['message' => ($allowedStudents[$studentId]->user?->name ?? 'Pupil').' · '.$allowedSubjects[$subjectId]->name.': score must be a whole or half mark from 0 to '.app(SchoolExcel::class)->number($expectedComponents[$componentId]).'.'];

                continue;
            }
            $key = $studentId.':'.$subjectId;
            $changes[$key] ??= ['student_id' => $studentId, 'subject_id' => $subjectId, 'scores' => []];
            $changes[$key]['scores'][$componentId] = (float) $value;
            $pupils[$studentId] = true;
            $scores++;
        }
        foreach ($changes as $change) {
            $existing = Result::with('items')->where('student_id', $change['student_id'])->where('subject_id', $change['subject_id'])->where('term_id', $context['term']->id)->first();
            if ($existing && in_array($existing->status, ['Submitted', 'Approved'], true)) {
                $skipped += count($change['scores']);
                unset($changes[$change['student_id'].':'.$change['subject_id']]);

                continue;
            }
            $total = collect($existing?->items ?? [])->sum('score');
            foreach ($change['scores'] as $componentId => $value) {
                $old = $existing?->items?->firstWhere('assessment_component_id', $componentId)?->score ?? 0;
                $total += $value - (float) $old;
            }
            if ($total > (float) ($template?->section?->result_subject_total ?? 0)) {
                $errors[] = ['message' => ($allowedStudents[$change['student_id']]->user?->name ?? 'Pupil').' · '.$allowedSubjects[$change['subject_id']]->name.': component scores are above the Section Subject total.'];
            }
        }
        $book->disconnectWorksheets();
        $scoresToSave = collect($changes)->sum(fn (array $change): int => count($change['scores']));

        return ['changes' => array_values($changes), 'errors' => $errors, 'error_count' => count($errors),
            'pupils_found' => count($pupils), 'scores_to_save' => $errors === [] ? $scoresToSave : 0, 'rows_skipped' => $skipped];
    }

    private function metadata(string $mode, int $classId, int $termId, array $extra = []): array
    {
        return array_filter(['version' => self::VERSION, 'mode' => $mode, 'school_id' => app(TenantContext::class)->id(),
            'class_id' => $classId, 'term_id' => $termId, ...$extra], fn ($value) => $value !== null);
    }

    private function signedMetadata(array $metadata, array $rows): array
    {
        return [...$metadata, 'identity_signature' => $this->identitySignature($rows)];
    }

    private function identitySignature(array $rows): string
    {
        $canonical = collect($rows)->map(function (array $row): array {
            $row = array_pad(array_values($row), 7, null);

            return [
                (string) $row[0],
                (string) (int) $row[1],
                (string) (int) $row[2],
                (string) (int) $row[3],
                (string) $row[4],
                rtrim(rtrim(number_format((float) $row[5], 6, '.', ''), '0'), '.'),
                (string) $row[6],
            ];
        })->values()->all();

        return hash_hmac('sha256', json_encode($canonical, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function schoolHeader(Worksheet $sheet, int $lastColumnNumber, string $title, ?string $context = null, bool $includeLogo = true): int
    {
        $lastColumnNumber = max(6, $lastColumnNumber);
        $lastColumn = Coordinate::stringFromColumnIndex($lastColumnNumber);
        if (! $this->schoolProfileLoaded) {
            $this->schoolProfile = app(CurrentSchoolProfile::class)->landingPage() ?? [];
            $this->schoolProfileLoaded = true;
        }
        $profile = $this->schoolProfile;
        $school = app(SchoolExcel::class);
        $sheet->mergeCells('B1:'.$lastColumn.'1')->setCellValue('B1', $school->safeText((string) ($profile['name'] ?? config('app.name'))));
        $sheet->mergeCells('B2:'.$lastColumn.'2')->setCellValue('B2', $school->safeText((string) ($profile['address'] ?? '')));
        $contact = collect([$profile['contact_email'] ?? null, $profile['contact_phone'] ?? null])->filter()->implode(' · ');
        $sheet->mergeCells('B3:'.$lastColumn.'3')->setCellValue('B3', $school->safeText($contact));
        $sheet->mergeCells('A4:'.$lastColumn.'4')->setCellValue('A4', $school->safeText($title));
        if ($context) {
            $sheet->mergeCells('A5:'.$lastColumn.'5')->setCellValue('A5', $school->safeText($context));
        }
        $sheet->getStyle('A1:'.$lastColumn.'5')->getFont()->setName('Bahnschrift Condensed')->setSize(10);
        $sheet->getStyle('B1')->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle('A4:'.$lastColumn.'4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFA5A5A5');
        $sheet->getStyle('A4:'.$lastColumn.'5')->getFont()->setBold(true);
        $sheet->getStyle('A1:'.$lastColumn.'5')->getAlignment()->setHorizontal('center')->setVertical('center')->setWrapText(true);
        $sheet->getRowDimension(1)->setRowHeight(25);
        $sheet->getRowDimension(2)->setRowHeight(18);
        $sheet->getRowDimension(3)->setRowHeight(18);
        $sheet->getRowDimension(4)->setRowHeight(22);
        if ($includeLogo) {
            $this->addLogo($sheet);
        }

        return 7;
    }

    private function classSchoolHeader(Worksheet $sheet, int $lastColumnNumber, string $title, bool $includeLogo = true): int
    {
        $lastColumnNumber = max(6, $lastColumnNumber);
        $lastColumn = Coordinate::stringFromColumnIndex($lastColumnNumber);
        if (! $this->schoolProfileLoaded) {
            $this->schoolProfile = app(CurrentSchoolProfile::class)->landingPage() ?? [];
            $this->schoolProfileLoaded = true;
        }
        $profile = $this->schoolProfile;
        $school = app(SchoolExcel::class);
        $sheet->mergeCells('B1:'.$lastColumn.'1')->setCellValue('B1', $school->safeText((string) ($profile['name'] ?? config('app.name'))));
        $sheet->mergeCells('B2:'.$lastColumn.'2')->setCellValue('B2', filled($profile['address'] ?? null) ? $school->safeText((string) $profile['address']) : '');
        $sheet->mergeCells('B3:'.$lastColumn.'3')->setCellValue('B3', filled($profile['contact_email'] ?? null) ? $school->safeText((string) $profile['contact_email']) : '');
        $splitColumn = max(2, (int) floor(($lastColumnNumber + 1) / 2));
        $leftEnd = Coordinate::stringFromColumnIndex($splitColumn);
        $rightStart = Coordinate::stringFromColumnIndex($splitColumn + 1);
        $sheet->mergeCells('A1:A4');
        $sheet->mergeCells('B4:'.$leftEnd.'4');
        $sheet->setCellValueExplicit(
            'B4',
            filled($profile['contact_phone'] ?? null) ? (string) $profile['contact_phone'] : '',
            DataType::TYPE_STRING,
        );
        $sheet->mergeCells($rightStart.'4:'.$lastColumn.'4')->setCellValue($rightStart.'4', $school->safeText($title));

        $headerRange = 'A1:'.$lastColumn.'4';
        $textRange = 'B1:'.$lastColumn.'4';
        $sheet->getStyle($headerRange)->getFont()->setName('Bahnschrift Condensed')->setSize(10);
        $sheet->getStyle('B1')->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle($rightStart.'4')->getFont()->setBold(true);
        $sheet->getStyle($textRange)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $sheet->getStyle('B1:'.$lastColumn.'3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle('B4:'.$leftEnd.'4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle($rightStart.'4:'.$lastColumn.'4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle('A1:A4')->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFD9D9D9');
        $sheet->getStyle($textRange)->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFD9D9D9');
        foreach ([1 => 22, 2 => 17, 3 => 17, 4 => 22] as $line => $height) {
            $sheet->getRowDimension($line)->setRowHeight($height);
        }
        $sheet->getRowDimension(5)->setRowHeight(5);
        if ($includeLogo) {
            $this->addLogo($sheet);
        }

        return 6;
    }

    private function addLogo(Worksheet $sheet): void
    {
        if (! $this->logoPathLoaded) {
            $this->logoPath = app(CurrentSchoolProfile::class)->logoFilePath();
            $this->logoPathLoaded = true;
        }
        $path = $this->logoPath;
        if (! $path || ! is_file($path)) {
            return;
        }
        try {
            $drawing = new Drawing;
            $drawing->setName('School logo')->setDescription('School logo')->setPath($path)
                ->setCoordinates('A1')->setResizeProportional(false)->setWidth(95)->setHeight(88)->setWorksheet($sheet);
        } catch (\Throwable) {
            // A missing or unsupported image must never block the class sheet.
        }
    }

    private function termTitle($term): string
    {
        return mb_strtoupper(trim(($term?->name ?? 'Term').', '.($term?->session?->name ?? '').' SESSION'), 'UTF-8');
    }

    private function classTermTitle($term): string
    {
        return 'TERMLY REPORT, '.mb_strtoupper(trim(($term?->name ?? 'Term').' '.($term?->session?->name ?? '')), 'UTF-8');
    }

    private function bandFormula(string $percentage, $bands, string $field, ?string $blankWhen = null): string
    {
        $formula = '""';
        foreach ($bands->sortBy('min_score') as $band) {
            $value = str_replace('"', '""', (string) $band->{$field});
            $formula = 'IF('.$percentage.'>='.$band->min_score.',"'.$value.'",'.$formula.')';
        }

        if ($blankWhen) {
            $formula = 'IF('.$blankWhen.'="","",'.$formula.')';
        }

        return '='.$formula;
    }

    private function tabName(string $name, int $number, array &$used): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $label = sprintf('%02d %s', $number, implode(' ', array_slice($parts, -2)));
        $label = mb_substr(preg_replace('~[\\\\/?*:\[\]]~u', '', $label) ?: 'Pupil '.$number, 0, 31);
        $base = $label;
        $suffix = 2;
        while (isset($used[mb_strtolower($label)])) {
            $label = mb_substr($base, 0, 28).'-'.$suffix++;
        }
        $used[mb_strtolower($label)] = true;

        return $label;
    }

    private function sessionKey(string $token): string
    {
        return 'result_excel.'.$token;
    }

    private function consume(string $token, array $stage): void
    {
        if (isset($stage['path'])) {
            Storage::disk('local')->delete($stage['path']);
        }
        Session::forget($this->sessionKey($token));
    }

    private function cleanupExpired(User $actor): void
    {
        $cutoff = now()->subMinutes(self::EXPIRY_MINUTES)->timestamp;
        $directory = 'result-excel-imports/'.$actor->school_id;
        foreach (Storage::disk('local')->allFiles($directory) as $path) {
            if (Storage::disk('local')->lastModified($path) < $cutoff) {
                Storage::disk('local')->delete($path);
            }
        }
        foreach (Session::all() as $key => $stage) {
            if (str_starts_with((string) $key, 'result_excel.') && is_array($stage)
                && (int) ($stage['expires_at'] ?? 0) < now()->timestamp) {
                $this->consume(substr((string) $key, strlen('result_excel.')), $stage);
            }
        }
    }
}
