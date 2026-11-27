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

## Resultados (2026-11-27)

**Fuente:** volcado de producción `db_app_compliance` del 2026-11-27 (09:44, hora Colombia), restaurado en un MySQL 8.0 local en Docker (`alena_v1_copia`, solo en `127.0.0.1:3307`). El servidor de origen es **MySQL 8.0.42**. El script corrió sin errores con el cliente `mysql`. Aquí solo hay cifras: el resultado completo no se commitea.

### Volumen

| Qué | Cantidad |
|---|---|
| Solicitudes | **4.846**: 4.620 DD y 226 DDI, de feb-2025 a nov-2026 |
| Lecturas de informes (`service_read_documents`) | 1.523 |
| Actas | **962**: 19 autores, 74 empresas, desde abr-2026 |
| Asistentes / firmas | 585 / 3.246 |
| Evidencias de actas | 40 (todas en **S3**) |
| Usuarios | **246**: 180 activos, 66 inactivos |
| Empresas | 143 (todas activas) |
| Asignaciones empresa ↔ usuario (`companies_model_user`) | 42 (19 usuarios) |
| Soporte | 3 tickets, 14 mensajes, 29 eventos, 2 adjuntos (disco `local`), 6 categorías |
| Actividad (`activity_log`) | 1.772 |
| Poligrafía, vetting, proveedores, segmentaciones | **0 filas** |
| Trabajos en cola / fallidos | 0 / 0 |

### Confirmaciones del plan
- **Solo hay DD y DDI.** Ninguna solicitud de otros servicios: el ETL no tiene que excluir nada por tipo.
- **D2 (proveedores):** todas las columnas de proveedor, poligrafía y visita están vacías en las 4.846 filas. Se pueden eliminar sin perder datos.
- **D3 (contabilidad):** 1.479 solicitudes están en `Por facturar` (las marca la app al cerrar), **ninguna** en `Facturado`, y `num_fact` y `num_siigo` están vacíos. La contabilidad nunca se usó: se elimina sin perder nada.
- **Roles sin usuarios:** `Contador`, `Administrativo`, `Cliente` y `Management` tienen 0 usuarios. No hay usuarios que queden "inactivos y sin rol" por D2/D3. Cada usuario tiene exactamente un rol.
- **Respuesta IA:** 0 solicitudes con `ai_response`. La función todavía no se usa en producción, así que no hay datos de IA que migrar (el contrato del endpoint se conserva igual).
- **El resultado `Para revisión`** no aparece en ninguna fila, como era de esperar: la columna no lo admite (§1.3 del plan). `Favorable con observación` sí se usa (153 filas) y **debe quedar** en el enum.

### Hallazgos nuevos que cambian el plan

| # | Hallazgo | Impacto |
|---|---|---|
| H1 | **Dos vistas de base de datos no documentadas** (`view_service_finexus`, `view_service_solfinanza`): cada una expone las solicitudes de **una empresa cliente**, con todas las columnas de `service_requests`. Su `DEFINER` es un usuario remoto con acceso **desde cualquier host** (`'%'`). Indica que esos clientes (o un tercero) leen la base de producción directamente. | **D10: no se usan** (2026-11-29). v2 no las recrea. **Seguridad:** el usuario remoto con host `'%'` se retira junto con v1. |
| H2 | **`companies.services` guarda los servicios contratados con su tarifa**: un objeto `{"Debida Diligencia": precio, "Debida Diligencia Intensificada": precio}` en 44 empresas (las otras 99 están en `NULL`). | **Corrige §3 del plan:** `services` **se conserva**; define qué tipos de servicio ve cada empresa al crear una solicitud. En v2: tabla `company_services` (empresa, tipo de servicio, tarifa) o columna JSON validada. `type_of_test` (38 empresas, tarifas de pruebas de poligrafía) sí se elimina. |
| H3 | **Las fechas se guardan en UTC.** La última actualización del volcado es 14:43 y el volcado se tomó a las 09:44 hora Colombia (14:44 UTC). | v2: `APP_TIMEZONE=UTC` para guardar; mostrar en `America/Bogota` en la interfaz. Confirmar en el `.env` de v1. |
| H4 | **Nadie tiene 2FA activo** (0 usuarios). **Ningún usuario tiene el correo verificado** (`email_verified_at` vacío en los 246). | No hay secretos 2FA que migrar. **No activar** la verificación de correo en v2, o marcar los correos como verificados en el ETL, para no bloquear a todos en el primer inicio de sesión. |
| H5 | **Firmas de actas pendientes:** 1.377, de las cuales **29** tienen menos de 30 días (sus enlaces siguen vivos). Las otras 1.348 ya vencieron. | Confirma D7: hay que conservar el `APP_KEY` para esas 29 firmas. Las vencidas pueden reenviarse desde v2. |
| H6 | **La DDI aparece de dos formas:** 226 solicitudes **creadas** como DDI (`type_service`, sin `intensified_at`) y 17 DD **escaladas** a estado `Intensificada` (con `intensified_at`). | Los enums de v2 deben modelar ambas: `ServiceType::Ddi` y el estado `Intensificada` son conceptos distintos. Los reportes no deben mezclarlos. |
| H7 | **Contraparte en texto libre con variantes:** 101 vacías, `Asesores Externos` (17), `Beneficiario Final - Cliente` (4), `Otro` (3), `Aliados Comerciales` (1), además de diferencias de mayúsculas (`Cliente Ddi`, `Prepago De Obligacion`). El catálogo de producción tiene **16 tipos** (incluye `Fidelizados` y `Propietario de Vehiculos Vinculados`, que no están en el repo). | ETL: tabla de equivalencias hacia el nombre del catálogo (`Asesores Externos` → `Asesor Externo`, `Otro` → `Otros`, etc.) y `NULL` para las vacías. Sembrar el catálogo de v2 desde producción, no desde el seeder del repo. |
| H8 | **Rechazos y cancelaciones sin operador:** 169 `Rechazada` y 12 `Cancelada por el cliente` no tienen `user_operador_id`. | `user_operador_id` nullable en v2. Las transiciones *rechazar* y *cancelar* desde `Pendiente` no exigen operador asignado. |
| H9 | **Forma de los archivos:** `formats` guarda **15.684 rutas relativas** en objetos `{clave_de_carga: ruta}` (formato de subida de Filament), con algunas claves en forma de texto, arreglo o `NULL`, y 11 solicitudes con `formats` en forma de arreglo. `result_document`: 1.345 arreglos JSON con **8.251 rutas** (unas 6 por solicitud) y 134 rutas sueltas; **ninguna URL externa**. `concept_document`: 12 rutas; concepto manual: 3. | El P7 debe normalizar las 4 formas de `formats` y las 2 de `result_document`. Son unos **24.000 documentos** en `service_request_documents`, todos rutas relativas en el mismo disco (sin copiar archivos). |
| H10 | **`members`:** 2.628 objetos del repetidor de Filament (solo 94 con datos), 1.624 arreglos vacíos y 594 `NULL`. | Solo **94 solicitudes** tienen miembros reales que migrar. |
| H11 | **8 asignaciones de rol huérfanas** (`model_has_roles` apunta a usuarios que ya no existen). | El ETL las ignora y las reporta. |
| H12 | Producción usa **MySQL 8.0.42**. | v2 debe funcionar en MySQL 8.0 (no depender de funciones exclusivas de 8.4). CI y pruebas del ETL con 8.0. |

### Usuarios por rol (producción)

| Rol | Usuarios | Inactivos | `users.operador` |
|---|---|---|---|
| Standard | 174 | 39 | 1 |
| Admin | 50 | 22 | 1 |
| Empleados | 10 | 2 | 7 |
| Oficial de Cumplimiento | 9 | 2 | 6 |
| Operador | 4 | 1 | 2 |
| acoficum | 3 | 0 | 8 |
| Root | 3 | 0 | 2 |
| soporte_administrativo | 1 | 0 | 9 |
| Cliente, Contador, Administrativo, Management | 0 | — | — |

La matriz completa rol → permiso (96 filas) está en la sección 4.6 del resultado. El P2 la usa como fuente del `PermissionSeeder`. Ningún usuario tiene permisos directos.

### D10 · Vistas por cliente — revisado: **no se usan** (2026-11-29)

> **Revisado el 2026-11-29: no se usan.** v2 no las recrea; el paquete P12 se retiró. Desaparecen al apagar v1. Lo que sigue es el análisis original.

Las dos vistas tienen una **lista fija de 45 columnas** de `service_requests`, en este orden:

`id, user_operador_id, user_id, provider_visit_id, provider_polygraphy_id, code, type_service, name_of_the_evaluated, identification_number, type_document, person_type, counterparty, workstation, phone_1, phone_2, address, city, customer_comment, operador_comment, supplier_comment, operador_to_supplier_comment, operador_to_customer_comment, formats, members, result, is_pep, result_document, supplier_result_document, supplier_status, date_of_polygraphy, date_of_polygraphy_finalized, date_of_visit, date_of_visit_finalized, num_fact_supplier, num_fact, date_modify_num_fact, num_siigo, date_modify_num_siigo, status_accounting, status_payment_supplier, status, date_end_service, created_at, updated_at, concept_document`

No incluyen las columnas agregadas después (IA, DDI, contacto, `observacion`, `num_consult`, concepto manual). Sí incluyen **16 columnas que v2 elimina** (proveedor, poligrafía, visita y contabilidad) y tres JSON (`formats`, `members`, `result_document`) que v2 normaliza en tablas.

**Diseño acordado para v2 (paquete nuevo P12 del plan):**
1. **Contrato idéntico.** v2 crea vistas con **los mismos nombres, las mismas 45 columnas, en el mismo orden y con tipos compatibles**, construidas sobre el esquema nuevo:
   - columnas que v2 elimina → constantes con el valor que siempre tuvieron en producción (`NULL` o `''`; `status_accounting` = `''`);
   - `formats`, `members` y `result_document` → JSON reconstruido desde las tablas normalizadas **con la misma forma de v1** (`JSON_OBJECTAGG`/`JSON_ARRAYAGG`);
   - filtro por empresa como en v1 (`users.company_id`).
2. **Configurable, sin IDs en el código.** Cada vista se define por nombre de vista ↔ empresa en una tabla de configuración que administra Root. Un comando `client-views:sync` (re)crea las vistas; también corre tras cada migración.
3. **Test de contrato.** Una prueba compara nombres, orden y tipos de las 45 columnas contra un fixture tomado de producción, y valida con datos de ejemplo que el JSON reconstruido tiene la forma de v1. Si una migración futura rompe el contrato, el CI falla.
4. **Seguridad (lo hace una persona, idealmente ya en v1):** reemplazar el usuario remoto actual (`'%'`, cualquier host) por **un usuario por cliente**, con `SELECT` **solo sobre su vista**, restringido a las IP de origen del cliente y con TLS obligatorio (`REQUIRE SSL`). En el corte, la contraseña se rota.
5. **Pendiente de averiguar (antes del P12):** quién consume cada vista (el cliente o un tercero), **qué columnas lee realmente** y desde qué IP. Si solo lee algunas, el contrato puede reducirse. Las rutas de `result_document` y `formats` no sirven sin acceso al almacenamiento: confirmar si las usan.
6. **A mediano plazo:** ofrecer una API de solo lectura autenticada por cliente (token, URLs firmadas para los documentos) y retirar las vistas con fecha acordada con cada cliente.

### Datos de la tabla del paso 3 (pendientes de una persona)
Versión de PHP del servidor, `STORAGE`/`FILESYSTEM_DISK` (las evidencias en S3 indican que S3 está en uso), bucket y región, scheduler y worker activos, API de contrapartes, destinatarios de correos y los consumidores de las vistas (D10, punto 5).
