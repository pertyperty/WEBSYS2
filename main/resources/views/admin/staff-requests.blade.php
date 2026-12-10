<x-layout title="Staff assignment requests">
    <div class="page-heading">
        <div>
            <p class="page-eyebrow">Accounts &amp; access</p>
            <h1 class="text-2xl font-bold sm:text-3xl">Staff assignment requests</h1>
            <p class="page-intro">Check the requested facility and job against your staff roster before approving.</p>
        </div>
        <a class="button-secondary" href="{{ route('admin.users') }}">All accounts</a>
    </div>
    <div class="max-w-3xl space-y-4">
        @forelse ($placements as $placement)
            <article class="panel space-y-3" aria-labelledby="request-{{ $placement->id }}">
                <div>
                    <h2 class="font-semibold" id="request-{{ $placement->id }}">{{ $placement->user->name }}</h2>
                    <p class="break-all text-sm text-slate-600">{{ $placement->user->email }}</p>
                    <p class="mt-2 text-sm">{{ $placement->facility->name }} ({{ $placement->facility->region->name }}) &middot; {{ $placement->jobRole->name }}</p>
                    <p class="text-sm text-slate-600">Pending since {{ $placement->created_at->format('M j, Y') }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <form method="POST" action="{{ route('admin.staff-requests.decide', $placement) }}">
                        @csrf
                        @method('PATCH')
                        <button class="button" name="decision" value="approve" type="submit">Approve assignment</button>
                    </form>
                    <a class="button-secondary" href="{{ route('admin.users', ['search' => $placement->user->email]) }}">Open account to correct</a>
                </div>
                <details class="border-t border-slate-200 pt-3" @if(old('request_id') == $placement->id && $errors->has('note')) open @endif>
                    <summary class="cursor-pointer font-semibold">Decline with a reason</summary>
                    <form class="mt-3 space-y-3" method="POST" action="{{ route('admin.staff-requests.decide', $placement) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="request_id" value="{{ $placement->id }}">
                        <label for="note-{{ $placement->id }}">Reason shown to staff</label>
                        <textarea class="field" id="note-{{ $placement->id }}" name="note" maxlength="500" @if(old('request_id') == $placement->id && $errors->has('note')) aria-invalid="true" @endif required>{{ old('request_id') == $placement->id ? old('note') : '' }}</textarea>
                        @if(old('request_id') == $placement->id) @error('note')<p class="field-error">{{ $message }}</p>@enderror @endif
                        <button class="button-secondary" type="submit" name="decision" value="decline">Decline request</button>
                    </form>
                </details>
            </article>
        @empty
            <p class="panel">No staff assignment requests are waiting for review.</p>
        @endforelse
        {{ $placements->links() }}
    </div>
</x-layout>
