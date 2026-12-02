<?php

namespace App\Services;

use App\Models\Camping;
use App\Models\InboxMessage;
use App\Models\PreRegistration;

class SubscriptionApprovalService
{
    /**
     * Verifica se a inscrição atende a todos os requisitos para ser considerada "Apta"
     * (e portanto automaticamente aprovada).
     *
     * - Campista (Acampamento): sorteado + taxa paga + foto enviada + formulário preenchido e não devolvido + não desistente
     * - Servo (Acampamento): sorteado + taxa paga + foto enviada + não desistente
     * - Evento: taxa paga (ou evento gratuito) + não desistente
     */
    public function isApto(PreRegistration $subscription): bool
    {
        $subscription->loadMissing(['activity.activitable', 'campingPreRegistration']);

        $campingPreReg = $subscription->campingPreRegistration;
        if ($campingPreReg && (bool) $campingPreReg->is_quitter) {
            return false;
        }

        $isCamping = $subscription->activity && $subscription->activity->activitable_type === Camping::class;

        if (! $isCamping) {
            $ticketPrice = (float) ($subscription->activity?->activitable?->ticket_price ?? 0);

            return (bool) $subscription->is_fee_paid || $ticketPrice <= 0;
        }

        if (! $campingPreReg) {
            return false;
        }

        $wasSelected = $campingPreReg->selection_method_id !== null;
        $paidFee = (bool) $subscription->is_fee_paid;
        $hasPhoto = (bool) $campingPreReg->has_taken_new_photo;

        if (! $wasSelected || ! $paidFee || ! $hasPhoto) {
            return false;
        }

        if ($subscription->subscription_type === 'Campista') {
            $hasAnsweredForm = $subscription->relationLoaded('answers')
                ? $subscription->answers->isNotEmpty()
                : $subscription->answers()->exists();

            return $hasAnsweredForm && ! (bool) $subscription->is_form_returned;
        }

        return true;
    }

    /**
     * Sincroniza camping_pre_registration.is_approved com o status Apto.
     * Envia notificação "Inscrição Aprovada!" no Inbox na primeira vez que o campista fica Apto.
     */
    public function syncApprovalStatus(PreRegistration $subscription): bool
    {
        $subscription->refresh();
        $subscription->loadMissing(['activity.activitable', 'campingPreRegistration']);

        $isApto = $this->isApto($subscription);

        if ($subscription->campingPreRegistration) {
            $wasApprovedBefore = (bool) $subscription->campingPreRegistration->is_approved;

            if ($wasApprovedBefore !== $isApto) {
                $subscription->campingPreRegistration->update([
                    'is_approved' => $isApto,
                ]);
            }

            if ($isApto && $subscription->user_id && $subscription->subscription_type === 'Campista') {
                $activityName = $subscription->activity->name ?? 'Acampamento';
                $title = 'Inscrição Aprovada!';
                $content = "Parabéns! Todos os requisitos da sua inscrição para a atividade {$activityName} foram concluídos e sua inscrição está oficialmente aprovada! Prepare-se para o acampamento.";

                $alreadySent = InboxMessage::where('user_id', $subscription->user_id)
                    ->where('title', $title)
                    ->where('content', $content)
                    ->exists();

                if (! $alreadySent) {
                    InboxMessage::create([
                        'user_id' => $subscription->user_id,
                        'title' => $title,
                        'content' => $content,
                    ]);
                }
            }
        }

        return $isApto;
    }
}
