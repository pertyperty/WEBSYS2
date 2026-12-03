<x-layout title="Reports">
<div x-data="liveFilters" @popstate.window="restore()" @click="follow($event)">
    <div class="page-heading">
        <div>
            <p class="page-eyebrow">Exports</p>
            <h1 class="text-2xl font-bold sm:text-3xl">Reports</h1>
        </div>
        <a class="button" data-filter-download :href="busy || error ? null : downloadUrl" :tabindex="busy || error ? -1 : 0" :aria-disabled="busy || !!error" :class="{ 'opacity-50': busy || error }" @click="if (busy || error) $event.preventDefault()" href="{{ route('reports.download', request()->only('type', 'facility_id', 'q')) }}"><x-icon name="download" class="size-4" />Download CSV</a>
    </div>
    <x-filter-bar :action="route('reports.index')">
        <div class="w-full sm:w-56">
            <label for="type">Report type</label>
            <select class="field" id="type" name="type">
                @foreach(['readiness' => 'Workforce readiness', 'expiry' => 'Qualification expiry', 'training' => 'Training progress', 'findings' => 'Corrective findings'] as $value => $label)
                    <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="w-full sm:w-64">
            <label for="facility_id">Facility</label>
            <select class="field" id="facility_id" name="facility_id">
                <option value="">All permitted facilities</option>
                @foreach($facilities as $facility)
                    <option value="{{ $facility->id }}" @selected((string) request('facility_id') === (string) $facility->id)>{{ $facility->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="w-full sm:w-64">
            <label for="q" x-text="reportType === 'findings' ? 'Finding title' : 'Employee name'">{{ $type === 'findings' ? 'Finding title' : 'Employee name' }}</label>
            <input class="field" id="q" name="q" autocomplete="off" type="search" placeholder="Search..." maxlength="100" value="{{ request('q') }}">
        </div>
    </x-filter-bar>
    <div data-filter-results class="scroll-mt-24" role="region" aria-label="Results" tabindex="-1" aria-busy="false" :aria-busy="busy" :class="{ 'opacity-60': busy }">
        @if(count($rows))
            @php
                $hiddenPreviewColumns = ['Employee reference', 'Region', 'Audit date', 'Assessed on'];
            @endphp
            <p class="mb-3 text-sm text-slate-500" data-filter-summary><span class="font-semibold text-slate-900">{{ count($rows) }} {{ \Illuminate\Support\Str::plural('preview row', count($rows)) }}</span> &middot; up to 25 shown; CSV includes all columns and matches.</p>
            <div class="overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/80 focus-visible:outline-2 focus-visible:outline-teal-700" role="region" aria-label="Report preview" tabindex="0">
                <table class="w-full min-w-[46rem] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr class="border-b border-slate-200">
                            @foreach($headers as $header)
                                @continue(in_array($header, $hiddenPreviewColumns, true))
                                <th scope="col" class="whitespace-nowrap px-4 py-3 font-semibold">{{ $header }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($rows as $row)
                            <tr class="hover:bg-slate-50/60">
                                @foreach($row as $column => $cell)
                                    @continue(in_array($headers[$column], $hiddenPreviewColumns, true))
                                    <td class="max-w-64 px-4 py-3.5 align-top text-slate-700">
                                        @if($headers[$column] === 'Status')
                                            <x-status-badge :status="$cell" />
                                        @else
                                            {{ $cell ?? '--' }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="sr-only" data-filter-summary>No matching report rows.</p>
            <x-empty-state title="No matching results" message="Try another report, facility, or search." icon="report"><a class="text-link" href="{{ route('reports.index') }}" @click.prevent="reset()">Clear filters</a></x-empty-state>
        @endif
    </div>
</div>
</x-layout>
