@auth
@php
    $oakNavigation = app(\App\Modules\Core\Services\AppNavigation::class);
    $oakNavItems = $oakNavigation->items(auth()->user());
    $oakProfile = app(\App\Modules\Core\Services\CurrentSchoolProfile::class)->landingPage();
    $oakBrandFull = asset('images/brand/oakfield_logo_transparent_full.png');
    $oakBrandMark = asset('images/brand/oakfield_mark_transparent.png');
    $oakStaffKind = $oakNavigation->staffKind(auth()->user());
    $oakPortalContext = $oakStaffKind ? null : app(\App\Modules\Portals\Services\PortalContext::class)->for(request());
    $oakIsStudent = ($oakPortalContext['kind'] ?? null) === 'student';
    $oakIsParent = ($oakPortalContext['kind'] ?? null) === 'parent';
    $oakStudentQuery = $oakPortalContext['student_id'] ?? null;
    $oakIsCandidate = ! $oakStaffKind && ! $oakIsStudent && ! $oakIsParent
        && (bool) app(\App\Modules\Admissions\Services\AdmissionPipeline::class)->candidateForUser(auth()->user());
    $oakDenseNav = $oakStaffKind === 'admin';
    $oakShowGroups = collect($oakNavItems)->contains(fn ($item) => filled($item['group'] ?? null));
    $oakUnread = app(\App\Modules\Notifications\Services\InAppNotifications::class)->unreadCount(auth()->user());
    $oakResultAttention = app(\App\Modules\Results\Services\ResultAttention::class)->for(auth()->user());
    $oakBellCount = $oakUnread + ($oakResultAttention['count'] ?? 0);
    $oakIsStaff = ! $oakIsStudent && ! $oakIsParent && ! $oakIsCandidate;
    $oakMobileItems = $oakNavigation->mobileItems(auth()->user(), $oakNavItems);
    $oakCurrent = request()->routeIs('cbt.mine') ? 'Exams' : (request()->routeIs('dashboard') ? 'Dashboard' : null);
    $oakHeaderTitle = $pageTitle ?? 'Hi, '.auth()->user()->name;
    $oakHeaderContext = $pageContext ?? (($overview['selected']['class'] ?? null) ?: null);
    request()->attributes->set('oakShell', compact('oakNavItems', 'oakPortalContext', 'oakIsStudent', 'oakIsParent', 'oakIsCandidate', 'oakStudentQuery', 'oakUnread', 'oakBellCount', 'oakIsStaff', 'oakMobileItems', 'oakHeaderContext'));
@endphp
<div class="oak-app-shell {{ $oakDenseNav ? 'oak-app-shell-dense' : '' }}" @if($oakDenseNav) data-dense @endif>
    @persist('oak-header')
    <header class="oak-header">
        <div class="oak-header-top">
            <button class="oak-menu-button" type="button" data-sidebar-open aria-controls="oak-sidebar" aria-expanded="false" aria-label="Open menu"><x-icon name="menu" /></button>
            <a class="oak-brand" href="{{ route('dashboard', $oakIsParent && $oakStudentQuery ? ['student' => $oakStudentQuery] : []) }}" wire:navigate>
                <img class="oak-brand-lockup" src="{{ $oakBrandFull }}" alt="Oakfield International School">
                <img class="oak-brand-mark" src="{{ $oakBrandMark }}" alt="Oakfield International School">
            </a>
            <a class="oak-bell" href="{{ route('notifications.index', $oakIsParent && $oakStudentQuery ? ['student' => $oakStudentQuery] : []) }}" wire:navigate aria-label="Items waiting{{ $oakBellCount ? ', '.$oakBellCount : '' }}"><x-icon name="bell" />@if($oakBellCount)<b aria-hidden="true">{{ $oakBellCount > 99 ? '99+' : $oakBellCount }}</b>@endif</a>
        </div>
        <div class="oak-header-intro"><strong>{{ $oakHeaderTitle }}</strong>@if($oakHeaderContext)<span>{{ $oakHeaderContext }}</span>@endif</div>
    </header>
    @endpersist
    <aside class="oak-sidebar" id="oak-sidebar" aria-label="Main navigation">
        <div class="oak-sidebar-head"><a class="oak-brand oak-sidebar-brand" href="{{ route('dashboard', $oakIsParent && $oakStudentQuery ? ['student' => $oakStudentQuery] : []) }}" wire:navigate>
                <img class="oak-brand-lockup" src="{{ $oakBrandFull }}" alt="Oakfield International School">
            </a><button class="oak-sidebar-close" type="button" data-sidebar-close aria-label="Close menu"><x-icon name="x" /></button></div>
        <nav class="oak-sidebar-links">
            @foreach(collect($oakNavItems)->whereNull('group') as $item)
                @include('core._nav-item', ['item' => $item, 'oakCurrent' => $oakCurrent])
            @endforeach
            @foreach(collect($oakNavItems)->filter(fn($item) => filled($item['group'] ?? null))->groupBy('group') as $group => $groupItems)
                @php($oakGroupOpen = $groupItems->contains(fn($item) => request()->url() === strtok($item['url'], '?') || collect($item['children'] ?? [])->contains(fn($child) => request()->url() === strtok($child['url'], '?'))))
                <details class="oak-nav-section" @if($oakGroupOpen) open @endif>
                    <summary class="oak-nav-group"><span>{{ $group }}</span><x-icon name="chevron-right" /></summary>
                    <div class="oak-nav-section-items">@foreach($groupItems as $item)@include('core._nav-item', ['item' => $item, 'oakCurrent' => $oakCurrent])@endforeach</div>
                </details>
            @endforeach
        </nav>
        <div class="oak-sidebar-foot">
            @if($oakIsStaff)<a href="{{ route('account.show') }}" wire:navigate><x-icon name="user" /><span>Account</span></a>@endif
            @if($oakIsStudent || $oakIsParent)<a href="{{ route('profile.mine', $oakIsParent && $oakStudentQuery ? ['student' => $oakStudentQuery] : []) }}" wire:navigate><x-icon name="user" /><span>My profile</span></a>@endif
            <form method="post" action="{{ route('logout') }}">@csrf<button type="submit"><x-icon name="logout" /><span>Sign out</span></button></form>
        </div>
    </aside>
    <button class="oak-sidebar-scrim" type="button" data-sidebar-close aria-label="Close menu"></button>
    @persist('oak-mobile-tabs')
    <nav class="oak-mobile-tabs" aria-label="Mobile navigation">
        @foreach($oakMobileItems as $item)
            <a href="{{ $item['url'] }}" wire:navigate @if(! str_contains($item['url'], '#')) wire:current="oak-active" @endif @if($oakCurrent === $item['label']) aria-current="page" @endif><span class="oak-tab-icon">@include('core._nav-icon', ['label' => $item['label']])</span><span>{{ $item['mobile_label'] ?? $item['label'] }}</span></a>
        @endforeach
        <button type="button" data-open-sheet="oak-more-sheet"><span class="oak-tab-icon"><x-icon name="dots" /></span><span>More</span></button>
    </nav>
    @endpersist
    <div class="oak-content">
        <div class="oak-result-attention-mobile"><x-result-attention :attention="$oakResultAttention" /></div>
@endauth
