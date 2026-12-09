<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AssignmentRequest;
use App\Models\ComplianceAssessment;
use App\Models\Facility;
use App\Models\JobRole;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StaffOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_request_stays_unassigned_until_an_admin_approves(): void
    {
        $employee = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->role(UserRole::Admin)->create();
        $facility = Facility::factory()->create();
        $job = JobRole::factory()->create();
        $placement = ['facility_id' => $facility->id, 'job_role_id' => $job->id];
        $this->actingAs($employee)->get(route('onboarding'))->assertOk()->assertSee($facility->name)->assertSee($job->name);
        $this->post(route('onboarding.request'), $placement + ['user_id' => $other->id, 'role' => 'admin'])->assertRedirectToRoute('onboarding');
        $this->post(route('onboarding.request'), $placement)->assertSessionHasErrors('placement');
        $this->get(route('onboarding'))->assertSee('Request pending');
        $this->get(route('dashboard'))->assertRedirectToRoute('onboarding');
        $this->assertFalse($employee->fresh()->isAssignedStaff());
        $this->assertDatabaseCount('assignment_requests', 1);
        $request = AssignmentRequest::sole();
        $this->assertSame($employee->id, $request->user_id);

        $this->actingAs($admin)->get(route('admin.staff-requests'))->assertOk()->assertSee($employee->email);
        $this->patch(route('admin.staff-requests.decide', $request), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assignment_requests', ['id' => $request->id, 'status' => 'approved', 'decided_by' => $admin->id]);
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'role' => 'staff', 'region_id' => null] + $placement);
        $this->assertDatabaseHas('compliance_assessments', ['employee_id' => $employee->id, 'source' => 'assignment', 'actor_id' => $admin->id]);
        $this->actingAs($employee->fresh())->get(route('dashboard'))->assertOk();
        $this->post(route('onboarding.request'), $placement)->assertForbidden();
    }

    public function test_withdrawal_and_decline_leave_staff_free_to_retry_or_wait_for_direct_assignment(): void
    {
        $request = AssignmentRequest::factory()->create();
        $employee = $request->user;
        $other = AssignmentRequest::factory()->create();
        $admin = User::factory()->role(UserRole::Admin)->create();
        $this->actingAs($employee)->delete(route('onboarding.withdraw'), ['id' => $other->id])->assertRedirectToRoute('onboarding');
        $this->assertDatabaseHas('assignment_requests', ['id' => $request->id, 'status' => 'withdrawn']);
        $this->assertDatabaseHas('assignment_requests', ['id' => $other->id, 'status' => 'pending']);
        $this->post(route('onboarding.request'), ['facility_id' => $request->facility_id, 'job_role_id' => $request->job_role_id])->assertRedirectToRoute('onboarding');
        $retry = AssignmentRequest::where('user_id', $employee->id)->latest('id')->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.staff-requests.decide', $retry), ['decision' => 'decline'])->assertSessionHasErrors('note');
        $this->patch(route('admin.staff-requests.decide', $retry), ['decision' => 'decline', 'note' => 'Please confirm your job with HR.'])->assertSessionHasNoErrors();
        $this->actingAs($employee)->get(route('onboarding'))->assertSee('Please confirm your job with HR.')->assertSee('Request assignment');
        $this->assertFalse($employee->fresh()->isAssignedStaff());
    }

    public function test_direct_assignment_closes_a_conflicting_request_and_stale_approval_cannot_overwrite_it(): void
    {
        $request = AssignmentRequest::factory()->create();
        $admin = User::factory()->role(UserRole::Admin)->create();
        $correctJob = JobRole::factory()->create();
        $this->actingAs($admin)->patch(route('admin.users.assignment', $request->user), [
            'role' => 'staff', 'is_active' => true, 'facility_id' => $request->facility_id, 'job_role_id' => $correctJob->id,
        ])->assertSessionHasNoErrors();
        $this->patch(route('admin.staff-requests.decide', $request), ['decision' => 'approve'])->assertSessionHasErrors('placement');
        $this->assertDatabaseHas('assignment_requests', ['id' => $request->id, 'status' => 'closed', 'decided_by' => $admin->id]);
        $this->assertSame($correctJob->id, $request->user->fresh()->job_role_id);
    }

    public function test_assignment_routes_keep_placement_decisions_with_active_admins(): void
    {
        $placement = AssignmentRequest::factory()->create();
        $preview = ['preview' => 'dbe893e8-d5da-4ad8-99c8-22e83c19c8be'];
        $this->get(route('admin.staff-roster'))->assertRedirect('/login');
        foreach ([UserRole::Staff, UserRole::ComplianceOfficer, UserRole::FacilityManager, UserRole::RegionalDirector] as $role) {
            $actor = User::factory()->role($role)->create();
            $this->actingAs($actor)->get(route('admin.staff-requests'))->assertForbidden();
            $this->patch(route('admin.staff-requests.decide', $placement), ['decision' => 'approve'])->assertForbidden();
            $this->get(route('admin.staff-roster.template'))->assertForbidden();
            $this->post(route('admin.staff-roster.preview'))->assertForbidden();
            $this->post(route('admin.staff-roster.apply'), $preview)->assertForbidden();
        }
        foreach ([User::factory()->role(UserRole::Auditor)->create(), User::factory()->role(UserRole::Admin)->inactive()->create()] as $actor) {
            $this->actingAs($actor)->get(route('admin.staff-requests'))->assertRedirect('/login');
            $this->actingAs($actor)->post(route('admin.staff-roster.apply'), $preview)->assertRedirect('/login');
        }
        $this->assertFalse($placement->user->fresh()->isAssignedStaff());
    }

    public function test_placement_in_an_inactive_region_cannot_be_requested_or_approved(): void
    {
        $region = Region::factory()->create();
        $facility = Facility::factory()->for($region)->create();
        $request = AssignmentRequest::factory()->for($facility)->create();
        $admin = User::factory()->role(UserRole::Admin)->create();
        $region->update(['is_active' => false]);
        $this->actingAs(User::factory()->create())->post(route('onboarding.request'), [
            'facility_id' => $facility->id, 'job_role_id' => $request->job_role_id,
        ])->assertSessionHasErrors('facility_id');
        $this->actingAs($admin)->patch(route('admin.staff-requests.decide', $request), ['decision' => 'approve'])->assertSessionHasErrors('facility_id');
        $this->assertDatabaseHas('assignment_requests', ['id' => $request->id, 'status' => 'pending']);
    }

    public function test_admin_can_review_and_apply_a_thousand_roster_assignments_in_one_batch(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();
        $facility = Facility::factory()->create();
        $job = JobRole::factory()->create();
        $otherFacility = Facility::factory()->create();
        $otherJob = JobRole::factory()->create();
        $staff = User::factory()->count(1000)->create();
        $matching = AssignmentRequest::factory()->for($staff->first())->for($facility)->for($job)->create();
        $conflicting = AssignmentRequest::factory()->for($staff->last())->for($facility)->for($job)->create();
        $rows = $staff->map(fn (User $employee): string => $employee->id === $staff->last()->id
            ? "$employee->email,$otherFacility->id,$otherJob->id"
            : "$employee->email,$facility->id,$job->id");
        $this->actingAs($admin)->get(route('admin.staff-roster.template'))->assertOk()->assertDownload('staff-assignments.csv');
        $preview = $this->postRoster($rows->implode("\n"))->assertOk()->assertSee('1,000 accounts ready')->assertSee('1 request differs from the roster')->assertSee($staff->last()->email);
        $this->assertSame(0, User::whereNotNull('facility_id')->count());
        $this->assertDatabaseCount('compliance_assessments', 0);
        $token = $preview->viewData('token');

        $this->post(route('admin.staff-roster.apply'), ['preview' => $token])->assertRedirectToRoute('admin.staff-roster')->assertSessionHas('status', 'Assigned 1,000 staff accounts.');
        $this->assertSame(999, User::where('facility_id', $facility->id)->where('job_role_id', $job->id)->count());
        $this->assertDatabaseHas('users', ['id' => $staff->last()->id, 'facility_id' => $otherFacility->id, 'job_role_id' => $otherJob->id]);
        $this->assertDatabaseHas('assignment_requests', ['id' => $matching->id, 'status' => 'approved']);
        $this->assertDatabaseHas('assignment_requests', ['id' => $conflicting->id, 'status' => 'closed']);
        $this->assertSame(1000, ComplianceAssessment::where('source', 'assignment')->where('actor_id', $admin->id)->count());
        $this->assertSame($otherFacility->id, ComplianceAssessment::where('employee_id', $staff->last()->id)->sole()->snapshot['facility_id']);
        $this->post(route('admin.staff-roster.apply'), ['preview' => $token])->assertSessionHasErrors('roster');
    }

    public function test_invalid_roster_identifies_the_rows_and_saves_nothing(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();
        $staff = User::factory()->create();
        $facility = Facility::factory()->create();
        $job = JobRole::factory()->create();
        $this->actingAs($admin);
        $valid = "$staff->email,$facility->id,$job->id";
        $this->postRoster("$valid\n$valid")->assertSessionHasErrors(['roster' => 'CSV row 3: this email already appears on row 2.']);
        $this->postRoster("$valid\nunknown@example.test,$facility->id,$job->id")->assertSessionHasErrors(['roster' => 'CSV row 3 (unknown@example.test): No registered account matches this email.']);
        $this->postRoster(implode("\n", array_fill(0, 1001, $valid)))->assertSessionHasErrors(['roster' => 'Split the roster into files of at most 1,000 staff rows.']);
        $this->assertFalse($staff->fresh()->isAssignedStaff());
        $this->assertDatabaseCount('compliance_assessments', 0);
    }

    public function test_admin_cannot_apply_someone_elses_preview_or_overwrite_a_changed_account(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();
        $otherAdmin = User::factory()->role(UserRole::Admin)->create();
        [$first, $second] = User::factory()->count(2)->create();
        $facility = Facility::factory()->create();
        $job = JobRole::factory()->create();
        $this->actingAs($admin);
        $preview = $this->postRoster("$first->email,$facility->id,$job->id\n$second->email,$facility->id,$job->id")->assertOk();
        $data = ['preview' => $preview->viewData('token')];
        $this->actingAs($otherAdmin)->post(route('admin.staff-roster.apply'), $data)->assertSessionHasErrors('roster');
        $this->actingAs($admin)->patch(route('admin.users.assignment', $first), [
            'role' => 'staff', 'is_active' => true, 'facility_id' => $facility->id, 'job_role_id' => $job->id,
        ])->assertSessionHasNoErrors();
        $this->post(route('admin.staff-roster.apply'), $data)->assertSessionHasErrors(['roster' => "CSV row 2 ($first->email): Only active Staff with no existing assignment can be imported."]);
        $this->assertTrue($first->fresh()->isAssignedStaff());
        $this->assertFalse($second->fresh()->isAssignedStaff());
        $this->assertDatabaseCount('compliance_assessments', 1);
    }

    public function test_a_conflicting_request_submitted_after_preview_requires_a_new_review(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();
        $staff = User::factory()->create();
        [$facility, $otherFacility] = Facility::factory()->count(2)->create();
        $job = JobRole::factory()->create();
        $preview = $this->actingAs($admin)->postRoster("$staff->email,$facility->id,$job->id")->assertOk();
        $this->actingAs($staff)->post(route('onboarding.request'), [
            'facility_id' => $otherFacility->id,
            'job_role_id' => $job->id,
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('admin.staff-roster.apply'), ['preview' => $preview->viewData('token')])
            ->assertSessionHasErrors(['roster' => 'An account, placement, or conflicting request changed after preview. Upload the roster again to review the changes.']);
        $this->assertFalse($staff->fresh()->isAssignedStaff());
        $this->assertDatabaseHas('assignment_requests', ['user_id' => $staff->id, 'status' => 'pending']);
        $this->assertDatabaseCount('compliance_assessments', 0);
    }

    private function postRoster(string $rows): TestResponse
    {
        return $this->from(route('admin.staff-roster'))->post(route('admin.staff-roster.preview'), [
            'roster' => UploadedFile::fake()->createWithContent('staff.csv', "email,facility_id,job_role_id\n".$rows),
        ]);
    }
}
