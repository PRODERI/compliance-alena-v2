# Despliegue y corte de v1 a v2 (P10)

**Lo ejecuta una persona.** Ningún agente se conecta al servidor ni a producción. Este documento reúne los pasos; el detalle de la migración de datos está en `docs/migracion-datos.md` y el de las vistas por cliente en `docs/vistas-por-cliente.md`.

## 1. Servidor (staging y producción)

| Requisito | Valor |
|---|---|
| PHP | 8.4 (D5), con `intl`, `zip`, `gd`, `pdo_mysql`, `mbstring`, `bcmath`, `exif` |
| MySQL | 8.0 (producción usa 8.0.42) |
| Node | 22, solo para compilar el front |
| Composer | 2 |
| Procesos | cron del scheduler y un worker de colas (`deploy/cron.txt`, `deploy/supervisor-worker.conf`) |

**`.env` de producción.** Copiar `.env.example` y cambiar:

- **Aplicación:**
  - `APP_ENV=production` y `APP_DEBUG=false`. Con eso se activan HTTPS forzado y la cookie de sesión `Secure`.
  - `APP_KEY`: **el mismo de v1** (D7). Lo copia una persona; sin él dejan de servir los enlaces de firma ya enviados.
  - `APP_URL` con `https://` y `LOG_LEVEL=warning`.
- **Bases de datos:**
  - `DB_*`: base nueva de v2 y un usuario solo para la aplicación (no `root`).
  - `LEGACY_DB_*`: la **copia** restaurada de v1, solo durante el corte.
- **Archivos:** `FILESYSTEM_DISK=s3` y `AWS_*`, el mismo bucket de v1 (los archivos no se copian).
- **Correo:** `MAIL_*` del proveedor real.
- **Integraciones:** `WEBHOOK_ALENA_DILIGENCE` y `WEBHOOK_ALENA_DILIGENCE_TOKEN`, los mismos valores de v1.
- **Respaldos:**
  - `BACKUP_DISKS=s3` (fuera del servidor);
  - `BACKUP_NOTIFICATION_EMAIL`: un correo que alguien lea;
  - `BACKUP_ARCHIVE_PASSWORD`: guardado en el gestor de secretos.
- **Enlaces viejos:** `COMPLIANCE_LEGACY_LINKS_UNTIL` = fecha del corte + 90 días.

**Primer despliegue:**
```bash
deploy/deploy.sh main
php artisan db:seed --force   # roles, permisos, catálogos y categorías: solo crea lo que falta
```

Los siguientes despliegues son solo `deploy/deploy.sh`. El script hace, en orden:
- modo mantenimiento;
- código y dependencias;
- migraciones (al terminar se recrean las vistas por cliente);
- cachés y reinicio de los workers;
- vuelta a línea y verificación de `/up`.

## 2. Staging con copia anonimizada (D9: 2 semanas en paralelo)

1. Restaurar un respaldo de v1 en una base **copia** del servidor de staging.
2. Desplegar v2 en staging, con `APP_ENV=staging` y su propia base, e importar:
   - `php artisan legacy:import`;
   - `php artisan legacy:verify` debe dar **Todo cuadra**.
3. Anonimizar. Hay que poner antes `STAGING_PASSWORD` en el `.env` de staging (mínimo 12 caracteres):
   ```bash
   php artisan staging:anonymize --database=<nombre_de_la_base_de_staging>
   ```
   - Reemplaza nombres, documentos de identidad, correos, teléfonos, direcciones, textos libres, IP y rutas de archivos.
   - Vacía los valores del historial.
   - Conserva IDs, códigos, estados, fechas y relaciones.
   - Todos los usuarios quedan con `STAGING_PASSWORD`. Se entra con `usuarioN@example.test`.
   - Se niega a correr con `APP_ENV=production` o si el nombre de la base no coincide.
   - Ensayo con la copia de producción (2026-11-29): 0 correos, IP, nombres o rutas reales en todas las tablas; tardó ~50 s.
4. Borrar la copia sin anonimizar de v1 del servidor de staging.
5. **Correos en staging:** `MAIL_MAILER=log` (o un buzón de pruebas), para no escribir a direcciones reales.
6. **Checklist manual por rol** (P9): Root, Admin, Standard, Oficial, Operador, Empleados, acoficum y soporte_administrativo.
   - Crear una DD y una DDI completa.
   - Cerrar con concepto y descargar el PDF.
   - Respuesta de IA aprobada y rechazada.
   - Excel de Generar informes y estadísticas.
   - Acta con firma por correo.
   - Ticket de soporte de punta a punta: crear, tomar, responder, resolver y cierre automático.
   - Menú visible según el rol.

**Durante la ventana en paralelo,** v1 sigue en producción y corre los comandos de soporte. En v2 se apagan con `SUPPORT_SCHEDULER_ENABLED=false`, para no mandar correos dobles.

## 3. Día del corte (fin de semana, v1 en mantenimiento)

| Paso | Comando o acción | Listo si… |
|---|---|---|
| 1 | v1: `php artisan down` | v1 muestra mantenimiento |
| 2 | Respaldo completo de v1 (`backup:run` + `mysqldump`); restaurarlo en una base **copia** | el respaldo abre |
| 3 | Copiar `storage/app/support/tickets` de v1 al disco de v2 (`LEGACY_SUPPORT_ATTACHMENTS_DISK`) | 2 adjuntos copiados |
| 4 | En v2: `.env` de producción (§1) con `LEGACY_DB_*` apuntando a la copia | — |
| 5 | `deploy/deploy.sh main` y `php artisan db:seed --force` | `/up` responde |
| 6 | `php artisan legacy:import --dry-run`, luego `php artisan legacy:import` | revisar los avisos |
| 7 | `php artisan legacy:verify --check-files=200` | **Todo cuadra** (código 0). Si no, **no se sigue**: reversa |
| 8 | Avisos: empresa propia (`is_internal`), usuarios que quedaron inactivos, contrapartes "Otros", vista `view_service_finexus` (ver `docs/vistas-por-cliente.md`) | decididos |
| 9 | `php artisan client-views:sync` y el runbook de accesos de las vistas | cada cliente lee su vista |
| 10 | `SUPPORT_SCHEDULER_ENABLED=true` en v2 y quitar el cron de v1 | solo v2 corre el scheduler |
| 11 | Apuntar el dominio a v2 | inicia sesión un usuario de cada rol |
| 12 | Prueba de humo: crear una solicitud, abrir un informe desde un correo viejo, firmar un acta pendiente, crear un ticket | todo responde |

## 4. Primeras 48 horas

- Revisar `storage/logs/laravel.log` y `storage/logs/worker.log` dos veces al día.
- Revisar los trabajos fallidos: `php artisan queue:failed`.
- Respaldo de la primera noche y `php artisan backup:list`.
- Confirmar con Alena Diligence que llegan los webhooks y que la respuesta de IA entra (`/api/operaciones/service-request/ai-response/{code}`).
- Confirmar con los clientes de las vistas que leen sus datos.

## 5. Reversa

v1 queda intacta, con su base congelada desde el paso 1. Volver a v1:

1. Apuntar el dominio de nuevo a v1.
2. En v1: `php artisan up`, y restaurar su cron.
3. Lo que se haya creado en v2 durante la ventana (solicitudes, tickets, actas) se exporta a mano desde v2 (Generar informes y reportes de soporte) y se recarga en v1.

## 6. Después del corte

| Cuándo | Tarea |
|---|---|
| La primera semana | Rotar el `client_secret` de SharePoint en Azure AD (ya no se usa) y la contraseña del usuario remoto de las vistas de v1 |
| A los 90 días (`COMPLIANCE_LEGACY_LINKS_UNTIL`) | Los enlaces de v1 en correos responden "enlace vencido" |
| Tras confirmar el corte | PR que elimina `App\Legacy`, `config/legacy.php`, los comandos `legacy:*` y `LEGACY_*` del `.env` |
| Cuando todos los clientes de vistas tengan su usuario | Borrar el usuario remoto de v1 con host `'%'` |
