<x-layout title="Awaiting assignment">
    <div class="panel max-w-xl space-y-5 border-t-4 border-t-teal-700">
        <div>
            <p class="page-eyebrow">Account setup</p>
            <h1 class="mt-2 text-2xl font-bold sm:text-3xl">Awaiting your assignment</h1>
            <p class="mt-3 text-sm text-slate-600">Hi {{ auth()->user()->name }}. Your facility and job determine which training and qualifications you need. An administrator can assign you directly, or you can tell them where you expect to work.</p>
        </div>
        @if ($placement?->status === 'pending')
            <div class="rounded-lg border border-slate-200 p-4">
                <p class="font-semibold">Request pending</p>
                <p>{{ $placement->facility->name }} ({{ $placement->facility->region->name }}) &middot; {{ $placement->jobRole->name }}</p>
                <p class="mt-2 text-sm text-slate-600">An administrator will review your request. You can withdraw it if you need to change your selection.</p>
            </div>
            <form method="POST" action="{{ route('onboarding.withdraw') }}">
                @csrf
                @method('DELETE')
                <button class="button-secondary" type="submit">Withdraw request</button>
            </form>
        @else
            @if ($placement?->status === 'declined')
                <div class="notice notice-error"><div><p class="font-semibold">Previous request declined</p><p class="break-words">{{ $placement->decision_note }}</p></div></div>
            @elseif ($placement?->status === 'withdrawn')
                <p class="text-sm text-slate-600">Your previous request was withdrawn.</p>
            @endif
            @if (! $canRequest || $facilities->isEmpty() || $jobs->isEmpty())
                <p class="text-sm text-slate-600">An administrator will need to complete your assignment.</p>
            @else
                <form method="POST" action="{{ route('onboarding.request') }}" class="space-y-4">
                    @csrf
                    <div>
                        <label for="facility_id">Facility</label>
                        <select class="field" id="facility_id" name="facility_id" @if($errors->has('facility_id')) aria-invalid="true" @endif required>
                            <option value="">Choose a facility</option>
                            @foreach ($regions as $region)
                                @if ($facilities->where('region_id', $region->id)->isNotEmpty())
                                    <optgroup label="{{ $region->name }}">
                                        @foreach ($facilities->where('region_id', $region->id) as $facility)
                                            <option value="{{ $facility->id }}" @selected((string) old('facility_id') === (string) $facility->id)>{{ $facility->name }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select>
                        @error('facility_id')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="job_role_id">Job</label>
                        <select class="field" id="job_role_id" name="job_role_id" @if($errors->has('job_role_id')) aria-invalid="true" @endif required>
                            <option value="">Choose a job</option>
                            @foreach ($jobs as $job)
                                <option value="{{ $job->id }}" @selected((string) old('job_role_id') === (string) $job->id)>{{ $job->name }}</option>
                            @endforeach
                        </select>
                        @error('job_role_id')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <button class="button" type="submit">Request assignment</button>
                </form>
            @endif
        @endif
        <a href="{{ route('profile') }}" class="text-link inline-block">My profile</a>
    </div>
</x-layout>
