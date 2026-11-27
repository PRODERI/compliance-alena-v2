<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MeetingAssistantType: string implements HasLabel
{
    case Organizer = 'Organizador';
    case Participant = 'Participante';

    public function getLabel(): string
    {
        return $this->value;
    }
}
