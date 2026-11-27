<?php

namespace App\Legacy;

/** Lo que hizo cada etapa de la migración: filas leídas, escritas, omitidas y avisos para una persona. */
class Report
{
    /** @var array<string, array{read: int, written: int, skipped: int}> */
    public array $stages = [];

    /** @var array<string, list<string>> */
    public array $warnings = [];

    public function read(string $stage, int $count = 1): void
    {
        $this->stage($stage);
        $this->stages[$stage]['read'] += $count;
    }

    public function written(string $stage, int $count = 1): void
    {
        $this->stage($stage);
        $this->stages[$stage]['written'] += $count;
    }

    public function skipped(string $stage, string $reason): void
    {
        $this->stage($stage);
        $this->stages[$stage]['skipped']++;
        $this->warn($stage, $reason);
    }

    public function warn(string $stage, string $message): void
    {
        $this->warnings[$stage][] = $message;
    }

    private function stage(string $stage): void
    {
        $this->stages[$stage] ??= ['read' => 0, 'written' => 0, 'skipped' => 0];
    }
}
