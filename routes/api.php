<?php

use App\Http\Controllers\Api\V1\ActivityController;
use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\AnswerController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CampingController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CategoryQuestionController;
use App\Http\Controllers\Api\V1\CategorySectorController;
use App\Http\Controllers\Api\V1\CoupleInvitationController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\InboxMessageController;
use App\Http\Controllers\Api\V1\MaritalStatusController;
use App\Http\Controllers\Api\V1\OptionController;
use App\Http\Controllers\Api\V1\PreRegistrationController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\QuestionController;
use App\Http\Controllers\Api\V1\RaffleController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\SectionController;
use App\Http\Controllers\Api\V1\SectorController;
use App\Http\Controllers\Api\V1\SelectionMethodController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Resources\V1\UserResource;
use App\Models\PreRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::model('subscription', PreRegistration::class);

Route::prefix('v1')->name('api.v1.')->group(function () {
    // Rotas públicas
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:10,1')
        ->name('register');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('login');
    Route::get('/public/activities', [ActivityController::class, 'publicIndex'])->name('public.activities.index');
    Route::get('/public/products', [ProductController::class, 'publicIndex'])->name('public.products.index');
    Route::get('/marital-statuses', [MaritalStatusController::class, 'index'])->name('marital-statuses.index');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/user', fn (Request $request) => UserResource::make(
            $request->user()->load(['maritalStatus', 'address'])
        ))->name('user');

        // Leitura liberada para usuários autenticados (catálogos e detalhes)
        Route::get('activities', [ActivityController::class, 'index'])->name('activities.index');
        Route::get('activities/{activity}', [ActivityController::class, 'show'])->name('activities.show');
        Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::get('categories/{category}', [CategoryController::class, 'show'])->name('categories.show');
        Route::get('categories/{category}/sectors', [CategorySectorController::class, 'index'])->name('categories.sectors.index');
        Route::get('categories/{category}/questions', [CategoryQuestionController::class, 'index'])->name('categories.questions.index');
        Route::get('sectors', [SectorController::class, 'index'])->name('sectors.index');
        Route::get('sectors/{sector}', [SectorController::class, 'show'])->name('sectors.show');
        Route::get('sections', [SectionController::class, 'index'])->name('sections.index');
        Route::get('questions', [QuestionController::class, 'index'])->name('questions.index');
        Route::get('questions/{question}', [QuestionController::class, 'show'])->name('questions.show');
        Route::get('options', [OptionController::class, 'index'])->name('options.index');
        Route::get('products', [ProductController::class, 'index'])->name('products.index');
        Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show');
        Route::get('marital-statuses/{marital_status}', [MaritalStatusController::class, 'show'])->name('marital-statuses.show');

        // Perfil do usuário (ownership validado no UserController)
        Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::match(['put', 'patch'], 'users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('users/{user}/photo', [UserController::class, 'uploadPhoto'])->name('users.photo');
        Route::put('users/{user}/password', [UserController::class, 'updatePassword'])->name('users.password');

        // Inscrições do usuário (ownership/staff validados no SubscriptionController)
        Route::post('subscriptions/{subscription}/pay', [SubscriptionController::class, 'pay'])->name('subscriptions.pay');
        Route::post('subscriptions/{subscription}/photo', [SubscriptionController::class, 'uploadPhoto'])->name('subscriptions.photo');
        Route::post('subscriptions/{subscription}/couple-cancellation/keep', [SubscriptionController::class, 'keepAfterSpouseCancellation'])->name('subscriptions.couple-cancellation.keep');
        Route::post('subscriptions/{subscription}/couple-cancellation/cancel', [SubscriptionController::class, 'cancelAfterSpouseCancellation'])->name('subscriptions.couple-cancellation.cancel');
        Route::apiResource('subscriptions', SubscriptionController::class);

        // Respostas de questionário (ownership/staff validados no AnswerController)
        Route::get('answers', [AnswerController::class, 'index'])->name('answers.index');
        Route::post('answers', [AnswerController::class, 'store'])->name('answers.store');

        // Caixa de entrada
        Route::get('inbox-messages', [InboxMessageController::class, 'index'])->name('inbox-messages.index');
        Route::put('inbox-messages/read-all', [InboxMessageController::class, 'markAllAsRead'])->name('inbox-messages.read-all');
        Route::put('inbox-messages/{id}/read', [InboxMessageController::class, 'markAsRead'])->name('inbox-messages.read');
        Route::delete('inbox-messages/{id}', [InboxMessageController::class, 'destroy'])->name('inbox-messages.destroy');

        // Convites de casal
        Route::post('couple-invitations', [CoupleInvitationController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('couple-invitations.store');
        Route::post('couple-invitations/{id}/accept', [CoupleInvitationController::class, 'accept'])->name('couple-invitations.accept');
        Route::post('couple-invitations/{id}/reject', [CoupleInvitationController::class, 'reject'])->name('couple-invitations.reject');

        // Rotas de Staff (Administradores e Conselheiros)
        Route::middleware('staff')->group(function () {
            Route::get('users', [UserController::class, 'index'])->name('users.index');
            Route::get('selection-methods', [SelectionMethodController::class, 'index'])->name('selection-methods.index');
            Route::get('selection-methods/{selection_method}', [SelectionMethodController::class, 'show'])->name('selection-methods.show');

            // Sorteios (visualização)
            Route::get('raffles', [RaffleController::class, 'index'])->name('raffles.index');
            Route::get('raffles/{activity}/list', [RaffleController::class, 'listRaffle'])->name('raffles.list');

            // Visualização de formulários e devolução para correção
            Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
            Route::post('subscriptions/{subscription}/return-form', [SubscriptionController::class, 'returnForm'])->name('subscriptions.return-form');
        });

        // Rotas exclusivas de Administradores
        Route::middleware('admin')->group(function () {
            Route::post('activities', [ActivityController::class, 'store'])->name('activities.store');
            Route::match(['put', 'patch'], 'activities/{activity}', [ActivityController::class, 'update'])->name('activities.update');
            Route::delete('activities/{activity}', [ActivityController::class, 'destroy'])->name('activities.destroy');
            Route::post('activities/{id}/restore', [ActivityController::class, 'restore'])->name('activities.restore');

            Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

            // Execução de sorteios
            Route::post('raffles/{activity}/campers', [RaffleController::class, 'raffleCampers'])->name('raffles.campers');
            Route::post('raffles/{activity}/servants', [RaffleController::class, 'raffleServants'])->name('raffles.servants');

            // Produtos
            Route::post('products/upload-image', [ProductController::class, 'uploadImage'])->name('products.upload-image');
            Route::post('products', [ProductController::class, 'store'])->name('products.store');
            Route::match(['put', 'patch'], 'products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

            // Setores, Categorias, Perguntas e Opções
            Route::post('sectors', [SectorController::class, 'store'])->name('sectors.store');
            Route::match(['put', 'patch'], 'sectors/{sector}', [SectorController::class, 'update'])->name('sectors.update');
            Route::delete('sectors/{sector}', [SectorController::class, 'destroy'])->name('sectors.destroy');

            Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
            Route::match(['put', 'patch'], 'categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
            Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

            Route::post('categories/{category}/sectors', [CategorySectorController::class, 'store'])->name('categories.sectors.store');
            Route::put('categories/{category}/sectors/{sector}', [CategorySectorController::class, 'update'])->name('categories.sectors.update');
            Route::delete('categories/{category}/sectors/{sector}', [CategorySectorController::class, 'destroy'])->name('categories.sectors.destroy');

            Route::post('categories/{category}/questions', [CategoryQuestionController::class, 'store'])->name('categories.questions.store');
            Route::delete('categories/{category}/questions/{question}', [CategoryQuestionController::class, 'destroy'])->name('categories.questions.destroy');

            Route::post('questions', [QuestionController::class, 'store'])->name('questions.store');
            Route::match(['put', 'patch'], 'questions/{question}', [QuestionController::class, 'update'])->name('questions.update');
            Route::delete('questions/{question}', [QuestionController::class, 'destroy'])->name('questions.destroy');

            Route::post('options', [OptionController::class, 'store'])->name('options.store');
            Route::match(['put', 'patch'], 'options/{option}', [OptionController::class, 'update'])->name('options.update');
            Route::delete('options/{option}', [OptionController::class, 'destroy'])->name('options.destroy');

            Route::post('sections', [SectionController::class, 'store'])->name('sections.store');
            Route::match(['put', 'patch'], 'sections/{section}', [SectionController::class, 'update'])->name('sections.update');
            Route::delete('sections/{section}', [SectionController::class, 'destroy'])->name('sections.destroy');

            // CRUDs legados protegidos apenas para Admin
            Route::post('marital-statuses', [MaritalStatusController::class, 'store'])->name('marital-statuses.store');
            Route::match(['put', 'patch'], 'marital-statuses/{marital_status}', [MaritalStatusController::class, 'update'])->name('marital-statuses.update');
            Route::delete('marital-statuses/{marital_status}', [MaritalStatusController::class, 'destroy'])->name('marital-statuses.destroy');

            Route::post('selection-methods', [SelectionMethodController::class, 'store'])->name('selection-methods.store');
            Route::match(['put', 'patch'], 'selection-methods/{selection_method}', [SelectionMethodController::class, 'update'])->name('selection-methods.update');
            Route::delete('selection-methods/{selection_method}', [SelectionMethodController::class, 'destroy'])->name('selection-methods.destroy');
            Route::apiResource('campings', CampingController::class);
            Route::apiResource('events', EventController::class);
            Route::apiResource('addresses', AddressController::class);
            Route::apiResource('pre-registrations', PreRegistrationController::class);

            Route::get('answers/{answer}', [AnswerController::class, 'show'])->name('answers.show');
            Route::match(['put', 'patch'], 'answers/{answer}', [AnswerController::class, 'update'])->name('answers.update');
            Route::delete('answers/{answer}', [AnswerController::class, 'destroy'])->name('answers.destroy');
        });
    });
});
