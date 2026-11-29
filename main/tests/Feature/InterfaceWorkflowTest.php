<?php

namespace Tests\Feature;

use App\Enums\CredentialStatus;
use App\Enums\UserRole;
use App\Models\Audit;
use App\Models\AuditFinding;
use App\Models\CredentialDocument;
use App\Models\EmployeeTraining;
use App\Models\Facility;
use App\Models\JobRole;
use App\Models\Qualification;
use App\Models\TrainingCourse;
use App\Models\User;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InterfaceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_search_keeps_current_scope_and_preserves_query_on_pagination(): void
    {
        $facility = Facility::factory()->create();
        $manager = User::factory()->create(['role' => UserRole::FacilityManager, 'facility_id' => $facility->id]);
        User::factory()->count(16)->for(JobRole::factory())->create(['facility_id' => $facility->id, 'name' => 'Matching employee']);
        User::factory()->for(Facility::factory())->for(JobRole::factory())->create(['name' => 'Matching outside employee']);
        User::factory()->for(JobRole::factory())->create(['facility_id' => $facility->id, 'name' => 'Unrelated person']);

        $this->actingAs($manager)->get('/employees?search=Matching')->assertOk()->assertSee('Matching employee')
            ->assertDontSee('Matching outside employee')->assertDontSee('Unrelated person')->assertSee('search=Matching');
        $this->get('/employees?search='.str_repeat('x', 101))->assertSessionHasErrors('search');
    }

    public function test_admin_can_find_accounts_by_email_without_unrelated_results(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $target = User::factory()->create(['name' => 'Target person', 'email' => 'findme@example.test']);
        User::factory()->create(['name' => 'Unrelated person']);

        $this->actingAs($admin)->get('/admin/users?search=findme%40example.test')->assertOk()
            ->assertSee($target->name)->assertDontSee('Unrelated person');
        $this->get('/admin/users?search[]=invalid')->assertSessionHasErrors('search');
    }

    public function test_staff_overview_links_to_own_next_steps_without_administration(): void
    {
        $employee = User::factory()->for(Facility::factory())->for(JobRole::factory())->create();
        $employee->jobRole->qualifications()->attach(Qualification::factory()->create());

        $this->actingAs($employee)->get('/dashboard')->assertOk()->assertSee('Your next steps')
            ->assertSee(route('employees.show', $employee), false)->assertDontSee('Accounts &amp; access', false)
            ->assertSee('Requirements not met')
            ->assertSee('This system-calculated assessment does not independently authorize deployment.')
            ->assertViewHas('ownAssessment', fn (array $result): bool => $result['employee_id'] === $employee->id && $result['status'] === 'not_eligible');
    }

    public function test_employee_readiness_explains_the_calculated_status(): void
    {
        $employee = User::factory()->for(Facility::factory())->for(JobRole::factory())->create();
        $employee->jobRole->qualifications()->attach(Qualification::factory()->create());

        $response = $this->actingAs($employee)->get(route('employees.show', $employee))->assertOk()
            ->assertSee('Requirements not met')
            ->assertSee('This is a system-calculated requirements assessment, not an independent authorization for deployment.');

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $document->loadHTML($response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);
        $assessmentBadges = $xpath->query(
            "//section[contains(concat(' ', normalize-space(@class), ' '), ' panel ') and contains(concat(' ', normalize-space(@class), ' '), ' mb-6 ')]//span[contains(concat(' ', normalize-space(@class), ' '), ' status-badge ')]"
        );

        $this->assertSame(1, $assessmentBadges->length);
    }

    public function test_staff_can_submit_evidence_while_required_training_is_pending(): void
    {
        $employee = User::factory()->for(Facility::factory())->for(JobRole::factory())->create();
        $qualification = Qualification::factory()->requiringTraining()->create();
        $employee->jobRole->qualifications()->attach($qualification);
        $course = TrainingCourse::factory()->published()->for($qualification)->create();
        EmployeeTraining::factory()->for($employee, 'employee')->for($course, 'trainingCourse')->create();

        $this->actingAs($employee)->get(route('employees.show', $employee))->assertOk()
            ->assertSee(route('training-courses.index'), false)
            ->assertSee(route('credentials.create', ['qualification' => $qualification->id]), false)
            ->assertSee('You can submit evidence while training is pending, but it cannot be approved until the required training is completed.');
    }

    #[DataProvider('pendingCredentialApprovalCases')]
    public function test_pending_submission_guidance_distinguishes_previous_approval_states(string $previousApproval): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00', 'Asia/Manila'));
        $employee = User::factory()->for(Facility::factory())->for(JobRole::factory())->create();
        $qualification = Qualification::factory()->create();
        $employee->jobRole->qualifications()->attach($qualification);

        if ($previousApproval === 'valid') {
            CredentialDocument::factory()->create([
                'employee_id' => $employee->id,
                'qualification_id' => $qualification->id,
                'status' => CredentialStatus::Approved,
                'issued_at' => '2026-01-01',
                'expires_at' => '2027-01-01',
            ]);
        } elseif ($previousApproval === 'expired') {
            CredentialDocument::factory()->create([
                'employee_id' => $employee->id,
                'qualification_id' => $qualification->id,
                'status' => CredentialStatus::Approved,
                'issued_at' => '2026-01-01',
                'expires_at' => '2026-11-09',
            ]);
        } elseif ($previousApproval === 'invalid') {
            CredentialDocument::factory()->create([
                'employee_id' => $employee->id,
                'qualification_id' => $qualification->id,
                'status' => CredentialStatus::Approved,
                'issued_at' => '2026-11-11',
                'expires_at' => '2027-01-01',
            ]);
        }

        CredentialDocument::factory()->create([
            'employee_id' => $employee->id,
            'qualification_id' => $qualification->id,
            'status' => CredentialStatus::Pending,
        ]);

        $response = $this->actingAs($employee)->get(route('employees.show', $employee))->assertOk();

        if ($previousApproval === 'valid') {
            $response->assertSee('An earlier valid approval remains in effect.')
                ->assertDontSee('The previous approval has expired');
        } elseif ($previousApproval === 'expired') {
            $response->assertSee('The previous approval has expired; this renewal is awaiting review.')
                ->assertDontSee('No credential has been approved yet');
        } elseif ($previousApproval === 'invalid') {
            $response->assertSee('An approved credential is not currently valid; this submission is awaiting review.')
                ->assertDontSee('No credential has been approved yet');
        } else {
            $response->assertSee('No credential has been approved yet; this submission is awaiting review.')
                ->assertDontSee('The previous approval has expired');
        }
    }

    public static function pendingCredentialApprovalCases(): array
    {
        return [
            'valid previous approval' => ['valid'],
            'no previous approval' => ['none'],
            'expired previous approval' => ['expired'],
            'approved but not yet valid' => ['invalid'],
        ];
    }

    public function test_form_controls_have_labels_across_current_workflows(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $employee = User::factory()->for(Facility::factory())->for(JobRole::factory())->create();
        $document = CredentialDocument::factory()->create(['employee_id' => $employee->id]);
        $officer = User::factory()->create(['role' => UserRole::ComplianceOfficer]);
        $pages = [
            [$admin, '/admin/users'], [$admin, '/regions/create'], [$admin, '/facilities/create'],
            [$admin, '/job-roles/create'], [$admin, '/safety-domains/create'], [$admin, '/qualifications/create'],
            [$admin, '/training-courses/create'], [$admin, '/employees'], [$admin, '/profile'],
            [$employee, '/credentials/create'], [$employee, '/credentials'], [$officer, '/credentials/'.$document->id],
        ];
        foreach ($pages as [$viewer, $url]) {
            $response = $this->actingAs($viewer)->get($url)->assertOk();
            $this->assertControlsHaveLabels($response->getContent(), $url);
        }
    }

    public function test_public_auth_forms_use_labels_and_product_copy(): void
    {
        foreach (['/login', '/register', '/forgot-password'] as $url) {
            $response = $this->get($url)->assertOk()->assertDontSee('local demo')->assertDontSee('classroom');
            $this->assertControlsHaveLabels($response->getContent(), $url);
        }
    }

    public function test_finding_update_requires_an_explicit_status_and_keeps_the_choice_after_validation(): void
    {
        $finding = AuditFinding::factory()->create(['status' => 'pending_verification']);
        $url = route('findings.show', $finding);
        $response = $this->actingAs($finding->audit->author)->get($url)->assertOk();
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $document->loadHTML($response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);
        $selected = $xpath->query('//select[@name="status"]/option[@selected]');

        $this->assertSame(1, $selected->length);
        $this->assertSame('', $selected->item(0)->getAttribute('value'));
        $this->assertTrue($selected->item(0)->hasAttribute('disabled'));

        $this->from($url)->post(route('finding-updates.store', $finding), [
            'status' => 'resolved', 'note' => '',
        ])->assertRedirect($url)->assertSessionHasErrors('note');

        $this->get($url)->assertOk()->assertSee('value="resolved" selected', false);
        $this->assertSame('pending_verification', $finding->fresh()->status);
        $this->assertDatabaseCount('finding_updates', 0);
    }

    public function test_manager_sees_resolved_guidance_instead_of_an_unusable_update_form(): void
    {
        $finding = AuditFinding::factory()->create(['status' => 'resolved']);

        $this->actingAs($finding->assignee)->get(route('findings.show', $finding))->assertOk()
            ->assertSee('A compliance officer must reopen it before further updates.')
            ->assertDontSee('Save update')
            ->assertDontSee('name="status"', false);
    }

    public function test_officer_keeps_the_update_form_to_reopen_resolved_findings(): void
    {
        $finding = AuditFinding::factory()->create(['status' => 'resolved']);

        $this->actingAs($finding->audit->author)->get(route('findings.show', $finding))->assertOk()
            ->assertSee('Reopen')->assertSee('Save update')
            ->assertDontSee('No further action needed');
    }

    public function test_people_list_displays_employee_readiness_and_accounts_filter_unassigned_staff(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $facility = Facility::factory()->create(['name' => 'Manila Hub']);
        $job = JobRole::factory()->create(['name' => 'Cold Driver']);
        $qualification = Qualification::factory()->create();
        $job->qualifications()->attach($qualification);
        $assigned = User::factory()->assignedTo($facility, $job)->create(['name' => 'Assigned Staff']);
        $unassigned = User::factory()->create(['name' => 'Waiting Staff']);

        $this->actingAs($admin)->get('/employees')->assertOk()
            ->assertSee($assigned->name)->assertSee('Requirements not met')->assertSee('0/1 met')
            ->assertSee('Compliance statuses are system-calculated from assigned requirements; they do not independently authorize deployment.');
        $this->get('/admin/users?assignment=unassigned')->assertOk()
            ->assertViewHas('users', fn ($rows): bool => $rows->modelKeys() === [$unassigned->id])
            ->assertSee('Unassigned');
        $this->get('/admin/users?assignment=invalid')->assertSessionHasErrors('assignment');
    }

    public function test_facility_manager_finding_detail_does_not_link_to_inaccessible_regional_audit(): void
    {
        $facility = Facility::factory()->create();
        $regionalAudit = Audit::factory()->create(['region_id' => $facility->region_id, 'facility_id' => null]);
        $finding = AuditFinding::factory()->create([
            'audit_id' => $regionalAudit->id,
            'facility_id' => $facility->id,
            'region_id' => $facility->region_id,
        ]);

        $this->actingAs($finding->assignee)->get(route('findings.show', $finding))->assertOk()
            ->assertSee($regionalAudit->title)
            ->assertDontSee(route('audits.show', $regionalAudit), false);
    }

    public function test_connected_workflow_links_respect_role_and_scope_boundaries(): void
    {
        $facility = Facility::factory()->create();
        $otherFacility = Facility::factory()->create(['region_id' => $facility->region_id]);
        $job = JobRole::factory()->create();
        $qualification = Qualification::factory()->create();
        $job->qualifications()->attach($qualification);
        $employee = User::factory()->assignedTo($facility, $job)->create();
        $document = CredentialDocument::factory()->for($employee, 'employee')->for($qualification)->approved()->create([
            'issued_at' => now('Asia/Manila')->toDateString(),
            'expires_at' => now('Asia/Manila')->addMonths(6)->toDateString(),
        ]);
        $officer = User::factory()->create(['role' => UserRole::ComplianceOfficer]);
        $manager = User::factory()->role(UserRole::FacilityManager)->assignedTo($facility)->create();

        $this->actingAs($officer)->get(route('employees.show', $employee))->assertOk()
            ->assertSee(route('credentials.show', $document), false);
        $this->actingAs($manager)->get(route('employees.show', $employee))->assertOk()
            ->assertDontSee(route('credentials.show', $document), false);
        $this->actingAs($officer)->get(route('reports.index', ['type' => 'readiness']))->assertOk()
            ->assertSee('Requirements met')->assertDontSee('>Eligible<', false);

        $audit = Audit::factory()->create([
            'region_id' => $facility->region_id,
            'facility_id' => $facility->id,
            'snapshot' => [
                'region_name' => $facility->region->name,
                'facility_name' => $facility->name,
                'employees' => [[
                    'employee_id' => $employee->id,
                    'employee_name' => $employee->name,
                    'facility_name' => $facility->name,
                    'job_role_name' => $job->name,
                    'status' => 'eligible',
                    'satisfied_count' => 1,
                    'required_count' => 1,
                ]],
            ],
        ]);

        $this->actingAs($manager)->get(route('audits.show', $audit))->assertOk()
            ->assertSee(route('employees.show', $employee), false);

        $employee->forceFill(['facility_id' => $otherFacility->id])->save();

        $this->actingAs($manager)->get(route('audits.show', $audit))->assertOk()
            ->assertSee($employee->name)
            ->assertDontSee(route('employees.show', $employee), false);
    }

    public function test_people_list_filters_by_compliance_status_and_dashboard_cards_link_to_filtered_views(): void
    {
        $facility = Facility::factory()->create();
        $job = JobRole::factory()->create();
        $qualification = Qualification::factory()->create();
        $job->qualifications()->attach($qualification);
        $met = User::factory()->assignedTo($facility, $job)->create(['name' => 'Compliant Driver']);
        CredentialDocument::factory()->for($met, 'employee')->for($qualification)->approved()->create([
            'issued_at' => now('Asia/Manila')->toDateString(),
            'expires_at' => now('Asia/Manila')->addMonths(6)->toDateString(),
        ]);
        $unmet = User::factory()->assignedTo($facility, $job)->create(['name' => 'Missing Driver']);
        $incomplete = User::factory()->create(['name' => 'Unassigned Driver']);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertSee(route('employees.index', ['status' => 'eligible']), false)
            ->assertSee(route('employees.index', ['status' => 'not_eligible']), false)
            ->assertSee(route('employees.index', ['status' => 'not_assessable']), false);

        $this->get('/employees?status=eligible')->assertOk()
            ->assertViewHas('employees', fn ($rows): bool => $rows->modelKeys() === [$met->id]);
        $this->get('/employees?status=not_eligible')->assertOk()
            ->assertViewHas('employees', fn ($rows): bool => $rows->modelKeys() === [$unmet->id]);
        $this->get('/employees?status=not_assessable')->assertOk()
            ->assertViewHas('employees', fn ($rows): bool => $rows->modelKeys() === [$incomplete->id]);
        $this->get('/employees?status=invalid')->assertSessionHasErrors('status');
    }

    private function assertControlsHaveLabels(string $html, string $url): void
    {
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//input[not(@type="hidden") and not(@type="submit") and not(@type="button")]|//select|//textarea') as $field) {
            $id = $field->getAttribute('id');
            $hasLabel = $xpath->query('ancestor::label', $field)->length > 0;
            if ($id !== '') {
                foreach ($xpath->query('//label[@for]') as $label) {
                    $hasLabel = $hasLabel || $label->getAttribute('for') === $id;
                }
            }
            $this->assertTrue($hasLabel, $url.' has an unlabeled '.$field->getAttribute('name').' control.');
        }
    }
}
