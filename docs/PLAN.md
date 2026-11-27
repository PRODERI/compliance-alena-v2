# Plan de reconstrucción — Compliance Alena v2

Plan de ejecución para que agentes de Claude Code construyan desde cero **Compliance Alena v2** con **Laravel 13 + Filament 5**. Solo se conserva el proceso de **Debida Diligencia (DD)**, **Debida Diligencia Intensificada (DDI)**, **Actas de reunión** y el **módulo de Soporte**, y la base de datos de la aplicación actual se puede migrar a la nueva.

> Fecha: 2026-11-26 · Fuente: revisión del repositorio `compliance-alena` (rama `main`, commit `140919c`), de la base local `compliance_alena` y del sitio `https://compliance-alena.test` con un usuario Root de prueba.

---

## 0. Decisiones (todas resueltas)

Las diez decisiones están **resueltas** (D1–D9 el 2026-11-26; D10 el 2026-11-27, tras el inventario de producción del P1). Tareas de una persona: instalar PHP 8.4 en el servidor (D5) y averiguar quién consume las vistas por cliente (D10).

> **Inventario de producción (P1):** los resultados están en [`docs/inventario-produccion.md`](inventario-produccion.md) (sección *Resultados*, hallazgos H1–H12). Este plan ya los incorpora; donde haya diferencias, manda el inventario.

| # | Decisión | Resolución / recomendación | Paquetes afectados |
|---|---|---|---|
| D1 | ¿Se conserva el **módulo de Soporte** (tickets, SLA, panel)? | ✅ **Resuelto: se migra en v2.0** con sus datos (paquete **P11**). | P2, P7, P11 |
| D2 | ¿Se conserva **Proveedores** y el **flujo Administrativo** (pago a proveedores)? | ✅ **Resuelto: se elimina.** Sin tabla de proveedores, sin `status_payment_supplier`, sin rol Administrativo. | P2, P5, P7 |
| D3 | ¿Se conserva **Contabilidad** (Por facturar / Facturado, `num_fact`, `num_siigo`)? | ✅ **Resuelto: se elimina.** Sin listas ni reporte del Contador, sin rol Contador y sin columnas contables. Los valores históricos solo quedan en el respaldo de v1. | P2, P5, P6, P7 |
| D4 | ¿Se conservan **Segmentaciones**? | ✅ **Resuelto: se elimina.** | P2, P7 |
| D5 | Versión de **PHP del servidor** de producción y quién la actualiza. | ✅ **Resuelto: PHP 8.4.** Lo instala la persona que administra el servidor antes del despliegue (staging primero). | P0 |
| D6 | ¿Repositorio nuevo o rama huérfana en el mismo repo? | ✅ **Resuelto: repositorio nuevo** `compliance-alena-v2`. El actual queda en solo lectura como referencia funcional. *(Esto reemplaza la regla del §10 del `CLAUDE.md` actual: hay que actualizarla.)* | P0 |
| D7 | ¿Se mantiene el **mismo dominio** y el **mismo `APP_KEY`**? | ✅ **Resuelto: mismo dominio y mismo `APP_KEY`** (ver §5.3). Una persona copia el `APP_KEY` de producción al `.env` de v2; ningún agente lo lee. | P7, P10 |
| D8 | ¿Se renombran las tablas mal escritas (`metting_*` → `meeting_*`, `provider`, `companies_model_user`)? | ✅ **Resuelto: se corrigen** (`meeting_*`, `meeting_assistants`, `company_user`); el ETL hace el mapeo. Los **IDs y los `code` se conservan** idénticos. | P2, P7 |
| D9 | Ventana de corte (cutover) y tiempo de pruebas en paralelo. | ✅ **Resuelto: 2 semanas en paralelo** en staging con copia **anonimizada**; corte en fin de semana con v1 en mantenimiento. | P10 |
| D10 | Producción tiene **dos vistas por cliente** (`view_service_finexus`, `view_service_solfinanza`) que no están en el repo, leídas por un usuario de base remoto. ¿Se usan? | ✅ **Resuelto: se usan.** v2 las recrea con **el mismo contrato** (mismos nombres y las mismas 45 columnas) sobre el esquema nuevo (paquete **P12**). El usuario remoto se endurece: un usuario por cliente, solo `SELECT` sobre su vista, IP restringida y TLS. | P2, P7, P10, P12 |

---

## 1. Diagnóstico de la aplicación actual

### 1.1 Stack actual
Laravel **11.46** · PHP local 8.3 · Livewire 3 · Filament 3 (solo `forms`/`tables` dentro de componentes Livewire propios, **sin Panel**) · Jetstream 5 + Fortify (2FA) · Tailwind 3 · spatie/permission (con **claves UUID personalizadas**) · spatie/activitylog · spatie/backup · maatwebsite/excel · dompdf · arukompas/livewire-charts · MySQL 8.4.

### 1.2 Lo que hay hoy (y qué pasa con cada cosa)

| Módulo | Estado en v2 |
|---|---|
| Solicitudes DD/DDI (crear, editar, lista cliente, modales info/informes/IA; la "carga masiva" de v1 es un prototipo sin uso y no se migra) | **Se reconstruye** |
| Operador (sin asignar → asignadas → finalizadas, gestión, DDI, concepto) | **Se reconstruye** |
| Concepto PDF (dompdf, firma del operador) y concepto cargado manual por el Oficial | **Se reconstruye** |
| Webhook saliente a Alena Diligence + endpoint entrante de respuesta IA | **Se reconstruye, mismo contrato** |
| Tipos de contraparte (`counterparty_types` con `document_config`) | **Se reconstruye** |
| Clientes (empresas), usuarios de cliente, contrapartes por usuario, empresas asignadas a Oficiales | **Se reconstruye** |
| Estadísticas DD y General; Generar Informes (Excel) | **Se reconstruye** (como widgets/páginas Filament) |
| Contabilidad (por facturar / facturadas, `num_fact`, `num_siigo`, reporte del Contador) | **No se migra** (D3) |
| Soporte (tickets, mensajes, adjuntos, SLA, categorías, respuestas rápidas, ajustes, reportes, 5 comandos programados) | **Se reconstruye** (D1, paquete P11) |
| Actas (crear, asistentes, firma por correo con token, recordatorios, PDF firmado, evidencias, `can_view_all_actas`, remitente por marca `acoficum`) | **Se reconstruye** |
| Ayuda / video instructivo | **Se reconstruye** (página simple) |
| Roles y permisos (UI de Root) | **Se reconstruye** con Filament Shield o recurso propio |
| Poligrafía, visita, vetting, estudios, investigaciones, análisis (tablas `polygraph_requests`, `vetting_requests`, columnas `date_of_*`, `provider_*_id`, 6 pantallas de estadísticas, 4 correos) | **No se migra** |
| Importadores `Proderi*`, `proderiController`, comandos `Restore*`, `DownloadConsultoresFromS3` | **No se migra** |
| SharePoint / Power Automate (`SharepointService`, claves en `config/services.php`) | **No se migra** |
| Proveedores/Administrativo (D2), Segmentaciones (D4) | **No se migra** |
| `resources/css/node_modules/` (**4.505 archivos commiteados**), `_to_delete/`, `Claude outputs/`, `tailwind2.config.js` | **No se migra** |

### 1.3 Defectos y riesgos encontrados (v2 debe corregirlos; algunos conviene parchear YA en v1)

| Sev. | Hallazgo | Dónde | Corrección en v2 |
|---|---|---|---|
| **Crítica** | Descarga pública de **cualquier archivo** del almacenamiento: la ruta recibe la ruta del archivo en base64, sin sesión ni firma. | `GET /documents/formats/{base64}` y `/documents/supplers/{base64}` → `ServiceRequestController::getformats` | URLs **firmadas y con expiración** (`URL::temporarySignedRoute`) que referencian un **ID de documento**, nunca una ruta; y una policy que valida el dueño. |
| **Crítica** | Actas **sin autorización**: cualquier usuario autenticado (incluido un cliente) puede ver, editar, enviar o **borrar** cualquier acta conociendo su `code`. El menú lo oculta, pero la ruta no lo impide. | `routes/web.php` (grupo actas solo `auth`), `MettingDocumentController::show/edit/destroy` | `MeetingDocumentPolicy` (dueño o `can_view_all_actas` o permiso) aplicada en el Resource y en cada acción. |
| Alta | Enlaces públicos de informe/concepto = `base64("code=…")`: **adivinables**, no expiran. | `readDocuments`, `readDocumentsConcepts`, `downloadConceptPdf`, `sendComments` | URLs firmadas. Rutas *legacy* solo redirigen tras validar (ver §5.4). |
| Alta | Contraseñas en texto plano en seeders commiteados (incluye un usuario **Root**). | `database/seeders/UserSeeder.php`, `TestClientSeeder.php` | Seeders sin contraseñas fijas (`Str::password()` mostrado una vez o variable de entorno). **Rotar la contraseña Root en producción si coincide.** |
| Alta | El código usa el resultado **`Para revisión`**, pero la columna `service_requests.result` es `enum('Favorable','Desfavorable','Sin Definir','Favorable con observación')`. Cuando la IA responde `REVISION`, aprobar la respuesta **falla en MySQL estricto**. | `ServiceRequestModel::RESULT`, `aiResultConcept()` | Enum PHP `ServiceRequestResult` + columna `string` validada por el enum. Mapear `Favorable con observación` en el ETL. |
| Media | La lista del cliente filtra por estado `'Realizada'` (el estado real es `'Realizado'`). | `ListServiceRequestLivewire.php:51` | Enum `ServiceRequestStatus`; tests por estado. |
| Media | Sincronización de contrapartes contra una **IP fija por HTTP sin TLS**. | `SyncServiceRequestCounterparties` | `config/services.php` + `.env`, HTTPS obligatorio (D-abierta: ¿hay HTTPS?). |
| Media | API `modifyStatus`, `modifyResult`, `createUsers` **sin autenticación** (hoy vacías, pero expuestas). | `routes/api.php` | No se crean. Solo existe el endpoint de IA con token (`hash_equals`). |
| Media | Roles por **número mágico** (`users.operador` 1..9) y por nombre (`hasRole('Root')`, `roles[0]->name`) en ~30 sitios. | varios | Enum `RoleName`; autorizar por **permiso/policy**; `operador` se elimina (se deriva del rol). |
| Baja | Remitente de correo de actas por rol, escrito a mano. | `MettingDocumentController`, `NewMettingForm`, `EditMettingForm` | `config/mail-branding.php`. |
| Baja | El `APP_KEY` cifra los tokens de firma de actas: si cambia, los enlaces ya enviados dejan de funcionar. | `SendMettingDocumentSignatureEmail::generateSignatureToken` | Mantener `APP_KEY` (D7) o usar `APP_PREVIOUS_KEYS`. |

### 1.4 Datos locales observados (referencia, **no** producción)
40 tablas · `service_requests` 6 · `companies` 107 · `users` 3 · `counterparty_types` 14 · roles locales: `Admin, Administrativo, Cliente, Contador, Empleados, Management, Oficial de Cumplimiento, Operador, Root, Standard` (en producción además `acoficum` y `soporte_administrativo`, según `CLAUDE.md`). Estados de acta (`metting_document_statuses`): 1 *Ningún asistente ha firmado*, 2 *Faltan asistentes*, 3 *Todos firmaron / legalizada*.

---

## 2. Arquitectura objetivo

### 2.1 Stack (verificar versiones exactas en el P0; no asumir de memoria)
- **PHP 8.4** · **Laravel 13** · **Filament 5** (Livewire 4, Tailwind 4) · **MySQL 8.0** (producción usa 8.0.42: no depender de funciones exclusivas de 8.4).
- Fechas guardadas en **UTC** (así están en producción, hallazgo H3) y mostradas en `America/Bogota`.
- spatie/laravel-permission (**claves estándar**, sin UUID personalizados) + Filament Shield (o recurso propio de roles; decidir en P0 según compatibilidad con Filament 5).
- spatie/laravel-activitylog, spatie/laravel-backup, maatwebsite/excel (o `openspout` si Excel no soporta L13), barryvdh/laravel-dompdf, league/flysystem-aws-s3-v3.
- **Pest** para tests, Larastan nivel 6+, Pint, Rector (opcional).
- Cola `database`, scheduler (`schedule:run` cada minuto), Horizon **no** (no hay Redis declarado).
- **Sin** Jetstream: la autenticación, el perfil, el restablecimiento de contraseña y el **2FA (MFA por app)** los da Filament 5.

### 2.2 Paneles y acceso
Un solo **panel Filament `/`** con navegación y datos según permiso, más **rutas públicas firmadas** (fuera del panel) para:
- firma de actas (`/actas/firmar/{token}`),
- documentos e informes enviados por correo (`/documentos/{document}` con firma y expiración),
- descarga del concepto PDF.

Recursos y páginas (grupo de navegación → elemento):

| Grupo | Elemento | Roles |
|---|---|---|
| Debida Diligencia | Mis solicitudes (crear, editar mientras esté Pendiente, cargar docs DDI, ver informes) | Admin, Standard, Oficial |
| Operación | Sin asignar · En proceso (incl. Intensificadas) · Finalizadas | Operador, Root |
| Reportes | Estadísticas DD · Estadísticas generales · Generar informes (Excel) | según permiso |
| Actas | Actas de reunión | Empleados, acoficum, quien tenga permiso |
| Soporte | Mis tickets (crear, conversar, adjuntos, cerrar) | todo usuario autenticado |
| Soporte | Bandeja de atención · Panel · Reportes · Configuración (categorías, respuestas rápidas, SLA) | `support.agent` / `support.manage` / `support.reports` / `support.settings` (rol `soporte_administrativo`, Root) |
| Configuración | Usuarios · Clientes · Tipos de contraparte · Roles y permisos | Root / Operador / Oficial (sus clientes) |
| Ayuda | Instructivo (video) | clientes y Oficial |

**Alcance de datos por rol** (se implementa con `getEloquentQuery()` + policies y se fija con tests): Root/Management ven todo; Operador ve todo lo operativo; Oficial de Cumplimiento ve las empresas asignadas (`company_user`); Admin ve su empresa; Standard solo lo propio; Empleados/acoficum solo actas propias salvo `can_view_all_actas`; en Soporte, el solicitante ve sus tickets y el agente según `TicketPolicy` de v1.

**Roles que desaparecen:** `Contador` y `Administrativo` (D2, D3), y también `Cliente` y `Management`, que en producción tienen **0 usuarios** (inventario §4.3). Se van con sus permisos `contador`, `administrativo` y `management`. Roles de v2: `Root`, `Admin`, `Standard`, `Oficial de Cumplimiento`, `Operador`, `Empleados`, `acoficum`, `soporte_administrativo`. Ningún usuario de producción tiene solo roles que se eliminan, así que en la práctica nadie queda sin rol; aun así, la regla se mantiene: El ETL **no** migra esos roles: sus usuarios pasan a v2 **inactivos y sin rol**, y la lista sale en el reporte de `legacy:verify` para que una persona decida qué hacer con cada uno. También desaparecen los permisos `operador.provider.*`.

### 2.3 Dominio (estructura de código)
```
app/
  Enums/            Catalog (nombres de catálogo), Permission (capacidades), ServiceRequestStatus,
                    AiResponseStatus, MeetingSignatureStatus, ServiceRequestDocumentKind (archivos del sistema),
                    Support\{TicketStatus, TicketPriority, CloseReason, SupportPermission} (vienen de v1)
                    (getLabel()/getColor() de Filament; backed por los MISMOS strings que hoy hay en BD).
                    Los catálogos de negocio NO son enums: viven en catalog_items (modelo CatalogItem)
  Models/           CatalogItem, Company, CompanyService, User, Profile, ServiceRequest, ServiceRequestDocument, ServiceRequestMember,
                    DocumentRead, CounterpartyType, UserCounterparty,
                    MeetingDocument, MeetingAssistant, MeetingSignature, MeetingEvidence,
                    Support\{Ticket, Message, Attachment, Event, Category, CannedResponse, Setting, AttentionLog}
  Actions/          ServiceRequests\{CreateServiceRequest, AssignOperator, StartProcessing, Intensify,
                    UploadDdiDocuments, CloseWithResult, Reject, Cancel, ApproveAiResponse, RejectAiResponse,
                    ImportMassive}
                    Meetings\{CreateMeeting, SendSignatureRequests, ResendPending, ProcessSignature,
                    SendSignedPdf}
  Policies/         ServiceRequestPolicy, MeetingDocumentPolicy, CompanyPolicy, UserPolicy, Support\TicketPolicy, ...
  Services/         DocumentStorage (local|s3), ConceptPdf, MeetingPdf, AlenaDiligenceClient,
                    Support\* (servicios de v1: TicketService, Workflow, Assignment, Sla, Notification,
                    Attachment, EventRecorder, Report, TeamInboxCounts)
  Jobs/             SendServiceRequestWebhook, SendMeetingSignatureEmail, SendSignedMeetingPdf
  Mail/             ServiceRequest\{Created, InProcess, Result, Rejected, DdiDocumentsRequested,
                    DdiDocumentsUploaded}, Meetings\{SignatureRequest, SignedPdf}, Users\Welcome
  Filament/         Resources, Pages, Widgets (sin lógica de negocio: llaman a Actions)
  Legacy/           Importadores del ETL (solo P7; se borra tras el corte)
```
Regla: **la lógica vive en Actions** (testeables sin UI); Filament solo arma formularios y tablas y llama Actions. Cada cambio de estado de una solicitud pasa por **una** Action que valida la transición con `ServiceRequestStatus::canTransitionTo()`, registra actividad y despacha correos/webhook.

### 2.4 Máquina de estados de la solicitud
```
Pendiente ──asignar operador──▶ En proceso ──cerrar con resultado──▶ Realizado
   │                               │  ▲
   │                               │  └── docs DDI cargados por el cliente
   │                               └──intensificar (motivo, docs solicitados)──▶ Intensificada ──cerrar──▶ Realizado
   ├──rechazar──▶ Rechazada
   └──cancelar (cliente)──▶ Cancelada por el cliente / Cancelada
```
Además, como en v1: el operador puede **cancelar** una solicitud En proceso o Intensificada (→ Cancelada) y **devolver al inicio** cualquier solicitud (→ Pendiente). Las reglas están en `ServiceRequestStatus::canTransitionTo()` y sus tests.
Respuesta IA: llega por webhook → `ai_response_status = Pendiente` → el operador **aprueba** (cierra con el resultado de la IA, `num_consult = no_vixor`) o **rechaza**. En v1, aprobar también marcaba `status_accounting = 'Por facturar'`; en v2 ese paso **se quita** (D3).

---

## 3. Modelo de datos v2 y mapeo desde v1

Principios: **conservar los UUID y los IDs enteros**, conservar `code`, conservar los strings de estado/resultado/roles (los enums y los catálogos se respaldan con los mismos valores), sin `enum` de MySQL (columnas `string` + enum PHP o valor de catálogo), claves foráneas reales, `softDeletes` en solicitudes y actas.

**Todo dinámico y configurable** (decisión del 2026-11-27): los catálogos de negocio viven en `catalog_items` (editables por Root, con etiqueta, color, orden, activo, valor por defecto y reglas en `settings`, p. ej. el largo de la cédula y del NIT que v1 tenía escrito en el formulario); los roles y su matriz de permisos viven en la base y se editan en la app; el código autoriza solo por permiso. Ver las reglas en `CLAUDE.md` §2.

| Tabla v2 | Origen v1 | Notas del ETL |
|---|---|---|
| `companies` | `companies` | Quitar `type_of_test` (tarifas de pruebas de poligrafía). `formats` está vacío en producción: no se migra. |
| `company_services` | JSON `companies.services` | **Se conserva** (hallazgo H2): `services` guarda los servicios contratados con su tarifa, `{"Debida Diligencia": precio, "Debida Diligencia Intensificada": precio}`, en 44 empresas. Una fila por empresa y tipo de servicio, con `price`. Define qué tipos ve la empresa al crear una solicitud. |
| `users` | `users` | Sin `operador` ni `current_team_id`. `status` → `is_active`. Conservar `password` (hash bcrypt compatible). En producción **nadie tiene 2FA** y **ningún correo está verificado** (H4): no activar la verificación de correo, o marcar `email_verified_at` en el ETL. |
| `profiles` | `profiles` | Conservar `signature_path` (firma usada en el concepto). |
| `company_user` | `companies_model_user` | Empresas asignadas al Oficial. |
| `roles`, `permissions`, pivotes | spatie con UUID | **Re-sembrar** roles/permisos desde los enums usando la **matriz rol → permiso de producción** (inventario §4.6, 96 filas), sin los roles que se eliminan; migrar asignaciones usuario→rol **por nombre de rol**. Ignorar y reportar las 8 asignaciones huérfanas (H11). |
| `counterparty_types` | igual | Sembrar **desde producción** (16 tipos, incluye `Fidelizados` y `Propietario de Vehiculos Vinculados`), no desde el seeder del repo. |
| `user_counterparties` | igual | Igual. |
| `service_requests` | `service_requests` | Sin `provider_*`, `date_of_polygraphy*`, `date_of_visit*`, `supplier_*`, `operador_to_supplier_comment`, `num_fact_supplier`, `status_payment_supplier` (D2) ni `status_accounting`, `num_fact`, `date_modify_num_fact`, `num_siigo`, `date_modify_num_siigo` (D3). `type_service` solo DD/DDI (producción no tiene otros tipos). `user_operador_id` nullable: 169 rechazadas y 12 canceladas no tienen operador (H8). `counterparty` se normaliza al nombre del catálogo con una tabla de equivalencias (`Asesores Externos` → `Asesor Externo`, `Otro` → `Otros`, mayúsculas; vacío → `NULL`) (H7). La DDI existe de dos formas: creada como DDI (`type_service`) o escalada (estado `Intensificada` + `intensified_at`) (H6). |
| `service_request_documents` | JSON `formats`, `result_document` (URL, ruta o JSON de varias), `concept_document`, `custom_concept_document`, `formats.ddi_additional_files` | **Normalizar**: una fila por archivo con `kind` (`rut`, `chamber_commerce`, …, `ddi_additional`, `result_report`, `concept`, `custom_concept`), `disk`, `path` **sin mover el archivo**. Son unas **24.000 rutas, todas relativas, ninguna URL** (H9). `formats` llega en 4 formas por clave (objeto `{clave_de_carga: ruta}`, texto, arreglo, `NULL`) y 11 filas traen `formats` como arreglo; `result_document` llega en 2 (arreglo JSON de rutas o ruta suelta). Guardar el orden y la clave originales: las vistas de P12 reconstruyen el JSON con la misma forma. |
| `service_request_members` | JSON `members` | Una fila por miembro. Solo **94 solicitudes** tienen miembros reales (objeto del repetidor de Filament); el resto son objetos o arreglos vacíos o `NULL` (H10). Guardar la clave del repetidor para reconstruir la forma original en P12. |
| `document_reads` | `service_read_documents` | Igual. |
| `meeting_documents` | `metting_documents` | Mismo `id` y `code`. `status_id` → enum `MeetingSignatureStatus` (1,2,3). |
| `meeting_assistants` | `assistants` | Mismo `id`. |
| `meeting_signatures` | `assistant_metting_document` | Mismo `id`; `approved`, `ip_address`, `browser`, `device`, `comment`, `approval_date`. 1.377 firmas pendientes; **29 con enlace vivo** (menos de 30 días) que dependen del `APP_KEY` (H5). |
| `meeting_evidences` | `metting_document_evidences` | Mismo `id`, `disk`, `path`. |
| `support_tickets`, `support_ticket_messages`, `support_ticket_attachments`, `support_ticket_events`, `support_categories`, `support_canned_responses`, `support_settings`, `support_attention_log` | mismas tablas de v1 | **Se conservan los nombres** (ya están bien escritos) y los IDs. Los adjuntos se quedan en su disco y ruta. Ajustar las referencias polimórficas a las clases nuevas. |
| `activity_log` | `activity_log` | Migrar ajustando `subject_type`/`causer_type` a las clases nuevas (`ServiceRequestModel` → `ServiceRequest`, etc.). v2 usa spatie/activitylog **v5**: los cambios van en la columna `attribute_changes` (`{attributes, old}`), no dentro de `properties` como en v1; el ETL los mueve. Conservar el log `solicitudes` (historial, §5.5). |
| — | `polygraph_requests`, `vetting_requests`, `provider`, `segmentations`, `jobs`, `failed_jobs`, `sessions`, `cache*`, `personal_access_tokens` | No se migran (en producción las 4 primeras tienen **0 filas**). Quedan en el respaldo de v1. |
| `client_data_views` + vistas | `view_service_finexus`, `view_service_solfinanza` | Configuración vista ↔ empresa; las vistas se recrean con el contrato de v1 (P12). |

**Volumen de producción** (2026-11-27): 4.846 solicitudes, 962 actas, 3.246 firmas, 246 usuarios, 143 empresas, 1.523 lecturas, 1.772 registros de actividad y 3 tickets.

---

## 4. Reglas para todos los agentes

1. **Fuente de verdad funcional = código v1**. Antes de implementar una pantalla, el agente lee los archivos v1 indicados en su paquete y anota en el PR qué comportamiento replicó y qué cambió a propósito (con referencia a §1.3).
2. **Paridad antes que mejora**: misma información, mismos estados, mismos correos (texto equivalente), mismos Excel (mismas columnas DD). Mejoras de UX solo si no cambian el proceso.
3. **Un PR por paquete**, rama `feat/<paquete>-<tema>`, commits en español estilo convencional, merge commit. Nunca commitear en `main`.
4. **Tests primero en el dominio**: cada Action con test Pest; cada Resource con tests de acceso por rol (puede/no puede ver, alcance de datos). Base de pruebas **aislada** (`compliance_alena_v2_test` o SQLite en memoria); nunca la base v1 ni producción.
5. **Sin secretos**: no leer ni imprimir `.env`; nada de correos/contraseñas/IDs reales en código, seeders, tests o PRs. Credenciales de prueba generadas y guardadas en `.env.testing`/seeders locales no commiteados.
6. **Producción la toca una persona**. Los agentes preparan comandos y checklists; no ejecutan nada contra producción.
7. Al terminar un paquete: `composer test` (Pest + Larastan + Pint --test) y `npm run build` en verde, y en el PR: alcance, archivos v1 leídos, tests, capturas por rol, riesgos.
8. **Antes de usar una API de Filament/Laravel**, consultar la documentación de la versión instalada (skill `context7-auto-research` o la doc oficial). Filament 5 cambió namespaces (acciones unificadas en `Filament\Actions`, layout en `Filament\Schemas`).

---

## 5. Paquetes de trabajo

Orden y paralelismo:

```
P0 ─▶ P1 ─▶ P2 ─┬─▶ P3 ─┬─▶ P4 ──▶ P5 ──▶ P6 ─┐
                │       ├─▶ P8 (actas) ───────┤
                │       ├─▶ P11 (soporte) ────┤
                │       └─▶ P12 (vistas por cliente, tras P7) ─┤
                └─▶ P7 (ETL, empieza tras P2 y se completa con cada módulo) ─┴─▶ P9 ─▶ P10
```
P4/P5/P6 (DD), P8 (actas) y P11 (soporte) pueden ir en paralelo: no comparten archivos. Las piezas compartidas (layout, `DocumentStorage`, enums de roles y permisos) se cierran en P2/P3 antes de abrir ramas paralelas.

### P0 — Arranque del repositorio v2
**Agente:** `backend-architect` (diseño) → `fullstack-developer`. **Depende de:** D5, D6.
- Verificar en Packagist/doc oficial las versiones vigentes de Laravel 13, Filament 5, Livewire 4, spatie/*, maatwebsite/excel, dompdf, Filament Shield; registrar en `docs/versiones.md` y avisar si algún paquete no soporta L13.
- `laravel new compliance-alena-v2` (sin starter kit), PHP 8.4, MySQL, Pest. Instalar Filament 5 panel `app` en `/`, idioma `es`, zona `America/Bogota`, marca Alena (logo y colores de v1: `public/` y `tailwind.config.js` de v1).
- `.env.example` documentado (sin valores reales): `FILESYSTEM_DISK`, `AWS_*`, `MAIL_*`, `ALENA_DILIGENCE_WEBHOOK_URL`, `ALENA_DILIGENCE_TOKEN`, `COUNTERPARTIES_API_URL`, `LEGACY_DB_*`.
- `phpunit.xml` con base aislada; `composer test` = Pest + Larastan + Pint.
- CI GitHub Actions: tests, Larastan, Pint, `npm run build`, `composer audit`.
- Escribir el `CLAUDE.md` del repo v2 a partir del **Anexo A**.
**Terminado cuando:** panel de login carga, CI en verde, `CLAUDE.md` v2 commiteado.

### P1 — Inventario de producción (solo lectura, lo ejecuta una persona)
**Agente:** `database-architect` prepara el script; **una persona** lo corre sobre un **respaldo restaurado**, no sobre producción viva.
- Script SQL de conteos: filas por tabla; `type_service`, `status`, `result`, `status_accounting`, `status_payment_supplier` distintos con conteo; filas con `provider_*_id`/`date_of_*` no nulos; roles y número de usuarios por rol; `formats`/`result_document` con forma inesperada (no JSON, URL externa, varias rutas); archivos referenciados que no existen en S3 (muestra).
- Valor de `STORAGE` y disco real (local/s3) en producción; versión de PHP.
- Soporte: filas por tabla `support_*`, tickets por estado, tamaño y disco de los adjuntos, valores de `support_settings`.
- Usuarios con rol `Contador` o `Administrativo` (cuántos y si tienen otro rol), porque esos roles desaparecen.
**Salida:** `docs/inventario-produccion.md` (**solo cifras**, sin datos personales).

### P2 — Núcleo de dominio: esquema, enums, modelos, roles
**Agente:** `database-architect` → `backend-architect`. **Depende de:** P0, P1.
- Migraciones v2 según §3 (UUID donde v1 usa UUID; conservar tipos de ID).
- Enums de §2.3 con `getLabel()`/`getColor()` (contratos `HasLabel`/`HasColor` de Filament) y **tests que fijan los strings** (deben coincidir con los de v1).
- Modelos, relaciones, casts, factories, `softDeletes`.
- `RoleSeeder` + `PermissionSeeder` **idempotentes** desde `RoleName`/`Permission`; matriz rol→permiso replicada de `role_has_permissions` de producción (P1).
- Policies base y `Gate::before` para Root.
**Terminado cuando:** `migrate:fresh --seed` limpio; tests de enums, relaciones y policies en verde.
**Decisiones tomadas en el P2:** las tablas `support_*` se crean en el **P11** (se portan con su migración de v1, sin tocar archivos de otros paquetes); catálogos y roles son configurables (ver §3, *Todo dinámico y configurable*): `CatalogSeeder` y `RolesAndPermissionsSeeder` siembran desde `database/seeders/data/*.json` los valores y la matriz de producción y **solo crean lo que falta**; el alcance de datos pasó de nombres de rol a tres permisos nuevos (`service.scope.all` para Root, Operador y soporte administrativo; `service.scope.company` para Admin; `scope.assigned_companies` para el Oficial), que el ETL asigna con la matriz; los tipos de contraparte se siembran desde `database/seeders/data/counterparty_types.json` (copia del catálogo de producción) y el seeder no pisa cambios hechos desde la aplicación; el historial de solicitudes (§5.5) ya registra el ciclo de vida desde el modelo.

### P3 — Autenticación, usuarios, clientes y catálogos
**Agente:** `fullstack-developer`. **Depende de:** P2. **Leer de v1:** `Livewire/Admin/Users/*`, `Livewire/Admin/Clients/*`, `Livewire/Oficial/Clients/*`, `Livewire/Admin/CounterpartyTypes/*`, `Services/{UsersService,CompaniesService,CounterpartyTypeService}.php`, `Mail/Admin/NotificationNewUserMail.php`, `Http/Controllers/User/ProfileController.php`.
- Login, recuperar contraseña, **MFA por app** (Filament), perfil con **carga de firma** (imagen usada en el concepto PDF).
- Recursos: Usuarios (Root), Clientes + usuarios del cliente + contrapartes permitidas (Operador/Root; **sin** los campos de servicios y tarifas por tipo de prueba de v1), "Mis clientes" del Oficial (solo asignados), Tipos de contraparte con editor de `document_config` (oculto/opcional/obligatorio por cada tipo de persona y cada documento del catálogo `document_kinds`), **Roles y permisos** (crear y renombrar roles, asignar permisos, incluidos los de alcance de datos) y **Catálogos** (un recurso para editar los ítems de cada catálogo de `App\Enums\Catalog`: etiqueta, color, orden, activo, por defecto y reglas; el `value` no se edita si ya está en uso).
- Correo de bienvenida al crear usuario.
**Tests:** cada rol solo ve y crea lo que le corresponde; un Oficial no accede a clientes no asignados.
**Decisiones tomadas en el P3:**
- **Quién gestiona qué usuarios** sale de los permisos: `root.user.*` todas las empresas; `scope.assigned_companies` (Oficial) sus empresas asignadas; `operador.client.*` las empresas cliente; `users.*` la propia. **Qué roles asigna**: quien tiene `root`, cualquiera; `root.user.*`, cualquiera sin `root`; los demás, solo los roles marcados **"de cliente"** (`roles.is_client_role`, editable; inicialmente Admin y Standard). Las contrapartes y las empresas asignadas solo se guardan si el rol elegido tiene `service.requests` o `scope.assigned_companies`.
- **Corrige v1:** el Admin de un cliente tenía `root.user.index` y podía abrir la lista de todos los usuarios de la plataforma; la matriz inicial de v2 se lo quita. El Oficial recibe `users.index/create/edit` (en v1 los creaba por el permiso `Oficial de Cumplimiento`), limitados a sus empresas asignadas.
- **Correo de bienvenida con enlace para crear la contraseña** (v1 enviaba la contraseña en texto plano). Vigencia configurable con `AUTH_PASSWORD_RESET_EXPIRE_MINUTES` (por defecto 24 h); si vence, el usuario usa "¿Olvidó su contraseña?".
- `companies.is_internal` marca la empresa propia (no aparece en Clientes). Los usuarios no se borran: se desactivan. Clientes, tipos de contraparte e ítems de catálogo tampoco se borran.
- Formato del celular y disco/carpeta de las firmas en `config/compliance.php` (con override en `.env`).
- Fuera del alcance de una persona, Filament responde 404 (no revela que el registro existe).

### P4 — Solicitudes DD/DDI: lado cliente
**Agente:** `fullstack-developer`. **Depende de:** P3. **Leer de v1:** `Livewire/Module/ServiceRequest/{Create,Edit,ImportMassive,ListServiceRequest}Livewire.php`, `Imports/ServiceRequest/ServiceRequestMassiveImport.php`, `Services/{StorageService,RequestFileMeta,ServiceRequests}.php`, `Jobs/SendServiceRequestWebhook.php`, `Mail/Operador/{NotificationNewMail,NotificationDdiDocumentsMail}.php`, vistas `livewire/module/modal/{info,resultdocuments,ai-response}.blade.php`.
- Formulario de nueva solicitud: tipo de servicio (DD/DDI, según contratados por la empresa), documento, identificación (validaciones de v1: NIT 9 dígitos, cédula 5-12), nombre, tipo de persona, **contraparte** (limitada por `user_counterparties`), cargo, ciudad, comentario, **miembros** (repetidor) y **documentos dinámicos según `counterparty_types.document_config`** (RUT, cámara de comercio, cédula, estados financieros, certificado bancario, referencias comerciales, composición accionaria, declaración de renta, formato de conocimiento, solicitud de crédito, comprobante de pago, Vixor, otros).
- Al crear: código único, correo `Created`, **webhook** a Alena Diligence con el **mismo payload** de v1 (contrato fijado con un test de snapshot).
- Lista "Mis solicitudes" con contadores por estado, filtros (PEP, DDI), modal de información, **informes** (uno o varios), **subir documentos DDI** cuando el operador los pidió, y descarga del concepto.
- Edición solo en `Pendiente`.
- ~~Carga masiva desde Excel~~ **No se construye**: en v1 no existe en uso (el importador está vacío, el componente termina en `dd()`, sube "informes de poligrafista" y ninguna ruta lo usa). Si el negocio la quiere, es una función nueva que se decide aparte.
- `DocumentStorage`: solo `local` y `s3`; URLs firmadas temporales.

**Decisiones tomadas en el P4:**
- **Reglas de v1 escritas a mano, ahora configurables:**
  - "Cliente solo en DD / Cliente DDI solo en DDI" → `counterparty_types.service_types`.
  - "Vixor solo en DDI, opcional para todas" → `settings.service_types` y `settings.requirement` del documento en el catálogo `document_kinds`.
  - "El Oficial ve todos los servicios" → si la empresa no tiene servicios contratados registrados, se ofrecen todos los activos.
  - "Aviso de nueva solicitud a todos los Operadores" → permiso `service.notify.new`, inicialmente en Operador.
- **Corrige v1:**
  - La contraparte se guarda tal cual el catálogo. v1 hacía `Str::title` y guardaba "Cliente Ddi".
  - El texto de "Otros" se guarda en `counterparty_detail`. En v1 se perdía por comparar con "otros" en minúscula. Que un tipo pida detalle se configura con `counterparty_types.requires_detail`.
  - Las descargas van por enlace firmado y con sesión (`/documentos/{id}`), y registran la lectura del informe cuando lo abre el cliente.
- Corregir se permite en Pendiente **y en Rechazada**, como en v1. Una Rechazada vuelve a Pendiente, sin correo ni webhook.
- El Oficial recibe `service.requests` en la matriz inicial. En v1 creaba solicitudes por su rol.
- El alcance de empresa (Admin) se limita a las contrapartes asignadas al usuario si tiene, como en v1.
- Valores configurables en `config/compliance.php` (con override en `.env`):
  - prefijo del código (`OSR`);
  - ruta de carpetas (`CONSULTORES/{company}/{year}/{month}/{identification}/Formatos`);
  - disco y discos de respaldo;
  - tipos y tamaño de archivo;
  - vigencia de 12/9 meses;
  - minutos de los enlaces;
  - zona horaria de visualización.
- `formats` y `members` del webhook se reconstruyen con la forma y el orden de v1 (`LegacyShape`, que también usará el P12).

### P5 — Operación, DDI, concepto e IA
**Agente:** `fullstack-developer` (+ `backend-architect` para el endpoint IA). **Depende de:** P4. **Leer de v1:** `Livewire/Module/Operador/*`, `Livewire/Module/ServiceRequest/AddCommentServiceRequestLivewire.php`, `Services/ConceptPdfService.php`, vistas del concepto PDF, `Http/Controllers/api/ServiceRequestController.php::aiResponse`, `Models/ServiceRequestModel.php` (`approveAiResponse`…), `Mail/Operador/{NotificationStatusProcessMail,NotificationResultMail,NotificationRejected}.php`.
- Bandejas del operador: **Sin asignar** (tomar / rechazar), **En proceso** (incl. Intensificadas), **Finalizadas** (reenviar resultado, corregir).
- Gestión: cerrar con resultado (Favorable / Desfavorable / Sin Definir / Para revisión / Favorable con observación), PEP, persona de contacto, observación, `num_consult`, informe como **archivo o URL**, concepto **generado** (dompdf con firma del operador) o **cargado** por el Oficial.
- **Intensificar**: motivo + documentos solicitados → correo al cliente → el cliente sube → aviso al operador → cierre.
- **Respuesta IA**: `POST /api/operaciones/service-request/ai-response/{code}` (**la misma ruta de v1**, porque Alena Diligence la tiene configurada) con `X-Webhook-Token` (`hash_equals`), mismo contrato JSON de v1; modal de revisión; aprobar/rechazar.
- **No** hay contabilidad ni pagos a proveedores (D2, D3): ninguna Action escribe campos contables.
- Registro de lectura de informes (`document_reads`: IP, navegador, dispositivo).
- **Historial de solicitudes** (§5.5): página Filament con permiso `service.history`.
**Tests:** todas las transiciones válidas e inválidas; correos enviados por transición (`Mail::fake`); `Para revisión` se guarda bien (§1.3); aprobación IA equivale a v1; la línea de tiempo del historial (portar los casos de `tests/Feature/Admin/ServiceRequestHistoryTest.php` de v1).
**Decisiones tomadas en el P5:**
- **Bandejas** como tres recursos de Filament: Sin asignar, En proceso y Finalizadas, con el alcance de cada operador. El Oficial solo ve sus empresas asignadas. Cada acción del operador es una Action que valida la transición con `canTransitionTo()`:
  - tomar, rechazar, cancelar y devolver al inicio;
  - intensificar;
  - cerrar con resultado;
  - corregir informes;
  - aprobar o rechazar la respuesta de la IA.
- **Configurable en el catálogo de resultados (`settings`):**
  - qué resultados elige el operador al cerrar (`operator_selectable`: Favorable, Desfavorable y Favorable con observación, como v1);
  - el código que envía la IA (`ai_code`: FAVORABLE, DESFAVORABLE, REVISION);
  - el texto y el color del concepto por resultado (`concept_text`, `concept_color`).
  - Los textos fijos del concepto están en `lang/es/concept.php`; la ciudad y el prefijo del número de consulta, en `config/compliance.php`.
- **Corrige v1:** el concepto usaba la fecha de la descarga (cambiaba cada vez); ahora usa la fecha de cierre (`date_end_service`). La IA puede devolver "Para revisión" (en v1 no se podía guardar, §1.3).
- El informe del cierre puede ser archivos o un **enlace**: se guarda como documento con `disk = 'url'`, como permitía v1. El concepto del Oficial (PDF cargado) reemplaza al generado en la descarga y en el correo.
- La carga de informes y conceptos queda en el historial como evento `documents` del log `solicitudes`.

### P6 — Reportes y estadísticas
**Agente:** `fullstack-developer` (+ skill `dataviz`). **Depende de:** P5. **Leer de v1:** `Livewire/Statistics/{DueDiligences,GeneralStatistics}.php`, `Livewire/Reports/{GenerarReports,GeneralReports}.php` (**no** `AccountantReports` ni `AdministrativeReports`: salen con D2/D3), `Exports/Reports/*`, `Services/{ServiceRequests::generalreports,paginatereports,dashboardService}.php`.
- Dashboard por rol (las tarjetas de v1: total, pendientes, en proceso, completadas, DDI, rechazadas, canceladas).
- Estadísticas DD y General como widgets Filament (gráficos nativos de Filament, **sin** livewire-charts).
- Generar informes Excel con **las columnas DD de v1** (sin poligrafía/visita, proveedor ni columnas contables) y el **alcance por rol**; test de regresión que compara encabezados y filas con un fixture.

**Decisiones tomadas en el P6:**
- **Una sola página de Estadísticas** con filtros (servicio, estado, resultado, cliente, fechas). Reemplaza las dos de v1, que eran casi iguales: la de DD tenía el tipo escrito a mano. Incluye indicadores, gráficos nativos de Filament (mensual, concepto, estado, operador, tipo de persona y tipo de servicio) y el resumen por cliente.
  - El resumen por cliente tiene **una columna por cada resultado del catálogo**.
  - El "% favorable" cuenta los resultados con `settings.favorable` (inicialmente solo Favorable, como v1).
- **Alcance:** las estadísticas y los informes usan el mismo alcance por permisos que el resto (`visibleTo`). En v1, un Operador solo veía sus propias solicitudes en Generar informes; en v2 ve lo que permite su alcance (`service.scope.all`), igual que en las bandejas.
- **Excel** con maatwebsite/excel 4.0:
  - 24 columnas para el cliente; para quien opera solicitudes, además la columna "Operador". En v1 la columna dependía de si el usuario era Admin de cliente.
  - "Formatos" lista los documentos cargados. En v1 esa columna salía vacía por un error de lógica.
  - "Informe" lleva a la solicitud en la plataforma, que pide sesión. En v1 eran enlaces base64 públicos (§1.3).
  - Fechas en la zona horaria de visualización.
- **Escritorio:** tarjetas por estado con el alcance del usuario. Los widgets ya no se descubren solos: cada página declara los suyos.

### P7 — Migración de datos (ETL) v1 → v2
**Agente:** `database-architect` → `backend-architect`. **Depende de:** P2 (y se amplía al cerrar P3–P6 y P8). **Leer:** §3 y el inventario de P1.
- Conexión `legacy` (solo lectura) a una **copia** de la base v1.
- Comando `php artisan legacy:import {--only=} {--dry-run} {--chunk=500}` **idempotente** (`upsert` por ID), por etapas y en orden de dependencias: empresas → usuarios/perfiles → roles → asignaciones → catálogos → solicitudes → documentos/miembros → lecturas → actas → firmas → evidencias → soporte (categorías → ajustes → respuestas rápidas → tickets → mensajes → adjuntos → eventos → registro de atención) → actividad.
- Usuarios cuyo único rol era `Contador` o `Administrativo`: se importan **inactivos y sin rol**, y se listan en el reporte.
- Marca `companies.is_internal` en la empresa de los usuarios Root (PRODERI) y la reporta para que una persona la confirme.
- Normaliza `formats`/`result_document`/`concept_document` a `service_request_documents` **sin mover archivos** (mismo bucket, mismas rutas).
- Excluye tipos de servicio que no son DD (los cuenta y los reporta).
- `legacy:verify`: conteos por tabla y por estado v1 vs v2, sumas de control, muestra aleatoria de 50 solicitudes y 20 actas comparadas campo a campo, archivos referenciados existentes en el disco. Sale con código ≠ 0 si algo no cuadra.
- Tests con un **fixture de base v1** (subset anonimizado generado por factories con los formatos raros detectados en P1).
**Terminado cuando:** `legacy:import` + `legacy:verify` corren limpios dos veces seguidas sobre la copia anonimizada.
**Hecho en el P7:** ver [`docs/migracion-datos.md`](migracion-datos.md) (etapas, ensayo con la copia de producción y pasos del día del corte). Decisiones:
- Los documentos guardan su **forma original** (`source_shape`, `source_key`). Los JSON de v1 (`formats`, `result_document`, `members`) se reconstruyen idénticos: 0 diferencias en las 4.846 solicitudes de producción.
  - Esto corrige el webhook del P4, que aplanaba `{uuid: ruta}` a `ruta`.
  - Los documentos nuevos imitan la forma de v1.
- Las equivalencias de contrapartes están en `config/legacy.php`. Lo que no coincide pasa a "Otros" con el texto original en `counterparty_detail`.
- El ensayo se hizo con la copia **real** (no anonimizada) en Docker local, mostrando solo conteos e IDs internos. Para staging (P10) sigue haciendo falta la copia anonimizada.
- Soporte quedó en `legacy:import` con el P11 (etapa `support`).

### P8 — Actas de reunión
**Agente:** `fullstack-developer`. **Depende de:** P3 (puede ir en paralelo a P4–P6). **Leer de v1:** `Http/Controllers/MettingDocument/MettingDocumentController.php`, `Livewire/MettingDocument/*`, `Models/MettingDocument/*`, `Jobs/{SendMettingDocumentSignatureEmail,SendSignedMettingDocumentPDF,DeletePreviewPDF,DeleteSignedMettingDocumentPDF}.php`, `Mail/MettingDocument/*`, vistas `metting-document/*` y del PDF.
- Recurso Actas: código, nombre, fecha, hora inicio/fin, modalidad, objetivo, orden del día, actividades, conclusiones y compromisos, empresa, **asistentes** (buscar existentes o crear; cargo, correo, tipo), **evidencias** (fotos en S3).
- Enviar solicitudes de firma (correo con PDF de vista previa y botones aprobar/rechazar + comentario), **reenviar solo a pendientes**, estado automático (1/2/3), **enviar PDF firmado** a todos, descargar PDF.
- Firma pública por token: **compatible con los tokens de v1** (mismo formato `base64(encrypt(data)|action)`, expiración 30 días, bloqueo de bots, IP/navegador/dispositivo). Los tokens nuevos pueden usar URL firmada, pero el endpoint debe aceptar los de v1 hasta que expiren.
- Remitente por marca (`acoficum` vs Proderi) desde `config/mail-branding.php`.
- **Policy** (corrige §1.3): dueño, `can_view_all_actas` o permiso `actas.manage`.
**Tests:** un usuario sin permiso no ve/edita/borra actas ajenas; token v1 válido firma; token vencido o manipulado → 403.
**Decisiones tomadas en el P8:**
- **Firma pública en dos pasos:**
  - La ruta y el token son los de v1 (`/metting-documents/signature/process/{token}`, `base64(encrypt(...)|approve|reject)`), así que los enlaces ya enviados siguen sirviendo.
  - Abrir el enlace muestra una confirmación; la firma se registra al confirmar (POST). En v1 el GET firmaba, y los antivirus de correo que abren enlaces podían firmar por la persona (v1 intentaba frenarlo detectando bots).
  - El comentario opcional va en el mismo paso, con mínimo 20 caracteres como v1.
  - Hay límite de intentos.
- **Marca** (Proderi / Acoficum): sale de `config/mail-branding.php`, según el permiso `acoficum` de **quien creó el acta**. En v1 dependía del rol de quien enviaba y los remitentes estaban escritos en el código.
- **Configurable** en `config/compliance.php`: prefijo `AR`, días de validez del enlace (30), y disco, cantidad y tamaño de las evidencias.
- **Igual que v1:**
  - editar un acta reinicia las firmas;
  - "reenviar a pendientes" incluye a quienes rechazaron;
  - el acta queda completa cuando todos respondieron (aprobar o rechazar).
- Un único PDF (`pdf.meeting`) con y sin firmas. Los logos se redujeron a 120 px de alto: los originales (~2.900 px) agotaban la memoria de dompdf.
- Borrar un acta es borrado lógico.

### P9 — Endurecimiento y QA
**Agentes:** `security-auditor` + skill `laravel-security-owasp`; `code-reviewer`; `ui-ux-designer` para una pasada de usabilidad.
- Auditoría OWASP: autorización en cada recurso/acción/ruta pública, URLs firmadas, subida de archivos (tipos, tamaño, nombres), rate limit en login, endpoint IA y firma, cabeceras de seguridad, `composer audit`/`npm audit`.
- Checklist manual por rol (Root, Admin, Standard, Oficial, Operador, Management, Empleados, acoficum, soporte_administrativo): crear DD, DDI completa, cierre con concepto, IA aprobada/rechazada, Excel, estadísticas, acta completa con firma, ticket de soporte de punta a punta (crear, asignar, responder, SLA, cierre automático).
- Pruebas de carga ligeras en listas grandes (índices en `status`, `user_id`, `created_at`, `code`).

**Decisiones tomadas en el P9 (parte automatizable):**
- **Cabeceras de seguridad** en todas las respuestas (`App\Http\Middleware\SecurityHeaders`, `config/security.php`):
  - `nosniff`, `X-Frame-Options`, `Referrer-Policy` y `Permissions-Policy`;
  - una CSP mínima (`frame-ancestors`, `base-uri`, `form-action`, `object-src`) que no rompe los scripts en línea de Filament y Livewire;
  - HSTS solo por HTTPS.
- **Límites de intentos con nombre** y valores en configuración:
  - firma de actas (ver y firmar), webhook de IA y descargas (documentos, concepto y adjuntos de soporte, por usuario);
  - el inicio de sesión y el restablecimiento de contraseña ya los limita Filament (5 y 2 por minuto).
- **En producción:** HTTPS forzado en las URL y cookie de sesión `Secure` por defecto.
- **Contraseñas:** `Password::defaults()` con mínimo configurable (10), letras y números. No se usa `uncompromised()` porque consulta un servicio externo.
- **Excel:** el informe de solicitudes no escapaba fórmulas (nombres y comentarios los escribe el cliente). Ahora usa el mismo escape que el de soporte (`App\Support\SpreadsheetCell`).
- **Descargas:** los documentos se envían con `nosniff`. Los documentos de tipo URL solo redirigen a `http`/`https`.
- **Archivos subidos por el cliente:** se guardan con la extensión que corresponde a su contenido y no con la que manda el navegador. La firma del perfil solo acepta PNG/JPG (antes aceptaba cualquier imagen, incluido SVG).
- **Verificado sin cambios:**
  - `composer audit` y `npm audit` sin vulnerabilidades;
  - índices en `status`, `user_id`, `created_at` y `code`;
  - el webhook de IA compara el token con `hash_equals` y rechaza si no está configurado;
  - los enlaces de documentos son firmados, vencen y exigen sesión;
  - un usuario inactivo no entra al panel.
- **Queda para una persona:** el checklist manual por rol (crear DD, DDI, cierre con concepto, IA, Excel, estadísticas, acta con firma, ticket de punta a punta) en staging con datos anonimizados (P10).

### P10 — Despliegue y corte
**Agente:** `devops-deployment-production` (skill) prepara; **una persona ejecuta**.
- Staging con copia anonimizada; 2 semanas en paralelo (D9).
- Runbook de corte: congelar v1 (modo mantenimiento) → respaldo completo (spatie/backup + dump) → `legacy:import` → `legacy:verify` → apuntar dominio a v2 → monitorear 48 h.
- **Mismo `APP_KEY`** (o `APP_PREVIOUS_KEYS`) y mismo bucket S3.
- Rutas *legacy* de compatibilidad durante 90 días (§5.4).
- Plan de reversa: v1 queda intacta y con su base congelada; volver = repuntar el dominio (los datos creados en v2 durante la ventana se re-exportan a mano).
- Tras el corte: rotar secretos de SharePoint (ya no se usan) y la contraseña Root del seeder; eliminar `App\Legacy` en un PR posterior.
- Scheduler en el servidor: respaldos diarios y los 5 comandos de soporte (cierre de vencidos, recordatorios, escalamiento, resumen de sin asignar, liberación de huérfanos), con `withoutOverlapping()->onOneServer()` como en v1. Durante la ventana en paralelo, **solo una** de las dos apps ejecuta los comandos de soporte, para no mandar correos dobles.

**Decisiones tomadas en el P10 (preparación; la ejecución es de una persona):**
- **Runbook único** en `docs/despliegue.md`: servidor, `.env` de producción, staging, día del corte con criterio de "listo" por paso, primeras 48 h, reversa y tareas posteriores.
- **Archivos de despliegue** en `deploy/`: `deploy.sh` (mantenimiento → código → dependencias → migraciones → cachés → workers → `/up`), la línea de cron del scheduler y la configuración de supervisor del worker de colas.
- **Rutas de v1 en correos (§5.4)** en `LegacyLinkController`, con dos cambios respecto a v1:
  - **exigen sesión.** En v1 bastaba el base64. Quien no puede ver la solicitud recibe el mismo 404 que si no existiera; si puede, se le redirige al enlace firmado nuevo;
  - **tienen fecha de vencimiento,** `COMPLIANCE_LEGACY_LINKS_UNTIL` (90 días tras el corte);
  - `send-comments` era de proveedores de servicios eliminados y responde 410.
- **Ventana en paralelo:** `SUPPORT_SCHEDULER_ENABLED=false` apaga en v2 los comandos de soporte mientras v1 los siga corriendo.
- **Respaldos:** se publicó `config/backup.php`. Destino (`BACKUP_DISKS`), correo de alertas (`BACKUP_NOTIFICATION_EMAIL`) y contraseña del archivo (`BACKUP_ARCHIVE_PASSWORD`) salen de `.env`. Solo se avisa lo que falla o no está sano, y se agregó `backup:monitor` diario. Antes se usaban los valores del paquete, que avisaban a `your@example.com`.
- **Staging anonimizado:** comando `staging:anonymize`.
  - No corre en producción y exige escribir el nombre de la base.
  - Ensayo con la copia de producción: 0 datos personales tras ~50 s.
- **`.env.example`:** `SECURITY_FORCE_HTTPS` queda comentado. Copiado a producción con `false`, habría desactivado HTTPS.

### P11 — Soporte (tickets)
**Agente:** `fullstack-developer` (+ `backend-architect` para SLA y colas). **Depende de:** P3 (en paralelo a P4–P6 y P8). **Leer de v1:** `routes/support.php`, `Providers/SupportServiceProvider.php`, `Livewire/Support/**`, `Services/Support/**`, `Models/Support/*`, `Enums/Support/*`, `Policies/Support/TicketPolicy.php`, `Console/Commands/Support/*`, `Mail/Support/TicketMail.php`, `Exports/Support/*`, `database/migrations/2026_11_06_100000_create_support_tables.php`, `database/seeders/Support/SupportSeeder.php`, `docs/soporte-plan.md`, y las tarjetas de soporte del dashboard.
- Es el módulo **más nuevo y mejor estructurado** de v1 (enums, servicios, policy, notificaciones tras el commit). Se **porta** casi tal cual: los servicios y los enums se copian adaptando namespaces y tipos; la UI Livewire se rehace como Resources/Pages de Filament 5.
- Cliente: crear ticket (categoría, prioridad, adjuntos), ver la conversación, responder, cerrar.
- Agentes: bandeja con contadores por equipo, asignación/liberación, respuestas rápidas, cambio de estado/prioridad, notas, panel con tarjetas (incluida "atendidos"), resumen, reportes Excel y configuración (categorías, respuestas rápidas, ajustes de SLA).
- Parámetros de SLA (`SOON_HOURS`, `CLOSING_HOURS`, `SLA_WARNING_HOURS`, `MAX_ATTACHMENT_MB`, hoy duplicados entre `Dashboard` y `TicketInbox`) en **un solo** `config/support.php`, con override desde `support_settings`.
- Los 5 comandos programados, idénticos en lógica y horario.
- Permisos `support.agent|manage|reports|settings` y rol `soporte_administrativo` (`users.operador = 9` en v1) en el `PermissionSeeder`.
**Tests:** portar y ampliar los de v1 (bandeja, SLA, reportes); `TicketPolicy` por rol; los comandos programados con el tiempo simulado (`travelTo`); los adjuntos solo los descargan las partes del ticket.

**Decisiones tomadas en el P11:**
- Servicios, enums, política, comandos, correo y exportación se portaron de v1 casi tal cual (tipos completados para Larastan nivel 6). Las 437 pruebas de v1 pasan en SQLite en memoria; usan migraciones por prueba porque los avisos salen después del commit.
- Pantallas de Filament:
  - **Mis tickets** para cualquier usuario: crear (con los campos que define la categoría), responder, calificar y crear un ticket relacionado si está cerrado;
  - **Bandeja de soporte** para el equipo, con pestañas sin asignar / míos / todos, tarjetas de SLA (vencido, por vencer, en espera, por cerrarse) que llevan al filtro, y acciones de tomar, reasignar, responder con respuesta predefinida, nota interna, estado, prioridad, resolver, cerrar y reabrir. Cada acción la autoriza `TicketPolicy`; los errores de negocio de los servicios se muestran tal cual;
  - **Reportes de soporte** con Excel, **Categorías**, **Respuestas predefinidas** y **Ajustes** (lo que v1 guardaba en `support_settings`).
- Un agente ve los tickets sin asignar y los suyos; un supervisor (`support.manage`) ve todos. Nadie ve en la bandeja los tickets que él mismo creó.
- Parámetros que no se editan desde la pantalla (horas de "por vencer" y "por cerrar", disco y tope de adjuntos, límites por hora) en `config/support.php` con override por `.env`. Los textos de la conversación y la bitácora están en `lang/es/support.php`.
- Los enlaces de los correos ya enviados (`/soporte/{id}` y `/soporte/admin/ticket/{id}`) redirigen a las pantallas nuevas. Los adjuntos se descargan en `/soporte/adjuntos/{id}` con las mismas reglas de v1: 404 si no es parte del ticket, o si es de una nota interna y no es del equipo.
- Cerrar como duplicado ahora se elige de una lista de tickets del mismo solicitante; en v1 se escribía el número a mano.
- Categorías iniciales en `database/seeders/data/support_categories.json`; el seeder solo crea las que faltan.
- ETL: etapa `support`. Las categorías se emparejan por nombre. Ensayo con la copia de producción: 3 tickets, 14 mensajes, 2 adjuntos, 29 eventos y 3 filas de control; `legacy:verify` cuadra. Los 2 adjuntos están en el disco local del servidor de v1: una persona los copia en el corte (`LEGACY_SUPPORT_ATTACHMENTS_DISK`).

### P12 — Vistas de datos por cliente (D10)
**Agente:** `database-architect` → `backend-architect`; revisión `security-auditor`. **Depende de:** P2 y P7 (tablas normalizadas); debe estar listo **antes del corte (P10)**. **Leer:** `docs/inventario-produccion.md` §D10 y las definiciones de las vistas en el volcado de producción.
- Antes de empezar, una persona confirma quién consume cada vista, **qué columnas lee** y desde qué IP (D10, punto 5). Si solo lee algunas, el contrato se reduce a esas.
- Tabla `client_data_views` (nombre de vista, empresa, activa) administrada por Root; **ningún ID de empresa en el código**.
- Comando `php artisan client-views:sync`, que (re)crea cada vista con **los mismos nombres y las mismas 45 columnas, en el mismo orden y con tipos compatibles** que en v1:
  - columnas eliminadas en v2 → constantes con el valor que siempre tuvieron (`NULL` o `''`);
  - `formats`, `members` y `result_document` → JSON reconstruido desde las tablas normalizadas con la forma de v1;
  - filtro por la empresa del usuario que creó la solicitud, como en v1.
  Corre tras cada `migrate` y en el despliegue.
- **Test de contrato:** compara nombres, orden y tipos de columnas contra un fixture tomado de producción, y la forma del JSON reconstruido con datos de ejemplo. Si una migración rompe el contrato, el CI falla.
- **Runbook de seguridad** (lo ejecuta una persona): un usuario MySQL por cliente, `GRANT SELECT` **solo** sobre su vista, host restringido a sus IP y `REQUIRE SSL`; retirar el usuario remoto actual con host `'%'`.

**Decisiones tomadas en el P12:**
- **Sin esperar el punto 5 de D10.** Se implementó el contrato completo (45 columnas). Si una persona confirma que el cliente lee menos columnas, el contrato se reduce después.
- **Las columnas que v2 no tiene siguen reglas medidas en producción,** sin excepciones en las 4.846 solicitudes:
  - `status_accounting` es "Por facturar" cuando `date_end_service` ≥ 2026-04-29 08:18:04;
  - proveedor y facturación valen `''` en las solicitudes creadas antes del 2026-04-25 y `NULL` después.
  - Las dos fechas están en `config/client_views.php`. El inventario decía `status_accounting = ''` y era inexacto: 1.479 solicitudes tienen "Por facturar".
- **Rendimiento:** subconsultas correlacionadas por solicitud, que usan el índice. La vista de un cliente responde en ~0,5 s; la primera versión, con ventanas sobre toda la tabla, tardaba 54 s.
- **Ensayo:** 1.729 filas de `view_service_solfinanza` comparadas columna por columna con v1. 43 de 45 columnas son idénticas. Las diferencias conocidas de `formats`/`members` (llaves `null` de v1) y de `counterparty` (normalización del P7) están documentadas en `docs/vistas-por-cliente.md`.
- **Hallazgo:** `view_service_finexus` hoy no devuelve filas porque filtra por una empresa que ya no existe. El ETL no la registra; una persona decide.
- **Contrato en CI:** suite `tests/Mysql`, con un job de MySQL 8.0; en SQLite se omite. Usa migraciones por prueba porque `CREATE VIEW` confirma la transacción.
- Propuesta (no bloquea el corte): API de solo lectura por cliente, con token y URLs firmadas para los documentos, para retirar las vistas en una fecha acordada.
**Tests:** contrato de columnas; un cliente solo ve sus solicitudes; las columnas eliminadas devuelven el valor esperado; `client-views:sync` es idempotente.

### 5.3 Compatibilidad que no se puede perder
- **IDs y `code`** de solicitudes y actas idénticos (correos ya enviados, integraciones, Vixor).
- **Contrato del webhook** saliente y del endpoint IA entrante, idénticos.
- **Contraseñas** (hash bcrypt de Laravel → compatibles).
- **2FA**: en producción **ningún usuario** lo tiene activo (H4), así que no hay secretos que migrar.
- **Fechas** en UTC, igual que en producción (H3).
- **Vistas por cliente** con el mismo contrato (D10, P12).
- **Archivos**: mismas rutas en el mismo disco; nada se copia.

### 5.4 Rutas *legacy* (90 días)
`/operaciones/service-request/documents/{base64}`, `/documents/concepts/{base64}`, `/download-concept/{base64}`, `/send-comments/{base64}`, `/metting-documents/signature/process/{token}`: decodifican, **validan que el recurso exista y que el enlace corresponda a un documento de esa solicitud**, registran la lectura y redirigen a la URL firmada nueva. `/documents/formats/{base64}` y `/documents/supplers/{base64}` **no** se reimplementan como descarga libre: piden iniciar sesión.

---

### 5.5 Historial de solicitudes (función agregada en v1 el 2026-11-27)
En v1 (PR #13 y #14 y commit `18dc8c7`) se agregó una línea de tiempo por solicitud. El volcado de producción del 2026-11-27 aún no la tiene, así que en producción el log `solicitudes` puede llegar vacío o con pocas filas. En v2:
- **P2 (hecho):** `ServiceRequest` registra con spatie/activitylog en el log `solicitudes` los campos del ciclo de vida (`code`, `type_service`, `status`, `result`, `user_operador_id`, `ai_response_status`, `intensified_at`, `intensified_reason`, `ddi_docs_uploaded_at`, `date_end_service`); **nunca** datos personales del evaluado ni la respuesta de la IA. Permiso `service.history` (asignado a Root, asignable a cualquier rol). `activitylog:clean` queda **bloqueado**: el historial es evidencia de auditoría.
- **P5:** las Actions que cargan informes o conceptos (en v1 eran columnas `result_document`, `concept_document`, `custom_concept_document`; en v2 son filas de `service_request_documents`) registran un evento en el log `solicitudes` sobre la solicitud, para que la línea de tiempo muestre "Se emitió el concepto" / "Se cargó el concepto del oficial de cumplimiento".
- **P5:** servicio `ServiceRequestTimeline` portado de v1 (eventos del log + fechas guardadas en la solicitud para las anteriores al historial; rechazo/cancelación sin registro se aproxima con `updated_at` y el motivo) y página **Historial de solicitudes**: búsqueda por número de documento (mínimo 3 caracteres, máximo 50 resultados), tabla con código, evaluado, documento, cliente, tipo, estado y fecha, y la línea de tiempo en un modal.
- **P7:** migrar `activity_log` con el log `solicitudes` (ver §3) y verificar en `legacy:verify` que el conteo coincide.

## 6. Cronograma orientativo

| Semana | Trabajo |
|---|---|
| 1 | PHP 8.4 en el servidor, P0, P1 |
| 2 | P2 |
| 3 | P3 · P7 (base) |
| 4–5 | P4 · P8 · P11 en paralelo |
| 6 | P5 · P11 (cierre) · P7 (solicitudes, actas y soporte) |
| 7 | P6 · P7 (verify) · P12 |
| 8 | P9 |
| 9–10 | P10 (staging en paralelo y corte) |

Soporte suma trabajo, pero corre en paralelo; quitar contabilidad y proveedores compensa una parte. Si solo trabaja un agente a la vez, sumar unas 2 semanas.

---

## 7. Preguntas abiertas
1. ¿La API de contrapartes (sincronización) tiene HTTPS y sigue en uso?
2. ¿Quién recibe hoy los correos de cada transición (cliente, operador, contacto)? Confirmar con negocio antes de P5; v1 es la referencia, pero puede haber destinatarios fijos en producción.
3. ¿Se desea portal separado para clientes en el futuro? (La arquitectura de un panel lo permite agregar después sin rehacer el dominio.)

---

## Anexo A — `CLAUDE.md` inicial para el repo v2 (P0 lo crea)

```markdown
# CLAUDE.md — Compliance Alena v2

Laravel 13 · PHP 8.4 · Filament 5 (Livewire 4, Tailwind 4) · MySQL · Pest.
Producto: Debida Diligencia (DD), DDI, Actas de reunión y Soporte (tickets). Idioma: español (UI, commits, PRs).
Plan maestro: docs/PLAN.md (copiado de compliance-alena/docs/reconstruccion/PLAN.md).

## Reglas
- La lógica vive en app/Actions; Filament solo UI. Cada cambio de estado pasa por una Action.
- Estados/resultados/roles = enums en app/Enums con los MISMOS strings de v1. Nada de strings sueltos.
- Autorizar por Policy/permiso, nunca por nombre de rol en vistas o controladores.
- Archivos solo por DocumentStorage (local|s3) y URLs firmadas temporales.
- Tests Pest para cada Action y acceso por rol. Base de pruebas aislada; nunca producción.
- `composer test` y `npm run build` en verde antes del PR. Un PR por paquete, rama feat/…, merge commit.
- Commits: `tipo(alcance): resumen` en español + línea de coautoría del entorno.
- No leer ni imprimir .env. Sin datos reales ni contraseñas en código, seeders o tests.
- Antes de usar una API de Filament/Laravel, revisar la doc de la versión instalada.
- Referencia funcional: repo compliance-alena (v1), solo lectura.
```
