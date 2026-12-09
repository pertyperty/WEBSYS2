<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssignmentRequest extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'facility_id', 'job_role_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function jobRole(): BelongsTo
    {
        return $this->belongsTo(JobRole::class);
    }

    /** The caller holds the account row lock. */
    public static function resolveFor(User $employee, User $actor): void
    {
        $pending = self::where('user_id', $employee->id)->where('status', 'pending');
        $decision = ['decided_by' => $actor->id, 'decided_at' => now()];
        if ($employee->is_active && $employee->isAssignedStaff()) {
            (clone $pending)->where('facility_id', $employee->facility_id)->where('job_role_id', $employee->job_role_id)
                ->update($decision + ['status' => 'approved']);
        }
        $pending->update($decision + ['status' => 'closed']);
    }
}
