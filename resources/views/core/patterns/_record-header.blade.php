<a class="w1-back" href="{{ $backUrl }}" wire:navigate><x-icon name="chevron-left" />{{ $backLabel }}</a>
<header class="w1-record-head">
    <div><p class="ad-eyebrow">{{ $eyebrow }}</p><h1>{{ $name }}</h1><div class="w1-record-badges">@foreach($badgeItems as $badge)<span class="oak-status-pill">{{ $badge }}</span>@endforeach</div></div>
    @if(isset($action))<div>{{ $action }}</div>@endif
</header>
