<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Attendance · Oakfield</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body>
@php($pageTitle='Attendance')
@include('core._shell-start')
<main class="oak-dashboard b2-page">
    <div class="oak-dashboard-heading"><div><h1>Attendance</h1><p>{{ auth()->user()->can('manage_attendance') ? 'Class arms in your scope' : 'Your managed classes' }} · {{ $today }} (WAT)</p></div></div>
    @if(session('status'))<div class="oak-notice oak-notice-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="oak-notice oak-notice-danger" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <div class="b2-actions">@can('view_attendance_alerts')<a href="{{ route('attendance.alerts') }}" class="oak-btn oak-btn-secondary">Attendance alerts</a>@endcan @can('manage_attendance')<a href="{{ route('academics.class-managers.index') }}" class="oak-btn oak-btn-secondary">Assign Class manager</a><a href="{{ route('attendance.settings') }}" class="oak-btn oak-btn-secondary">Sessions &amp; times</a>@endcan</div>
    @if($arms->isEmpty())<div class="oak-empty"><strong>{{ auth()->user()->can('manage_attendance') ? 'No class arms in your Section' : 'No managed class assigned' }}</strong>{{ auth()->user()->can('manage_attendance') ? 'Create a class arm before taking attendance.' : 'Ask your Head or Admin to assign you as a Class manager.' }}</div>
    @else<section class="w1-list-card"><table class="w1-list-table oak-table"><thead><tr><th>Class</th><th>Pupils</th><th>Morning</th><th>Afternoon</th><th>Class manager</th><th></th></tr></thead><tbody>
        @foreach($arms as $arm)@php($morning=$sessionStates[$arm->id]['Morning']??['label'=>'Not marked','locked'=>false])@php($afternoon=$sessionStates[$arm->id]['Afternoon']??['label'=>'Not marked','locked'=>false])
        <tr><td><strong>{{ app(\App\Modules\Academics\Services\TeacherFacingLabel::class)->arm($arm->schoolClass?->name, $arm->name) }}</strong><small>{{ $arm->schoolClass?->level?->section?->name }}</small></td><td data-label="Pupils">{{ $counts[$arm->id] ?? 0 }}</td><td data-label="Morning"><span class="oak-status-pill {{ $morning['label']==='Marked'?'oak-status-success':($morning['label']==='Not held'?'oak-status-neutral':'oak-status-warning') }}">{{ $morning['label'] }}{{ $morning['locked']?' · Locked':'' }}</span></td><td data-label="Afternoon"><span class="oak-status-pill {{ $afternoon['label']==='Marked'?'oak-status-success':($afternoon['label']==='Not held'?'oak-status-neutral':'oak-status-warning') }}">{{ $afternoon['label'] }}{{ $afternoon['locked']?' · Locked':'' }}</span></td>
        <td data-label="Class manager"><strong>{{ $arm->formTeacher?->name ?? 'No class manager' }}</strong>@can('manage_attendance')<small><a class="oak-link" href="{{ route('academics.class-managers.index', ['search' => $arm->schoolClass?->name]) }}">Assign Class manager</a></small>@endcan</td>
        <td class="w1-view">@can('mark_attendance')<a class="oak-btn oak-btn-primary" href="{{ route('attendance.day', $arm->id) }}">Open roll</a>@else<span class="ad-meta">View only</span>@endcan</td></tr>
        @endforeach
    </tbody></table></section><div class="w1-pagination">{{ $arms->links() }}</div>@endif
</main>@include('core._shell-end') @livewireScripts
</body></html>
