<?php

namespace App\Actions;

use App\Enums\UserRole;
use App\Models\Region;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

class IssueAuditorToken
{
    /** @param array{access_type?: ?string, auditor_id?: int|string|null, region_id?: int|string|null, name: string, expires_on: string} $data */
    public function handle(User $admin, array $data): NewAccessToken
    {
        Gate::forUser($admin)->authorize('manage-users');

        return DB::transaction(function () use ($admin, $data): NewAccessToken {
            $expiresAt = CarbonImmutable::parse($data['expires_on'], 'Asia/Manila')->addDay()->startOfDay()->utc();

            if (($data['access_type'] ?? 'auditor') === 'external_service') {
                $regionId = null;
                if (! empty($data['region_id'])) {
                    $region = Region::active()->lockForUpdate()->find($data['region_id']);
                    if (! $region) {
                        throw ValidationException::withMessages(['region_id' => 'Choose an active region or leave blank for all regions.']);
                    }
                    $regionId = $region->id;
                }

                $owner = User::lockForUpdate()->findOrFail($admin->id);
                $token = $owner->createToken($data['name'], ['external:service', 'verification:read', 'compliance:read'], $expiresAt);
                $token->accessToken->forceFill(['region_id' => $regionId])->save();

                return $token;
            }

            $auditor = User::with('region')->lockForUpdate()->findOrFail($data['auditor_id']);
            if (! $auditor->is_active || $auditor->role !== UserRole::Auditor || ! $auditor->region?->is_active) {
                throw ValidationException::withMessages(['auditor_id' => 'Choose an active auditor assigned to an active region.']);
            }
            $token = $auditor->createToken($data['name'], ['verification:read', 'compliance:read'], $expiresAt);
            $token->accessToken->forceFill(['region_id' => $auditor->region_id])->save();

            return $token;
        });
    }
}
