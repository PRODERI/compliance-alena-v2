# Migración de datos v1 → v2 (P7)

Comandos: `php artisan legacy:import` y `php artisan legacy:verify`. Código en `app/Legacy`, configuración en `config/legacy.php`. **Los ejecuta una persona**; ningún agente se conecta a producción.

## Qué hace

| Etapa (`--only=`) | De v1 | A v2 |
|---|---|---|
| `companies` | `companies` (+ JSON `services`) | `companies`, `company_services` |
| `counterparty_types` | `counterparty_types` | `counterparty_types` (conserva `service_types` y `requires_detail` de v2) |
| `users` | `users`, `profiles`, `model_has_roles`, `companies_model_user`, `user_counterparties` | `users`, `profiles`, roles por **nombre**, `company_user`, `user_counterparties`; marca `is_internal` en la empresa de quienes tienen el permiso `root` |
| `service_requests` | `service_requests` (JSON `formats`, `result_document`, `members`, conceptos) | `service_requests`, `service_request_documents`, `service_request_members` |
| `document_reads` | `service_read_documents` | `document_reads` |
| `meetings` | `metting_documents`, `assistants`, `assistant_metting_document`, `metting_document_evidences` | `meeting_*` |
| `activity` | `activity_log` | `activity_log` (cambios en `attribute_changes`, clases de v2) |
| `client_views` | vistas `view_*` de la base (definición) | `client_data_views` (nombre de la vista y empresa de su filtro); las vistas se crean con `client-views:sync`. Ver `docs/vistas-por-cliente.md` |
| `support` | `support_*` (categorías, ajustes, respuestas predefinidas, tickets, mensajes, adjuntos, eventos, tabla de control) | mismas tablas (el esquema es igual); las categorías se emparejan por **nombre** con las sembradas y los tickets y la tabla de control toman el ID de v2 |

- **Idempotente:** `upsert` por ID, y los documentos y miembros se reemplazan por solicitud. Se puede correr las veces que haga falta.
- **No mueve archivos:** guarda las rutas tal cual (mismo bucket). El disco se configura con `LEGACY_DOCUMENTS_DISK`.
- **Conserva** UUID, IDs enteros, códigos, hashes de contraseña, fechas (UTC) y los strings de estado y resultado.
- **Normaliza:**
  - contrapartes contra el catálogo, sin distinguir mayúsculas ("Cliente Ddi" → "Cliente DDI");
  - equivalencias de `config/legacy.php` ("Asesores Externos" → "Asesor Externo");
  - lo que no coincide pasa a "Otros", con el texto original en `counterparty_detail`;
  - textos vacíos → `NULL`; `is_pep` "Sí"/"No" → booleano.
- Guarda la **forma original** de cada archivo (`source_shape`, `source_key`) para reconstruir los JSON de v1 (webhook, vistas por cliente del P12).
- **No migra:**
  - los roles Contador, Administrativo, Cliente y Management; un usuario sin otro rol válido queda **inactivo y se reporta**;
  - las asignaciones de rol huérfanas, que se reportan.
- **Adjuntos de soporte:** en v1 están en el disco `local` del servidor (`storage/app/support/tickets/…`). Una persona copia esa carpeta al disco de v2 con la misma ruta y pone ese disco en `LEGACY_SUPPORT_ATTACHMENTS_DISK` (vacío: se deja `local`). `legacy:verify --check-files` revisa que estén todos.

## Ensayo con la copia de producción (2026-11-28)

Con el volcado del 2026-11-27 restaurado en MySQL 8.0:

| | Resultado |
|---|---|
| Tiempo de `legacy:import` | ~8 s |
| Empresas · usuarios · perfiles | 143 · 246 · 244 |
| Solicitudes (por estado, igual que v1) | 4.846 |
| Archivos de solicitudes · miembros | 25.537 · 169 |
| Actas · asistentes · firmas · evidencias | 962 · 585 · 3.246 · 40 |
| Lecturas · historial | 1.523 · 1.772 |
| Asignaciones de rol huérfanas (H11) | 8, reportadas |
| Usuarios que quedan sin rol | 0 |
| Contrapartes como "Otros" con detalle | 5 (4 son "Beneficiario Final - Cliente") |
| Soporte: tickets · mensajes · adjuntos · eventos · control | 3 · 14 · 2 · 29 · 3 (2026-11-29, P11) |
| `legacy:verify` (2 corridas seguidas) | Todo cuadra |
| `formats`, `result_document` y `members` reconstruidos vs. v1 | 0 diferencias en las 4.846 solicitudes |

## Día del corte (lo ejecuta una persona)

1. v1 en mantenimiento: `php artisan down`.
2. Respaldo completo de v1 (`spatie/laravel-backup` y `mysqldump`). Restaurar el respaldo en una base **copia** (no la de producción viva).
3. En el servidor de v2, en `.env`:
   - `LEGACY_DB_*` → la copia;
   - `LEGACY_DOCUMENTS_DISK` → el disco donde están los archivos (`s3`);
   - `LEGACY_SUPPORT_ATTACHMENTS_DISK` → el disco al que se copió `storage/app/support/tickets` de v1;
   - `APP_KEY` igual al de v1 (D7).
4. `php artisan migrate --force`
5. `php artisan legacy:import --dry-run` y revisar los avisos.
6. `php artisan legacy:import`
7. `php artisan legacy:verify --check-files=200`. Debe terminar en **Todo cuadra** (código 0). Si no, no se hace el cambio de dominio.
8. Revisar los avisos:
   - confirmar la empresa marcada como propia (`companies.is_internal`);
   - decidir qué hacer con los usuarios que quedaron inactivos;
   - revisar las contrapartes que quedaron como "Otros".
9. Vistas por cliente: revisar el aviso de `client_views` (en el ensayo, `view_service_finexus` filtra por una empresa que ya no existe) y seguir el runbook de `docs/vistas-por-cliente.md`.
10. `php artisan permission:cache-reset` y `php artisan optimize`.
11. Apuntar el dominio a v2 (P10).

**Reversa:** v1 queda intacta con su base congelada; volver es apuntar el dominio de nuevo a v1.
