<?php

namespace Tests\Feature\Core;

use App\Modules\Academics\Models\Section;
use App\Modules\Core\Models\School;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\DefaultRoleCatalog;
use App\Modules\Core\Services\StaffImportService;
use App\Modules\Core\TenantContext;
use App\Modules\StaffHR\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Monolog\Handler\TestHandler;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class StaffImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Section $primary;

    private Section $secondary;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $school = School::create(['name' => 'Oakfield Test School']);
        config()->set('tenancy.default_school_id', $school->id);
        app(TenantContext::class)->set($school->id);
        $roles = app(DefaultRoleCatalog::class)->provision();
        $this->admin = User::create(['name' => 'Test Admin', 'username' => 'test.admin', 'email' => 'admin@example.test', 'password' => Hash::make('password'), 'status' => 'active']);
        $this->admin->roles()->attach($roles['School Admin']);
        $this->primary = Section::create(['name' => 'Primary', 'head_title' => 'Head Teacher']);
        $this->secondary = Section::create(['name' => 'Secondary', 'head_title' => 'Principal']);
    }

    public function test_valid_workbook_creates_accounts_roles_sections_hr_and_one_time_slips(): void
    {
        $logHandler = new TestHandler;
        Log::getLogger()->pushHandler($logHandler);
        $import = app(StaffImportService::class)->check($this->workbook([
            ['Ada Teacher', '', '', 'Teacher', 'Primary', '', 'Class Teacher', '2026-09-01', 'Permanent'],
            ['Ngozi Leader', 'ngozi.leader', 'ngozi@example.test', 'Teacher, Head', 'Secondary', 'Secondary', 'Principal', '2026-09-02', 'Permanent'],
            ['Bola Bursar', '', '', 'Bursar', '', '', 'Bursar', '2026-09-03', 'Contract'],
        ]), $this->admin);

        $this->assertSame('checked', $import->status);
        $preview = $this->actingAs($this->admin)->get(route('staff.imports.show', $import))->assertOk();
        $preview->assertSee('Ada Teacher')->assertSee('ada.teacher');
        $this->assertArrayNotHasKey('temporary_password', $import->report);
        app(TenantContext::class)->set($this->admin->school_id);
        $result = app(StaffImportService::class)->confirm($import, $this->admin);

        $this->assertCount(3, $result['slips']);
        $teacher = User::where('username', 'ada.teacher')->firstOrFail();
        $head = User::where('username', 'ngozi.leader')->firstOrFail();
        $bursar = User::where('username', 'bola.bursar')->firstOrFail();
        $this->assertNull($teacher->email);
        $this->assertNull($head->email_verified_at);
        $this->assertTrue($teacher->must_change_password);
        $this->assertEqualsCanonicalizing(['Teacher'], $teacher->roles()->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['Head', 'Teacher'], $head->roles()->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['Secondary'], $head->sections()->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['Secondary'], $head->headSections()->pluck('name')->all());
        $this->assertEmpty($bursar->sections()->pluck('name')->all());
        $this->assertSame(3, Staff::count());
        $this->assertDatabaseHas('staff', ['user_id' => $head->id, 'role_title' => 'Principal', 'contract_type' => 'Permanent']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_bulk_import_completed']);
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'staff_account_created')->count());

        foreach ($result['slips'] as $slip) {
            $password = $slip['temporary_password'];
            $account = User::where('username', $slip['username'])->firstOrFail();
            $this->assertTrue(Hash::check($password, $account->password));
            $this->assertStringNotContainsString($password, DB::table('audit_logs')->get()->toJson());
            $this->assertStringNotContainsString($password, DB::table('notifications')->get()->toJson());
            $this->assertStringNotContainsString($password, json_encode($import->fresh()->report));
            $this->assertStringNotContainsString($password, json_encode($logHandler->getRecords()));
            $this->assertNotSame($password, $account->password);
        }
        $this->assertNull($import->fresh()->stored_path);
    }

    public function test_forbidden_roles_head_rules_and_duplicate_identifiers_are_reported_on_every_row(): void
    {
        $existing = User::create(['name' => 'Existing', 'username' => 'existing.user', 'email' => 'existing@example.test', 'password' => Hash::make('password'), 'status' => 'active']);
        $existing->roles()->attach(DB::table('roles')->where('name', 'Teacher')->value('id'));
        $currentHead = User::create(['name' => 'Current Head', 'username' => 'current.head', 'email' => null, 'password' => Hash::make('password'), 'status' => 'active']);
        $currentHead->roles()->attach(DB::table('roles')->where('name', 'Head')->value('id'));
        $currentHead->headSections()->attach($this->primary, ['school_id' => $this->admin->school_id]);

        $rows = [
            ['Admin One', '', '', 'Admin', '', '', 'Admin', '2026-09-01', 'Permanent'],
            ['Portal One', '', '', 'Student, Parent, Candidate', '', '', 'Portal', '2026-09-01', 'Permanent'],
            ['Second Head', '', '', 'Head', '', 'Primary', 'Head', '2026-09-01', 'Permanent'],
            ['No Head Section', '', '', 'Head', '', '', 'Head', '2026-09-01', 'Permanent'],
            ['Two Head Sections', '', '', 'Head', '', 'Primary, Secondary', 'Head', '2026-09-01', 'Permanent'],
            ['Duplicate A', 'same.user', 'same@example.test', 'Teacher', 'Primary', '', 'Teacher', '2026-09-01', 'Permanent'],
            ['Duplicate B', 'same.user', 'same@example.test', 'Teacher', 'Primary', '', 'Teacher', '2026-09-01', 'Permanent'],
            ['Existing', 'existing.user', 'existing@example.test', 'Teacher', 'Primary', '', 'Teacher', '2026-09-01', 'Permanent'],
        ];
        $import = app(StaffImportService::class)->check($this->workbook($rows), $this->admin);
        $messages = collect($import->report['errors'])->pluck('message')->join(' ');

        $this->assertSame('errors', $import->status);
        $this->assertStringContainsString('Admin accounts are created one at a time.', $messages);
        $this->assertStringContainsString('Only Teacher, Head and Bursar are allowed.', $messages);
        $this->assertStringContainsString('already has a Head', $messages);
        $this->assertStringContainsString('exactly one Head Section', $messages);
        $this->assertSame(2, collect($import->report['errors'])->where('column', 'Username')->filter(fn ($error) => str_contains($error['message'], 'repeated'))->count());
        $this->assertSame(2, collect($import->report['errors'])->where('column', 'Email')->filter(fn ($error) => str_contains($error['message'], 'repeated'))->count());
        $this->assertDatabaseCount('users', 3);
        $this->actingAs($this->admin)->post(route('staff.imports.confirm', $import))->assertSessionHasErrors('file');
        $this->assertDatabaseCount('users', 3);
    }

    public function test_changed_school_data_blocks_apply_and_creates_nothing(): void
    {
        $import = app(StaffImportService::class)->check($this->workbook([
            ['New Head', '', '', 'Head', '', 'Primary', 'Head Teacher', '2026-09-01', 'Permanent'],
            ['New Teacher', '', '', 'Teacher', 'Primary', '', 'Teacher', '2026-09-01', 'Permanent'],
        ]), $this->admin);
        $head = User::create(['name' => 'Late Head', 'username' => 'late.head', 'email' => null, 'password' => Hash::make('password'), 'status' => 'active']);
        $head->roles()->attach(DB::table('roles')->where('name', 'Head')->value('id'));
        $head->headSections()->attach($this->primary, ['school_id' => $this->admin->school_id]);

        $this->actingAs($this->admin)->post(route('staff.imports.confirm', $import))->assertSessionHasErrors('file');
        $this->assertDatabaseMissing('users', ['username' => 'new.head']);
        $this->assertDatabaseMissing('users', ['username' => 'new.teacher']);
        $this->assertDatabaseCount('staff', 0);
    }

    public function test_bulk_upload_routes_are_admin_only(): void
    {
        $this->get(route('staff.imports.create'))->assertRedirect(route('login'));
        foreach (['Teacher', 'Head', 'Bursar'] as $roleName) {
            app(TenantContext::class)->set($this->admin->school_id);
            $user = User::create(['name' => $roleName, 'username' => strtolower($roleName).'.user', 'email' => null, 'password' => Hash::make('password'), 'status' => 'active']);
            $user->roles()->attach(DB::table('roles')->where('name', $roleName)->value('id'));
            $this->actingAs($user)->get(route('staff.imports.create'))->assertForbidden();
            $this->post(route('staff.imports.check'), ['file' => $this->workbook([])])->assertForbidden();
        }
        app(TenantContext::class)->set($this->admin->school_id);
        $this->actingAs($this->admin)->get(route('staff.imports.create'))->assertOk()->assertSee('Download Excel template');
        $this->get(route('staff.imports.template'))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    private function workbook(array $rows): UploadedFile
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Staff');
        $sheet->fromArray(StaffImportService::HEADERS, null, 'A1');
        if ($rows !== []) {
            $sheet->fromArray($rows, null, 'A2');
        }
        $path = tempnam(sys_get_temp_dir(), 'staff-import-');
        (new Xlsx($book))->save($path);
        $contents = file_get_contents($path);
        @unlink($path);
        $book->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent('staff.xlsx', $contents);
    }
}
