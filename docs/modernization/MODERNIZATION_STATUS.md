# MODERNIZATION_STATUS — continuidad entre sesiones

> Verificar contra el estado real de Git antes de continuar: `git -C tlaniaPBX status --short --branch && git log -1 --oneline`. Nunca asumir que una tarea está terminada porque aparece aquí (misión §17). Estados permitidos (misión §15): **Verificado**, **Corregido, pendiente de validación**, **No probado**, **Bloqueado**, **No compatible**.

Última actualización: 2026-11-19 (cierre de documentación, tras la validación en el servidor real y la CI). Este documento reemplaza el "informe final" anterior, que marcaba como cumplidos criterios sin evidencia (registro PJSIP, actualización RPM, escenarios esenciales).

## Objetivo actual
Modernización integral de tlaniaPBX para Tlania: AlmaLinux 10 x86_64 / Asterisk 24 / PHP 8.5 (piso 8.3) / MariaDB 11.8 / Apache 2.4 + PHP-FPM / PJSIP / CDR-CEL ODBC / systemd / RPM-DNF.

El trabajo de código está terminado y validado en Docker y en un servidor real AlmaLinux 10. **No se declara compatibilidad total**: quedan pruebas que necesitan cosas que el laboratorio no tiene (ver Pendientes).

## Estado por fase

| Fase | Estado | Evidencia |
|---|---|---|
| 1 — Descubrimiento | **Completa**: 1921/1921 archivos inventariados, 82 árboles | INVENTORY.md, INVENTORY_FILES.md |
| 2 — Auditoría | **Completa**: SEC-1..23, TD-1..58 | SECURITY_AUDIT.md, TECHNICAL_DEBT.md |
| 3 — Bloqueadores | **Completa** para SEC-1..22 (corregidos con pruebas RED→GREEN) | TEST_RESULTS.md |
| 4 — Módulos | **Completa** (auditoría profunda de los 82 árboles + correcciones) | MODULE_AUDIT.md |
| 5 — Deuda estructural | **Parcial**: TD-53, TD-55 y TD-58 corregidos; TD-16 diferido por decisión; TD-8 se corrige al tocar cada archivo | TECHNICAL_DEBT.md |
| 6 — Validación integral | **Completa en laboratorio**: Docker y servidor real (VM AlmaLinux 10.3, SELinux enforcing, teléfono GXP1610 físico). Sin probar: migración desde EL8 y hardware (ver Pendientes) | TEST_RESULTS.md, install-el10/ |
| 7 — Cierre | **Completa** (2026-11-19): CHANGELOG 1.1.0/1.2.0, este estado, riesgos residuales | CHANGELOG.md |

## Criterios de aceptación (misión §15)

| Criterio | Estado | Evidencia / motivo |
|---|---|---|
| Archivos versionados 100 % inventariados | **Verificado** | 1921/1921 |
| Código PHP instalable con sintaxis válida | **Verificado** | `php -l` sobre todos los PHP versionados con 8.5.12: 0 errores |
| PHP 8.5 sin incompatibilidades críticas | **Verificado** (estático + runtime parcial) | PHPCompatibility 8.3–8.5; compuerta E_ALL; navegación web E_ALL delta 0 |
| PHP 8.3 compatibilidad | **Verificado** | suites PHP y `php -l` en PHP 8.3.36 real (`php:8.3-cli`); fatal sin ext-gettext corregido (`7acb4565`); 2026-11-19: los 19 forks compilan y pasan sus pruebas con el PHP 8.3.36 de AlmaLinux en CI |
| Asterisk 24 sin APIs eliminadas obligatorias | **Verificado** | dialplan generado sin `Macro(`/`DeadAGI`/`MYSQL(`/`VALID_EXTEN`; smoke "no Macro(" PASS |
| PJSIP escenarios esenciales | **Verificado** | registro con auth, rechazo de auth, interna, saliente por troncal, transferencia REFER (batería 18/18) |
| Dialplan generación y ejecución | **Verificado** para los escenarios probados | Gosub, colgado en Gosub, CF, IVR, ringgroup |
| MariaDB 11.8 integración | **Verificado** | stack con MariaDB 11.8.8; CDR por ODBC persistido |
| CDR/CEL persistencia | **Verificado** (CDR); CEL habilitado | escenario B: CDR ANSWERED billsec>0 |
| Instalación RPM sin `--nodeps` | **Verificado** en Docker y en el servidor real | capas RPM instaladas con dnf; smoke 27/27; instalación paso a paso en AlmaLinux 10.3 (install-el10/) |
| Actualización preserva datos | **Verificado** | Línea EL10: `tests/upgrade/rpm_upgrade_test.sh` 93/0 (`dnf upgrade` desde `bca33d33` + reinstalación). Debian 13: `tests/upgrade/deb_upgrade_test.sh` (actualización con datos, remove, purge y reinstalación del `.deb`) |
| Migración desde Issabel 4/5 en EL8 | **No probado** | no hay un respaldo de un servidor EL8 para restaurar |
| Módulos 100 % auditados | **Verificado** (auditoría); estado funcional runtime parcial | MODULE_AUDIT.md |
| Seguridad sin críticas/altas sin mitigar | **Verificado** para SEC-1..22 y R1–R9 (regresiones de los propios fixes, corregidas); SEC-23 (LOW) corregido en `9bd1a107` | SECURITY_AUDIT.md |
| Regresión sin fallos críticos | **Verificado** | arnés 37/37, batería 18/18, smoke 27/27, CRUD web 25/25; batería del servidor real (`tests/real-server/`) en verde; CI de los 19 forks en verde |
| Documentación consistente | **Verificado** (2026-11-19) | estados de TECHNICAL_DEBT, SECURITY_AUDIT, este documento y el CHANGELOG conciliados; TEST_RESULTS.md conserva el historial de depuración, marcado como superado |
| Evidencia reproducible | **Verificado** | comandos en TEST_RESULTS.md; `tests/sipp/mission_scenarios.sh`; `docker/tests/smoke.sh`; `tests/real-server/vm.sh`; CI `.github/workflows/deb13.yml` (TEST_PLAN.md) |

## Escenarios funcionales (misión §11.4) — 17

- **Verificados (17/17)** con `tests/sipp/mission_scenarios.sh` (22/22) y el smoke: registro con auth, interna, entrante por DID, saliente por troncal, IVR con DTMF, ringgroup, cola con agente, buzón, transferencia (REFER), música en espera, grabación, desvío CF, parqueo, conferencia, colgado en Gosub, auth rechazada, recuperación.
- CDR/CEL transversal: **Verificado**. Nivel web: CRUD con persistencia **Verificado** (`tests/web/crud_test.sh` 25/25).

## Verificación de la sesión de revisión (2026-11-16)

Commits `32d5a185` y `f8f98e10` (ver TEST_RESULTS.md, "Revisión y verificación en Docker"):
- TD-32 (cron aleatorio de colas) **seguía roto** tras `8687b080`; corregido y cubierto por `framework/tests/queues_cron_test.php` (RED 9 fallos → GREEN); verificado en runtime (crontab `38 21 25 3 * ... --id=800`).
- `tests/sipp/mission_scenarios.sh`: preflight contra datos ajenos, limpieza acotada, clave por `MYSQL_PWD`, sondeos en lugar de esperas fijas. 15/15 PASS en dos corridas.
- Smoke 27/27 en `tlania-dev`. Contra `tlania-runtime` las llamadas SIPp del smoke fallan porque el endpoint de prueba `sipp` de la imagen se identifica por `172.30.0.0/24` y ese stack usa `172.31.0.0/24` (configuración de laboratorio, no del producto).

## Pendientes

Ninguno de código abierto. Quedan pruebas que necesitan algo que el laboratorio no tiene:

| Pendiente | Qué hace falta |
|---|---|
| Migración desde Tlania en EL8 | un respaldo de un servidor EL8 |
| DAHDI con hardware (TD-13) | una tarjeta DAHDI. Sin tarjeta ya se verificó en la VM: compila, carga, crea spans dinámicos, la GUI los muestra y descarga limpio; faltan los drivers de tarjetas |
| Teléfonos Digium serie D (TD-15) | un teléfono; DPMA 3.6.13 existe para Asterisk 24 |
| Correo hacia Internet | un relay de salida (el correo se validó dentro de la red: puerto 587, webmail, fax a correo). Ya se validaron la llamada saliente real por una pasarela SIP y WebRTC con un navegador real (2026-11-19, ver install-el10/12-pruebas-modulos.md); falta un proveedor SIP de Internet |

Fuera de alcance: `callcenter` (archivado upstream).

## Decisiones tomadas (2026-11-17)

1. **TD-16** (partir `core/functions.inc.php`, 9.4k líneas): diferido. No hay defecto funcional asociado y es la mayor superficie de regresión del producto; se aborda solo con cobertura de pruebas previa por área.
2. **`tlaniapbx-mysql-lookup`**: se acepta la segunda conexión por búsqueda (cada AGI es un proceso: no hay caché entre invocaciones; el costo es una conexión local).
3. **`.ipbx-orig` en instalación nueva**: no se crea. Lo reemplazado son los ejemplos del paquete de Asterisk, reproducibles desde el paquete; en actualizaciones los archivos editados se conservan y la versión nueva va como `.ipbxnew`.
4. **DAHDI con hardware real (TD-13)**: el build EL10 compila y el módulo carga y funciona con spans dinámicos en la VM (2026-11-19); la validación de los drivers de tarjetas queda para el equipo con hardware.
5. **Laboratorio**: el endpoint de prueba `sipp` de la imagen identifica `172.30.0.0/24`; el smoke se corre en `tlania-dev` y las baterías en `tlania-runtime` (limitación solo del laboratorio).
6. **Publicación**: `main` = `modernization` en el fork, por fast-forward tras cada commit (autorizado por el humano).

## Decisiones tomadas (2026-11-19)

1. **TD-55**: `install_amp` instala 76 de los 78 módulos; `motif` y `digium_phones` quedan manuales (sin `chan_motif`/`res_xmpp` en Asterisk 24; DPMA es un binario cerrado aparte). Reemplaza la decisión del 16-11 (60 por defecto).
2. **CI**: un workflow igual en los 19 forks; los forks vecinos se leen con deploy keys de solo lectura (elegido por el humano).
3. **Temas `tania*`**: van en el paquete principal de framework. El tema original `tenant` se eliminó (2026-11-19) y `tania3` es el tema por defecto y de respaldo.

## Siguiente tarea concreta
Prueba de migración desde un Issabel EL8, cuando haya un respaldo. Después, las validaciones de hardware de la tabla de pendientes, a medida que haya equipos.

## Historial
Detalle de las olas anteriores (SEC, F4-A..E, entrega con 4 PRs apilados por área y fast-forward de `main`): CHANGELOG.md, COMMITS.md y `odd/tasks/tlaniapbx-modernization.md` (nivel workspace).
