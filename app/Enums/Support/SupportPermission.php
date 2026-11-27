<?php

namespace App\Enums\Support;

use App\Enums\Permission;

/** Permisos del módulo de soporte (nombres del enum Permission). Los clientes NO necesitan permiso. */
final class SupportPermission
{
    public const AGENT = Permission::SupportAgent->value;

    public const MANAGE = Permission::SupportManage->value;

    public const REPORTS = Permission::SupportReports->value;

    public const SETTINGS = Permission::SupportSettings->value;

    /** @return array<mixed> */
    public static function all(): array
    {
        return [self::AGENT, self::MANAGE, self::REPORTS, self::SETTINGS];
    }
}
