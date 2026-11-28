<?php

namespace App\Console\Commands;

use App\Models\Assistant\Conversation;
use App\Models\Assistant\Setting;
use Illuminate\Console\Command;

class AssistantCloseIdle extends Command
{
    protected $signature = 'assistant:close-idle';

    protected $description = 'Cierra con un mensaje de despedida las conversaciones del asistente que llevan el tiempo configurado sin actividad.';

    public function handle(): int
    {
        $closed = 0;

        Conversation::query()->whereNull('closed_at')
            ->where('updated_at', '<=', now()->subMinutes(max(1, Setting::int('auto_close_minutes'))))
            ->each(function (Conversation $conversation) use (&$closed) {
                $conversation->close();
                $closed++;
            });

        $this->info("Conversaciones cerradas: {$closed}");

        return self::SUCCESS;
    }
}
