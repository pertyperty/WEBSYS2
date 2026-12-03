<?php

namespace App\Actions;

use App\Enums\ComplianceStatus;
use App\Models\AuditFinding;
use App\Models\EmployeeTraining;
use App\Models\User;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;

class BuildComplianceReport
{
    public function __construct(private AssessEmployeeCompliance $assessment, private ReconcileExpiryAlerts $alerts) {}

    /** @return list<string> */
    public function headers(string $type): array
    {
        return match ($type) {
            'expiry' => ['Employee', 'Employee reference', 'Region', 'Facility', 'Job', 'Safety domain', 'Qualification', 'Expiry date', 'Days remaining', 'Status', 'Assessed on'],
            'training' => ['Employee', 'Employee reference', 'Region', 'Facility', 'Job', 'Safety domain', 'Qualification', 'Course', 'Status', 'Enrolled on', 'Completed on'],
            'findings' => ['Finding', 'Audit', 'Audit date', 'Region', 'Facility', 'Assigned manager', 'Due date', 'Status', 'Overdue', 'Resolved on'],
            default => ['Employee', 'Employee reference', 'Region', 'Facility', 'Job', 'Status', 'Requirements met', 'Requirements total', 'Completion %', 'Attention needed', 'Assessed on'],
        };
    }

    /**
     * @param  array{type?: ?string, facility_id?: int|string|null, q?: ?string}  $filters
     * @return Generator<int, list<string|int|float|null>>
     */
    public function rows(User $viewer, array $filters, bool $forCsv = false): Generator
    {
        $type = $filters['type'] ?? 'readiness';
        $date = CarbonImmutable::now('Asia/Manila')->startOfDay();
        $search = '%'.addcslashes($filters['q'] ?? '', '\\%_').'%';
        $employees = User::visibleTo($viewer)->when($filters['facility_id'] ?? null, fn ($query, $facility) => $query->where('facility_id', $facility))
            ->when($search !== '%%', fn (Builder $query): Builder => $query->where('name', 'like', $search));

        if ($type === 'findings') {
            $findings = AuditFinding::visibleTo($viewer)->with(['audit', 'facility.region', 'assignee'])
                ->when($filters['facility_id'] ?? null, fn ($query, $facility) => $query->where('facility_id', $facility))
                ->when($search !== '%%', fn (Builder $query): Builder => $query->where('title', 'like', $search));

            foreach ($findings->lazyById(100) as $finding) {
                $status = $forCsv ? $this->statusLabel($finding->status) : $finding->status;
                $overdue = $finding->status !== 'resolved' && $finding->due_on->toDateString() < $date->toDateString() ? 'Yes' : 'No';

                yield [
                    $finding->title,
                    $finding->audit?->title,
                    $finding->audit?->captured_at?->timezone('Asia/Manila')->toDateString(),
                    $finding->facility?->region?->name,
                    $finding->facility?->name,
                    $finding->assignee?->name,
                    $finding->due_on->toDateString(),
                    $status,
                    $overdue,
                    $finding->resolved_at?->toDateString(),
                ];
            }

            return;
        }

        if ($type === 'training') {
            $enrollments = EmployeeTraining::whereIn('employee_id', $employees->select('id'))
                ->with(['employee.facility.region', 'employee.jobRole', 'trainingCourse.qualification.safetyDomain']);

            foreach ($enrollments->lazyById(100) as $enrollment) {
                $statusValue = $enrollment->status->value;
                $status = $forCsv ? $this->statusLabel($statusValue) : $statusValue;

                yield [
                    $enrollment->employee->name,
                    $enrollment->employee->verification_reference,
                    $enrollment->employee->facility?->region?->name,
                    $enrollment->employee->facility?->name,
                    $enrollment->employee->jobRole?->name,
                    $enrollment->trainingCourse->qualification?->safetyDomain?->name,
                    $enrollment->trainingCourse->qualification?->name,
                    $enrollment->trainingCourse->title,
                    $status,
                    $enrollment->enrolled_at->toDateString(),
                    $enrollment->completed_at?->toDateString(),
                ];
            }

            return;
        }

        foreach ($employees->with(AssessEmployeeCompliance::RELATIONS)->lazyById(100) as $employee) {
            $result = $this->assessment->handle($employee, $date);

            if ($type === 'expiry') {
                $domainsByQualification = [];
                foreach ($result['items'] as $item) {
                    $domainsByQualification[$item['qualification_id']] = $item['domain'];
                }

                foreach ($this->alerts->currentEvents($employee, $date) as $event) {
                    $expiresOn = CarbonImmutable::parse($event['expires_at'], 'Asia/Manila')->startOfDay();
                    $daysDiff = (int) $date->diffInDays($expiresOn, false);
                    $daysLabel = match (true) {
                        $daysDiff > 0 => $daysDiff.' '.($daysDiff === 1 ? 'day' : 'days').' left',
                        $daysDiff === 0 => 'Expires today',
                        default => abs($daysDiff).' '.(abs($daysDiff) === 1 ? 'day' : 'days').' overdue',
                    };
                    $status = $forCsv ? $this->statusLabel($event['event']) : $event['event'];

                    yield [
                        $employee->name,
                        $employee->verification_reference,
                        $result['region_name'],
                        $result['facility_name'],
                        $result['job_role_name'],
                        $domainsByQualification[$event['qualification_id']] ?? null,
                        $event['qualification_name'],
                        $event['expires_at'],
                        $daysLabel,
                        $status,
                        $date->toDateString(),
                    ];
                }
            } else {
                $status = $forCsv ? $this->statusLabel($result['status']) : $result['status'];
                $percentage = $result['percentage'] === null ? 'N/A' : $result['percentage'].'%';

                yield [
                    $employee->name,
                    $employee->verification_reference,
                    $result['region_name'],
                    $result['facility_name'],
                    $result['job_role_name'],
                    $status,
                    $result['satisfied_count'],
                    $result['required_count'],
                    $percentage,
                    $this->attentionSummary($result),
                    $date->toDateString(),
                ];
            }
        }
    }

    /** @param list<string|int|float|null> $row
     * @return list<string>
     */
    public function safeCsvRow(array $row): array
    {
        return array_map(function (string|int|float|null $cell): string {
            $text = (string) $cell;

            return preg_match('/^[\s\x{FEFF}]*[=+@\-]/u', $text) || preg_match('/^[\t\r\n]/', $text) ? "'".$text : $text;
        }, $row);
    }

    public function statusLabel(string $status): string
    {
        return ComplianceStatus::tryFrom($status)?->label()
            ?? match ($status) {
                'pending_verification' => 'Awaiting verification',
                default => ucfirst(str_replace('_', ' ', $status)),
            };
    }

    /** @param array<string, mixed> $result */
    private function attentionSummary(array $result): string
    {
        if ($result['status'] === 'not_assessable') {
            return (string) ($result['reason'] ?? 'Assessment incomplete');
        }

        $issues = [];
        foreach ($result['items'] as $item) {
            if ($item['state'] !== 'satisfied') {
                $issues[] = $item['name'].' ('.$this->statusLabel($item['state']).')';
            } elseif ($item['expiring_soon']) {
                $issues[] = $item['name'].' (Expiring '.$item['expires_at'].')';
            }
        }

        return $issues === [] ? 'None' : implode('; ', $issues);
    }
}
