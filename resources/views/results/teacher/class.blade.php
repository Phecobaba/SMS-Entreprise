<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>My class · {{ $armLabel }}</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="teacher-results-page">
@php($pageTitle='My class')
@include('core._shell-start')
<main class="oak-dashboard b2-page">
    <a class="w1-back" href="{{ route('results.index') }}">← My classes and subjects</a>
    <div class="oak-dashboard-heading"><div><p class="tr-eyebrow">Class manager · own arm only{{ $term ? ' · '.$termLabel : '' }}</p><h1>{{ $armLabel }} report cards</h1><p>Only approved, compiled report cards are shown.</p></div>@if($term)<span class="oak-status-pill oak-status-success">{{ $cards->total() }} cards ready</span>@endif</div>
    @if(!$term)<div class="oak-empty"><strong>No current term is configured</strong>Approved results will appear after the school office configures the current term.</div>
    @elseif($cards->isEmpty())<div class="oak-empty"><strong>No approved report cards yet</strong>Your class's cards will appear after every required result is approved and the card is compiled.</div>
    @else<section class="w1-list-card"><table class="w1-list-table oak-table"><thead><tr><th>{{ $learnerTerm }}</th><th>Approved subjects</th><th>Card</th><th></th></tr></thead><tbody>@foreach($cards as $card)<tr><td><strong>{{ $studentNames[$card->student_id] ?? $learnerTerm.' #'.$card->student_id }}</strong></td><td data-label="Approved subjects">{{ $approvedCounts[$card->student_id] ?? 0 }} {{ Str::plural('subject', $approvedCounts[$card->student_id] ?? 0) }}</td><td data-label="Card"><span class="oak-status-pill oak-status-success">Compiled</span></td><td class="w1-view"><a class="oak-btn oak-btn-secondary" href="{{ route('results.cards.show', $card->id) }}">View card</a></td></tr>@endforeach</tbody></table></section><div class="w1-pagination">{{ $cards->links() }}</div>@endif
</main>
@include('core._shell-end') @livewireScripts
</body></html>
