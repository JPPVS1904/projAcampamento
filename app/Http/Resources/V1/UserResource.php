<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    private bool $forceFullCpf = false;

    public function withFullCpf(): self
    {
        $this->forceFullCpf = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $actor = $request->user();
        $canSeeFullCpf = $this->forceFullCpf
            || ($actor && ($actor->is_admin || $actor->id === $this->id));

        return [
            'id' => $this->id,
            'cpf' => $this->when($canSeeFullCpf, $this->cpf),
            'masked_cpf' => $this->masked_cpf,
            'name' => $this->name,
            'birthday' => $this->birthday,
            'sex' => $this->sex,
            'phone' => $this->phone,
            'email' => $this->email,
            'photo' => $this->photo,
            'is_counselor' => $this->is_counselor,
            'is_admin' => $this->is_admin,
            'theme' => $this->theme ?? 'light',
            'marital_status_id' => $this->marital_status_id,
            'marital_status' => MaritalStatusResource::make($this->whenLoaded('maritalStatus')),
            'address' => $this->whenLoaded('address'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
