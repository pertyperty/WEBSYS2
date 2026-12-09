<x-layout title="Overview">
    @php
        $user = auth()->user();
        $staff = $user->role === \App\Enums\UserRole::Staff;
        $unmetRate = $totals['eligible_rate'] === null ? 0 : 100 - $totals['eligible_rate'];
        $scopeLabel = match ($user->role) {
            \App\Enums\UserRole::Admin, \App\Enums\UserRole::ComplianceOfficer => 'All regions & facilities',
            \App\Enums\UserRole::RegionalDirector => $user->region ? 'Region: '.$user->region->name : 'No region assigned',
            \App\Enums\UserRole::FacilityManager => $user->facility ? 'Facility: '.$user->facility->name : 'No facility assigned',
            \App\Enums\UserRole::Staff => trim(($user->jobRole?->name ?? 'Unassigned job').' · '.($user->facility?->name ?? 'Unassigned facility')),
            default => $user->role->label(),
        };
    @endphp

    <div class="dashboard-heading">
        <div class="min-w-0">
            <div class="mb-2 flex flex-wrap items-center gap-2">
                <span class="scope-pill">{{ $scopeLabel }}</span>
                <span class="text-xs font-medium text-slate-500">As of <time datetime="{{ $assessedOn }}">{{ \Carbon\CarbonImmutable::parse($assessedOn)->format('M j, Y') }}</time> (Asia/Manila)</span>
            </div>
            <h1 class="dashboard-title">{{ $staff ? 'Your compliance overview' : 'Workforce readiness' }}</h1>
        </div>

        <div class="dashboard-actions">
            @can('submit-credentials')
                <a class="button submit-evidence-button" href="{{ route('credentials.create') }}">
                    <x-icon name="plus" class="size-4" />
                    <span>Submit evidence</span>
                </a>
            @endcan

            @can('review-credentials')
                <a class="button" href="{{ route('credentials.index', ['status' => 'pending']) }}">
                    <x-icon name="document" class="size-4" />
                    Review pending ({{ $totals['pending_documents'] }})
                </a>
            @endcan
            @can('conduct-audits')
                <a class="button-secondary" href="{{ route('audits.create') }}">
                    <x-icon name="audit" class="size-4" />
                    Capture audit
                </a>
            @endcan
        </div>
    </div>

    {{-- STAFF PERSONAL ASSESSMENT --}}
    @if($staff && $ownAssessment)
        @php($statusEnum = \App\Enums\ComplianceStatus::from($ownAssessment['status']))

        <section class="dashboard-own-assessment">
            <div class="min-w-0">
                <span class="rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-semibold text-teal-50">{{ $statusEnum->dutyLabel() }}</span>
                <h2 class="mt-2 text-xl font-bold sm:text-2xl">{{ $ownAssessment['satisfied_count'] }} of {{ $ownAssessment['required_count'] }} required qualifications met</h2>
                <p class="mt-1.5 text-xs text-teal-100">This system-calculated assessment does not independently authorize deployment.</p>
            </div>
            <a class="dashboard-own-assessment-link" href="{{ route('employees.show', $user) }}">View my checklist<x-icon name="arrow" class="size-4" /></a>
        </section>

        <ol class="stepper mb-6" aria-label="How to meet your requirements">
            <li class="step-item {{ $totals['training_incomplete'] === 0 ? 'step-item-done' : 'step-item-current' }}">
                <span class="step-number">1</span>
                <span>Complete required training</span>
            </li>
            <li class="step-item {{ $totals['missing'] === 0 && $totals['expired'] === 0 ? 'step-item-done' : ($totals['training_incomplete'] === 0 ? 'step-item-current' : '') }}">
                <span class="step-number">2</span>
                <span>Upload valid certificates</span>
            </li>
            <li class="step-item {{ $ownAssessment['status'] === 'eligible' ? 'step-item-done' : ($totals['pending_documents'] > 0 ? 'step-item-current' : '') }}">
                <span class="step-number">3</span>
                <span>Officer verifies &amp; approves</span>
            </li>
        </ol>
    @else
        <div class="dashboard-metrics">
            @foreach([
                'eligible' => ['Requirements met', 'text-emerald-800', 'check-circle', 'metric-icon-positive', route('employees.index', ['status' => 'eligible'])],
                'not_eligible' => ['Requirements not met', 'text-rose-800', 'x-circle', 'metric-icon-negative', route('employees.index', ['status' => 'not_eligible'])],
                'not_assessable' => ['Assessment incomplete', 'text-amber-800', 'clock', 'metric-icon-warning', route('employees.index', ['status' => 'not_assessable'])],
                'employees' => ['People in scope', 'text-slate-950', 'people', 'metric-icon-neutral', route('employees.index')],
            ] as $key => [$label, $color, $icon, $iconColor, $href])
                <a href="{{ $href }}" class="metric dashboard-metric group block">
                    <div class="metric-heading">
                        <h2 class="metric-label group-hover:text-teal-900">{{ $label }}</h2>
                        <span class="metric-icon {{ $iconColor }}"><x-icon :name="$icon" class="size-5" /></span>
                    </div>
                    <p class="metric-value {{ $color }}">{{ number_format($totals[$key]) }}</p>
                </a>
            @endforeach
        </div>

        <p class="dashboard-disclaimer">
            These counts are system-calculated from assigned requirements;
            they do not independently authorize deployment.
        </p>
    @endif

    <div class="dashboard-grid">
        {{-- ACTION QUEUE --}}
        <section class="panel dashboard-panel">
            <div class="dashboard-panel-heading">
                <h2 class="dashboard-panel-title">{{ $staff ? 'Your next steps' : 'Action queue' }}</h2>
            </div>

            <div class="dashboard-queue">
                @can('view-credentials')
                    <a class="action-link" href="{{ route('credentials.index', ['status' => 'pending']) }}">
                        <span class="queue-icon queue-icon-warning">
                            <x-icon name="document" class="size-5" />
                        </span>

                        <span class="queue-copy">
                            <span class="queue-title">
                                @if($staff)
                                    Pending submissions
                                @elseif($user->can('review-credentials'))
                                    Pending document reviews
                                @else
                                    Pending submissions awaiting Officer review
                                @endif
                            </span>
                            <span class="queue-detail">{{ number_format($totals['pending_documents']) }} {{ ! $staff && ! $user->can('review-credentials') ? 'awaiting Officer review' : 'awaiting review' }}</span>
                        </span>

                        <x-icon name="arrow" class="queue-arrow" />
                    </a>
                @endcan

                @can('view-training')
                    <a class="action-link" href="{{ route('training-enrollments.index') }}">
                        <span class="queue-icon queue-icon-neutral">
                            <x-icon name="training" class="size-5" />
                        </span>

                        <span class="queue-copy">
                            <span class="queue-title">Training records</span>
                            <span class="queue-detail">
                                {{ number_format($totals['completed']) }} completed
                            </span>
                        </span>

                        <span class="queue-trailing">
                            <span class="queue-count queue-count-neutral">
                                {{ number_format($totals['enrolled']) }} enrolled
                            </span>

                            <x-icon name="arrow" class="queue-arrow" />
                        </span>
                    </a>
                @endcan

                @can('view-employees')
                    <a class="action-link" href="{{ $staff ? route('employees.show', $user) : route('qualification-matrix') }}">
                        <span class="queue-icon queue-icon-danger"><x-icon name="matrix" class="size-5" /></span>
                        <span class="queue-copy">
                            <span class="queue-title">
                                {{ $staff ? 'Required qualifications' : 'Qualification gaps' }}
                            </span>

                            <span class="queue-chips">
                                <span class="queue-chip queue-chip-danger">
                                    {{ number_format($totals['missing']) }} missing
                                </span>

                                <span class="queue-chip queue-chip-danger">
                                    {{ number_format($totals['expired']) }} expired
                                </span>

                                <span class="queue-chip queue-chip-warning">
                                    {{ number_format($totals['expiring_soon']) }} expiring soon
                                </span>
                            </span>
                        </span>

                        <x-icon name="arrow" class="queue-arrow" />
                    </a>
                @endcan

                @can('view-audits')
                    <a class="action-link" href="{{ route('findings.index') }}">
                        <span class="queue-icon queue-icon-warning">
                            <x-icon name="findings" class="size-5" />
                        </span>

                        <span class="queue-copy">
                            <span class="queue-title">Corrective work</span>
                            <span class="queue-detail">Open audit findings</span>
                        </span>

                        <span class="queue-trailing">
                            <span class="queue-count {{ $openFindingsCount ? 'queue-count-warning' : 'queue-count-positive' }}">
                                {{ number_format($openFindingsCount) }}
                            </span>

                            <x-icon name="arrow" class="queue-arrow" />
                        </span>
                    </a>
                @endcan

                @can('conduct-audits')
                    <a class="action-link" href="{{ route('audits.index') }}">
                        <span class="queue-icon queue-icon-neutral">
                            <x-icon name="findings" class="size-5" />
                        </span>

                        <span class="queue-copy">
                            <span class="queue-title">Audit activities</span>
                            <span class="queue-detail">View and manage audit records</span>
                        </span>

                        <x-icon name="arrow" class="queue-arrow" />
                    </a>
                @endcan

                @can('manage-users')
                    <a class="action-link" href="{{ $unassignedStaffCount ? route('admin.users', ['assignment' => 'unassigned']) : route('admin.users') }}">
                        <span class="queue-icon queue-icon-neutral">
                            <x-icon name="people" class="size-5" />
                        </span>

                        <span class="queue-copy">
                            <span class="queue-title">Accounts &amp; access</span>
                            <span class="queue-detail">{{ $unassignedStaffCount ? 'Unassigned staff waiting for setup' : 'Manage roles and facility scope' }}</span>
                        </span>

                        <span class="queue-trailing">
                            @if($unassignedStaffCount)
                                <span class="queue-count queue-count-warning">
                                    {{ number_format($unassignedStaffCount) }}
                                </span>
                            @endif

                            <x-icon name="arrow" class="queue-arrow" />
                        </span>
                    </a>
                @endcan

                @can('manage-requirements')
                    <a class="action-link" href="{{ route('qualifications.index') }}">
                        <span class="queue-icon queue-icon-neutral">
                            <x-icon name="matrix" class="size-5" />
                        </span>

                        <span class="queue-copy">
                            <span class="queue-title">Manage requirements</span>
                            <span class="queue-detail">Configure qualification requirements</span>
                        </span>

                        <x-icon name="arrow" class="queue-arrow" />
                    </a>
                @endcan

                @can('manage-courses')
                    <a class="action-link" href="{{ route('training-courses.index') }}">
                        <span class="queue-icon queue-icon-neutral">
                            <x-icon name="training" class="size-5" />
                        </span>

                        <span class="queue-copy">
                            <span class="queue-title">Training courses</span>
                            <span class="queue-detail">Manage available training courses</span>
                        </span>

                        <x-icon name="arrow" class="queue-arrow" />
                    </a>
                @endcan
            </div>
        </section>

        {{-- RIGHT SIDE --}}
        <div class="dashboard-aside">
            @if(! $staff)
                <section class="panel readiness-panel" aria-labelledby="readiness-title">
                    <div class="readiness-heading">
                        <div>
                            <h2 id="readiness-title" class="dashboard-panel-title">
                                Requirements met rate
                            </h2>

                            <p class="readiness-summary">
                                {{ $totals['eligible'] }} of
                                {{ $totals['assessable'] }} assessable staff meet requirements
                            </p>
                        </div>

                        <p class="readiness-value">
                            {{ $totals['eligible_rate'] === null ? '--' : $totals['eligible_rate'].'%' }}
                        </p>
                    </div>

                    @if($totals['eligible_rate'] !== null)
                        <div class="readiness-bar" role="img" aria-label="Requirements met: {{ $totals['eligible'] }}. Requirements not met: {{ $totals['not_eligible'] }}.">
                            <span class="readiness-bar-met" style="width: {{ number_format($totals['eligible_rate'], 2, '.', '') }}%"></span>
                            <span class="readiness-bar-unmet" style="width: {{ number_format($unmetRate, 2, '.', '') }}%"></span>
                        </div>
                    @else
                        <p class="readiness-empty">No assessable staff in scope yet.</p>
                    @endif

                    <div class="readiness-legend">
                        <span class="readiness-legend-item">
                            <span class="readiness-legend-dot readiness-legend-dot-met"></span>
                            Requirements met
                            <strong>{{ number_format($totals['eligible']) }}</strong>
                        </span>

                        <span class="readiness-legend-item">
                            <span class="readiness-legend-dot readiness-legend-dot-unmet"></span>
                            Requirements not met
                            <strong>{{ number_format($totals['not_eligible']) }}</strong>
                        </span>
                    </div>
                    @if($totals['not_assessable'] > 0)
                        <p class="readiness-excluded">{{ number_format($totals['not_assessable']) }} excluded (inactive or incomplete setup).</p>
                    @endif
                    <details class="readiness-details">
                        <summary>How this is calculated</summary>
                        <p>Active staff meeting all job requirements divided by assessable staff. Inactive or unconfigured accounts are excluded.</p>
                    </details>
                </section>
            @endif

            {{-- ACCESS INFORMATION --}}
            <section class="panel access-panel">
                <div class="access-heading">
                    <span class="access-icon">
                        <x-icon name="user" class="size-4" />
                    </span>

                    <h2 class="dashboard-panel-title">
                        {{ $staff ? 'Your assignment' : 'Your access' }}
                    </h2>
                </div>

                <dl class="access-list">
                    <div><dt>Role</dt><dd>{{ $user->role->label() }}</dd></div>
                    @if($user->facility)<div><dt>Facility</dt><dd>{{ $user->facility->name }}</dd></div>@endif
                    @if($user->jobRole)<div><dt>Job</dt><dd>{{ $user->jobRole->name }}</dd></div>@endif
                    @if($user->region)<div><dt>Region</dt><dd>{{ $user->region->name }}</dd></div>@endif
                </dl>
            </section>
        </div>
    </div>
</x-layout>
