<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admissions\Services\CandidateSlipPdf;
use App\Modules\Core\Models\StaffImport;
use App\Modules\Core\Services\SchoolExcel;
use App\Modules\Core\Services\StaffImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Protection;

class StaffImportController extends Controller
{
    public function create(StaffImportService $imports): View
    {
        Gate::authorize('create_staff');
        $imports->cleanupExpired();

        return view('core.staff-import', ['import' => null, 'sections' => $imports->sectionNames()]);
    }

    public function template(StaffImportService $imports, SchoolExcel $excel): Response
    {
        Gate::authorize('create_staff');
        $book = $excel->workbook();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Staff');
        $sheet->fromArray(StaffImportService::HEADERS, null, 'A1');
        $sheet->fromArray(['Example Teacher', '', 'teacher@example.test', 'Teacher', $imports->sectionNames()[0] ?? 'Primary', '', 'Class Teacher', now()->format('Y-m-d'), 'Permanent'], null, 'A2');
        $last = Coordinate::stringFromColumnIndex(count(StaffImportService::HEADERS));
        $excel->styleTable($sheet, 'A1:'.$last.'2');
        $sheet->getProtection()->setSheet(true);
        $sheet->getStyle('A2:'.$last.'201')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getColumnDimension('A')->setWidth(24);
        $sheet->getColumnDimension('D')->setWidth(20);
        $sheet->getColumnDimension('E')->setWidth(24);
        $sheet->getColumnDimension('F')->setWidth(24);
        $sheet->getColumnDimension('G')->setWidth(22);
        $sheet->getColumnDimension('H')->setWidth(18);
        $sheet->getColumnDimension('I')->setWidth(18);
        $excel->addInstructions($book, [
            'Keep the headings unchanged and delete the example row.',
            'Maximum 200 staff rows and 5 MB. The import creates accounts only; it never updates them.',
            'Allowed roles are Teacher, Head and Bursar. Separate multiple roles with commas.',
            'Teacher requires Works in. Head requires exactly one Head of Section. Bursar leaves Sections blank.',
            'Valid Section names: '.(implode(', ', $imports->sectionNames()) ?: 'No Sections have been created yet.'),
            'Username and email are optional. Employment date uses YYYY-MM-DD. Salary is not imported.',
        ]);
        $download = $excel->download($book, 'oakfield-staff-import.xlsx');

        return response($download['contents'], 200, [
            'Content-Type' => SchoolExcel::MIME,
            'Content-Disposition' => 'attachment; filename="'.$download['filename'].'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function check(Request $request, StaffImportService $imports): RedirectResponse
    {
        Gate::authorize('create_staff');
        $data = $request->validate(['file' => ['required', 'file', 'extensions:xlsx', 'max:'.(int) config('staff_imports.max_kilobytes', 5120)]]);
        $import = $imports->check($data['file'], $request->user());

        return redirect()->route('staff.imports.show', $import);
    }

    public function show(StaffImport $import, Request $request, StaffImportService $imports): View
    {
        Gate::authorize('create_staff');
        abort_unless($import->owner_id === $request->user()->id, 403);
        $imports->cleanupExpired();

        return view('core.staff-import', ['import' => $import->refresh(), 'sections' => $imports->sectionNames()]);
    }

    public function confirm(StaffImport $import, Request $request, StaffImportService $imports, CandidateSlipPdf $pdf): Response
    {
        Gate::authorize('create_staff');
        abort_unless($import->owner_id === $request->user()->id, 403);
        if ($import->error_count || $import->status !== 'checked') {
            throw ValidationException::withMessages(['file' => 'Fix every error and check the corrected file before confirming.']);
        }
        $result = $imports->confirm($import, $request->user());

        return response($pdf->render($result['slips']), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="staff-credentials.pdf"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
        ]);
    }
}
