@props(['counts' => ['pending_credentials' => 0, 'open_findings' => 0, 'unassigned_staff' => 0]])
@php
    $user = auth()->user();
    $staff = $user->role === \App\Enums\UserRole::Staff;
    $workspace = ! $staff || $user->isAssignedStaff();
    $administrationActive = request()->routeIs('admin.*', 'regions.*', 'facilities.*', 'job-roles.*', 'qualifications.*', 'safety-domains.*', 'auditor-tokens.*');
    $readiness = array_values(array_filter([
        ['route' => 'dashboard', 'pattern' => 'dashboard', 'label' => 'Overview', 'icon' => 'overview', 'ability' => null],
        ['route' => $staff ? 'employees.show' : 'employees.index', 'pattern' => 'employees.*', 'label' => $staff ? 'My readiness' : 'People', 'icon' => 'people', 'ability' => 'view-employees'],
        ! $staff ? ['route' => 'qualification-matrix', 'pattern' => 'qualification-matrix', 'label' => 'Qualification matrix', 'icon' => 'matrix', 'ability' => 'view-employees'] : null,
    ]));
    $compliance = [
        'audits' => ['Audits', 'audit', 0],
        'findings' => ['Corrective work', 'findings', $counts['open_findings'] ?? 0],
        'reports' => ['Reports', 'report', 0],
    ];
    $pendingCredentials = $counts['pending_credentials'] ?? 0;
    $unassignedStaff = $counts['unassigned_staff'] ?? 0;
@endphp
<nav aria-label="Main navigation" class="flex h-full flex-col gap-5 px-3 py-4">
    @if($workspace)
        <div>
            <p class="nav-group-label">Readiness</p>
            <ul class="mt-1.5 space-y-0.5">
                @foreach($readiness as $item)
                    @if(! $item['ability'] || $user->can($item['ability']))
                        <li><a href="{{ $item['route'] === 'employees.show' ? route($item['route'], $user) : route($item['route']) }}" class="nav-link {{ request()->routeIs($item['pattern']) ? 'nav-link-active' : '' }}" @if(request()->routeIs($item['pattern'])) aria-current="page" @endif><x-icon :name="$item['icon']" />{{ $item['label'] }}</a></li>
                    @endif
                @endforeach
            </ul>
        </div>
        @if($user->can('view-credentials') || $user->can('view-training'))
            <div>
                <p class="nav-group-label">Credentials &amp; training</p>
                <ul class="mt-1.5 space-y-0.5">
                    @can('view-credentials')
                        <li>
                            <a href="{{ route('credentials.index') }}" class="nav-link {{ request()->routeIs('credentials.*') ? 'nav-link-active' : '' }}" @if(request()->routeIs('credentials.*')) aria-current="page" @endif>
                                <x-icon name="document" />
                                <span>{{ $staff ? 'My documents' : 'Documents' }}</span>
                                @if($pendingCredentials > 0)<span class="nav-badge" aria-label="{{ $pendingCredentials }} pending">{{ $pendingCredentials }}</span>@endif
                            </a>
                        </li>
                    @endcan
                    @can('view-training')
                        <li><a href="{{ route('training-courses.index') }}" class="nav-link {{ request()->routeIs('training-courses.*') ? 'nav-link-active' : '' }}" @if(request()->routeIs('training-courses.*')) aria-current="page" @endif><x-icon name="training" />Course catalog</a></li>
                        <li><a href="{{ route('training-enrollments.index') }}" class="nav-link {{ request()->routeIs('training-enrollments.*') ? 'nav-link-active' : '' }}" @if(request()->routeIs('training-enrollments.*')) aria-current="page" @endif><x-icon name="clipboard" />Training records</a></li>
                    @endcan
                </ul>
            </div>
        @endif
        @can('view-audits')
            <div>
                <p class="nav-group-label">Audits &amp; reports</p>
                <ul class="mt-1.5 space-y-0.5">
                    @foreach($compliance as $section => [$label, $icon, $badge])
                        <li>
                            <a href="{{ route($section.'.index') }}" class="nav-link {{ request()->routeIs($section.'.*') ? 'nav-link-active' : '' }}" @if(request()->routeIs($section.'.*')) aria-current="page" @endif>
                                <x-icon :name="$icon" />
                                <span>{{ $label }}</span>
                                @if($badge > 0)<span class="nav-badge" aria-label="{{ $badge }} open">{{ $badge }}</span>@endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endcan
        @can('manage-requirements')
            <details class="navigation-settings" @if($administrationActive) open @endif>
                <summary class="nav-link cursor-pointer {{ $administrationActive ? 'nav-link-active' : '' }}">
                    <x-icon name="settings" />
                    <span>Administration</span>
                    @if($unassignedStaff > 0)<span class="nav-badge" aria-label="{{ $unassignedStaff }} unassigned staff">{{ $unassignedStaff }}</span>@endif
                    <x-icon name="chevron" class="{{ $unassignedStaff > 0 ? '' : 'ml-auto' }} size-4 text-slate-400 transition-transform" />
                </summary>
                <ul class="mt-1 space-y-0.5 pl-6">
                    @can('manage-users')
                        <li>
                            <a class="nav-sub-link" href="{{ route('admin.users') }}" @if(request()->routeIs('admin.*')) aria-current="page" @endif>
                                <span>Accounts &amp; access</span>
                                @if($unassignedStaff > 0)<span class="nav-badge">{{ $unassignedStaff }}</span>@endif
                            </a>
                        </li>
                    @endcan
                    <li><a class="nav-sub-link" href="{{ route('job-roles.index') }}" @if(request()->routeIs('job-roles.*')) aria-current="page" @endif>Jobs &amp; requirements</a></li>
                    @can('manage-organization')
                        @foreach(['regions' => 'Regions', 'facilities' => 'Facilities', 'safety-domains' => 'Safety domains', 'qualifications' => 'Qualifications'] as $route => $label)
                            <li><a class="nav-sub-link" href="{{ route($route.'.index') }}" @if(request()->routeIs($route.'.*')) aria-current="page" @endif>{{ $label }}</a></li>
                        @endforeach
                    @endcan
                    @can('manage-users')
                        <li><a class="nav-sub-link" href="{{ route('auditor-tokens.index') }}" @if(request()->routeIs('auditor-tokens.*')) aria-current="page" @endif>External API access</a></li>
                    @endcan
                </ul>
            </details>
        @endcan
    @else
        <a href="{{ route('onboarding') }}" class="nav-link nav-link-active"><x-icon name="people" />Account setup</a>
    @endif
</nav>
