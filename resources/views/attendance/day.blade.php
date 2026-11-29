<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Attendance roll · Oakfield</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body>
@php
    $pageTitle='Attendance';
    $learner=app(\App\Modules\Academics\Services\LearnerTerminology::class);
    $locked=$records->contains(fn($record)=>$record->locked);
    $mayEdit=$editable && !$locked;
    $posted=collect(old('statuses', []));
    $chosen=$roster->mapWithKeys(fn($student)=>[$student->id=>$posted->get($student->id, $records->get($student->id)?->status)]);
    $present=$chosen->filter(fn($status)=>$status==='Present')->count();
    $absent=$chosen->filter(fn($status)=>$status==='Absent')->count();
    $unmarked=$roster->count()-$chosen->filter()->count();
    $firstUnmarked=$chosen->filter(fn($status)=>!$status)->keys()->first();
@endphp
@include('core._shell-start')
<main class="oak-dashboard b2-page b2-attendance-page">
    <a href="{{ route('attendance.index') }}" class="w1-back">← All my classes</a>
    @if(session('status'))<div class="oak-notice oak-notice-success" role="status"><strong>{{ session('status') }}</strong>@if($session==='Morning') <a href="{{ route('attendance.day',['arm'=>$arm->id,'date'=>$date,'session'=>'Afternoon']) }}">Mark Afternoon</a>@endif</div>@endif
    @if($errors->any())<div class="oak-notice oak-notice-danger" role="alert"><strong>Attendance was not saved.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@if($firstUnmarked)<p><a href="#unmarked-{{ $firstUnmarked }}">Go to the first unmarked {{ strtolower($learner->word($arm)) }}</a></p>@endif</div>@endif
    @if($locked)<div class="oak-notice oak-notice-warning" role="status"><strong>This roll is locked.</strong><p>{{ $session }} on {{ \Carbon\CarbonImmutable::parse($date)->format('D j M Y') }} can no longer be changed.</p></div>@endif
    <section class="ad-card b2-roll-card">
        <div class="ad-card-head"><div><h1>{{ app(\App\Modules\Academics\Services\TeacherFacingLabel::class)->arm($arm->schoolClass?->name, $arm->name) }}</h1><p>{{ $roster->count() }} {{ $learner->word($arm, true, false) }}</p></div></div>
        <form method="get" action="{{ route('attendance.day',$arm->id) }}" class="b2-date"><label class="oak-field"><span>Date</span><input type="date" name="date" value="{{ $date }}"></label><input type="hidden" name="session" value="{{ $session }}"><button class="oak-btn oak-btn-secondary">Show</button></form>
        <nav class="b2-sessions" aria-label="Attendance session">@foreach(['Morning','Afternoon'] as $tab)@php($state=$states[$tab]??['label'=>'Not marked','locked'=>false])@if($tab==='Afternoon'&&$afternoonUnavailable)<span aria-disabled="true">Afternoon<small>Opens at 12:00</small></span>@else<a href="{{ route('attendance.day',['arm'=>$arm->id,'date'=>$date,'session'=>$tab]) }}" @if($session===$tab) aria-current="page" @endif>{{ $tab }}<small>{{ $state['locked']?'Locked':$state['label'] }}</small></a>@endif @endforeach</nav>
        @if($session==='Afternoon'&&$afternoonUnavailable)<div class="oak-notice oak-notice-info"><strong>Afternoon attendance opens at 12:00.</strong><p>Morning attendance remains available.</p></div>
        @elseif($notHeld)<div class="oak-notice oak-notice-warning"><strong>{{ $session }} on {{ \Carbon\CarbonImmutable::parse($date)->format('D j M Y') }} was marked as not held.</strong><p>No attendance is taken for a session that did not hold.</p></div>
        @elseif($roster->isEmpty())<div class="oak-empty"><strong>There are no {{ strtolower($learner->word($arm, true, false)) }} in {{ $arm->schoolClass?->name }} {{ $arm->name }} yet.</strong>Ask an Admin to add {{ strtolower($learner->word($arm, true, false)) }} to this class.</div>
        @else
            <h2 class="b2-roll-heading">{{ \Carbon\CarbonImmutable::parse($date)->format('D j M Y') }} · {{ $session }}</h2>
            @if($mayEdit)<form method="post" action="{{ route('attendance.mark',$arm->id) }}" data-attendance-roll>@csrf<input type="hidden" name="date" value="{{ $date }}"><input type="hidden" name="session" value="{{ $session }}"><button class="oak-btn oak-btn-secondary b2-mark-all" type="submit" name="mark_all_present" value="1">Mark all present</button><p class="ad-meta">Only unmarked pupils are filled. Choices you already made stay as they are.</p>
                <ol class="b2-roll">@foreach($roster as $student)@php($value=$chosen[$student->id]??null)@php($legacy=$value&&!in_array($value,['Present','Absent'],true))<li class="b2-pupil" @if(!$value) id="unmarked-{{ $student->id }}" @endif><span class="b2-name"><span>{{ $loop->iteration }}</span>{{ $student->user?->name ?? $learner->word($arm).' #'.$student->id }}</span>@if($legacy)<input type="hidden" name="statuses[{{ $student->id }}]" value="{{ $value }}"><span class="oak-status-pill oak-status-neutral">{{ $value }}</span>@else<div class="b2-marks" role="radiogroup" aria-label="Attendance for {{ $student->user?->name }}"><label><input type="radio" name="statuses[{{ $student->id }}]" value="Present" @checked($value==='Present')><span class="b2-present">✓ Present</span></label><label><input type="radio" name="statuses[{{ $student->id }}]" value="Absent" @checked($value==='Absent')><span class="b2-absent">✕ Absent</span></label></div>@endif</li>@endforeach</ol>
                <div class="b2-save"><p><strong data-attendance-present>{{ $present }}</strong> present · <strong data-attendance-absent>{{ $absent }}</strong> absent · <strong data-attendance-unmarked>{{ $unmarked }}</strong> not marked</p><button class="oak-btn oak-btn-primary">Save {{ $session }} attendance</button></div>
            </form>@else<div class="b2-summary"><strong>{{ $present }}</strong> present · <strong>{{ $absent }}</strong> absent</div><ol class="b2-roll">@foreach($roster as $student)@php($value=$chosen[$student->id]??'Not marked')<li class="b2-pupil"><span class="b2-name"><span>{{ $loop->iteration }}</span>{{ $student->user?->name ?? $learner->word($arm).' #'.$student->id }}</span><span class="oak-status-pill {{ $value==='Present'?'oak-status-success':($value==='Absent'?'oak-status-danger':'oak-status-neutral') }}">{{ $value }}</span></li>@endforeach</ol>@endif
        @endif
    </section>
    @can('manage_attendance')@if($mayEdit&&$records->count()===$roster->count())<form method="post" action="{{ route('attendance.lock',$arm->id) }}" class="b2-lock">@csrf<input type="hidden" name="date" value="{{ $date }}"><input type="hidden" name="session" value="{{ $session }}"><button class="oak-btn oak-btn-secondary">Lock {{ $session }}</button></form>@endif @endcan
</main>@include('core._shell-end') @livewireScripts
</body></html>
