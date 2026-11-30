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
        $user = User::create($request->validated());
        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'data' => UserResource::make($user),
            'token' => $token,
        ], 201);
    }

    public function show(User $user): UserResource
    {
        return UserResource::make($user->load('maritalStatus'));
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

        $user->update($validated);

        return UserResource::make($user->fresh()->load(['maritalStatus', 'address']));
    }

    public function destroy(User $user): Response
    {
        $user->delete();

        return response()->noContent();
    }
}
