<?php

namespace App\Filament\Resources\CatalogItems\Pages;

use App\Enums\Catalog;
use App\Filament\Resources\CatalogItems\CatalogItemResource;
use App\Models\CatalogItem;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/** Una pestaña por catálogo: así se ve y se edita una sola lista a la vez. */
class ManageCatalogItems extends ManageRecords
{
    protected static string $resource = CatalogItemResource::class;

    public function getTabs(): array
    {
        $counts = CatalogItem::query()->toBase()->selectRaw('catalog, count(*) as total')->groupBy('catalog')->pluck('total', 'catalog');

        return collect(Catalog::cases())->mapWithKeys(fn (Catalog $catalog) => [
            $catalog->value => Tab::make(__("ui.catalogs.tabs.{$catalog->value}"))
                ->badge($counts[$catalog->value] ?? 0)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('catalog', $catalog->value)),
        ])->all();
    }

    public function activeCatalog(): Catalog
    {
        return Catalog::tryFrom((string) $this->activeTab) ?? Catalog::cases()[0];
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __("ui.catalogs.help.{$this->activeCatalog()->value}");
    }

    protected function getHeaderActions(): array
    {
        $label = fn () => __('ui.catalogs.add', ['catalog' => mb_strtolower($this->activeCatalog()->getLabel())]);

        return [
            CreateAction::make()->label($label)->modalHeading($label),
        ];
    }
}
