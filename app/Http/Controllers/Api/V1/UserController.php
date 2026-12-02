<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateUserRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class UserController extends Controller
{
    public static function deleteStoredUserPhoto(?string $oldPhoto): void
    {
        if (! $oldPhoto || ! str_starts_with($oldPhoto, 'storage/photos/')) {
            return;
        }

        $filename = basename($oldPhoto);
        if ($filename === '' || $filename === '.' || $filename === '..') {
            return;
        }

        if ($oldPhoto === 'storage/photos/' . $filename) {
            Storage::disk('public')->delete('photos/' . $filename);
        }
    }
    public function index(Request $request): AnonymousResourceCollection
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

    public function show(Request $request, User $user): UserResource
    {
        $actor = $request->user();
        if (! $actor || (! $actor->is_admin && ! $actor->is_counselor && $actor->id !== $user->id)) {
            abort(403, 'Você não tem permissão para visualizar este usuário.');
        }

        return UserResource::make($user->load(['maritalStatus', 'address']));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $actor = $request->user();
        if (! $actor || (! $actor->is_admin && $actor->id !== $user->id)) {
            abort(403, 'Você não tem permissão para editar este usuário.');
        }

        $validated = $request->validated();

        if (array_key_exists('is_admin', $validated) || array_key_exists('is_counselor', $validated)) {
            if (! $actor->is_admin) {
                abort(403, 'Apenas administradores podem alterar cargos de usuários.');
            }

            if (
                array_key_exists('is_admin', $validated)
                && ! $validated['is_admin']
                && $actor->id === $user->id
            ) {
                throw ValidationException::withMessages([
                    'is_admin' => ['Você não pode remover o seu próprio cargo de administrador.'],
                ]);
            }
        }

        // Impede que usuário comum altere CPF, senha, data de nascimento ou sexo pela rota de perfil
        if (! $actor->is_admin) {
            unset(
                $validated['cpf'],
                $validated['password'],
                $validated['birthday'],
                $validated['sex'],
            );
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

    public function uploadPhoto(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();
        if (! $actor || (! $actor->is_admin && $actor->id !== $user->id)) {
            abort(403, 'Você não tem permissão para alterar a foto deste usuário.');
        }

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $oldPhoto = $user->photo;
        $path = $request->file('photo')->store('photos', 'public');
        $user->update(['photo' => 'storage/' . $path]);

        self::deleteStoredUserPhoto($oldPhoto);

        return response()->json([
            'message' => 'Foto de perfil atualizada com sucesso.',
            'data' => UserResource::make($user->fresh()->load(['maritalStatus', 'address'])),
        ]);
    }

    public function updatePassword(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();
        if (! $actor || $actor->id !== $user->id) {
            abort(403, 'Você só pode alterar a sua própria senha.');
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['A senha atual informada está incorreta.'],
            ]);
        }

        $user->update([
            'password' => $validated['password'],
        ]);

        $currentToken = $actor->currentAccessToken();
        if ($currentToken instanceof PersonalAccessToken) {
            $user->tokens()->where('id', '!=', $currentToken->id)->delete();
        } else {
            $user->tokens()->delete();
        }

        return response()->json([
            'message' => 'Senha alterada com sucesso.',
        ]);
    }

    public function destroy(Request $request, User $user): Response
    {
        if ($request->user()?->id === $user->id) {
            throw ValidationException::withMessages([
                'user' => ['Você não pode excluir a sua própria conta de administrador.'],
            ]);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->noContent();
    }
}
