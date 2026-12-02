<?php

namespace App\Http\Requests\Api\V1\Concerns;

use App\Models\Camping;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

trait ValidatesCampingDateHierarchy
{
    /**
     * Hierarquia cronológica das datas de acampamento (da mais alta para a mais baixa).
     * Datas abaixo na hierarquia não podem ser anteriores às datas mais altas.
     *
     * @return array<string, list<array{field: string, label: string}>>
     */
    protected function campingDateHierarchies(): array
    {
        return [
            'Campistas' => [
                ['field' => 'raffle_camper_subscription_start_date', 'label' => 'Início Inscrição (Sorteio)'],
                ['field' => 'raffle_camper_subscription_end_date', 'label' => 'Fim Inscrição (Sorteio)'],
                ['field' => 'raffle_camper_date', 'label' => 'Data do Sorteio'],
                ['field' => 'camper_registration_start_date', 'label' => 'Início Registro (Geral)'],
                ['field' => 'camper_registration_end_date', 'label' => 'Fim Registro (Geral)'],
                ['field' => 'camper_payment_date', 'label' => 'Data Limite de Pgto'],
            ],
            'Servos' => [
                ['field' => 'raffle_servant_subscription_start_date', 'label' => 'Início Inscrição (Sorteio)'],
                ['field' => 'raffle_servant_subscription_end_date', 'label' => 'Fim Inscrição (Sorteio)'],
                ['field' => 'raffle_servant_date', 'label' => 'Data do Sorteio'],
                ['field' => 'servant_registration_start_date', 'label' => 'Início Registro (Geral)'],
                ['field' => 'servant_registration_end_date', 'label' => 'Fim Registro (Geral)'],
                ['field' => 'servant_payment_date', 'label' => 'Data Limite de Pgto'],
            ],
        ];
    }

    /**
     * Converte uma data em Carbon normalizado para início do dia sem deslocamento de fuso horário.
     */
    private function parseDateOnly(mixed $raw): ?Carbon
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if ($raw instanceof \DateTimeInterface) {
            return Carbon::createFromFormat('Y-m-d', $raw->format('Y-m-d'))->startOfDay();
        }

        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $matches) === 1) {
            try {
                return Carbon::createFromFormat('Y-m-d', $matches[1])->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Valida a ordem hierárquica das datas de Campistas e Servos.
     *
     * @param  array<string, mixed>  $baseData  Dados existentes do Camping (usado em edições parciais).
     */
    protected function validateCampingDateHierarchy(Validator $validator, ?string $activitableType, array $baseData = []): void
    {
        if ($activitableType !== Camping::class) {
            return;
        }

        $incoming = $this->input('activitable_data');
        if (! is_array($incoming)) {
            return;
        }

        $merged = array_merge($baseData, $incoming);

        foreach ($this->campingDateHierarchies() as $groupLabel => $hierarchy) {
            /** @var array<int, array{date: Carbon, label: string, formatted: string}|null> $parsed */
            $parsed = [];

            foreach ($hierarchy as $index => $item) {
                $date = $this->parseDateOnly($merged[$item['field']] ?? null);
                $parsed[$index] = $date !== null
                    ? [
                        'date' => $date,
                        'label' => $item['label'],
                        'formatted' => $date->format('d/m/Y'),
                    ]
                    : null;
            }

            $count = count($hierarchy);
            for ($lowerIdx = 1; $lowerIdx < $count; $lowerIdx++) {
                $lower = $parsed[$lowerIdx];
                if ($lower === null) {
                    continue;
                }

                // Encontra o nível superior preenchido mais restritivo violado por esta data
                $violatedHigher = null;
                for ($higherIdx = 0; $higherIdx < $lowerIdx; $higherIdx++) {
                    $higher = $parsed[$higherIdx];
                    if ($higher === null) {
                        continue;
                    }

                    if ($lower['date']->lt($higher['date'])) {
                        if ($violatedHigher === null || $higher['date']->gte($violatedHigher['date'])) {
                            $violatedHigher = $higher;
                        }
                    }
                }

                if ($violatedHigher !== null) {
                    $fieldKey = 'activitable_data.' . $hierarchy[$lowerIdx]['field'];
                    $validator->errors()->add(
                        $fieldKey,
                        sprintf(
                            'Em %s, a data "%s" (%s) não pode ser anterior à data "%s" (%s).',
                            $groupLabel,
                            $lower['label'],
                            $lower['formatted'],
                            $violatedHigher['label'],
                            $violatedHigher['formatted'],
                        )
                    );
                }
            }
        }
    }

    /**
     * Mensagens de validação em português para taxas de inscrição e preço de ingresso.
     *
     * @return array<string, string>
     */
    protected function activityFeeMessages(): array
    {
        return [
            'activitable_data.camper_fee.min' => 'A Taxa de Inscrição de Campistas não pode ser menor que R$ 0,00.',
            'activitable_data.camper_fee.numeric' => 'A Taxa de Inscrição de Campistas deve ser um valor numérico válido.',
            'activitable_data.camper_fee.required_if' => 'Informe o valor da Taxa de Inscrição de Campistas.',
            'activitable_data.servant_fee.min' => 'A Taxa de Inscrição de Servos não pode ser menor que R$ 0,00.',
            'activitable_data.servant_fee.numeric' => 'A Taxa de Inscrição de Servos deve ser um valor numérico válido.',
            'activitable_data.servant_fee.required_if' => 'Informe o valor da Taxa de Inscrição de Servos.',
            'activitable_data.ticket_price.min' => 'O Preço do Ingresso do Evento não pode ser menor que R$ 0,00.',
            'activitable_data.ticket_price.integer' => 'O Preço do Ingresso do Evento deve ser um valor inteiro igual ou maior que zero.',
            'activitable_data.ticket_price.required_if' => 'Informe o Preço do Ingresso do Evento.',
            'activitable_data.notice.url' => 'O link do Edital deve ser uma URL válida iniciada por http:// ou https://.',
            'activitable_data.term.url' => 'O link dos Termos deve ser uma URL válida iniciada por http:// ou https://.',
            'activitable_data.camper_payment_link.url' => 'O link de pagamento de campistas deve ser uma URL válida iniciada por http:// ou https://.',
            'activitable_data.servant_payment_link.url' => 'O link de pagamento de servos deve ser uma URL válida iniciada por http:// ou https://.',
            'activitable_data.payment_link.url' => 'O link de pagamento do evento deve ser uma URL válida iniciada por http:// ou https://.',
        ];
    }
}
