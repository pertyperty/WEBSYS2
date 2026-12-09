<?php

namespace App\Http\Controllers;

use App\Actions\AssignStaffRoster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffRosterController extends Controller
{
    public function index(): View
    {
        return view('admin.staff-roster', [
            'facilities' => AssignStaffRoster::facilities()->with('region')->get(),
            'jobs' => AssignStaffRoster::jobs()->get(),
        ]);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(static function (): void {
            echo implode(',', AssignStaffRoster::HEADER)."\r\n";
        }, 'staff-assignments.csv', ['Content-Type' => 'text/csv']);
    }

    public function preview(Request $request, AssignStaffRoster $roster): View
    {
        $request->validate(['roster' => ['required', 'file', 'extensions:csv', 'max:512']]);
        $plan = $roster->preview($roster->read($request->file('roster')->getPathname()));
        $token = (string) Str::uuid();
        Cache::put($this->previewKey($request, $token), $plan, now()->addMinutes(15));
        $groups = collect($plan)->groupBy(fn (array $row): string => $row['facility_id'].':'.$row['job_role_id']);

        return view('admin.staff-roster-preview', [
            'plan' => $plan, 'token' => $token, 'groups' => $groups,
            'conflicts' => collect($plan)->whereNotNull('conflicting_request')->count(),
        ]);
    }

    public function apply(Request $request, AssignStaffRoster $roster): RedirectResponse
    {
        $data = $request->validate(['preview' => ['required', 'uuid']]);
        $key = $this->previewKey($request, $data['preview']);
        $plan = Cache::get($key);
        if (! is_array($plan)) {
            throw ValidationException::withMessages(['roster' => 'This preview is no longer available. Upload your roster again.'])->redirectTo(route('admin.staff-roster'));
        }
        try {
            $roster->apply($plan, $request->user());
        } catch (ValidationException $exception) {
            Cache::forget($key);
            throw $exception->redirectTo(route('admin.staff-roster'));
        }
        Cache::forget($key);

        return to_route('admin.staff-roster')->with('status', sprintf('Assigned %s staff accounts.', number_format(count($plan))));
    }

    private function previewKey(Request $request, string $token): string
    {
        return 'staff-roster:'.hash('sha256', $request->user()->id.':'.$token);
    }
}
