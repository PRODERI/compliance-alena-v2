<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Qué hace el formulario de solicitud con cada documento según counterparty_types.document_config (v1). */
enum DocumentRequirement: string implements HasLabel
{
    case Hidden = 'hidden';
    case Optional = 'optional';
    case Required = 'required';

    public function getLabel(): string
    {
        return match ($this) {
            self::Hidden => 'Oculto',
            self::Optional => 'Opcional',
            self::Required => 'Obligatorio',
        };
    }
}
