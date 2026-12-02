<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Models\Camping;
use App\Models\CampingPreRegistration;
use App\Models\PreRegistration;
use App\Models\Question;
use App\Services\SubscriptionApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AnswerController extends Controller
{
    public function __construct(
        private readonly SubscriptionApprovalService $approvalService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $isStaff = $user && ($user->is_admin || $user->is_counselor);

        $query = Answer::with('question');
        if ($request->has('pre_registration_id')) {
            $preReg = PreRegistration::findOrFail($request->pre_registration_id);
            if (! $isStaff && $preReg->user_id !== $user->id) {
                abort(403, 'Você não tem permissão para visualizar estas respostas.');
            }
            $query->where('pre_registration_id', $preReg->id);
        } elseif (! $isStaff) {
            $query->whereHas('preRegistration', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            });
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'pre_registration_id' => 'required|integer|exists:pre_registrations,id',
            'answers' => 'required|array|min:1',
            'answers.*.question_id' => 'required|integer|exists:questions,id',
            'answers.*.answer' => 'nullable|string',
        ]);

        $actor = $request->user();
        $isAdmin = (bool) ($actor && $actor->is_admin);
        $preRegId = (int) $validated['pre_registration_id'];

        $preReg = PreRegistration::with([
            'campingPreRegistration',
            'activity.activitable',
            'activity.category.questions.options',
            'activity.category.questions.dependsOnOption',
            'answers',
        ])->findOrFail($preRegId);

        if ($preReg->user_id !== $actor->id && ! $isAdmin) {
            return response()->json(['message' => 'Você não tem permissão para enviar respostas para esta inscrição.'], 403);
        }

        if ($preReg->campingPreRegistration && $preReg->campingPreRegistration->is_quitter) {
            throw ValidationException::withMessages([
                'pre_registration_id' => ['Não é possível enviar respostas para uma inscrição encerrada por desistência.'],
            ]);
        }

        if (! $isAdmin && $preReg->activity?->activitable_type === Camping::class) {
            if (! $preReg->campingPreRegistration || $preReg->campingPreRegistration->selection_method_id === null) {
                throw ValidationException::withMessages([
                    'pre_registration_id' => ['O formulário de inscrição só pode ser respondido após a seleção no sorteio.'],
                ]);
            }

            if (! $preReg->is_fee_paid) {
                throw ValidationException::withMessages([
                    'pre_registration_id' => ['Realize o pagamento da taxa antes de enviar o formulário.'],
                ]);
            }

            if (! $preReg->campingPreRegistration->has_taken_new_photo) {
                throw ValidationException::withMessages([
                    'pre_registration_id' => ['Envie sua foto recente antes de responder o formulário.'],
                ]);
            }

            $camping = $preReg->activity->activitable;
            if (! $preReg->is_form_returned && $camping?->camper_registration_end_date) {
                if (now()->gt(Carbon::parse($camping->camper_registration_end_date)->endOfDay())) {
                    throw ValidationException::withMessages([
                        'pre_registration_id' => ['O prazo para envio do formulário de inscrição já foi encerrado.'],
                    ]);
                }
            }
        }

        $existingAnswers = $preReg->answers->keyBy('question_id');

        if (! $isAdmin && $existingAnswers->isNotEmpty() && ! $preReg->is_form_returned) {
            throw ValidationException::withMessages([
                'pre_registration_id' => ['Este formulário já foi enviado e não pode ser alterado, exceto se devolvido para correção.'],
            ]);
        }

        $submittedByQuestionId = [];
        foreach ($validated['answers'] as $ansData) {
            $submittedByQuestionId[(int) $ansData['question_id']] = trim((string) ($ansData['answer'] ?? ''));
        }

        $categoryQuestions = $preReg->activity?->category?->questions ?? collect();
        if ($categoryQuestions->isNotEmpty()) {
            $questionsPool = $categoryQuestions->keyBy('id');
            $invalidSubmittedIds = array_diff(array_keys($submittedByQuestionId), $questionsPool->keys()->map(fn ($id) => (int) $id)->all());
            if (! empty($invalidSubmittedIds)) {
                throw ValidationException::withMessages([
                    'answers' => ['Uma ou mais perguntas enviadas não pertencem à categoria desta atividade.'],
                ]);
            }
        } else {
            $questionsPool = Question::with(['options', 'dependsOnOption'])
                ->whereIn('id', array_keys($submittedByQuestionId))
                ->get()
                ->keyBy('id');
        }

        // Quando devolvido para correção, libera apenas returned_fields e eventuais perguntas condicionais filhas deles
        $editableQuestionIds = null;
        if (! $isAdmin && $preReg->is_form_returned) {
            $returnedIds = array_map('intval', $preReg->returned_fields ?? []);
            $editableQuestionIds = $returnedIds;

            foreach ($questionsPool as $q) {
                $parentQuestionId = $q->dependsOnOption?->question_id;
                if ($parentQuestionId && in_array((int) $parentQuestionId, $returnedIds, true)) {
                    $editableQuestionIds[] = (int) $q->id;
                }
            }
            $editableQuestionIds = array_values(array_unique($editableQuestionIds));

            foreach ($submittedByQuestionId as $qId => $newVal) {
                if (! in_array($qId, $editableQuestionIds, true)) {
                    $oldVal = trim((string) ($existingAnswers->get($qId)?->answer ?? ''));
                    if ($newVal !== $oldVal) {
                        throw ValidationException::withMessages([
                            'answers' => ['Você só pode alterar as perguntas liberadas para correção pelo conselheiro.'],
                        ]);
                    }
                }
            }
        }

        // Mapa efetivo de respostas (novas permitidas + anteriores bloqueadas) para avaliar dependências condicionais
        $effectiveAnswers = [];
        foreach ($existingAnswers as $qId => $ansModel) {
            $effectiveAnswers[(int) $qId] = trim((string) ($ansModel->answer ?? ''));
        }
        foreach ($submittedByQuestionId as $qId => $val) {
            if ($editableQuestionIds === null || in_array($qId, $editableQuestionIds, true)) {
                $effectiveAnswers[$qId] = $val;
            }
        }

        $isQuestionApplicable = function (Question $question) use (&$effectiveAnswers, $questionsPool): bool {
            if (! $question->depends_on_option_id || ! $question->dependsOnOption) {
                return true;
            }

            $parentOpt = $question->dependsOnOption;
            $parentQuestionId = (int) $parentOpt->question_id;
            $parentQuestion = $questionsPool->get($parentQuestionId);
            $parentAnswer = $effectiveAnswers[$parentQuestionId] ?? '';

            if ($parentAnswer === '') {
                return false;
            }

            if ($parentQuestion && $parentQuestion->type === 'Fechada (Múltipla Escolha)') {
                $selected = array_map('trim', explode(',', $parentAnswer));

                return in_array(trim($parentOpt->text), $selected, true);
            }

            return trim($parentAnswer) === trim($parentOpt->text);
        };

        $questionsToPersist = [];
        $questionsToClear = [];

        foreach ($questionsPool as $qId => $question) {
            $intQId = (int) $qId;
            $applicable = $isQuestionApplicable($question);
            $isEditableNow = $editableQuestionIds === null || in_array($intQId, $editableQuestionIds, true);

            if (! $applicable) {
                if ($isEditableNow) {
                    $questionsToClear[] = $intQId;
                }
                continue;
            }

            // Na submissão completa ou nos campos editáveis da devolução, valida resposta obrigatória e opções válidas
            if ($categoryQuestions->isNotEmpty() || array_key_exists($intQId, $submittedByQuestionId)) {
                if (! $isEditableNow && $existingAnswers->has($intQId)) {
                    continue;
                }

                $answerText = $effectiveAnswers[$intQId] ?? '';
                if ($answerText === '') {
                    throw ValidationException::withMessages([
                        'answers' => ["A pergunta \"{$question->text}\" é obrigatória."],
                    ]);
                }

                if ($question->type === 'Fechada (Única Escolha)' && $question->options->isNotEmpty()) {
                    $allowed = $question->options->pluck('text')->map(fn ($t) => trim($t))->all();
                    if (! in_array($answerText, $allowed, true)) {
                        throw ValidationException::withMessages([
                            'answers' => ["Opção inválida selecionada para a pergunta \"{$question->text}\"."],
                        ]);
                    }
                } elseif ($question->type === 'Fechada (Múltipla Escolha)' && $question->options->isNotEmpty()) {
                    $allowed = $question->options->pluck('text')->map(fn ($t) => trim($t))->all();
                    $chosen = array_values(array_filter(array_map('trim', explode(',', $answerText)), fn ($v) => $v !== ''));
                    if (empty($chosen) || ! empty(array_diff($chosen, $allowed))) {
                        throw ValidationException::withMessages([
                            'answers' => ["Uma ou mais opções selecionadas para \"{$question->text}\" são inválidas."],
                        ]);
                    }
                }

                $questionsToPersist[$intQId] = $answerText;
            }
        }

        DB::transaction(function () use ($preReg, $preRegId, $questionsToPersist, $questionsToClear) {
            if (! empty($questionsToClear)) {
                Answer::where('pre_registration_id', $preRegId)
                    ->whereIn('question_id', $questionsToClear)
                    ->delete();
            }

            foreach ($questionsToPersist as $questionId => $answerValue) {
                Answer::updateOrCreate(
                    [
                        'pre_registration_id' => $preRegId,
                        'question_id' => $questionId,
                    ],
                    ['answer' => $answerValue]
                );
            }

            if (! $preReg->campingPreRegistration) {
                $campingPreReg = CampingPreRegistration::create([
                    'is_approved' => false,
                    'is_quitter' => false,
                    'selection_method_id' => null,
                ]);
                $preReg->update(['camping_pre_registration_id' => $campingPreReg->id]);
            }

            if ($preReg->is_form_returned) {
                $preReg->update([
                    'is_form_returned' => false,
                    'return_instructions' => null,
                    'returned_fields' => null,
                ]);
            }

            $this->approvalService->syncApprovalStatus($preReg);
        });

        return response()->json(['message' => 'Respostas salvas com sucesso.']);
    }

    public function show(Answer $answer)
    {
        return response()->json(['data' => $answer]);
    }

    public function destroy(Answer $answer)
    {
        $answer->delete();

        return response()->noContent();
    }
}
