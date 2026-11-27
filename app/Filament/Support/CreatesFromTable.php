<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Tables\Table;

/**
 * El botón de crear va en la barra de la tabla, junto al buscador, y no arriba a la derecha de la página:
 * así se encuentra donde está la lista. La página define tableCreateActions() en lugar de getHeaderActions().
 */
trait CreatesFromTable
{
    /** @return array<Action> */
    abstract protected function tableCreateActions(): array;

    public function table(Table $table): Table
    {
        return parent::table($table)->toolbarActions($this->tableCreateActions());
    }
}
