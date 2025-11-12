<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IdentifierRule implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  \Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Verifica se é um e-mail válido
        if (filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        // Verifica se é um número de telefone válido (mínimo 10, máximo 15 dígitos, podendo começar com +)
        if (preg_match('/^\+?\d{10,15}$/', $value)) {
            return;
        }

        $fail('O campo :attribute deve ser um e-mail válido ou um número de telefone.');
    }
}
