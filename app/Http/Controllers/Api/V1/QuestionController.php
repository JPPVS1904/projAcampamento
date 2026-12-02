<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Option;
use App\Models\Question;
use App\Models\Section;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuestionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Question::with(['categories', 'options', 'dependsOnOption'])->orderBy('order', 'asc');

        if ($request->has('category_id')) {
            $query->whereHas('categories', function ($q) use ($request) {
                $q->where('categories.id', $request->category_id);
            });
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'text' => 'required|string|max:255',
            'order' => 'nullable|integer',
            'type' => ['required', 'string', 'in:Aberta,Fechada,Fechada (Única Escolha),Fechada (Múltipla Escolha)'],
            'section_id' => 'nullable|integer|exists:sections,id',
            'accept_generic_answer' => 'nullable|boolean',
            'depends_on_option_id' => 'nullable|integer|exists:options,id',
            'category_ids' => 'array',
            'category_ids.*' => 'integer|exists:categories,id',
            'options' => 'nullable|array',
            'options.*.text' => 'required|string|max:255',
        ]);

        if (str_starts_with($validated['type'], 'Fechada') && empty($validated['options'])) {
            throw ValidationException::withMessages([
                'options' => ['Perguntas fechadas devem possuir ao menos uma opção de resposta.'],
            ]);
        }

        $question = DB::transaction(function () use ($validated) {
            $sectionId = $validated['section_id']
                ?? Section::orderBy('order')->value('id')
                ?? Section::create(['title' => 'Geral', 'order' => 1])->id;

            $question = Question::create([
                'text' => $validated['text'],
                'order' => $validated['order'] ?? 0,
                'type' => $validated['type'],
                'section_id' => $sectionId,
                'accept_generic_answer' => (bool) ($validated['accept_generic_answer'] ?? false),
                'depends_on_option_id' => $validated['depends_on_option_id'] ?? null,
            ]);

            if (isset($validated['category_ids'])) {
                $question->categories()->sync($validated['category_ids']);
            }

            if (isset($validated['options']) && is_array($validated['options']) && str_starts_with($validated['type'], 'Fechada')) {
                foreach ($validated['options'] as $optionData) {
                    $question->options()->create(['text' => trim($optionData['text'])]);
                }
            }

            return $question;
        });

        return response()->json(['data' => $question->load(['categories', 'options', 'dependsOnOption'])], 201);
    }

    public function show(Question $question)
    {
        return response()->json(['data' => $question->load(['categories', 'options', 'dependsOnOption'])]);
    }

    public function update(Request $request, Question $question)
    {
        $validated = $request->validate([
            'text' => 'sometimes|string|max:255',
            'order' => 'nullable|integer',
            'type' => ['sometimes', 'string', 'in:Aberta,Fechada,Fechada (Única Escolha),Fechada (Múltipla Escolha)'],
            'section_id' => 'nullable|integer|exists:sections,id',
            'accept_generic_answer' => 'nullable|boolean',
            'depends_on_option_id' => 'nullable|integer|exists:options,id',
            'category_ids' => 'array',
            'category_ids.*' => 'integer|exists:categories,id',
            'options' => 'nullable|array',
            'options.*.id' => 'nullable|integer',
            'options.*.text' => 'required|string|max:255',
        ]);

        $effectiveType = $validated['type'] ?? $question->type;
        if (str_starts_with((string) $effectiveType, 'Fechada') && $request->has('options') && empty($validated['options'])) {
            throw ValidationException::withMessages([
                'options' => ['Perguntas fechadas devem possuir ao menos uma opção de resposta.'],
            ]);
        }

        if (! empty($validated['depends_on_option_id'])) {
            $parentOpt = Option::find($validated['depends_on_option_id']);
            if ($parentOpt && (int) $parentOpt->question_id === (int) $question->id) {
                throw ValidationException::withMessages([
                    'depends_on_option_id' => ['Uma pergunta não pode depender de uma opção dela mesma.'],
                ]);
            }
        }

        DB::transaction(function () use ($request, $validated, $question, $effectiveType) {
            $questionData = collect($validated)->except(['category_ids', 'options'])->toArray();
            if (! empty($questionData)) {
                $question->update($questionData);
            }

            if (isset($validated['category_ids'])) {
                $question->categories()->sync($validated['category_ids']);
            }

            if ($request->has('options')) {
                $existingOptions = $question->options()->get();
                $keptIds = [];

                if (is_array($validated['options']) && str_starts_with((string) $effectiveType, 'Fechada')) {
                    foreach ($validated['options'] as $optionData) {
                        $trimmedText = trim((string) $optionData['text']);
                        $incomingId = ! empty($optionData['id']) ? (int) $optionData['id'] : null;

                        $matched = null;
                        if ($incomingId) {
                            $matched = $existingOptions->firstWhere('id', $incomingId);
                        }
                        if (! $matched) {
                            $matched = $existingOptions->first(
                                fn (Option $opt) => ! in_array($opt->id, $keptIds, true)
                                    && mb_strtolower(trim($opt->text)) === mb_strtolower($trimmedText)
                            );
                        }

                        if ($matched) {
                            if ($matched->text !== $trimmedText) {
                                $matched->update(['text' => $trimmedText]);
                            }
                            $keptIds[] = $matched->id;
                        } else {
                            $created = $question->options()->create(['text' => $trimmedText]);
                            $keptIds[] = $created->id;
                        }
                    }
                }

                $removedOptionIds = $existingOptions->pluck('id')
                    ->reject(fn ($id) => in_array($id, $keptIds, true))
                    ->values()
                    ->all();

                if (! empty($removedOptionIds)) {
                    Question::whereIn('depends_on_option_id', $removedOptionIds)
                        ->update(['depends_on_option_id' => null]);
                    $question->options()->whereIn('id', $removedOptionIds)->delete();
                }
            }
        });

        return response()->json(['data' => $question->fresh()->load(['categories', 'options', 'dependsOnOption'])]);
    }

    public function destroy(Question $question)
    {
        DB::transaction(function () use ($question) {
            $optionIds = $question->options()->pluck('id')->all();
            if (! empty($optionIds)) {
                Question::whereIn('depends_on_option_id', $optionIds)
                    ->update(['depends_on_option_id' => null]);
                $question->options()->delete();
            }

            $question->categories()->detach();
            $question->delete();
        });

        return response()->noContent();
    }
}
