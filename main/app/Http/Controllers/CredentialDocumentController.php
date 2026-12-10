<?php

namespace App\Http\Controllers;

use App\Actions\SelectEffectiveCredential;
use App\Actions\SubmitCredential;
use App\Enums\CredentialStatus;
use App\Enums\UserRole;
use App\Http\Requests\StoreCredentialDocumentRequest;
use App\Models\CredentialDocument;
use App\Models\EmployeeTraining;
use App\Models\Facility;
use App\Models\Qualification;
use App\Models\Region;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use League\Flysystem\FilesystemException;

class CredentialDocumentController extends Controller
{
    public function index(Request $request): View
    {
        $viewer = $request->user();
        $canFilterLocation = $viewer->role !== UserRole::Staff;
        $sortOptions = $canFilterLocation
            ? ['newest', 'oldest', 'expiring_soon', 'region', 'status']
            : ['newest', 'oldest', 'expiring_soon', 'status'];

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(CredentialStatus::class)],
            'region_id' => ['nullable', 'integer', 'min:1'],
            'facility_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'string', Rule::in($sortOptions)],
        ]);

        $search = '%'.addcslashes($filters['search'] ?? '', '\\%_').'%';
        $regionId = $canFilterLocation ? ($filters['region_id'] ?? null) : null;
        $facilityId = $canFilterLocation ? ($filters['facility_id'] ?? null) : null;
        $sort = $filters['sort'] ?? 'newest';

        $query = CredentialDocument::visibleTo($viewer)
            ->with(['employee', 'qualification', 'facility.region'])
            ->when($search !== '%%', fn (Builder $query): Builder => $query->where(fn (Builder $names): Builder => $names
                ->where('reference', 'like', $search)
                ->orWhereHas('employee', fn (Builder $employees): Builder => $employees->where('name', 'like', $search))
                ->orWhereHas('qualification', fn (Builder $qualifications): Builder => $qualifications->where('name', 'like', $search))))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->when($regionId, fn (Builder $query, int $region): Builder => $query->whereHas('facility', fn (Builder $facilities): Builder => $facilities->where('region_id', $region)))
            ->when($facilityId, fn (Builder $query, int $facility): Builder => $query->where('facility_id', $facility));

        match ($sort) {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'expiring_soon' => $query->orderByRaw('expires_at IS NULL')->orderBy('expires_at')->orderByDesc('id'),
            'region' => $query->orderBy(
                Region::select('regions.name')
                    ->join('facilities', 'facilities.region_id', '=', 'regions.id')
                    ->whereColumn('facilities.id', 'credential_documents.facility_id')
                    ->limit(1)
            )->orderByDesc('id'),
            'status' => $query->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'rejected' THEN 1 WHEN 'approved' THEN 2 ELSE 3 END")->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        $visibleFacilityIds = $canFilterLocation
            ? CredentialDocument::visibleTo($viewer)->whereNotNull('facility_id')->select('facility_id')->distinct()
            : null;

        return view('credentials.index', [
            'documents' => $query->paginate(15)->withQueryString(),
            'statuses' => CredentialStatus::cases(),
            'regions' => $canFilterLocation
                ? Region::whereIn('id', Facility::whereIn('id', $visibleFacilityIds)->select('region_id')->distinct())->orderBy('name')->get()
                : collect(),
            'facilities' => $canFilterLocation
                ? Facility::whereIn('id', $visibleFacilityIds)->with('region')->orderBy('name')->get()
                : collect(),
            'canFilterLocation' => $canFilterLocation,
            'sort' => $sort,
        ]);
    }

    public function create(Request $request): View
    {
        return view('credentials.create', [
            'qualifications' => Qualification::active()->whereHas('safetyDomain', fn (Builder $query): Builder => $query->active())
                ->with('safetyDomain')->orderBy('name')->get(),
            'enrollments' => EmployeeTraining::where('employee_id', $request->user()->id)->with('trainingCourse.qualification')->orderByDesc('id')->get(),
            'maxUploadKiB' => config('credentials.max_upload_kib'),
        ]);
    }

    public function store(StoreCredentialDocumentRequest $request, SubmitCredential $submission): RedirectResponse
    {
        $document = $submission->handle($request->user(), $request->file('file'), $request->safe()->only(['qualification_id', 'issued_at', 'expires_at', 'employee_training_id']));

        return to_route('credentials.show', $document)->with('status', 'Evidence submitted for officer review.');
    }

    public function show(Request $request, int $document, SelectEffectiveCredential $selection): View
    {
        $record = CredentialDocument::visibleTo($request->user())
            ->with(['employee', 'qualification.safetyDomain', 'employeeTraining.trainingCourse', 'facility', 'jobRole', 'events.actor'])->findOrFail($document);
        try {
            $available = Storage::disk('local')->exists($record->private_path);
        } catch (FilesystemException $exception) {
            report($exception);
            $available = false;
        }

        return view('credentials.show', [
            'document' => $record,
            'available' => $available,
            'effective' => $selection->find($record->employee, $record->qualification),
        ]);
    }
}
