<?php

namespace App\Enums\Support;

use Filament\Support\Contracts\HasLabel;

enum CloseReason: string implements HasLabel
{
    case AutoTimeout = 'auto_timeout';
    case Spam = 'spam';
    case Duplicate = 'duplicate';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::AutoTimeout => 'Cierre automático por tiempo',
            self::Spam => 'Spam',
            self::Duplicate => 'Duplicado',
            self::Admin => 'Cierre administrativo',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
