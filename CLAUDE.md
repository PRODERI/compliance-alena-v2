# CLAUDE.md — Compliance Alena v2

Guía para agentes. Léela completa antes de tocar código.

## 1. Qué es
Reconstrucción desde cero de Compliance Alena (PRODERI SAS). Producto: **Debida Diligencia (DD)**, **DDI**, **Actas de reunión** y **Soporte (tickets)**. Idioma del producto y del equipo: **español** (UI, commits, PRs, comentarios).

- Plan maestro: [`docs/PLAN.md`](docs/PLAN.md). Define los paquetes P0–P12, el modelo de datos, el ETL y las decisiones D1–D10 (todas resueltas). **Trabaja siempre dentro de un paquete del plan.**
- Versiones: [`docs/versiones.md`](docs/versiones.md).
- Referencia funcional: el repositorio **v1** `compliance-alena` (solo lectura). Cada paquete del plan dice qué archivos de v1 leer.

Stack: PHP 8.4 · Laravel 13 · Filament 5 (Livewire 4, Tailwind 4) · MySQL (producción) · Pest 5 · Larastan · Pint.

## 2. Arquitectura (resumen; detalle en docs/PLAN.md §2)
- Un solo panel Filament en `/` (`app/Providers/Filament/AppPanelProvider.php`). Navegación y datos según permiso.
- **La lógica vive en `app/Actions`**; Filament solo arma formularios y tablas y llama Actions. Cada cambio de estado de una solicitud pasa por **una** Action que valida la transición, registra actividad y despacha correos/webhook.
- **Nada hardcodeado: todo dinámico y configurable** (decisión del responsable, 2026-11-27).
  - **Catálogos de negocio en base de datos** (`catalog_items`, enum `App\Enums\Catalog` con los nombres de catálogo): tipos de servicio, resultados, tipos de documento y de persona, identificación de empresas, documentos que carga el cliente, roles de miembros, modalidades y tipos de asistente de actas. Selects, validaciones, etiquetas, colores y valores por defecto salen de `CatalogItem` (`options()`, `values()`, `labelFor()`, `colorFor()`, `defaultValue()`, `setting()`), nunca de listas en el código.
  - **Roles y su matriz de permisos en base de datos**, editables por Root. Los seeders son idempotentes y **solo crean lo que falta**: nunca pisan lo editado en la app.
  - **Se autoriza por permiso, nunca por nombre de rol** (`checkPermissionTo`, policies). El alcance de datos también es un permiso (`service.scope.all`, `service.scope.company`, `scope.assigned_companies`).
  - **Enums solo para lo que el código necesita conocer**: estados del flujo con transiciones (`ServiceRequestStatus`, `AiResponseStatus`, `MeetingSignatureStatus`), capacidades (`Permission`), nombres de catálogo y archivos del sistema (`ServiceRequestDocumentKind`). Respaldados por **los mismos strings de v1**.
- Autorización por **Policy/permiso**, nunca por nombre de rol en vistas o controladores.
- Archivos solo mediante el servicio de almacenamiento de documentos (`local` o `s3`) y **URLs firmadas temporales**. Nunca exponer rutas de archivo en una URL.
- `routes/web.php` solo tiene rutas públicas firmadas (firma de actas, documentos enviados por correo) y las rutas *legacy* de compatibilidad.

## 3. Pruebas
- `composer test` = Pest + Larastan (nivel 6) + Pint `--test`. Debe pasar antes de cada PR.
- Las pruebas usan **SQLite en memoria** (`phpunit.xml`). `tests/TestCase.php` aborta si la base no es `:memory:` o no termina en `_test`: **no lo desactives**.
- Usa las funciones de `Pest\Laravel` (`get()`, `actingAs()`…) en lugar de `$this->` para que Larastan entienda los tipos.
- Cada Action con test; cada Resource con tests de acceso por rol (puede/no puede, alcance de datos).
- Front: `npm run build` sin errores.

## 4. Comandos (Windows + Herd)
El sitio local es `https://compliance-alena-v2.test`, aislado en PHP 8.4 (`herd isolate 8.4`). En la terminal usa el PHP 8.4 de Herd:
```powershell
$env:PATH = "C:\Users\Admin\.config\herd\bin\php84;" + $env:PATH
composer test
php vendor/bin/pest --filter=NombreDelTest
```
`composer.bat` se come el `^`: usa `~` al requerir paquetes (`composer require "vendor/paquete:~1.2"`).

## 5. Convenciones
- **Git**: nunca commitear en `main`. Un PR por paquete del plan, rama `feat/<paquete>-<tema>` (p. ej. `feat/p2-dominio`), merge commit.
- **Commits** en español, estilo convencional: `tipo(alcance): resumen en minúscula`, cuerpo con el porqué y la línea de coautoría que indique el entorno.
- **PR**: paquete y alcance, archivos de v1 leídos y qué comportamiento se replicó o cambió (con referencia a `docs/PLAN.md` §1.3), tests, capturas por rol, riesgos. Si algo requiere decisión humana, arriba del todo.
- **Código**: mínimo y directo; sin comentarios obvios, sin código comentado, sin `// TODO` sin dueño.
- **Antes de usar una API de Filament o Laravel**, revisa la documentación de la versión instalada (Filament 5 cambió namespaces: `Filament\Actions`, `Filament\Schemas`).

## 6. Seguridad y datos
- No leas ni imprimas `.env`. Las variables se documentan en `.env.example`, sin valores reales.
- Nada de correos, contraseñas, IDs ni datos de clientes reales en código, seeders, tests, commits o PRs. Seeders sin contraseñas fijas.
- **Producción la toca una persona.** Los agentes preparan comandos y checklists; no ejecutan nada contra producción.
- La conexión `legacy` (ETL) apunta a una **copia** de la base v1, nunca a producción.
- En producción, v2 usa el **mismo `APP_KEY`** y el mismo `APP_TIMEZONE` que v1 (decisión D7): los copia una persona.
