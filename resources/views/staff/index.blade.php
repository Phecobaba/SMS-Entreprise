<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Staff HR</title>@vite(['resources/css/app.css','resources/js/app.js'])</head><body id="top">
@include('core._shell-start')
<main class="ad-page w1-page">
    <header class="ad-page-head"><div><p class="ad-eyebrow">People</p><h1>Staff HR</h1><p>Employment records, salary history and private staff information.</p></div><div class="ad-actions">@can('create_staff')<a class="oak-btn oak-btn-secondary" href="{{ route('staff.imports.create') }}">Upload staff</a>@endcan<a class="oak-btn oak-btn-primary" href="#add-employment-record"><x-icon name="plus" />Add employment record</a></div></header>
    @if(session('status'))<div class="oak-notice oak-notice-success">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="oak-notice oak-notice-danger" role="alert">{{ $errors->first() }}</div>@endif
    @php
        $filterQuery = array_filter(['q' => $filters['q'], 'role' => $filters['role'], 'section' => $filters['section']], fn ($value) => $value !== null && $value !== '');
        $statusUrls = collect(['active' => 'Active', 'exited' => 'Exited', 'disabled' => 'Disabled'])->mapWithKeys(fn ($label, $key) => [$key => route('staff.index', [...$filterQuery, 'status' => $key])]);
    @endphp
    @include('core.patterns._filter-bar', [
        'action' => route('staff.index'), 'statuses' => ['active' => 'Active', 'exited' => 'Exited', 'disabled' => 'Disabled'],
        'statusUrls' => $statusUrls, 'activeStatus' => $status, 'counts' => $statusCounts,
        'filters' => $filters, 'roles' => $roles, 'sections' => $sections, 'clearUrl' => route('staff.index'), 'paginator' => $staff,
    ])
    <section class="w1-list-card" aria-label="Employment records">
        @if($staff->isEmpty())
            @include('core.patterns._empty-state', ['title' => 'Nothing matches these filters.', 'message' => 'Try another name, role, Section or status.', 'clearUrl' => route('staff.index')])
        @else
            <div class="oak-table-scroll"><table class="oak-table w1-list-table"><thead><tr><th>Name</th><th>Role</th><th>Works in</th><th>Head of</th><th>Status</th><th><span class="sr-only">Action</span></th></tr></thead><tbody>
            @foreach($staff as $person)
                @php
                    $displayStatus = $person->status !== 'Active' ? 'Exited' : ($person->user->status === \App\Modules\Core\Models\User::STATUS_DISABLED ? 'Disabled' : 'Active');
                    $showParams = ['staff' => $person, ...request()->only(['status','q','role','section'])];
                @endphp
                <tr><td data-label="Name"><strong>{{ $person->user->name }}</strong></td><td data-label="Role">{{ $person->user->roles->pluck('name')->join(', ') ?: $person->role_title }}</td><td data-label="Works in">{{ $person->user->sections->pluck('name')->join(', ') ?: 'None' }}</td><td data-label="Head of">{{ $person->user->headSections->pluck('name')->join(', ') ?: 'None' }}</td><td data-label="Status">@include('core._status-pill', ['status' => $displayStatus])</td><td class="w1-view"><a class="oak-btn oak-btn-secondary" href="{{ route('staff.show', $showParams) }}" wire:navigate aria-label="View {{ $person->user->name }}">View</a></td></tr>
            @endforeach
            </tbody></table></div>
        @endif
    </section>
    <div class="w1-pagination">{{ $staff->links() }}</div>
    <section class="ad-card w1-add-card" id="add-employment-record"><div class="ad-card-head"><div><h2>Add employment record</h2><p>Create the sign-in account first, then add the person's employment details here.</p></div></div>
        <form method="post" action="{{ route('staff.store') }}" class="hr-form">@csrf
            <div class="grid gap-2" x-data="{ query: '', selected: @js($selectedUser), results: [], message: '', async search() { this.selected = null; if (this.query.trim().length < 2) { this.results = []; this.message = 'Enter at least 2 characters.'; return; } const response = await fetch(@js(route('staff.accounts.search')) + '?q=' + encodeURIComponent(this.query), { headers: { Accept: 'application/json' } }); if (!response.ok) { this.results = []; this.message = 'Staff search is unavailable. Try again.'; return; } const data = await response.json(); this.results = data.results; this.message = this.results.length ? '' : 'No matching staff accounts.'; } }">
                <label>Staff account search<input type="search" x-model="query" @input.debounce.300ms="search" placeholder="Name or email" autocomplete="off"></label><input type="hidden" name="user_id" :value="selected?.id || ''" required>
                <p x-show="selected" class="rounded border border-green-300 bg-green-50 p-3"><strong x-text="selected?.name"></strong> <span x-text="selected?.role"></span> <button type="button" class="oak-link min-h-11 px-2" @click="selected=null; query=''; results=[]">Change</button></p>
                <div x-show="!selected && results.length" class="grid max-h-56 overflow-y-auto rounded border" role="listbox"><template x-for="account in results" :key="account.id"><button type="button" class="min-h-11 border-b px-3 text-left last:border-0" @click="selected=account; results=[]"><strong x-text="account.name"></strong> <span class="text-sm text-slate-500" x-text="account.role"></span></button></template></div><p class="text-sm text-slate-600" x-show="!selected && message" x-text="message"></p>
            </div>
            <label>Role title<input name="role_title" value="{{ old('role_title') }}" required></label><label>Contract type<input name="contract_type" value="{{ old('contract_type') }}" required></label><label>Employment date<input type="date" name="employment_date" value="{{ old('employment_date') }}" required></label><button class="oak-btn oak-btn-primary" type="submit">Add employment record</button>
        </form>
    </section>
</main>
@include('core._shell-end') @livewireScripts</body></html>
