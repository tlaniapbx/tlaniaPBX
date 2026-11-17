# MODERNIZATION_STATUS — continuidad entre sesiones

> Verificar contra el estado real de Git antes de continuar: `git -C issabelPBX status --short --branch && git log -1 --oneline`. Nunca asumir que una tarea está terminada porque aparece aquí (misión §17). Estados permitidos (misión §15): **Verificado**, **Corregido, pendiente de validación**, **No probado**, **Bloqueado**, **No compatible**.

Última actualización: 2026-11-16 (sesión de revisión). Este documento reemplaza el "informe final" anterior, que marcaba como cumplidos criterios sin evidencia (registro PJSIP, actualización RPM, escenarios esenciales).

## Objetivo actual
Modernización integral de issabelPBX para Tlania: AlmaLinux 10 x86_64 / Asterisk 24 / PHP 8.5 (piso 8.3) / MariaDB 11.8 / Apache 2.4 + PHP-FPM / PJSIP / CDR-CEL ODBC / systemd / RPM-DNF.

**El programa NO está completo.** No se declara compatibilidad total del sistema.

## Estado por fase

| Fase | Estado | Evidencia |
|---|---|---|
| 1 — Descubrimiento | **Completa**: 1921/1921 archivos inventariados, 82 árboles | INVENTORY.md, INVENTORY_FILES.md |
| 2 — Auditoría | **Completa**: SEC-1..23, TD-1..58 | SECURITY_AUDIT.md, TECHNICAL_DEBT.md |
| 3 — Bloqueadores | **Completa** para SEC-1..22 (corregidos con pruebas RED→GREEN) | TEST_RESULTS.md |
| 4 — Módulos | **Completa** (auditoría profunda de los 82 árboles + correcciones) | MODULE_AUDIT.md |
| 5 — Deuda estructural | **No iniciada** (backlog: TD-16, TD-53, TD-55, TD-58) | TECHNICAL_DEBT.md |
| 6 — Validación integral | **Parcial** (ver criterios y escenarios) | TEST_RESULTS.md |
| 7 — Cierre | **No iniciada** | — |

## Criterios de aceptación (misión §15)

| Criterio | Estado | Evidencia / motivo |
|---|---|---|
| Archivos versionados 100 % inventariados | **Verificado** | 1921/1921 |
| Código PHP instalable con sintaxis válida | **Verificado** | `php -l` sobre todos los PHP versionados con 8.5.12: 0 errores |
| PHP 8.5 sin incompatibilidades críticas | **Verificado** (estático + runtime parcial) | PHPCompatibility 8.3–8.5; compuerta E_ALL; navegación web E_ALL delta 0 |
| PHP 8.3 compatibilidad | **Verificado** | suites PHP y `php -l` en PHP 8.3.36 real (`php:8.3-cli`); fatal sin ext-gettext corregido (`7acb4565`) |
| Asterisk 24 sin APIs eliminadas obligatorias | **Verificado** | dialplan generado sin `Macro(`/`DeadAGI`/`MYSQL(`/`VALID_EXTEN`; smoke "no Macro(" PASS |
| PJSIP escenarios esenciales | **Verificado** | registro con auth, rechazo de auth, interna, saliente por troncal, transferencia REFER (batería 18/18) |
| Dialplan generación y ejecución | **Verificado** para los escenarios probados | Gosub, colgado en Gosub, CF, IVR, ringgroup |
| MariaDB 11.8 integración | **Verificado** | stack con MariaDB 11.8.8; CDR por ODBC persistido |
| CDR/CEL persistencia | **Verificado** (CDR); CEL habilitado | escenario B: CDR ANSWERED billsec>0 |
| Instalación RPM sin `--nodeps` | **Verificado** en Docker | capas RPM instaladas con dnf; smoke 27/27 |
| Actualización preserva datos | **Verificado** | `tests/upgrade/rpm_upgrade_test.sh` 93/0: `dnf upgrade` desde `bca33d33` + reinstalación |
| Módulos 100 % auditados | **Verificado** (auditoría); estado funcional runtime parcial | MODULE_AUDIT.md |
| Seguridad sin críticas/altas sin mitigar | **Verificado** para SEC-1..22 y R1–R9 (regresiones de los propios fixes, corregidas); SEC-23 (LOW) abierto | SECURITY_AUDIT.md |
| Regresión sin fallos críticos | **Verificado** | arnés 37/37, batería 18/18, smoke 27/27, CRUD web 25/25 |
| Documentación consistente | **Parcial** | TEST_RESULTS.md conserva el historial de depuración del registro marcado como superado |
| Evidencia reproducible | **Verificado** | comandos en TEST_RESULTS.md; `tests/sipp/mission_scenarios.sh`; `docker/tests/smoke.sh` |

## Escenarios funcionales (misión §11.4) — 17

- **Verificados (17/17)** con `tests/sipp/mission_scenarios.sh` (22/22) y el smoke: registro con auth, interna, entrante por DID, saliente por troncal, IVR con DTMF, ringgroup, cola con agente, buzón, transferencia (REFER), música en espera, grabación, desvío CF, parqueo, conferencia, colgado en Gosub, auth rechazada, recuperación.
- CDR/CEL transversal: **Verificado**. Nivel web: CRUD con persistencia **Verificado** (`tests/web/crud_test.sh` 25/25).

## Verificación de la sesión de revisión (2026-11-16)

Commits `32d5a185` y `f8f98e10` (ver TEST_RESULTS.md, "Revisión y verificación en Docker"):
- TD-32 (cron aleatorio de colas) **seguía roto** tras `8687b080`; corregido y cubierto por `framework/tests/queues_cron_test.php` (RED 9 fallos → GREEN); verificado en runtime (crontab `38 21 25 3 * ... --id=800`).
- `tests/sipp/mission_scenarios.sh`: preflight contra datos ajenos, limpieza acotada, clave por `MYSQL_PWD`, sondeos en lugar de esperas fijas. 15/15 PASS en dos corridas.
- Smoke 27/27 en `issabel-dev`. Contra `issabel-runtime` las llamadas SIPp del smoke fallan porque el endpoint de prueba `sipp` de la imagen se identifica por `172.30.0.0/24` y ese stack usa `172.31.0.0/24` (configuración de laboratorio, no del producto).

## Pendientes (en orden de prioridad)

1. Endurecimiento PJSIP: un troncal sin autenticación también se identifica por usuario (`endpoint_identifier_order` = `ip,username,anonymous`), así que un INVITE desde cualquier IP con `From: <nombre del troncal>` entra por `from-trunk` (llamadas entrantes falsas a DIDs, no salientes). Propuesta: `identify_by=ip` en los endpoints de troncal sin `auth`.
2. Laboratorio: identify del endpoint de prueba `sipp` fijo a `172.30.0.0/24` (el smoke no corre en `issabel-runtime`).
3. Backlog no bloqueante: SEC-23, TD-53, TD-54, TD-56; Fase 5 (TD-16, TD-55, TD-58).

Cerrados en esta sesión: escape de etiquetas de `drawListMenu()` en todos los llamadores (`a4156b19`); install_amp conservando confs con secretos (comportamiento correcto, documentado).

## Decisiones abiertas del equipo

1. DAHDI con hardware real (TD-13): mantener o retirar. El build EL10 ya compila (`patches/dahdi-3.4.0-modern-kernels/`).
2. TD-55: empaquetar los 25 módulos que no entran en el RPM o documentarlos como no instalados.
3. Publicación: `main` = `modernization` en el fork, actualizados por fast-forward tras cada commit (autorizado por el humano el 2026-11-16).

## Siguiente tarea concreta
Pendiente 1: endurecimiento de identificación de troncales PJSIP sin auth.

## Historial
Detalle de las olas anteriores (SEC, F4-A..E, entrega con 4 PRs apilados por área y fast-forward de `main`): CHANGELOG.md, COMMITS.md y `odd/tasks/issabelpbx-modernization.md` (nivel workspace).
