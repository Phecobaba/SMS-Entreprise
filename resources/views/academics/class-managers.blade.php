<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Assign Class manager · Oakfield</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body id="top">
@php
    $pageTitle = 'Assign Class manager';
    $filterQuery = collect($filters)->filter(fn($value) => $value !== null && $value !== '' && $value !== false)->all();
    $containsSubjectMode = $arms->getCollection()->contains(fn($arm) => ($arm->schoolClass?->level?->section?->result_entry_mode ?? 'subject_teachers') === 'subject_teachers');
@endphp
@include('core._shell-start')
<main class="ad-page w2-page cm-page">
    <header class="ad-page-head"><div><p class="ad-eyebrow">Academics</p><h1>Assign Class manager</h1><p>{{ $canViewAll ? 'All Sections' : 'Your Section' }} · Attendance, My class and Class-manager access</p></div></header>
    @if(session('status'))<div class="oak-notice oak-notice-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="w2-error-summary" role="alert"><strong>That change was not saved.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    @if(!$hasSection)
        <section class="oak-locked"><x-icon name="lock" /><h2>No section assigned</h2><p>Ask the Admin to assign you to a Section before assigning Class managers.</p></section>
    @else
        @if($containsSubjectMode)<div class="oak-notice oak-notice-info"><p>In a Subject teachers Section, Class managers still take attendance, use My class and write the Class manager comment. Subject teachers enter scores.</p></div>@endif
        <section class="w1-filter" aria-label="Filters"><form method="get" action="{{ route('academics.class-managers.index') }}">
            <div class="w1-filter-chips" role="group" aria-label="Assignment status">
                <a class="w1-chip" href="{{ route('academics.class-managers.index', collect($filterQuery)->except('missing')->all()) }}" @if(!$filters['missing']) aria-current="true" @endif>All</a>
                <a class="w1-chip" href="{{ route('academics.class-managers.index', [...collect($filterQuery)->except('missing')->all(), 'missing' => 1]) }}" @if($filters['missing']) aria-current="true" @endif>No class manager <span>{{ $noManagerCount }}</span></a>
            </div>
            <div class="w1-filter-row"><label class="w1-search"><span class="sr-only">Search by class or manager name</span><x-icon name="search" /><input type="search" name="search" value="{{ $filters['search'] }}" placeholder="Search class or manager"></label>
                @if($filters['missing'])<input type="hidden" name="missing" value="1">@endif
                @if(!$canViewAll && $filters['section'])<input type="hidden" name="section" value="{{ $filters['section'] }}">@endif
                @if($canViewAll)<a class="oak-btn oak-btn-secondary w1-filter-open" href="#class-manager-filters"><x-icon name="filter" />Filters</a>
                    <div class="w1-filter-sheet" id="class-manager-filters"><div class="w1-filter-sheet-card"><div class="w1-filter-sheet-head"><strong>Filters</strong><a class="oak-btn oak-btn-quiet" href="#top">Close</a></div><div class="w1-filter-selects"><label><span>Section</span><select name="section"><option value="">All Sections</option>@foreach($sections as $section)<option value="{{ $section->id }}" @selected((int)$filters['section'] === (int)$section->id)>{{ $section->name }}</option>@endforeach</select></label></div><div class="w1-filter-sheet-actions"><button class="oak-btn oak-btn-primary">Apply</button><a class="oak-btn oak-btn-secondary" href="{{ route('academics.class-managers.index') }}">Clear</a></div></div></div>
                @endif
                <button class="oak-btn oak-btn-secondary w1-filter-submit">Search</button><a class="w1-filter-clear" href="{{ route('academics.class-managers.index') }}">Clear filters</a>
            </div>
        </form><p class="w1-results-line">Showing {{ $arms->firstItem() ?? 0 }}–{{ $arms->lastItem() ?? 0 }} of {{ $arms->total() }}</p></section>

        <section class="w2-list-card" data-exclusive-details><div class="w2-table-wrap"><table class="w2-table cm-table"><thead><tr><th>Class</th><th>Arm</th><th>Class manager</th><th>Pupils</th><th>Who enters results</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>
        @forelse($arms as $arm)
            @php
                $section = $arm->schoolClass?->level?->section;
                $mode = $section?->result_entry_mode === 'class_managers' ? 'Class managers' : 'Subject teachers';
                $groups = $candidateGroups[$section?->id] ?? ['section'=>collect(),'other'=>collect(),'all'=>collect()];
                $summary = $resultSummaries[$arm->id] ?? ['total'=>0,'draft'=>0,'submitted'=>0,'returned'=>0];
                $label = app(\App\Modules\Academics\Services\TeacherFacingLabel::class)->arm($arm->schoolClass?->name, $arm->name);
                $returnFields = ['section'=>$filters['section'],'search'=>$filters['search'],'missing'=>$filters['missing'] ? 1 : null];
            @endphp
            <tr>
                <td data-label="Class"><strong>{{ $arm->schoolClass?->name ?? 'Class' }}</strong><small>{{ $section?->name }}</small></td>
                <td data-label="Arm">{{ $arm->is_whole_class ? '—' : $arm->name }}</td>
                <td data-label="Class manager">@if($arm->formTeacher)<strong>{{ $arm->formTeacher->name }}</strong>@else<span class="oak-status-pill oak-status-warning">No class manager</span>@endif</td>
                <td data-label="Pupils">{{ $counts[$arm->id] ?? 0 }}</td>
                <td data-label="Who enters results"><span class="oak-status-pill {{ $mode === 'Class managers' ? 'oak-status-success' : 'oak-status-neutral' }}">{{ $mode }}</span></td>
                <td class="w2-row-action"><div class="cm-actions">
                    <details @if($errors->any() && (int)old('class_arm_id') === (int)$arm->id) open @endif><summary class="oak-btn oak-btn-secondary">{{ $arm->formTeacher ? 'Change' : 'Assign' }}</summary><div class="cm-panel"><form method="post" action="{{ route('academics.class-managers.store') }}" class="cm-form">@csrf<input type="hidden" name="class_arm_id" value="{{ $arm->id }}">@foreach($returnFields as $name=>$value)@if($value!==null && $value!=='')<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif @endforeach
                        <div class="cm-panel-head"><h2>{{ $arm->formTeacher ? 'Change' : 'Assign' }} {{ $label }} Class manager</h2><a class="cm-panel-close" href="{{ route('academics.class-managers.index', $filterQuery) }}" data-details-close aria-label="Close">×</a></div>
                        @if($arm->formTeacher && $summary['total'])<div class="oak-notice oak-notice-warning"><p><strong>Current-term results stay unchanged:</strong> {{ $summary['draft'] }} Draft, {{ $summary['submitted'] }} Submitted, {{ $summary['returned'] }} Returned.</p><p>@if($mode === 'Class managers')The new manager can continue Draft and Returned results. Submitted results stay awaiting review. The removed manager loses Class-manager access, and future returned-result notifications go to the current manager.@else Subject teachers keep score-entry access. This change affects attendance, My class and the Class manager comment only.@endif</p></div>@endif
                        <label class="oak-field"><span>Class manager</span><select name="user_id" required><option value="">Choose an active staff member</option>@if($groups['section']->isNotEmpty())<optgroup label="{{ $section?->name }} staff">@foreach($groups['section'] as $user)<option value="{{ $user->id }}" @selected((int)old('user_id', $arm->form_teacher_user_id) === (int)$user->id)>{{ $user->name }}</option>@endforeach</optgroup>@endif @if($groups['other']->isNotEmpty())<optgroup label="Other staff">@foreach($groups['other'] as $user)<option value="{{ $user->id }}" @selected((int)old('user_id') === (int)$user->id)>{{ $user->name }}</option>@endforeach</optgroup>@endif</select><small>Start typing while this list is open to jump to a name.</small></label>
                        <div class="cm-panel-actions"><a class="oak-btn oak-btn-secondary" href="{{ route('academics.class-managers.index', $filterQuery) }}" data-details-close>Cancel</a><button class="oak-btn oak-btn-primary">Save Class manager</button></div>
                    </form></div></details>
                    @if($arm->formTeacher)<details><summary class="oak-btn oak-btn-danger">Unassign</summary><div class="cm-panel cm-panel-danger"><form method="post" action="{{ route('academics.class-managers.destroy',$arm) }}" class="cm-form">@csrf @method('DELETE') @foreach($returnFields as $name=>$value)@if($value!==null && $value!=='')<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif @endforeach
                        <div class="cm-panel-head"><h2>Unassign {{ $arm->formTeacher->name }}?</h2><a class="cm-panel-close" href="{{ route('academics.class-managers.index', $filterQuery) }}" data-details-close aria-label="Close">×</a></div>
                        @if($summary['total'])<div class="oak-notice oak-notice-warning"><p><strong>Current-term results stay unchanged:</strong> {{ $summary['draft'] }} Draft, {{ $summary['submitted'] }} Submitted, {{ $summary['returned'] }} Returned.</p><p>@if($mode === 'Class managers')No one can continue Draft or Returned results until another manager is assigned. Submitted results stay awaiting review. Future returned-result notifications go to the manager assigned at that time.@else Subject teachers keep score-entry access. Attendance, My class and the Class manager comment have no assigned manager until someone else is chosen.@endif</p></div>@else<p>No current-term results are linked to this class group.</p>@endif
                        <div class="cm-panel-actions"><a class="oak-btn oak-btn-secondary" href="{{ route('academics.class-managers.index', $filterQuery) }}" data-details-close>Cancel</a><button class="oak-btn oak-btn-danger">Confirm unassign</button></div>
                    </form></div></details>@endif
                </div></td>
            </tr>
        @empty<tr><td colspan="6"><div class="w1-empty"><x-icon name="search" /><strong>{{ $filters['missing'] ? 'Every class has a manager.' : 'No classes match these filters.' }}</strong><p>{{ $filters['missing'] ? 'Clear the chip to see all classes.' : 'Try a different class or manager name.' }}</p><a class="oak-btn oak-btn-secondary" href="{{ route('academics.class-managers.index') }}">Clear filters</a></div></td></tr>@endforelse
        </tbody></table></div></section>
        @if($arms->hasPages())<nav class="w2-pagination" aria-label="Pages">{{ $arms->links() }}</nav>@endif
    @endif
</main>
@include('core._shell-end') @livewireScripts
</body></html>
