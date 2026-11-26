# P1 · Inventario de producción (v1)

**Lo ejecuta una persona con acceso al servidor.** Los agentes no se conectan a producción.

El objetivo es medir qué hay realmente en la base de producción de v1 antes de diseñar el esquema v2 (P2) y el ETL (P7). Responde preguntas como cuántas solicitudes no son DD, si hay datos contables o de proveedores, qué forma tienen los archivos guardados, cuántos usuarios quedan sin rol y cuántas firmas de actas siguen pendientes.

El script **solo devuelve cifras y valores de catálogo** (estados, roles, tipos, nombres de columnas). No devuelve nombres, correos, identificaciones, rutas de archivo ni contenido de solicitudes.

---

## Paso 1 · Preparar una copia (no usar producción viva)

1. Tomar el respaldo más reciente (el que genera `spatie/laravel-backup` a las 20:00, o un `mysqldump` nuevo).
2. Restaurarlo en un MySQL que **no sea el de producción**, en una base nueva, por ejemplo `compliance_alena_inventario`.

```powershell
mysql -h HOST_DE_LA_COPIA -u USUARIO -p -e "CREATE DATABASE compliance_alena_inventario CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```
```powershell
cmd /c "mysql -h HOST_DE_LA_COPIA -u USUARIO -p compliance_alena_inventario < respaldo.sql"
```

## Paso 2 · Correr el script

Desde la raíz de este repositorio:

```powershell
cmd /c "mysql -h HOST_DE_LA_COPIA -u USUARIO -p --table compliance_alena_inventario < database\legacy\inventario-v1.sql > inventario-resultado.txt"
```
En Linux o macOS: `mysql -h HOST -u USUARIO -p --table compliance_alena_inventario < database/legacy/inventario-v1.sql > inventario-resultado.txt`.

- El script corre dentro de una transacción **`READ ONLY`**: MySQL rechaza cualquier escritura (error 1792). Se probó contra la base local de v1: 52 consultas sin errores y la escritura quedó bloqueada.
- Tarda segundos. Si alguna sección da error (por ejemplo, porque en producción falta una tabla), anotar cuál y seguir: el resto del resultado sirve igual.
- `inventario-resultado.txt` está en `.gitignore`: **no se commitea**.

## Paso 3 · Datos que no están en la base (completar a mano)

Se leen en el servidor de producción. **No copiar los valores secretos**; solo lo que pide cada fila.

| Dato | Dónde mirarlo | Respuesta |
|---|---|---|
| Versión de PHP del servidor | `php -v` | |
| Versión de MySQL | sección 0.1 del resultado | |
| `APP_TIMEZONE` de v1 (el valor, no es secreto) | `.env` de v1 | |
| `STORAGE` de v1 (`local`, `s3`, `SharePoint` o `SharePoint_PA`) | `.env` de v1 | |
| `FILESYSTEM_DISK` de v1 | `.env` de v1 | |
| ¿Hay bucket S3? Nombre y región (no las claves) | `.env` de v1 | |
| ¿`APP_KEY` de v1 está respaldado en un lugar seguro? (sí/no; **no** copiarlo aquí) | gestor de secretos | |
| ¿El scheduler (`schedule:run`) y el worker de colas están activos? | crontab / supervisor | |
| ¿La API de contrapartes tiene HTTPS? ¿se usa? (pregunta abierta §7) | responsable del negocio | |
| ¿Quién recibe cada correo de la solicitud? (pregunta abierta §7) | responsable del negocio | |

## Paso 4 · Revisar y entregar

1. Abrir `inventario-resultado.txt` y comprobar que **no** contiene datos personales (solo debería tener cifras, estados, nombres de roles, permisos, tipos de contraparte y columnas). Si aparece algo personal, borrarlo y avisar en el PR.
2. Pasar el archivo y la tabla del paso 3 a quien lleve el plan. Con eso, un agente completa la sección **Resultados** de abajo en un PR y ajusta el P2 y el P7.

---

## Qué mide cada sección y para qué sirve

| Sección | Qué mide | Decisión o paquete que alimenta |
|---|---|---|
| 0 | Versión de MySQL, zona horaria del servidor, `sql_mode`, últimas migraciones | P0/P10 (compatibilidad), P2 (¿producción está al día con el repo?) |
| 1, 1.1 | Filas por tabla; tablas creadas a mano que no están en el repo | Tamaño del ETL (P7); estructura no documentada |
| 2.1, 2.2 | `enum` y columnas reales de las tablas clave | P2: detectar diferencias con las migraciones (p. ej. el `enum` de `result` sin `Para revisión`) |
| 3.1–3.8 | Solicitudes por tipo, estado, resultado, PEP, IA, persona, documento, contraparte | P2 (valores exactos de los enums); P7 (cuántas no son DD y se excluyen) |
| 3.9–3.11 | Filas con datos en columnas que v2 elimina (proveedor, poligrafía, visita, contabilidad) | Confirma D2/D3: cuánta historia queda solo en el respaldo |
| 3.12 | Solicitudes DDI y documentos adicionales | P5, P7 |
| 3.13–3.18 | Forma de `result_document`, `concept_document`, `formats` y `members` | P7: normalización a `service_request_documents` y `service_request_members` |
| 3.19 | Códigos duplicados, usuarios u operadores inexistentes | P7: limpieza previa al ETL |
| 4.1–4.5 | Usuarios activos, con 2FA, por rol; usuarios que solo tienen Contador/Administrativo | P3 (2FA), P7 (usuarios que quedan inactivos y sin rol) |
| 4.6–4.7 | Matriz rol → permiso y permisos directos | P2: `PermissionSeeder` |
| 4.8–4.11 | Empresas, asignaciones a oficiales, tipos de contraparte y huérfanos | P3, P7 |
| 5.1–5.5 | Actas por estado, firmas pendientes (y de los últimos 30 días), evidencias por disco | P8; D7 (enlaces de firma vivos que dependen del `APP_KEY`) |
| 6.1–6.6 | Tickets por estado y prioridad, adjuntos por disco y tamaño, claves de ajustes | P11, P7 |
| 7.1–7.2 | Actividad por tipo de modelo; trabajos pendientes en cola | P7 (mapear `subject_type`); P10 (vaciar la cola antes del corte) |

---

## Resultados

*Pendiente.* Se completa con el resultado del paso 2 y la tabla del paso 3.
