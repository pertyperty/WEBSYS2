<x-layout title="Review staff assignments">
    <div class="page-heading">
        <div>
            <p class="page-eyebrow">Accounts &amp; access</p>
            <h1 class="text-2xl font-bold sm:text-3xl">Review staff assignments</h1>
            <p class="page-intro">{{ number_format(count($plan)) }} accounts ready to assign across {{ number_format($groups->count()) }} facility and job combinations. No assignments have been saved.</p>
        </div>
        <a class="button-secondary" href="{{ route('admin.staff-roster') }}">Choose another roster</a>
    </div>
    <div class="max-w-3xl space-y-4">
        @if ($conflicts > 0)
            <div class="notice notice-warning"><p><strong>{{ number_format($conflicts) }} {{ Str::plural('request', $conflicts) }} {{ $conflicts === 1 ? 'differs' : 'differ' }} from the roster.</strong> Confirming assigns the placement in the roster and closes each conflicting request.</p></div>
        @endif
        <section class="panel space-y-3" aria-labelledby="roster-groups">
            <h2 id="roster-groups" class="text-lg font-semibold">Placements by facility and job</h2>
            @foreach ($groups as $group)
                @php($placement = $group->first())
                @php($groupConflicts = $group->whereNotNull('conflicting_request')->count())
                <details class="border-t border-slate-200 pt-3" @if($groupConflicts > 0 || ($groups->count() === 1 && count($plan) <= 15)) open @endif>
                    <summary class="cursor-pointer font-semibold">{{ $placement['facility'] }} ({{ $placement['region'] }}) &middot; {{ $placement['job'] }} &middot; {{ number_format($group->count()) }} staff @if ($groupConflicts > 0) &middot; {{ number_format($groupConflicts) }} to review @endif</summary>
                    <ul class="mt-2 max-h-80 space-y-1 overflow-auto p-1 text-sm" tabindex="0" aria-label="Staff in this placement">
                        @foreach ($group->sortByDesc(fn (array $row): bool => $row['conflicting_request'] !== null) as $row)
                            <li class="break-words">Row {{ $row['row'] }} &middot; {{ $row['name'] }} &middot; {{ $row['email'] }}
                                @if ($row['conflicting_request'])
                                    <span class="block font-semibold">Requested {{ $row['conflicting_request']['facility'] }} &middot; {{ $row['conflicting_request']['job'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endforeach
        </section>
        <form class="panel space-y-3" method="POST" action="{{ route('admin.staff-roster.apply') }}">
            @csrf
            <input type="hidden" name="preview" value="{{ $token }}">
            <p class="text-sm text-slate-600">Confirm the facility, job, and account list below against your approved roster. This preview expires after 15 minutes.</p>
            <button class="button" type="submit">Assign {{ number_format(count($plan)) }} staff</button>
        </form>
    </div>
</x-layout>
