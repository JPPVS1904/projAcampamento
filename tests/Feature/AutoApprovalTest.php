<?php

use App\Models\Activity;
use App\Models\Camping;
use App\Models\CampingPreRegistration;
use App\Models\Category;
use App\Models\InboxMessage;
use App\Models\MaritalStatus;
use App\Models\PreRegistration;
use App\Models\Question;
use App\Models\Section;
use App\Models\SelectionMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->solteiro = MaritalStatus::create(['title' => 'Solteiro(a)']);
    $this->raffleMethod = SelectionMethod::create([
        'method' => 'Sorteio',
        'description' => 'Seleção por sorteio',
        'type' => 'Acampamento',
    ]);
    $this->category = Category::create([
        'name' => 'Acampamento Juvenil',
        'type' => 'Acampamento',
    ]);
    $this->section = Section::create([
        'title' => 'Dados Gerais',
        'order' => 1,
    ]);
    $this->question = Question::create([
        'text' => 'Possui alguma alergia?',
        'order' => 1,
        'type' => 'Aberta',
        'accept_generic_answer' => false,
        'section_id' => $this->section->id,
    ]);
});

function aaCreateUser(array $overrides = []): User
{
    static $seq = 900;
    $seq++;

    return User::create(array_merge([
        'cpf' => str_pad((string) (30000000000 + $seq), 11, '0', STR_PAD_LEFT),
        'name' => "Campista Apto {$seq}",
        'birthday' => '2002-05-10',
        'sex' => 'M',
        'phone' => '66999990000',
        'email' => "apto{$seq}@example.test",
        'password' => 'senha1234',
        'is_admin' => false,
        'is_counselor' => false,
        'marital_status_id' => MaritalStatus::first()->id,
    ], $overrides));
}

function aaCreateCamping(Category $category): Activity
{
    $camping = Camping::create([
        'notice' => null,
        'term' => null,
        'image' => '',
        'minimal_age' => 18,
        'maximal_age' => 24,
        'camper_fee' => 100.00,
        'servant_fee' => 50.00,
        'planned_man_vacancies' => 5,
        'planned_woman_vacancies' => 5,
        'planned_couple_vacancies' => 0,
        'raffle_man_vacancies' => 5,
        'raffle_woman_vacancies' => 5,
        'raffle_couple_vacancies' => 0,
        'raffle_total_vacancies' => 10,
        'raffle_camper_subscription_start_date' => now()->subDays(10),
        'raffle_camper_subscription_end_date' => now()->addDays(5),
        'raffle_camper_date' => now()->subDay(),
        'raffle_servant_subscription_start_date' => now()->subDays(10),
        'raffle_servant_subscription_end_date' => now()->addDays(5),
        'raffle_servant_date' => now()->subDay(),
        'camper_registration_start_date' => now()->subDays(5),
        'camper_registration_end_date' => now()->addDays(10),
        'camper_payment_link' => null,
        'camper_payment_date' => now()->addDays(12),
        'servant_registration_start_date' => now()->subDays(5),
        'servant_registration_end_date' => now()->addDays(10),
        'servant_payment_link' => null,
        'servant_payment_date' => now()->addDays(12),
    ]);

    return Activity::create([
        'name' => 'Acampamento Auto-Aprovação',
        'image' => '',
        'place' => 'Sítio Teste',
        'year' => (int) now()->year,
        'start_date' => now()->addDays(20),
        'duration_days' => 3,
        'total_vacancies' => 10,
        'category_id' => $category->id,
        'activitable_type' => Camping::class,
        'activitable_id' => $camping->id,
    ]);
}

test('campista marcado como apto tem inscricao aprovada automaticamente, perde status ao devolver formulario e recupera ao reenviar', function () {
    Storage::fake('public');

    $counselor = aaCreateUser(['is_counselor' => true]);
    $camper = aaCreateUser();
    $activity = aaCreateCamping($this->category);

    $cpr = CampingPreRegistration::create([
        'selection_method_id' => $this->raffleMethod->id,
        'is_quitter' => false,
        'is_approved' => false,
        'has_taken_new_photo' => false,
    ]);

    $sub = PreRegistration::create([
        'subscription_type' => 'Campista',
        'is_fee_paid' => false,
        'user_id' => $camper->id,
        'activity_id' => $activity->id,
        'camping_pre_registration_id' => $cpr->id,
    ]);

    Sanctum::actingAs($camper);

    // 1. Paga a taxa (ainda sem foto e sem formulário -> inapto)
    $this->postJson("/api/v1/subscriptions/{$sub->id}/pay")->assertNoContent();
    expect($cpr->fresh()->is_approved)->toBeFalsy();

    // 2. Envia foto (ainda sem formulário -> inapto)
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $this->postJson("/api/v1/subscriptions/{$sub->id}/photo", [
        'photo' => UploadedFile::fake()->createWithContent('foto.png', $pngBytes),
    ])->assertOk()
        ->assertJsonPath('data.is_apto', false)
        ->assertJsonPath('data.is_approved', false);

    // 3. Envia formulário -> atinge todos os critérios de Apto -> aprovado automaticamente!
    $this->postJson('/api/v1/answers', [
        'pre_registration_id' => $sub->id,
        'answers' => [
            ['question_id' => $this->question->id, 'answer' => 'Nenhuma alergia'],
        ],
    ])->assertOk();

    expect($cpr->fresh()->is_approved)->toBeTruthy();
    expect(
        InboxMessage::where('user_id', $camper->id)
            ->where('title', 'Inscrição Aprovada!')
            ->count()
    )->toBe(1);

    $this->getJson("/api/v1/subscriptions/{$sub->id}")
        ->assertOk()
        ->assertJsonPath('data.is_apto', true)
        ->assertJsonPath('data.is_approved', true);

    // 4. Conselheiro visualiza formulários e vê status is_apto = true
    Sanctum::actingAs($counselor);
    $this->getJson("/api/v1/reviews?activity_id={$activity->id}")
        ->assertOk()
        ->assertJsonPath('data.0.is_apto', true);

    // 5. Conselheiro devolve formulário -> perde status Apto / is_approved volta para false
    $this->postJson("/api/v1/subscriptions/{$sub->id}/return-form", [
        'return_instructions' => 'Detalhe melhor sobre alergias.',
        'returned_fields' => [$this->question->id],
    ])->assertNoContent();

    expect($cpr->fresh()->is_approved)->toBeFalsy();
    $this->getJson("/api/v1/reviews?activity_id={$activity->id}")
        ->assertOk()
        ->assertJsonPath('data.0.is_form_returned', true)
        ->assertJsonPath('data.0.is_apto', false);

    // 6. Campista reenvia formulário corrigido -> volta a ser Apto/aprovado sem duplicar notificação
    Sanctum::actingAs($camper);
    $this->postJson('/api/v1/answers', [
        'pre_registration_id' => $sub->id,
        'answers' => [
            ['question_id' => $this->question->id, 'answer' => 'Nenhuma alergia alimentar ou medicamentosa'],
        ],
    ])->assertOk();

    expect($cpr->fresh()->is_approved)->toBeTruthy();
    expect(
        InboxMessage::where('user_id', $camper->id)
            ->where('title', 'Inscrição Aprovada!')
            ->count()
    )->toBe(1);
});

test('rotas manuais de aprovacao e rejeicao de revisao foram removidas', function () {
    $counselor = aaCreateUser(['is_counselor' => true]);
    Sanctum::actingAs($counselor);

    $this->postJson('/api/v1/reviews/1/approve')->assertStatus(404);
    $this->postJson('/api/v1/reviews/1/reject')->assertStatus(404);
});
