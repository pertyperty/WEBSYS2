<x-layout title="People">
<div x-data="liveFilters" @popstate.window="restore()" @click="follow($event)">
    <div class="page-heading">
        <div>
            <p class="page-eyebrow">Workforce readiness</p>
            <h1 class="text-2xl font-bold sm:text-3xl">People</h1>
            <p class="page-intro">Compliance statuses are system-calculated from assigned requirements; they do not independently authorize deployment.</p>
        </div>
        <a class="button-secondary" href="{{ route('qualification-matrix') }}"><x-icon name="matrix" class="size-4" />Qualification matrix</a>
    </div>
    <x-filter-bar :action="route('employees.index')">
        <div class="w-full sm:max-w-xs"><label for="employee-search">Name, job or facility</label><input id="employee-search" name="search" type="search" value="{{ request('search') }}" placeholder="Search people..." class="field" maxlength="100" autocomplete="off"></div>
        <div class="w-full sm:w-56"><label for="status">Compliance status</label><select class="field" id="status" name="status"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach</select></div>
        <div class="w-full sm:w-60"><label for="facility_id">Facility</label><select class="field" id="facility_id" name="facility_id"><option value="">All assigned facilities</option>@foreach($facilities as $facility)<option value="{{ $facility->id }}" @selected((string) request('facility_id') === (string) $facility->id)>{{ $facility->name }}</option>@endforeach</select></div>
    </x-filter-bar>
    @php
        $filtered = request()->filled('search') || request()->filled('facility_id') || request()->filled('status');
    @endphp
    <div data-filter-results class="scroll-mt-24" role="region" aria-label="Results" tabindex="-1" aria-busy="false" :aria-busy="busy" :class="{ 'opacity-60': busy }">
        <x-result-summary :paginator="$employees" noun="employee" :filtered="$filtered" />
        <div class="record-list">
            @forelse($employees as $employee)
                @php
                    $result = $assessments[$employee->id];
                    $iconTone = match ($result['status']) {
                        'eligible' => 'row-icon-positive',
                        'not_eligible' => 'row-icon-negative',
                        default => 'row-icon-warning',
                    };
                @endphp
                <a href="{{ route('employees.show', $employee) }}" class="record-row group flex flex-wrap items-center justify-between gap-4">
                    <div class="flex min-w-0 items-center gap-3.5">
                        <span class="row-icon {{ $iconTone }} hidden rounded-full text-sm font-bold sm:inline-flex" aria-hidden="true">{{ mb_strtoupper(mb_substr($employee->name, 0, 1)) }}</span>
                        <div class="min-w-0">
                            <h2 class="font-semibold text-slate-900 group-hover:text-teal-800">{{ $employee->name }}</h2>
                            <p class="mt-0.5 text-sm text-slate-500">{{ $employee->jobRole?->name ?? 'No job' }} &middot; {{ $employee->facility?->name ?? 'No facility' }}</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        @if($result['required_count'] > 0 && $result['percentage'] !== null)
                            <div class="flex items-center gap-2">
                                <div class="progress-track hidden w-16 sm:flex" aria-hidden="true">
                                    <span class="{{ $result['status'] === 'eligible' ? 'progress-fill-positive' : 'progress-fill-negative' }}" style="width: {{ number_format($result['percentage'], 0) }}%"></span>
                                </div>
                                <span class="text-xs font-semibold text-slate-600 tabular-nums">{{ $result['satisfied_count'] }}/{{ $result['required_count'] }} met</span>
                            </div>
                        @endif
                        <x-status-badge :status="$result['status']" :label="\App\Enums\ComplianceStatus::from($result['status'])->label()" />
                        @if(! $employee->is_active)<x-status-badge status="inactive" />@endif
                        <x-icon name="arrow" class="size-4 text-slate-400 transition-colors group-hover:text-teal-800" />
                    </div>
                </a>
            @empty
                <x-empty-state :title="$filtered ? 'No employees match your filters' : 'No employees in your assigned scope.'" :message="$filtered ? 'Try a different search, status, or facility.' : 'Assigned employees will appear here.'">
                    @if($filtered)<a class="text-link" href="{{ route('employees.index') }}" @click.prevent="reset()">Clear filters</a>@endif
                </x-empty-state>
            @endforelse
        </div>
        <div class="mt-6">{{ $employees->links() }}</div>
    </div>
</div>
</x-layout>
