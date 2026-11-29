@props([
    'direction', 'search' => '', 'results' => collect(), 'student' => null,
    'parent' => null, 'selectedParent' => null, 'classArmId' => null,
])
@php
    $findingParents = $direction === 'parents';
    $searchName = $findingParents ? 'parent_search' : 'child_search';
    $searchAction = $findingParents
        ? ($student ? route('students.show', $student) : route('students.create'))
        : route('parents.show', $parent);
    $validSearch = mb_strlen(trim($search)) >= 2;
@endphp
<section class="w2-picker" id="family-picker">
    <div class="ad-card-head"><div><h2>{{ $findingParents ? 'Link a parent' : 'Link another child' }}</h2><p>{{ $findingParents ? 'Search parent by name or email.' : 'Search students by name.' }}</p></div></div>
    @if($selectedParent)<div class="w2-picker-linked"><div><strong>{{ $selectedParent->user->name }}</strong><span>{{ $selectedParent->user->email ?: 'No email recorded' }}</span></div><a class="oak-btn oak-btn-secondary" href="{{ route('students.create',array_filter(['class_arm_id'=>$classArmId,'parent_search'=>$search])) }}">Remove</a></div>@endif
    <form class="w2-picker-search" method="get" action="{{ $searchAction }}" role="search">
        @if($findingParents && !$student && $classArmId)<input type="hidden" name="class_arm_id" value="{{ $classArmId }}">@endif
        <label for="{{ $searchName }}">{{ $findingParents ? 'Search parent by name or email' : 'Search student by name' }}</label>
        <div><input id="{{ $searchName }}" name="{{ $searchName }}" value="{{ $search }}" minlength="2" autocomplete="off"><button class="oak-btn oak-btn-primary">Search</button></div>
        <small>Type at least 2 characters. At most 20 matches are shown.</small>
    </form>
    @if($search !== '' && !$validSearch)<p class="w2-field-error">Enter at least 2 characters.</p>@endif
    @if($validSearch)<div class="w2-picker-results">@forelse($results as $result)
        @if($findingParents)<article><div><strong>{{ $result->user->name }}</strong><span>{{ $result->user->email ?: 'No email recorded' }}</span></div>@if($student)<form method="post" action="{{ route('students.parents.store',$student) }}">@csrf<input type="hidden" name="parent_id" value="{{ $result->id }}"><button class="oak-btn oak-btn-secondary">Link</button></form>@else<a class="oak-btn oak-btn-secondary" href="{{ route('students.create',array_filter(['class_arm_id'=>$classArmId,'parent_search'=>$search,'parent_id'=>$result->id])) }}">Link</a>@endif</article>
        @else<article><div><strong>{{ $result->user->name }}</strong><span>{{ $result->classArm?->schoolClass?->name }} {{ $result->classArm?->name }}</span></div><form method="post" action="{{ route('parents.children.store',$parent) }}">@csrf<input type="hidden" name="student_id" value="{{ $result->id }}"><button class="oak-btn oak-btn-secondary">Link</button></form></article>@endif
    @empty<div class="w2-picker-empty"><strong>No {{ $findingParents ? 'parent' : 'student' }} found</strong><p>{{ $findingParents ? 'Check the spelling or try the email address.' : 'Check the spelling or try the surname.' }}</p>@if($findingParents)<a class="oak-btn oak-btn-secondary" href="{{ $student ? '#create-parent' : '#new-parent' }}">Create a new parent</a>@endif</div>@endforelse</div>@endif
    @if($findingParents && $student)<details class="w2-picker-create" id="create-parent"><summary class="oak-btn oak-btn-secondary">Create a new parent</summary><form method="post" action="{{ route('students.parents.create',$student) }}" class="w2-form-grid">@csrf<label>Parent full name<input name="name" required maxlength="255"></label><label>Parent username<input name="username" required maxlength="30"></label><label>Parent email <span class="ad-meta">Optional</span><input type="email" name="email" maxlength="255"></label><button class="oak-btn oak-btn-primary">Create and link parent</button></form></details>@elseif($findingParents && (!$validSearch || $results->isNotEmpty()))<a class="oak-btn oak-btn-secondary w2-picker-create" href="#new-parent">Create a new parent</a>@endif
</section>
