<?php

use App\Models\Activity;
use App\Models\Camping;
use App\Models\CampingPreRegistration;
use App\Models\Category;
use App\Models\InboxMessage;
use App\Models\MaritalStatus;
use App\Models\PreRegistration;
use App\Models\SelectionMethod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->solteiro = MaritalStatus::create(['title' => 'Solteiro(a)']);
    $this->casado = MaritalStatus::create(['title' => 'Casado(a)']);
    $this->raffleMethod = SelectionMethod::create([
        'method' => 'Sorteio',
        'description' => 'Seleção por sorteio',
        'type' => 'Acampamento',
    ]);
    $this->category = Category::create([
        'name' => 'Acampamento Juvenil',
        'type' => 'Acampamento',
    ]);
});

function createTestUser(array $overrides = []): User
{
    static $seq = 100;
    $seq++;

    return User::create(array_merge([
        'cpf' => str_pad((string) (10000000000 + $seq), 11, '0', STR_PAD_LEFT),
        'name' => "Usuario Teste {$seq}",
        'birthday' => '2000-05-10',
        'sex' => 'M',
        'phone' => '66999990000',
        'email' => "user{$seq}@example.test",
        'password' => 'senha1234',
        'is_admin' => false,
        'is_counselor' => false,
        'marital_status_id' => MaritalStatus::first()->id,
    ], $overrides));
}

function createTestCampingActivity(Category $category): Activity
{
    $camping = Camping::create([
        'notice' => 'https://example.test/edital',
        'term' => 'https://example.test/termo',
        'image' => '',
        'minimal_age' => 18,
        'maximal_age' => 24,
        'camper_fee' => 150.00,
        'servant_fee' => 80.00,
        'planned_man_vacancies' => 10,
        'planned_woman_vacancies' => 10,
        'planned_couple_vacancies' => 0,
        'raffle_man_vacancies' => 10,
        'raffle_woman_vacancies' => 10,
        'raffle_couple_vacancies' => 0,
        'raffle_total_vacancies' => 20,
        'raffle_camper_subscription_start_date' => now()->subDays(10),
        'raffle_camper_subscription_end_date' => now()->addDays(10),
        'raffle_camper_date' => now()->subDay(),
        'raffle_servant_subscription_start_date' => now()->subDays(10),
        'raffle_servant_subscription_end_date' => now()->addDays(10),
        'raffle_servant_date' => now()->subDay(),
        'camper_registration_start_date' => now()->subDays(10),
        'camper_registration_end_date' => now()->addDays(10),
        'camper_payment_link' => 'https://pagar.test/campista',
        'camper_payment_date' => now()->addDays(15),
        'servant_registration_start_date' => now()->subDays(10),
        'servant_registration_end_date' => now()->addDays(10),
        'servant_payment_link' => 'https://pagar.test/servo',
        'servant_payment_date' => now()->addDays(15),
    ]);

    return Activity::create([
        'name' => 'Acampamento Juvenil Teste',
        'image' => '',
        'place' => 'Chácara São Miguel',
        'year' => (int) now()->year,
        'start_date' => now()->addDays(30),
        'duration_days' => 4,
        'total_vacancies' => 20,
        'category_id' => $category->id,
        'activitable_type' => Camping::class,
        'activitable_id' => $camping->id,
    ]);
}

test('cadastro publico bloqueia escalacao de privilegio e aplica regra SN no complemento', function () {
    $response = $this->postJson('/api/v1/register', [
        'cpf' => '12345678901',
        'name' => 'Novo Participante',
        'birthday' => '2001-01-15',
        'sex' => 'M',
        'phone' => '66999998888',
        'email' => 'novo@example.test',
        'password' => 'senha1234',
        'is_admin' => true,
        'is_counselor' => true,
        'marital_status_id' => $this->solteiro->id,
        'address' => [
            'cep' => '78850-000',
            'street' => 'Av. Mato Grosso',
            'number' => '',
            'complement' => 'Apto 204',
            'neighborhood' => 'Centro',
            'city' => 'Primavera do Leste',
        ],
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('data.is_admin', false)
        ->assertJsonPath('data.is_counselor', false)
        ->assertJsonPath('data.address.number', null)
        ->assertJsonPath('data.address.complement', 'SN, Apto 204');

    // Rota pública duplicada POST /api/v1/users foi removida
    $this->postJson('/api/v1/users', [])->assertStatus(405);
});

test('matriz de permissoes protege rotas de usuario comum, conselheiro e admin', function () {
    $regular = createTestUser();
    $other = createTestUser();
    $counselor = createTestUser(['is_counselor' => true]);
    $admin = createTestUser(['is_admin' => true]);
    $activity = createTestCampingActivity($this->category);

    // Usuário comum bloqueado em rotas administrativas e de outros usuários
    Sanctum::actingAs($regular);
    $this->getJson('/api/v1/users')->assertStatus(403);
    $this->getJson('/api/v1/raffles')->assertStatus(403);
    $this->getJson('/api/v1/reviews?activity_id=' . $activity->id)->assertStatus(403);
    $this->putJson("/api/v1/users/{$other->id}", ['name' => 'Hack'])->assertStatus(403);
    $this->putJson("/api/v1/users/{$regular->id}", ['is_admin' => true])->assertStatus(403);
    $this->postJson("/api/v1/raffles/{$activity->id}/campers")->assertStatus(403);

    // Conselheiro acessa revisão, usuários, sorteios (leitura), mas não edita cargos nem sorteia nem exclui atividades
    Sanctum::actingAs($counselor);
    $this->getJson('/api/v1/users')->assertStatus(200);
    $this->getJson("/api/v1/users/{$other->id}")->assertStatus(200);
    $this->getJson('/api/v1/selection-methods')->assertStatus(200);
    $this->getJson('/api/v1/raffles')->assertStatus(200);
    $this->getJson('/api/v1/reviews?activity_id=' . $activity->id)->assertStatus(200);

    $this->putJson("/api/v1/users/{$other->id}", ['is_admin' => true])->assertStatus(403);
    $this->postJson("/api/v1/raffles/{$activity->id}/campers")->assertStatus(403);
    $this->deleteJson("/api/v1/activities/{$activity->id}")->assertStatus(403);

    // Admin tem acesso total, incluindo exclusão e restauração de atividades
    Sanctum::actingAs($admin);
    $this->deleteJson("/api/v1/activities/{$activity->id}")->assertStatus(204);
    expect(Activity::withTrashed()->find($activity->id)->trashed())->toBeTrue();

    $this->postJson("/api/v1/activities/{$activity->id}/restore")->assertStatus(200);
    expect(Activity::find($activity->id))->not->toBeNull();
});

test('alteracao de senha valida senha atual e atualiza hash', function () {
    $user = createTestUser(['password' => 'antiga123']);
    Sanctum::actingAs($user);

    $this->putJson("/api/v1/users/{$user->id}/password", [
        'current_password' => 'errada123',
        'password' => 'nova12345',
        'password_confirmation' => 'nova12345',
    ])->assertStatus(422);

    $this->putJson("/api/v1/users/{$user->id}/password", [
        'current_password' => 'antiga123',
        'password' => 'nova12345',
        'password_confirmation' => 'nova12345',
    ])->assertStatus(200);

    expect(Hash::check('nova12345', $user->fresh()->password))->toBeTrue();
});

test('upload de foto de perfil e de inscricao atualiza foto e libera formulario', function () {
    Storage::fake('public');

    $user = createTestUser();
    $activity = createTestCampingActivity($this->category);

    $campingSub = CampingPreRegistration::create([
        'selection_method_id' => $this->raffleMethod->id,
        'is_quitter' => false,
        'has_taken_new_photo' => false,
    ]);

    $sub = PreRegistration::create([
        'subscription_type' => 'Campista',
        'is_fee_paid' => true,
        'user_id' => $user->id,
        'activity_id' => $activity->id,
        'camping_pre_registration_id' => $campingSub->id,
    ]);

    Sanctum::actingAs($user);

    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

    // Upload foto de perfil
    $this->postJson("/api/v1/users/{$user->id}/photo", [
        'photo' => UploadedFile::fake()->createWithContent('perfil.png', $pngBytes),
    ])->assertStatus(200);

    expect($user->fresh()->photo)->toStartWith('storage/photos/');

    // Upload foto obrigatória da inscrição
    $this->postJson("/api/v1/subscriptions/{$sub->id}/photo", [
        'photo' => UploadedFile::fake()->createWithContent('acampamento.png', $pngBytes),
    ])->assertStatus(200)
        ->assertJsonPath('data.has_taken_new_photo', true);

    expect(InboxMessage::where('user_id', $user->id)
        ->where('title', 'Formulário de Inscrição Disponível')
        ->exists())->toBeTrue();
});

test('desistencia de campista selecionado convoca automaticamente proximo remanescente compativel', function () {
    $selectedUser = createTestUser(['sex' => 'M']);
    $substituteUser = createTestUser(['sex' => 'M']);
    $activity = createTestCampingActivity($this->category);

    $selectedCampingSub = CampingPreRegistration::create([
        'selection_method_id' => $this->raffleMethod->id,
        'substitute_position' => null,
        'is_quitter' => false,
    ]);
    $selectedSub = PreRegistration::create([
        'subscription_type' => 'Campista',
        'is_fee_paid' => true,
        'user_id' => $selectedUser->id,
        'activity_id' => $activity->id,
        'camping_pre_registration_id' => $selectedCampingSub->id,
    ]);

    $subCampingSub = CampingPreRegistration::create([
        'selection_method_id' => null,
        'substitute_position' => 1,
        'is_quitter' => false,
    ]);
    PreRegistration::create([
        'subscription_type' => 'Campista',
        'is_fee_paid' => true,
        'user_id' => $substituteUser->id,
        'activity_id' => $activity->id,
        'camping_pre_registration_id' => $subCampingSub->id,
    ]);

    Sanctum::actingAs($selectedUser);

    // Não permite DELETE direto após sorteado
    $this->deleteJson("/api/v1/subscriptions/{$selectedSub->id}")->assertStatus(422);

    // Usuário comum não pode alterar paid_the_fee/was_selected via PATCH
    $this->patchJson("/api/v1/subscriptions/{$selectedSub->id}", [
        'was_selected' => true,
    ])->assertStatus(403);

    // Usuário marca desistência -> próximo remanescente é convocado automaticamente
    $this->patchJson("/api/v1/subscriptions/{$selectedSub->id}", [
        'is_quitter' => true,
    ])->assertStatus(200)
        ->assertJsonPath('data.is_quitter', true);

    $subCampingSub->refresh();
    expect($subCampingSub->selection_method_id)->toBe(1);
    expect($subCampingSub->substitute_position)->toBeNull();
    expect(InboxMessage::where('user_id', $substituteUser->id)
        ->where('title', 'Você foi convocado (Remanescente)!')
        ->exists())->toBeTrue();
});

test('edicao de perfil limpa prefixo SN ao informar numero e valida CPF unico para admin', function () {
    $user = createTestUser();
    $other = createTestUser();
    $admin = createTestUser(['is_admin' => true]);

    Sanctum::actingAs($user);

    // Salva sem número -> gera "SN, Apto 12"
    $this->putJson("/api/v1/users/{$user->id}", [
        'address' => [
            'cep' => '78850-000',
            'street' => 'Rua A',
            'number' => '',
            'complement' => 'Apto 12',
            'neighborhood' => 'Centro',
            'city' => 'Primavera do Leste',
        ],
    ])->assertStatus(200)
        ->assertJsonPath('data.address.number', null)
        ->assertJsonPath('data.address.complement', 'SN, Apto 12');

    // Informa número depois -> limpa prefixo "SN, " automaticamente
    $this->putJson("/api/v1/users/{$user->id}", [
        'address' => [
            'cep' => '78850-000',
            'street' => 'Rua A',
            'number' => '415',
            'complement' => 'SN, Apto 12',
            'neighborhood' => 'Centro',
            'city' => 'Primavera do Leste',
        ],
    ])->assertStatus(200)
        ->assertJsonPath('data.address.number', '415')
        ->assertJsonPath('data.address.complement', 'Apto 12');

    // Admin tentando duplicar CPF recebe 422 limpo em vez de erro SQL
    Sanctum::actingAs($admin);
    $this->putJson("/api/v1/users/{$user->id}", [
        'cpf' => $other->cpf,
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['cpf']);
});

test('sorteio de casais sorteia pares vinculados juntos e rejeicao na revisao convoca remanescente', function () {
    $admin = createTestUser(['is_admin' => true]);
    $counselor = createTestUser(['is_counselor' => true]);
    $activity = createTestCampingActivity($this->category);
    $activity->activitable->update([
        'planned_man_vacancies' => 0,
        'planned_woman_vacancies' => 0,
        'planned_couple_vacancies' => 1,
        'raffle_total_vacancies' => 2,
    ]);

    // Casal 1
    $h1 = createTestUser(['sex' => 'M', 'marital_status_id' => $this->casado->id]);
    $w1 = createTestUser(['sex' => 'F', 'marital_status_id' => $this->casado->id]);
    // Casal 2
    $h2 = createTestUser(['sex' => 'M', 'marital_status_id' => $this->casado->id]);
    $w2 = createTestUser(['sex' => 'F', 'marital_status_id' => $this->casado->id]);

    $pair1A = CampingPreRegistration::create(['spouse_id' => $w1->id, 'is_quitter' => false]);
    $pair1B = CampingPreRegistration::create(['spouse_id' => $h1->id, 'is_quitter' => false]);
    $sub1A = PreRegistration::create([
        'subscription_type' => 'Campista', 'is_fee_paid' => false,
        'user_id' => $h1->id, 'activity_id' => $activity->id, 'camping_pre_registration_id' => $pair1A->id,
    ]);
    $sub1B = PreRegistration::create([
        'subscription_type' => 'Campista', 'is_fee_paid' => false,
        'user_id' => $w1->id, 'activity_id' => $activity->id, 'camping_pre_registration_id' => $pair1B->id,
    ]);

    $pair2A = CampingPreRegistration::create(['spouse_id' => $w2->id, 'is_quitter' => false]);
    $pair2B = CampingPreRegistration::create(['spouse_id' => $h2->id, 'is_quitter' => false]);
    $sub2A = PreRegistration::create([
        'subscription_type' => 'Campista', 'is_fee_paid' => false,
        'user_id' => $h2->id, 'activity_id' => $activity->id, 'camping_pre_registration_id' => $pair2A->id,
    ]);
    $sub2B = PreRegistration::create([
        'subscription_type' => 'Campista', 'is_fee_paid' => false,
        'user_id' => $w2->id, 'activity_id' => $activity->id, 'camping_pre_registration_id' => $pair2B->id,
    ]);

    Sanctum::actingAs($admin);
    $this->postJson("/api/v1/raffles/{$activity->id}/campers")
        ->assertStatus(200)
        ->assertJsonPath('data.couple.selected', 2)
        ->assertJsonPath('data.couple.substitutes', 2);

    // Não permite sortear novamente
    $this->postJson("/api/v1/raffles/{$activity->id}/campers")->assertStatus(422);

    $pair1A->refresh();
    $pair1B->refresh();
    $pair2A->refresh();
    $pair2B->refresh();

    // Cada casal foi mantido indivisível (ambos sorteados ou ambos remanescentes)
    expect($pair1A->selection_method_id)->toBe($pair1B->selection_method_id);
    expect($pair2A->selection_method_id)->toBe($pair2B->selection_method_id);
    expect($pair1A->selection_method_id !== null)->not->toBe($pair2A->selection_method_id !== null);

    // Rejeitar o casal sorteado na revisão deve convocar automaticamente o casal remanescente
    $selectedSub = $pair1A->selection_method_id !== null ? $sub1A : $sub2A;
    $waitingPairA = $pair1A->selection_method_id !== null ? $pair2A : $pair1A;
    $waitingPairB = $pair1A->selection_method_id !== null ? $pair2B : $pair1B;

    Sanctum::actingAs($counselor);
    $this->postJson("/api/v1/reviews/{$selectedSub->id}/reject")->assertStatus(200);

    $waitingPairA->refresh();
    $waitingPairB->refresh();
    expect($waitingPairA->selection_method_id)->toBe($this->raffleMethod->id);
    expect($waitingPairB->selection_method_id)->toBe($this->raffleMethod->id);
    expect($waitingPairA->substitute_position)->toBeNull();
    expect($waitingPairB->substitute_position)->toBeNull();
});

test('bloqueia inscricao em atividade encerrada e revalida idade no aceite de convite de casal', function () {
    $pastActivity = createTestCampingActivity($this->category);
    $pastActivity->update([
        'start_date' => now()->subDays(20),
        'duration_days' => 4,
    ]);

    $user = createTestUser(['birthday' => '2002-01-10', 'sex' => 'M']);
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/subscriptions', [
        'subscription_type' => 'Campista',
        'activity_id' => $pastActivity->id,
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['activity_id']);

    // Convite de casal onde um cônjuge está fora da faixa etária (18..24) deve falhar no aceite
    $openActivity = createTestCampingActivity($this->category);
    $olderSpouse = createTestUser(['birthday' => '1980-03-10', 'sex' => 'F']);

    $invRes = $this->postJson('/api/v1/couple-invitations', [
        'activity_id' => $openActivity->id,
        'spouse_cpf' => $olderSpouse->cpf,
    ])->assertStatus(201);

    $invitationId = $invRes->json('data.id');

    Sanctum::actingAs($olderSpouse);
    $this->postJson("/api/v1/couple-invitations/{$invitationId}/accept")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['activity_id']);
});
