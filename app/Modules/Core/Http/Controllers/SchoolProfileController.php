<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\School;
use App\Modules\Core\Models\SchoolSetting;
use App\Modules\Core\Services\AuditRecorder;
use App\Modules\Core\Services\CurrentSchoolProfile;
use App\Modules\Core\Services\SchoolFeatures;
use App\Modules\Core\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SchoolProfileController extends Controller
{
    public function edit(TenantContext $context): View
    {
        $school = School::findOrFail($context->id());

        return view('core.school-profile', [
            'school' => $school,
            'settings' => SchoolSetting::first() ?? new SchoolSetting,
        ]);
    }

    public function update(Request $request, AuditRecorder $audit, SchoolFeatures $features): RedirectResponse
    {
        abort_unless($request->user()?->can('manage_school_profile') && $request->user()?->can('view_all_sections'), 403);

        $data = $request->validate([
            'motto' => ['nullable', 'string', 'max:160'],
            'about_text' => ['nullable', 'string', 'max:3000'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'admissions_form_target' => [
                'nullable', 'string', 'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || $value === '') {
                        return;
                    }

                    if (CurrentSchoolProfile::isSafeAdmissionsTarget($value)) {
                        return;
                    }

                    $fail('The admissions link must be a site path or an HTTPS URL.');
                },
            ],
            'logo' => ['nullable', 'image', 'max:2048'],
            'uses_registration_numbers' => ['sometimes', 'boolean'],
            'allow_access_without_payment' => ['sometimes', 'boolean'],
        ]);

        $logo = $data['logo'] ?? null;
        unset($data['logo']);

        if ($logo) {
            $data['logo_path'] = $logo->store('school-logos', 'public');
        }

        $settings = SchoolSetting::firstOrCreate([]);
        $before = (bool) $settings->uses_registration_numbers;
        $accessBefore = (bool) $settings->allow_access_without_payment;
        $settings->fill($data)->save();

        if ($before !== (bool) $settings->uses_registration_numbers) {
            $audit->record($request->user(), 'registration_numbers_setting_changed', $settings, [
                'before' => $before,
                'after' => (bool) $settings->uses_registration_numbers,
            ], 'Core', 'Changed the school registration-number setting.');
        }
        if ($accessBefore !== (bool) $settings->allow_access_without_payment) {
            $audit->record($request->user(), 'payment_access_setting_changed', $settings, [
                'before' => $accessBefore,
                'after' => (bool) $settings->allow_access_without_payment,
            ], 'Core', 'Changed the school payment-access setting.');
        }

        $features->refresh();

        return redirect()->route('school-profile.edit')->with('status', 'School profile updated.');
    }
}
