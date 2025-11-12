<?php

namespace App\Http\Requests;

use App\Rules\IdentifierRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $authenticatedUser = auth('api')->user();

        return [
            // Campos obrigatórios
            'name' => 'required|string|max:255|min:2',
            'identifier' => [
                'required',
                'string',
                'max:255',
                Rule::unique('users', 'identifier'),
                new IdentifierRule()
            ],

            // Campos opcionais básicos
            'phone' => 'nullable|string|max:20',
            'gender' => 'nullable|in:male,female,other,prefer_not_to_say',
            'avatar_url' => 'nullable|string|max:500',

            // Campos específicos para usuários autenticados
            'role_id' => [
                $authenticatedUser ? 'sometimes' : 'nullable',
                'integer',
                'exists:roles,id'
            ],
            'tenant_id' => 'nullable|integer|exists:tenants,id',
            'tenants' => 'nullable|array',
            'tenants.*' => 'integer|exists:tenants,id',

            // Campos específicos para customers (quando role é customer)
            'date_of_birth' => 'nullable|date|before:today|after:1900-01-01',
            'is_global' => 'boolean',

            // Campos para endereço (opcional durante registro)
            'address' => 'nullable|array',
            'address.type' => 'sometimes|in:home,work,billing,shipping,other',
            'address.street_address' => 'required_with:address|string|max:255',
            'address.city' => 'required_with:address|string|max:100',
            'address.state' => 'required_with:address|string|max:100',
            'address.postal_code' => 'required_with:address|string|max:20',
            'address.country' => 'sometimes|string|max:50',
            'address.is_default' => 'boolean',
            'address.is_global' => 'boolean',
        ];
    }

    /**
     * Get custom validation messages.
     */
    public function messages(): array
    {
        return [
            'name.required' => 'O nome é obrigatório.',
            'name.min' => 'O nome deve ter pelo menos 2 caracteres.',
            'identifier.required' => 'O identifier (email ou telefone) é obrigatório.',
            'identifier.unique' => 'Este identifier já está em uso.',
            'phone.max' => 'O telefone não pode ter mais de 20 caracteres.',
            'gender.in' => 'O gênero deve ser: male, female, other ou prefer_not_to_say.',
            'avatar_url.max' => 'A URL do avatar é muito longa.',
            'role_id.exists' => 'A role especificada não existe.',
            'tenant_id.exists' => 'O tenant especificado não existe.',
            'tenants.array' => 'Tenants deve ser um array.',
            'tenants.*.exists' => 'Um dos tenants especificados não existe.',
            'date_of_birth.before' => 'A data de nascimento deve ser anterior a hoje.',
            'date_of_birth.after' => 'A data de nascimento deve ser posterior a 1900.',
            'address.array' => 'Address deve ser um objeto.',
            'address.street_address.required_with' => 'O endereço é obrigatório quando dados de endereço são fornecidos.',
            'address.city.required_with' => 'A cidade é obrigatória quando dados de endereço são fornecidos.',
            'address.state.required_with' => 'O estado é obrigatório quando dados de endereço são fornecidos.',
            'address.postal_code.required_with' => 'O código postal é obrigatório quando dados de endereço são fornecidos.',
            'address.type.in' => 'O tipo de endereço deve ser: home, work, billing, shipping ou other.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $authenticatedUser = auth('api')->user();

        // Se usuário não está autenticado, não permitir role_id específico
        if (!$authenticatedUser && $this->has('role_id')) {
            $this->offsetUnset('role_id');
        }

        // Configurar is_global baseado na presença de tenant_id
        if (!$this->has('is_global')) {
            $this->merge([
                'is_global' => !$this->has('tenant_id') && !$this->has('tenants')
            ]);
        }

        // Limpar e formatar telefone
        if ($this->has('phone') && !empty($this->phone)) {
            $this->merge([
                'phone' => preg_replace('/[^+0-9]/', '', $this->phone)
            ]);
        }

        // Limpar espaços em branco do nome
        if ($this->has('name')) {
            $this->merge([
                'name' => trim($this->name)
            ]);
        }

        // Configurar endereço padrão se fornecido
        if ($this->has('address') && is_array($this->address)) {
            $address = $this->address;

            // Valores padrão para endereço
            if (!isset($address['type'])) {
                $address['type'] = 'home';
            }
            if (!isset($address['country'])) {
                $address['country'] = 'MZ';
            }
            if (!isset($address['is_default'])) {
                $address['is_default'] = true;
            }
            if (!isset($address['is_global'])) {
                $address['is_global'] = !$this->has('tenant_id');
            }

            $this->merge(['address' => $address]);
        }
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $authenticatedUser = auth('api')->user();

            // Validações adicionais baseadas no contexto
            if (!$authenticatedUser && $this->has('role_id')) {
                $validator->errors()->add('role_id', 'Usuários não autenticados não podem especificar role_id.');
            }

            // Verificar se customer já existe com mesmo identifier (apenas para role customer)
            if ($this->has('identifier') && $this->shouldCreateCustomer()) {
                $identifier = $this->identifier;

                // Verificar se é email
                if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
                    $existingCustomer = \App\Models\V1\Customer\Customer::where('email', $identifier)->first();
                    if ($existingCustomer) {
                        $validator->errors()->add('identifier', 'Já existe um customer com este email.');
                    }
                } else {
                    // Verificar se é telefone
                    $existingCustomer = \App\Models\V1\Customer\Customer::byPhone($identifier)->first();
                    if ($existingCustomer) {
                        $validator->errors()->add('identifier', 'Já existe um customer com este telefone.');
                    }
                }
            }

            // Validar se tenant_id é necessário para não-globais
            if (!$authenticatedUser && !$this->input('is_global', false) && !$this->has('tenant_id')) {
                $validator->errors()->add('tenant_id', 'Tenant ID é obrigatório para customers não-globais.');
            }
        });
    }

    /**
     * Determinar se deve criar customer baseado na role
     */
    private function shouldCreateCustomer(): bool
    {
        $authenticatedUser = auth('api')->user();

        if (!$authenticatedUser) {
            // Usuários não autenticados sempre criam customer
            return true;
        }

        // Usuários autenticados criam customer se role_id for customer
        if ($this->has('role_id')) {
            $role = \Spatie\Permission\Models\Role::find($this->role_id);
            return $role && $role->name === 'customer';
        }

        return false;
    }

    /**
     * Get validated data with additional processing.
     */
    public function validatedWithProcessing(): array
    {
        $validated = $this->validated();

        // Processar data de nascimento se fornecida via identifier (algumas integrações)
        if (!isset($validated['date_of_birth']) && isset($validated['identifier'])) {
            // Lógica adicional se necessário
        }

        return $validated;
    }
}