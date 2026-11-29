<?php

namespace App\Modules\Admissions\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admissions\Models\StudentImport;
use App\Modules\Admissions\Services\StudentImportService;
use App\Modules\Core\Services\SchoolExcel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

class StudentImportController extends Controller
{
    public function create(StudentImportService $imports): View
    {
        Gate::authorize('create_students');
        $imports->cleanupExpired();

        return view('students.import', ['import' => null, 'classOptions' => $imports->classOptions(),
            'rowCap' => $imports->effectiveRowCap(), 'maxKilobytes' => (int) config('student_imports.max_kilobytes', 1024)]);
    }

    public function template(StudentImportService $imports, SchoolExcel $excel): Response
    {
        Gate::authorize('create_students');
        $example = $imports->classOptions()[0] ?? null;
        $headers = $imports->headers();
        $book = $excel->workbook();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Students');
        $sheet->fromArray($headers, null, 'A1');
        if ($example !== null) {
            $sample = ['full_name' => 'Example Student', 'class' => $example['class'], 'arm' => $example['arm'],
                'registration_number' => '', 'username' => 'example.student', 'email' => 'student@example.test',
                'parent_name' => 'Example Parent', 'parent_username' => 'example.parent', 'parent_email' => 'parent@example.test'];
            $sheet->fromArray(array_map(fn (string $header) => $excel->safeText($sample[$header]), $headers), null, 'A2');
        }
        $last = Coordinate::stringFromColumnIndex(count($headers));
        $excel->styleTable($sheet, 'A1:'.$last.max(2, $sheet->getHighestDataRow()));
        $excel->addInstructions($book, ['Keep the headings unchanged.', 'Use a class and arm from the list shown on the import page.', 'Delete the example row before adding pupils.']);
        $download = $excel->download($book, 'oakfield-student-import.xlsx');

        return response($download['contents'], 200, ['Content-Type' => SchoolExcel::MIME,
            'Content-Disposition' => 'attachment; filename="'.$download['filename'].'"', 'Cache-Control' => 'no-store']);
    }

    public function check(Request $request, StudentImportService $imports): RedirectResponse
    {
        Gate::authorize('create_students');
        $data = $request->validate(['file' => ['required', 'file', 'extensions:xlsx', 'max:'.(int) config('student_imports.max_kilobytes', 1024)]]);
        $import = $imports->check($data['file'], $request->user());

        return redirect()->route('students.imports.show', $import);
    }

    public function show(StudentImport $import, Request $request, StudentImportService $imports): View
    {
        Gate::authorize('create_students');
        abort_unless($import->owner_id === $request->user()->id, 403);
        $imports->cleanupExpired();

        return view('students.import', ['import' => $import->refresh(), 'classOptions' => $imports->classOptions(),
            'rowCap' => $imports->effectiveRowCap(), 'maxKilobytes' => (int) config('student_imports.max_kilobytes', 1024)]);
    }

    public function confirm(StudentImport $import, Request $request, StudentImportService $imports): Response
    {
        Gate::authorize('create_students');
        abort_unless($import->owner_id === $request->user()->id, 403);
        if ($import->error_count > 0 || ! in_array($import->status, ['checked', 'completed'], true)) {
            throw ValidationException::withMessages(['file' => 'Fix every error and check the corrected file before confirming.']);
        }
        $result = $imports->confirm($import, $request->user(), $request->boolean('create_anyway'));

        return response()->view('students.import-result', $result)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')->header('Pragma', 'no-cache');
    }
}
