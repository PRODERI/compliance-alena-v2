<?php

namespace App\Support;

/**
 * Evita la inyección de fórmulas en Excel (CSV/Formula Injection): un texto que empiece por = + - @, tabulador o
 * retorno de carro se prefija con ' para que Excel lo muestre como texto y no lo ejecute.
 */
final class SpreadsheetCell
{
    public static function safe(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
