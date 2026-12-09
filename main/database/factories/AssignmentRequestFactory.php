<?php

namespace Database\Factories;

use App\Models\AssignmentRequest;
use App\Models\Facility;
use App\Models\JobRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AssignmentRequest> */
class AssignmentRequestFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'facility_id' => Facility::factory(), 'job_role_id' => JobRole::factory()];
    }
}
