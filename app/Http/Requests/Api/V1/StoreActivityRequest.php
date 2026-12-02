<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\ValidatesCampingDateHierarchy;
use App\Models\Camping;
use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreActivityRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'image' => ['nullable', 'string'],
            'place' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'duration_days' => ['required', 'integer', 'min:1'],
            'total_vacancies' => ['required', 'integer', 'min:0'],
            'category_id' => ['required_if:activitable_type,' . Camping::class, 'nullable', 'integer', 'exists:categories,id'],
            'activitable_type' => ['required', 'string', Rule::in([Camping::class, Event::class])],

            // Campos específicos do activitable (aninhados)
            'activitable_data' => ['required', 'array'],

            // ── Camping fields ──
            // Edital e termos
            'activitable_data.notice' => ['nullable', 'url:http,https', 'max:255'],
            'activitable_data.term' => ['nullable', 'url:http,https', 'max:255'],
            // Taxas
            'activitable_data.camper_fee' => ['required_if:activitable_type,' . Camping::class, 'numeric', 'min:0'],
            'activitable_data.servant_fee' => ['required_if:activitable_type,' . Camping::class, 'numeric', 'min:0'],
            // Vagas planejadas (obrigatórias — raffle é preenchido automaticamente)
            'activitable_data.planned_man_vacancies' => ['required_if:activitable_type,' . Camping::class, 'integer', 'min:0'],
            'activitable_data.planned_woman_vacancies' => ['required_if:activitable_type,' . Camping::class, 'integer', 'min:0'],
            'activitable_data.planned_couple_vacancies' => ['required_if:activitable_type,' . Camping::class, 'integer', 'min:0'],
            // Datas de sorteio
            'activitable_data.raffle_camper_subscription_start_date' => ['required_if:activitable_type,' . Camping::class, 'date'],
            'activitable_data.raffle_camper_subscription_end_date' => ['required_if:activitable_type,' . Camping::class, 'date'],
            'activitable_data.raffle_camper_date' => ['required_if:activitable_type,' . Camping::class, 'date'],
            'activitable_data.raffle_servant_subscription_start_date' => ['required_if:activitable_type,' . Camping::class, 'date'],
            'activitable_data.raffle_servant_subscription_end_date' => ['required_if:activitable_type,' . Camping::class, 'date'],
            'activitable_data.raffle_servant_date' => ['required_if:activitable_type,' . Camping::class, 'date'],
            // Datas de registro
            'activitable_data.camper_registration_start_date' => ['required_if:activitable_type,' . Camping::class, 'date'],
            'activitable_data.camper_registration_end_date' => ['required_if:activitable_type,' . Camping::class, 'date'],
            'activitable_data.camper_payment_link' => ['nullable', 'url:http,https', 'max:255'],
            'activitable_data.camper_payment_date' => ['nullable', 'date'],
            'activitable_data.servant_registration_start_date' => ['required_if:activitable_type,' . Camping::class, 'date'],
            'activitable_data.servant_registration_end_date' => ['required_if:activitable_type,' . Camping::class, 'date'],
            'activitable_data.servant_payment_link' => ['nullable', 'url:http,https', 'max:255'],
            'activitable_data.servant_payment_date' => ['nullable', 'date'],

            // Vagas isoladas por setor para esta atividade
            'sector_vacancies' => ['sometimes', 'array'],
            'sector_vacancies.*.sector_id' => ['required_with:sector_vacancies', 'integer', 'exists:sectors,id'],
            'sector_vacancies.*.base_vacancies' => ['required_with:sector_vacancies', 'integer', 'min:0'],
            'sector_vacancies.*.raffle_vacancies' => ['nullable', 'integer', 'min:0'],

            // ── Event fields ──
            // minimal_age, maximal_age e raffle_* são auto-preenchidos pelo backend
            // is_paid_festival é auto-preenchido pelo backend (ticket_price > 0)
            'activitable_data.minimal_age' => ['required_if:activitable_type,' . Event::class, 'integer', 'min:0'],
            'activitable_data.ticket_price' => ['required_if:activitable_type,' . Event::class, 'integer', 'min:0'],
            'activitable_data.sale_start_date' => ['required_if:activitable_type,' . Event::class, 'date'],
            'activitable_data.payment_link' => ['nullable', 'url:http,https', 'max:255'],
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
            $this->validateCampingDateHierarchy(
                $validator,
                $this->input('activitable_type'),
            );
        });
    }
}
