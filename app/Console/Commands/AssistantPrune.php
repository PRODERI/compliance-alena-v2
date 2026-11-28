<?php

namespace App\Console\Commands;

use App\Models\Assistant\Conversation;
use App\Models\Assistant\Setting;
use Illuminate\Console\Command;

class AssistantPrune extends Command
{
    protected $signature = 'assistant:prune';

    protected $description = 'Borra las conversaciones del asistente más antiguas que los días configurados en Configuración → Asistente.';

    public function handle(): int
    {
        $deleted = Conversation::query()->where('updated_at', '<', now()->subDays(max(1, Setting::int('retention_days'))))->delete();

        $this->info("Conversaciones borradas: {$deleted}");

        return self::SUCCESS;
    }
}
