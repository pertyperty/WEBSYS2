<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\FacilitySummaryResource;
use App\Models\Facility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FacilityIndexController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $perPage = (int) ($request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ])['per_page'] ?? 25);

        $facilities = Facility::verifiableBy($request->user())
            ->with('region')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);

        return FacilitySummaryResource::collection($facilities)->response()
            ->header('Cache-Control', 'private, no-store');
    }
}
