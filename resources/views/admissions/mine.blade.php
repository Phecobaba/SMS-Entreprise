<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>My admission</title>@vite(['resources/css/app.css','resources/js/app.js'])</head><body>
@include('core._shell-start')
<main class="ad-page oak-dashboard candidate-dashboard">
    <header class="oak-dashboard-heading"><div><h1>My admission</h1><p>{{ $candidate->name }} &middot; {{ $candidate->status }}</p></div><span class="oak-role-pill">Candidate</span></header>
    @if(session('status'))<div class="oak-notice oak-notice-success">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="oak-notice oak-notice-danger" role="alert">{{ $errors->first() }}</div>@endif
    @if($candidate->status === 'Payment Pending')<div class="oak-notice oak-notice-warning">Registration payment is pending. Pay an issued invoice below, or contact the Bursar if no invoice appears.</div>@endif
    <div class="oak-two-col">
        <section class="oak-section"><div class="oak-section-head"><h2>Admission offer</h2></div>
            @if($candidate->offer)
                <p>@include('core._status-pill', ['status' => $candidate->offer->status]) &middot; Respond by {{ $candidate->offer->response_deadline->format('d M Y') }}</p>
                @if($candidate->offer->status === 'Pending' && ($candidate->offer->response_deadline->isToday() || $candidate->offer->response_deadline->isFuture()))<div class="w1-record-actions">@foreach(['Accepted' => 'Accept', 'Declined' => 'Decline'] as $value => $label)<form method="post" action="{{ route('admissions.mine.respond') }}">@csrf<input type="hidden" name="response" value="{{ $value }}"><button class="oak-btn {{ $value === 'Accepted' ? 'oak-btn-primary' : 'oak-btn-secondary' }}">{{ $label }} offer</button></form>@endforeach</div>@endif
            @else<div class="oak-empty"><x-icon name="info-circle" /><strong>No offer yet</strong><span>Your application status will appear here.</span></div>@endif
        </section>
        <section class="oak-section"><div class="oak-section-head"><h2>Entrance exam</h2><a class="oak-link" href="{{ route('cbt.mine') }}" wire:navigate>My exams</a></div><p>Open your scheduled entrance exam and return here to follow your admission status.</p><a class="oak-btn oak-btn-secondary" href="{{ route('cbt.mine') }}" wire:navigate>View entrance exams</a></section>
    </div>
    <div class="oak-two-col oak-section">
        <section><div class="oak-section-head"><h2>Checklist</h2></div><div class="ad-attn">@forelse($candidate->checklist as $entry)<div class="ad-attn-row"><span>{{ $entry->item->label }}</span>@include('core._status-pill', ['status' => $entry->is_complete ? 'Complete' : 'Pending'])</div>@empty<div class="oak-empty"><x-icon name="list-check" /><strong>Checklist not configured</strong></div>@endforelse</div></section>
        <section><div class="oak-section-head"><h2>Invoices</h2></div>@forelse($invoices as $invoice)<div class="oak-list-row"><span><strong>{{ $invoice->purpose }}</strong><small>₦{{ number_format($invoice->amount_kobo / 100, 2) }}</small></span><span>@include('core._status-pill', ['status' => $invoice->status]) @if($invoice->status === 'Unpaid')<form method="post" action="{{ route('payments.mine.begin', $invoice) }}">@csrf<button class="oak-btn oak-btn-primary">Pay with Paystack</button></form>@endif</span></div>@empty<div class="oak-empty"><x-icon name="wallet" /><strong>No invoice yet</strong><span>Any registration invoice will appear here.</span></div>@endforelse{{ $invoices->links() }}</section>
    </div>
    <section class="oak-section"><div class="oak-section-head"><h2>Status history</h2></div>@forelse($candidate->history as $event)<div class="oak-list-row"><span>{{ $event->to_status }}</span><time>{{ $event->changed_at->format('d M Y, H:i') }}</time></div>@empty<div class="oak-empty">No status changes yet.</div>@endforelse</section>
</main>
@include('core._shell-end') @livewireScripts</body></html>
