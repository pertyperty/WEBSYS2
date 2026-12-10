<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FacilitySummaryResource extends JsonResource
{
    /** @return array<string, int|string> */
    public function toArray(Request $request): array
    {
        return [
            'facility_id' => $this->id,
            'name' => $this->name,
            'region' => $this->region->name,
        ];
    }
}
