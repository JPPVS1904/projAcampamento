<?php

use App\Models\Activity;
use App\Models\Answer;
use App\Models\Camping;
use App\Models\CampingPreRegistration;
use App\Models\Category;
use App\Models\CoupleInvitation;
use App\Models\Event;
use App\Models\MaritalStatus;
use App\Models\Option;
use App\Models\PreRegistration;
use App\Models\Question;
use App\Models\Section;
use App\Models\Sector;
use App\Models\SelectionMethod;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->solteiro = MaritalStatus::create(['title' => 'Solteiro']);
    $this->casado = MaritalStatus::create(['title' => 'Casado']);

    $this->raffleMethod = SelectionMethod::create([
        'method' => 'Sorteio',
        'description' => 'Selecionado por meio de sorteio',
        'type' => 'Acampamento',
    ]);
    $this->indicationMethod = SelectionMethod::create([
        'method' => 'Indicação',
        'description' => 'Indicado por um conselheiro',
        'type' => 'Acampamento',
    ]);
    $this->remnantMethod = SelectionMethod::create([
        'method' => 'Sorteio de Remanescentes',
        'description' => 'Selecionado por meio de sorteio de vagas remanescentes',
        'type' => 'Acampamento',
    ]);
    $this->directEventMethod = SelectionMethod::create([
        'method' => 'Inscrição Direta',
        'description' => 'Participação confirmada por inscrição direta em evento',
        'type' => 'Evento',
    ]);

    $this->makeUser = function (array $overrides = []): User {
        static $counter = 500;
        $counter++;

        return User::create(array_merge([
            'cpf' => str_pad((string) (20000000000 + $counter), 11, '0', STR_PAD_LEFT),
            'name' => "Audit User {$counter}",
            'birthday' => '2000-05-10',
            'sex' => 'M',
            'phone' => '66999990000',
            'email' => "audit{$counter}@example.test",
            'password' => 'senha1234',
            'is_admin' => false,
            'is_counselor' => false,
            'marital_status_id' => $this->solteiro->id,
        ], $overrides));
    };

    $this->makeCamping = function (Category $category, array $campingOverrides = [], array $activityOverrides = []): Activity {
        $camping = Camping::create(array_merge([
            'notice' => 'https://example.test/edital',
            'term' => 'https://example.test/termo',
            'image' => '',
            'minimal_age' => 18,
            'maximal_age' => 24,
            'camper_fee' => 150.00,
            'servant_fee' => 80.00,
            'planned_man_vacancies' => 5,
            'planned_woman_vacancies' => 5,
            'planned_couple_vacancies' => 0,
            'raffle_man_vacancies' => 5,
            'raffle_woman_vacancies' => 5,
            'raffle_couple_vacancies' => 0,
            'raffle_total_vacancies' => 10,
            'raffle_camper_subscription_start_date' => now()->subDays(5),
            'raffle_camper_subscription_end_date' => now()->addDays(5),
            'raffle_camper_date' => now()->addDays(7),
            'raffle_servant_subscription_start_date' => now()->subDays(5),
            'raffle_servant_subscription_end_date' => now()->addDays(5),
            'raffle_servant_date' => now()->addDays(7),
            'camper_registration_start_date' => now()->addDays(7),
            'camper_registration_end_date' => now()->addDays(15),
            'camper_payment_link' => 'https://pagar.test/campista',
            'camper_payment_date' => now()->addDays(15),
            'servant_registration_start_date' => now()->addDays(7),
            'servant_registration_end_date' => now()->addDays(15),
            'servant_payment_link' => 'https://pagar.test/servo',
            'servant_payment_date' => now()->addDays(15),
        ], $campingOverrides));

        return Activity::create(array_merge([
            'name' => 'Acampamento Audit',
            'image' => '',
            'place' => 'Sítio São Miguel',
            'year' => (int) now()->year,
            'start_date' => now()->addDays(25),
            'duration_days' => 4,
            'total_vacancies' => 10,
            'category_id' => $category->id,
            'activitable_type' => Camping::class,
            'activitable_id' => $camping->id,
        ], $activityOverrides));
    };
});

test('normaliza CPF, bloqueia data de nascimento futura, ignora photo arbitraria e protege edicao de birthday e sex', function () {
    $addressPayload = [
        'cep' => '78850-000',
        'street' => 'Av. Mato Grosso',
        'number' => '100',
        'neighborhood' => 'Centro',
        'city' => 'Primavera do Leste',
    ];

    // Data futura deve falhar
    $this->postJson('/api/v1/register', [
        'cpf' => '123.456.789-01',
        'name' => 'Viajante do Tempo',
        'birthday' => now()->addDay()->format('Y-m-d'),
        'sex' => 'M',
        'phone' => '66999991111',
        'email' => 'futuro@example.test',
        'password' => 'senha1234',
        'marital_status_id' => $this->solteiro->id,
        'address' => $addressPayload,
    ])->assertStatus(422)->assertJsonValidationErrors(['birthday']);

    // Cadastro com CPF pontuado + tentativa de injeção de photo
    $reg = $this->postJson('/api/v1/register', [
        'cpf' => '123.456.789-01',
        'name' => 'João Audit',
        'birthday' => '1999-04-12',
        'sex' => 'M',
        'phone' => '66999991111',
        'email' => 'joao.audit@example.test',
        'password' => 'senha1234',
        'photo' => '../../.env',
        'marital_status_id' => $this->solteiro->id,
        'address' => $addressPayload,
    ])->assertStatus(201)
        ->assertJsonPath('data.cpf', '12345678901')
        ->assertJsonPath('data.photo', null);

    $userId = $reg->json('data.id');

    // Tentativa de duplicar o mesmo CPF sem pontuação deve falhar
    $this->postJson('/api/v1/register', [
        'cpf' => '12345678901',
        'name' => 'Clone CPF',
        'birthday' => '1999-04-12',
        'sex' => 'M',
        'phone' => '66999992222',
        'email' => 'clone@example.test',
        'password' => 'senha1234',
        'marital_status_id' => $this->solteiro->id,
        'address' => $addressPayload,
    ])->assertStatus(422)->assertJsonValidationErrors(['cpf']);

    // Login com CPF formatado funciona normalmente
    $login = $this->postJson('/api/v1/login', [
        'cpf' => '123.456.789-01',
        'password' => 'senha1234',
    ])->assertStatus(200)
        ->assertJsonPath('data.cpf', '12345678901');

    // Usuário comum não consegue alterar birthday nem sex no próprio perfil
    $user = User::findOrFail($userId);
    Sanctum::actingAs($user);

    $this->putJson("/api/v1/users/{$user->id}", [
        'name' => 'João Atualizado',
        'birthday' => '2012-01-01',
        'sex' => 'F',
    ])->assertStatus(200)
        ->assertJsonPath('data.name', 'João Atualizado')
        ->assertJsonPath('data.sex', 'M');

    expect($user->fresh()->birthday->format('Y-m-d'))->toBe('1999-04-12');

    // Admin não pode excluir a própria conta
    $admin = ($this->makeUser)(['is_admin' => true]);
    Sanctum::actingAs($admin);
    $this->deleteJson("/api/v1/users/{$admin->id}")->assertStatus(422);

    // Troca de senha revoga tokens anteriores de outros dispositivos
    app('auth')->forgetGuards();
    $oldToken = $user->createToken('old-device');
    $currentToken = $user->createToken('current-device');

    $this->withHeader('Authorization', 'Bearer ' . $currentToken->plainTextToken)
        ->putJson("/api/v1/users/{$user->id}/password", [
            'current_password' => 'senha1234',
            'password' => 'novaSenha99',
            'password_confirmation' => 'novaSenha99',
        ])->assertStatus(200);

    expect($user->tokens()->whereKey($oldToken->accessToken->id)->exists())->toBeFalse();
    expect($user->tokens()->whereKey($currentToken->accessToken->id)->exists())->toBeTrue();

    // Limpeza segura de foto sem path traversal
    Storage::fake('public');
    Storage::disk('public')->put('secret.txt', 'nao-apagar');
    $user->update(['photo' => 'storage/../../secret.txt']);
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

    Sanctum::actingAs($user);
    $this->postJson("/api/v1/users/{$user->id}/photo", [
        'photo' => UploadedFile::fake()->createWithContent('avatar.png', $pngBytes),
    ])->assertStatus(200);

    Storage::disk('public')->assertExists('secret.txt');
});

test('LGPD oculta CPF completo para conselheiro e mantem visivel para proprio titular e admin', function () {
    $target = ($this->makeUser)(['cpf' => '98765432109']);
    $counselor = ($this->makeUser)(['is_counselor' => true]);
    $admin = ($this->makeUser)(['is_admin' => true]);

    $category = Category::create(['name' => 'Acampamento Juvenil', 'type' => 'Acampamento']);
    $activity = ($this->makeCamping)($category);

    $cpr = CampingPreRegistration::create([
        'selection_method_id' => $this->raffleMethod->id,
        'is_quitter' => false,
        'has_taken_new_photo' => true,
    ]);
    PreRegistration::create([
        'subscription_type' => 'Campista',
        'is_fee_paid' => true,
        'user_id' => $target->id,
        'activity_id' => $activity->id,
        'camping_pre_registration_id' => $cpr->id,
    ]);

    // Conselheiro vê apenas masked_cpf em /users, /subscriptions e /reviews
    Sanctum::actingAs($counselor);
    $userRes = $this->getJson("/api/v1/users/{$target->id}")->assertStatus(200);
    expect($userRes->json('data'))->not->toHaveKey('cpf');
    expect($userRes->json('data.masked_cpf'))->toBe('987.###.###-09');

    $subRes = $this->getJson("/api/v1/subscriptions?activity_id={$activity->id}")->assertStatus(200);
    expect($subRes->json('data.0.user'))->not->toHaveKey('cpf');
    expect($subRes->json('data.0.user.masked_cpf'))->toBe('987.###.###-09');

    $revRes = $this->getJson("/api/v1/reviews?activity_id={$activity->id}")->assertStatus(200);
    expect($revRes->json('data.0.user'))->not->toHaveKey('cpf');

    // Próprio titular e Admin enxergam o CPF completo
    Sanctum::actingAs($target);
    $this->getJson("/api/v1/users/{$target->id}")
        ->assertStatus(200)
        ->assertJsonPath('data.cpf', '98765432109');

    Sanctum::actingAs($admin);
    $this->getJson("/api/v1/users/{$target->id}")
        ->assertStatus(200)
        ->assertJsonPath('data.cpf', '98765432109');
});

test('isola vagas de setores por acampamento sem sobrescrever categoria e permite sorteio apos indicacao manual', function () {
    $admin = ($this->makeUser)(['is_admin' => true]);
    $category = Category::create(['name' => 'Acampamento Juvenil', 'type' => 'Acampamento']);
    $s1 = Sector::create(['name' => 'Cozinha', 'place' => 'Interno']);
    $s2 = Sector::create(['name' => 'Secretaria', 'place' => 'Interno']);

    $category->sectors()->attach($s1->id, ['base_vacancies' => 8, 'raffle_vacancies' => 6]);
    $category->sectors()->attach($s2->id, ['base_vacancies' => 6, 'raffle_vacancies' => 4]);

    $campingA = ($this->makeCamping)($category, [
        'raffle_servant_subscription_start_date' => now()->subDays(10),
        'raffle_servant_subscription_end_date' => now()->subDay(),
        'raffle_servant_date' => now()->subHour(),
        'raffle_camper_subscription_start_date' => now()->subDays(10),
        'raffle_camper_subscription_end_date' => now()->subDay(),
        'raffle_camper_date' => now()->subHour(),
    ], ['name' => 'Juvenil A']);

    $campingB = ($this->makeCamping)($category, [], ['name' => 'Juvenil B']);

    Sanctum::actingAs($admin);

    // Atualiza vagas de setores somente do Juvenil A via PUT /api/v1/activities/{id}
    $this->putJson("/api/v1/activities/{$campingA->id}", [
        'sector_vacancies' => [
            ['sector_id' => $s1->id, 'base_vacancies' => 1, 'raffle_vacancies' => 1],
            ['sector_id' => $s2->id, 'base_vacancies' => 1, 'raffle_vacancies' => 1],
        ],
    ])->assertStatus(200);

    // Categoria padrão e Juvenil B continuam intactos (8/6 e 6/4)
    $bShow = $this->getJson("/api/v1/activities/{$campingB->id}")->assertStatus(200);
    $bSectorMap = collect($bShow->json('data.sector_vacancies'))->keyBy('id');
    expect($bSectorMap[$s1->id]['raffle_vacancies'])->toBe(6);
    expect($bSectorMap[$s2->id]['raffle_vacancies'])->toBe(4);

    $aShow = $this->getJson("/api/v1/activities/{$campingA->id}")->assertStatus(200);
    $aSectorMap = collect($aShow->json('data.sector_vacancies'))->keyBy('id');
    expect($aSectorMap[$s1->id]['raffle_vacancies'])->toBe(1);

    // Cria 1 servo indicado manualmente (Indicação) + 2 servos candidatos ao sorteio
    $coordUser = ($this->makeUser)();
    $coordCpr = CampingPreRegistration::create(['sector_id' => $s1->id, 'sector2_id' => $s2->id, 'is_quitter' => false]);
    $coordSub = PreRegistration::create([
        'subscription_type' => 'Servo',
        'is_fee_paid' => true,
        'user_id' => $coordUser->id,
        'activity_id' => $campingA->id,
        'camping_pre_registration_id' => $coordCpr->id,
    ]);

    // Seleção manual grava "Indicação" e não bloqueia o sorteio oficial
    $this->patchJson("/api/v1/subscriptions/{$coordSub->id}", [
        'was_selected' => true,
    ])->assertStatus(200);

    expect($coordCpr->fresh()->selection_method_id)->toBe($this->indicationMethod->id);

    foreach ([1, 2] as $idx) {
        $u = ($this->makeUser)();
        $cpr = CampingPreRegistration::create(['sector_id' => $s1->id, 'sector2_id' => $s2->id, 'is_quitter' => false]);
        PreRegistration::create([
            'subscription_type' => 'Servo',
            'is_fee_paid' => true,
            'user_id' => $u->id,
            'activity_id' => $campingA->id,
            'camping_pre_registration_id' => $cpr->id,
        ]);
    }

    // Sorteio usa as vagas isoladas do Juvenil A (1 vaga por setor -> 2 sorteados entre os 2 candidatos)
    $raffleRes = $this->postJson("/api/v1/raffles/{$campingA->id}/servants")->assertStatus(200);
    expect($raffleRes->json('data.total_selected'))->toBe(2);
    expect($raffleRes->json('data.sectors.0.subscribers'))->toBeGreaterThanOrEqual(2);
});

test('aplica janelas de inscricao, bloqueia individual em Casais e respeita venda e lotacao em Eventos', function () {
    $casaisCategory = Category::create(['name' => 'Acampamento Casais', 'type' => 'Acampamento']);
    $casaisActivity = ($this->makeCamping)($casaisCategory, [
        'minimal_age' => 0,
        'maximal_age' => 150,
        'planned_man_vacancies' => 0,
        'planned_woman_vacancies' => 0,
        'planned_couple_vacancies' => 5,
    ]);

    $marriedMan = ($this->makeUser)(['sex' => 'M', 'marital_status_id' => $this->casado->id]);
    Sanctum::actingAs($marriedMan);

    // Acampamento Casais bloqueia inscrição individual direta como Campista
    $this->postJson('/api/v1/subscriptions', [
        'subscription_type' => 'Campista',
        'activity_id' => $casaisActivity->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['subscription_type']);

    // Janela futura de inscrição bloqueia pré-inscrição antes da abertura
    $juvenilCategory = Category::create(['name' => 'Acampamento Juvenil', 'type' => 'Acampamento']);
    $notOpenCamping = ($this->makeCamping)($juvenilCategory, [
        'raffle_camper_subscription_start_date' => now()->addDays(2),
        'raffle_camper_subscription_end_date' => now()->addDays(6),
        'raffle_camper_date' => now()->addDays(8),
    ]);

    $youngUser = ($this->makeUser)(['birthday' => now()->subYears(20)->format('Y-m-d')]);
    Sanctum::actingAs($youngUser);

    $this->postJson('/api/v1/subscriptions', [
        'subscription_type' => 'Campista',
        'activity_id' => $notOpenCamping->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['activity_id']);

    // Evento: bloqueia antes de sale_start_date e bloqueia após esgotar total_vacancies
    $eventCategory = Category::create(['name' => 'Festa Comunitária', 'type' => 'Evento']);
    $futureSaleEvent = Event::create([
        'is_paid_festival' => true,
        'minimal_age' => 16,
        'ticket_price' => 40.00,
        'sale_start_date' => now()->addDays(3),
        'payment_link' => 'https://pagar.test/evento',
    ]);
    $futureSaleActivity = Activity::create([
        'name' => 'Noite do Pastel',
        'image' => '',
        'place' => 'Salão Paroquial',
        'year' => (int) now()->year,
        'start_date' => now()->addDays(15),
        'duration_days' => 1,
        'total_vacancies' => 1,
        'category_id' => $eventCategory->id,
        'activitable_type' => Event::class,
        'activitable_id' => $futureSaleEvent->id,
    ]);

    $this->postJson('/api/v1/subscriptions', [
        'subscription_type' => 'Participante',
        'activity_id' => $futureSaleActivity->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['activity_id']);

    // Abre vendas e preenche a única vaga
    $futureSaleEvent->update(['sale_start_date' => now()->subDay()]);
    $this->postJson('/api/v1/subscriptions', [
        'subscription_type' => 'Participante',
        'activity_id' => $futureSaleActivity->id,
    ])->assertStatus(201);

    // Segundo participante encontra vagas esgotadas
    $secondUser = ($this->makeUser)(['birthday' => now()->subYears(22)->format('Y-m-d')]);
    Sanctum::actingAs($secondUser);
    $this->postJson('/api/v1/subscriptions', [
        'subscription_type' => 'Participante',
        'activity_id' => $futureSaleActivity->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['activity_id']);
});

test('servo exige acampamento concluido na hierarquia e permite adulto servir em acampamento infantil', function () {
    $mirimCategory = Category::create(['name' => 'Acampamento Mirim', 'type' => 'Acampamento']);
    $seniorCategory = Category::create(['name' => 'Acampamento Sênior', 'type' => 'Acampamento']);

    $s1 = Sector::create(['name' => 'Animação', 'place' => 'Interno']);
    $s2 = Sector::create(['name' => 'Liturgia', 'place' => 'Interno']);
    $mirimCategory->sectors()->attach([$s1->id => ['base_vacancies' => 4, 'raffle_vacancies' => 4], $s2->id => ['base_vacancies' => 4, 'raffle_vacancies' => 4]]);

    $openMirim = ($this->makeCamping)($mirimCategory, [
        'minimal_age' => 10,
        'maximal_age' => 12,
    ], ['name' => 'Mirim Aberto']);

    $futureSenior = ($this->makeCamping)($seniorCategory, [
        'minimal_age' => 25,
        'maximal_age' => 60,
    ], ['name' => 'Sênior Futuro', 'start_date' => now()->addDays(20)]);

    $adult = ($this->makeUser)(['birthday' => now()->subYears(32)->format('Y-m-d')]);
    Sanctum::actingAs($adult);

    // Participação em acampamento que AINDA NÃO CONCLUIU não habilita como Servo
    $futureCpr = CampingPreRegistration::create([
        'selection_method_id' => $this->raffleMethod->id,
        'is_quitter' => false,
    ]);
    PreRegistration::create([
        'subscription_type' => 'Campista',
        'is_fee_paid' => true,
        'user_id' => $adult->id,
        'activity_id' => $futureSenior->id,
        'camping_pre_registration_id' => $futureCpr->id,
    ]);

    $this->postJson('/api/v1/subscriptions', [
        'subscription_type' => 'Servo',
        'activity_id' => $openMirim->id,
        'sector_id' => $s1->id,
        'sector2_id' => $s2->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['subscription_type']);

    // Concluindo um Acampamento Sênior passado, o adulto (32 anos) pode servir no Mirim (10-12 anos)!
    $pastSenior = ($this->makeCamping)($seniorCategory, [
        'minimal_age' => 25,
        'maximal_age' => 60,
    ], ['name' => 'Sênior Realizado', 'start_date' => now()->subDays(40), 'duration_days' => 4]);

    $pastCpr = CampingPreRegistration::create([
        'selection_method_id' => $this->raffleMethod->id,
        'is_quitter' => false,
    ]);
    PreRegistration::create([
        'subscription_type' => 'Campista',
        'is_fee_paid' => true,
        'user_id' => $adult->id,
        'activity_id' => $pastSenior->id,
        'camping_pre_registration_id' => $pastCpr->id,
    ]);

    // Como Campista no Mirim é bloqueado pela idade (32 > 12)
    $this->postJson('/api/v1/subscriptions', [
        'subscription_type' => 'Campista',
        'activity_id' => $openMirim->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['user_id']);

    // Setores duplicados são bloqueados
    $this->postJson('/api/v1/subscriptions', [
        'subscription_type' => 'Servo',
        'activity_id' => $openMirim->id,
        'sector_id' => $s1->id,
        'sector2_id' => $s1->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['sector_id']);

    // Como Servo com 2 setores distintos é aprovado sem restrição etária!
    $this->postJson('/api/v1/subscriptions', [
        'subscription_type' => 'Servo',
        'activity_id' => $openMirim->id,
        'sector_id' => $s1->id,
        'sector2_id' => $s2->id,
    ])->assertStatus(201);
});

test('questionario suporta pergunta condicional, preserva IDs de opcoes e bloqueia edicao de campos nao devolvidos', function () {
    $admin = ($this->makeUser)(['is_admin' => true]);
    $counselor = ($this->makeUser)(['is_counselor' => true]);
    $camper = ($this->makeUser)(['birthday' => now()->subYears(20)->format('Y-m-d')]);

    $category = Category::create(['name' => 'Acampamento Juvenil', 'type' => 'Acampamento']);
    $activity = ($this->makeCamping)($category, [
        'camper_registration_start_date' => now()->subDay(),
        'camper_registration_end_date' => now()->addDays(10),
    ]);

    $section = Section::create(['title' => 'Saúde e Expectativas', 'order' => 1]);

    $qParent = Question::create([
        'text' => 'Possui alergia?',
        'type' => 'Fechada (Única Escolha)',
        'order' => 1,
        'accept_generic_answer' => false,
        'section_id' => $section->id,
    ]);
    $optSim = Option::create(['question_id' => $qParent->id, 'text' => 'Sim']);
    $optNao = Option::create(['question_id' => $qParent->id, 'text' => 'Não']);

    $qChild = Question::create([
        'text' => 'Qual alergia?',
        'type' => 'Aberta',
        'order' => 2,
        'accept_generic_answer' => true,
        'section_id' => $section->id,
        'depends_on_option_id' => $optSim->id,
    ]);

    $qOpen = Question::create([
        'text' => 'Quais suas expectativas?',
        'type' => 'Aberta',
        'order' => 3,
        'accept_generic_answer' => true,
        'section_id' => $section->id,
    ]);

    $category->questions()->attach([$qParent->id, $qChild->id, $qOpen->id]);

    // Atualizar pergunta pai preservando IDs das opções não quebra depends_on_option_id
    Sanctum::actingAs($admin);
    $this->putJson("/api/v1/questions/{$qParent->id}", [
        'text' => 'Possui alergia alimentar ou medicamentosa?',
        'options' => [
            ['id' => $optSim->id, 'text' => 'Sim'],
            ['id' => $optNao->id, 'text' => 'Não'],
        ],
    ])->assertStatus(200);

    expect($qChild->fresh()->depends_on_option_id)->toBe($optSim->id);

    $cpr = CampingPreRegistration::create([
        'selection_method_id' => $this->raffleMethod->id,
        'is_quitter' => false,
        'has_taken_new_photo' => true,
    ]);
    $sub = PreRegistration::create([
        'subscription_type' => 'Campista',
        'is_fee_paid' => true,
        'user_id' => $camper->id,
        'activity_id' => $activity->id,
        'camping_pre_registration_id' => $cpr->id,
    ]);

    Sanctum::actingAs($camper);

    // Opção inexistente em pergunta fechada falha
    $this->postJson('/api/v1/answers', [
        'pre_registration_id' => $sub->id,
        'answers' => [
            ['question_id' => $qParent->id, 'answer' => 'Talvez'],
            ['question_id' => $qOpen->id, 'answer' => 'Fortalecer minha fé'],
        ],
    ])->assertStatus(422);

    // Selecionando "Sim" sem preencher a condicional falha
    $this->postJson('/api/v1/answers', [
        'pre_registration_id' => $sub->id,
        'answers' => [
            ['question_id' => $qParent->id, 'answer' => 'Sim'],
            ['question_id' => $qOpen->id, 'answer' => 'Fortalecer minha fé'],
        ],
    ])->assertStatus(422);

    // Selecionando "Não" sem enviar a condicional passa com sucesso!
    $this->postJson('/api/v1/answers', [
        'pre_registration_id' => $sub->id,
        'answers' => [
            ['question_id' => $qParent->id, 'answer' => 'Não'],
            ['question_id' => $qOpen->id, 'answer' => 'Fortalecer minha fé'],
        ],
    ])->assertStatus(200);

    // Reenvio sem devolução é bloqueado (imutabilidade pós-submissão)
    $this->postJson('/api/v1/answers', [
        'pre_registration_id' => $sub->id,
        'answers' => [
            ['question_id' => $qParent->id, 'answer' => 'Sim'],
            ['question_id' => $qChild->id, 'answer' => 'Dipirona'],
            ['question_id' => $qOpen->id, 'answer' => 'Adulterado'],
        ],
    ])->assertStatus(422);

    // Conselheiro devolve APENAS qOpen; qParent permanece travado com a resposta original ("Não")
    Sanctum::actingAs($counselor);
    $this->postJson("/api/v1/subscriptions/{$sub->id}/return-form", [
        'return_instructions' => 'Detalhe melhor as expectativas.',
        'returned_fields' => [$qOpen->id],
    ])->assertStatus(204);

    Sanctum::actingAs($camper);

    // Tentativa de alterar pergunta não devolvida (qParent) é rejeitada com 422
    $this->postJson('/api/v1/answers', [
        'pre_registration_id' => $sub->id,
        'answers' => [
            ['question_id' => $qParent->id, 'answer' => 'Sim'],
            ['question_id' => $qOpen->id, 'answer' => 'Viver intensamente a experiência comunitária em família.'],
        ],
    ])->assertStatus(422)->assertJsonValidationErrors(['answers']);

    // Mantendo qParent original ("Não") e corrigindo qOpen devolvida salva com sucesso!
    $this->postJson('/api/v1/answers', [
        'pre_registration_id' => $sub->id,
        'answers' => [
            ['question_id' => $qParent->id, 'answer' => 'Não'],
            ['question_id' => $qOpen->id, 'answer' => 'Viver intensamente a experiência comunitária em família.'],
        ],
    ])->assertStatus(200);

    expect(Answer::where('pre_registration_id', $sub->id)->where('question_id', $qParent->id)->value('answer'))->toBe('Não');
    expect(Answer::where('pre_registration_id', $sub->id)->where('question_id', $qOpen->id)->value('answer'))
        ->toBe('Viver intensamente a experiência comunitária em família.');
});

test('DatabaseSeeder popula massa consistente e suporta fluxos de demonstracao do TCC ponta a ponta', function () {
    $this->seed(DatabaseSeeder::class);

    expect(DB::table('activity_sectors')->count())->toBeGreaterThan(0);

    // 1. mirim@teste.com consegue se pré-inscrever no Acampamento Mirim aberto
    $mirimUser = User::where('email', 'mirim@teste.com')->firstOrFail();
    $openMirim = Activity::where('name', 'like', 'Acampamento Mirim - Edição%')->firstOrFail();

    Sanctum::actingAs($mirimUser);
    $this->postJson('/api/v1/subscriptions', [
        'subscription_type' => 'Campista',
        'activity_id' => $openMirim->id,
    ])->assertStatus(201);

    // 2. senior@teste.com (34 anos, com Juvenil concluído) consegue se inscrever como Servo no Mirim aberto
    $seniorUser = User::where('email', 'senior@teste.com')->firstOrFail();
    $mirimSectors = $openMirim->category->sectors()->take(2)->pluck('sectors.id')->values();

    Sanctum::actingAs($seniorUser);
    $this->postJson('/api/v1/subscriptions', [
        'subscription_type' => 'Servo',
        'activity_id' => $openMirim->id,
        'sector_id' => $mirimSectors[0],
        'sector2_id' => $mirimSectors[1],
    ])->assertStatus(201);

    // 3. fernanda.casal@teste.com consegue aceitar o convite pendente de casal no Acampamento Casais aberto
    $fernanda = User::where('email', 'fernanda.casal@teste.com')->firstOrFail();
    $pendingInvite = CoupleInvitation::where('invitee_id', $fernanda->id)
        ->where('status', 'pending')
        ->firstOrFail();

    Sanctum::actingAs($fernanda);
    $this->postJson("/api/v1/couple-invitations/{$pendingInvite->id}/accept")
        ->assertStatus(200)
        ->assertJsonPath('data.subscription_type', 'Campista');

    // 4. admin@teste.com consegue executar sorteio de campistas e servos no Acampamento Juvenil - Pronto para Sorteio
    $admin = User::where('email', 'admin@teste.com')->firstOrFail();
    $readyForRaffle = Activity::where('name', 'Acampamento Juvenil - Pronto para Sorteio')->firstOrFail();

    Sanctum::actingAs($admin);
    $this->postJson("/api/v1/raffles/{$readyForRaffle->id}/campers")->assertStatus(200);
    $this->postJson("/api/v1/raffles/{$readyForRaffle->id}/servants")->assertStatus(200);
});
