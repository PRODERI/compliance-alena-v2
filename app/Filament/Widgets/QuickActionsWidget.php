<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\GenerateReports;
use App\Filament\Resources\MeetingDocuments\MeetingDocumentResource;
use App\Filament\Resources\Operation\UnattendedRequests\UnattendedRequestResource;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Filament\Resources\Support\MyTickets\MyTicketResource;
use App\Filament\Resources\Support\Tickets\TicketResource;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;

/**
 * "¿Qué quieres hacer hoy?": accesos grandes a lo que el usuario puede hacer según sus permisos. Cada acceso
 * se muestra solo si la pantalla de destino lo deja entrar; los textos están en lang/es/ui.php.
 */
class QuickActionsWidget extends Widget
{
    protected string $view = 'filament.widgets.quick-actions';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    /** @return list<array{title: string, text: string, url: string, icon: Heroicon}> */
    public function actions(): array
    {
        $candidates = [
            ['new_request', Heroicon::OutlinedUserPlus, fn () => ServiceRequestResource::canViewAny() && ServiceRequestResource::canCreate(), fn () => ServiceRequestResource::getUrl('create')],
            ['unattended', Heroicon::OutlinedInboxArrowDown, fn () => UnattendedRequestResource::canViewAny(), fn () => UnattendedRequestResource::getUrl()],
            ['my_requests', Heroicon::OutlinedDocumentArrowDown, fn () => ServiceRequestResource::canViewAny(), fn () => ServiceRequestResource::getUrl()],
            ['support_inbox', Heroicon::OutlinedLifebuoy, fn () => TicketResource::canViewAny(), fn () => TicketResource::getUrl()],
            ['meetings', Heroicon::OutlinedClipboardDocumentCheck, fn () => MeetingDocumentResource::canViewAny(), fn () => MeetingDocumentResource::getUrl()],
            ['reports', Heroicon::OutlinedArrowDownTray, fn () => GenerateReports::canAccess(), fn () => GenerateReports::getUrl()],
            ['support', Heroicon::OutlinedChatBubbleLeftEllipsis, fn () => MyTicketResource::canViewAny(), fn () => MyTicketResource::getUrl()],
        ];

        $actions = [];
        foreach ($candidates as [$key, $icon, $allowed, $url]) {
            if ($allowed()) {
                [$title, $text] = (array) __("ui.actions.{$key}");
                $actions[] = ['title' => (string) $title, 'text' => (string) $text, 'url' => $url(), 'icon' => $icon];
            }
        }

        return $actions;
    }
}
