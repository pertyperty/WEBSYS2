<x-layout title="Documents">
<div x-data="liveFilters" @popstate.window="restore()" @click="follow($event)">
    <div class="page-heading">
        <div>
            <p class="page-eyebrow">Credentials &amp; verification</p>
            <h1 class="text-2xl font-bold sm:text-3xl">{{ auth()->user()->role === \App\Enums\UserRole::Staff ? 'My documents' : 'Documents' }}</h1>
        </div>
        @can('submit-credentials')<a href="{{ route('credentials.create') }}" class="button"><x-icon name="plus" class="size-4" />Submit evidence</a>@endcan
    </div>
    <x-filter-bar :action="route('credentials.index')">
        <div class="w-full sm:max-w-xs"><label for="credential-search">Employee, qualification or reference</label><input id="credential-search" name="search" type="search" value="{{ request('search') }}" placeholder="Search documents..." class="field" maxlength="100" autocomplete="off"></div>
        <div class="w-full sm:w-48"><label for="status">Review status</label><select id="status" name="status" class="field"><option value="">All submissions</option>@foreach($statuses as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->value === 'pending' ? 'Awaiting review' : ucfirst($status->value) }}</option>@endforeach</select></div>
        @if($canFilterLocation)
            <div class="w-full sm:w-48">
                <label for="credential-region">Region</label>
                <select id="credential-region" name="region_id" class="field">
                    <option value="">All regions</option>
                    @foreach($regions as $region)
                        <option value="{{ $region->id }}" @selected((string) request('region_id') === (string) $region->id)>{{ $region->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-full sm:w-56">
                <label for="credential-facility">Facility</label>
                <select id="credential-facility" name="facility_id" class="field">
                    <option value="">All facilities</option>
                    @foreach($facilities as $facility)
                        <option value="{{ $facility->id }}" @selected((string) request('facility_id') === (string) $facility->id)>{{ $facility->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="w-full sm:w-48">
            <label for="credential-sort">Sort by</label>
            <select id="credential-sort" name="sort" class="field">
                <option value="newest" @selected($sort === 'newest')>Newest submitted</option>
                <option value="oldest" @selected($sort === 'oldest')>Oldest submitted</option>
                <option value="expiring_soon" @selected($sort === 'expiring_soon')>Expiring soonest</option>
                @if($canFilterLocation)
                    <option value="region" @selected($sort === 'region')>Region (A–Z)</option>
                @endif
                <option value="status" @selected($sort === 'status')>Awaiting review first</option>
            </select>
        </div>
    </x-filter-bar>
    @php
        $filtered = request()->filled('search')
            || request()->filled('status')
            || ($canFilterLocation && (request()->filled('region_id') || request()->filled('facility_id')));
    @endphp
    <div data-filter-results class="scroll-mt-24" role="region" aria-label="Results" tabindex="-1" aria-busy="false" :aria-busy="busy" :class="{ 'opacity-60': busy }">
        <x-result-summary :paginator="$documents" noun="submission" :filtered="$filtered" />
        <div class="record-list">
            @forelse($documents as $document)
                @php
                    $iconTone = match ($document->status) {
                        \App\Enums\CredentialStatus::Approved => 'row-icon-positive',
                        \App\Enums\CredentialStatus::Rejected => 'row-icon-negative',
                        default => 'row-icon-warning',
                    };
                    $isNew = $document->isNewSubmission();
                @endphp
                <a href="{{ route('credentials.show', $document) }}" class="record-row group flex flex-wrap items-center justify-between gap-4">
                    <div class="flex min-w-0 items-center gap-3.5">
                        <span class="row-icon {{ $iconTone }} hidden sm:inline-flex" aria-hidden="true"><x-icon name="document" class="size-5" /></span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-semibold text-slate-900 group-hover:text-teal-800">{{ $document->qualification->name }}</h2>
                                @if($isNew)
                                    <span class="scope-pill"><span class="status-dot" aria-hidden="true"></span>New</span>
                                @endif
                            </div>
                            <p class="mt-0.5 text-sm text-slate-500">
                                {{ $document->employee->name }}
                                @if($document->facility)
                                    &middot; {{ $document->facility->name }}@if($document->facility->region) ({{ $document->facility->region->name }})@endif
                                @endif
                                &middot; Submitted {{ $document->created_at->timezone('Asia/Manila')->format('M j, Y') }}
                                &middot; Issued {{ $document->issued_at->format('M j, Y') }}
                                @if($document->expires_at) &middot; Expires {{ $document->expires_at->format('M j, Y') }}@endif
                            </p>
                            <p class="mt-0.5 font-mono text-[11px] text-slate-400">{{ $document->reference }}</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-status-badge :status="$document->status->value" />
                        <x-icon name="arrow" class="size-4 text-slate-400 transition-colors group-hover:text-teal-800" />
                    </div>
                </a>
            @empty
                <x-empty-state :title="$filtered ? 'No submissions match your filters' : 'No submissions yet'" :message="$filtered ? 'Try another search, review status, or location.' : 'Uploaded credentials will appear here.'">
                    @if($filtered)<a class="text-link" href="{{ route('credentials.index') }}" @click.prevent="reset()">Clear filters</a>@endif
                </x-empty-state>
            @endforelse
        </div>
        <div class="mt-6">{{ $documents->links() }}</div>
    </div>
</div>
</x-layout>
