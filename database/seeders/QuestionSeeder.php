<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Option;
use App\Models\Question;
use App\Models\Section;
use Illuminate\Database\Seeder;

class QuestionSeeder extends Seeder
{
    public function run(): void
    {
        $campingCategories = Category::where('type', 'Acampamento')->get();

        // Seções estruturadas do questionário
        $sectionHealth = Section::create([
            'title' => 'Dados Pessoais e Saúde',
            'order' => 1,
        ]);

        $sectionCommunity = Section::create([
            'title' => 'Vida Comunitária e Espiritualidade',
            'order' => 2,
        ]);

        $sectionLogistics = Section::create([
            'title' => 'Logística e Informações Adicionais',
            'order' => 3,
        ]);

        // Pergunta 1: Aberta (Expectativas)
        $qExpectations = Question::create([
            'text' => 'Quais são suas expectativas para este acampamento?',
            'type' => 'Aberta',
            'order' => 1,
            'accept_generic_answer' => false,
            'section_id' => $sectionCommunity->id,
        ]);

        // Pergunta 2: Única Escolha (Restrição alimentar)
        $qFood = Question::create([
            'text' => 'Você possui alguma restrição alimentar ou alergia?',
            'type' => 'Fechada (Única Escolha)',
            'order' => 2,
            'accept_generic_answer' => false,
            'section_id' => $sectionHealth->id,
        ]);
        $optFoodYes = Option::create(['question_id' => $qFood->id, 'text' => 'Sim']);
        Option::create(['question_id' => $qFood->id, 'text' => 'Não']);

        // Pergunta 3: Condicional dependente de "Sim" na pergunta de saúde
        $qFoodDetails = Question::create([
            'text' => 'Se sim, descreva sua restrição alimentar ou medicação de uso contínuo:',
            'type' => 'Aberta',
            'order' => 3,
            'accept_generic_answer' => true,
            'section_id' => $sectionHealth->id,
            'depends_on_option_id' => $optFoodYes->id,
        ]);

        // Pergunta 4: Múltipla Escolha (Como conheceu)
        $qDiscovery = Question::create([
            'text' => 'Como você conheceu o acampamento da Comunidade São Miguel?',
            'type' => 'Fechada (Múltipla Escolha)',
            'order' => 4,
            'accept_generic_answer' => false,
            'section_id' => $sectionCommunity->id,
        ]);
        Option::create(['question_id' => $qDiscovery->id, 'text' => 'Amigos ou Familiares']);
        Option::create(['question_id' => $qDiscovery->id, 'text' => 'Paróquia / Igreja']);
        Option::create(['question_id' => $qDiscovery->id, 'text' => 'Instagram (@campistasprimavera)']);
        Option::create(['question_id' => $qDiscovery->id, 'text' => 'Já participei de outras edições']);

        // Pergunta 5: Única Escolha (Tamanho da camiseta)
        $qShirt = Question::create([
            'text' => 'Qual é o seu tamanho de camiseta?',
            'type' => 'Fechada (Única Escolha)',
            'order' => 5,
            'accept_generic_answer' => false,
            'section_id' => $sectionLogistics->id,
        ]);
        foreach (['P', 'M', 'G', 'GG', 'XG'] as $size) {
            Option::create(['question_id' => $qShirt->id, 'text' => $size]);
        }

        $sharedQuestionIds = [
            $qExpectations->id,
            $qFood->id,
            $qFoodDetails->id,
            $qDiscovery->id,
            $qShirt->id,
        ];

        // Pergunta específica para Acampamento Casais
        $qCoupleYears = Question::create([
            'text' => 'Há quanto tempo vocês são casados?',
            'type' => 'Aberta',
            'order' => 6,
            'accept_generic_answer' => false,
            'section_id' => $sectionCommunity->id,
        ]);

        // Pergunta específica para Mirim / FAC (Contato dos pais)
        $qGuardian = Question::create([
            'text' => 'Informe o nome e telefone de um responsável legal para emergências:',
            'type' => 'Aberta',
            'order' => 6,
            'accept_generic_answer' => false,
            'section_id' => $sectionHealth->id,
        ]);

        foreach ($campingCategories as $category) {
            $questionIds = $sharedQuestionIds;

            if ($category->name === 'Acampamento Casais') {
                $questionIds[] = $qCoupleYears->id;
            } elseif (in_array($category->name, ['Acampamento Mirim', 'FAC'], true)) {
                $questionIds[] = $qGuardian->id;
            }

            $category->questions()->syncWithoutDetaching($questionIds);
        }
    }
}
