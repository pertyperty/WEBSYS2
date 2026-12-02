<x-layout title="External API access">
    <div class="page-heading">
        <div>
            <p class="page-eyebrow">Integrations &amp; verification</p>
            <h1 class="text-2xl font-bold sm:text-3xl">External API access</h1>
            <p class="page-intro">Issue read-only bearer tokens for external services, partner systems, or regional auditors.</p>
        </div>
        <a class="button-secondary" href="{{ route('admin.users') }}">Manage accounts</a>
    </div>
    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">
        <div class="min-w-0 space-y-6">
            <section>
                <h2 class="mb-3 text-base font-semibold">Issued API tokens</h2>
                <div class="record-list">
                    @forelse($tokens as $token)
                        @php
                            $isExternalService = in_array('external:service', $token->abilities ?? [], true);
                            $regionName = $token->region_id ? ($tokenRegions[$token->region_id] ?? 'Region #'.$token->region_id) : 'All active regions';
                            $expired = $token->expires_at?->isPast();
                        @endphp
                        <article class="record-row flex flex-wrap items-center justify-between gap-4">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="row-icon {{ $expired ? 'row-icon-negative' : ($isExternalService ? 'row-icon-teal' : 'row-icon-neutral') }} mt-0.5 hidden sm:inline-flex"><x-icon name="document" class="size-5" /></span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="font-semibold text-slate-900">{{ $token->name }}</h3>
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">{{ $isExternalService ? 'External service' : 'Regional auditor' }}</span>
                                    </div>
                                    <p class="mt-0.5 text-sm text-slate-500">
                                        {{ $isExternalService ? 'Issued by '.($token->tokenable?->name ?? 'Admin') : ($token->tokenable?->name ?? 'Unavailable account') }}
                                        &middot; {{ $regionName }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-400">
                                        Expires {{ $token->expires_at?->copy()->subSecond()->timezone('Asia/Manila')->format('M j, Y') ?? 'Not set' }}
                                        &middot; Last used {{ $token->last_used_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? 'Never' }}
                                    </p>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2.5" x-data="{ confirming: false, ready: false }" x-init="ready = true">
                                <x-status-badge :status="$expired ? 'expired' : 'active'" />
                                <form method="POST" action="{{ route('auditor-tokens.destroy', $token->id) }}" class="flex items-center gap-2">
                                    @csrf @method('DELETE')
                                    <button class="button-secondary" type="submit" x-show="!confirming" @click="if (ready) { $event.preventDefault(); confirming = true; }" aria-label="Revoke {{ $token->name }}">Revoke</button>
                                    <button class="button-danger" type="submit" x-show="confirming" x-cloak aria-label="Confirm revoke {{ $token->name }}">Confirm</button>
                                    <button class="button-secondary" type="button" x-show="confirming" x-cloak @click="confirming = false">Cancel</button>
                                </form>
                            </div>
                        </article>
                    @empty
                        <x-empty-state title="No API tokens issued" message="Issue a token to let external services or auditors query compliance data securely." />
                    @endforelse
                </div>
                <div class="mt-6">{{ $tokens->links() }}</div>
            </section>

            <details class="panel">
                <summary class="flex cursor-pointer items-center justify-between gap-3 text-sm font-semibold text-slate-900">
                    <span>Available read-only API endpoints (Bearer token)</span>
                    <x-icon name="chevron" class="size-4 text-slate-400" />
                </summary>
                <dl class="mt-4 divide-y divide-slate-100 text-xs">
                    <div class="py-2.5 first:pt-0">
                        <dt class="font-mono font-semibold text-teal-900">GET /api/v1/verifications/{reference}</dt>
                        <dd class="mt-0.5 text-slate-600">Verify a single certificate submission by reference ID.</dd>
                    </div>
                    <div class="py-2.5">
                        <dt class="font-mono font-semibold text-teal-900">GET /api/v1/employees/{reference}/compliance</dt>
                        <dd class="mt-0.5 text-slate-600">Fetch an employee's current requirements summary by verification reference.</dd>
                    </div>
                    <div class="py-2.5">
                        <dt class="font-mono font-semibold text-teal-900">GET /api/v1/facilities/{facility}/compliance</dt>
                        <dd class="mt-0.5 text-slate-600">Fetch facility-level compliance counts and rate.</dd>
                    </div>
                    <div class="py-2.5 last:pb-0">
                        <dt class="font-mono font-semibold text-teal-900">GET /api/v1/facilities/{facility}/employees</dt>
                        <dd class="mt-0.5 text-slate-600">List employee compliance summaries for an active facility.</dd>
                    </div>
                </dl>
            </details>
        </div>

        @php($initialType = old('access_type', $auditors->isEmpty() ? 'external_service' : 'external_service'))
        <section class="panel self-start">
            <h2 class="text-base font-semibold">Issue API token</h2>
            <form class="mt-4 space-y-4" method="POST" action="{{ route('auditor-tokens.store') }}" x-data="{ accessType: @js($initialType), submitting: false, selectedRegion: '' }" @submit="if (submitting) { $event.preventDefault(); return; } submitting = true">
                @csrf
                <div>
                    <label for="access_type">Token type</label>
                    <select class="field" id="access_type" name="access_type" x-model="accessType">
                        <option value="external_service">External service / integration</option>
                        <option value="auditor">Regional auditor account</option>
                    </select>
                </div>

                <div x-show="accessType === 'external_service'" x-cloak>
                    <label for="region_id">Region scope</label>
                    <select class="field" id="region_id" name="region_id" :disabled="accessType !== 'external_service'">
                        <option value="">All active regions</option>
                        @foreach($regions as $region)
                            <option value="{{ $region->id }}" @selected((string) old('region_id') === (string) $region->id)>{{ $region->name }}</option>
                        @endforeach
                    </select>
                    <p class="field-help">Leave blank to allow querying across all active regions.</p>
                </div>

                <div x-show="accessType === 'auditor'" x-cloak>
                    @if($auditors->isEmpty())
                        <p class="notice notice-warning">Assign an active API Auditor to a region in <a href="{{ route('admin.users') }}" class="font-semibold underline">Accounts &amp; access</a> first.</p>
                    @else
                        <label for="auditor_id">Auditor and region</label>
                        <select class="field" id="auditor_id" name="auditor_id" :disabled="accessType !== 'auditor'" :required="accessType === 'auditor'" x-init="selectedRegion = $el.selectedOptions[0]?.dataset.region ?? ''" @change="selectedRegion = $event.target.selectedOptions[0]?.dataset.region ?? ''">
                            <option value="" disabled @selected(! old('auditor_id'))>Choose an auditor</option>
                            @foreach($auditors as $auditor)
                                <option value="{{ $auditor->id }}" data-region="{{ $auditor->region->name }}" @selected((string) old('auditor_id') === (string) $auditor->id)>{{ $auditor->name }} - {{ $auditor->region->name }}</option>
                            @endforeach
                        </select>
                        <p class="field-help" x-show="selectedRegion" x-cloak aria-live="polite">Region: <span x-text="selectedRegion"></span></p>
                    @endif
                </div>

                <x-input name="name" label="Client or service name" required maxlength="100" :value="old('name')" placeholder="e.g. Insurer sync or BI dashboard" />
                <x-input name="expires_on" label="Expiry date" type="date" required :min="now('Asia/Manila')->toDateString()" :max="now('Asia/Manila')->addDays(90)->toDateString()" :value="old('expires_on', now('Asia/Manila')->addDays(30)->toDateString())" />
                <p class="field-help">Read-only access (no personal identifiers or files), valid up to 90 days.</p>
                <button class="button w-full" type="submit" :disabled="submitting || (accessType === 'auditor' && {{ $auditors->isEmpty() ? 'true' : 'false' }})">Issue token</button>
            </form>
        </section>
    </div>
</x-layout>
