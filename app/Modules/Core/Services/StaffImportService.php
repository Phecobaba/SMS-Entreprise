<?php

namespace App\Modules\Core\Services;

use App\Modules\Academics\Models\Section;
use App\Modules\Core\Models\School;
use App\Modules\Core\Models\StaffImport;
use App\Modules\Core\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

class StaffImportService
{
    public const HEADERS = ['Full name', 'Username', 'Email', 'Role', 'Works in', 'Head of', 'Role title', 'Employment date', 'Contract type'];

    private const ALLOWED_ROLES = ['Teacher', 'Head', 'Bursar'];

    public function __construct(
        private readonly SchoolExcel $excel,
        private readonly StaffCredentials $credentials,
    ) {}

    public function check(UploadedFile $file, User $actor): StaffImport
    {
        abort_unless($actor->can('create_staff'), 403);
        $this->cleanupExpired();
        $contents = file_get_contents($file->getRealPath());
        if ($contents === false) {
            throw ValidationException::withMessages(['file' => 'The Excel file could not be read.']);
        }
        $report = $this->validateRows($this->workbookRows($file));
        $path = 'staff-imports/'.$actor->school_id.'/'.Str::uuid().'.xlsx';
        Storage::disk('local')->put($path, $contents);

        return StaffImport::create([
            'owner_id' => $actor->id,
            'status' => $report['error_count'] ? 'errors' : 'checked',
            'original_name' => $file->getClientOriginalName(),
            'stored_path' => $path,
            'file_hash' => hash('sha256', $contents),
            'row_count' => $report['row_count'],
            'ready_count' => $report['ready_count'],
            'error_count' => $report['error_count'],
            'report' => $this->publicReport($report),
            'expires_at' => now()->addHours((int) config('staff_imports.retention_hours', 24)),
        ]);
    }

    /** @return array{import: StaffImport, slips: array<int, array<string, mixed>>} */
    public function confirm(StaffImport $import, User $actor): array
    {
        abort_unless($actor->can('create_staff') && $import->owner_id === $actor->id, 403);
        if ($import->status === 'completed') {
            throw ValidationException::withMessages(['file' => 'This file was already imported. One-time passwords cannot be shown again.']);
        }
        if (! $import->stored_path || ! Storage::disk('local')->exists($import->stored_path)) {
            throw ValidationException::withMessages(['file' => 'This checked file has expired. Upload it again.']);
        }
        $contents = Storage::disk('local')->get($import->stored_path);
        if (! hash_equals($import->file_hash, hash('sha256', $contents))) {
            throw ValidationException::withMessages(['file' => 'The checked file changed. Upload it again.']);
        }
        $report = $this->validateRows($this->workbookRows(Storage::disk('local')->path($import->stored_path)));
        if ($report['error_count']) {
            $import->update(['status' => 'errors', 'ready_count' => $report['ready_count'], 'error_count' => $report['error_count'], 'report' => $this->publicReport($report)]);
            throw ValidationException::withMessages(['file' => 'School data changed after the check. Review the errors and upload again.']);
        }

        try {
            $slips = DB::transaction(function () use ($import, $actor, $report): array {
                $locked = StaffImport::whereKey($import->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === 'completed') {
                    throw ValidationException::withMessages(['file' => 'This file was already imported.']);
                }
                $schoolName = School::whereKey($actor->school_id)->value('name') ?? 'School';
                $slips = [];
                foreach ($report['planned'] as $row) {
                    $created = $this->credentials->createImported([
                        'name' => $row['name'], 'username' => $row['username'], 'email' => $row['email'],
                        'roles' => $row['roles'], 'section_ids' => $row['section_ids'],
                        'head_section_id' => $row['head_section_id'], 'role_title' => $row['role_title'],
                        'employment_date' => $row['employment_date'], 'contract_type' => $row['contract_type'],
                    ], $actor);
                    $slips[] = [
                        'kind' => 'staff', 'school_name' => $schoolName, 'name' => $created['user']->name,
                        'roles' => $created['user']->roles->pluck('name')->sort()->values()->join(', '),
                        'username' => $created['user']->username,
                        'temporary_password' => $created['temporary_password'],
                        'sign_in_address' => route('login'),
                        'instruction' => 'You will be asked to choose a new password the first time you sign in.',
                    ];
                }
                $locked->update([
                    'status' => 'completed', 'confirmed_at' => now(), 'ready_count' => count($slips),
                    'error_count' => 0, 'report' => $this->publicReport($report),
                ]);
                app(AuditRecorder::class)->record($actor, 'staff_bulk_import_completed', $locked, [
                    'account_count' => count($slips),
                ], 'Accounts', count($slips).' staff accounts imported.');

                return $slips;
            });
        } catch (Throwable $exception) {
            if (! $exception instanceof ValidationException) {
                $import->refresh()->update(['status' => 'failed', 'report' => ['message' => 'Nothing was created. Correct the problem and upload again.']]);
            }
            throw $exception;
        } finally {
            if ($import->fresh()?->status === 'completed') {
                $this->deleteStoredFile($import);
            }
        }

        return ['import' => $import->refresh(), 'slips' => $slips];
    }

    /** @return array<int, string> */
    public function sectionNames(): array
    {
        return Section::orderBy('name')->pluck('name')->all();
    }

    public function cleanupExpired(): int
    {
        $count = 0;
        StaffImport::whereNotNull('stored_path')->where('expires_at', '<=', now())->get()->each(function (StaffImport $import) use (&$count): void {
            $this->deleteStoredFile($import);
            $import->update(['status' => $import->status === 'completed' ? 'completed' : 'expired']);
            $count++;
        });

        return $count;
    }

    private function validateRows(array $rows): array
    {
        $headers = array_shift($rows);
        if ($headers !== self::HEADERS) {
            return $this->fatal('Headings', 'Use the current template headings unchanged.');
        }
        $rawRows = [];
        foreach ($rows as $offset => $values) {
            if (collect($values)->every(fn ($value): bool => trim((string) $value) === '')) {
                continue;
            }
            $rawRows[] = ['row' => $offset + 2] + array_combine(self::HEADERS, array_pad(array_slice($values, 0, count(self::HEADERS)), count(self::HEADERS), ''));
        }
        $cap = (int) config('staff_imports.row_cap', 200);
        if (count($rawRows) > $cap) {
            return $this->fatal('File', 'This file has '.count($rawRows)." staff rows. The limit is {$cap}. Split it into smaller files.", count($rawRows));
        }

        $sections = Section::with('heads')->get();
        $sectionsByName = $sections->keyBy(fn (Section $section): string => mb_strtolower(trim($section->name)));
        $providedUsernames = [];
        $providedEmails = [];
        foreach ($rawRows as $raw) {
            $username = app(UsernameRules::class)->normalize((string) $raw['Username']);
            if ($username !== '') {
                $providedUsernames[$username][] = $raw['row'];
            }
            $email = mb_strtolower(trim((string) $raw['Email']));
            if ($email !== '') {
                $providedEmails[$email][] = $raw['row'];
            }
        }

        $errors = [];
        $planned = [];
        $reservedUsernames = [];
        foreach ($rawRows as $raw) {
            $rowErrors = [];
            $name = trim((string) $raw['Full name']);
            if ($name === '' || mb_strlen($name) > 255) {
                $rowErrors[] = $this->error($raw['row'], 'Full name', 'Enter a full name of no more than 255 characters.');
            }
            $roles = $this->names((string) $raw['Role']);
            if ($roles === []) {
                $rowErrors[] = $this->error($raw['row'], 'Role', 'Enter Teacher, Head or Bursar.');
            }
            foreach ($roles as $role) {
                if (mb_strtolower($role) === 'school admin' || mb_strtolower($role) === 'admin') {
                    $rowErrors[] = $this->error($raw['row'], 'Role', 'Admin accounts are created one at a time.');
                } elseif (! in_array($role, self::ALLOWED_ROLES, true)) {
                    $rowErrors[] = $this->error($raw['row'], 'Role', 'Only Teacher, Head and Bursar are allowed.');
                }
            }
            $workNames = $this->names((string) $raw['Works in'], false);
            $workSections = $this->resolveSections($workNames, $sectionsByName, $raw['row'], 'Works in', $rowErrors);
            $headNames = $this->names((string) $raw['Head of'], false);
            $headSections = $this->resolveSections($headNames, $sectionsByName, $raw['row'], 'Head of', $rowErrors);
            $isHead = in_array('Head', $roles, true);
            $isTeacher = in_array('Teacher', $roles, true);
            if ($isHead && count($headSections) !== 1) {
                $rowErrors[] = $this->error($raw['row'], 'Head of', 'A Head must have exactly one Head Section.');
            } elseif (! $isHead && $headNames !== []) {
                $rowErrors[] = $this->error($raw['row'], 'Head of', 'Head of is only used for the Head role.');
            }
            if ($isTeacher && $workSections === []) {
                $rowErrors[] = $this->error($raw['row'], 'Works in', 'A Teacher must work in at least one Section.');
            }
            if (! $isTeacher && ! $isHead && $workSections !== []) {
                $rowErrors[] = $this->error($raw['row'], 'Works in', 'A Bursar does not have a Section assignment.');
            }
            $headSection = $headSections[0] ?? null;
            if ($headSection?->heads->isNotEmpty()) {
                $rowErrors[] = $this->error($raw['row'], 'Head of', $headSection->name.' already has a Head. This import never replaces one.');
            }
            if ($headSection && ! collect($workSections)->contains(fn (Section $section): bool => $section->is($headSection))) {
                $workSections[] = $headSection;
            }

            $providedUsername = app(UsernameRules::class)->normalize((string) $raw['Username']);
            $username = $providedUsername ?: $this->availableUsername($name, $reservedUsernames);
            if ($providedUsername !== '' && count($providedUsernames[$providedUsername] ?? []) > 1) {
                $rowErrors[] = $this->error($raw['row'], 'Username', 'This username is repeated on rows '.implode(', ', $providedUsernames[$providedUsername]).'.');
            }
            if ($message = app(UsernameRules::class)->formatError($username)) {
                $rowErrors[] = $this->error($raw['row'], 'Username', $message);
            } elseif (app(UsernameRules::class)->isTaken($username)) {
                $rowErrors[] = $this->error($raw['row'], 'Username', 'That username is already in use.');
            }
            if (isset($reservedUsernames[$username]) && $providedUsername !== '') {
                $rowErrors[] = $this->error($raw['row'], 'Username', 'That username is already used in this file.');
            }
            $reservedUsernames[$username] = true;

            $email = mb_strtolower(trim((string) $raw['Email']));
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $rowErrors[] = $this->error($raw['row'], 'Email', 'Enter a valid email address or leave it blank.');
            } elseif ($email !== '' && count($providedEmails[$email] ?? []) > 1) {
                $rowErrors[] = $this->error($raw['row'], 'Email', 'This email is repeated on rows '.implode(', ', $providedEmails[$email]).'.');
            } elseif ($email !== '' && User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
                $rowErrors[] = $this->error($raw['row'], 'Email', 'That email is already in use.');
            }
            $roleTitle = trim((string) $raw['Role title']);
            $contractType = trim((string) $raw['Contract type']);
            if ($roleTitle === '' || mb_strlen($roleTitle) > 255) {
                $rowErrors[] = $this->error($raw['row'], 'Role title', 'Enter a role title.');
            }
            if ($contractType === '' || mb_strlen($contractType) > 50) {
                $rowErrors[] = $this->error($raw['row'], 'Contract type', 'Enter a contract type of no more than 50 characters.');
            }
            $employmentDate = trim((string) $raw['Employment date']);
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $employmentDate) || ! strtotime($employmentDate)) {
                $rowErrors[] = $this->error($raw['row'], 'Employment date', 'Use a valid date in YYYY-MM-DD format.');
            }
            if ($rowErrors !== []) {
                array_push($errors, ...$rowErrors);

                continue;
            }
            $planned[] = [
                'row' => $raw['row'], 'name' => $name, 'username' => $username, 'email' => $email ?: null,
                'roles' => $roles, 'section_ids' => collect($workSections)->pluck('id')->unique()->values()->all(),
                'section_names' => collect($workSections)->pluck('name')->unique()->values()->all(),
                'head_section_id' => $headSection?->id, 'head_section_name' => $headSection?->name,
                'role_title' => $roleTitle, 'employment_date' => $employmentDate, 'contract_type' => $contractType,
            ];
        }

        return ['row_count' => count($rawRows), 'ready_count' => count($planned), 'error_count' => count($errors), 'errors' => $errors, 'planned' => $planned];
    }

    private function workbookRows(UploadedFile|string $file): array
    {
        $book = $this->excel->load($file);
        $sheet = $book->getSheetByName('Staff') ?? $book->getActiveSheet();
        $rows = [];
        for ($row = 1; $row <= $sheet->getHighestDataRow(); $row++) {
            $values = [];
            for ($column = 1; $column <= count(self::HEADERS); $column++) {
                $cell = $sheet->getCell([$column, $row]);
                $value = $cell->getValue();
                if ($this->excel->isFormulaLike($value)) {
                    $value = '[formula not allowed]';
                } elseif ($row > 1 && $column === 8 && is_numeric($value) && Date::isDateTime($cell)) {
                    $value = Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
                }
                $values[] = trim((string) $value);
            }
            $rows[] = $values;
        }
        $book->disconnectWorksheets();

        return $rows;
    }

    private function availableUsername(string $name, array $reserved): string
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = $parts[0] ?? 'staff';
        $last = count($parts) > 1 ? $parts[array_key_last($parts)] : '';
        $base = Str::slug($first.($last ? '.'.$last : ''), '.');
        $base = substr($base ?: 'staff', 0, 30);
        $candidate = $base;
        for ($number = 2; isset($reserved[$candidate]) || app(UsernameRules::class)->isTaken($candidate); $number++) {
            $candidate = substr($base, 0, 30 - strlen((string) $number)).$number;
        }

        return $candidate;
    }

    private function names(string $value, bool $canonicalRoles = true): array
    {
        $names = collect(explode(',', $value))->map(fn (string $name): string => trim($name))->filter()->unique(fn (string $name): string => mb_strtolower($name));
        if ($canonicalRoles) {
            $map = collect(self::ALLOWED_ROLES)->keyBy(fn (string $role): string => mb_strtolower($role));

            return $names->map(fn (string $name): string => $map->get(mb_strtolower($name), $name))->values()->all();
        }

        return $names->values()->all();
    }

    private function resolveSections(array $names, $sectionsByName, int $row, string $column, array &$errors): array
    {
        $resolved = [];
        foreach ($names as $name) {
            $section = $sectionsByName->get(mb_strtolower(trim($name)));
            if (! $section) {
                $errors[] = $this->error($row, $column, "Section '{$name}' does not exist in this school.");
            } else {
                $resolved[] = $section;
            }
        }

        return $resolved;
    }

    private function publicReport(array $report): array
    {
        return ['errors' => $report['errors'], 'preview' => array_map(fn (array $row): array => [
            'row' => $row['row'], 'name' => $row['name'], 'username' => $row['username'],
            'roles' => $row['roles'], 'sections' => $row['section_names'], 'head_of' => $row['head_section_name'],
            'role_title' => $row['role_title'], 'employment_date' => $row['employment_date'],
            'contract_type' => $row['contract_type'],
        ], $report['planned'])];
    }

    private function fatal(string $column, string $message, int $rows = 0): array
    {
        return ['row_count' => $rows, 'ready_count' => 0, 'error_count' => 1, 'errors' => [$this->error(0, $column, $message)], 'planned' => []];
    }

    private function error(int $row, string $column, string $message): array
    {
        return compact('row', 'column', 'message');
    }

    private function deleteStoredFile(StaffImport $import): void
    {
        if ($import->stored_path) {
            Storage::disk('local')->delete($import->stored_path);
            $import->forceFill(['stored_path' => null])->save();
        }
    }
}
