<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\StoreUserRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(StoreUserRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $validated['is_admin'] = false;
        $validated['is_counselor'] = false;
        $addressData = $validated['address'] ?? null;
        unset($validated['address']);

        $user = DB::transaction(function () use ($validated, $addressData) {
            $user = User::create($validated);

            if ($addressData) {
                $user->address()->create($addressData);
            }

            return $user;
        });

        return response()->json([
            'data' => UserResource::make($user->load(['maritalStatus', 'address'])),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::with(['maritalStatus', 'address'])->where('cpf', $request->cpf)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'cpf' => ['As credenciais fornecidas estão incorretas.'],
            ]);
        }

        $remember = $request->boolean('remember');

        $user->tokens()->delete();

        $expiresAt = $remember ? now()->addDays(30) : now()->addHours(2);
        $token = $user->createToken('api', ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'data' => UserResource::make($user),
            'token' => $token,
        ]);
    }

    public function logout(): JsonResponse
    {
        auth()->user()->tokens()->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }
}
