<section class="w1-filter" aria-label="Filters">
    <form method="get" action="{{ $action }}">
        <div class="w1-filter-chips" role="group" aria-label="Status">
            @foreach($statuses as $key => $label)
                <a class="w1-chip" href="{{ $statusUrls[$key] }}" @if($activeStatus === $key) aria-current="true" @endif>{{ $label }} <span>{{ $counts[$key] }}</span></a>
            @endforeach
        </div>
        <div class="w1-filter-row">
            <label class="w1-search"><span class="sr-only">Search by name</span><x-icon name="search" /><input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search by name"></label>
            <a class="oak-btn oak-btn-secondary w1-filter-open" href="#staff-filters"><x-icon name="filter" />Filters</a>
            <div class="w1-filter-sheet" id="staff-filters">
                <div class="w1-filter-sheet-card">
                    <div class="w1-filter-sheet-head"><strong>Filters</strong><a class="oak-btn oak-btn-quiet" href="#top">Close</a></div>
                    <div class="w1-filter-selects">
                        <label><span class="sr-only">Role</span><select name="role"><option value="">Role: all</option>@foreach($roles as $role)<option value="{{ $role->id }}" @selected($filters['role'] === $role->id)>{{ $role->name }}</option>@endforeach</select></label>
                        <label><span class="sr-only">Section</span><select name="section"><option value="">Section: all</option>@foreach($sections as $section)<option value="{{ $section->id }}" @selected($filters['section'] === $section->id)>{{ $section->name }}</option>@endforeach</select></label>
                    </div>
                    <input type="hidden" name="status" value="{{ $activeStatus }}">
                    <div class="w1-filter-sheet-actions"><button class="oak-btn oak-btn-primary" type="submit">Apply</button><a class="oak-btn oak-btn-secondary" href="{{ $clearUrl }}">Clear</a></div>
                </div>
            </div>
            <button class="oak-btn oak-btn-secondary w1-filter-submit" type="submit">Search</button>
            <a class="w1-filter-clear" href="{{ $clearUrl }}">Clear filters</a>
        </div>
    </form>
    <p class="w1-results-line" aria-live="polite">Showing {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }}</p>
</section>
