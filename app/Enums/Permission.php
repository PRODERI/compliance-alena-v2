<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Capacidades que el código verifica. Mismos nombres que permissions.name en producción (salen contador,
 * administrativo, management y operador.provider.*). Qué rol tiene cada permiso se configura en la
 * aplicación; el código nunca pregunta por el nombre de un rol.
 */
enum Permission: string implements HasLabel
{
    case Root = 'root';
    case Admin = 'admin';
    case ComplianceOfficer = 'Oficial de Cumplimiento';
    case Acoficum = 'acoficum';

    case ServiceRequests = 'service.requests';
    case ServiceReport = 'service.report';
    case ServiceStatistics = 'service.statistics';
    case ServiceHistory = 'service.history';
    case ServiceAudit = 'service.audit';
    case OperatorService = 'operador.service';
    case NotifyNewRequests = 'service.notify.new';

    case ScopeAllRequests = 'service.scope.all';
    case ScopeCompanyRequests = 'service.scope.company';
    case ScopeAssignedCompanies = 'scope.assigned_companies';

    case ClientIndex = 'operador.client.index';
    case ClientCreate = 'operador.client.create';
    case ClientEdit = 'operador.client.edit';

    case UsersIndex = 'users.index';
    case UsersCreate = 'users.create';
    case UsersEdit = 'users.edit';
    case UsersDestroy = 'users.destroy';

    case RootUserIndex = 'root.user.index';
    case RootUserCreate = 'root.user.create';
    case RootUserEdit = 'root.user.edit';

    case CounterpartyTypesIndex = 'root.counterparty_types.index';
    case CounterpartyTypesCreate = 'root.counterparty_types.create';
    case CounterpartyTypesEdit = 'root.counterparty_types.edit';

    case ActasIndex = 'empleados.actas.index';
    case ActasCreate = 'empleados.actas.create';
    case ActasEdit = 'empleados.actas.edit';
    case ActasDelete = 'empleados.actas.delete';

    case SupportAgent = 'support.agent';
    case SupportManage = 'support.manage';
    case SupportReports = 'support.reports';
    case SupportSettings = 'support.settings';

    public function getLabel(): string
    {
        return match ($this) {
            self::Root => 'Administración total',
            self::Admin => 'Administrador de cliente',
            self::ComplianceOfficer => 'Oficial de cumplimiento',
            self::Acoficum => 'Marca Acoficum',
            self::ServiceRequests => 'Crear y ver solicitudes propias',
            self::ServiceReport => 'Generar informes',
            self::ServiceStatistics => 'Ver estadísticas',
            self::ServiceHistory => 'Historial de solicitudes',
            self::ServiceAudit => 'Auditar operadores',
            self::OperatorService => 'Operar solicitudes',
            self::NotifyNewRequests => 'Recibir el aviso de nuevas solicitudes',
            self::ScopeAllRequests => 'Ver solicitudes de todas las empresas',
            self::ScopeCompanyRequests => 'Ver solicitudes de su empresa',
            self::ScopeAssignedCompanies => 'Limitar a las empresas asignadas',
            self::ClientIndex => 'Ver clientes',
            self::ClientCreate => 'Crear clientes',
            self::ClientEdit => 'Editar clientes',
            self::UsersIndex => 'Ver usuarios de la empresa',
            self::UsersCreate => 'Crear usuarios de la empresa',
            self::UsersEdit => 'Editar usuarios de la empresa',
            self::UsersDestroy => 'Desactivar usuarios de la empresa',
            self::RootUserIndex => 'Ver todos los usuarios',
            self::RootUserCreate => 'Crear usuarios',
            self::RootUserEdit => 'Editar usuarios',
            self::CounterpartyTypesIndex => 'Ver tipos de contraparte',
            self::CounterpartyTypesCreate => 'Crear tipos de contraparte',
            self::CounterpartyTypesEdit => 'Editar tipos de contraparte',
            self::ActasIndex => 'Ver actas',
            self::ActasCreate => 'Crear actas',
            self::ActasEdit => 'Editar actas',
            self::ActasDelete => 'Eliminar actas',
            self::SupportAgent => 'Atender tickets de soporte',
            self::SupportManage => 'Gestionar soporte',
            self::SupportReports => 'Reportes de soporte',
            self::SupportSettings => 'Configurar soporte',
        };
    }

    /** Qué permite, en palabras sencillas (lang/es/permissions.php). */
    public function getDescription(): string
    {
        return __("permissions.{$this->name}");
    }
}
