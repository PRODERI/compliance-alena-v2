<?php

namespace App\Filament\Widgets;

use App\Enums\Catalog;
use App\Enums\Permission;
use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use Filament\Widgets\Widget;

/**
 * Semáforo del mes: solicitudes que el usuario puede ver, creadas este mes, en tres grupos.
 * Verde y rojo salen del color del resultado en el catálogo (success / danger); amarillo son las que siguen
 * en curso o tienen un resultado de otro color (con observaciones). Rechazadas y canceladas no cuentan.
 */
class SemaforoWidget extends Widget
{
    protected string $view = 'filament.widgets.semaforo';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    private const IN_PROGRESS = [ServiceRequestStatus::Pending, ServiceRequestStatus::InProcess, ServiceRequestStatus::Intensified];

    public static function canView(): bool
    {
        return self::actor()->hasAnyPermissionOf(Permission::ServiceRequests, Permission::OperatorService);
    }

    /** @return array{green: int, yellow: int, red: int} */
    public function counts(): array
    {
        $since = now((string) config('compliance.display_timezone'))->startOfMonth()->utc();
        $rows = ServiceRequest::query()->visibleTo(self::actor())
            ->where('created_at', '>=', $since)
            ->toBase()->selectRaw('status, result, count(*) as total')->groupBy('status', 'result')->get();

        $counts = ['green' => 0, 'yellow' => 0, 'red' => 0];
        $inProgress = array_map(fn (ServiceRequestStatus $s) => $s->value, self::IN_PROGRESS);

        foreach ($rows as $row) {
            $bucket = match (true) {
                in_array($row->status, $inProgress, true) => 'yellow',
                $row->status === ServiceRequestStatus::Done->value => match (CatalogItem::colorFor(Catalog::Results, $row->result)) {
                    'success' => 'green',
                    'danger' => 'red',
                    default => 'yellow',
                },
                default => null,
            };
            if ($bucket !== null) {
                $counts[$bucket] += (int) $row->total;
            }
        }

        return $counts;
    }

    public function listUrl(): ?string
    {
        return ServiceRequestResource::canViewAny() ? ServiceRequestResource::getUrl() : null;
    }

    private static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
