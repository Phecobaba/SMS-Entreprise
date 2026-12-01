<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $pairLabel }} scores</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="teacher-results-page">
@include('core._shell-start')
<main class="tr-workspace">
    <nav class="tr-breadcrumb" aria-label="Breadcrumb"><a href="{{ isset($classManagerArmId) ? route('results.teacher.class', $classManagerArmId) : route('results.index') }}">{{ isset($classManagerArmId) ? 'Class overview' : 'My classes and subjects' }}</a><span>/</span><span>{{ $pairLabel }}</span></nav>
    <div class="eg-head"><div><h1>{{ $pairLabel }}</h1><p>{{ $term ? trim($term->name.' '.($term->session?->name ?? '')) : 'No current Term' }} · {{ isset($classManagerArmId) ? 'Class manager draft' : 'Submit this Subject for approval' }}</p></div><span class="tr-pill">{{ $students->count() }} pupils</span></div>
    @if(session('status'))<p class="tr-notice tr-notice-success">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="rc-errsum" role="alert"><strong>Please fix the score entries.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if(!$term)<div class="tr-empty"><h2>No current Term is configured</h2><p>Score entry is unavailable until the school office configures a current Term.</p></div>
    @elseif(!$template)<div class="tr-empty"><h2>No Result template applies</h2><p>Ask your Head or school office to configure this Class.</p></div>
    @else
    @php($scoreFormat = app(\App\Modules\Results\Services\ResultScoreFormat::class))
    @php($enteredCount = $resultsByStudent->filter(fn($result) => $result->items->isNotEmpty())->count())
    <p class="eg-key">Enter moves down, Tab moves right, and you can paste a block copied from Excel. <b>Blank</b> means not entered; <b>0</b> means zero. Dashed cells come from CBT.</p>
    @php($draftRoute = isset($classManagerArmId) ? route('results.class-manager.grid.draft', [$classManagerArmId, $subject->id]) : route('results.teacher.grid.draft', [$class->id, $subject->id]))
    @php($submitRoute = isset($classManagerArmId) ? null : route('results.teacher.grid.submit', [$class->id, $subject->id]))
    <form method="post" action="{{ $draftRoute }}" class="eg-entry-layout" data-score-grid-form>@csrf
        <div class="eg eg-scroll-region" data-score-grid data-subject-total="{{ (float) $template->section->result_subject_total }}" data-bands='@json($bands->map(fn($band)=>["min"=>(float)$band->min_score,"max"=>(float)$band->max_score,"grade"=>$band->grade])->values())' role="region" tabindex="0" aria-label="Scores for {{ $pairLabel }}">
            <table><thead><tr><th>Pupil</th>@foreach($template->components as $entry)<th>{{ $entry->component->name }}<small>({{ rtrim(rtrim($entry->component->max_score, '0'), '.') }})</small></th>@endforeach<th class="hide-p">Total</th><th class="hide-p">Grade</th></tr></thead><tbody>
            @foreach($students as $student)
                @php($result = $resultsByStudent->get($student->id))
                @php($items = $result?->items?->keyBy('assessment_component_id') ?? collect())
                @php($locked = in_array($result?->status, ['Submitted','Approved'], true))
                <tr data-score-row @class(['eg-locked-row' => $locked])><td class="pn"><span class="no">{{ $loop->iteration }}</span> <span class="pupil-name">{{ $student->user?->name ?? 'Pupil #'.$student->id }}</span><small class="sum">{{ $result && $result->items->isNotEmpty() ? 'Total '.$scoreFormat->display($result->total_score).($result->grade ? ' · '.$result->grade : '') : 'Not entered' }}</small>@if($locked)<span class="tr-pill tr-status-{{ strtolower($result->status) }}">{{ $result->status }}</span>@elseif($result && in_array($result->status,['Draft','Rejected'],true))<small>Continue scores</small>@endif @if($result?->rejection_reason)<span class="cell-err">Correction requested: {{ $result->rejection_reason }}</span>@endif</td>
                @foreach($template->components as $entry)
                    @php($component = $entry->component)
                    @php($fromCbt = $cbtComponentIds->contains($component->id))
                    @php($value = old('scores.'.$student->id.'.'.$component->id, $scoreFormat->display($items->get($component->id)?->score)))
                    <td><input type="text" inputmode="decimal" name="scores[{{ $student->id }}][{{ $component->id }}]" value="{{ $value }}" data-max="{{ (float)$component->max_score }}" aria-label="{{ $component->name }} for {{ $student->user?->name }}, out of {{ $component->max_score }}" @readonly($fromCbt) @disabled($locked) class="{{ $fromCbt ? 'from-cbt' : '' }}">@if($fromCbt)<small>from CBT</small>@endif</td>
                @endforeach
                <td class="tot hide-p">{{ $scoreFormat->display($result?->total_score) }}</td><td class="gr hide-p">{{ $result?->grade }}</td></tr>
            @endforeach
            </tbody></table>
        </div>
        <div class="eg-save"><p class="cnt"><strong><span data-score-count>{{ $enteredCount }}</span> of {{ $students->count() }} pupils entered</strong><span><span data-score-blank>{{ $students->count() - $enteredCount }}</span> blank</span></p><div class="rowbtns"><button class="oak-btn oak-btn-secondary" type="submit">Save draft</button>@if($submitRoute)<button class="oak-btn oak-btn-primary" type="submit" formaction="{{ $submitRoute }}" @if($errors->has('blank_confirmation')) name="confirm_blanks" value="1" @endif>{{ $errors->has('blank_confirmation') ? 'Submit anyway' : 'Submit Subject' }}</button>@endif</div></div>
    </form>
    @if(!isset($classManagerArmId))
        <details class="tr-section tr-upload-card" @if(isset($uploadPreview)) open @endif><summary class="oak-btn oak-btn-secondary">Excel upload</summary><p><strong>How to fill this in:</strong> download the sheet, enter whole or half marks, then upload the completed .xlsx file. Blank cells keep their saved score.</p><a class="tr-btn" href="{{ route('results.teacher.excel.template', [$class->id, $subject->id]) }}">Download Subject sheet</a><form method="post" enctype="multipart/form-data" action="{{ route('results.teacher.excel.preview', [$class->id, $subject->id]) }}" class="tr-upload-form">@csrf<label for="score-excel">Completed Excel file</label><input id="score-excel" name="file" type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required><small>.xlsx only, up to 5 MB. Nothing is saved until Preview is applied.</small><button class="tr-btn">Upload and preview</button></form>
        @isset($uploadPreview)<div class="tr-upload-preview"><h3>Upload preview</h3><p><b>{{ $uploadPreview['pupils_found'] }}</b> pupils found · <b>{{ $uploadPreview['scores_to_save'] }}</b> scores to save · <b>{{ $uploadPreview['rows_skipped'] }}</b> locked cells skipped · <b>{{ $uploadPreview['error_count'] }}</b> errors</p>@if($uploadPreview['errors'])<ul>@foreach($uploadPreview['errors'] as $error)<li>{{ $error['message'] }}</li>@endforeach</ul>@else<form method="post" action="{{ route('results.teacher.excel.apply', [$class->id,$subject->id]) }}">@csrf<input type="hidden" name="upload_token" value="{{ $uploadPreview['token'] }}"><button class="oak-btn oak-btn-primary">Apply scores</button> <a class="oak-btn oak-btn-secondary" href="{{ route('results.teacher.pair', [$class->id,$subject->id]) }}">Cancel</a></form>@endif</div>@endisset
        </details>
    @endif
    @endif
</main>
@include('core._shell-end') @livewireScripts
</body></html>
