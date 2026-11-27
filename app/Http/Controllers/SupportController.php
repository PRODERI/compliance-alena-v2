<?php

namespace App\Http\Controllers;

use App\Filament\Resources\Support\MyTickets\MyTicketResource;
use App\Filament\Resources\Support\Tickets\TicketResource;
use App\Models\Support\Attachment;
use App\Models\Support\Ticket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Rutas de soporte fuera del panel (v1: SupportController): descarga de adjuntos y los enlaces que ya
 * salieron en correos (/soporte/{id} y /soporte/admin/ticket/{id}), que ahora llevan al panel.
 */
class SupportController
{
    public function client(Ticket $ticket): RedirectResponse
    {
        return redirect(MyTicketResource::getUrl('view', ['record' => $ticket]));
    }

    public function team(Ticket $ticket): RedirectResponse
    {
        return redirect(TicketResource::getUrl('view', ['record' => $ticket]));
    }

    /** Sin relación con el ticket, o adjunto de una nota interna que no puede ver: 404 (no revela que existe). */
    public function attachment(Request $request, Attachment $attachment): StreamedResponse
    {
        $ticket = $attachment->ticket;
        $gate = Gate::forUser($request->user());

        abort_unless($ticket && $gate->allows('downloadAttachment', $ticket), 404);
        abort_if($attachment->message?->is_internal && ! $gate->allows('viewInternal', $ticket), 404);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name, ['X-Content-Type-Options' => 'nosniff']);
    }
}
