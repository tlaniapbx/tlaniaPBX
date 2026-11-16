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
| PHP 8.3 compatibilidad | **Verificado solo estáticamente** | PHPCompatibility testVersion 8.3; no hay ejecución en un PHP 8.3 real |
| Asterisk 24 sin APIs eliminadas obligatorias | **Verificado** | dialplan generado sin `Macro(`/`DeadAGI`/`MYSQL(`/`VALID_EXTEN`; smoke "no Macro(" PASS |
| PJSIP escenarios esenciales | **Parcial** | registro con auth digest Verificado; rechazo de auth, saliente y transferencia No probados |
| Dialplan generación y ejecución | **Verificado** para los escenarios probados | Gosub, colgado en Gosub, CF, IVR, ringgroup |
| MariaDB 11.8 integración | **Verificado** | stack con MariaDB 11.8.8; CDR por ODBC persistido |
| CDR/CEL persistencia | **Verificado** (CDR); CEL habilitado | escenario B: CDR ANSWERED billsec>0 |
| Instalación RPM sin `--nodeps` | **Verificado** en Docker | capas RPM instaladas con dnf; smoke 27/27 |
| Actualización preserva datos | **No probado** | solo pruebas unitarias del mecanismo `.ipbxnew`; falta `dnf upgrade` real sobre una instalación con datos |
| Módulos 100 % auditados | **Verificado** (auditoría); estado funcional runtime parcial | MODULE_AUDIT.md |
| Seguridad sin críticas/altas sin mitigar | **Verificado** para SEC-1..22; SEC-23 (LOW) abierto | SECURITY_AUDIT.md |
| Regresión sin fallos críticos | **Verificado** | arnés `framework/tests/` 32/32 |
| Documentación consistente | **Parcial** | TEST_RESULTS.md conserva el historial de depuración del registro marcado como superado |
| Evidencia reproducible | **Verificado** | comandos en TEST_RESULTS.md; `tests/sipp/mission_scenarios.sh`; `docker/tests/smoke.sh` |

## Escenarios funcionales (misión §11.4) — 17

- **Verificados (10)**: 1 registro PJSIP con auth, 2 llamada interna, 5 IVR con DTMF, 6 ringgroup, 8 buzón de voz, 11 grabación, 12 desvío CF, 14 conferencia, 15 colgado durante Gosub, 17 recuperación de conexiones.
- **Parciales (4)**: 3 entrante (sin ruta DID formal), 7 cola (sin agentes), 10 música en espera (clase activa, no escuchada en llamada), 13 parking (contextos generados, sin parqueo real).
- **No probados (3)**: 4 saliente (necesita trunk de prueba), 9 transferencia, 16 rechazo de auth (401/403 con clave errónea).
- CDR/CEL transversal: **Verificado**.
- Nivel web (§11 nivel 5): navegación de 15 páginas HTTP 200 **Verificado**; formularios CRUD con persistencia y Playwright **No probados**.

## Verificación de la sesión de revisión (2026-11-16)

Commits `32d5a185` y `f8f98e10` (ver TEST_RESULTS.md, "Revisión y verificación en Docker"):
- TD-32 (cron aleatorio de colas) **seguía roto** tras `8687b080`; corregido y cubierto por `framework/tests/queues_cron_test.php` (RED 9 fallos → GREEN); verificado en runtime (crontab `38 21 25 3 * ... --id=800`).
- `tests/sipp/mission_scenarios.sh`: preflight contra datos ajenos, limpieza acotada, clave por `MYSQL_PWD`, sondeos en lugar de esperas fijas. 15/15 PASS en dos corridas.
- Smoke 27/27 en `issabel-dev`. Contra `issabel-runtime` las llamadas SIPp del smoke fallan porque el endpoint de prueba `sipp` de la imagen se identifica por `172.30.0.0/24` y ese stack usa `172.31.0.0/24` (configuración de laboratorio, no del producto).

## Pendientes (en orden de prioridad)

1. Prueba de actualización real: instalar la versión anterior con datos (extensiones, troncales, `*_custom.conf`), `dnf upgrade` a la actual, verificar que todo se preserva.
2. Escenarios 4 (saliente con trunk de prueba hacia sipp), 9 (transferencia) y 16 (rechazo de auth).
3. Nivel web completo: CRUD con persistencia (Playwright o equivalente).
4. Ejecución en un PHP 8.3 real (no solo análisis estático).
5. Laboratorio: alinear el identify del endpoint de prueba `sipp` con la red de `issabel-runtime` (o hacerlo configurable) para que `smoke.sh` funcione en ambos stacks.
6. Backlog no bloqueante: SEC-23, TD-53, TD-54, TD-56; Fase 5 (TD-16, TD-55, TD-58).

## Decisiones abiertas del equipo

1. DAHDI con hardware real (TD-13): mantener o retirar. El build EL10 ya compila (`patches/dahdi-3.4.0-modern-kernels/`).
2. TD-55: empaquetar los 25 módulos que no entran en el RPM o documentarlos como no instalados.
3. Publicación: la rama local `modernization` tiene commits sin pushear sobre `origin/main` (`git log --oneline origin/main..modernization`). Push y PR son decisión del humano.

## Siguiente tarea concreta
Pendiente 1: prueba de actualización RPM con datos.

## Historial
Detalle de las olas anteriores (SEC, F4-A..E, entrega con 4 PRs apilados por área y fast-forward de `main`): CHANGELOG.md, COMMITS.md y `odd/tasks/issabelpbx-modernization.md` (nivel workspace).
