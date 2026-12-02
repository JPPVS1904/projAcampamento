<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Camping;
use App\Models\InboxMessage;
use App\Models\PreRegistration;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CoupleCancellationService
{
    public const ACTION_TYPE = 'couple_cancellation_confirm';

    public function getGenderCategoryLabel(?User $user): string
    {
        return ($user && $user->sex === 'F') ? 'Feminina' : 'Masculina';
    }

    /**
     * Retorna a data/hora limite (fim do dia) de inscrição de campistas para o acampamento.
     */
    public function getDeadlineForActivity(?Activity $activity): ?Carbon
    {
        if (! $activity || $activity->activitable_type !== Camping::class || ! $activity->activitable) {
            return null;
        }

        $camping = $activity->activitable;
        $rawDate = $camping->raffle_camper_subscription_end_date
            ?? $camping->camper_registration_end_date;

        if (! $rawDate) {
            return null;
        }

        $dateStr = (string) $rawDate;
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $dateStr, $matches) === 1) {
            return Carbon::createFromFormat('Y-m-d', $matches[1])->endOfDay();
        }

        return Carbon::parse($dateStr)->endOfDay();
    }

    /**
     * Limpa quaisquer mensagens pendentes de confirmação vinculadas à inscrição informada.
     */
    public function clearPendingForSubscription(int $subscriptionId): void
    {
        InboxMessage::where('action_type', self::ACTION_TYPE)
            ->where('action_id', $subscriptionId)
            ->update(['action_type' => null]);
    }

    /**
     * Envia notificação interativa no inbox do cônjuge quando um campista inscrito como casal cancela.
     * Deve ser chamado dentro da mesma transação de cancelamento.
     */
    public function notifySpouseOnCancellation(PreRegistration $cancelledSubscription, int $spouseUserId): void
    {
        $cancelledSubscription->loadMissing(['activity.activitable', 'user']);

        $spouseSub = PreRegistration::with(['campingPreRegistration', 'user', 'activity.activitable'])
            ->where('activity_id', $cancelledSubscription->activity_id)
            ->where('user_id', $spouseUserId)
            ->where('subscription_type', 'Campista')
            ->whereHas('campingPreRegistration', function ($q) use ($cancelledSubscription) {
                $q->where('is_quitter', false)
                    ->where('spouse_id', $cancelledSubscription->user_id);
            })
            ->first();

        if (! $spouseSub || ! $spouseSub->campingPreRegistration) {
            return;
        }

        $activity = $cancelledSubscription->activity;
        $activityName = $activity?->name ?? 'Acampamento';
        $cancellerName = $cancelledSubscription->user?->name ?? 'Seu cônjuge';
        $genderCategory = $this->getGenderCategoryLabel($spouseSub->user);
        $deadline = $this->getDeadlineForActivity($activity);

        // Se o prazo de inscrição já encerrou, converte imediatamente para a categoria do gênero
        if ($deadline !== null && now()->gt($deadline)) {
            $spouseSub->campingPreRegistration->update(['spouse_id' => null]);
            $this->clearPendingForSubscription($spouseSub->id);

            InboxMessage::create([
                'user_id' => $spouseUserId,
                'title' => 'Categoria de Inscrição Atualizada',
                'content' => "{$cancellerName} cancelou a inscrição em casal para {$activityName}. Como o prazo de inscrição já foi encerrado, sua inscrição foi mantida e alterada automaticamente para a categoria {$genderCategory}.",
            ]);

            return;
        }

        // Remove eventual pendência duplicada antes de criar a nova notificação
        $this->clearPendingForSubscription($spouseSub->id);

        $deadlineNote = $deadline
            ? "\n\nAtenção: caso você não responda até {$deadline->format('d/m/Y')} (data fim da inscrição), sua categoria de inscrição será alterada automaticamente para a categoria {$genderCategory}."
            : '';

        InboxMessage::create([
            'user_id' => $spouseUserId,
            'title' => 'Cônjuge cancelou a inscrição em casal',
            'content' => "{$cancellerName} cancelou a inscrição em casal para o acampamento {$activityName}.\n\nVocê deseja continuar inscrito(a) no acampamento? Caso confirme que deseja continuar, sua categoria de inscrição será alterada de Casal para a categoria {$genderCategory}. Caso contrário, sua inscrição também será cancelada.{$deadlineNote}",
            'action_type' => self::ACTION_TYPE,
            'action_id' => $spouseSub->id,
        ]);
    }

    /**
     * Resolve automaticamente todas as notificações pendentes cujo prazo de inscrição já encerrou
     * (ou forçadamente antes do sorteio de uma atividade específica), alterando a categoria para o gênero.
     */
    public function resolveExpiredConfirmations(?int $activityId = null, ?int $userId = null, bool $force = false): int
    {
        $query = InboxMessage::where('action_type', self::ACTION_TYPE);
        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        $pendingIds = $query->pluck('id');
        if ($pendingIds->isEmpty()) {
            return 0;
        }

        $resolvedCount = 0;

        foreach ($pendingIds as $messageId) {
            $wasResolved = DB::transaction(function () use ($messageId, $activityId, $force): bool {
                $message = InboxMessage::where('id', $messageId)->lockForUpdate()->first();
                if (! $message || $message->action_type !== self::ACTION_TYPE) {
                    return false;
                }

                $subscription = PreRegistration::with(['activity.activitable', 'campingPreRegistration', 'user'])
                    ->find($message->action_id);

                if (
                    ! $subscription
                    || ! $subscription->campingPreRegistration
                    || $subscription->campingPreRegistration->is_quitter
                ) {
                    $message->update(['action_type' => null]);

                    return false;
                }

                if ($activityId !== null && (int) $subscription->activity_id !== $activityId) {
                    return false;
                }

                $deadline = $this->getDeadlineForActivity($subscription->activity);
                $isExpired = $deadline !== null && now()->gt($deadline);

                if (! $force && ! $isExpired) {
                    return false;
                }

                $genderCategory = $this->getGenderCategoryLabel($subscription->user);
                $activityName = $subscription->activity?->name ?? 'Acampamento';

                if ($subscription->campingPreRegistration->spouse_id !== null) {
                    $subscription->campingPreRegistration->update(['spouse_id' => null]);
                }

                $message->update(['action_type' => null]);

                InboxMessage::create([
                    'user_id' => $subscription->user_id,
                    'title' => 'Categoria de Inscrição Atualizada Automaticamente',
                    'content' => "Como não houve resposta à notificação até a data fim da inscrição para {$activityName}, sua inscrição foi mantida e alterada automaticamente da categoria Casal para a categoria {$genderCategory}.",
                ]);

                return true;
            });

            if ($wasResolved) {
                $resolvedCount++;
            }
        }

        return $resolvedCount;
    }
}
