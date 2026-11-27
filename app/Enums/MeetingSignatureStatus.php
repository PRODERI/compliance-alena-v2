<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Estado de firmas del acta (metting_document_statuses de v1, mismos IDs). */
enum MeetingSignatureStatus: int implements HasColor, HasLabel
{
    case NoneSigned = 1;
    case PartiallySigned = 2;
    case AllSigned = 3;

    public function getLabel(): string
    {
        return match ($this) {
            self::NoneSigned => 'Ningún asistente ha firmado',
            self::PartiallySigned => 'Faltan asistentes por firmar',
            self::AllSigned => 'Todos firmaron: acta legalizada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::NoneSigned => 'gray',
            self::PartiallySigned => 'warning',
            self::AllSigned => 'success',
        };
    }
}
