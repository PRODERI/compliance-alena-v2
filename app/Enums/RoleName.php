<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Roles de v2. Mismos nombres que roles.name en producción. Salen Contador, Administrativo (D2, D3),
 * Cliente y Management (0 usuarios en producción).
 */
enum RoleName: string implements HasLabel
{
    case Root = 'Root';
    case Admin = 'Admin';
    case Standard = 'Standard';
    case ComplianceOfficer = 'Oficial de Cumplimiento';
    case Operator = 'Operador';
    case Employees = 'Empleados';
    case Acoficum = 'acoficum';
    case SupportAdmin = 'soporte_administrativo';

    public function getLabel(): string
    {
        return match ($this) {
            self::Root => 'Root',
            self::Admin => 'Administrador de cliente',
            self::Standard => 'Usuario de cliente',
            self::ComplianceOfficer => 'Oficial de cumplimiento',
            self::Operator => 'Operador',
            self::Employees => 'Empleados',
            self::Acoficum => 'Acoficum',
            self::SupportAdmin => 'Soporte administrativo',
        };
    }

    /**
     * Permisos de cada rol: matriz role_has_permissions de producción (inventario §4.6) sin los permisos
     * que se eliminan, más service.history (historial de solicitudes, agregado en v1 después del volcado).
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        $actas = [Permission::ActasIndex, Permission::ActasCreate, Permission::ActasEdit, Permission::ActasDelete];
        $clients = [Permission::ClientIndex, Permission::ClientCreate, Permission::ClientEdit];
        $support = [Permission::SupportAgent, Permission::SupportManage, Permission::SupportReports, Permission::SupportSettings];
        $users = [Permission::UsersIndex, Permission::UsersCreate, Permission::UsersEdit, Permission::UsersDestroy];
        $rootUsers = [Permission::RootUserIndex, Permission::RootUserCreate, Permission::RootUserEdit];
        $counterparties = [Permission::CounterpartyTypesIndex, Permission::CounterpartyTypesCreate, Permission::CounterpartyTypesEdit];

        return match ($this) {
            self::Root => [
                Permission::Root, Permission::ComplianceOfficer, Permission::OperatorService,
                Permission::ServiceReport, Permission::ServiceStatistics, Permission::ServiceHistory,
                ...$actas, ...$clients, ...$support, ...$users, ...$rootUsers, ...$counterparties,
            ],
            self::Admin => [
                Permission::Admin, Permission::RootUserIndex, Permission::ServiceRequests,
                Permission::ServiceReport, Permission::ServiceStatistics, ...$users,
            ],
            self::Standard => [Permission::ServiceRequests, Permission::ServiceReport, Permission::ServiceStatistics],
            self::ComplianceOfficer => [
                Permission::ComplianceOfficer, Permission::OperatorService, Permission::ClientIndex,
                Permission::ServiceReport, Permission::ServiceStatistics, ...$actas,
            ],
            self::Operator => [Permission::OperatorService],
            self::Employees => $actas,
            self::Acoficum => [Permission::Acoficum, ...$actas],
            self::SupportAdmin => [
                Permission::OperatorService, Permission::ServiceRequests, Permission::ServiceReport,
                Permission::ServiceStatistics, ...$actas, ...$clients, ...$support,
            ],
        };
    }
}
