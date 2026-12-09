<x-layout title="Qualifications">
    
    {{-- Page Heading --}}
    <div class="page-heading">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                Qualifications
            </h1>
            <p class="page-intro">
                Manage required credentials, expiry rules, and training requirements.
            </p>
        </div>

        @can('manage-organization')
            <a href="{{ route('qualifications.create') }}" class="button">
                <x-icon name="plus" class="size-4" />
                Add qualification
            </a>
        @endcan
    </div>

    {{-- Qualifications List --}}
    <div class="record-list">

        @forelse($qualifications as $record)

            <section class="record-row flex flex-col gap-4 transition-colors hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between">

                {{-- Qualification Information --}}
                <div class="min-w-0 flex-1">

                    <h2 class="text-base font-semibold text-slate-900 sm:text-lg">
                        {{ $record->name }}
                    </h2>

                    <p class="mt-1 text-sm text-slate-600">
                        {{ $record->safetyDomain->name }}
                    </p>

                    {{-- Requirement Details --}}
                    <div class="mt-3 flex flex-wrap gap-2">

                        <span class="inline-flex items-center rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700">
                            Expiry:
                            <span class="ml-1 font-semibold">
                                {{ $record->requires_expiry ? 'Required' : 'Optional' }}
                            </span>
                        </span>

                        <span class="inline-flex items-center rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700">
                            Training:
                            <span class="ml-1 font-semibold">
                                {{ $record->requires_training ? 'Required' : 'Not required' }}
                            </span>
                        </span>

                    </div>
                </div>

                {{-- Status and Actions --}}
                <div class="flex flex-wrap items-center gap-4 sm:justify-end">

                    <div class="flex w-24 shrink-0 justify-start">
                        <x-status-badge
                            :status="$record->is_active ? 'active' : 'inactive'"
                        />
                    </div>

                    @can('manage-organization')
                        <a
                            href="{{ route('qualifications.edit', $record) }}"
                            class="inline-flex min-h-11 items-center justify-center rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:border-teal-300 hover:bg-teal-50 hover:text-teal-800"
                        >
                            Edit
                        </a>
                    @endcan

                </div>

            </section>

        @empty

            <x-empty-state
                title="No qualifications yet"
                message="Add a qualification to define required credentials and training requirements."
            />

        @endforelse

    </div>

    {{-- Pagination --}}
    <div class="mt-6">
        {{ $qualifications->links() }}
    </div>

</x-layout>
