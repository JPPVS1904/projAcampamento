<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Camping;
use App\Models\PreRegistration;
use App\Models\SelectionMethod;
use App\Services\CoupleCancellationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RaffleController extends Controller
{
    public function __construct(
        private readonly CoupleCancellationService $coupleCancellationService,
    ) {}

    private function resolveRaffleSelectionMethodId(): int
    {
        return (int) (SelectionMethod::where('method', 'like', '%Sorteio%')->orderBy('id')->value('id') ?? 1);
    }

    public static function hasRaffleOccurred(int $activityId, string $subscriptionType, ?int $raffleMethodId = null): bool
    {
        $methodId = $raffleMethodId ?? (int) (SelectionMethod::where('method', 'like', '%Sorteio%')->orderBy('id')->value('id') ?? 1);

        return PreRegistration::where('activity_id', $activityId)
            ->where('subscription_type', $subscriptionType)
            ->whereHas('campingPreRegistration', function ($q) use ($methodId) {
                $q->where('selection_method_id', $methodId)
                    ->orWhereNotNull('substitute_position');
            })
            ->exists();
    }

    /**
     * List active campings with their raffle status.
     */
    public function index(Request $request): JsonResponse
    {
        $this->coupleCancellationService->resolveExpiredConfirmations();
        $raffleMethodId = $this->resolveRaffleSelectionMethodId();

        $query = Activity::with(['activitable', 'category.sectors', 'sectors'])
            ->where('activitable_type', Camping::class);

        if (!$request->boolean('include_past')) {
            if (DB::getDriverName() === 'sqlite') {
                $query->whereRaw("datetime(start_date, '+' || duration_days || ' days') >= ?", [now()->toDateTimeString()]);
            } else {
                $query->whereRaw('DATE_ADD(start_date, INTERVAL duration_days DAY) >= ?', [now()]);
            }
        }

        $activities = $query->orderBy('start_date', 'desc')->get();

        $result = $activities->map(function ($activity) use ($raffleMethodId) {
            $camping = $activity->activitable;

            // Count how many campers have already been selected (selection_method_id is not null)
            $selectedCampers = PreRegistration::where('activity_id', $activity->id)
                ->where('subscription_type', 'Campista')
                ->whereHas('campingPreRegistration', function ($q) {
                    $q->whereNotNull('selection_method_id');
                })
                ->count();

            // Count total camper subscribers
            $totalCamperSubscribers = PreRegistration::where('activity_id', $activity->id)
                ->where('subscription_type', 'Campista')
                ->count();

            // Count total servant subscribers
            $totalServantSubscribers = PreRegistration::where('activity_id', $activity->id)
                ->where('subscription_type', 'Servo')
                ->count();

            // Count selected servants
            $selectedServants = PreRegistration::where('activity_id', $activity->id)
                ->where('subscription_type', 'Servo')
                ->whereHas('campingPreRegistration', function ($q) {
                    $q->whereNotNull('selection_method_id');
                })
                ->count();

            $camperRaffleDone = self::hasRaffleOccurred($activity->id, 'Campista', $raffleMethodId);
            $servantRaffleDone = self::hasRaffleOccurred($activity->id, 'Servo', $raffleMethodId);

            // Build sector vacancies (prioritizing isolated activity overrides over category defaults)
            $sectorVacancies = [];
            $activitySectorMap = $activity->sectors->keyBy('id');
            if ($activity->category) {
                foreach ($activity->category->sectors as $sector) {
                    $override = $activitySectorMap->get($sector->id);
                    $sectorVacancies[] = [
                        'sector_id' => $sector->id,
                        'sector_name' => $sector->name,
                        'place' => $sector->place,
                        'raffle_vacancies' => $override ? (int) $override->pivot->raffle_vacancies : (int) $sector->pivot->raffle_vacancies,
                        'base_vacancies' => $override ? (int) $override->pivot->base_vacancies : (int) $sector->pivot->base_vacancies,
                    ];
                }
            }

            return [
                'activity_id' => $activity->id,
                'name' => $activity->name,
                'image' => $activity->image,
                'category' => $activity->category?->name,
                'category_id' => $activity->category_id,
                'start_date' => $activity->start_date,
                'duration_days' => $activity->duration_days,
                'raffle_camper_date' => $camping->raffle_camper_date,
                'raffle_servant_date' => $camping->raffle_servant_date,
                'planned_man_vacancies' => $camping->planned_man_vacancies,
                'planned_woman_vacancies' => $camping->planned_woman_vacancies,
                'planned_couple_vacancies' => $camping->planned_couple_vacancies,
                'total_camper_subscribers' => $totalCamperSubscribers,
                'total_servant_subscribers' => $totalServantSubscribers,
                'selected_campers' => $selectedCampers,
                'selected_servants' => $selectedServants,
                'camper_raffle_done' => $camperRaffleDone,
                'servant_raffle_done' => $servantRaffleDone,
                'sector_vacancies' => $sectorVacancies,
            ];
        });

        return response()->json(['data' => $result]);
    }

    /**
     * Perform the camper raffle for a given activity.
     *
     * Randomly selects subscribers per vacancy type:
     * - Male campers (sex = 'M', marital_status != casado) => planned_man_vacancies
     * - Female campers (sex = 'F', marital_status != casado) => planned_woman_vacancies
     * - Couple campers (marital_status = casado) => planned_couple_vacancies
     */
    public function raffleCampers(Request $request, int $activityId): JsonResponse
    {
        return DB::transaction(function () use ($activityId) {
            $activity = Activity::where('id', $activityId)
                ->lockForUpdate()
                ->with('activitable')
                ->firstOrFail();

            if ($activity->activitable_type !== Camping::class) {
                return response()->json(['message' => 'Esta atividade não é um acampamento.'], 422);
            }

            $camping = $activity->activitable;

            // Check if raffle date has arrived
            if (now()->lt($camping->raffle_camper_date)) {
                return response()->json(['message' => 'A data do sorteio de campistas ainda não chegou.'], 422);
            }

            $selectionMethodId = $this->resolveRaffleSelectionMethodId();

            // Check if raffle was already done (inside transaction lock)
            if (self::hasRaffleOccurred($activityId, 'Campista', $selectionMethodId)) {
                return response()->json(['message' => 'O sorteio de campistas já foi realizado para este acampamento.'], 422);
            }

            // Antes do sorteio, resolve automaticamente quaisquer notificações pendentes de cancelamento de cônjuge
            $this->coupleCancellationService->resolveExpiredConfirmations($activityId, null, true);

            // Get eligible camper pre-registrations not yet selected manually and not quitters
            $allCamperSubs = PreRegistration::with(['user', 'campingPreRegistration'])
                ->where('activity_id', $activityId)
                ->where('subscription_type', 'Campista')
                ->whereHas('campingPreRegistration', function ($q) {
                    $q->whereNull('selection_method_id')
                        ->where('is_quitter', false);
                })
                ->get();

            // Separate subscribers by vacancy category: explicit spouse_id => couple; otherwise individual gender
            $couples = $allCamperSubs->filter(function ($sub) {
                return $sub->user
                    && $sub->campingPreRegistration
                    && $sub->campingPreRegistration->spouse_id !== null;
            });

            $coupleSubIds = $couples->pluck('id');

            $maleSingles = $allCamperSubs->filter(function ($sub) use ($coupleSubIds) {
                return $sub->user
                    && ! $coupleSubIds->contains($sub->id)
                    && $sub->user->sex === 'M';
            });

            $femaleSingles = $allCamperSubs->filter(function ($sub) use ($coupleSubIds) {
                return $sub->user
                    && ! $coupleSubIds->contains($sub->id)
                    && $sub->user->sex === 'F';
            });

            $results = [
                'male' => $this->selectByRaffle($maleSingles, $camping->planned_man_vacancies, $activity, $selectionMethodId),
                'female' => $this->selectByRaffle($femaleSingles, $camping->planned_woman_vacancies, $activity, $selectionMethodId),
                'couple' => $this->selectCouplesByRaffle($couples, $camping->planned_couple_vacancies, $activity, $selectionMethodId),
            ];

            $totalSelected = $results['male']['selected'] + $results['female']['selected'] + $results['couple']['selected'];

            return response()->json([
                'message' => "Sorteio de campistas realizado com sucesso! {$totalSelected} campistas selecionados.",
                'data' => $results,
            ]);
        });
    }

    /**
     * Perform the servant raffle for a given activity.
     *
     * 2-phase raffle:
     * 1. Assign servants to their 1st sector preference (sector_id)
     * 2. Assign remaining servants to their 2nd sector preference (sector2_id)
     * Servants not selected in these two phases become substitutes and are not assigned randomly.
     */
    public function raffleServants(Request $request, int $activityId): JsonResponse
    {
        return DB::transaction(function () use ($activityId) {
            $activity = Activity::where('id', $activityId)
                ->lockForUpdate()
                ->with(['activitable', 'category.sectors', 'sectors'])
                ->firstOrFail();

            if ($activity->activitable_type !== Camping::class) {
                return response()->json(['message' => 'Esta atividade não é um acampamento.'], 422);
            }

            $camping = $activity->activitable;

            // Check if raffle date has arrived
            if (now()->lt($camping->raffle_servant_date)) {
                return response()->json(['message' => 'A data do sorteio de servos ainda não chegou.'], 422);
            }

            $selectionMethodId = $this->resolveRaffleSelectionMethodId();

            // Check if raffle was already done (inside transaction lock)
            if (self::hasRaffleOccurred($activityId, 'Servo', $selectionMethodId)) {
                return response()->json(['message' => 'O sorteio de servos já foi realizado para este acampamento.'], 422);
            }

            if (!$activity->category) {
                return response()->json(['message' => 'A atividade não possui categoria definida.'], 422);
            }

            // Get eligible servant pre-registrations not yet selected manually and not quitters
            $allServantSubs = PreRegistration::with(['user', 'campingPreRegistration'])
                ->where('activity_id', $activityId)
                ->where('subscription_type', 'Servo')
                ->whereHas('campingPreRegistration', function ($q) {
                    $q->whereNull('selection_method_id')
                        ->where('is_quitter', false);
                })
                ->get();

            if ($allServantSubs->isEmpty()) {
                return response()->json(['message' => 'Nenhum servo inscrito para este acampamento.'], 422);
            }

            // Build sector vacancy map (using per-activity overrides when available)
            $sectorVacancies = [];
            $activitySectorMap = $activity->sectors->keyBy('id');
            foreach ($activity->category->sectors as $sector) {
                $override = $activitySectorMap->get($sector->id);
                $raffleVacancies = $override
                    ? (int) $override->pivot->raffle_vacancies
                    : (int) $sector->pivot->raffle_vacancies;

                $sectorVacancies[$sector->id] = [
                    'sector_id' => $sector->id,
                    'sector_name' => $sector->name,
                    'raffle_vacancies' => $raffleVacancies,
                    'remaining' => $raffleVacancies,
                    'categories_sectors_id' => $sector->pivot->id,
                    'selected' => [],
                    'subscribers_1st' => 0,
                    'subscribers_2nd' => 0,
                ];
            }

            $selectedIds = collect(); // Track already-selected pre_registration IDs

            // === PHASE 1: 1st preference ===
            foreach ($sectorVacancies as $sectorId => &$sectorData) {
                $preferring = $allServantSubs->filter(function ($sub) use ($sectorId, $selectedIds) {
                    return !$selectedIds->contains($sub->id) &&
                        $sub->campingPreRegistration &&
                        $sub->campingPreRegistration->sector_id == $sectorId;
                });

                $sectorData['subscribers_1st'] = $preferring->count();
                $shuffled = $preferring->shuffle();
                $toSelect = $shuffled->take($sectorData['remaining']);

                foreach ($toSelect as $sub) {
                    $selectedIds->push($sub->id);
                    $sectorData['selected'][] = $sub->id;
                    $sectorData['remaining']--;
                }
            }
            unset($sectorData);

            // === PHASE 2: 2nd preference ===
            foreach ($sectorVacancies as $sectorId => &$sectorData) {
                if ($sectorData['remaining'] <= 0) continue;

                $preferring2nd = $allServantSubs->filter(function ($sub) use ($sectorId, $selectedIds) {
                    return !$selectedIds->contains($sub->id) &&
                        $sub->campingPreRegistration &&
                        $sub->campingPreRegistration->sector2_id == $sectorId;
                });

                $sectorData['subscribers_2nd'] = $preferring2nd->count();
                $shuffled2nd = $preferring2nd->shuffle();
                $toSelect2nd = $shuffled2nd->take($sectorData['remaining']);

                foreach ($toSelect2nd as $sub) {
                    $selectedIds->push($sub->id);
                    $sectorData['selected'][] = $sub->id;
                    $sectorData['remaining']--;
                }
            }
            unset($sectorData);

            // === Persist results ===
            $totalSelected = 0;
            foreach ($sectorVacancies as $sectorId => $sectorData) {
                foreach ($sectorData['selected'] as $preRegId) {
                    $sub = $allServantSubs->firstWhere('id', $preRegId);
                    if ($sub && $sub->campingPreRegistration) {
                        $sub->campingPreRegistration->update([
                            'selection_method_id' => $selectionMethodId,
                            'substitute_position' => null,
                        ]);
                    }

                    // Record in categories_sectors_users
                    DB::table('categories_sectors_users')->insert([
                        'user_id' => $sub->user_id,
                        'categories_sectors_id' => $sectorData['categories_sectors_id'],
                        'activity_id' => $activityId,
                        'is_coordinator' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $servantStepText = $sub->is_fee_paid
                        ? 'Acesse a aba Minhas Inscrições para enviar sua foto recente e confirmar sua participação.'
                        : 'Acesse a aba Minhas Inscrições para concluir o pagamento pendente e enviar sua foto recente.';

                    \App\Models\InboxMessage::create([
                        'user_id' => $sub->user_id,
                        'title' => 'Você foi convocado!',
                        'content' => "Parabéns! Você foi convocado(a) como Servo(a) no setor {$sectorData['sector_name']} para a atividade {$activity->name}. {$servantStepText}",
                        'action_type' => $sub->is_fee_paid ? null : 'pay_subscription',
                        'action_id' => $sub->is_fee_paid ? null : $sub->id,
                    ]);

                    $totalSelected++;
                }
            }

            // Mark remaining servants as substitutes
            $substitutePosition = 1;
            $remaining = $allServantSubs->filter(function ($sub) use ($selectedIds) {
                return !$selectedIds->contains($sub->id);
            });

            foreach ($remaining as $sub) {
                if ($sub->campingPreRegistration) {
                    $sub->campingPreRegistration->update([
                        'substitute_position' => $substitutePosition++,
                    ]);
                }
            }

            // Build response
            $resultData = [];
            foreach ($sectorVacancies as $sectorId => $sectorData) {
                $resultData[] = [
                    'sector_id' => $sectorData['sector_id'],
                    'sector_name' => $sectorData['sector_name'],
                    'vacancies' => $sectorData['raffle_vacancies'],
                    'selected' => count($sectorData['selected']),
                    'subscribers' => $sectorData['subscribers_1st'] + $sectorData['subscribers_2nd'],
                    'subscribers_1st_pref' => $sectorData['subscribers_1st'],
                    'subscribers_2nd_pref' => $sectorData['subscribers_2nd'],
                ];
            }

            return response()->json([
                'message' => "Sorteio de servos realizado com sucesso! {$totalSelected} servos selecionados.",
                'data' => [
                    'total_selected' => $totalSelected,
                    'total_substitutes' => $remaining->count(),
                    'sectors' => $resultData,
                ],
            ]);
        });
    }

    /**
     * Select random subscribers and mark them as selected.
     */
    private function selectByRaffle($subscribers, int $vacancies, Activity $activity, int $selectionMethodId): array
    {
        $shuffled = $subscribers->shuffle();
        $selected = $shuffled->take($vacancies);
        $substitutes = $shuffled->slice($vacancies)->values();

        // Mark selected
        foreach ($selected as $sub) {
            if ($sub->campingPreRegistration) {
                $sub->campingPreRegistration->update([
                    'selection_method_id' => $selectionMethodId,
                    'substitute_position' => null,
                ]);

                if ($sub->user_id) {
                    $camperStepText = $sub->is_fee_paid
                        ? 'Acesse a aba Minhas Inscrições para enviar sua foto recente e preencher o formulário obrigatório.'
                        : 'Acesse a aba Minhas Inscrições para concluir o pagamento pendente, enviar sua foto e confirmar sua vaga.';

                    \App\Models\InboxMessage::create([
                        'user_id' => $sub->user_id,
                        'title' => 'Você foi sorteado!',
                        'content' => "Parabéns! Você foi sorteado(a) como Campista para a atividade {$activity->name}. {$camperStepText}",
                        'action_type' => $sub->is_fee_paid ? null : 'pay_subscription',
                        'action_id' => $sub->is_fee_paid ? null : $sub->id,
                    ]);
                }
            }
        }

        // Mark substitutes with position
        foreach ($substitutes as $index => $sub) {
            if ($sub->campingPreRegistration) {
                $sub->campingPreRegistration->update([
                    'substitute_position' => $index + 1,
                ]);
            }
        }

        return [
            'vacancies' => $vacancies,
            'subscribers' => $subscribers->count(),
            'selected' => $selected->count(),
            'substitutes' => $substitutes->count(),
        ];
    }

    /**
     * Select couples as indivisible pairs (linked by spouse_id) so spouses are never split.
     */
    private function selectCouplesByRaffle($couples, int $vacancies, Activity $activity, int $selectionMethodId): array
    {
        $byUserId = $couples->keyBy('user_id');
        $visited = [];
        $units = collect();

        foreach ($couples as $sub) {
            if (isset($visited[$sub->id])) {
                continue;
            }

            $pair = collect([$sub]);
            $visited[$sub->id] = true;

            $spouseId = $sub->campingPreRegistration?->spouse_id;
            if ($spouseId && $byUserId->has($spouseId)) {
                $spouseSub = $byUserId->get($spouseId);
                if (! isset($visited[$spouseSub->id])) {
                    $pair->push($spouseSub);
                    $visited[$spouseSub->id] = true;
                }
            }

            $units->push($pair);
        }

        $shuffledUnits = $units->shuffle();
        $selectedUnits = $shuffledUnits->take($vacancies);
        $substituteUnits = $shuffledUnits->slice($vacancies)->values();

        $selectedCount = 0;
        foreach ($selectedUnits as $unit) {
            foreach ($unit as $sub) {
                if ($sub->campingPreRegistration) {
                    $sub->campingPreRegistration->update([
                        'selection_method_id' => $selectionMethodId,
                        'substitute_position' => null,
                    ]);
                    $selectedCount++;

                    if ($sub->user_id) {
                        $coupleStepText = $sub->is_fee_paid
                            ? 'Acesse a aba Minhas Inscrições para enviar sua foto recente e preencher o formulário obrigatório.'
                            : 'Acesse a aba Minhas Inscrições para concluir o pagamento pendente, enviar sua foto e confirmar sua vaga.';

                        \App\Models\InboxMessage::create([
                            'user_id' => $sub->user_id,
                            'title' => 'Você foi sorteado!',
                            'content' => "Parabéns! Vocês foram sorteados(as) como casal Campista para a atividade {$activity->name}. {$coupleStepText}",
                            'action_type' => $sub->is_fee_paid ? null : 'pay_subscription',
                            'action_id' => $sub->is_fee_paid ? null : $sub->id,
                        ]);
                    }
                }
            }
        }

        $substituteCount = 0;
        foreach ($substituteUnits as $index => $unit) {
            $position = $index + 1;
            foreach ($unit as $sub) {
                if ($sub->campingPreRegistration) {
                    $sub->campingPreRegistration->update([
                        'substitute_position' => $position,
                    ]);
                    $substituteCount++;
                }
            }
        }

        return [
            'vacancies' => $vacancies,
            'subscribers' => $couples->count(),
            'selected' => $selectedCount,
            'substitutes' => $substituteCount,
        ];
    }

    /**
     * List all subscribers for an activity's raffle.
     */
    public function listRaffle(Request $request, int $activityId): JsonResponse
    {
        $type = $request->query('type', 'Servo'); // Servo or Campista

        $subscribers = PreRegistration::with(['user', 'campingPreRegistration.sector'])
            ->where('activity_id', $activityId)
            ->where('subscription_type', $type)
            ->get()
            ->map(function ($sub) {
                return [
                    'id' => $sub->id,
                    'name' => $sub->user->name ?? 'Desconhecido',
                    'email' => $sub->user->email ?? '',
                    'phone' => $sub->user->phone ?? '',
                    'preferred_sector' => $sub->campingPreRegistration && $sub->campingPreRegistration->sector 
                        ? $sub->campingPreRegistration->sector->name 
                        : 'Sem preferência',
                    'is_selected' => $sub->campingPreRegistration && $sub->campingPreRegistration->selection_method_id !== null,
                    'substitute_position' => $sub->campingPreRegistration ? $sub->campingPreRegistration->substitute_position : null,
                    'is_confirmed' => $sub->is_fee_paid,
                    'is_quitter' => $sub->campingPreRegistration ? $sub->campingPreRegistration->is_quitter : false,
                ];
            })
            ->sortBy(function ($sub) {
                if ($sub['is_selected']) return 0;
                return $sub['substitute_position'] ?? 999999;
            })
            ->values();

        return response()->json(['data' => $subscribers]);
    }
}
