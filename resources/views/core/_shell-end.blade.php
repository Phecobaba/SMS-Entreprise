@auth
@php
    $oakShell = request()->attributes->get('oakShell', []);
    extract($oakShell);
    $oakMobileItems = collect($oakMobileItems ?? []);
    $oakMoreItems = collect($oakNavItems)->filter(fn ($item) => ! $oakMobileItems->contains('url', $item['url']) || ! empty($item['children']))->values();
    $oakMoreGroups = $oakMoreItems->groupBy(fn ($item) => $item['group'] ?: 'Other');
    $oakNestedMore = $oakMoreGroups->keys()->contains(fn ($group) => $group !== 'Other');
@endphp
    </div>
</div>
<div class="oak-scrim" id="oak-more-sheet" role="dialog" aria-modal="true" aria-labelledby="oak-more-title">
    <div class="oak-sheet">
        <h2 id="oak-more-title">More</h2>
        <p class="oak-sheet-sub">{{ auth()->user()->name }}@if($oakHeaderContext) · {{ $oakHeaderContext }}@endif</p>
        @if($oakNestedMore)
            <div data-more-root>
            @foreach($oakMoreGroups as $group => $items)
                <button class="oak-list-row oak-more-row" type="button" data-more-group="{{ Str::slug($group) }}"><span>{{ $group }}</span><x-icon name="chevron-right" /></button>
            @endforeach
            </div>
            @foreach($oakMoreGroups as $group => $items)
                <div data-more-panel="{{ Str::slug($group) }}" hidden>
                    <button class="oak-list-row oak-more-row oak-more-back" type="button" data-more-back><span><x-icon name="chevron-left" />Back</span></button>
                    <h3>{{ $group }}</h3>
                    @foreach($items as $item)
                        @if(empty($item['children']))
                            <a class="oak-list-row oak-more-row" href="{{ $item['url'] }}" wire:navigate><span><span class="oak-more-icon">@include('core._nav-icon', ['label' => $item['label']])</span>{{ $item['label'] }}</span><x-icon name="chevron-right" /></a>
                        @else
                            @foreach($item['children'] as $child)<a class="oak-list-row oak-more-row" href="{{ $child['url'] }}" wire:navigate><span>{{ $child['label'] }}</span><x-icon name="chevron-right" /></a>@endforeach
                        @endif
                    @endforeach
                </div>
            @endforeach
        @else
            @foreach($oakMoreItems as $item)
                @if(empty($item['children']))<a class="oak-list-row oak-more-row" href="{{ $item['url'] }}" wire:navigate><span><span class="oak-more-icon">@include('core._nav-icon', ['label' => $item['label']])</span>{{ $item['label'] }}</span><x-icon name="chevron-right" /></a>
                @else @foreach($item['children'] as $child)<a class="oak-list-row oak-more-row" href="{{ $child['url'] }}" wire:navigate><span>{{ $child['label'] }}</span><x-icon name="chevron-right" /></a>@endforeach @endif
            @endforeach
        @endif
        @if($oakIsStudent || $oakIsParent)
            <a class="oak-list-row oak-more-row" href="{{ route('profile.mine', $oakIsParent && $oakStudentQuery ? ['student' => $oakStudentQuery] : []) }}" wire:navigate><span><span class="oak-more-icon"><x-icon name="user" /></span>My profile</span><x-icon name="chevron-right" /></a>
        @endif
        @if($oakIsStaff)
            <a class="oak-list-row oak-more-row" href="{{ route('account.show') }}" wire:navigate><span><span class="oak-more-icon"><x-icon name="user" /></span>Account</span><x-icon name="chevron-right" /></a>
        @endif
        <form method="post" action="{{ route('logout') }}">@csrf<button class="oak-list-row oak-more-row oak-more-signout" type="submit"><span><span class="oak-more-icon"><x-icon name="logout" /></span>Sign out</span></button></form>
        <div class="oak-sheet-actions"><button class="oak-btn oak-btn-quiet" type="button" data-close-sheet>Close</button></div>
    </div>
</div>
@endauth
