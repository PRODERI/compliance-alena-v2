# Compliance Alena v2

Plataforma de PRODERI SAS para gestionar **Debida Diligencia (DD)**, **Debida Diligencia Intensificada (DDI)**, **actas de reunión** con firma por correo y **soporte** (tickets).

Reconstrucción de Compliance Alena v1 sobre **Laravel 13 + Filament 5**. El plan completo está en [`docs/PLAN.md`](docs/PLAN.md).

## Requisitos
- PHP 8.4 con `intl`, `zip`, `gd`, `pdo_mysql`, `mbstring`, `bcmath`, `exif`
- Composer 2, Node 22+
- MySQL 8 (en desarrollo también sirve SQLite)

## Instalación local
```bash
composer setup
```
Copia `.env.example` a `.env`, genera la clave, migra y compila el front. Después ajusta en `.env` la conexión a la base.

## Pruebas
```bash
composer test
```
Corre Pest, Larastan y Pint. Las pruebas usan SQLite en memoria y nunca tocan una base real.

## Documentación
- [`docs/PLAN.md`](docs/PLAN.md): plan de reconstrucción (paquetes P0–P12, modelo de datos, migración desde v1).
- [`docs/versiones.md`](docs/versiones.md): versiones verificadas.
- [`CLAUDE.md`](CLAUDE.md): reglas para agentes de Claude Code.
