<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Sex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('cpf')) {
            $this->merge([
                'cpf' => preg_replace('/\D/', '', (string) $this->input('cpf')),
            ]);
        }

        if ($this->has('phone')) {
            $this->merge([
                'phone' => preg_replace('/\D/', '', (string) $this->input('phone')),
            ]);
        }

        if (is_array($this->input('address'))) {
            $address = $this->input('address');

            if (isset($address['cep'])) {
                $address['cep'] = preg_replace('/\D/', '', (string) $address['cep']);
            }

            $number = trim((string) ($address['number'] ?? ''));
            $complement = trim((string) ($address['complement'] ?? ''));

            if ($number === '') {
                $address['number'] = null;
                if ($complement === '') {
                    $address['complement'] = 'SN';
                } elseif (! preg_match('/^SN(?:\s*,|\s*$)/i', $complement)) {
                    $address['complement'] = 'SN, ' . $complement;
                } else {
                    $address['complement'] = $complement;
                }
            } else {
                $address['number'] = $number;
                $address['complement'] = $complement !== '' ? $complement : null;
            }

            $this->merge(['address' => $address]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cpf' => ['required', 'string', 'regex:/^\d{11}$/', 'unique:users,cpf'],
            'name' => ['required', 'string', 'max:255'],
            'birthday' => ['required', 'date', 'before:today'],
            'sex' => ['required', Rule::enum(Sex::class)],
            'phone' => ['required', 'string', 'regex:/^\d{10,11}$/'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'marital_status_id' => ['required', 'integer', 'exists:marital_statuses,id'],
            'address' => ['required', 'array'],
            'address.cep' => ['required', 'string', 'size:8'],
            'address.street' => ['required', 'string', 'max:255'],
            'address.number' => ['nullable', 'string', 'max:50'],
            'address.complement' => ['nullable', 'string', 'max:255'],
            'address.neighborhood' => ['required', 'string', 'max:255'],
            'address.city' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cpf.regex' => 'O CPF deve conter exatamente 11 dígitos numéricos.',
            'birthday.before' => 'A data de nascimento deve ser anterior à data atual.',
            'phone.regex' => 'O número de telefone deve conter 10 ou 11 dígitos (com DDD).',
        ];
    }
}
