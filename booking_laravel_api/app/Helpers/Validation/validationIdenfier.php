<?php

if (!function_exists('validate_identifier')) {
    /**
     * Valida se o identifier é email ou telefone e normaliza telefone para formato +258XXXXXXXX
     *
     * @param string $identifier
     * @return array ['type' => 'email'|'phone'|'invalid', 'value' => string, 'original' => string]
     */
    function validate_identifier($identifier)
    {
        $original = $identifier;
        $identifier = trim($identifier);

        // Verificar se é email
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            return [
                'type' => 'email',
                'value' => strtolower($identifier),
                'original' => $original
            ];
        }

        // Verificar se é telefone
        $phone = normalize_mozambique_phone($identifier);

        if ($phone) {
            return [
                'type' => 'phone',
                'value' => $phone,
                'original' => $original
            ];
        }

        return [
            'type' => 'invalid',
            'value' => $identifier,
            'original' => $original
        ];
    }
}

if (!function_exists('normalize_mozambique_phone')) {
    /**
     * Normaliza número de telefone moçambicano para formato +258XXXXXXXX
     *
     * @param string $phone
     * @return string|false
     */
    function normalize_mozambique_phone($phone)
    {
        // Remove espaços, traços e parênteses
        $cleaned = preg_replace('/[\s\-\(\)]+/', '', $phone);

        // Remove o + se existir
        $cleaned = ltrim($cleaned, '+');

        // Padrões aceitos:
        // 258XXXXXXXXX (com código do país)
        // 8XXXXXXXX ou 2XXXXXXXX (números locais de 9 dígitos)

        // Se já tem o código do país 258
        if (preg_match('/^258([82]\d{8})$/', $cleaned, $matches)) {
            return '+258' . $matches[1];
        }

        // Se é número local (começa com 8 ou 2 e tem 9 dígitos)
        if (preg_match('/^([82]\d{8})$/', $cleaned, $matches)) {
            return '+258' . $matches[1];
        }

        return false;
    }
}

if (!function_exists('is_valid_email')) {
    /**
     * Verifica se o identifier é um email válido
     *
     * @param string $identifier
     * @return bool
     */
    function is_valid_email($identifier)
    {
        return filter_var(trim($identifier), FILTER_VALIDATE_EMAIL) !== false;
    }
}

if (!function_exists('is_valid_mozambique_phone')) {
    /**
     * Verifica se o identifier é um telefone moçambicano válido
     *
     * @param string $identifier
     * @return bool
     */
    function is_valid_mozambique_phone($identifier)
    {
        return normalize_mozambique_phone($identifier) !== false;
    }
}

if (!function_exists('format_identifier_display')) {
    /**
     * Formata o identifier para exibição
     *
     * @param string $identifier
     * @return string
     */
    function format_identifier_display($identifier)
    {
        $result = validate_identifier($identifier);

        switch ($result['type']) {
            case 'email':
                return $result['value'];
            case 'phone':
                // Formatar como +258 XX XXX XXXX
                $phone = $result['value'];
                return preg_replace('/^\+258(\d{2})(\d{3})(\d{4})$/', '+258 $1 $2 $3', $phone);
            default:
                return $identifier;
        }
    }
}