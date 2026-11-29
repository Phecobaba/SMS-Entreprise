@php($oakItemCurrent = request()->url() === strtok($item['url'], '?'))
@if(!empty($item['children']))
    @php($oakParentOpen = $oakItemCurrent || collect($item['children'])->contains(fn($child) => request()->url() === strtok($child['url'], '?')))
    <details class="oak-nav-parent" @if($oakParentOpen) open @endif>
        <summary @if($oakParentOpen) class="oak-active" @endif><span class="oak-nav-icon">@include('core._nav-icon', ['label' => $item['label']])</span><span>{{ $item['label'] }}</span><x-icon name="chevron-right" /></summary>
        @foreach($item['children'] as $child)<a @class(['oak-nav-child', 'oak-active' => request()->url() === strtok($child['url'], '?')]) href="{{ $child['url'] }}" wire:navigate @if(request()->url() === strtok($child['url'], '?')) aria-current="page" @endif>{{ $child['label'] }}</a>@endforeach
    </details>
@else
    <a href="{{ $item['url'] }}" wire:navigate @if(! str_contains($item['url'], '#')) wire:current="oak-active" @endif @class(['oak-active' => $oakCurrent === $item['label'] || $oakItemCurrent]) @if($oakCurrent === $item['label'] || $oakItemCurrent) aria-current="page" @endif><span class="oak-nav-icon">@include('core._nav-icon', ['label' => $item['label']])</span><span>{{ $item['label'] }}</span></a>
@endif
