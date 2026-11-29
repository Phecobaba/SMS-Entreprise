<?php

namespace App\Modules\Results\Services;

use App\Modules\CBT\Models\Exam;
use App\Modules\Core\Models\SchoolSetting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditRecorder;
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
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ResultExcel
{
    public const VERSION = 'oakfield-results-1';

    private const EXPIRY_MINUTES = 30;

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
        $template = app(ResultTemplateResolver::class)->forClassArm($armId);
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
        foreach ($context['students'] as $index => $student) {
            $name = $this->tabName($student->user?->name ?? 'Pupil '.$student->id, $index + 1, $usedNames);
            $sheet = new Worksheet($book, $name);
            $book->addSheet($sheet);
            $pupilContext = app(ResultEntryGrid::class)->pupil($actor, $armId, $student->id);
            $this->buildPupilSheet($sheet, $pupilContext, $identityRows);
        }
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
        $sheet->fromArray($headers, null, 'A1');
        $identityRows = [];
        foreach ($context['students'] as $rowIndex => $student) {
            $row = $rowIndex + 2;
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
        app(SchoolExcel::class)->styleTable($sheet, 'A1:'.$lastColumn.max(2, $context['students']->count() + 1));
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

    private function buildPupilSheet(Worksheet $sheet, array $context, array &$identityRows): void
    {
        $setting = SchoolSetting::first();
        $sheet->mergeCells('A1:J1')->setCellValue('A1', app(SchoolExcel::class)->safeText($setting?->school?->name ?? config('app.name')));
        $sheet->mergeCells('A2:J2')->setCellValue('A2', app(SchoolExcel::class)->safeText((string) ($setting?->address ?? '')));
        $sheet->setCellValue('A4', 'Pupil')->setCellValue('B4', app(SchoolExcel::class)->safeText($context['student']->user?->name ?? 'Pupil'));
        $sheet->setCellValue('D4', 'Class')->setCellValue('E4', app(SchoolExcel::class)->safeText($context['armLabel']));
        $sheet->setCellValue('G4', 'Term')->setCellValue('H4', app(SchoolExcel::class)->safeText($context['term']?->name ?? ''));
        $sheet->setCellValue('I4', 'Session')->setCellValue('J4', app(SchoolExcel::class)->safeText($context['term']?->session?->name ?? ''));
        $components = $context['subjects']->isNotEmpty()
            ? app(ResultTemplateResolver::class)->forClassArm($context['arm']->id)?->components ?? collect() : collect();
        $headers = ['Subject', ...$components->pluck('component.name')->all(), 'Total', 'Grade', "Teacher's comment", 'Status'];
        $headerRow = 6;
        $sheet->fromArray($headers, null, 'A'.$headerRow);
        $row = $headerRow + 1;
        $lastGroup = null;
        $scoreRows = [];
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
            $rowLocked = false;
            foreach ($components as $componentIndex => $entry) {
                $column = Coordinate::stringFromColumnIndex($componentIndex + 2);
                $cell = $column.$row;
                $componentColumns[] = $cell;
                $componentId = $entry->assessment_component_id;
                $locked = in_array($result?->status, ['Submitted', 'Approved'], true)
                    || $this->isCbtComponent($context['arm']->class_id, $subject->id, $context['term']->id, $componentId);
                $rowLocked = $rowLocked || $locked;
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
            $gradeColumn = Coordinate::stringFromColumnIndex(count($components) + 3);
            $commentColumn = Coordinate::stringFromColumnIndex(count($components) + 4);
            $sheet->setCellValue($totalColumn.$row, '=SUM('.$componentColumns[0].':'.end($componentColumns).')');
            $scheme = app(ResultTemplateResolver::class)->forClassArm($context['arm']->id)?->scheme;
            $bands = $scheme?->bands()->orderBy('min_score')->get() ?? collect();
            $subjectTotal = max(1, (float) $context['arm']->schoolClass?->level?->section?->result_subject_total);
            $percentage = 'ROUND('.$totalColumn.$row.'/'.$subjectTotal.'*100,0)';
            $sheet->setCellValue($gradeColumn.$row, $this->bandFormula($percentage, $bands, 'grade'));
            $sheet->setCellValue($commentColumn.$row, $this->bandFormula($percentage, $bands, 'remark'));
            if ($rowLocked) {
                $statusCell = Coordinate::stringFromColumnIndex(count($headers)).$row;
                $sheet->setCellValue($statusCell, 'Locked');
                $sheet->getStyle($statusCell)->getFont()->setItalic(true);
            }
            $row++;
        }
        $totalColumn = Coordinate::stringFromColumnIndex(count($components) + 2);
        $sheet->setCellValue('A'.$row, 'Overall student score')->setCellValue($totalColumn.$row, '=SUM('.implode(',', array_map(fn ($scoreRow) => $totalColumn.$scoreRow, $scoreRows)).')');
        app(SchoolExcel::class)->styleGroupRow($sheet, $row, count($headers));
        $row++;
        $sheet->setCellValue('A'.$row, 'Student average')->setCellValue($totalColumn.$row, '=IFERROR(AVERAGE('.implode(',', array_map(fn ($scoreRow) => $totalColumn.$scoreRow, $scoreRows)).'),0)');
        app(SchoolExcel::class)->styleGroupRow($sheet, $row, count($headers));
        app(SchoolExcel::class)->styleTable($sheet, 'A'.$headerRow.':'.Coordinate::stringFromColumnIndex(count($headers)).$row, $headerRow);
        $sheet->getStyle('A1:J2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFA5A5A5');
        $sheet->getStyle('A1:J2')->getFont()->setBold(true)->setName('Bahnschrift Condensed');
        $sheet->getColumnDimension('A')->setWidth(31);
        for ($column = 2; $column <= count($headers); $column++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->setWidth($column === count($headers) ? 23 : 8);
        }
        $sheet->freezePane('A'.($headerRow + 1));
        $sheet->getProtection()->setSheet(true);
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

    private function bandFormula(string $percentage, $bands, string $field): string
    {
        $formula = '""';
        foreach ($bands->sortByDesc('min_score') as $band) {
            $value = str_replace('"', '""', (string) $band->{$field});
            $formula = 'IF('.$percentage.'>='.$band->min_score.',"'.$value.'",'.$formula.')';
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

    private function isCbtComponent(int $classId, int $subjectId, int $termId, int $componentId): bool
    {
        return Exam::where('class_id', $classId)->where('subject_id', $subjectId)->where('term_id', $termId)
            ->where('assessment_component_id', $componentId)->whereHas('type', fn ($query) => $query->where('feeds_results', true))->exists();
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
