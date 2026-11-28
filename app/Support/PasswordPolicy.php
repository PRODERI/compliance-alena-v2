<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * Requisitos de una contraseña segura, configurables (config/security.php). Es la misma definición para validar en
 * el servidor (Password::defaults) y para la lista que se pone en verde mientras se escribe.
 */
class PasswordPolicy
{
    public static function rule(): Password
    {
        $rule = Password::min(self::minLength())->letters();

        if (config('security.password_mixed_case')) {
            $rule->mixedCase();
        }
        if (config('security.password_numbers')) {
            $rule->numbers();
        }
        if (config('security.password_symbols')) {
            $rule->symbols();
        }

        return $rule;
    }

    /**
     * Cada requisito con si ya se cumple; al final, si las dos contraseñas coinciden.
     *
     * @return list<array{label: string, ok: bool}>
     */
    public static function checks(?string $password, ?string $confirmation): array
    {
        $password = (string) $password;

        $checks = [['label' => __('ui.password.min', ['count' => self::minLength()]), 'ok' => mb_strlen($password) >= self::minLength()]];

        if (config('security.password_mixed_case')) {
            $checks[] = ['label' => __('ui.password.upper'), 'ok' => (bool) preg_match('/\p{Lu}/u', $password)];
            $checks[] = ['label' => __('ui.password.lower'), 'ok' => (bool) preg_match('/\p{Ll}/u', $password)];
        }
        if (config('security.password_numbers')) {
            $checks[] = ['label' => __('ui.password.number'), 'ok' => (bool) preg_match('/\p{N}/u', $password)];
        }
        if (config('security.password_symbols')) {
            $checks[] = ['label' => __('ui.password.symbol'), 'ok' => (bool) preg_match('/[^\p{L}\p{N}\s]/u', $password)];
        }

        $checks[] = ['label' => __('ui.password.match'), 'ok' => $password !== '' && $password === (string) $confirmation];

        return $checks;
    }

    private static function minLength(): int
    {
        return max(8, (int) config('security.password_min_length'));
    }
}
