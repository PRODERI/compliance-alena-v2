-- =============================================================================
-- P1 · Inventario de la base v1 (Compliance Alena) — SOLO LECTURA
-- =============================================================================
-- Ejecutar SOLO contra una COPIA RESTAURADA del respaldo de producción, nunca
-- contra producción viva. Guía: docs/inventario-produccion.md
--
--   mysql -h HOST -u USUARIO -p --table NOMBRE_DE_LA_COPIA < database/legacy/inventario-v1.sql > inventario-resultado.txt
--   (en PowerShell, envolver el comando en: cmd /c "...")
--
-- Todo corre dentro de una transacción READ ONLY: si alguna sentencia intentara
-- escribir, MySQL la rechaza. Solo devuelve conteos, valores de catálogo
-- (estados, roles, tipos) y la estructura de las tablas. NO devuelve nombres,
-- correos, identificaciones, rutas de archivo ni contenido de solicitudes.
-- =============================================================================

SET SESSION TRANSACTION READ ONLY;
START TRANSACTION READ ONLY;

-- -----------------------------------------------------------------------------
-- 0. Servidor y base
-- -----------------------------------------------------------------------------
SELECT '0.1 servidor' AS seccion, VERSION() AS mysql, @@global.time_zone AS tz_global,
       @@session.time_zone AS tz_sesion, @@sql_mode AS sql_mode, DATABASE() AS base;

SELECT '0.2 ultimas migraciones' AS seccion, id, migration, batch
FROM migrations ORDER BY id DESC LIMIT 10;

-- -----------------------------------------------------------------------------
-- 1. Filas por tabla (conteo exacto de las tablas que importan)
-- -----------------------------------------------------------------------------
SELECT '1 filas por tabla' AS seccion, t.tabla, t.filas FROM (
              SELECT 'companies' AS tabla, COUNT(*) AS filas FROM companies
    UNION ALL SELECT 'users', COUNT(*) FROM users
    UNION ALL SELECT 'profiles', COUNT(*) FROM profiles
    UNION ALL SELECT 'companies_model_user', COUNT(*) FROM companies_model_user
    UNION ALL SELECT 'roles', COUNT(*) FROM roles
    UNION ALL SELECT 'permissions', COUNT(*) FROM permissions
    UNION ALL SELECT 'model_has_roles', COUNT(*) FROM model_has_roles
    UNION ALL SELECT 'model_has_permissions', COUNT(*) FROM model_has_permissions
    UNION ALL SELECT 'role_has_permissions', COUNT(*) FROM role_has_permissions
    UNION ALL SELECT 'counterparty_types', COUNT(*) FROM counterparty_types
    UNION ALL SELECT 'user_counterparties', COUNT(*) FROM user_counterparties
    UNION ALL SELECT 'service_requests', COUNT(*) FROM service_requests
    UNION ALL SELECT 'service_read_documents', COUNT(*) FROM service_read_documents
    UNION ALL SELECT 'polygraph_requests', COUNT(*) FROM polygraph_requests
    UNION ALL SELECT 'vetting_requests', COUNT(*) FROM vetting_requests
    UNION ALL SELECT 'provider', COUNT(*) FROM provider
    UNION ALL SELECT 'segmentations', COUNT(*) FROM segmentations
    UNION ALL SELECT 'metting_documents', COUNT(*) FROM metting_documents
    UNION ALL SELECT 'metting_document_statuses', COUNT(*) FROM metting_document_statuses
    UNION ALL SELECT 'assistants', COUNT(*) FROM assistants
    UNION ALL SELECT 'assistant_metting_document', COUNT(*) FROM assistant_metting_document
    UNION ALL SELECT 'metting_document_evidences', COUNT(*) FROM metting_document_evidences
    UNION ALL SELECT 'support_categories', COUNT(*) FROM support_categories
    UNION ALL SELECT 'support_settings', COUNT(*) FROM support_settings
    UNION ALL SELECT 'support_canned_responses', COUNT(*) FROM support_canned_responses
    UNION ALL SELECT 'support_tickets', COUNT(*) FROM support_tickets
    UNION ALL SELECT 'support_ticket_messages', COUNT(*) FROM support_ticket_messages
    UNION ALL SELECT 'support_ticket_attachments', COUNT(*) FROM support_ticket_attachments
    UNION ALL SELECT 'support_ticket_events', COUNT(*) FROM support_ticket_events
    UNION ALL SELECT 'support_attention_log', COUNT(*) FROM support_attention_log
    UNION ALL SELECT 'activity_log', COUNT(*) FROM activity_log
    UNION ALL SELECT 'jobs (pendientes)', COUNT(*) FROM jobs
    UNION ALL SELECT 'failed_jobs', COUNT(*) FROM failed_jobs
) t;

-- Tablas que existen en la base y no están en la lista anterior (cambios hechos a mano en producción).
SELECT '1.1 tablas no esperadas' AS seccion, TABLE_NAME AS tabla, TABLE_ROWS AS filas_aprox
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME NOT IN ('companies','users','profiles','companies_model_user','roles','permissions',
    'model_has_roles','model_has_permissions','role_has_permissions','counterparty_types','user_counterparties',
    'service_requests','service_read_documents','polygraph_requests','vetting_requests','provider','segmentations',
    'metting_documents','metting_document_statuses','assistants','assistant_metting_document','metting_document_evidences',
    'support_categories','support_settings','support_canned_responses','support_tickets','support_ticket_messages',
    'support_ticket_attachments','support_ticket_events','support_attention_log','activity_log','jobs','failed_jobs',
    'job_batches','cache','cache_locks','sessions','password_reset_tokens','personal_access_tokens','migrations');

-- -----------------------------------------------------------------------------
-- 2. Estructura real (para detectar diferencias con las migraciones del repo)
-- -----------------------------------------------------------------------------
SELECT '2.1 columnas enum' AS seccion, TABLE_NAME AS tabla, COLUMN_NAME AS columna, COLUMN_TYPE AS tipo
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE = 'enum'
ORDER BY TABLE_NAME, COLUMN_NAME;

SELECT '2.2 columnas de tablas clave' AS seccion, TABLE_NAME AS tabla, COLUMN_NAME AS columna,
       COLUMN_TYPE AS tipo, IS_NULLABLE AS nulo, COLUMN_DEFAULT AS por_defecto
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('service_requests','users','companies','metting_documents','assistant_metting_document',
                     'counterparty_types','support_tickets')
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- -----------------------------------------------------------------------------
-- 3. Solicitudes de servicio
-- -----------------------------------------------------------------------------
SELECT '3.1 tipo de servicio' AS seccion, type_service, COUNT(*) AS filas,
       MIN(created_at) AS primera, MAX(created_at) AS ultima
FROM service_requests GROUP BY type_service ORDER BY filas DESC;

SELECT '3.2 tipo x estado' AS seccion, type_service, status, COUNT(*) AS filas
FROM service_requests GROUP BY type_service, status ORDER BY type_service, filas DESC;

SELECT '3.3 resultado' AS seccion, result, COUNT(*) AS filas FROM service_requests GROUP BY result ORDER BY filas DESC;
SELECT '3.4 es PEP' AS seccion, is_pep, COUNT(*) AS filas FROM service_requests GROUP BY is_pep;
SELECT '3.5 respuesta IA' AS seccion, ai_response_status, COUNT(*) AS filas,
       SUM(ai_response IS NOT NULL) AS con_json FROM service_requests GROUP BY ai_response_status;
SELECT '3.6 tipo de persona' AS seccion, person_type, COUNT(*) AS filas FROM service_requests GROUP BY person_type;
SELECT '3.7 tipo de documento' AS seccion, type_document, COUNT(*) AS filas FROM service_requests GROUP BY type_document;
SELECT '3.8 contraparte' AS seccion, counterparty, COUNT(*) AS filas FROM service_requests GROUP BY counterparty ORDER BY filas DESC;

-- Columnas que v2 elimina (D2 proveedores, D3 contabilidad, servicios viejos): ¿cuántas filas tienen dato?
SELECT '3.9 columnas que se eliminan (filas con dato)' AS seccion,
       SUM(provider_visit_id IS NOT NULL)                      AS provider_visit_id,
       SUM(provider_polygraphy_id IS NOT NULL)                 AS provider_polygraphy_id,
       SUM(date_of_polygraphy IS NOT NULL OR date_of_polygraphy_finalized IS NOT NULL) AS fechas_poligrafia,
       SUM(date_of_visit IS NOT NULL OR date_of_visit_finalized IS NOT NULL)           AS fechas_visita,
       SUM(COALESCE(supplier_status, '') <> '')                AS supplier_status,
       SUM(COALESCE(supplier_result_document, '') <> '')       AS supplier_result_document,
       SUM(COALESCE(supplier_comment, '') <> '' OR COALESCE(operador_to_supplier_comment, '') <> '') AS comentarios_proveedor,
       SUM(COALESCE(num_fact_supplier, '') <> '')              AS num_fact_supplier,
       SUM(COALESCE(status_payment_supplier, '') <> '')        AS status_payment_supplier,
       SUM(COALESCE(status_accounting, '') <> '')              AS status_accounting,
       SUM(COALESCE(num_fact, '') <> '')                       AS num_fact,
       SUM(COALESCE(num_siigo, '') <> '')                      AS num_siigo
FROM service_requests;

SELECT '3.10 estado contable' AS seccion, status_accounting, COUNT(*) AS filas FROM service_requests GROUP BY status_accounting;
SELECT '3.11 pago a proveedor' AS seccion, status_payment_supplier, COUNT(*) AS filas FROM service_requests GROUP BY status_payment_supplier;

-- DDI
SELECT '3.12 DDI' AS seccion,
       SUM(intensified_at IS NOT NULL)             AS intensificadas,
       SUM(COALESCE(ddi_requested_docs, '') <> '') AS con_docs_solicitados,
       SUM(ddi_docs_uploaded_at IS NOT NULL)       AS con_docs_cargados
FROM service_requests;

-- Forma de los campos de archivos (el ETL los normaliza en service_request_documents)
SELECT '3.13 forma de result_document' AS seccion, forma, COUNT(*) AS filas FROM (
    SELECT CASE
        WHEN result_document IS NULL OR result_document = '' THEN 'vacio'
        WHEN result_document LIKE 'http%' THEN 'url'
        WHEN JSON_VALID(result_document) AND JSON_TYPE(result_document) = 'ARRAY'  THEN 'json_arreglo'
        WHEN JSON_VALID(result_document) AND JSON_TYPE(result_document) = 'OBJECT' THEN 'json_objeto'
        WHEN JSON_VALID(result_document) THEN 'json_otro'
        ELSE 'ruta' END AS forma
    FROM service_requests) x
GROUP BY forma;

SELECT '3.14 forma de concept_document' AS seccion, forma, COUNT(*) AS filas FROM (
    SELECT CASE
        WHEN concept_document IS NULL OR concept_document = '' THEN 'vacio'
        WHEN concept_document LIKE 'http%' THEN 'url'
        WHEN JSON_VALID(concept_document) THEN 'json'
        ELSE 'ruta' END AS forma
    FROM service_requests) x
GROUP BY forma;

SELECT '3.15 concepto cargado manual' AS seccion,
       SUM(COALESCE(custom_concept_document, '') <> '') AS con_concepto_manual FROM service_requests;

SELECT '3.16 tipo JSON de formats y members' AS seccion,
       COALESCE(JSON_TYPE(formats), 'NULL') AS formats_tipo,
       COALESCE(JSON_TYPE(members), 'NULL') AS members_tipo,
       COUNT(*) AS filas
FROM service_requests GROUP BY formats_tipo, members_tipo;

-- Claves usadas dentro de formats y el tipo de valor de cada una
SELECT '3.17 claves de formats' AS seccion, k.clave,
       JSON_TYPE(JSON_EXTRACT(sr.formats, CONCAT('$."', k.clave, '"'))) AS tipo_valor, COUNT(*) AS filas
FROM service_requests sr,
     JSON_TABLE(JSON_KEYS(sr.formats), '$[*]' COLUMNS (clave VARCHAR(150) PATH '$')) k
GROUP BY k.clave, tipo_valor ORDER BY k.clave;

SELECT '3.18 miembros por solicitud' AS seccion, JSON_LENGTH(members) AS miembros, COUNT(*) AS filas
FROM service_requests WHERE JSON_TYPE(members) = 'ARRAY' GROUP BY miembros ORDER BY miembros;

-- Integridad
SELECT '3.19 integridad' AS seccion,
       (SELECT COUNT(*) FROM (SELECT code FROM service_requests GROUP BY code HAVING COUNT(*) > 1) d) AS codigos_duplicados,
       (SELECT COUNT(*) FROM service_requests sr LEFT JOIN users u ON u.id = sr.user_id WHERE u.id IS NULL) AS sin_usuario,
       (SELECT COUNT(*) FROM service_requests sr LEFT JOIN users u ON u.id = sr.user_operador_id
          WHERE sr.user_operador_id IS NOT NULL AND u.id IS NULL) AS operador_inexistente,
       (SELECT COUNT(*) FROM service_requests WHERE user_operador_id IS NULL AND status NOT IN ('Pendiente')) AS sin_operador_no_pendiente,
       (SELECT COUNT(*) FROM service_read_documents) AS lecturas_de_informes;

-- -----------------------------------------------------------------------------
-- 4. Usuarios, empresas, roles y permisos
-- -----------------------------------------------------------------------------
SELECT '4.1 usuarios' AS seccion,
       COUNT(*) AS total, SUM(status = 1) AS activos, SUM(status <> 1) AS inactivos,
       SUM(two_factor_confirmed_at IS NOT NULL) AS con_2fa, SUM(can_view_all_actas = 1) AS ven_todas_las_actas,
       SUM(email_verified_at IS NULL) AS sin_correo_verificado
FROM users;

SELECT '4.2 users.operador' AS seccion, operador, COUNT(*) AS usuarios FROM users GROUP BY operador ORDER BY operador;

SELECT '4.3 usuarios por rol' AS seccion, r.name AS rol, r.guard_name AS guard, COUNT(DISTINCT m.model_uuid) AS usuarios
FROM roles r LEFT JOIN model_has_roles m ON m.role_uuid = r.uuid
GROUP BY r.name, r.guard_name ORDER BY usuarios DESC;

SELECT '4.4 roles por usuario' AS seccion, n AS roles_por_usuario, COUNT(*) AS usuarios FROM (
    SELECT u.id, COUNT(m.role_uuid) AS n FROM users u LEFT JOIN model_has_roles m ON m.model_uuid = u.id GROUP BY u.id) x
GROUP BY n ORDER BY n;

-- Usuarios que quedarán inactivos y sin rol en v2 (solo tenían Contador y/o Administrativo)
SELECT '4.5 solo Contador/Administrativo' AS seccion, COUNT(*) AS usuarios FROM (
    SELECT m.model_uuid FROM model_has_roles m JOIN roles r ON r.uuid = m.role_uuid
    GROUP BY m.model_uuid HAVING SUM(r.name NOT IN ('Contador', 'Administrativo')) = 0) x;

SELECT '4.6 matriz rol-permiso' AS seccion, r.name AS rol, p.name AS permiso
FROM role_has_permissions rp JOIN roles r ON r.uuid = rp.role_uuid JOIN permissions p ON p.uuid = rp.permission_uuid
ORDER BY r.name, p.name;

SELECT '4.7 permisos directos a usuarios' AS seccion, p.name AS permiso, COUNT(*) AS usuarios
FROM model_has_permissions mp JOIN permissions p ON p.uuid = mp.permission_uuid GROUP BY p.name;

SELECT '4.8 empresas' AS seccion, COUNT(*) AS total, SUM(status = 1) AS activas,
       SUM(COALESCE(JSON_LENGTH(services), 0) > 0) AS con_services,
       SUM(COALESCE(JSON_LENGTH(type_of_test), 0) > 0) AS con_type_of_test,
       SUM(COALESCE(JSON_LENGTH(formats), 0) > 0) AS con_formatos
FROM companies;

SELECT '4.9 empresas asignadas a oficiales' AS seccion, COUNT(DISTINCT user_id) AS oficiales, COUNT(*) AS asignaciones
FROM companies_model_user;

SELECT '4.10 contrapartes' AS seccion, ct.name AS tipo, ct.active AS activo,
       (SELECT COUNT(*) FROM user_counterparties uc WHERE uc.counterparty = ct.name) AS usuarios
FROM counterparty_types ct ORDER BY ct.sort_order;

SELECT '4.11 contrapartes de usuario sin tipo' AS seccion, uc.counterparty, COUNT(*) AS filas
FROM user_counterparties uc LEFT JOIN counterparty_types ct ON ct.name = uc.counterparty
WHERE ct.id IS NULL GROUP BY uc.counterparty;

-- -----------------------------------------------------------------------------
-- 5. Actas
-- -----------------------------------------------------------------------------
SELECT '5.1 actas por estado' AS seccion, s.id, s.name AS estado, COUNT(md.id) AS actas
FROM metting_document_statuses s LEFT JOIN metting_documents md ON md.status_id = s.id GROUP BY s.id, s.name;

SELECT '5.2 actas' AS seccion, COUNT(*) AS total, MIN(created_at) AS primera, MAX(created_at) AS ultima,
       COUNT(DISTINCT user_id) AS autores, COUNT(DISTINCT company_id) AS empresas,
       (SELECT COUNT(*) FROM (SELECT code FROM metting_documents GROUP BY code HAVING COUNT(*) > 1) d) AS codigos_duplicados
FROM metting_documents;

-- Firmas pendientes con menos de 30 días: sus enlaces siguen vivos y dependen del APP_KEY (D7)
SELECT '5.3 firmas' AS seccion,
       SUM(approved = 1) AS aprobadas, SUM(approved = 0) AS rechazadas, SUM(approved IS NULL) AS pendientes,
       SUM(approved IS NULL AND created_at >= NOW() - INTERVAL 30 DAY) AS pendientes_ultimos_30_dias
FROM assistant_metting_document;

SELECT '5.4 tipo de asistente' AS seccion, type, COUNT(*) AS filas FROM assistant_metting_document GROUP BY type;
SELECT '5.5 evidencias por disco' AS seccion, disk, COUNT(*) AS archivos FROM metting_document_evidences GROUP BY disk;

-- -----------------------------------------------------------------------------
-- 6. Soporte
-- -----------------------------------------------------------------------------
SELECT '6.1 tickets por estado' AS seccion, status, COUNT(*) AS tickets FROM support_tickets GROUP BY status;
SELECT '6.2 tickets por prioridad' AS seccion, priority, COUNT(*) AS tickets FROM support_tickets GROUP BY priority;
SELECT '6.3 tickets' AS seccion, MIN(created_at) AS primero, MAX(created_at) AS ultimo,
       SUM(assigned_to IS NULL AND closed_at IS NULL) AS abiertos_sin_asignar
FROM support_tickets;
SELECT '6.4 adjuntos por disco' AS seccion, disk, COUNT(*) AS archivos, ROUND(SUM(size) / 1048576, 1) AS mb
FROM support_ticket_attachments GROUP BY disk;
SELECT '6.5 claves de ajustes' AS seccion, `key` AS clave FROM support_settings ORDER BY `key`;
SELECT '6.6 categorias' AS seccion, COUNT(*) AS total, SUM(active = 1) AS activas FROM support_categories;

-- -----------------------------------------------------------------------------
-- 7. Actividad y colas
-- -----------------------------------------------------------------------------
SELECT '7.1 actividad por tipo' AS seccion, subject_type, causer_type, COUNT(*) AS filas
FROM activity_log GROUP BY subject_type, causer_type ORDER BY filas DESC;

SELECT '7.2 trabajos en cola por cola' AS seccion, queue, COUNT(*) AS trabajos FROM jobs GROUP BY queue;

ROLLBACK;
