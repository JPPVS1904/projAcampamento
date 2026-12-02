<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Sex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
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
                $cleanedComplement = preg_replace('/^SN(?:\s*,\s*|\s*$)/i', '', $complement);
                $cleanedComplement = trim((string) $cleanedComplement);
                $address['complement'] = $cleanedComplement !== '' ? $cleanedComplement : null;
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
            'cpf' => ['sometimes', 'required', 'string', 'regex:/^\d{11}$/', Rule::unique('users', 'cpf')->ignore($this->route('user'))],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'birthday' => ['sometimes', 'required', 'date', 'before:today'],
            'sex' => ['sometimes', 'required', Rule::enum(Sex::class)],
            'phone' => ['sometimes', 'required', 'string', 'regex:/^\d{10,11}$/'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->route('user'))],
            'is_counselor' => ['sometimes', 'required', 'boolean'],
            'is_admin' => ['sometimes', 'required', 'boolean'],
            'theme' => ['sometimes', 'required', 'string', 'in:light,dark'],
            'password' => ['sometimes', 'required', 'string', 'min:8'],
            'marital_status_id' => ['sometimes', 'required', 'integer', 'exists:marital_statuses,id'],
            'address' => ['sometimes', 'array'],
            'address.cep' => ['required_with:address', 'string', 'size:8'],
            'address.street' => ['required_with:address', 'string', 'max:255'],
            'address.number' => ['nullable', 'string', 'max:50'],
            'address.complement' => ['nullable', 'string', 'max:255'],
            'address.neighborhood' => ['required_with:address', 'string', 'max:255'],
            'address.city' => ['required_with:address', 'string', 'max:255'],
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
