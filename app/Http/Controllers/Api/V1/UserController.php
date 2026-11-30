<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUserRequest;
use App\Http\Requests\Api\V1\UpdateUserRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function index(\Illuminate\Http\Request $request): AnonymousResourceCollection
    {
        $query = User::with(['maritalStatus', 'address']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('cpf', 'like', "%{$search}%");
            });
        }

        return UserResource::collection($query->paginate());
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $addressData = $validated['address'] ?? null;
        unset($validated['address']);

        $user = DB::transaction(function () use ($validated, $addressData) {
            $user = User::create($validated);
            if ($addressData) {
                $user->address()->create($addressData);
            }

            return $user;
        });

        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'data' => UserResource::make($user->load('address')),
            'token' => $token,
        ], 201);
    }

    public function show(User $user): UserResource
    {
        return UserResource::make($user->load(['maritalStatus', 'address']));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $validated = $request->validated();

        if (array_key_exists('is_admin', $validated) || array_key_exists('is_counselor', $validated)) {
            $actor = $request->user();
            if (! $actor || ! $actor->is_admin) {
                abort(403, 'Apenas administradores podem alterar cargos de usuários.');
            }

            if (
                array_key_exists('is_admin', $validated)
                && ! $validated['is_admin']
                && $actor->id === $user->id
            ) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'is_admin' => ['Você não pode remover o seu próprio cargo de administrador.'],
                ]);
            }
        }

        $addressData = $validated['address'] ?? null;
        unset($validated['address']);

        DB::transaction(function () use ($user, $validated, $addressData) {
            if (! empty($validated)) {
                $user->update($validated);
            }

            if (is_array($addressData)) {
                $user->address()->updateOrCreate(
                    ['user_id' => $user->id],
                    $addressData,
                );
            }
        });

        return UserResource::make($user->fresh()->load(['maritalStatus', 'address']));
    }

    public function destroy(User $user): Response
    {
        $user->delete();

        return response()->noContent();
    }
}
