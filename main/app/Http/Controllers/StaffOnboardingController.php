<?php

namespace App\Http\Controllers;

use App\Actions\AssignStaffRoster;
use App\Actions\RecordComplianceAssessment;
use App\Enums\UserRole;
use App\Models\AssignmentRequest;
use App\Models\Region;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StaffOnboardingController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $employee = $request->user();
        abort_unless($employee->is_active, 403);
        if ($employee->role !== UserRole::Staff || $employee->isAssignedStaff()) {
            return redirect()->route('dashboard');
        }

        return view('onboarding', [
            'canRequest' => AssignStaffRoster::canOnboard($employee),
            'placement' => AssignmentRequest::where('user_id', $employee->id)->with(['facility.region', 'jobRole'])->latest('id')->first(),
            'facilities' => AssignStaffRoster::facilities()->with('region')->get(),
            'regions' => Region::active()->orderBy('name')->get(),
            'jobs' => AssignStaffRoster::jobs()->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(AssignStaffRoster::canOnboard($request->user()), 403);
        $data = $request->validate(['facility_id' => ['required', 'integer', 'min:1'], 'job_role_id' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($request, $data): void {
            $employee = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless(AssignStaffRoster::canOnboard($employee), 403);
            if (AssignmentRequest::where('user_id', $employee->id)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['placement' => 'Withdraw your open request before submitting another one.']);
            }
            AssignStaffRoster::validatePlacement((int) $data['facility_id'], (int) $data['job_role_id']);
            AssignmentRequest::create($data + ['user_id' => $employee->id]);
        });

        return to_route('onboarding')->with('status', 'Assignment request submitted.');
    }

    public function withdraw(Request $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $employee = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless(AssignStaffRoster::canOnboard($employee), 403);
            if (! AssignmentRequest::where('user_id', $employee->id)->where('status', 'pending')
                ->update(['status' => 'withdrawn', 'decided_by' => $employee->id, 'decided_at' => now()])) {
                throw ValidationException::withMessages(['placement' => 'You no longer have an open request.']);
            }
        });

        return to_route('onboarding')->with('status', 'Assignment request withdrawn.');
    }

    public function index(): View
    {
        return view('admin.staff-requests', ['placements' => AssignmentRequest::where('status', 'pending')
            ->with(['user', 'facility.region', 'jobRole'])->orderBy('id')->paginate(25)]);
    }

    public function decide(Request $request, AssignmentRequest $assignmentRequest, RecordComplianceAssessment $history): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'decline'])],
            'note' => ['required_if:decision,decline', 'nullable', 'string', 'max:500'],
        ]);
        DB::transaction(function () use ($request, $assignmentRequest, $history, $data): void {
            $employee = User::lockForUpdate()->findOrFail($assignmentRequest->user_id);
            $placement = AssignmentRequest::lockForUpdate()->findOrFail($assignmentRequest->id);
            if ($placement->status !== 'pending' || ! AssignStaffRoster::canOnboard($employee)) {
                throw ValidationException::withMessages(['placement' => 'This request has already changed. Refresh the queue.']);
            }
            if ($data['decision'] === 'approve') {
                AssignStaffRoster::validatePlacement($placement->facility_id, $placement->job_role_id);
                $employee->forceFill(['facility_id' => $placement->facility_id, 'job_role_id' => $placement->job_role_id, 'region_id' => null])->save();
                $history->handle($employee, 'assignment', $request->user());
            }
            $placement->forceFill([
                'status' => $data['decision'] === 'approve' ? 'approved' : 'declined',
                'decision_note' => $data['note'] ?? null,
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
            ])->save();
        });

        return back()->with('status', $data['decision'] === 'approve' ? 'Staff assignment approved.' : 'Request declined.');
    }
}
