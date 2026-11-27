<?php

namespace App\Support;

/** Navegador y tipo de dispositivo a partir del User-Agent, para el registro de firmas y lecturas. */
class UserAgent
{
    public static function browser(?string $userAgent): string
    {
        $userAgent = (string) $userAgent;

        return match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/') || str_contains($userAgent, 'Opera') => 'Opera',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'Desconocido',
        };
    }

    public static function device(?string $userAgent): string
    {
        $userAgent = (string) $userAgent;

        return match (true) {
            (bool) preg_match('/tablet|ipad/i', $userAgent) => 'Tableta',
            (bool) preg_match('/mobile|android|iphone/i', $userAgent) => 'Celular',
            default => 'Computador',
        };
    }
}
