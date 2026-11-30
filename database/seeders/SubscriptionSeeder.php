<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Answer;
use App\Models\Camping;
use App\Models\CampingPreRegistration;
use App\Models\CoupleInvitation;
use App\Models\Event;
use App\Models\InboxMessage;
use App\Models\PreRegistration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SubscriptionSeeder extends Seeder
{
    public function run(): void
    {
        $allUsers = User::all();
        $adminUser = User::where('email', 'admin@teste.com')->first();
        $counselorUser = User::where('email', 'conselheiro@teste.com')->first();
        $casalA1 = User::where('email', 'casais@teste.com')->first();
        $casalA2 = User::where('email', 'conjuge_casais@teste.com')->first();
        $casalB1 = User::where('email', 'ricardo.casal@teste.com')->first();
        $casalB2 = User::where('email', 'fernanda.casal@teste.com')->first();
        $fixedEmails = [
            'admin@teste.com',
            'conselheiro@teste.com',
            'mirim@teste.com',
            'fac@teste.com',
            'juvenil@teste.com',
            'senior@teste.com',
            'casais@teste.com',
            'conjuge_casais@teste.com',
            'ricardo.casal@teste.com',
            'fernanda.casal@teste.com',
        ];

        $syntheticUsers = $allUsers->reject(fn ($u) => in_array($u->email, $fixedEmails, true))->values();

        // Carrega acampamentos ativos (não soft-deleted) com categoria, setores e perguntas
        $campingActivities = Activity::with([
            'activitable',
            'category.sectors',
            'category.questions.options',
        ])->where('activitable_type', Camping::class)->get();

        foreach ($campingActivities as $activity) {
            $camping = $activity->activitable;
            if (!$camping || !$activity->category) {
                continue;
            }

            $categoryQuestions = $activity->category->questions;
            $categorySectors = $activity->category->sectors;
            $usedUserIds = [];

            // Filtra usuários cuja idade respeita a faixa etária do acampamento
            $eligibleCampers = $syntheticUsers->filter(function (User $u) use ($camping) {
                $age = Carbon::parse($u->birthday)->age;
                return $age >= $camping->minimal_age && $age <= $camping->maximal_age;
            })->values();

            // Servos geralmente são adultos (>= 18 anos)
            $eligibleServants = $syntheticUsers->filter(function (User $u) {
                return Carbon::parse($u->birthday)->age >= 18;
            })->values();

            // === CENÁRIO ESPECIAL: ACAMPAMENTO PRONTO PARA SORTEIO HOJE ===
            // Nenhum inscrito sorteado ainda (selection_method_id = null) para permitir testar RaffleController ao vivo!
            if (str_contains($activity->name, 'Pronto para Sorteio')) {
                $maleCampers = $eligibleCampers->where('sex', 'M')->where('marital_status_id', '!=', 2)->take(6);
                $femaleCampers = $eligibleCampers->where('sex', 'F')->where('marital_status_id', '!=', 2)->take(6);

                foreach ($maleCampers->concat($femaleCampers) as $camper) {
                    if (in_array($camper->id, $usedUserIds, true)) {
                        continue;
                    }
                    $usedUserIds[] = $camper->id;
                    $this->createCampingSub(
                        user: $camper,
                        activity: $activity,
                        type: 'Campista',
                        isFeePaid: false,
                        selectionMethodId: null,
                        substitutePosition: null,
                        isQuitter: false,
                        isApproved: false,
                        hasTakenNewPhoto: false,
                        sector1Id: null,
                        sector2Id: null,
                        spouseId: null,
                        questions: collect(),
                    );
                }

                // 8 servos não sorteados com 2 setores distintos de preferência
                $servantPool = $eligibleServants->reject(fn ($u) => in_array($u->id, $usedUserIds, true))->take(8)->values();
                foreach ($servantPool as $idx => $servant) {
                    $usedUserIds[] = $servant->id;
                    $s1 = $categorySectors[$idx % $categorySectors->count()] ?? null;
                    $s2 = $categorySectors[($idx + 1) % $categorySectors->count()] ?? null;

                    $this->createCampingSub(
                        user: $servant,
                        activity: $activity,
                        type: 'Servo',
                        isFeePaid: false,
                        selectionMethodId: null,
                        substitutePosition: null,
                        isQuitter: false,
                        isApproved: false,
                        hasTakenNewPhoto: false,
                        sector1Id: $s1?->id,
                        sector2Id: $s2?->id,
                        spouseId: null,
                        questions: collect(),
                    );
                }

                continue;
            }

            // === DEMAIS ACAMPAMENTOS (FUTUROS, EM ANDAMENTO E PASSADOS) ===
            $pickCamper = function () use ($eligibleCampers, &$usedUserIds): ?User {
                foreach ($eligibleCampers as $u) {
                    if (!in_array($u->id, $usedUserIds, true)) {
                        $usedUserIds[] = $u->id;
                        return $u;
                    }
                }
                return null;
            };

            $pickServant = function () use ($eligibleServants, &$usedUserIds): ?User {
                foreach ($eligibleServants as $u) {
                    if (!in_array($u->id, $usedUserIds, true)) {
                        $usedUserIds[] = $u->id;
                        return $u;
                    }
                }
                return null;
            };

            // 1. Campista sorteado, pago, aprovado e questionário respondido (confirmado)
            if ($u1 = $pickCamper()) {
                $this->createCampingSub(
                    user: $u1,
                    activity: $activity,
                    type: 'Campista',
                    isFeePaid: true,
                    selectionMethodId: 1,
                    substitutePosition: null,
                    isQuitter: false,
                    isApproved: true,
                    hasTakenNewPhoto: true,
                    sector1Id: null,
                    sector2Id: null,
                    spouseId: null,
                    questions: $categoryQuestions,
                );
            }

            // 2. Campista sorteado, pago, AGUARDANDO APROVAÇÃO do conselheiro (aparece em ReviewPanel!)
            if ($u2 = $pickCamper()) {
                $this->createCampingSub(
                    user: $u2,
                    activity: $activity,
                    type: 'Campista',
                    isFeePaid: true,
                    selectionMethodId: 1,
                    substitutePosition: null,
                    isQuitter: false,
                    isApproved: false,
                    hasTakenNewPhoto: true,
                    sector1Id: null,
                    sector2Id: null,
                    spouseId: null,
                    questions: $categoryQuestions,
                );
            }

            // 3. Campista sorteado, pagamento pendente + notificação na caixa de entrada
            if ($u3 = $pickCamper()) {
                $subPendingPay = $this->createCampingSub(
                    user: $u3,
                    activity: $activity,
                    type: 'Campista',
                    isFeePaid: false,
                    selectionMethodId: 1,
                    substitutePosition: null,
                    isQuitter: false,
                    isApproved: false,
                    hasTakenNewPhoto: false,
                    sector1Id: null,
                    sector2Id: null,
                    spouseId: null,
                    questions: collect(),
                );

                InboxMessage::create([
                    'user_id' => $u3->id,
                    'title' => 'Você foi sorteado!',
                    'content' => "Parabéns! Você foi sorteado(a) como Campista para {$activity->name}. Realize o pagamento para confirmar sua vaga.",
                    'is_read' => false,
                    'action_type' => 'pay_subscription',
                    'action_id' => $subPendingPay->id,
                ]);
            }

            // 4. Campista com formulário devolvido para correção
            if ($u4 = $pickCamper()) {
                $subReturned = $this->createCampingSub(
                    user: $u4,
                    activity: $activity,
                    type: 'Campista',
                    isFeePaid: true,
                    selectionMethodId: 1,
                    substitutePosition: null,
                    isQuitter: false,
                    isApproved: false,
                    hasTakenNewPhoto: true,
                    sector1Id: null,
                    sector2Id: null,
                    spouseId: null,
                    questions: $categoryQuestions,
                );

                $firstQuestionId = $categoryQuestions->first()?->id;
                if ($firstQuestionId) {
                    $subReturned->update([
                        'is_form_returned' => true,
                        'return_instructions' => 'Por favor, detalhe melhor sua resposta sobre expectativas.',
                        'returned_fields' => [$firstQuestionId],
                    ]);
                }
            }

            // 5. Campista suplente (não sorteado ainda, posição 1)
            if ($u5 = $pickCamper()) {
                $this->createCampingSub(
                    user: $u5,
                    activity: $activity,
                    type: 'Campista',
                    isFeePaid: false,
                    selectionMethodId: null,
                    substitutePosition: 1,
                    isQuitter: false,
                    isApproved: false,
                    hasTakenNewPhoto: false,
                    sector1Id: null,
                    sector2Id: null,
                    spouseId: null,
                    questions: collect(),
                );
            }

            // 6. Dois Servos selecionados (gravados em categories_sectors_users; 1 coordenador)
            for ($sIdx = 0; $sIdx < 2; $sIdx++) {
                $servant = $pickServant();
                if (!$servant || $categorySectors->count() < 2) {
                    continue;
                }
                $s1 = $categorySectors[$sIdx % $categorySectors->count()];
                $s2 = $categorySectors[($sIdx + 1) % $categorySectors->count()];

                $this->createCampingSub(
                    user: $servant,
                    activity: $activity,
                    type: 'Servo',
                    isFeePaid: true,
                    selectionMethodId: $sIdx === 0 ? 2 : 1, // 2 = Indicação (Coordenador), 1 = Sorteio
                    substitutePosition: null,
                    isQuitter: false,
                    isApproved: true,
                    hasTakenNewPhoto: true,
                    sector1Id: $s1->id,
                    sector2Id: $s2->id,
                    spouseId: null,
                    questions: $categoryQuestions,
                );

                DB::table('categories_sectors_users')->insert([
                    'user_id' => $servant->id,
                    'categories_sectors_id' => $s1->pivot->id,
                    'activity_id' => $activity->id,
                    'is_coordinator' => $sIdx === 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                InboxMessage::create([
                    'user_id' => $servant->id,
                    'title' => 'Você foi convocado!',
                    'content' => "Parabéns! Você foi convocado(a) como Servo(a) no setor {$s1->name} para {$activity->name}.",
                    'is_read' => true,
                ]);
            }

            // 7. Um Servo desistente
            if ($quitter = $pickServant()) {
                $s1 = $categorySectors[2 % max(1, $categorySectors->count())] ?? null;
                $s2 = $categorySectors[3 % max(1, $categorySectors->count())] ?? null;
                $this->createCampingSub(
                    user: $quitter,
                    activity: $activity,
                    type: 'Servo',
                    isFeePaid: true,
                    selectionMethodId: 1,
                    substitutePosition: null,
                    isQuitter: true,
                    isApproved: false,
                    hasTakenNewPhoto: false,
                    sector1Id: $s1?->id,
                    sector2Id: $s2?->id,
                    spouseId: null,
                    questions: collect(),
                );
            }
        }

        // === INSCRIÇÕES E CONVITES DE CASAIS (M + F casados) ===
        $futureCasaisActivity = $campingActivities->first(
            fn ($a) => $a->category?->name === 'Acampamento Casais' && Carbon::parse($a->start_date)->isFuture()
        );
        $futureSeniorActivity = $campingActivities->first(
            fn ($a) => $a->category?->name === 'Acampamento Sênior' && Carbon::parse($a->start_date)->isFuture()
        );

        // Casal A (Carlos + Juliana): Convite ACEITO + inscrições vinculadas com spouse_id mútuo
        if ($futureCasaisActivity && $casalA1 && $casalA2) {
            CoupleInvitation::create([
                'inviter_id' => $casalA1->id,
                'invitee_id' => $casalA2->id,
                'activity_id' => $futureCasaisActivity->id,
                'status' => 'accepted',
            ]);

            $casaisQuestions = $futureCasaisActivity->category->questions;

            $subCasal1 = $this->createCampingSub(
                user: $casalA1,
                activity: $futureCasaisActivity,
                type: 'Campista',
                isFeePaid: true,
                selectionMethodId: 1,
                substitutePosition: null,
                isQuitter: false,
                isApproved: true,
                hasTakenNewPhoto: true,
                sector1Id: null,
                sector2Id: null,
                spouseId: $casalA2->id,
                questions: $casaisQuestions,
            );

            $this->createCampingSub(
                user: $casalA2,
                activity: $futureCasaisActivity,
                type: 'Campista',
                isFeePaid: false, // Pendente para testar pagamento no perfil da cônjuge
                selectionMethodId: 1,
                substitutePosition: null,
                isQuitter: false,
                isApproved: false,
                hasTakenNewPhoto: true,
                sector1Id: null,
                sector2Id: null,
                spouseId: $casalA1->id,
                questions: $casaisQuestions,
            );

            InboxMessage::create([
                'user_id' => $casalA1->id,
                'title' => 'Convite Aceito!',
                'content' => "Juliana Casais aceitou o convite para {$futureCasaisActivity->name}. Sua inscrição foi confirmada!",
                'is_read' => false,
                'action_type' => 'pay_subscription',
                'action_id' => $subCasal1->id,
            ]);
        }

        // Casal B (Ricardo -> Fernanda): Convite PENDENTE + ação interativa na caixa de entrada da Fernanda!
        if ($futureCasaisActivity && $casalB1 && $casalB2) {
            $pendingInvite = CoupleInvitation::create([
                'inviter_id' => $casalB1->id,
                'invitee_id' => $casalB2->id,
                'activity_id' => $futureCasaisActivity->id,
                'status' => 'pending',
            ]);

            InboxMessage::create([
                'user_id' => $casalB2->id,
                'title' => 'Convite para Inscrição de Casal',
                'content' => "{$casalB1->name} convidou você para participarem juntos de {$futureCasaisActivity->name}.",
                'is_read' => false,
                'action_type' => 'couple_invitation',
                'action_id' => $pendingInvite->id,
            ]);
        }

        // Convite RECUSADO de histórico no Acampamento Sênior
        if ($futureSeniorActivity && $casalB1 && $casalB2) {
            CoupleInvitation::create([
                'inviter_id' => $casalB1->id,
                'invitee_id' => $casalB2->id,
                'activity_id' => $futureSeniorActivity->id,
                'status' => 'rejected',
            ]);

            InboxMessage::create([
                'user_id' => $casalB1->id,
                'title' => 'Convite Recusado',
                'content' => "Seu cônjuge recusou o convite para a inscrição em casal em {$futureSeniorActivity->name}.",
                'is_read' => true,
            ]);
        }

        // === INSCRIÇÕES EM EVENTOS (subscription_type = 'Participante') ===
        $eventActivities = Activity::with('activitable')
            ->where('activitable_type', Event::class)
            ->get();

        foreach ($eventActivities as $eventActivity) {
            $event = $eventActivity->activitable;
            if (!$event) {
                continue;
            }

            $participants = $syntheticUsers->filter(
                fn (User $u) => Carbon::parse($u->birthday)->age >= $event->minimal_age
            )->shuffle()->take(4);

            foreach ($participants as $idx => $participant) {
                $isPaid = !$event->is_paid_festival || $idx < 3;
                $cpr = CampingPreRegistration::create([
                    'substitute_position' => null,
                    'is_quitter' => false,
                    'selection_method_id' => 4, // Inscrição Direta
                    'spouse_id' => null,
                    'sector_id' => null,
                    'sector2_id' => null,
                    'is_approved' => true,
                    'has_taken_new_photo' => true,
                ]);

                PreRegistration::create([
                    'subscription_type' => 'Participante',
                    'is_fee_paid' => $isPaid,
                    'payment_code' => $isPaid ? 'EVT-' . strtoupper(Str::random(6)) : null,
                    'qrcode_data' => (string) Str::uuid(),
                    'is_qrcode_used' => Carbon::parse($eventActivity->start_date)->isPast(),
                    'user_id' => $participant->id,
                    'activity_id' => $eventActivity->id,
                    'camping_pre_registration_id' => $cpr->id,
                    'is_form_returned' => false,
                    'return_instructions' => null,
                    'returned_fields' => [],
                ]);
            }
        }

        // === MENSAGENS DE BOAS-VINDAS / NOTIFICAÇÕES PARA ADMIN E CONSELHEIRA ===
        if ($adminUser) {
            InboxMessage::create([
                'user_id' => $adminUser->id,
                'title' => 'Sorteio disponível para realização',
                'content' => 'O Acampamento Juvenil - Pronto para Sorteio já atingiu a data prevista e aguarda a execução do sorteio de campistas e servos.',
                'is_read' => false,
            ]);
            InboxMessage::create([
                'user_id' => $adminUser->id,
                'title' => 'Bem-vindo ao Portal Comunidade São Miguel',
                'content' => 'Seu painel administrativo está pronto para gerenciar acampamentos, eventos, sorteios, usuários e produtos.',
                'is_read' => true,
            ]);
        }

        if ($counselorUser) {
            InboxMessage::create([
                'user_id' => $counselorUser->id,
                'title' => 'Formulários aguardando avaliação',
                'content' => 'Existem campistas com questionários respondidos aguardando aprovação no painel de revisão.',
                'is_read' => false,
            ]);
        }
    }

    private function createCampingSub(
        User $user,
        Activity $activity,
        string $type,
        bool $isFeePaid,
        ?int $selectionMethodId,
        ?int $substitutePosition,
        bool $isQuitter,
        bool $isApproved,
        bool $hasTakenNewPhoto,
        ?int $sector1Id,
        ?int $sector2Id,
        ?int $spouseId,
        $questions,
    ): PreRegistration {
        $campingPreReg = CampingPreRegistration::create([
            'substitute_position' => $substitutePosition,
            'is_quitter' => $isQuitter,
            'selection_method_id' => $selectionMethodId,
            'spouse_id' => $spouseId,
            'sector_id' => $sector1Id,
            'sector2_id' => $sector2Id,
            'is_approved' => $isApproved,
            'has_taken_new_photo' => $hasTakenNewPhoto,
        ]);

        $preReg = PreRegistration::create([
            'subscription_type' => $type,
            'is_fee_paid' => $isFeePaid,
            'payment_code' => $isFeePaid ? 'PIX-' . strtoupper(Str::random(8)) : null,
            'qrcode_data' => (string) Str::uuid(),
            'is_qrcode_used' => Carbon::parse($activity->start_date)->isPast() && $isFeePaid && !$isQuitter,
            'user_id' => $user->id,
            'activity_id' => $activity->id,
            'camping_pre_registration_id' => $campingPreReg->id,
            'is_form_returned' => false,
            'return_instructions' => null,
            'returned_fields' => [],
        ]);

        if ($questions && $questions->count() > 0) {
            foreach ($questions as $question) {
                $answerText = $this->generateRealisticAnswer($question);
                Answer::create([
                    'answer' => $answerText,
                    'pre_registration_id' => $preReg->id,
                    'question_id' => $question->id,
                ]);
            }
        }

        return $preReg;
    }

    private function generateRealisticAnswer($question): string
    {
        $type = (string) $question->type;
        $options = $question->options;

        if ($type === 'Fechada (Única Escolha)' && $options && $options->count() > 0) {
            return $options->random()->text;
        }

        if ($type === 'Fechada (Múltipla Escolha)' && $options && $options->count() > 0) {
            $take = min($options->count(), rand(1, 2));
            return $options->random($take)->pluck('text')->implode(', ');
        }

        if (str_contains(mb_strtolower($question->text), 'casados')) {
            return rand(2, 18) . ' anos de matrimônio.';
        }

        if (str_contains(mb_strtolower($question->text), 'responsável')) {
            return 'Maria das Graças - (66) 99911-2233';
        }

        if (str_contains(mb_strtolower($question->text), 'restrição')) {
            return 'Nenhuma restrição grave informada.';
        }

        return 'Viver um momento de encontro com Deus, fortalecer a fé e fazer novas amizades na comunidade.';
    }
}
