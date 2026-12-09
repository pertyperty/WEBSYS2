<?php

namespace App\Actions;

use App\Models\ComplianceAssessment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RecordComplianceAssessment
{
    public function __construct(private AssessEmployeeCompliance $assessment) {}

    /** @return array<string, mixed> The live result, even when unchanged history is not appended. */
    public function handle(User $employee, string $source, ?User $actor = null, ?CarbonImmutable $asOf = null): array
    {
        return DB::transaction(function () use ($employee, $source, $actor, $asOf): array {
            $locked = User::lockForUpdate()->findOrFail($employee->id);
            $snapshot = $this->assessment->handle($locked, $asOf);
            $attributes = $this->attributes($snapshot, $locked, $source, $actor);
            $previous = ComplianceAssessment::where('employee_id', $locked->id)->latest('id')->first();
            if ($previous?->fingerprint !== $attributes['fingerprint']) {
                ComplianceAssessment::create($attributes);
            }

            return $snapshot;
        });
    }

    /** @param list<int> $employeeIds Accounts are locked by the caller's transaction. */
    public function recordInitialAssignments(array $employeeIds, User $actor): void
    {
        $recordedAt = now();
        $asOf = CarbonImmutable::now('Asia/Manila');
        User::whereKey($employeeIds)->with(AssessEmployeeCompliance::RELATIONS)->chunkById(100, function ($employees) use ($actor, $asOf, $recordedAt): void {
            $latestIds = ComplianceAssessment::whereIn('employee_id', $employees->modelKeys())
                ->selectRaw('MAX(id)')->groupBy('employee_id');
            $fingerprints = ComplianceAssessment::whereIn('id', $latestIds)->pluck('fingerprint', 'employee_id');
            $records = [];
            foreach ($employees as $employee) {
                $snapshot = $this->assessment->handle($employee, $asOf);
                $record = $this->attributes($snapshot, $employee, 'assignment', $actor);
                if ($fingerprints->get($employee->id) === $record['fingerprint']) {
                    continue;
                }
                $record['snapshot'] = json_encode($snapshot, JSON_THROW_ON_ERROR);
                $record['created_at'] = $recordedAt;
                $records[] = $record;
            }
            if ($records !== []) {
                ComplianceAssessment::insert($records);
            }
        });
    }

    /** @param array<string, mixed> $snapshot @return array<string, mixed> */
    private function attributes(array $snapshot, User $employee, string $source, ?User $actor): array
    {
        $material = $snapshot;
        unset($material['assessed_on']);

        return [
            'employee_id' => $employee->id, 'actor_id' => $actor?->id, 'source' => $source,
            'status' => $snapshot['status'], 'required_count' => $snapshot['required_count'],
            'satisfied_count' => $snapshot['satisfied_count'], 'percentage' => $snapshot['percentage'],
            'snapshot' => $snapshot, 'fingerprint' => hash('sha256', json_encode($material, JSON_THROW_ON_ERROR)),
            'assessed_on' => $snapshot['assessed_on'],
        ];
    }
}
