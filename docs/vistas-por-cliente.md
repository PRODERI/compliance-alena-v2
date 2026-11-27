# Vistas de datos por cliente (D10, P12)

Algunos clientes leen sus solicitudes **directamente de la base de datos**, a través de una vista por cliente. v1 tenía dos (`view_service_finexus`, `view_service_solfinanza`) creadas a mano en producción. v2 las recrea con **el mismo contrato** sobre el esquema nuevo.

## Qué hay en v2

- **Tabla `client_data_views`** (nombre de la vista, empresa, activa, notas). La administra Root en *Configuración → Vistas por cliente*. Ningún ID de empresa está en el código.
- **Comando `php artisan client-views:sync`.** Crea o reemplaza las vistas activas y borra las inactivas. Solo toca los nombres registrados en la tabla.
  - Corre solo al final de cada `migrate` (se puede apagar con `CLIENT_VIEWS_SYNC_AFTER_MIGRATE=false`).
  - Crear, editar o borrar una vista desde la pantalla también la aplica en el momento.
- **ETL:** la etapa `client_views` de `legacy:import` lee las vistas de la copia de v1 y registra su nombre y la empresa de su filtro.
- **Contrato** (prueba `tests/Mysql/ClientViewContractTest.php`, corre en CI con MySQL 8.0):
  - las mismas 45 columnas, en el mismo orden y con tipos compatibles (texto, JSON, fecha);
  - el fixture de producción está en `tests/Fixtures/client_view_contract.json`.

## Cómo se calcula cada columna

| Columnas | En v2 |
|---|---|
| Datos de la solicitud (código, evaluado, estado, resultado, fechas…) | Las mismas columnas de `service_requests`. `is_pep` vuelve a `Sí` / `No`. |
| `formats`, `result_document`, `concept_document` | Reconstruidos desde `service_request_documents` con la forma de v1 (`source_shape`, `source_key`). El texto de `result_document` es igual al de v1. |
| `members` | Reconstruido desde `service_request_members`. |
| Proveedor, poligrafía y visita (`provider_*`, `date_of_*`) | `NULL`, como en todas las solicitudes de producción. |
| `supplier_*`, `num_fact*`, `num_siigo`, comentarios al proveedor | `''` en las solicitudes creadas antes de `CLIENT_VIEWS_LEGACY_BLANK_UNTIL` y `NULL` después, como hacía v1. |
| `status_accounting` | `Por facturar` si `date_end_service` es posterior a `CLIENT_VIEWS_BILLING_STATUS_SINCE`; si no, `''`. Es la regla exacta de v1 en las 4.846 solicitudes de producción. |
| `status_payment_supplier` | `''`, como en todas las solicitudes de producción. |

## Ensayo con la copia de producción (2026-11-29)

Se compararon las **1.729 filas** de `view_service_solfinanza` en v2 con los datos de v1, columna por columna.

- **43 de 45 columnas son idénticas** en todas las filas.
- La vista responde en ~0,5 s.

Diferencias conocidas:

- **`formats` y `members`, 190 filas** (594 en toda la base). Son solicitudes de enero a abril de 2026 que v1 guardó así:
  - en `formats`, llaves en `null` para archivos que no se cargaron; v2 no guarda esas llaves;
  - `members` como `null`; v2 devuelve `{}`.
- **`counterparty`, 40 filas.** Es la normalización del P7:
  - 17 por mayúsculas o equivalencias ("Cliente Ddi" → "Cliente DDI");
  - 16 vacías que pasaron a `NULL`;
  - 7 que pasaron a "Otros", con el texto original en `counterparty_detail`.

## Hallazgo: `view_service_finexus` hoy no devuelve nada

Su filtro apunta a una empresa que **ya no existe** en v1. Hay otra empresa con "Finexus" en el nombre, probablemente recreada. Por eso:

- en producción esa vista devuelve **0 filas**;
- el ETL no la registra y deja un aviso.

**Decisión para una persona:**
- si el cliente debe ver sus datos, registrar la vista en v2 con la empresa correcta (*Vistas por cliente → Nueva vista*);
- si no la usa, no se crea.

## Seguridad (lo ejecuta una persona, antes o durante el corte)

Hoy las vistas las lee un usuario MySQL remoto con acceso **desde cualquier host** (`'%'`). Se reemplaza por **un usuario por cliente**:

```sql
-- Por cada vista activa. Usar la IP real del cliente y una contraseña nueva generada por el gestor de secretos.
CREATE USER 'cliente_<nombre>'@'<ip_del_cliente>' IDENTIFIED BY '<contraseña>' REQUIRE SSL;
GRANT SELECT ON <base_v2>.<view_name> TO 'cliente_<nombre>'@'<ip_del_cliente>';

-- Retirar el usuario remoto de v1 cuando todos los clientes usen el suyo.
DROP USER '<usuario_remoto_v1>'@'%';
```

- **Solo `SELECT` sobre su vista.** El usuario no puede ver las tablas: la vista se ejecuta con los permisos de quien la creó (`SQL SECURITY DEFINER`, el usuario con que corre `migrate`). Si ese usuario cambia o se borra, la vista deja de funcionar: correr `php artisan client-views:sync` con el usuario nuevo.
- **Antes de dar acceso,** confirmar con el cliente:
  - quién consume la vista (el cliente o un tercero) y desde qué IP;
  - qué columnas lee de verdad;
  - si usa las rutas de archivos (`formats`, `result_document`), que no sirven sin acceso al almacenamiento.
- **En el corte,** entregar a cada cliente su usuario y contraseña nuevos por un canal seguro y rotar la contraseña del usuario remoto de v1.
- **A mediano plazo:** ofrecer una API de solo lectura con token por cliente y retirar las vistas con fecha acordada.
