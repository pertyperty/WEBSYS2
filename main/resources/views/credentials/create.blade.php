<x-layout title="Submit evidence">
    <a href="{{ route('credentials.index') }}" class="back-link"><x-icon name="arrow-left" class="size-4" />Documents</a>
    <div class="page-heading mt-3">
        <div><h1 class="text-2xl font-bold sm:text-3xl">Submit evidence</h1></div>
    </div>
    @php
        $today = now('Asia/Manila')->toDateString();
        $formState = [
            'qualificationId' => (string) old('qualification_id', request('qualification', '')),
            'enrollmentId' => (string) old('employee_training_id', ''),
            'issuedAt' => old('issued_at', ''),
            'qualifications' => $qualifications->map(fn ($qualification) => $qualification->only(['id', 'requires_expiry', 'requires_training'])),
            'enrollments' => $enrollments->map(fn ($enrollment) => ['id' => $enrollment->id, 'qualification_id' => $enrollment->trainingCourse->qualification_id]),
        ];
    @endphp
    <form method="POST" action="{{ route('credentials.store') }}" enctype="multipart/form-data" class="panel max-w-2xl space-y-5" x-data="evidenceForm(@js($formState))">
        @csrf
        <div>
            <label for="qualification_id">Qualification</label>
            <select id="qualification_id" name="qualification_id" class="field" required x-model="qualificationId" @change="changeQualification()">
                <option value="" disabled @selected(! old('qualification_id', request('qualification')))>Select a qualification</option>
                @foreach($qualifications as $qualification)
                    <option value="{{ $qualification->id }}" @selected(old('qualification_id', request('qualification')) == $qualification->id)>{{ $qualification->name }} ({{ $qualification->safetyDomain->name }})</option>
                @endforeach
            </select>
            @error('qualification_id')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div x-show="requiresTraining" x-cloak>
            <label for="employee_training_id">Training enrollment</label>
            <select id="employee_training_id" name="employee_training_id" class="field" x-model="enrollmentId" :disabled="!requiresTraining" :required="requiresTraining" aria-describedby="enrollment-help">
                <option value="" disabled @selected(! old('employee_training_id'))>Select your enrollment</option>
                @foreach($enrollments as $enrollment)
                    <option value="{{ $enrollment->id }}" x-show="qualificationId == '{{ $enrollment->trainingCourse->qualification_id }}'" :disabled="qualificationId != '{{ $enrollment->trainingCourse->qualification_id }}'" @selected(old('employee_training_id') == $enrollment->id)>{{ $enrollment->trainingCourse->title }} ({{ ucfirst($enrollment->status->value) }})</option>
                @endforeach
            </select>
            <p id="enrollment-help" class="field-help">Requires completed training before approval.</p>
            <p class="notice notice-warning mt-3" x-show="matchingEnrollments.length === 0">No enrollment found for this qualification. <a href="{{ route('training-courses.index') }}" class="font-semibold underline">Browse courses</a></p>
            @error('employee_training_id')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <div class="field-label-row">
                    <label for="issued_at">Issue date</label>
                    <button type="button" class="field-action" @click="issuedAt = @js($today)">Today</button>
                </div>
                <input id="issued_at" name="issued_at" type="date" value="{{ old('issued_at') }}" x-model="issuedAt" max="{{ $today }}" class="field" @if($errors->has('issued_at')) aria-invalid="true" @endif required>
                @error('issued_at')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <div class="field-label-row">
                    <label for="expires_at">Expiry date <span class="font-normal text-slate-500" x-show="!requiresExpiry">(optional)</span></label>
                </div>
                <input id="expires_at" name="expires_at" type="date" value="{{ old('expires_at') }}" :required="requiresExpiry" :min="issuedAt" class="field" @if($errors->has('expires_at')) aria-invalid="true" @endif>
                @error('expires_at')<p class="field-error">{{ $message }}</p>@enderror
            </div>
        </div>
        <div x-data="{ fileName: '', fileSize: '', tooLarge: false, maxBytes: {{ (int) $maxUploadKiB * 1024 }} }">
            <label for="file">Evidence file</label>
            <input id="file" name="file" type="file" accept="application/pdf,image/jpeg,image/png" class="field" @if($errors->has('file')) aria-invalid="true" @endif required aria-describedby="file-help"
                @change="const f = $event.target.files?.[0]; fileName = f?.name ?? ''; fileSize = f ? (f.size >= 1048576 ? (f.size / 1048576).toFixed(2) + ' MiB' : Math.max(1, Math.round(f.size / 1024)) + ' KiB') : ''; tooLarge = Boolean(f && f.size > maxBytes)">
            <p id="file-help" class="field-help">PDF, JPEG, or PNG &middot; max {{ number_format($maxUploadKiB / 1024, 1) }} MiB.</p>
            <p class="mt-2 text-xs font-medium text-teal-900" x-show="fileName && !tooLarge" x-cloak>Selected: <span x-text="fileName"></span> (<span x-text="fileSize"></span>)</p>
            <p class="field-error" x-show="tooLarge" x-cloak role="alert">This file (<span x-text="fileSize"></span>) exceeds the {{ number_format($maxUploadKiB / 1024, 1) }} MiB limit.</p>
            @error('file')<p class="field-error">{{ $message }} Re-select your file to try again.</p>@enderror
        </div>
        <div class="flex flex-wrap items-center gap-3 pt-1">
            <button type="submit" class="button">Submit for review<x-icon name="arrow" class="size-4" /></button>
            <a href="{{ route('credentials.index') }}" class="button-secondary">Cancel</a>
        </div>
    </form>
</x-layout>
