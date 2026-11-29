@php
    $authFullLogo = asset('images/brand/oakfield_logo_transparent_full.png');
    $authMark = asset('images/brand/oakfield_mark_transparent.png');
@endphp
<div class="lg-brand" style="--oak-auth-photo:url('{{ asset('images/landing/00_HERO_owner_pick_building_exterior-1200.webp') }}')">
    <img class="lg-lockup" src="{{ $authFullLogo }}" alt="Oakfield International School">
</div>
<div class="lg-top">
    <img class="oak-brand-mark" src="{{ $authMark }}" alt="Oakfield International School">
</div>
