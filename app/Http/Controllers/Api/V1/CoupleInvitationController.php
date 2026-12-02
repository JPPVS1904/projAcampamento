<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\SubscriptionResource;
use Illuminate\Http\Request;

use App\Models\Activity;
use App\Models\Camping;
use App\Models\CampingPreRegistration;
use App\Models\CoupleInvitation;
use App\Models\InboxMessage;
use App\Models\PreRegistration;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CoupleInvitationController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'activity_id' => ['required', 'integer', 'exists:activities,id'],
            'spouse_cpf' => ['required', 'string'],
        ]);

        $inviter = Auth::user();
        $activityId = (int) $validated['activity_id'];

        $activity = Activity::with('activitable')->find($activityId);
        if (! $activity || $activity->activitable_type !== Camping::class || ! $activity->activitable) {
            throw ValidationException::withMessages([
                'activity_id' => ['Convites de casal só estão disponíveis para acampamentos ativos.'],
            ]);
        }

        if ($activity->start_date) {
            $activityEnd = Carbon::parse($activity->start_date)->addDays((int) ($activity->duration_days ?? 0));
            if ($activityEnd->lt(now())) {
                throw ValidationException::withMessages([
                    'activity_id' => ['Esta atividade já foi encerrada e não aceita novas inscrições.'],
                ]);
            }
        }

        $camping = $activity->activitable;
        if ($camping->raffle_camper_subscription_start_date && now()->lt(Carbon::parse($camping->raffle_camper_subscription_start_date)->startOfDay())) {
            throw ValidationException::withMessages([
                'activity_id' => ['O período de inscrições para campistas ainda não começou.'],
            ]);
        }
        if ($camping->raffle_camper_subscription_end_date && now()->gt(Carbon::parse($camping->raffle_camper_subscription_end_date)->endOfDay())) {
            throw ValidationException::withMessages([
                'activity_id' => ['O período de inscrições para campistas já foi encerrado.'],
            ]);
        }
        if (RaffleController::hasRaffleOccurred($activityId, 'Campista')) {
            throw ValidationException::withMessages([
                'activity_id' => ['O sorteio de campistas já foi realizado e não aceita novas inscrições.'],
            ]);
        }

        $spouseCpfClean = preg_replace('/\D/', '', $validated['spouse_cpf']);
        if (strlen($spouseCpfClean) !== 11) {
            throw ValidationException::withMessages([
                'spouse_cpf' => ['CPF do cônjuge inválido.']
            ]);
        }

        // Buscar usuário cônjuge (compatível com MariaDB/MySQL e SQLite)
        if (DB::getDriverName() === 'sqlite') {
            $invitee = User::whereRaw("REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), ' ', '') = ?", [$spouseCpfClean])->first();
        } else {
            $invitee = User::whereRaw("REGEXP_REPLACE(cpf, '[^0-9]', '') = ?", [$spouseCpfClean])->first();
        }

        if (!$invitee) {
            throw ValidationException::withMessages([
                'spouse_cpf' => ['Cônjuge não encontrado no sistema. Peça para que ele(a) se cadastre primeiro.']
            ]);
        }

        if ($inviter->id === $invitee->id) {
            throw ValidationException::withMessages([
                'spouse_cpf' => ['Você não pode convidar a si mesmo.']
            ]);
        }

        if ($inviter->sex === $invitee->sex) {
            throw ValidationException::withMessages([
                'spouse_cpf' => ['Inscrição como casal só é permitida para casais heterossexuais.']
            ]);
        }

        // Verificar se algum dos dois já está inscrito
        $inviterAlreadySubscribed = PreRegistration::where('user_id', $inviter->id)
            ->where('activity_id', $activityId)
            ->exists();
        if ($inviterAlreadySubscribed) {
            throw ValidationException::withMessages([
                'activity_id' => ['Você já possui uma inscrição para esta atividade.']
            ]);
        }

        $inviteeAlreadySubscribed = PreRegistration::where('user_id', $invitee->id)
            ->where('activity_id', $activityId)
            ->exists();
        if ($inviteeAlreadySubscribed) {
            throw ValidationException::withMessages([
                'spouse_cpf' => ['Seu cônjuge já possui uma inscrição para esta atividade.']
            ]);
        }

        // Verificar convites pendentes
        $pendingInvitation = CoupleInvitation::where('activity_id', $activityId)
            ->where(function ($q) use ($inviter, $invitee) {
                $q->where(function ($q1) use ($inviter, $invitee) {
                    $q1->where('inviter_id', $inviter->id)->where('invitee_id', $invitee->id);
                })->orWhere(function ($q2) use ($inviter, $invitee) {
                    $q2->where('inviter_id', $invitee->id)->where('invitee_id', $inviter->id);
                });
            })
            ->where('status', 'pending')
            ->exists();

        if ($pendingInvitation) {
            throw ValidationException::withMessages([
                'spouse_cpf' => ['Já existe um convite pendente entre vocês para esta atividade.']
            ]);
        }

        return DB::transaction(function () use ($inviter, $invitee, $activityId) {
            $invitation = CoupleInvitation::create([
                'inviter_id' => $inviter->id,
                'invitee_id' => $invitee->id,
                'activity_id' => $activityId,
                'status' => 'pending',
            ]);

            $activity = Activity::find($activityId);
            $activityName = $activity ? $activity->name : 'Acampamento';

            InboxMessage::create([
                'user_id' => $invitee->id,
                'title' => 'Convite para Inscrição de Casal',
                'content' => "{$inviter->name} convidou você para participarem juntos do {$activityName}.",
                'action_type' => 'couple_invitation',
                'action_id' => $invitation->id,
            ]);

            return response()->json([
                'message' => 'Convite enviado com sucesso.',
                'data' => $invitation
            ], 201);
        });
    }

    public function accept($id)
    {
        $invitation = CoupleInvitation::findOrFail($id);
        $user = Auth::user();

        if ($invitation->invitee_id !== $user->id) {
            return response()->json(['message' => 'Acesso negado.'], 403);
        }

        if ($invitation->status !== 'pending') {
            return response()->json(['message' => 'Este convite já foi processado.'], 400);
        }

        return DB::transaction(function () use ($invitation) {
            $activity = Activity::with(['activitable', 'category'])->find($invitation->activity_id);
            if (! $activity) {
                throw ValidationException::withMessages([
                    'activity_id' => ['Esta atividade não está mais disponível.'],
                ]);
            }

            if ($activity->start_date) {
                $activityEnd = Carbon::parse($activity->start_date)->addDays((int) ($activity->duration_days ?? 0));
                if ($activityEnd->lt(now())) {
                    throw ValidationException::withMessages([
                        'activity_id' => ['Esta atividade já foi encerrada e não aceita novas inscrições.'],
                    ]);
                }
            }

            if ($activity->activitable_type !== Camping::class || ! $activity->activitable) {
                throw ValidationException::withMessages([
                    'activity_id' => ['Esta atividade não suporta inscrição em casal.'],
                ]);
            }

            $camping = $activity->activitable;
            if ($camping->raffle_camper_subscription_end_date && now()->gt(Carbon::parse($camping->raffle_camper_subscription_end_date)->endOfDay())) {
                throw ValidationException::withMessages([
                    'activity_id' => ['O período de inscrições para campistas já foi encerrado.'],
                ]);
            }

            if (RaffleController::hasRaffleOccurred((int) $invitation->activity_id, 'Campista')) {
                throw ValidationException::withMessages([
                    'activity_id' => ['O sorteio de campistas já foi realizado para este acampamento.'],
                ]);
            }

            $alreadySubscribed = PreRegistration::where('activity_id', $invitation->activity_id)
                ->whereIn('user_id', [$invitation->inviter_id, $invitation->invitee_id])
                ->exists();

            if ($alreadySubscribed) {
                throw ValidationException::withMessages([
                    'activity_id' => ['Um dos cônjuges já possui inscrição ativa para esta atividade.'],
                ]);
            }

            $spouses = User::whereIn('id', [$invitation->inviter_id, $invitation->invitee_id])->get();
            foreach ($spouses as $spouse) {
                if ($spouse->birthday && $activity->activitable_type === 'App\Models\Camping' && $activity->activitable) {
                    $age = \Carbon\Carbon::parse($spouse->birthday)->age;
                    $minAge = $activity->activitable->minimal_age;
                    $maxAge = $activity->activitable->maximal_age;
                    if ($age < $minAge || $age > $maxAge) {
                        throw ValidationException::withMessages([
                            'activity_id' => ["Idade inválida para este acampamento ({$spouse->name}). A idade permitida é de {$minAge} a {$maxAge} anos."],
                        ]);
                    }
                }

                if ($activity->category_id) {
                    $hasParticipatedAsCamper = PreRegistration::where('user_id', $spouse->id)
                        ->where('subscription_type', 'Campista')
                        ->whereHas('campingPreRegistration', function ($q) {
                            $q->whereNotNull('selection_method_id')->where('is_quitter', false);
                        })
                        ->whereHas('activity', function ($q) use ($activity) {
                            $q->where('category_id', $activity->category_id);
                        })
                        ->exists();

                    if ($hasParticipatedAsCamper) {
                        throw ValidationException::withMessages([
                            'activity_id' => ["{$spouse->name} já participou de um acampamento desta categoria como campista e não pode se inscrever novamente."],
                        ]);
                    }
                }
            }

            $invitation->update(['status' => 'accepted']);

            $campingPreRegInviter = CampingPreRegistration::create([
                'substitute_position' => null,
                'is_quitter' => false,
                'selection_method_id' => null,
                'spouse_id' => $invitation->invitee_id,
            ]);

            $campingPreRegInvitee = CampingPreRegistration::create([
                'substitute_position' => null,
                'is_quitter' => false,
                'selection_method_id' => null,
                'spouse_id' => $invitation->inviter_id,
            ]);

            $preRegInviter = PreRegistration::create([
                'subscription_type' => 'Campista',
                'is_fee_paid' => false,
                'payment_code' => null,
                'qrcode_data' => null,
                'is_qrcode_used' => false,
                'user_id' => $invitation->inviter_id,
                'activity_id' => $invitation->activity_id,
                'camping_pre_registration_id' => $campingPreRegInviter->id,
            ]);

            $preRegInvitee = PreRegistration::create([
                'subscription_type' => 'Campista',
                'is_fee_paid' => false,
                'payment_code' => null,
                'qrcode_data' => null,
                'is_qrcode_used' => false,
                'user_id' => $invitation->invitee_id,
                'activity_id' => $invitation->activity_id,
                'camping_pre_registration_id' => $campingPreRegInvitee->id,
            ]);

            $activityName = $activity->name ?: 'Acampamento';

            InboxMessage::create([
                'user_id' => $invitation->inviter_id,
                'title' => 'Convite Aceito!',
                'content' => "Seu cônjuge aceitou o convite para o {$activityName}. Vocês já estão inscritos! Para finalizar, prossiga com o pagamento da sua inscrição.",
                'action_type' => 'pay_subscription',
                'action_id' => $preRegInviter->id,
            ]);

            InboxMessage::where('action_type', 'couple_invitation')
                ->where('action_id', $invitation->id)
                ->update(['action_type' => null]);

            return response()->json([
                'message' => 'Convite aceito e inscrições criadas com sucesso!',
                'data' => SubscriptionResource::make(
                    $preRegInvitee->load(['activity.activitable', 'activity.category', 'campingPreRegistration', 'user'])
                ),
            ]);
        });
    }

    public function reject($id)
    {
        $invitation = CoupleInvitation::findOrFail($id);
        $user = Auth::user();

        if ($invitation->invitee_id !== $user->id) {
            return response()->json(['message' => 'Acesso negado.'], 403);
        }

        if ($invitation->status !== 'pending') {
            return response()->json(['message' => 'Este convite já foi processado.'], 400);
        }

        return DB::transaction(function () use ($invitation) {
            $invitation->update(['status' => 'rejected']);

            InboxMessage::create([
                'user_id' => $invitation->inviter_id,
                'title' => 'Convite Recusado',
                'content' => "Seu cônjuge recusou o convite para a inscrição em casal.",
            ]);

            InboxMessage::where('action_type', 'couple_invitation')
                ->where('action_id', $invitation->id)
                ->update(['action_type' => null]);

            return response()->json(['message' => 'Convite recusado com sucesso.']);
        });
    }
}
