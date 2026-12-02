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
use App\Services\CoupleCancellationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
    $this->seniorCategory = Category::create([
        'name' => 'Acampamento Sênior',
        'type' => 'Acampamento',
    ]);
});

function ccCreateUser(array $overrides = []): User
{
    static $seq = 500;
    $seq++;

    return User::create(array_merge([
        'cpf' => str_pad((string) (20000000000 + $seq), 11, '0', STR_PAD_LEFT),
        'name' => "Casal Teste {$seq}",
        'birthday' => '1990-05-10',
        'sex' => 'M',
        'phone' => '66999990000',
        'email' => "casal{$seq}@example.test",
        'password' => 'senha1234',
        'is_admin' => false,
        'is_counselor' => false,
        'marital_status_id' => MaritalStatus::where('title', 'like', 'Casado%')->value('id') ?? MaritalStatus::first()->id,
    ], $overrides));
}

function ccCreateSeniorCamping(Category $category, array $campingOverrides = []): Activity
{
    $camping = Camping::create(array_merge([
        'notice' => null,
        'term' => null,
        'image' => '',
        'minimal_age' => 25,
        'maximal_age' => 60,
        'camper_fee' => 150.00,
        'servant_fee' => 80.00,
        'planned_man_vacancies' => 5,
        'planned_woman_vacancies' => 5,
        'planned_couple_vacancies' => 2,
        'raffle_man_vacancies' => 5,
        'raffle_woman_vacancies' => 5,
        'raffle_couple_vacancies' => 2,
        'raffle_total_vacancies' => 14,
        'raffle_camper_subscription_start_date' => now()->subDays(5),
        'raffle_camper_subscription_end_date' => now()->addDays(5),
        'raffle_camper_date' => now()->addDays(6),
        'raffle_servant_subscription_start_date' => now()->subDays(5),
        'raffle_servant_subscription_end_date' => now()->addDays(5),
        'raffle_servant_date' => now()->addDays(6),
        'camper_registration_start_date' => now()->addDays(7),
        'camper_registration_end_date' => now()->addDays(10),
        'camper_payment_link' => null,
        'camper_payment_date' => now()->addDays(12),
        'servant_registration_start_date' => now()->addDays(7),
        'servant_registration_end_date' => now()->addDays(10),
        'servant_payment_link' => null,
        'servant_payment_date' => now()->addDays(12),
    ], $campingOverrides));

    return Activity::create([
        'name' => 'Acampamento Sênior Teste',
        'image' => '',
        'place' => 'Chácara São Miguel',
        'year' => (int) now()->year,
        'start_date' => now()->addDays(30),
        'duration_days' => 4,
        'total_vacancies' => 14,
        'category_id' => $category->id,
        'activitable_type' => Camping::class,
        'activitable_id' => $camping->id,
    ]);
}

function ccCreateCoupleSubscriptions(Activity $activity, User $husband, User $wife): array
{
    $cprH = CampingPreRegistration::create(['spouse_id' => $wife->id, 'is_quitter' => false]);
    $cprW = CampingPreRegistration::create(['spouse_id' => $husband->id, 'is_quitter' => false]);

    $subH = PreRegistration::create([
        'subscription_type' => 'Campista',
        'is_fee_paid' => false,
        'user_id' => $husband->id,
        'activity_id' => $activity->id,
        'camping_pre_registration_id' => $cprH->id,
    ]);

    $subW = PreRegistration::create([
        'subscription_type' => 'Campista',
        'is_fee_paid' => false,
        'user_id' => $wife->id,
        'activity_id' => $activity->id,
        'camping_pre_registration_id' => $cprW->id,
    ]);

    return [$subH, $subW];
}

test('cancelamento de campista em casal envia notificacao ao conjuge e confirmar SIM muda para categoria masculina mesmo sendo casado', function () {
    $admin = ccCreateUser(['is_admin' => true]);
    $husband = ccCreateUser(['sex' => 'M', 'marital_status_id' => $this->casado->id, 'name' => 'João Marido']);
    $wife = ccCreateUser(['sex' => 'F', 'marital_status_id' => $this->casado->id, 'name' => 'Maria Esposa']);
    $activity = ccCreateSeniorCamping($this->seniorCategory);
    [$subH, $subW] = ccCreateCoupleSubscriptions($activity, $husband, $wife);

    // Esposa cancela a inscrição em casal
    Sanctum::actingAs($wife);
    $this->deleteJson("/api/v1/subscriptions/{$subW->id}")->assertNoContent();

    expect(PreRegistration::find($subW->id))->toBeNull();

    // Marido recebe notificação interativa no inbox
    $msg = InboxMessage::where('user_id', $husband->id)
        ->where('action_type', CoupleCancellationService::ACTION_TYPE)
        ->where('action_id', $subH->id)
        ->first();

    expect($msg)->not->toBeNull();
    expect($msg->content)->toContain('Maria Esposa')
        ->toContain('Masculina');

    // Marido clica em "Sim, continuar inscrito"
    Sanctum::actingAs($husband);
    $this->postJson("/api/v1/subscriptions/{$subH->id}/couple-cancellation/keep")
        ->assertOk()
        ->assertJsonPath('vacancy_category', 'Masculina')
        ->assertJsonPath('data.spouse_id', null)
        ->assertJsonPath('data.vacancy_category', 'Masculina');

    // Ação removida do inbox e categoria alterada para Masculina
    expect($msg->fresh()->action_type)->toBeNull();
    expect($subH->campingPreRegistration->fresh()->spouse_id)->toBeNull();

    // Não permite responder duas vezes
    $this->postJson("/api/v1/subscriptions/{$subH->id}/couple-cancellation/keep")
        ->assertStatus(400);

    // Admin filtra por vaga masculina e vê o marido (e NÃO em casal)
    Sanctum::actingAs($admin);
    $this->getJson("/api/v1/subscriptions?activity_id={$activity->id}&vacancy_type=masculina")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.user_id', $husband->id);

    $this->getJson("/api/v1/subscriptions?activity_id={$activity->id}&vacancy_type=casal")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // No sorteio, marido entra em "male" (e NÃO em "couple"), mesmo com marital_status = Casado
    $activity->activitable->update(['raffle_camper_date' => now()->subDay()]);
    $this->postJson("/api/v1/raffles/{$activity->id}/campers")
        ->assertOk()
        ->assertJsonPath('data.male.selected', 1)
        ->assertJsonPath('data.couple.selected', 0);
});

test('conjuge que confirma SIM sendo mulher muda para categoria feminina', function () {
    $husband = ccCreateUser(['sex' => 'M', 'marital_status_id' => $this->casado->id, 'name' => 'Carlos Marido']);
    $wife = ccCreateUser(['sex' => 'F', 'marital_status_id' => $this->casado->id, 'name' => 'Ana Esposa']);
    $activity = ccCreateSeniorCamping($this->seniorCategory);
    [$subH, $subW] = ccCreateCoupleSubscriptions($activity, $husband, $wife);

    Sanctum::actingAs($husband);
    $this->deleteJson("/api/v1/subscriptions/{$subH->id}")->assertNoContent();

    Sanctum::actingAs($wife);
    $this->postJson("/api/v1/subscriptions/{$subW->id}/couple-cancellation/keep")
        ->assertOk()
        ->assertJsonPath('vacancy_category', 'Feminina')
        ->assertJsonPath('data.spouse_id', null)
        ->assertJsonPath('data.vacancy_category', 'Feminina');
});

test('conjuge que responde NAO na notificacao tem sua inscricao cancelada', function () {
    $husband = ccCreateUser(['sex' => 'M', 'marital_status_id' => $this->casado->id]);
    $wife = ccCreateUser(['sex' => 'F', 'marital_status_id' => $this->casado->id]);
    $activity = ccCreateSeniorCamping($this->seniorCategory);
    [$subH, $subW] = ccCreateCoupleSubscriptions($activity, $husband, $wife);

    Sanctum::actingAs($husband);
    $this->deleteJson("/api/v1/subscriptions/{$subH->id}")->assertNoContent();

    // Terceiro não pode responder pela esposa
    $intruder = ccCreateUser(['sex' => 'M']);
    Sanctum::actingAs($intruder);
    $this->postJson("/api/v1/subscriptions/{$subW->id}/couple-cancellation/cancel")
        ->assertStatus(403);

    // Esposa escolhe "Não, cancelar inscrição"
    Sanctum::actingAs($wife);
    $this->postJson("/api/v1/subscriptions/{$subW->id}/couple-cancellation/cancel")
        ->assertOk();

    expect(PreRegistration::find($subW->id))->toBeNull();
    expect(InboxMessage::where('action_type', CoupleCancellationService::ACTION_TYPE)->count())->toBe(0);
    // Nenhuma notificação de volta para o marido que já cancelou
    expect(InboxMessage::where('user_id', $husband->id)->where('action_type', CoupleCancellationService::ACTION_TYPE)->count())->toBe(0);
});

test('se conjuge nao responder ate a data fim da inscricao muda automaticamente para categoria do genero', function () {
    $husband = ccCreateUser(['sex' => 'M', 'marital_status_id' => $this->casado->id]);
    $wife = ccCreateUser(['sex' => 'F', 'marital_status_id' => $this->casado->id]);
    $activity = ccCreateSeniorCamping($this->seniorCategory);
    [$subH, $subW] = ccCreateCoupleSubscriptions($activity, $husband, $wife);

    Sanctum::actingAs($husband);
    $this->deleteJson("/api/v1/subscriptions/{$subH->id}")->assertNoContent();

    // Ainda dentro do prazo: esposa continua com ação pendente e spouse_id preenchido
    expect($subW->campingPreRegistration->fresh()->spouse_id)->toBe($husband->id);
    expect(InboxMessage::where('user_id', $wife->id)->where('action_type', CoupleCancellationService::ACTION_TYPE)->count())->toBe(1);

    // Simula passagem da data fim da inscrição (raffle_camper_subscription_end_date no passado)
    $activity->activitable->update([
        'raffle_camper_subscription_end_date' => now()->subDay(),
    ]);

    // Ao consultar inbox ou inscrições após o prazo, converte automaticamente para Feminina
    Sanctum::actingAs($wife);
    $this->getJson('/api/v1/inbox-messages')->assertOk();

    expect($subW->campingPreRegistration->fresh()->spouse_id)->toBeNull();
    expect(InboxMessage::where('user_id', $wife->id)->where('action_type', CoupleCancellationService::ACTION_TYPE)->count())->toBe(0);
    expect(
        InboxMessage::where('user_id', $wife->id)
            ->where('title', 'Categoria de Inscrição Atualizada Automaticamente')
            ->exists()
    )->toBeTrue();

    $this->getJson('/api/v1/subscriptions')
        ->assertOk()
        ->assertJsonPath('data.0.vacancy_category', 'Feminina')
        ->assertJsonPath('data.0.spouse_id', null);
});

test('comando artisan resolve notificacoes expiradas automaticamente', function () {
    $husband = ccCreateUser(['sex' => 'M', 'marital_status_id' => $this->casado->id]);
    $wife = ccCreateUser(['sex' => 'F', 'marital_status_id' => $this->casado->id]);
    $activity = ccCreateSeniorCamping($this->seniorCategory);
    [$subH, $subW] = ccCreateCoupleSubscriptions($activity, $husband, $wife);

    Sanctum::actingAs($wife);
    $this->deleteJson("/api/v1/subscriptions/{$subW->id}")->assertNoContent();

    $activity->activitable->update([
        'raffle_camper_subscription_end_date' => now()->subDays(2),
    ]);

    $this->artisan('subscriptions:resolve-couple-cancellations')
        ->expectsOutputToContain('Inscrições atualizadas automaticamente: 1')
        ->assertSuccessful();

    expect($subH->campingPreRegistration->fresh()->spouse_id)->toBeNull();
    expect(InboxMessage::where('action_type', CoupleCancellationService::ACTION_TYPE)->count())->toBe(0);
});

test('sorteio converte pendencia nao respondida antes de sortear e coloca conjuge no pool do proprio genero', function () {
    $admin = ccCreateUser(['is_admin' => true]);
    $husband = ccCreateUser(['sex' => 'M', 'marital_status_id' => $this->casado->id]);
    $wife = ccCreateUser(['sex' => 'F', 'marital_status_id' => $this->casado->id]);
    $activity = ccCreateSeniorCamping($this->seniorCategory, [
        'planned_man_vacancies' => 0,
        'planned_woman_vacancies' => 1,
        'planned_couple_vacancies' => 0,
    ]);
    [$subH, $subW] = ccCreateCoupleSubscriptions($activity, $husband, $wife);

    Sanctum::actingAs($husband);
    $this->deleteJson("/api/v1/subscriptions/{$subH->id}")->assertNoContent();

    // Chega a data do sorteio sem a esposa ter respondido
    $activity->activitable->update(['raffle_camper_date' => now()->subHour()]);

    Sanctum::actingAs($admin);
    $this->postJson("/api/v1/raffles/{$activity->id}/campers")
        ->assertOk()
        ->assertJsonPath('data.female.selected', 1)
        ->assertJsonPath('data.couple.selected', 0);

    expect($subW->campingPreRegistration->fresh()->spouse_id)->toBeNull();
    expect($subW->campingPreRegistration->fresh()->selection_method_id)->not->toBeNull();
});
