<?php

namespace App\Actions;

use App\Enums\UserRole;
use App\Models\AssignmentRequest;
use App\Models\Facility;
use App\Models\JobRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignStaffRoster
{
    public const int LIMIT = 1000;

    public const array HEADER = ['email', 'facility_id', 'job_role_id'];

    public function __construct(private RecordComplianceAssessment $history) {}

    public static function canOnboard(User $user): bool
    {
        return $user->role === UserRole::Staff && $user->is_active && $user->facility_id === null && $user->job_role_id === null;
    }

    public static function facilities(): Builder
    {
        return Facility::active()->whereHas('region', fn (Builder $query): Builder => $query->active())->orderBy('name');
    }

    public static function jobs(): Builder
    {
        return JobRole::active()->orderBy('name');
    }

    public static function validatePlacement(int $facilityId, int $jobId): void
    {
        if (! self::facilities()->whereKey($facilityId)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['facility_id' => 'Choose a facility in an active region.']);
        }
        if (! self::jobs()->whereKey($jobId)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['job_role_id' => 'Choose an active job.']);
        }
    }

    /** @return list<array{row: int, email: string, facility_id: int, job_role_id: int}> */
    public function read(string $path): array
    {
        $file = fopen($path, 'rb');
        if ($file === false) {
            throw ValidationException::withMessages(['roster' => 'The roster could not be read.']);
        }
        try {
            if (fread($file, 3) !== "\xEF\xBB\xBF") {
                rewind($file);
            }
            if (fgetcsv($file, escape: '') !== self::HEADER) {
                throw ValidationException::withMessages(['roster' => 'Use the CSV template with the columns email, facility_id, job_role_id in that order.']);
            }
            $rows = $seen = $errors = [];
            $row = 1;
            while (($fields = fgetcsv($file, escape: '')) !== false) {
                $row++;
                if ($fields === [null]) {
                    continue;
                }
                if (count($rows) + count($errors) >= self::LIMIT) {
                    throw ValidationException::withMessages(['roster' => 'Split the roster into files of at most 1,000 staff rows.']);
                }
                [$email, $facilityId, $jobId] = array_pad(array_map(fn ($value): string => trim((string) $value), array_slice($fields, 0, 3)), 3, '');
                $email = strtolower($email);
                if (count($fields) !== 3 || strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false
                    || filter_var($facilityId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
                    || filter_var($jobId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                    $errors[] = "CSV row {$row}: enter an email and valid numeric facility and job IDs.";
                } elseif (isset($seen[$email])) {
                    $errors[] = "CSV row {$row}: this email already appears on row {$seen[$email]}.";
                } else {
                    $seen[$email] = $row;
                    $rows[] = ['row' => $row, 'email' => $email, 'facility_id' => (int) $facilityId, 'job_role_id' => (int) $jobId];
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages(['roster' => $this->summarizeErrors($errors)]);
            }
            if ($rows === []) {
                throw ValidationException::withMessages(['roster' => 'Add at least one staff row.']);
            }

            return $rows;
        } finally {
            fclose($file);
        }
    }

    /**
     * @param  list<array{row: int, email: string, facility_id: int, job_role_id: int}>  $rows
     * @return list<array{row: int, email: string, facility_id: int, job_role_id: int, user_id: int, name: string, facility: string, region_id: int, region: string, job: string, conflicting_request: array{id: int, facility: string, job: string}|null}>
     */
    public function preview(array $rows, bool $lock = false): array
    {
        $users = User::whereIn('email', array_column($rows, 'email'))->orderBy('id')->when($lock, fn (Builder $query): Builder => $query->lockForUpdate())
            ->get()->keyBy(fn (User $user): string => strtolower($user->email));
        $facilities = self::facilities()->whereKey(array_values(array_unique(array_column($rows, 'facility_id'))))->with('region')
            ->when($lock, fn (Builder $query): Builder => $query->reorder('id')->lockForUpdate())->get()->keyBy('id');
        $jobs = self::jobs()->whereKey(array_values(array_unique(array_column($rows, 'job_role_id'))))
            ->when($lock, fn (Builder $query): Builder => $query->reorder('id')->lockForUpdate())->get()->keyBy('id');
        $requests = AssignmentRequest::whereIn('user_id', $users->modelKeys())->where('status', 'pending')
            ->when($lock, fn (Builder $query): Builder => $query->lockForUpdate())
            ->with(['facility', 'jobRole'])->get()->keyBy('user_id');
        $plan = $errors = [];
        foreach ($rows as $row) {
            $user = $users->get($row['email']);
            $facility = $facilities->get($row['facility_id']);
            $job = $jobs->get($row['job_role_id']);
            $problem = match (true) {
                $user === null => 'No registered account matches this email.',
                ! self::canOnboard($user) => 'Only active Staff with no existing assignment can be imported.',
                $facility === null => 'The facility or its region is missing or inactive.',
                $job === null => 'The job is missing or inactive.',
                default => null,
            };
            if ($problem !== null) {
                $errors[] = "CSV row {$row['row']} ({$row['email']}): {$problem}";

                continue;
            }
            $request = $requests->get($user->id);
            $conflict = $request !== null && ($request->facility_id !== $facility->id || $request->job_role_id !== $job->id);
            $plan[] = $row + ['user_id' => $user->id, 'name' => $user->name, 'facility' => $facility->name,
                'region_id' => $facility->region_id, 'region' => $facility->region->name, 'job' => $job->name,
                'conflicting_request' => $conflict ? ['id' => $request->id, 'facility' => $request->facility->name, 'job' => $request->jobRole->name] : null];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['roster' => $this->summarizeErrors($errors)]);
        }

        return $plan;
    }

    /** @param list<array{row: int, email: string, facility_id: int, job_role_id: int, user_id: int, name: string, facility: string, region_id: int, region: string, job: string, conflicting_request: array{id: int, facility: string, job: string}|null}> $plan */
    public function apply(array $plan, User $actor): void
    {
        DB::transaction(function () use ($plan, $actor): void {
            $rows = array_map(fn (array $row): array => array_intersect_key($row, array_flip(['row', ...self::HEADER])), $plan);
            if ($this->preview($rows, lock: true) !== $plan) {
                throw ValidationException::withMessages(['roster' => 'An account, placement, or conflicting request changed after preview. Upload the roster again to review the changes.']);
            }
            $ids = array_column($plan, 'user_id');
            $decision = ['decided_by' => $actor->id, 'decided_at' => now()];
            $groups = collect($plan)->groupBy(fn (array $row): string => $row['facility_id'].':'.$row['job_role_id']);
            foreach ($groups as $group) {
                $placement = $group->first();
                $groupIds = $group->pluck('user_id')->all();
                User::whereKey($groupIds)->update(['facility_id' => $placement['facility_id'], 'job_role_id' => $placement['job_role_id'], 'region_id' => null]);
                AssignmentRequest::whereIn('user_id', $groupIds)->where('status', 'pending')
                    ->where('facility_id', $placement['facility_id'])->where('job_role_id', $placement['job_role_id'])
                    ->update($decision + ['status' => 'approved']);
            }
            AssignmentRequest::whereIn('user_id', $ids)->where('status', 'pending')->update($decision + ['status' => 'closed']);
            $this->history->recordInitialAssignments($ids, $actor);
        }, attempts: 3);
    }

    /** @param list<string> $errors @return list<string> */
    private function summarizeErrors(array $errors): array
    {
        $summary = array_slice($errors, 0, 20);
        if (count($errors) > 20) {
            $summary[] = (count($errors) - 20).' more rows need attention. Fix these rows and upload again.';
        }

        return $summary;
    }
}
