# CHANGELOG — programa de modernización Tlania

Formato: unidades de trabajo commiteadas en `modernization` (Conventional Commits). El historial previo del port (PHP 8/EL10, olas T0–T23v) está en `odd/tasks/issabelpbx-el10.md`, no se duplica aquí.

## [1.0.0] — 2026-11-17 — Cierre de la sesión de revisión

- Análisis estático nivel 1 (ShellCheck, gitleaks, PHPStan) y sus correcciones (`abb67324`, `0897ed36`, `11f9362f`).
- Pruebas de transporte y seguridad (TLS, SRTP, WebRTC, AMI) (`3b3344a2`) y los defectos que encontraron (`d3c701df`): TLS en instalaciones nuevas y cliente AMI con Asterisk caído; mensajes del CDR con `__()` (`eccebded`).
- Decisiones registradas en MODERNIZATION_STATUS.md (`8547e569`).
- Prueba completa final en Docker: todo en verde (ver TEST_RESULTS.md).

## [0.9.0] — 2026-11-17 — Todos los módulos migrados; pendientes del plan cerrados

- Validación módulo por módulo: 78/78 frente a upstream; 18 opcionales migrados (`08e91dca`) y 60 por defecto (`2f920b0d`, 160/160 páginas); TD-55: backup/bulkextensions/bulkdids por defecto (`fd40c239`).
- Puntos explícitos de la misión: regex costosas en reportes CDR (`90b81905`) y contraseña AMI con caracteres especiales de punta a punta (`1fd87225`, verificado en vivo).
- Endurecimiento: troncales PJSIP sin auth identificadas solo por IP (`6d988fbd`); escape de etiquetas del menú en ~60 módulos (`a4156b19`).
- Pendientes diferidos cerrados: TD-56 (`412fc285`), SEC-23/TD-53/TD-54 (`9bd1a107`), lote del triage (`5743699b`), instalador/motor (`56189d78`), framework (`281c84ca`, `be0258e9`); firstboot `774a16c`.
- Regresión final: batería 23/23, smoke 27/27, CRUD 25/25, páginas 160/160, upgrade PASS.

## [0.8.0] — 2026-11-16 — Defectos de la revisión corregidos y pendientes cerrados

- Correcciones R1–R9 de las regresiones que introdujeron los fixes SEC/TD (backup, writequeuelog, recordings, digium_phones, paging, customerdb/inventorydb, tts, phpagiconf) y defectos extra: dictate/fax `FILTER()` con `-` final, gettext sin extensión, cron `custom` de colas, SQL en miscdests, puerto de troncales PJSIP ignorado. Detalle en SECURITY_AUDIT.md.
- Pruebas nuevas: escenarios SIPp G/H/I (auth rechazada, transferencia, saliente), CRUD web, actualización RPM, y suites unitarias por cada fix.
- RPM 2.12.0-8 (el Release no se había subido desde antes del programa).
- Regresión final: arnés 37/37, PHP 8.3 real OK, batería 18/18, smoke 27/27, CRUD web 25/25, upgrade 93/0.

## [0.7.1] — 2026-11-16 — Revisión independiente y corrección

- `queues/functions.inc/cron.php`: TD-32 seguía roto tras `8687b080` (el `case 'hourly'` reiniciaba `$cron` y todas las frecuencias aleatorias perdían `command`); día del mes aleatorio limitado a 1..28. Prueba nueva `framework/tests/queues_cron_test.php` (`32d5a185`).
- `tests/sipp/mission_scenarios.sh`: preflight que aborta ante datos ajenos, limpieza solo de filas marcadas, clave de MariaDB fuera del script, sondeos en lugar de esperas fijas (`32d5a185`, `f8f98e10`).
- Verificado en Docker: batería de misión 15/15 (dos corridas), smoke 27/27, arnés 32/32. Escenarios 1, 5, 11, 12 y 14 pasan a Verificado.
- MODERNIZATION_STATUS.md reescrito con estados respaldados por evidencia: el informe 0.7.0 declaraba cumplidos el registro PJSIP, la actualización RPM y los escenarios esenciales sin pruebas ejecutadas (`5fc7e9ae`).

## [0.7.0] — 2026-11-16 — Informe final consolidado del programa

- El informe final consolidado en MODERNIZATION_STATUS.md (los resultados por fase, los criterios de aceptación §15, las pendientes con método, las decisiones abiertas).
- El programa Tlania Fases 1–4 completas; Fase 5 backlog; Fase 6 parcial (10/17 verificados); Fase 7 informe este documento.
- El rig de escenarios runtime completo (runtime-compose.yaml + runtime_scenarios.sh + mission_scenarios.sh + 4 XMLs sipp) para reproducir la validación en cualquier momento.

## [0.6.1] — 2026-11-16 — DAHDI compilable contra EL10 (TD-13 build)

- Patch 7200: wrapper `from_timer` para kernels EL10 (RHEL 6.12 backportó el rename por debajo del gate 6.16) — backport de upstream 276c914.
- Test reproducible `dahdi_el10_build_test.sh`: fresh extract + serie 8 parches → exit 0, 33 .ko contra kernel-devel 6.12.0-264.16.1.el10_3 x86_64_v2.
- BUILD-ONLY: runtime con HW real sigue pendiente (TD-13/Fase 6).

## [0.5.4] — 2026-11-16 — Batería de misión: matriz de los 17 escenarios

- I2 idempotencia (diff=0) + I6 navegación E_ALL (14 módulos, hallazgos → TD-54).
- 17 escenarios: 8 verificados/parciales (interna, entrante, IVR, ringgroup, buzón, MoH, colgado-en-Gosub, recuperación + parking parcial) + CDR/CEL verificados; 9 pendientes con método documentado (sipp XML custom, llamada activa, trunk).
- TD-55: RPM instala 57/82 módulos (decisión M10). TD-56: retrieve muere con dir de módulo desinstalado. TD-54: hallazgos E_ALL runtime.

## [0.5.3] — 2026-11-16 — Escenarios A1–A5 verificados en runtime

- A2 cola cron_random: retrieve exit 0 (TD-32); A1 ringgroup: path ext-group→macro-dial→PJSIP ejecutado con originate; A5: GotoIf fijo + hint *21600 (TD-33/35); A3: [ivr-1] + fix desplegado (TD-31); A4: paging 8001 + page.agi pjsip (TD-34).
- TD-56 nuevo: retrieve_conf muere si queda el dir de un módulo desinstalado (usage registry consulta tablas eliminadas).

## [0.6.0] — 2026-11-16 — Entrega fusionada a main

- `main` avanzada por fast-forward a `b1e629ab` = todo el contenido de `modernization` (84+ commits del programa: SEC-1..22, TD-1..56, DAHDI, arnés 30/30, runtime smoke 27/27).
- PRs #1–#3 cerrados como superados (squash por área); #4 fusionado. Merge autorizado por el humano.

## [0.5.2] — 2026-11-16 — I2/I6 verificados + hallazgos runtime y packaging

- I2: retrieve_conf idempotente (diff=0 entre corridas). I6: navegación E_ALL de 14 módulos → 4 hallazgos runtime (TD-54, backlog).
- TD-55: el RPM instala 57/82 módulos (los 7 auditados faltantes instalados desde fuente para el test); decisión de packaging en M10. backup install flaky en 1ª corrida (PEAR escapeSimple TypeError) documentado.

## [0.5.1] — 2026-11-16 — Entrega: 4 PRs apilados por áreas

- Fase 6 runtime: install limpio + smoke **27/27** con imagen instalada (Asterisk 24/PHP 8.5.12, 25 llamadas SIPp con RTP).
- TEST_PLAN.md real (6 niveles con criterios).
- Entrega autorizada: PRs #1–#4 apilados por áreas (framework → módulos → DAHDI → docs), squash por área con SHAs de trazabilidad. Merge = decisión del equipo.
- Nota de infraestructura: el push requería helper de credencial explícito (el helper global de gh está autenticado con otra cuenta).

## [0.5.0] — 2026-11-16 — Fase 4 completa: tier-3 (F4-D) + módulos MEDIUM (F4-E)

- Auditoría profunda de los 82 árboles completada; 8 suites de regresión nuevas en la semana (arnés 30/30).
- F4-D: SEC-17/18 — customerdb/inventorydb drawListMenu + SQL + extract; phpagiconf borraba credenciales AMI; asternicivr fatal PHP 8 (`c0443a2b`, `be45a416`).
- F4-E: SEC-19..22 + funcionales HIGH — superfecta sinks/SQL/fuente dinámica; backup RCE por hooks de tarball (opt-in `--allow-restore-hooks`); tts fall-through + dialplan corruption; cidlookup SQL; digium conf injection (`da332fed`, `914d584a`, `96e5433e`).
- Diferidos no bloqueantes: SEC-23/TD-53 (adjacentes de writers, directiva L13).

## [0.4.3] — 2026-11-15 — Wave F4-C

- TD-42 cerrado: paging_get_devs y findmefollow_get a placeholders `?` + IsError; el UPDATE de findmefollow_get interpolaba grptime/pre_ring/needsconf sin escapar (ASTDB-derived) — 5 campos bindean.
- Suite callpath_fixes_test 78 → **82 asserts**; arnés 25/25; E_ALL gate exit 0; phpcs sin hallazgos nuevos.

## [0.4.2] — 2026-11-16 — Paquete DAHDI 3.4.0 para kernels modernos

- Serie de 7 parches commiteada en `patches/dahdi-3.4.0-modern-kernels/` (buildroot 0001/0003-0006 + 7000 propio: `.o_shipped`→cp + objtool-exclude + loader opt-in por IBT; 7100 propio: opvxa1200 `ccflags-y` + `DAHDI_SPAN_OPS` incondicional).
- Validación: tarball limpio → serie → `make modules` **exit 0, 33 .ko** contra kernel 7.3.4/gcc 16 (más nuevo que EL10).
- README con receta, knobs y notas de empaquetado EL10 (EPEL no trae dahdi → RPM propio en M10); pr77 como referencia (conflicta, cobertura equivalente).

## [0.4.1] — 2026-11-15 — Wave F4-B

- SEC-16/TD-41 cerrado: ivr (change_destination/delete/save_entries), findmefollow (4 funciones + guard :531), paging (page-group) — todos a placeholders `?` + IsError; queue_conf iface documentado safe-by-construction con pins.
- Suite callpath_fixes_test 41 → **78 asserts** RED(25)→GREEN; arnés 25/25; E_ALL gate exit 0.
- Investigación DAHDI registrada (TD-13): upstream oficial 3.4.0 (jun 2024); backports necesarios para kernels 6.x; fork Openvox con builds actuales; EPEL 10 no lo trae — decisión HW sigue abierta.

## [0.4.0] — 2026-11-15 — Fase 4-A: fixes de tránsito de llamada + compuerta E_ALL

- Harness E_ALL (94 archivos include-sweep, `97fd2fb4`): baseline exit 1 → **exit 0** tras las correcciones.
- 13 fixes en 6 módulos + generador (8 commits, `4ae26a43`..`eda11fdb`): ivr tabla typo (destinos nunca se aplicaban) + SQLi parametrizada; queues TypeError PHP 8 en retrieve_conf + escapes posicionales; findmefollow GotoIf malformado (pisaba __ALERT_INFO) + hints pjsip; paging SPAGE llega a PJSIP; voicemail guard imap + switch muerto; ringgroups guard; ext_meetme pruning typo.
- Suite callpath_fixes_test (41 asserts) RED(29)→GREEN; arnés **25/25 PASS**; phpcs estable 1E+22W.
- Adjacentes diferidos: SEC-16/TD-41 (SQL adyacente), FOLLOWME_AUTO_CREATE:531, queue_conf iface.

## [0.3.1] — 2026-11-15 — Wave SEC-2

- `e4e4af34` SEC-11: manager deny/permit escapados (test renderiza la página real con fila hostil; 32 asserts).
- `ba9b830f` TD-11: 8 clases muertas del generador eliminadas (111 líneas, cero llamadores probados, emisión byte-idéntica); `exec_sipaddheader` RETENIDO por llamadores vivos → TD-30/SEC-14.
- `4bce9bbb` SEC-12: DICTFILE/DICTFMT/RECFILE sanitizados (patrón doble capa), guard muerto de recordings reemplazado, auditoría de flujo por variable.
- TD-30: migración `SIPAddHeader`→`HASH(__SIPHEADERS)` en dialparties.agi + directory.agi (hook b() agregado al dialopts de macro-dial; twins phpagi con `set_sipheader()`; 33 asserts RED→GREEN; test nuevo en el arnés → 23/23).
- Arnés 23/23 PASS; phpcs estable 1E+22W.

## [0.3.0] — 2026-11-15 — Wave SEC: los 10 hallazgos de seguridad corregidos

- 5 writers paralelos (superficies disjuntas): `69a7dd01` fax SEC-1 (CRITICAL) · `5d351d25` music SEC-2 · `ab85dbe0` manager SEC-4 + asterisk-cli SEC-5 · `89b33670` callback/dictate/timeconditions SEC-6/7/8 · `b812542a` writequeuelog SEC-10 + conferences SEC-9 + motif SEC-3.
- 5 tests de regresión nuevos (121 assertions totales) con evidencia RED→GREEN; arnés completo **21/21 PASS**; phpcs global estable 1E+22W.
- Estado honesto: **Corregido, pendiente de validación runtime** (Fase 6 lab).
- Follow-ups registrados: SEC-11 (deny/permit escaping), SEC-12 (DICTFILE/DICTFMT + RECFILE), SEC-13 (doc fax ASCII).
- MODULE_AUDIT 82/82 tiers + SECURITY_AUDIT.md producidos con la auditoría profunda.

## [0.2.1] — 2026-11-15 — Fase 3 estática cerrada

- Arnés completo `framework/tests/`: **11/11 PASS** — línea base de regresión del programa.
- TD-7 cerrado sin cambio: los 3 sitios debug_backtrace no mutan parámetros (falso positivo heurístico, verificado por lectura).
- Decisión de entrega registrada: chained PRs por área (elección del humano); DAHDI/TD-13 sigue pendiente.
- Auditoría profunda de los 61 árboles restantes lanzada en background (Fase 4).

## [0.2.0] — 2026-11-15 — Fase 2 estática completada + primeros bloqueadores corregidos

- Mapa de riesgos del explorador integrado: PHP 8.5 vivo esencialmente limpio (falsos positivos resueltos: each()=jQuery, mysql_*=columnas, strftime=shim, ctors PHP4=shims); chan_sip 100% gated; ext_macro emite solo Gosub.
- ASTERISK24_COMPATIBILITY.md producido con evidencia path:line; TECHNICAL_DEBT.md TD-1..TD-16; MODULE_AUDIT.md con tiers (21 árboles).
- **fix TD-1**: `core/functions.inc.php:2086` `'0x68'`→`'104'` — phpcs scoped exit 0, dialplan_engine_test ALL PASS.
- **fix TD-3/E2**: `PEAR.php` track_errors no-op documentado con phpcs:ignore — db_connect_test ALL PASS.
- phpcs global: 3E+22W → **1E+22W** (restante: vendor aceptado TD-3/E3).

## [0.1.1] — 2026-11-15 — Línea base estática (Fase 1 cerrada)

- php -l sweep: 571/571 sin errores de sintaxis (PHP 8.5.12) — criterio de aceptación de sintaxis cumplido y documentado.
- PHPCompatibility 8.3–8.5: 3 ERROR + 22 WARNING en 14 archivos (exit 2), detalle y clasificación en PHP85_COMPATIBILITY.md y TECHNICAL_DEBT.md (TD-1…TD-10).
- Corrección de conteo: 82 árboles top-level (no 84); matriz MODULE_AUDIT generada por script.

## [0.1.0] — 2026-11-15 — Fase 1 Descubrimiento

- Creado `docs/modernization/` con los 12 documentos obligatorios de la misión + este changelog.
- Inventario completo versionado: 1921 archivos clasificados (INVENTORY.md + INVENTORY_FILES.md generado), 84 módulos descubiertos + framework + build.
- Línea base estática lanzada: `php -l` sweep (571 PHP, PHP 8.5.12) y PHPCompatibility `testVersion 8.3-8.5` sobre el repo completo (resultados a TEST_RESULTS.md al finalizar).
- Matriz MODULE_AUDIT.md generada con los 84 módulos en estado inicial "en auditoría".
- Triage inicial crudo documentado (señales, no hallazgos): ver MODERNIZATION_STATUS.md §Problemas encontrados.
- Sin cambios de código todavía.
