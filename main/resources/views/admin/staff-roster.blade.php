<x-layout title="Import staff assignments">
    <div class="page-heading">
        <div>
            <p class="page-eyebrow">Accounts &amp; access</p>
            <h1 class="text-2xl font-bold sm:text-3xl">Import staff assignments</h1>
            <p class="page-intro">Use your approved roster to assign up to 1,000 registered staff in one batch.</p>
        </div>
        <a class="button-secondary" href="{{ route('admin.users') }}">All accounts</a>
    </div>
    <div class="max-w-3xl space-y-4">
        <section class="panel space-y-3">
            <h2 class="text-lg font-semibold">1. Prepare your roster</h2>
            <p class="text-sm text-slate-600">Add one row per active, unassigned staff account. Match the registration email exactly and use the IDs below. Save the file as a comma-separated CSV. Leave names and passwords out.</p>
            <a class="button-secondary" href="{{ route('admin.staff-roster.template') }}">Download CSV template</a>
            <details class="border-t border-slate-200 pt-3">
                <summary class="cursor-pointer font-semibold">Look up facility and job IDs</summary>
                <h3 class="mt-4 font-semibold">Facilities by region</h3>
                <ul class="mt-2 space-y-1 text-sm">
                    @forelse ($facilities as $facility)
                        <li><code>{{ $facility->id }}</code> &middot; {{ $facility->region->name }} &middot; {{ $facility->name }}</li>
                    @empty
                        <li>No active facilities in active regions.</li>
                    @endforelse
                </ul>
                <h3 class="mt-4 font-semibold">Jobs</h3>
                <ul class="mt-2 space-y-1 text-sm">
                    @forelse ($jobs as $job)
                        <li><code>{{ $job->id }}</code> &middot; {{ $job->name }}</li>
                    @empty
                        <li>No active jobs.</li>
                    @endforelse
                </ul>
            </details>
        </section>
        <form class="panel space-y-4" enctype="multipart/form-data" method="POST" action="{{ route('admin.staff-roster.preview') }}">
            @csrf
            <h2 class="text-lg font-semibold">2. Upload and preview</h2>
            <div>
                <label for="roster">Staff roster CSV</label>
                <input class="field" id="roster" name="roster" type="file" accept=".csv,text/csv" aria-describedby="roster-help" @if($errors->has('roster')) aria-invalid="true" @endif required>
                <p class="field-help" id="roster-help">Up to 1,000 staff rows and 512 KB. You can review every placement before saving.</p>
                @error('roster')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <button class="button" type="submit">Preview assignments</button>
        </form>
    </div>
</x-layout>
