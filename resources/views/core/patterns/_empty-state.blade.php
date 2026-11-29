<div class="w1-empty" role="status">
    <x-icon :name="$icon ?? 'search'" />
    <strong>{{ $title }}</strong>
    <p>{{ $message }}</p>
    @if(!empty($clearUrl))<a class="oak-btn oak-btn-secondary" href="{{ $clearUrl }}">Clear filters</a>@endif
</div>
