<?php

namespace App\Services\ClientViews;

use App\Models\ClientDataView;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * (Re)crea las vistas por cliente activas y borra las inactivas (D10, P12). Solo actúa sobre los nombres
 * registrados en client_data_views: nunca toca otras vistas de la base.
 */
class ClientViewSync
{
    public function supported(): bool
    {
        return $this->db()->getDriverName() === 'mysql';
    }

    /** @return array{created: list<string>, dropped: list<string>} */
    public function sync(): array
    {
        $result = ['created' => [], 'dropped' => []];

        if (! $this->supported()) {
            return $result;
        }

        foreach (ClientDataView::query()->orderBy('view_name')->get() as $view) {
            if ($view->is_active) {
                $this->create($view);
                $result['created'][] = $view->view_name;
            } else {
                $this->drop($view->view_name);
                $result['dropped'][] = $view->view_name;
            }
        }

        return $result;
    }

    public function create(ClientDataView $view): void
    {
        if (! $this->supported()) {
            return;
        }

        $name = $this->name($view->view_name);
        $select = (new ClientViewQuery($this->db()))->select($view->company_id);

        $this->db()->statement("CREATE OR REPLACE SQL SECURITY DEFINER VIEW `{$name}` AS {$select}");
    }

    public function drop(string $viewName): void
    {
        if ($this->supported()) {
            $this->db()->statement('DROP VIEW IF EXISTS `'.$this->name($viewName).'`');
        }
    }

    private function name(string $viewName): string
    {
        if (preg_match(ClientDataView::NAME_PATTERN, $viewName) !== 1) {
            throw new InvalidArgumentException("Nombre de vista no válido: {$viewName}");
        }

        return $viewName;
    }

    private function db(): Connection
    {
        /** @var Connection */
        return DB::connection();
    }
}
