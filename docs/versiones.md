# Versiones (P0, verificado el 2026-11-26)

Versiones consultadas en Packagist al arrancar el P0. Antes de subir de versión mayor, revisar la guía de actualización oficial.

## Instaladas

| Paquete | Versión |
|---|---|
| PHP (local y requerido en el servidor) | 8.4 (`"php": "^8.4"`) |
| laravel/framework | 13.44.1 |
| filament/filament | 5.12.0 |
| livewire/livewire | 4.4.10 |
| pestphp/pest | 5.3.7 |
| larastan/larastan | 3.15.0 (nivel 6) |
| laravel/pint | 1.32.3 |
| vite / tailwindcss | ^7 / ^4 |

## Para los paquetes siguientes (vigentes y compatibles con Laravel 13)

| Paquete | Última versión | Requisito | Paquete del plan |
|---|---|---|---|
| spatie/laravel-permission | 8.5.1 | PHP ^8.3, Laravel 12–13 | P2 |
| bezhansalleh/filament-shield | 4.3.1 | Filament 4–5, Laravel 11.28–13 | P2/P3 (opcional) |
| spatie/laravel-activitylog | 5.1.5 | **PHP ^8.4**, Laravel 12–13 | P2 |
| spatie/laravel-backup | 10.5.0 | **PHP ^8.4**, Laravel 12.40–13 | P10 |
| maatwebsite/excel | 4.0.7 | PHP ^8.3, Laravel 12–13 | P4/P6 |
| barryvdh/laravel-dompdf | por confirmar al instalarlo | — | P5/P8 |
| league/flysystem-aws-s3-v3 | 3.35.3 | PHP ^8.0.2 | P4 |

Pest 5, activitylog 5 y backup 10 exigen PHP 8.4: por eso el servidor debe tener 8.4 (decisión D5).

## Notas de compatibilidad
- En Windows, `composer.bat` pasa por `cmd`, que se come el `^`. Usar `~` (`composer require "paquete:~5.12"`) o comillas dobles dentro de PowerShell con `--%`.
- Filament 5 = Filament 4 + Livewire 4. Las acciones están unificadas en `Filament\Actions` y el layout de formularios vive en `Filament\Schemas`.
