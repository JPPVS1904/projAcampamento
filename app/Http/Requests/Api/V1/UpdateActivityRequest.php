<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\ValidatesCampingDateHierarchy;
use App\Models\Activity;
use App\Models\Camping;
use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateActivityRequest extends FormRequest
{
    use ValidatesCampingDateHierarchy;
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Campos gerais da Activity
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'image' => ['sometimes', 'nullable', 'string'],
            'place' => ['sometimes', 'required', 'string', 'max:255'],
            'start_date' => ['sometimes', 'required', 'date'],
            'duration_days' => ['sometimes', 'required', 'integer', 'min:1'],
            'total_vacancies' => ['sometimes', 'required', 'integer', 'min:0'],
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'activitable_type' => ['sometimes', 'required', 'string', Rule::in([Camping::class, Event::class])],

            // Campos específicos do activitable (aninhados)
            'activitable_data' => ['sometimes', 'required', 'array'],

            // ── Camping fields ──
            'activitable_data.notice' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'activitable_data.term' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'activitable_data.camper_fee' => ['sometimes', 'numeric', 'min:0'],
            'activitable_data.servant_fee' => ['sometimes', 'numeric', 'min:0'],
            'activitable_data.planned_man_vacancies' => ['sometimes', 'integer', 'min:0'],
            'activitable_data.planned_woman_vacancies' => ['sometimes', 'integer', 'min:0'],
            'activitable_data.planned_couple_vacancies' => ['sometimes', 'integer', 'min:0'],
            'activitable_data.raffle_camper_subscription_start_date' => ['sometimes', 'date'],
            'activitable_data.raffle_camper_subscription_end_date' => ['sometimes', 'date'],
            'activitable_data.raffle_camper_date' => ['sometimes', 'date'],
            'activitable_data.raffle_servant_subscription_start_date' => ['sometimes', 'date'],
            'activitable_data.raffle_servant_subscription_end_date' => ['sometimes', 'date'],
            'activitable_data.raffle_servant_date' => ['sometimes', 'date'],
            'activitable_data.camper_registration_start_date' => ['sometimes', 'date'],
            'activitable_data.camper_registration_end_date' => ['sometimes', 'date'],
            'activitable_data.camper_payment_link' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'activitable_data.camper_payment_date' => ['sometimes', 'nullable', 'date'],
            'activitable_data.servant_registration_start_date' => ['sometimes', 'date'],
            'activitable_data.servant_registration_end_date' => ['sometimes', 'date'],
            'activitable_data.servant_payment_link' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'activitable_data.servant_payment_date' => ['sometimes', 'nullable', 'date'],

            // Vagas isoladas por setor para esta atividade
            'sector_vacancies' => ['sometimes', 'array'],
            'sector_vacancies.*.sector_id' => ['required_with:sector_vacancies', 'integer', 'exists:sectors,id'],
            'sector_vacancies.*.base_vacancies' => ['required_with:sector_vacancies', 'integer', 'min:0'],
            'sector_vacancies.*.raffle_vacancies' => ['nullable', 'integer', 'min:0'],

            // ── Event fields ──
            'activitable_data.minimal_age' => ['sometimes', 'integer', 'min:0'],
            'activitable_data.ticket_price' => ['sometimes', 'integer', 'min:0'],
            'activitable_data.sale_start_date' => ['sometimes', 'date'],
            'activitable_data.payment_link' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->activityFeeMessages();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $this->has('activitable_data')) {
                return;
            }

            /** @var Activity|null $activity */
            $activity = $this->route('activity');
            $activitableType = $this->input('activitable_type') ?? $activity?->activitable_type;
            $baseData = ($activity && $activity->activitable_type === Camping::class && $activity->activitable)
                ? $activity->activitable->toArray()
                : [];

            $this->validateCampingDateHierarchy($validator, $activitableType, $baseData);
        });
    }
}
