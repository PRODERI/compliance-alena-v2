<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Company;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * "Ver" de un cliente muestra sus usuarios, como en v1 (ClientsUsersLivewire). Los datos del cliente se
 * cambian en "Editar datos del cliente".
 */
class ViewCompany extends ViewRecord
{
    protected static string $resource = CompanyResource::class;

    public function getTitle(): string|Htmlable
    {
        return $this->showsUsers() ? __('ui.companies.users_title', ['name' => $this->company()->name]) : $this->company()->name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->showsUsers() ? __('ui.companies.users_help') : null;
    }

    /** Quien no puede ver los usuarios del cliente (p. ej. el Oficial) sigue viendo la ficha del cliente. */
    public function content(Schema $schema): Schema
    {
        return $this->showsUsers()
            ? $schema->components([$this->getRelationManagersContentComponent()])
            : parent::content($schema);
    }

    private function showsUsers(): bool
    {
        return $this->getRelationManagers() !== [];
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label(__('ui.companies.edit'))->icon(Heroicon::OutlinedPencilSquare)->color('gray'),
        ];
    }

    private function company(): Company
    {
        $record = $this->getRecord();
        assert($record instanceof Company);

        return $record;
    }
}
