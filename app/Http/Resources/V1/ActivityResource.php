<?php

namespace App\Http\Resources\V1;

use App\Models\Activity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Activity */
class ActivityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $sectorVacancies = [];
        if ($this->relationLoaded('sectors') && $this->sectors->isNotEmpty()) {
            $sectorVacancies = $this->sectors->map(fn ($sector) => [
                'id' => $sector->id,
                'sector_id' => $sector->id,
                'name' => $sector->name,
                'place' => $sector->place,
                'base_vacancies' => (int) $sector->pivot->base_vacancies,
                'raffle_vacancies' => (int) $sector->pivot->raffle_vacancies,
            ])->values()->all();
        } elseif ($this->relationLoaded('category') && $this->category && $this->category->relationLoaded('sectors')) {
            $sectorVacancies = $this->category->sectors->map(fn ($sector) => [
                'id' => $sector->id,
                'sector_id' => $sector->id,
                'name' => $sector->name,
                'place' => $sector->place,
                'base_vacancies' => (int) $sector->pivot->base_vacancies,
                'raffle_vacancies' => (int) $sector->pivot->raffle_vacancies,
            ])->values()->all();
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'image' => $this->image,
            'place' => $this->place,
            'year' => $this->year,
            'start_date' => $this->start_date,
            'duration_days' => $this->duration_days,
            'total_vacancies' => $this->total_vacancies,
            'pre_registrations_count' => $this->pre_registrations_count ?? 0,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category'),
            'sector_vacancies' => $sectorVacancies,
            'activitable_type' => $this->activitable_type,
            'activitable_id' => $this->activitable_id,
            'activitable' => $this->whenLoaded('activitable'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
        ];
    }
}
