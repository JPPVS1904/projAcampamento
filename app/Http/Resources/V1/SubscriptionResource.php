<?php

namespace App\Http\Resources\V1;

use App\Models\Camping;
use App\Models\PreRegistration;
use App\Services\SubscriptionApprovalService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

/** @mixin PreRegistration */
class SubscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $campingPreReg = $this->whenLoaded('campingPreRegistration');
        $activity = $this->whenLoaded('activity');

        $allocatedSector = null;
        if ($this->subscription_type === 'Servo' && $this->activity_id && $this->user_id) {
            $allocatedSector = DB::table('categories_sectors_users')
                ->join('categories_sectors', 'categories_sectors.id', '=', 'categories_sectors_users.categories_sectors_id')
                ->join('sectors', 'sectors.id', '=', 'categories_sectors.sector_id')
                ->where('categories_sectors_users.user_id', $this->user_id)
                ->where('categories_sectors_users.activity_id', $this->activity_id)
                ->whereNull('categories_sectors_users.deleted_at')
                ->value('sectors.name');
        }

        $vacancyCategory = null;
        if (
            $this->subscription_type === 'Campista'
            && $this->relationLoaded('activity')
            && $this->activity?->activitable_type === Camping::class
        ) {
            if ($this->relationLoaded('campingPreRegistration') && $this->campingPreRegistration && $this->campingPreRegistration->spouse_id !== null) {
                $vacancyCategory = 'Casal';
            } elseif ($this->relationLoaded('user') && $this->user) {
                $vacancyCategory = $this->user->sex === 'F' ? 'Feminina' : 'Masculina';
            }
        }

        $isApto = app(SubscriptionApprovalService::class)->isApto($this->resource);

        return [
            'id' => $this->id,
            'subscription_type' => $this->subscription_type,
            'vacancy_category' => $vacancyCategory,
            'paid_the_fee' => (bool) $this->is_fee_paid,
            'was_selected' => $campingPreReg && isset($campingPreReg->selection_method_id)
                ? $campingPreReg->selection_method_id !== null
                : false,
            'selection_method_id' => $campingPreReg->selection_method_id ?? null,
            'substitute_position' => $campingPreReg->substitute_position ?? null,
            'spouse_id' => $campingPreReg->spouse_id ?? null,
            'is_quitter' => $campingPreReg ? (bool) ($campingPreReg->is_quitter ?? false) : false,
            'is_apto' => $isApto,
            'is_approved' => $isApto,
            'has_taken_new_photo' => $campingPreReg ? (bool) ($campingPreReg->has_taken_new_photo ?? false) : false,
            'allocated_sector' => $allocatedSector,
            'has_answered_form' => $this->answers()->exists(),
            'is_form_returned' => (bool) $this->is_form_returned,
            'return_instructions' => $this->return_instructions,
            'returned_fields' => $this->returned_fields,
            'payment_code' => $this->payment_code,
            'qrcode_data' => $this->qrcode_data,
            'used_qrcode' => (bool) $this->is_qrcode_used,
            'user_id' => $this->user_id,
            'user' => UserResource::make($this->whenLoaded('user')),
            'activity_id' => $this->activity_id,
            'event' => $this->when($activity, function () use ($activity) {
                return [
                    'id' => $activity->id,
                    'name' => $activity->name,
                    'image' => $activity->image,
                    'place' => $activity->place,
                    'year' => $activity->year,
                    'start_date' => $activity->start_date,
                    'duration_days' => $activity->duration_days,
                    'total_vacancies' => $activity->total_vacancies,
                    'activitable_type' => $activity->activitable_type,
                    'activitable_id' => $activity->activitable_id,
                    'activitable' => $activity->activitable,
                    'category' => $activity->category,
                ];
            }),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
