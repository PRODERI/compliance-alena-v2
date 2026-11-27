<?php

namespace App\Filament\Resources\CatalogItems\Pages;

use App\Enums\Catalog;
use App\Filament\Resources\CatalogItems\CatalogItemResource;
use App\Models\CatalogItem;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/** Una pestaña por catálogo, en columna a la izquierda como en v1: se ve y se edita una sola lista a la vez. */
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

    public function content(Schema $schema): Schema
    {
        $tabs = $this->getTabsContentComponent();
        assert($tabs instanceof Tabs);

        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 3, '2xl' => 4])->schema([
                $tabs->vertical()->columnSpan(['lg' => 1]),
                Group::make([
                    RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
                    EmbeddedTable::make(),
                    RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
                ])->columnSpan(['lg' => 2, '2xl' => 3]),
            ]),
        ]);
    }

    public function activeCatalog(): Catalog
    {
        return Catalog::tryFrom((string) $this->activeTab) ?? Catalog::cases()[0];
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __("ui.catalogs.help.{$this->activeCatalog()->value}");
    }

    /** "Agregar" va en la barra de la tabla, junto al buscador de la lista que se está viendo. */
    public function table(Table $table): Table
    {
        $label = fn () => __('ui.catalogs.add', ['catalog' => mb_strtolower($this->activeCatalog()->getLabel())]);

        return parent::table($table)->toolbarActions([
            CreateAction::make()->label(__('ui.catalogs.add_short'))->modalHeading($label)->icon(Heroicon::OutlinedPlus),
        ]);
    }
}
