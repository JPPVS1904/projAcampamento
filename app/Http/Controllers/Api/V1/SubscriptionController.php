<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\SubscriptionResource;
use App\Models\Activity;
use App\Models\Camping;
use App\Models\CampingPreRegistration;
use App\Models\Event;
use App\Models\InboxMessage;
use App\Models\PreRegistration;
use App\Models\SelectionMethod;
use App\Models\User;
use App\Services\CoupleCancellationService;
use App\Services\SubscriptionApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly CoupleCancellationService $coupleCancellationService,
        private readonly SubscriptionApprovalService $approvalService,
    ) {}

    private function isStaff(?User $user): bool
    {
        return (bool) ($user && ($user->is_admin || $user->is_counselor));
    }

    private function resolveRaffleSelectionMethodId(): int
    {
        return (int) (SelectionMethod::where('method', 'like', '%Sorteio%')->orderBy('id')->value('id') ?? 1);
    }

    private function resolveManualSelectionMethodId(): int
    {
        return (int) (
            SelectionMethod::where('method', 'like', '%Indica%')->orderBy('id')->value('id')
            ?? $this->resolveRaffleSelectionMethodId()
        );
    }

    /**
     * List subscriptions (pre_registrations), optionally filtered by user_id.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $actor = $request->user();
        $isStaff = $this->isStaff($actor);

        $this->coupleCancellationService->resolveExpiredConfirmations(
            $request->filled('activity_id') ? (int) $request->input('activity_id') : null,
            ! $isStaff ? $actor->id : ($request->filled('user_id') ? (int) $request->input('user_id') : null),
        );

        $query = PreRegistration::with([
            'activity.activitable',
            'activity.category',
            'campingPreRegistration',
            'user',
        ]);

        if (! $isStaff) {
            // Usuários comuns só podem listar as próprias inscrições
            $query->where('user_id', $actor->id);
        } elseif ($request->has('user_id')) {
            $query->where('user_id', $request->input('user_id'));
        }

        if ($request->has('activity_id')) {
            $query->where('activity_id', $request->input('activity_id'));
        }

        if ($request->has('was_selected') && $request->input('was_selected') === 'true') {
            $query->whereHas('campingPreRegistration', function ($q) {
                $q->whereNotNull('selection_method_id');
            });
        }

        if ($request->has('vacancy_type') && $request->input('vacancy_type') !== 'todos') {
            $vacancyType = $request->input('vacancy_type');
            if ($vacancyType === 'casal') {
                $query->whereHas('campingPreRegistration', function ($q) {
                    $q->whereNotNull('spouse_id');
                });
            } elseif ($vacancyType === 'masculina') {
                $query->whereHas('user', function ($q) {
                    $q->where('sex', 'M');
                })->whereHas('campingPreRegistration', function ($q) {
                    $q->whereNull('spouse_id');
                });
            } elseif ($vacancyType === 'feminina') {
                $query->whereHas('user', function ($q) {
                    $q->where('sex', 'F');
                })->whereHas('campingPreRegistration', function ($q) {
                    $q->whereNull('spouse_id');
                });
            }
        }

        return SubscriptionResource::collection(
            $query->paginate($request->input('per_page', 100))
        );
    }

    /**
     * Store a new subscription (creates pre_registration + camping_pre_registration).
     */
    public function store(Request $request): SubscriptionResource
    {
        $actor = $request->user();

        $validated = $request->validate([
            'subscription_type' => ['required', 'string', 'in:Servo,Campista,Participante'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'activity_id' => ['nullable', 'integer', 'exists:activities,id'],
            'event_id' => ['nullable', 'integer', 'exists:activities,id'],
            'sector_id' => ['nullable', 'integer', 'exists:sectors,id'],
            'sector2_id' => ['nullable', 'integer', 'exists:sectors,id'],
        ]);

        // Usuário comum sempre se inscreve apenas para si mesmo
        $targetUserId = ($actor->is_admin && ! empty($validated['user_id']))
            ? (int) $validated['user_id']
            : $actor->id;

        $validated['user_id'] = $targetUserId;

        // Support both activity_id and legacy event_id
        $activityId = $validated['activity_id'] ?? $validated['event_id'] ?? null;

        if (! $activityId) {
            throw ValidationException::withMessages([
                'activity_id' => ['Atividade inválida ou não informada.'],
            ]);
        }

        $alreadySubscribed = PreRegistration::where('user_id', $validated['user_id'])
            ->where('activity_id', $activityId)
            ->exists();

        if ($alreadySubscribed) {
            throw ValidationException::withMessages([
                'activity_id' => ['Você já possui uma inscrição para esta atividade.'],
            ]);
        }

        $user = User::find($validated['user_id']);
        $activity = Activity::with(['activitable', 'category'])->find($activityId);

        if (! $activity) {
            throw ValidationException::withMessages([
                'activity_id' => ['Atividade não encontrada ou desabilitada.'],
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

        $isCamping = $activity->activitable_type === Camping::class;
        $isEvent = $activity->activitable_type === Event::class;

        if ($isCamping) {
            if (! in_array($validated['subscription_type'], ['Campista', 'Servo'], true)) {
                throw ValidationException::withMessages([
                    'subscription_type' => ['Modalidade de inscrição inválida para acampamento.'],
                ]);
            }

            $camping = $activity->activitable;

            if (! $actor->is_admin && $camping) {
                $isServantSub = $validated['subscription_type'] === 'Servo';
                $rawStart = $isServantSub
                    ? $camping->raffle_servant_subscription_start_date
                    : $camping->raffle_camper_subscription_start_date;
                $rawEnd = $isServantSub
                    ? $camping->raffle_servant_subscription_end_date
                    : $camping->raffle_camper_subscription_end_date;

                if ($rawStart && now()->lt(Carbon::parse($rawStart)->startOfDay())) {
                    throw ValidationException::withMessages([
                        'activity_id' => ['O período de inscrições para esta modalidade ainda não começou.'],
                    ]);
                }

                if ($rawEnd && now()->gt(Carbon::parse($rawEnd)->endOfDay())) {
                    throw ValidationException::withMessages([
                        'activity_id' => ['O período de inscrições para esta modalidade já foi encerrado.'],
                    ]);
                }

                if (RaffleController::hasRaffleOccurred((int) $activityId, $validated['subscription_type'])) {
                    throw ValidationException::withMessages([
                        'activity_id' => ['O sorteio para esta modalidade já foi realizado e não aceita novas inscrições.'],
                    ]);
                }
            }

            if ($validated['subscription_type'] === 'Campista' && $camping) {
                $onlyCouples = $activity->category?->name === 'Acampamento Casais'
                    || (
                        (int) $camping->planned_man_vacancies === 0
                        && (int) $camping->planned_woman_vacancies === 0
                        && (int) $camping->planned_couple_vacancies > 0
                    );

                if ($onlyCouples) {
                    throw ValidationException::withMessages([
                        'subscription_type' => ['Este acampamento aceita campistas apenas na modalidade Casal. Envie um convite ao seu cônjuge informando o CPF dele(a).'],
                    ]);
                }
            }

            if ($validated['subscription_type'] === 'Servo') {
                if (
                    empty($validated['sector_id'])
                    || empty($validated['sector2_id'])
                    || (int) $validated['sector_id'] === (int) $validated['sector2_id']
                ) {
                    throw ValidationException::withMessages([
                        'sector_id' => ['Para se inscrever como Servo, selecione duas opções distintas de setor.'],
                    ]);
                }
            }
        } elseif ($isEvent && $activity->activitable && ! $actor->is_admin) {
            if ($activity->activitable->sale_start_date && now()->lt(Carbon::parse($activity->activitable->sale_start_date)->startOfDay())) {
                throw ValidationException::withMessages([
                    'activity_id' => ['As inscrições para este evento ainda não começaram.'],
                ]);
            }
        }

        if ($user && $activity) {
            if ($user->birthday) {
                $age = Carbon::parse($user->birthday)->age;

                // Regra pastoral: minimal_age..maximal_age em Acampamentos aplica-se apenas a Campistas
                if ($isCamping && $validated['subscription_type'] === 'Campista' && $activity->activitable) {
                    $minAge = $activity->activitable->minimal_age;
                    $maxAge = $activity->activitable->maximal_age;

                    if ($age < $minAge || $age > $maxAge) {
                        throw ValidationException::withMessages([
                            'user_id' => ['Idade inválida para este acampamento. A idade permitida é de ' . $minAge . ' a ' . $maxAge . ' anos.'],
                        ]);
                    }
                } elseif ($isEvent && $activity->activitable) {
                    $minAge = $activity->activitable->minimal_age;

                    if ($age < $minAge) {
                        throw ValidationException::withMessages([
                            'user_id' => ['Idade inválida para este evento. A idade mínima é ' . $minAge . ' anos.'],
                        ]);
                    }
                }
            }

            if ($validated['subscription_type'] === 'Servo' && $activity->category) {
                $categoryWeights = [
                    'Acampamento Mirim' => 1,
                    'FAC' => 2,
                    'Acampamento Juvenil' => 3,
                    'Acampamento Sênior' => 4,
                    'Acampamento Casais' => 4,
                ];

                $targetCategoryName = $activity->category->name;

                if (array_key_exists($targetCategoryName, $categoryWeights)) {
                    $targetWeight = $categoryWeights[$targetCategoryName];

                    $validCategoryNames = array_keys(array_filter($categoryWeights, function ($weight) use ($targetWeight) {
                        return $weight >= $targetWeight;
                    }));

                    $hasValidParticipation = PreRegistration::where('user_id', $validated['user_id'])
                        ->whereHas('campingPreRegistration', function ($query) {
                            $query->whereNotNull('selection_method_id')
                                  ->where('is_quitter', false);
                        })
                        ->whereHas('activity', function ($query) use ($validCategoryNames) {
                            if (DB::getDriverName() === 'sqlite') {
                                $query->whereRaw("datetime(start_date, '+' || duration_days || ' days') < ?", [now()->toDateTimeString()]);
                            } else {
                                $query->whereRaw('DATE_ADD(start_date, INTERVAL duration_days DAY) < ?', [now()]);
                            }

                            $query->whereHas('category', function ($catQuery) use ($validCategoryNames) {
                                $catQuery->whereIn('name', $validCategoryNames);
                            });
                        })
                        ->exists();

                    if (! $hasValidParticipation) {
                        throw ValidationException::withMessages([
                            'subscription_type' => ['Para se inscrever como Servo, é necessário ter concluído anteriormente um acampamento de mesma categoria ou superior.'],
                        ]);
                    }
                }
            }

            if ($validated['subscription_type'] === 'Campista' && $activity->category) {
                $hasParticipatedAsCamper = PreRegistration::where('user_id', $validated['user_id'])
                    ->where('subscription_type', 'Campista')
                    ->whereHas('campingPreRegistration', function ($query) {
                        $query->whereNotNull('selection_method_id')
                              ->where('is_quitter', false);
                    })
                    ->whereHas('activity', function ($query) use ($activity) {
                        $query->where('category_id', $activity->category_id);
                    })
                    ->exists();

                if ($hasParticipatedAsCamper) {
                    throw ValidationException::withMessages([
                        'subscription_type' => ['Você já participou de um acampamento desta categoria como campista e não pode se inscrever novamente.'],
                    ]);
                }
            }
        }

        return DB::transaction(function () use ($validated, $activityId, $isEvent) {
            $lockedActivity = Activity::where('id', $activityId)->lockForUpdate()->firstOrFail();

            if (
                PreRegistration::where('user_id', $validated['user_id'])
                    ->where('activity_id', $activityId)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'activity_id' => ['Você já possui uma inscrição para esta atividade.'],
                ]);
            }

            if ($isEvent && (int) $lockedActivity->total_vacancies > 0) {
                $activeSubscribersCount = PreRegistration::where('activity_id', $activityId)
                    ->where(function ($q) {
                        $q->whereDoesntHave('campingPreRegistration')
                            ->orWhereHas('campingPreRegistration', function ($cq) {
                                $cq->where('is_quitter', false);
                            });
                    })
                    ->count();

                if ($activeSubscribersCount >= (int) $lockedActivity->total_vacancies) {
                    throw ValidationException::withMessages([
                        'activity_id' => ['As vagas para este evento estão esgotadas.'],
                    ]);
                }
            }

            $campingPreReg = CampingPreRegistration::create([
                'substitute_position' => null,
                'is_quitter' => false,
                'selection_method_id' => null,
                'spouse_id' => null,
                'sector_id' => $validated['sector_id'] ?? null,
                'sector2_id' => $validated['sector2_id'] ?? null,
            ]);

            $preRegistration = PreRegistration::create([
                'subscription_type' => $validated['subscription_type'],
                'is_fee_paid' => false,
                'payment_code' => null,
                'qrcode_data' => null,
                'is_qrcode_used' => false,
                'user_id' => $validated['user_id'],
                'activity_id' => $activityId,
                'camping_pre_registration_id' => $campingPreReg->id,
            ]);

            return SubscriptionResource::make(
                $preRegistration->load(['activity.activitable', 'activity.category', 'campingPreRegistration', 'user'])
            );
        });
    }

    /**
     * Show a single subscription.
     */
    public function show(Request $request, PreRegistration $subscription): SubscriptionResource
    {
        $actor = $request->user();
        if (! $this->isStaff($actor) && $subscription->user_id !== $actor->id) {
            abort(403, 'Você não tem permissão para visualizar esta inscrição.');
        }

        $this->coupleCancellationService->resolveExpiredConfirmations(
            $subscription->activity_id,
            $subscription->user_id,
        );

        return SubscriptionResource::make(
            $subscription->fresh()->load(['activity.activitable', 'activity.category', 'campingPreRegistration', 'user'])
        );
    }

    /**
     * Update a subscription.
     */
    public function update(Request $request, PreRegistration $subscription): SubscriptionResource
    {
        $actor = $request->user();
        $isStaff = $this->isStaff($actor);

        if (! $isStaff && $subscription->user_id !== $actor->id) {
            abort(403, 'Você não tem permissão para alterar esta inscrição.');
        }

        $validated = $request->validate([
            'subscription_type' => ['sometimes', 'string', 'in:Servo,Campista,Participante'],
            'paid_the_fee' => ['sometimes', 'boolean'],
            'was_selected' => ['sometimes', 'boolean'],
            'selection_method_id' => ['sometimes', 'nullable', 'integer', 'exists:selection_methods,id'],
            'is_quitter' => ['sometimes', 'boolean'],
        ]);

        // Usuário comum só pode registrar a própria desistência (is_quitter = true)
        if (! $isStaff) {
            $forbiddenKeys = array_diff(array_keys($validated), ['is_quitter']);
            if (! empty($forbiddenKeys) || ($validated['is_quitter'] ?? null) !== true) {
                abort(403, 'Você só tem permissão para registrar desistência da sua própria inscrição.');
            }
        }

        DB::transaction(function () use ($validated, $subscription) {
            Activity::where('id', $subscription->activity_id)->lockForUpdate()->first();
            $subscription->loadMissing(['activity', 'campingPreRegistration', 'user']);

            $preRegData = [];
            if (isset($validated['subscription_type'])) {
                $preRegData['subscription_type'] = $validated['subscription_type'];
            }
            if (isset($validated['paid_the_fee'])) {
                $preRegData['is_fee_paid'] = $validated['paid_the_fee'];
            }
            if (! empty($preRegData)) {
                $subscription->update($preRegData);
            }

            if ($subscription->campingPreRegistration) {
                $wasQuitterBefore = (bool) $subscription->campingPreRegistration->is_quitter;
                $wasSelectedBefore = $subscription->campingPreRegistration->selection_method_id !== null;
                $quitterSpouseId = $subscription->campingPreRegistration->spouse_id;

                $campingData = [];
                if (isset($validated['was_selected'])) {
                    if ($validated['was_selected']) {
                        $campingData['selection_method_id'] = $validated['selection_method_id'] ?? $this->resolveManualSelectionMethodId();
                    } else {
                        $campingData['selection_method_id'] = null;
                    }
                } elseif (array_key_exists('selection_method_id', $validated)) {
                    $campingData['selection_method_id'] = $validated['selection_method_id'];
                }

                if (isset($validated['is_quitter'])) {
                    $campingData['is_quitter'] = $validated['is_quitter'];
                }

                if (! empty($campingData)) {
                    $subscription->campingPreRegistration->update($campingData);
                }

                $this->checkAndConfirmSubscription($subscription);

                // Lógica de Desistência e Convocação Automática de Remanescente
                $justQuit = isset($validated['is_quitter']) && $validated['is_quitter'] === true && ! $wasQuitterBefore;

                if ($justQuit && $wasSelectedBefore) {
                    if ($subscription->subscription_type === 'Servo') {
                        $this->promoteNextServantSubstitute($subscription);
                    } elseif ($subscription->subscription_type === 'Campista') {
                        $this->promoteNextCamperSubstitute($subscription, $quitterSpouseId);
                    }
                }
            }
        });

        return SubscriptionResource::make(
            $subscription->fresh()->load(['activity.activitable', 'activity.category', 'campingPreRegistration', 'user'])
        );
    }

    /**
     * Delete a subscription (only allowed before selection, or by admin).
     */
    public function destroy(Request $request, PreRegistration $subscription): Response
    {
        $actor = $request->user();
        $isStaff = $this->isStaff($actor);

        if (! $isStaff && $subscription->user_id !== $actor->id) {
            abort(403, 'Você não tem permissão para cancelar esta inscrição.');
        }

        $subscription->loadMissing(['campingPreRegistration', 'activity.activitable', 'user']);
        $wasSelected = $subscription->campingPreRegistration
            && $subscription->campingPreRegistration->selection_method_id !== null;

        if ($wasSelected && ! $actor->is_admin) {
            throw ValidationException::withMessages([
                'subscription' => ['Esta inscrição já foi selecionada. Utilize a opção "Desistir da Vaga" para liberar sua vaga ao próximo remanescente.'],
            ]);
        }

        $spouseUserId = ($subscription->subscription_type === 'Campista' && $subscription->campingPreRegistration)
            ? $subscription->campingPreRegistration->spouse_id
            : null;

        DB::transaction(function () use ($subscription, $spouseUserId) {
            $this->coupleCancellationService->clearPendingForSubscription($subscription->id);

            if ($subscription->campingPreRegistration) {
                $subscription->campingPreRegistration->delete();
            }
            $subscription->delete();

            if ($spouseUserId !== null) {
                $this->coupleCancellationService->notifySpouseOnCancellation($subscription, (int) $spouseUserId);
            }
        });

        return response()->noContent();
    }

    /**
     * Cônjuge opta por CONTINUAR inscrito após o parceiro cancelar a inscrição em casal.
     * Altera a categoria de inscrição de Casal para a categoria de seu respectivo gênero.
     */
    public function keepAfterSpouseCancellation(Request $request, PreRegistration $subscription): JsonResponse
    {
        $actor = $request->user();
        if ($subscription->user_id !== $actor->id) {
            return response()->json(['message' => 'Acesso negado.'], 403);
        }

        return DB::transaction(function () use ($subscription, $actor): JsonResponse {
            $message = InboxMessage::where('user_id', $actor->id)
                ->where('action_type', CoupleCancellationService::ACTION_TYPE)
                ->where('action_id', $subscription->id)
                ->lockForUpdate()
                ->first();

            if (! $message) {
                return response()->json([
                    'message' => 'Esta solicitação já foi respondida ou encerrada.',
                ], 400);
            }

            $subscription->loadMissing(['campingPreRegistration', 'user', 'activity.activitable', 'activity.category']);

            if ($subscription->campingPreRegistration) {
                $subscription->campingPreRegistration->update(['spouse_id' => null]);
            }

            $this->coupleCancellationService->clearPendingForSubscription($subscription->id);
            $message->update(['action_type' => null, 'is_read' => true]);

            $genderCategory = $this->coupleCancellationService->getGenderCategoryLabel($subscription->user);

            return response()->json([
                'message' => "Sua inscrição foi mantida e alterada para a categoria {$genderCategory}.",
                'vacancy_category' => $genderCategory,
                'data' => SubscriptionResource::make(
                    $subscription->fresh()->load(['activity.activitable', 'activity.category', 'campingPreRegistration', 'user'])
                ),
            ]);
        });
    }

    /**
     * Cônjuge opta por NÃO continuar inscrito após o parceiro cancelar a inscrição em casal.
     */
    public function cancelAfterSpouseCancellation(Request $request, PreRegistration $subscription): JsonResponse
    {
        $actor = $request->user();
        if ($subscription->user_id !== $actor->id) {
            return response()->json(['message' => 'Acesso negado.'], 403);
        }

        return DB::transaction(function () use ($subscription, $actor): JsonResponse {
            $message = InboxMessage::where('user_id', $actor->id)
                ->where('action_type', CoupleCancellationService::ACTION_TYPE)
                ->where('action_id', $subscription->id)
                ->lockForUpdate()
                ->first();

            if (! $message) {
                return response()->json([
                    'message' => 'Esta solicitação já foi respondida ou encerrada.',
                ], 400);
            }

            $subscription->loadMissing(['campingPreRegistration', 'user', 'activity.activitable']);

            $deadline = $this->coupleCancellationService->getDeadlineForActivity($subscription->activity);
            if ($deadline !== null && now()->gt($deadline)) {
                $genderCategory = $this->coupleCancellationService->getGenderCategoryLabel($subscription->user);
                if ($subscription->campingPreRegistration && $subscription->campingPreRegistration->spouse_id !== null) {
                    $subscription->campingPreRegistration->update(['spouse_id' => null]);
                }

                $this->coupleCancellationService->clearPendingForSubscription($subscription->id);
                $message->update(['action_type' => null, 'is_read' => true]);

                return response()->json([
                    'message' => "O prazo para responder encerrou em {$deadline->format('d/m/Y')}. Sua inscrição foi alterada automaticamente para a categoria {$genderCategory}.",
                ], 422);
            }

            $wasSelected = $subscription->campingPreRegistration
                && $subscription->campingPreRegistration->selection_method_id !== null;

            if ($wasSelected) {
                $subscription->campingPreRegistration->update([
                    'is_quitter' => true,
                    'spouse_id' => null,
                ]);
                $this->approvalService->syncApprovalStatus($subscription);
                $this->promoteNextCamperSubstitute($subscription, null);
            } else {
                if ($subscription->campingPreRegistration) {
                    $subscription->campingPreRegistration->delete();
                }
                $subscription->delete();
            }

            $this->coupleCancellationService->clearPendingForSubscription($subscription->id);
            $message->update(['action_type' => null, 'is_read' => true]);

            return response()->json([
                'message' => 'Sua inscrição foi cancelada com sucesso.',
            ]);
        });
    }

    public function pay(Request $request, PreRegistration $subscription): Response
    {
        $actor = $request->user();
        if (! $this->isStaff($actor) && $subscription->user_id !== $actor->id) {
            abort(403, 'Você não tem permissão para registrar o pagamento desta inscrição.');
        }

        $subscription->loadMissing('campingPreRegistration');
        if ($subscription->campingPreRegistration && $subscription->campingPreRegistration->is_quitter) {
            throw ValidationException::withMessages([
                'subscription' => ['Não é possível registrar pagamento para uma inscrição encerrada por desistência.'],
            ]);
        }

        $subscription->update(['is_fee_paid' => true]);
        $this->checkAndConfirmSubscription($subscription);

        return response()->noContent();
    }

    public function uploadPhoto(Request $request, PreRegistration $subscription): SubscriptionResource
    {
        $actor = $request->user();
        if (! $this->isStaff($actor) && $subscription->user_id !== $actor->id) {
            abort(403, 'Você não tem permissão para enviar foto para esta inscrição.');
        }

        $subscription->loadMissing(['campingPreRegistration', 'activity.activitable', 'user']);

        if ($subscription->campingPreRegistration && $subscription->campingPreRegistration->is_quitter) {
            throw ValidationException::withMessages([
                'subscription' => ['Não é possível enviar foto para uma inscrição encerrada por desistência.'],
            ]);
        }

        if ($subscription->activity?->activitable_type === Camping::class && ! $this->isStaff($actor)) {
            if (! $subscription->campingPreRegistration || $subscription->campingPreRegistration->selection_method_id === null) {
                throw ValidationException::withMessages([
                    'photo' => ['A foto obrigatória da inscrição deve ser enviada somente após a seleção no sorteio.'],
                ]);
            }

            $camping = $subscription->activity->activitable;
            $rawEnd = $subscription->subscription_type === 'Servo'
                ? $camping?->servant_registration_end_date
                : $camping?->camper_registration_end_date;

            if ($rawEnd && now()->gt(Carbon::parse($rawEnd)->endOfDay())) {
                throw ValidationException::withMessages([
                    'photo' => ['O prazo de registro para envio da foto obrigatória já foi encerrado.'],
                ]);
            }
        }

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $user = $subscription->user;

        if ($request->hasFile('photo') && $user) {
            $oldPhoto = $user->photo;
            $path = $request->file('photo')->store('photos', 'public');
            $user->update(['photo' => 'storage/' . $path]);
            UserController::deleteStoredUserPhoto($oldPhoto);

            if ($subscription->campingPreRegistration) {
                $subscription->campingPreRegistration->update(['has_taken_new_photo' => true]);
            }
        }

        $this->checkAndConfirmSubscription($subscription);

        return SubscriptionResource::make(
            $subscription->fresh()->load(['activity.activitable', 'activity.category', 'campingPreRegistration', 'user'])
        );
    }

    private function promoteNextServantSubstitute(PreRegistration $subscription): void
    {
        $sectorUser = DB::table('categories_sectors_users')
            ->where('user_id', $subscription->user_id)
            ->where('activity_id', $subscription->activity_id)
            ->whereNull('deleted_at')
            ->first();

        if (! $sectorUser) {
            return;
        }

        $sectorId = $sectorUser->categories_sectors_id;
        $pivot = DB::table('categories_sectors')->where('id', $sectorId)->first();
        $realSectorId = $pivot ? $pivot->sector_id : null;

        // Soft-delete do desistente no setor para preservar histórico
        DB::table('categories_sectors_users')
            ->where('id', $sectorUser->id)
            ->update([
                'deleted_at' => now(),
                'updated_at' => now(),
            ]);

        if (! $realSectorId) {
            return;
        }

        $allSubstitutes = PreRegistration::with(['campingPreRegistration', 'activity'])
            ->where('activity_id', $subscription->activity_id)
            ->where('subscription_type', 'Servo')
            ->whereHas('campingPreRegistration', function ($q) {
                $q->whereNotNull('substitute_position')
                  ->whereNull('selection_method_id')
                  ->where('is_quitter', false);
            })
            ->get()
            ->sortBy(fn ($sub) => $sub->campingPreRegistration->substitute_position);

        // Prioridade: quem escolheu este setor como 1ª ou 2ª opção
        $nextSub = $allSubstitutes->first(function ($sub) use ($realSectorId) {
            return $sub->campingPreRegistration->sector_id == $realSectorId ||
                   $sub->campingPreRegistration->sector2_id == $realSectorId;
        });

        if (! $nextSub) {
            return;
        }

        $nextSub->campingPreRegistration->update([
            'selection_method_id' => $this->resolveRaffleSelectionMethodId(),
            'substitute_position' => null,
        ]);

        DB::table('categories_sectors_users')->insert([
            'user_id' => $nextSub->user_id,
            'categories_sectors_id' => $sectorId,
            'activity_id' => $subscription->activity_id,
            'is_coordinator' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activityName = $subscription->activity->name ?? 'Acampamento';
        $sectorName = DB::table('sectors')->where('id', $realSectorId)->value('name') ?? 'um setor';
        $stepNote = $nextSub->is_fee_paid
            ? 'Acesse a aba Minhas Inscrições para enviar sua foto recente e confirmar sua participação.'
            : 'Acesse a aba Minhas Inscrições para concluir o pagamento pendente e enviar sua foto recente.';

        InboxMessage::create([
            'user_id' => $nextSub->user_id,
            'title' => 'Você foi convocado (Remanescente)!',
            'content' => "Boas notícias! Uma vaga surgiu e você foi convocado(a) como Servo(a) no setor {$sectorName} para a atividade {$activityName}. {$stepNote}",
            'action_type' => $nextSub->is_fee_paid ? null : 'pay_subscription',
            'action_id' => $nextSub->is_fee_paid ? null : $nextSub->id,
        ]);

        $this->checkAndConfirmSubscription($nextSub);
    }

    public function promoteNextCamperSubstitute(PreRegistration $subscription, ?int $quitterSpouseId): void
    {
        $subscription->loadMissing(['user', 'activity']);
        $user = $subscription->user;
        $selectionMethodId = $this->resolveRaffleSelectionMethodId();
        $isCouple = $quitterSpouseId !== null;

        // Se era inscrição de casal, marca também a inscrição do cônjuge como desistente (se ainda ativa)
        if ($quitterSpouseId) {
            $spouseSub = PreRegistration::with('campingPreRegistration')
                ->where('activity_id', $subscription->activity_id)
                ->where('user_id', $quitterSpouseId)
                ->where('subscription_type', 'Campista')
                ->first();

            if ($spouseSub && $spouseSub->campingPreRegistration && ! $spouseSub->campingPreRegistration->is_quitter) {
                $spouseSub->campingPreRegistration->update(['is_quitter' => true]);
                $this->approvalService->syncApprovalStatus($spouseSub);
            }
        }

        $substitutesQuery = PreRegistration::with(['campingPreRegistration', 'user', 'activity'])
            ->where('activity_id', $subscription->activity_id)
            ->where('subscription_type', 'Campista')
            ->whereHas('campingPreRegistration', function ($q) {
                $q->whereNotNull('substitute_position')
                  ->whereNull('selection_method_id')
                  ->where('is_quitter', false);
            });

        $allSubstitutes = $substitutesQuery->get()
            ->sortBy(fn ($sub) => $sub->campingPreRegistration->substitute_position);

        $nextSub = $allSubstitutes->first(function ($sub) use ($isCouple, $user) {
            $subIsCouple = $sub->campingPreRegistration->spouse_id !== null;

            if ($isCouple) {
                return $subIsCouple;
            }

            if ($subIsCouple) {
                return false;
            }

            return ! $user || ! $sub->user || $sub->user->sex === $user->sex;
        });

        if (! $nextSub) {
            return;
        }

        $activityName = $subscription->activity->name ?? 'Acampamento';

        $nextSub->campingPreRegistration->update([
            'selection_method_id' => $selectionMethodId,
            'substitute_position' => null,
        ]);

        $nextStepNote = $nextSub->is_fee_paid
            ? 'Acesse a aba Minhas Inscrições para enviar sua foto recente e prosseguir com sua inscrição.'
            : 'Acesse a aba Minhas Inscrições para concluir o pagamento pendente e prosseguir com sua inscrição.';

        InboxMessage::create([
            'user_id' => $nextSub->user_id,
            'title' => 'Você foi convocado (Remanescente)!',
            'content' => "Boas notícias! Uma vaga surgiu e você foi convocado(a) como Campista para a atividade {$activityName}. {$nextStepNote}",
            'action_type' => $nextSub->is_fee_paid ? null : 'pay_subscription',
            'action_id' => $nextSub->is_fee_paid ? null : $nextSub->id,
        ]);

        $this->checkAndConfirmSubscription($nextSub);

        // Se o próximo remanescente for casal com cônjuge vinculado, convoca o cônjuge junto
        $nextSpouseId = $nextSub->campingPreRegistration->spouse_id;
        if ($nextSpouseId) {
            $nextSpouseSub = PreRegistration::with('campingPreRegistration')
                ->where('activity_id', $subscription->activity_id)
                ->where('user_id', $nextSpouseId)
                ->where('subscription_type', 'Campista')
                ->first();

            if (
                $nextSpouseSub
                && $nextSpouseSub->campingPreRegistration
                && $nextSpouseSub->campingPreRegistration->selection_method_id === null
                && ! $nextSpouseSub->campingPreRegistration->is_quitter
            ) {
                $nextSpouseSub->campingPreRegistration->update([
                    'selection_method_id' => $selectionMethodId,
                    'substitute_position' => null,
                ]);

                $spouseStepNote = $nextSpouseSub->is_fee_paid
                    ? 'Acesse a aba Minhas Inscrições para enviar sua foto recente e prosseguir com sua inscrição.'
                    : 'Acesse a aba Minhas Inscrições para concluir o pagamento pendente e prosseguir com sua inscrição.';

                InboxMessage::create([
                    'user_id' => $nextSpouseSub->user_id,
                    'title' => 'Você foi convocado (Remanescente)!',
                    'content' => "Boas notícias! Uma vaga de casal surgiu e você foi convocado(a) como Campista para a atividade {$activityName}. {$spouseStepNote}",
                    'action_type' => $nextSpouseSub->is_fee_paid ? null : 'pay_subscription',
                    'action_id' => $nextSpouseSub->is_fee_paid ? null : $nextSpouseSub->id,
                ]);

                $this->checkAndConfirmSubscription($nextSpouseSub);
            }
        }
    }

    private function checkAndConfirmSubscription(PreRegistration $subscription): void
    {
        $subscription->refresh();
        $isCamping = $subscription->activity && $subscription->activity->activitable_type === 'App\Models\Camping';

        $wasSelected = $subscription->campingPreRegistration && $subscription->campingPreRegistration->selection_method_id !== null;
        $paidFee = $subscription->is_fee_paid;

        $hasPhoto = true;
        if ($isCamping) {
            $hasPhoto = $subscription->campingPreRegistration && $subscription->campingPreRegistration->has_taken_new_photo;
        }

        $activityName = $subscription->activity->name ?? 'Acampamento';
        $content = "Sua inscrição para a atividade {$activityName} foi aprovada e confirmada! Acesse a aba Minhas Inscrições e clique em 'Prosseguir com a inscrição' para preencher o formulário obrigatório.";

        $alreadySent = InboxMessage::where('user_id', $subscription->user_id)
            ->where('title', 'Formulário de Inscrição Disponível')
            ->where('content', $content)
            ->exists();

        if ($wasSelected && $paidFee && $hasPhoto && ! $alreadySent) {
            InboxMessage::create([
                'user_id' => $subscription->user_id,
                'title' => 'Formulário de Inscrição Disponível',
                'content' => $content,
            ]);
        }

        // Sincroniza automaticamente a aprovação quando o inscrito atinge (ou perde) o status Apto
        $this->approvalService->syncApprovalStatus($subscription);
    }

    /**
     * Devolver formulário para o usuário corrigir.
     */
    public function returnForm(Request $request, PreRegistration $subscription): Response
    {
        $validated = $request->validate([
            'return_instructions' => ['required', 'string'],
            'returned_fields' => ['required', 'array', 'min:1'],
            'returned_fields.*' => ['integer', 'exists:questions,id'],
        ]);

        $answeredQuestionIds = $subscription->answers()->pluck('question_id')->map(fn ($id) => (int) $id)->all();
        $invalidIds = array_diff(array_map('intval', $validated['returned_fields']), $answeredQuestionIds);
        if (! empty($invalidIds) && ! empty($answeredQuestionIds)) {
            throw ValidationException::withMessages([
                'returned_fields' => ['Um ou mais campos selecionados para devolução não pertencem a este formulário.'],
            ]);
        }

        $subscription->update([
            'is_form_returned' => true,
            'return_instructions' => $validated['return_instructions'],
            'returned_fields' => array_values(array_unique(array_map('intval', $validated['returned_fields']))),
        ]);

        // Ao devolver o formulário, o campista deixa de estar Apto/aprovado até reenviar as correções
        $this->approvalService->syncApprovalStatus($subscription);

        $activityName = $subscription->activity->name ?? 'Acampamento';
        InboxMessage::create([
            'user_id' => $subscription->user_id,
            'title' => 'Formulário Devolvido',
            'content' => "Seu formulário para a atividade {$activityName} foi devolvido para correção.\n\n{$validated['return_instructions']}.\n\nAcesse a aba 'Minhas Inscrições' para alterar seu formulário.",
        ]);

        return response()->noContent();
    }
}
