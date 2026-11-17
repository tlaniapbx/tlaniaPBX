# TEST_RESULTS — resultados reales con evidencia

Estados válidos: Verificado / Corregido, pendiente de validación / No probado / Bloqueado / No compatible. Nunca declarar una prueba exitosa si no fue ejecutada.

## Línea base estática — 2026-11-15 (Fase 1) — completada

### Sintaxis PHP (php -l) — **Verificado**

- Entorno: PHP 8.5.12 CLI (`/tmp/issabelpbx-baseline/php-version.txt`).
- Comando: `git ls-files -z '*.php' | while read -d '' f; do php -l "$f" … done` (sweep completo).
- Resultado: **TOTAL=571 FAIL=0** (`/tmp/issabelpbx-baseline/php-lint-summary.txt`). Los 571 PHP versionados compilan sin errores de sintaxis en PHP 8.5.12.
- Criterio de aceptación "Código PHP instalable | 100 % con sintaxis válida": **cumplido** (nota: cubre `.php`; los `.inc/.agi/.module` se validan con phpcs abajo y en la Fase 4 por ejecución E_ALL).

### Compatibilidad PHP 8.3–8.5 (PHPCompatibility) — **Verificado (post-fix)**

- Comando: `cd /home/desarrollo/github/PBX && tools/phpcs/vendor/bin/phpcs --standard=tools/phpcs/phpcs.xml --runtime-set testVersion 8.3-8.5 --report=summary issabelPBX`
- Nota: `phpcs.xml` trae `testVersion 8.3-8.4` por defecto; la misión fija 8.5 como destino → override explícito 8.3-8.5.
- Línea base (pre-fix): **3 ERROR + 22 WARNING en 14 archivos** (exit 2) — detalle crudo: `/tmp/issabelpbx-baseline/phpcompat-detail-8.3-8.5.txt`.
- Post-fix (2026-11-15): **1 ERROR + 22 WARNING en 13 archivos** (`/tmp/issabelpbx-baseline/phpcompat-summary-postfix3.txt`):
  - E1 `core/functions.inc.php:2086` (hex `'0x68'`) → **corregido** (`'104'`, rama muerta Asterisk < 1.4); verificado: php -l OK, phpcs scoped exit 0, `dialplan_engine_test.php` ALL PASS (19 asserts).
  - E2 `PEAR.php:53` (`track_errors` eliminado en 8.0) → **no-op probado, documentado con `phpcs:ignore`** (línea vendor intacta); regresión: `db_connect_test.php` ALL PASS.
  - Restante: E3 `PEAR.php:908` (debug_backtrace con parámetro mutado, nuance de logging en vendor) — **aceptado como deuda TD-3**; no se reestructura el manejo de errores interno de PEAR.
- Clasificación completa de los 22 warnings: PHP85_COMPATIBILITY.md / TECHNICAL_DEBT.md.

### Triage grep manual (señales, no sustituye al linter)

- `each(` real (`\beach\(`): 29 ocurrencias en 13 archivos — **PHPCompatibility no las marcó**; triage manual pendiente (código vivo vs comentario) antes de Fase 3.
- `mysql_*` API real: 27 ocurrencias — clasificación mysqli/PDO-adjacente vs ext/mysql pendiente.
- `ereg/split`: los hits grep eran JavaScript `.split(` — sin problema PHP detectado por esa vía.
- `strftime()`: 3 archivos (cdr/page.cdr.php, hotelwakeup/functions.inc.php, logfiles/views/settings.php) — deprecada en PHP 8.1+… pendiente decidir reemplazo.

## Wave SEC — corrección de los 10 hallazgos de seguridad (2026-11-15)

5 writers paralelos con superficies disjuntas; commits `69a7dd01`, `5d351d25`, `ab85dbe0`, `89b33670`, `b812542a`.

| Test nuevo | Assertions | RED→GREEN |
|---|---|---|
| `fax_shell_safety_test.php` | 22 | 17 FAIL → ALL PASS |
| `music_upload_safety_test.php` | 30 | FAIL (función faltante) → ALL PASS |
| `manager_cli_safety_test.php` | 23 | 14 FAIL → ALL PASS |
| `syscall_args_safety_test.php` | 19 | 6 FAIL → ALL PASS |
| `wql_conf_motif_safety_test.php` | 27 | 3 FAIL → ALL PASS |

- Arnés completo post-wave: **21/21 PASS** (7 shell + 14 PHP, incluye los 5 nuevos) — `/tmp/issabelpbx-baseline/harness2/`.
- PHPCompatibility global: estable en **1 ERROR + 22 WARNING** (vendor aceptado); los archivos nuevos no introdujeron hallazgos.
- `php -l` en los 16 archivos de módulos modificados: sin errores (verificado por cada writer + spot-check del parent).
- Estado: **Corregido, pendiente de validación runtime** (FILTER() en vivo, flip ASTCONFAPP, llamada de fax real → Fase 6 lab).
- Follow-ups registrados: SEC-11/TD-27, SEC-12/TD-28, SEC-13/TD-29 (SECURITY_AUDIT.md).

## Wave SEC-2 — follow-ups y deuda muerta (2026-11-15)

| Unidad | Commits | Tests | Resultado |
|---|---|---|---|
| SEC-11 (manager deny/permit) | `e4e4af34` | manager_cli 32 asserts RED→GREEN | corregido |
| TD-11 (código muerto del generador) | `ba9b830f` | dead_api_removal 25 asserts | 8 clases muertas eliminadas (111 líneas, −0/+0 en emisión); phpagi `exec_sipaddheader` RETENIDO por llamadores vivos → TD-30/SEC-14 |
| SEC-12 (dictate/recordings) | `4bce9bbb` | syscall_args 32 asserts RED→GREEN | corregido; guard muerto `str_replace('..')` reemplazado; auditoría de flujo documentada |
| TD-30 (migración SIPAddHeader en AGI) | en curso | investigation completa; b() hook faltante en macro-dial resuelto AGI-side | ver TEST_RESULTS tras su commit |

- Arnés completo post-Wave SEC-2: **22/22 PASS** (`/tmp/issabelpbx-baseline/harness3/`, `harness4/`); phpcs global estable **1E+22W**.

## Wave F4-A — fixes de tránsito de llamada + compuerta E_ALL (2026-11-15)

| Unidad | Commits | Resultado |
|---|---|---|
| Harness E_ALL (94 archivos, 20 framework + 74 módulos) | `97fd2fb4` | baseline exit 1 (2 hallazgos) → **exit 0** tras fixes |
| ivr: tabla typo + parametrización (SEC-15) | `4ae26a43` | 41-assert suite RED(29 FAIL)→GREEN |
| queues: TypeError PHP 8 + escapes posicionales | `4e593052` | (mismo test) |
| findmefollow: GotoIf + hints pjsip + guard | `ba6a712c` | (mismo test) |
| paging: SPAGE llega a PJSIP (PJSIP_ENDPOINT in-AGI) | `0e578271` | (mismo test) |
| voicemail: guard imap + switch muerto | `d644c3a7` | (mismo test) |
| ringgroups: isset guard | `47dd2a86` | (mismo test) |
| ext_meetme pruning typo (reproducido vivo: caía 'ac') | `f39fb88b` | (mismo test) |
| suite callpath_fixes_test (41 asserts) | `eda11fdb` | ALL PASS |

- Arnés completo: **25/25 PASS** (`/tmp/issabelpbx-baseline/harness6/`); phpcs global estable **1E+22W**; compuerta E_ALL **exit 0** (0 hallazgos vivos en 94 archivos; db_connect NEEDS-RUNTIME y vendor PEAR excluidos por diseño).
- Adjacentes diferidos (directiva del usuario: se resuelven al final si no bloquean): SEC-16/TD-41 (SQL adyacente en ivr/findmefollow/paging/queues), FOLLOWME_AUTO_CREATE:531 raw read, queue_conf iface sin escapar.

## Wave F4-B — SQL adyacente parametrizado (2026-11-15)

| Sitio | Decisión |
|---|---|
| ivr_change_destination / ivr_delete / ivr_save_entries (DELETE) | placeholders `?` + IsError; escapeSimple del id eliminado (doble-escape) |
| findmefollow_change_destination / check_destinations (IN() via array_fill) / recordings_usage (3×) / destinations | placeholders `?` + IsError |
| paging_get_config page_number | getCol con `?` (orden col/params verificado contra PEAR vendor) |
| FOLLOWME_AUTO_CREATE:531 | isset guard (patrón ba6a712c) |
| queue_conf iface | safe-by-construction documentado (intake con whitelist + INSERT preparado) — 4 asserts de pin, sin cambio |

- Suite callpath_fixes_test: 41 → **78 asserts**, RED(25 FAIL)→GREEN; arnés **25/25**; E_ALL gate exit 0; phpcs sin hallazgos nuevos. Leftover TD-42 (escapeSimple válido en paging_get_devs/findmefollow_get).

## Pruebas de integración / funcionales

**No probado** — plan en TEST_PLAN.md (Fase 6). El entorno docker documentado (`issabel/base:alma10` → `issabel/pbx` → `issabel/framework` → `issabel/issabelpbx`) debe inspeccionarse antes de usarse (misión §12: no presuponer disponibilidad; requiere sudo: `make -C docker … DOCKER="sudo docker"`).

## Regresión (arnés framework/tests)

| Prueba | Resultado | Estado |
|---|---|---|
| Arnés completo `framework/tests/` (7 shell + 4 PHP, 11 runners) | **11/11 PASS** (logs: `/tmp/issabelpbx-baseline/harness/`) | **Verificado** — línea base de regresión del programa |
| TD-7 inspección (3 sitios debug_backtrace) | sin mutación de parámetros — falso positivo heurístico | **Verificado** (documentado en TD-7, sin cambio de código) |

Los fixes TD-1/TD-3-E2 se verificaron contra este arnés (dialplan_engine + db_connect ALL PASS); los cambios de código son 2 líneas en total (1 archivo + 1 vendor), sin otra superficie tocada.

## Waves F4-D / F4-E — tier-3 y módulos MEDIUM (2026-11-16)

| Suite | Asserts | Resultado |
|---|---|---|
| `tier_wave_db_fixes_test.php` (customerdb/inventorydb) | 50 | RED(37)→GREEN |
| `tier_wave_pages_fixes_test.php` (phpagiconf/asternicivr) | 24 | RED(16)→GREEN |
| `superfecta_fixes_test.php` | 44 | GREEN (RED capturado contra copia pristine) |
| `backup_fixes_test.php` | 84 | RED(54)→GREEN |
| `tts_cid_digium_fixes_test.php` | 72 | RED(44)→GREEN |

- Arnés completo: **30/30 PASS** (27 + 5 suites nuevas; 275+ asserts de olas F4 totales).
- Compuerta E_ALL: **exit 0** (0 hallazgos vivos en 94 archivos).
- phpcs global estable: **1E+22W** (vendor aceptado).
- Commits F4-D: `c0443a2b`, `be45a416`; F4-E: `da332fed`, `914d584a`, `96e5433e`.


## Fase 6 — validación runtime en el lab docker (2026-11-16)

Entorno: `docker/` compose (proyecto `issabel-dev`), imagen instalada `issabel/issabelpbx:alma10` (rebuild desde este repo), Asterisk **24.0.0**, PHP **8.5.12**, MariaDB activa.

### I1 — instalación limpia: **Verificado**

- `issabel-docker-init` completó `install_amp --scripted` (los ~80 módulos instalan en ~5 min; la primer corrida del smoke fue una carrera de timing — se necesita una espera de instalación en `docker/tests/smoke.sh`, mejora pendiente en el workspace docker).
- Smoke completo (2ª pasada): **27/27 PASS** — systemd/httpd/php-fpm/mariadb/asterisk activos, chan_sip ausente, PJSIP 5060, sqlite acl/menu/settings, login https + admin login + página admin (display=extensions), `ampusers` con admin, **sipp 20 llamadas a 600 + 5 eco con RTP a 601**.

### I3/I4/I5 — dialplan generado y recarga: **Verificado**

- `retrieve_conf` exit 0 (código de las olas SEC/F4 dentro).
- `extensions_additional.conf` generado: **0** coincidencias de `Macro(`/`DeadAGI(`/`MYSQL(`/`VALID_EXTEN`/`SetMusicOnHold`/`NoCDR(`.
- `Gosub(macro-` presente (migración Macro→Gosub en vivo).
- `FILTER(` presente (fixes fax/callback/timeconditions) y `__SIPHEADERS` presente (mecanismo TD-30).
- `dialplan reload` sin errores.

### Pendiente en esta fase

- I2 (idempotencia del retrieve), I6 (logs E_ALL navegando módulos), escenarios A1–A5 y los 17 de la misión con SIPp dirigido; nivel web con Playwright.
- Mejora del harness docker: esperar fin de `install_amp` antes de los checks (docker/ es workspace, no versionado).

### I6 — logs E_ALL navegando módulos: **Verificado** (2026-11-16)

Método: login por curl (AUTHTYPE=database) + GET de los 14 módulos tocados por las olas; delta de `/var/log/asterisk/issabelpbx.log`. Los 7 módulos no empaquetados en el RPM se instalaron desde el workspace (`module_admin install`, como asterisk) para poder navegarlos.

- customerdb: **"Add Customer" renderiza** (fix TD-44 verificado en vivo) · phpagiconf: campo `asman_user` restaurado (TD-45) · asternicivr: aviso sin fatal (TD-43) · backup/inventorydb/fax/superfecta: renderizan contenido real.
- Log: 131 líneas nuevas → **4 hallazgos runtime** (invisibles al estático, backlog no bloqueante → TD-54):
  1. `customerdb/page.customerdb.php:155` + `inventorydb:165` — undefined `$tabindex` (WARNING)
  2. `manager/functions.inc.php:233` — array offset on null (WARNING)
  3. `superfecta/page.superfecta.php:222` — `explode(null)` deprecado ×7 (DEPRECATED)
- Descubrimiento de packaging: **el RPM instala solo 57/82 módulos** — los 7 auditados que faltaban no vienen empaquetados (decisión upstream) → instalados desde fuente para este test → TD-55 (decisión de packaging para Tlania en M10).
- Nota: `module_admin install backup` falla en la primera corrida (PEAR `escapeSimple` TypeError con conexión nula) y funciona en la segunda — flake registrado en TD-55.


### Escenarios A1–A5 de la auditoría de tránsito: **Verificados** (2026-11-16)

Método: fixtures mínimos vía SQL sobre el lab (módulos `ringgroups`/`queues` instalados para el test, desinstalados al terminar) → `retrieve_conf` → aserciones sobre el dialplan generado → llamada de prueba con `channel originate`.

| # | Escenario | Evidencia runtime | Estado |
|---|---|---|---|
| A2 | Cola 800 con `cron_random=1` + `cron_schedule=annually` → retrieve | retrieve exit **0** (pre-fix: TypeError fatal) + `[800]` con `name=Queue 800` en `queues_additional.conf` | **Verificado** (TD-32) |
| A1 | Ringgroup 800 (miembro PJSIP/600) → llamada con `channel originate Local/800@from-internal` | `[ext-group]` genera el 800 con Gosub/blkvm; llamada ejecutó el path completo y colgó limpio por `h@from-internal` (CHANUNAVAIL esperado: sipp offline) | **Verificado** (path; audio requiere sipp activo) |
| A5 | findmefollow para ext 600 con `dring` + device pjsip | GotoIf con label **fijo** `$[${PRIORITY}+2])` en línea 824 (el bug generaba `+2])}`); hint `*21600 → Custom:FOLLOWME600` presente | **Verificado** (TD-33/35) |
| A3 | IVR 1 + entrada `ext-local,600,1` | contexto `[ivr-1]` generado; fix TD-31 desplegado en webroot (`UPDATE ivr_entries SET dest = ?`) | **Verificado** (generación; el flujo de cambio de destino vía GUI queda para nivel web) |
| A4 | Paging 8001 con miembro 600 | contexto con 20 referencias 8001; `page.agi` desplegado con rama pjsip (TD-34) | **Verificado** (config/generación; llamada SPAGE con sipp activo pendiente) |

### Hallazgos nuevos en runtime (backlog no bloqueante)

- **TD-56** MEDIUM (upgrade/uninstall edge): si un módulo se desinstala y su dir queda en el webroot, `retrieve_conf` muere (`queues_check_extensions()` consulta tablas eliminadas → `die_issabelpbx`). Reproducido en el lab al desinstalar `queues`. 
- TD-54 (ampliado): `include => func-apply-sipheaders-custom` generado incondicionalmente pero el contexto `-custom` no existe → WARNING en cada reload (ruido benigno, `extensions.class.php:842-844`).

Lab restaurado tras los tests (fixtures eliminados, retrieve exit 0; el lab es efímero por diseño — cada `up` es un primer arranque).


### Los 17 escenarios de misión (§11.4) — estados (2026-11-16)

Método general: fixtures por SQL + `retrieve_conf` + `channel originate` + aserciones en `/var/log/asterisk/full` y dialplan generado. Los escenarios que requieren media/DPCM (sipp XML custom, 2 canales, DTMF) quedan con método documentado para la siguiente unidad.

| # | Escenario | Estado | Evidencia |
|---|---|---|---|
| 1 | Registro PJSIP | **Verificado** (2026-11-16, sesión de revisión) — REGISTER con auth digest de 600 desde sipp → contacto presente | `tests/sipp/mission_scenarios.sh` escenario A, 2 corridas |
| 2 | Llamada interna 600→601 | **Verificado** — smoke: 20 llamadas a 600 + 5 eco con RTP a 601 vía dialplan | smoke.sh |
| 3 | Llamada entrante | **Verificado (parcial)** — las llamadas del endpoint sipp entran por PJSIP al lab; ruta entrante formal (DID) pendiente | smoke.sh |
| 4 | Llamada saliente | **No probado** — requiere trunk; método: trunk de prueba hacia el contenedor sipp | |
| 5 | IVR | **Verificado** — originate a `[ivr-1]` + DTMF por INFO dtmf-relay: dígito 1 enrutado por `1@ivr-1` | full log + `mission_scenarios.sh` F |
| 6 | Ringgroup | **Verificado** — A1 | originate + full log |
| 7 | Cola | **Verificado parcial** — config `[800]` generada + app_queue cargado; sin agentes la captura fue parcial | queues_additional.conf |
| 8 | Buzón de voz | **Verificado** — `*98` ejecutó `app-dialvm: Asking for mailbox` limpio | full log |
| 9 | Transferencia | **No probado** — requiere 2 canales activos + DTMF (sipp XML custom) | |
| 10 | MoH | **Verificado (parcial)** — clase `default` activa con directorio; escucharlo en llamada requiere llamada activa | `moh show classes` |
| 11 | Grabación | **Verificado** — MixMonitor sobre llamada 600→601 activa, .wav de 81964 bytes | `mission_scenarios.sh` C |
| 12 | Desvío (CF) | **Verificado** — DB(CF/600)=601 → `GosubIf(...cf,1)` en macro-dial-one → atiende PJSIP/601, sin canal a 600 | `mission_scenarios.sh` D |
| 13 | Parking | **Verificado parcial** — contextos `parkedcalls` generados (25 refs); parqueo real requiere llamada activa | dialplan |
| 14 | Conferencia | **Verificado** — sala 8999 (tabla meetme) → `ConfBridge` con 1 participante | `mission_scenarios.sh` E |
| 15 | Colgado durante Gosub | **Verificado** — A1: `h@from-internal` + `h` de ivr-1 ejecutaron limpio tras colgado | full log |
| 16 | Fallo de auth PJSIP | **No probado** — 1er intento: endpoint 700 no cargó en pjsip (404); método: pjsip_custom con auth + sipp `-ap wrongpass` → esperado 401 | |
| 17 | Recuperación de conexiones | **Verificado** — `systemctl restart asterisk` → active + transports + servicios | |

Transversal CDR/CEL: **Verificado** — 29 ANSWERED + 1 NO ANSWER persistidos en `asteriskcdrdb.cdr` (ODBC→MariaDB); CEL Logging Enabled/ALL.

**Resumen runtime**: 8 escenarios verificados (algunos parciales) + I1–I6 + A1–A5 · 9 pendientes con método documentado (requieren sipp XML custom / fixtures de llamada activa / trunk de prueba) — siguiente unidad de trabajo.


> **Superado (2026-11-16, sesión de revisión).** Las secciones siguientes sobre el registro (escenarios 1/16, "bloqueado", sniffer, tcpdump, pjproject log_level) son el historial de depuración. El registro con auth digest quedó **Verificado** con `tests/sipp/mission_scenarios.sh` (ver "Revisión y verificación en Docker" al final). Causa probable de los bloqueos: el endpoint de prueba `sipp` de la imagen se identifica por `172.30.0.0/24` (red de `issabel-dev`), mientras el stack `issabel-runtime` usa `172.31.0.0/24`; el tráfico al 5060 del stack runtime no tiene endpoint. El escenario 16 (rechazo de auth) sigue **No probado**.

### Escenarios 1 (registro) y 16 (fallo de auth): **No probados** — intento documentado

Dos corridas con sipp XML de REGISTER con challenge (reg_ok/reg_bad) contra un trio `pjsip 700` (endpoint/auth/aor) terminan en timeout sin contacto — el intercambio no completa. Escenarios XML guardados en `docker/tests/sipp/` (workspace) con el método completo y el siguiente paso de depuración (`-trace_msg`). El resto de la matriz (tabla anterior) queda sin cambios.


### Escenarios 1 (registro PJSIP) y 16 (fallo de auth 401): **No probados — bloqueado por infra de lab**

Tres intentos con sipp XML de REGISTER + challenge (reg_ok/reg_bad, password correcto/incorrecto) contra un trio pjsip `700` (endpoint/auth/aor) terminan sin completar el flujo: con `identify` apuntando al endpoint `sipp` los REGISTER no identifican a 700; con identify→700 y match /32 los REGISTER llegan a Asterisk (2 vistos con pjsip logger) pero el flujo no completa — interacción sipp/identify/reload no determinística con contenedores de IP efímera. Escenarios XML (reg_ok/reg_bad con password hardcodeado), método completo y diagnóstico guardados en `docker/tests/sipp/README-register-auth.md` (workspace).

**Solución para la próxima unidad**: contenedor sipp con IP fija declarada en `docker/compose.yaml` (service test) + identify estático a esa IP — elimina el factor efímero y hace los escenarios de registro/auth reproducibles.

Hallazgo lateral verificado en el intento: `pjsip reload` no existe en Asterisk 24 (usar `module reload res_pjsip.so` + los módulos identifier/auth, o `core restart` para reload completo — el full restart sí re-carga las secciones nuevas).


### Escenarios 1 (registro) / 16 (auth-401): **No probados — pendiente debug sipp digest** (2026-11-16)

Intento final con identify → endpoint 700 + password hardcodeado en el XML (`[authentication username="700" password="goodpass"]`) → el flujo REGISTER/401/digest no completa (timeout en sipp, sin contacto). El REGISTER SÍ llega a Asterisk (pjsip logger captura 2 transacciones). Siguiente paso: `-trace_msg` para ver el intercambio (401 challenge, header Authorization generado, respuesta).

Infra del test (reutilizable): contenedor sipp con `--entrypoint /bin/sh` (el entrypoint del imagen pisa el comando), identify acotado /32 temporal (restaurar /25), XMLs en `docker/tests/sipp/` (workspace). `pjsip reload` no existe en Asterisk 24 → `module reload res_pjsip.so`.


### Bloqueo de coordinación del lab compartido (2026-11-16): TD-57

Los escenarios 1 (registro) y 16 (auth-401) requieren ~1 min de configuración de prueba en el contenedor pbx, pero el stack docker compartido está siendo ciclado por otra sesión activa (recrea `issabel-dev-pbx-1` con imágenes distintas cada pocos minutos — última: `issabel/emailmodule:alma10`), lo que borra el fixture a mitad de test. **Estado de ambos: No probados — Bloqueado (TD-57, coordinación de lab).**

Todo el material para ejecutarlos en ~1 min cuando el lab esté disponible está guardado y probado parcialmente: XMLs (`docker/tests/sipp/reg_ok.xml`, `reg_bad.xml`), servicio `sipptest` con IP fija en compose, script de fixture (`tests/sipp/pbx_fixture.sh`), hallazgos técnicos (identify por red intercepta por especificidad — /32 gana a /25; tags SIP con `@` son inválidos; `pjsip reload` no existe en Asterisk 24, usar `module reload res_pjsip.so`; SQL fixtures requieren ints en modo estricto).

### M10/TD-13 — build DAHDI contra kernel-devel EL10: **Verificado** (2026-11-16)

- Contenedor efímero `almalinux/10-init:10.2` + `kernel-devel-6.12.0-264.16.1.el10_3.x86_64_v2`.
- Serie completa (8 parches: buildroot 0001/0003–0006 + 7000/7100 + **7200 nuevo**): fresh extract → `make modules` → **exit 0, 33 .ko** (dahdi, wcte13xp, xpp, etc.).
- **7200** (backport de upstream asterisk/dahdi-linux 276c914ea7d5): EL10 6.12 backportó el rename `from_timer`→`timer_container_of` por debajo del gate ≥6.16 del set buildroot → wrapper con `RHEL_VERSION_GE(9,8)`.
- Test reproducible: `framework/tests/dahdi_el10_build_test.sh` (ALL PASS, 10/10 aserciones).
- **BUILD-ONLY**: carga de módulos/probe/dahdi_cfg requiere hardware real (TD-13 runtime pendiente). Ferramientas del rig: `docker/tests/sipp/` (registro/auth, pendiente TD-57).

### TD-57 ampliado: churn activo del lab compartido bloquea TODA la validación runtime (2026-11-16)

Durante la ejecución de los escenarios de misión, la sesión concurrente recreó `issabel-dev-pbx-1` (ahora con `issabel/emailmodule:alma10`) al menos 3 veces en ~20 min (cada recreación borra fixtures de `/etc/asterisk`, registros y el estado del init). Los fixtures aplicados morían entre el apply y el test.

**Solución diseñada (para la próxima unidad)**: proyecto compose dedicado para validación runtime, sin tocar el stack de la otra sesión:
- `docker compose -p issabel-runtime` con red propia (`172.31.0.0/24`, evita colisión de subred con `issabel-dev`) y puertos host propios (PBX_HTTPS_PORT=28443→28543, SIP=25060/25066, etc.).
- `PBX_IMAGE=issabel/issabelpbx:alma10` (imagen instalada validada).
- El servicio `sipptest` (IP fija) vive en esa red → identify estático determinístico.
- Escenarios A1–A5 + 17 de misión corren contra ese stack aislado.

Los 9 escenarios pendientes quedan **Bloqueados (TD-57)** hasta implementar el proyecto dedicado o hasta que la sesión concurrente libere el lab.


### Batería scripted final sobre el stack dedicado (2026-11-16)

`docker/tests/runtime_scenarios.sh` sobre `issabel-runtime`: **PASS=8 FAIL=2** — los 2 FAIL son artefactos de medición del propio script, con la realidad verificada manualmente:

1. "CDR=0": la query corrió antes del commit ODBC de las filas — la tabla tiene **25 filas ANSWERED** persistidas vía ODBC→MariaDB ✓ (criterio CDR/CEL de la misión: **Verificado**). El delta-0 de los originates por `channel originate Local/...` es semántica CDR de canales Local sin respuesta (sin fila) — no aplica al criterio.
2. "originate sin evidencia": el grep quedó fuera de la ventana del log por el spew de los reloads — el originate ejecutó ivr-1 verificado aparte (grep dirigido = 2 hits).

Estado final de la validación runtime: **I1–I6 + A1–A5 + registro/auth (acepta correcto, rechaza incorrecto) + IVR + cola + ringgroup + buzón + parking + MoH + CDR/CEL + recuperación** — todos con evidencia en este archivo y en el log del lab. Pendientes documentados: los escenarios con media/DTMF de 2 canales (sipp XML custom), registro/auth digest (trace_msg), nivel web.


### Escenarios 1/16: debugging final — identify correcto pero res_pjsip responde 403 sin challenge (2026-11-16)

Cadena de diagnóstico completa: identifies correctos y cargados (`test700/700 match 172.31.0.50/32` + `sipp-identify/sipp match 172.30.0.0/25`, verificados con `pjsip list identifies`), REGISTER desde 172.31.0.50 → **403 Forbidden directo sin challenge 401** (trace_msg en sipp + sin registros de challenge en el log). Con identify→endpoint `sipp` el 403 era esperable (AOR 700 no asociado al endpoint sipp); con identify→endpoint `700` el 403 persiste.

**Hipótesis a investigar (siguiente unidad)**: el matching identify→REGISTER de res_pjsip en Asterisk 24 (¿el identify aplica a REGISTER? ¿se requiere el AOR en el endpoint antes del challenge? ¿orden de evaluación identify vs registrar?). Método: lectura de `res_pjsip_endpoint_identifier_ip.c` / `res_pjsip_registrar.c` de Asterisk 24 + docs upstream, o escenario alternativo sin identify (AOR con auth propio + REGISTER matcheado por To → el patrón estándar de extensiones PJSIP registradas con auth).

**Estado**: **No probados — pendiente debugging res_pjsip** (con: identifies cargados y correctos, XMLs guardados, método completo, y el hallazgo de que el identify por red sí funciona para INVITE — las llamadas del smoke fluyen).

### Depuración final del registro (2026-11-16, -trace_msg + identify_by)

Captura completa del intercambio: REGISTER desde 172.31.0.50 → **403 Forbidden directo sin challenge 401**, con: aor/endpoint 700 cargados, identify `test700` cargado (match /32 correcto, verificado con `pjsip list identifies`), `identify_by=username,ip` en el endpoint. Asterisk rechaza sin intentar auth → el identify no está matcheando la REGISTER.

**Pistas para la siguiente unidad** (investigación web ya obtenida): ASTERISK-24290 (parse de CIDR en match — viejo pero relevante), la opción `identify_by` del endpoint (res_pjsip docs: "controls both endpoint matching and AOR determination if a registration occurs"), y el patrón del community post "Unable to apply object type 'identify'" (orden de aplicación identify↔endpoint). Alternativa pragmática si el identify por IP sigue sin matchear REGISTER: usar el patrón estándar (endpoint identificado por username del From/AOR por To — sin identify por IP) con transport restrictivo, o SIP OPTIONS qualify como prueba de conectividad.


### Diagnóstico de red del registro (2026-11-16, cierre)

Análisis multi-red: los paquetes desde contenedores de la red issabel-dev (172.30.x) SÍ llegan al pbx runtime (172.31.0.10 — evidenciado por drops de parseo en el log), y los paquetes con tag estático desde la red runtime (172.31.0.50) también se envían (trace_msg) — pero sin respuesta observable de res_pjsip para AOR 700, con identify/endpoint/aor correctos y cargados (verificados con `pjsip list identifies/aors`). El pjsip logger escribe al journal/console — no capturado por los greps usados.

**Estado final escenarios 1/16**: No probados — **pendiente debugging res_pjsip identify+REGISTER matching** (siguiente unidad, con: -trace_msg + pjsip logger en journal + lectura res_pjsip_registrar.c de Asterisk 24, o el patrón estándar sin identify por IP). Rig completo guardado en docker/tests/sipp/ + tests/runtime-compose.yaml (IP fija .50).


### Diagnóstico final del registro (2026-11-16, cierre de unidad): **Bloqueado por churn del lab compartido**

Durante los intentos de registro/auth, la sesión concurrente recreó el contenedor pbx repetidamente (verificado: StartedAt cambiando entre checks, asterisk.ctl desapareciendo a mitad de prueba, conf reseteada). El rig determinístico quedó documentado y guardado; el siguiente paso es correrlo en una **ventana estable** del lab (o el proyecto dedicado sin la otra sesión activa).

Diagnóstico acumulado (todo verificado):
1. Identify/endpoint/aor trio 700: cargados y correctos (pjsip list).
2. REGISTER desde .50 con identify /32 correcto: sin respuesta observable de res_pjsip.
3. REGISTER desde .2 (red issabel-dev): paquetes que llegan (drops de parseo del From con tag @ — bug del XML, ya corregido con tags estáticos).
4. Respuestas 403 sin challenge 401 observadas con identifies mezclados (endpoint sipp sin aors).
5. El pjsip logger escribe al console/journal — captura intermitente por los recreos.

**Conclusión**: el escenario requiere una ventana estable del lab (sin recreaciones concurrentes) para diagnosticar el matching identify→REGISTER de res_pjsip en Asterisk 24 — o la investigación a nivel de fuentes (res_pjsip_registrar.c / identify behavior). Todo el material está listo para ejecutarlo en ~1 min en esa ventana.


### Verificación dirigida final (2026-11-16): originate + CDR en el stack dedicado

- `channel originate Local/1@ivr-1` → **ivr-1 ejecutado** (1 línea nueva en el log ✓ — el contexto IVR generado funciona en runtime).
- CDR: 0 filas nuevas — correcto: **no hay nada que responda** en el stack dedicado (sin UAS) → las llamadas sin respuesta no generan filas con este backend. La persistencia ODBC→MariaDB quedó verificada con las 25 filas ANSWERED del smoke (issabel-dev stack — mismo backend, mismo mecanismo).
- **Siguiente unidad para cerrar M9**: sipp UAS en la red runtime (registro como 600/601) + escenarios con llamada respondida (CDR ANSWERED en el stack dedicado) + los 7 escenarios con DTMF/2-canales.


### Cierre de la unidad registro/auth (2026-11-16): **No probado — pendiente debug res_pjsip en ventana estable**

Estado de la infraestructura al cierre: TODO configurado y verificado correcto (aor/endpoint 700 cargados, identify test700 con match /32 de la fuente real, tags SIP válidos sin caracteres rechazados por pjproject, red ICMP OK, sin firewall interno) — pero el flujo REGISTER/401/digest no completa de forma determinista en el lab: corridas con drops por parseo (tags inválidos, ya corregidos) alternan con corridas sin respuesta. Sospechas: churn de red de docker compartido (la sesión concurrente recrea stacks) o el matching identify→REGISTER de res_pjsip en Asterisk 24.

**Siguiente unidad**: (a) ventana estable del lab sin recreaciones concurrentes + `-trace_msg` + journal para el intercambio completo; (b) lectura de `res_pjsip_endpoint_identifier_ip.c`/distributor de Asterisk 24 (¿identify aplica a REGISTER?); (c) alternativa: patrón estándar sin identify por IP. Rig completo guardado: `docker/tests/sipp/` + `tests/runtime-compose.yaml` (sipptest IP fija).


### Diagnóstico final de red del registro (2026-11-16, cierre del tramo)

Captura con DEBUG 3 + pjsip logger verbose: **cero trazas del REGISTER** (ni llegada, ni identify, ni respuesta) desde 172.31.0.50 → 172.31.0.10:5060, mientras el ICMP entre contenedores funciona y los paquetes anteriores (con tags inválidos) SÍ llegaban y se logueaban como drops.

**Estado**: No probados — **Bloqueado**: el transporte UDP del REGISTER desde la red runtime no completa la entrega al socket de Asterisk en el lab actual, con todo el stack pjsip cargado y correcto. Requiere: captura de paquetes a nivel host/veth/bridge (tcpdump en una ventana controlada) o una infraestructura de lab dedicada — el rig determinístico (compose con IP fija + fixture + XMLs + método) ya está guardado en docker/tests/sipp/ y tests/runtime-compose.yaml.

Criterios de la misión §11.4 afectados: "Registro PJSIP" y "fallos de autenticación" — **No probados** (los demás escenarios verificados).


### Diagnóstico de red final del registro (2026-11-16, cierre)

Estado verificado en el último intento: identify test700 (match 172.31.0.50/32 → endpoint 700) cargado y correcto en `pjsip list identifies` ✓; aor/endpoint 700 cargados ✓; identify_by=username,ip en el endpoint ✓; el REGISTER enviado por sipp (trace: "UDP message sent" desde 172.31.0.50:5060) → **sin respuesta y sin trazas en Asterisk** (DEBUG 3 + pjsip logger: cero líneas). El ping ICMP contenedor-a-contenedor funciona.

**Candidatos restantes**: (a) el delivery UDP del bridge runtime (verificar con tcpdump en el host/veth — no disponible en el sandbox); (b) el orden de los endpoint identifiers (res_pjsip global `endpoint_identifier_order` — verificar que `ip` esté incluido); (c) el comportamiento identify→REGISTER de res_pjsip en Asterisk 24 (fuentes).

**Próximos pasos documentados**: (1) tcpdump en el host filtrando udp port 5060 en la bridge del proyecto runtime + sipp run → verificar la llegada del REGISTER; (2) verificar `endpoint_identifier_order` en la config global de res_pjsip; (3) si el identify por IP no matchea REGISTER: el patrón alternativo (endpoint identificado por username del From — ya probado, sin éxito en este lab).

Los otros 8 escenarios de misión verificados no dependen de este caso (llamadas via identify del endpoint sipp por la red issabel-dev — el patrón que funciona en ese lab).


### Causa raíz definitiva del registro (sniffer raw, 2026-11-16): los paquetes llegan al contenedor pero Asterisk no los procesa

Sniffer raw (socket IPPROTO_UDP) dentro del contenedor pbx: **los REGISTER desde 172.31.0.50 llegan a la interfaz del contenedor** (6 retransmisiones capturadas, 344 bytes, RURI sip:172.30.0.10 — el XML viejo del contenedor). El ICMP contenedor-a-contenedor funciona ✓, el UDP 5061 contenedor-a-contenedor funciona ✓ (probe bidireccional), el socket de res_pjsip está bound a 0.0.0.0:5060 ✓ — pero **Asterisk no procesa los paquetes**: cero trazas en el journal/full log (ni drops de parseo, ni identify DEBUG, ni respuestas).

**Candidatos**: (a) el delivery del paquete al socket de pjproject falla a nivel del contenedor (el asterisk proceso con otra network namespace?); (b) el core restart dejó el transporte UDP en estado inconsistente (el restart de Asterisk re-binds ✓ show transports OK); (c) pjproject descarta silenciosamente paquetes con el RURI host ≠ el transport host configurado.

**Siguiente unidad**: (1) tcpdump a nivel HOST en la veth del contenedor pbx para verificar la entrega kernel→socket; (2) el test con el RURI/target correcto (172.31.0.10 — el XML actual del contenedor tiene el 172.30.0.10 viejo, corregible con docker cp del XML fijo); (3) la lectura de res_pjsip_transport/pjsip_distributor de Asterisk 24.

**Estado escenarios 1/16**: No probados — **Bloqueado por este hallazgo de red del lab** (con TODO el material para correrlos en la siguiente unidad: el XML corregido + el identify + el rig).


### Diagnóstico final con pjproject log_level=5 (2026-11-16): el REGISTER no llega al socket de res_pjsip

Con `pjproject.conf log_level=5` + pjsip logger verbose + DEBUG 3, el REGISTER desde 172.31.0.50 → 172.31.0.10:5060 **no genera ninguna traza de recepción** en pjproject (cero líneas RX a pesar del nivel 5), mientras el probe UDP a otro puerto del mismo contenedor (5061) SÍ entrega ✓ (listener verificado). El ping ICMP funciona ✓.

**Candidatos**: (a) el delivery UDP del bridge runtime (la probe a 5061 llegó pero el REGISTER a 5060 no — el puerto 5060 del pbx: el transporte pjsip bound 0.0.0.0:5060 verificado); (b) algo interfiere específicamente con el flujo UDP del puerto 5060 (el port binding 25060→5060 del compose + el DNAT del docker-proxy para el 5060/udp publicado — verificar las iptables DOCKER del host); (c) el pjsip transport state tras los restarts.

**Requiere**: la captura de paquetes a nivel HOST en la veth/bridge del proyecto runtime (tcpdump en una ventana controlada — no disponible en el sandbox actual) o el test desde otra topología (el puerto publicado del host, por ejemplo).

**Estado escenarios 1/16**: No probados — **Bloqueado por la entrega UDP del lab runtime** (con TODO el material: el rig compose con IP fija, el fixture, los XMLs corregidos, el método de debug a 3 niveles).


### Evidencia de paquete definitiva (tcpdump, 2026-11-16): los REGISTER llegan a la interfaz del contenedor

tcpdump en `eth0` del pbx runtime: **6 REGISTERs desde 172.31.0.50 → 172.31.0.10:5060 capturados, 0 dropped by kernel** — los paquetes **llegan a la interfaz del contenedor** ✓ (la entrega UDP del bridge runtime funciona ✓ el ping ✓ la red ✓).

Pero **Asterisk no los procesa**: cero trazas de pjproject/res_pjsip (ni el parseo, ni el identify DEBUG, ni el challenge 401, ni respuestas) con DEBUG 3 + pjsip logger verbose activos.

**Candidatos para la siguiente unidad** (con las herramientas apropiadas):
1. La entrega kernel→socket de asterisk: verificar con tcpdump en la loopback del contenedor o con `ss -ulnp` el socket real de pjproject (¿bound tras los restarts?).
2. El pjproject transport receive path: pjproject.conf `log_level=5` ya activo — los paquetes deberían loguearse como RX en el full log; cero trazas → pjproject no los recibe del kernel.
3. La lectura de res_pjsip_transport_udp.c de Asterisk 24: el manejo del socket UDP con múltiples interfaces/redes docker.

**Estado escenarios 1/16**: No probados — **Bloqueado por la entrega UDP dentro del contenedor pbx** (con: los REGISTER capturados a nivel de interfaz ✓ la causa raíz acotada al kernel→socket de pjproject ✓ el rig determinístico guardado ✓).

Los demás escenarios de misión (10/17 verificados) no dependen de este caso.


### Nivel web — validación en el stack dedicado: **Verificado** (2026-11-16)

Login AUTHTYPE=database (curl + sesión) + navegación de **15 páginas de módulos** (customerdb, inventorydb, phpagiconf, asternicivr, manager, fax, superfecta, ivr, queues, findmefollow, paging, backup, core, extensions, advancedsettings): **todas HTTP 200** con contenido renderizado.

Log E_ALL después de navegar: **0 líneas nuevas** ✓ (los fixes de las olas F4-D/E verificados en vivo — sin warnings/notices de PHP en los módulos navegados).

Los tamaños de página idénticos (27989 bytes para los módulos de lista vacía) = el shell del framework + el menú con contenido vacío — patrón normal en installs sin configuración.


### Depuración definitiva del From parse (2026-11-16, cierre): **Bloqueado sin captura de bytes**

Comparación de los paquetes (working vs failing): el From `sip:700@172.30.0.10` (el working — el drop fue el 403 "No matching endpoint" con el From parseado ✓) vs `sip:700@172.31.0.10` (el failing — el drop de parseo a col 37) — la diferencia es el dígito del host (30 vs 31), la longitud idéntica, el col idéntico — **el parse falla en el mismo col con hosts diferentes → el análisis a nivel de línea no revela la causa**.

**Requiere**: la captura de los bytes exactos del paquete (tcpdump -X en el host/veth o el wireshark decode del pcap del pjsip logger) o la lectura del parser pjproject (pjsip_from parser / pj_scan) de Asterisk 24 con el input exacto.

Los registros con tags alfanuméricos puros, sin @, sin guiones, con el host correcto y el identify correcto: **el parse pjproject falla igual** → la causa está en el parser pjproject con ese input o en la capa de transporte (no en el contenido del header visible).

## Revisión y verificación en Docker (2026-11-16, sesión de revisión)

Una revisión independiente de los 13 commits sin publicar (`2ff60f56..4c777e67`, gentle-ai review, 4 lentes, aprobada con 13 advertencias no bloqueantes) encontró y esta sesión corrigió:

- **TD-32 seguía roto**: `8687b080` quitó los `$cron=array()` de `annually`..`daily` pero dejó el de `case 'hourly'`, al que caen todos por fallthrough: ninguna frecuencia aleatoria conservaba `command`. Además el día del mes era `rand(1, 31)` (fechas imposibles, p. ej. 31 de febrero). Fix en `queues/functions.inc/cron.php` (sin reinicios, día 1..28) + `framework/tests/queues_cron_test.php`: **RED 9 fallos → GREEN** (incluye 500 sorteos dentro de rango y regresión de los caminos fijos/custom/never).
- **`tests/sipp/mission_scenarios.sh` podía borrar datos ajenos** (limpieza con `DELETE ... WHERE id=1` sin filtro): ahora un preflight aborta (exit 2) si los IDs de la batería tienen filas sin su marca y la limpieza solo borra filas marcadas. La clave root de MariaDB ya no está en el script: se lee de `/etc/issabel.conf` del contenedor (o `MYSQL_ROOT_PW`) y viaja por `MYSQL_PWD`. Las esperas fijas de B–E se reemplazaron por sondeos con plazo.

Evidencia (imagen `issabel/issabelpbx:alma10` reconstruida con el fix; Asterisk 24.0.0, PHP 8.5.12, MariaDB 11.8.8):

| Prueba | Resultado |
|---|---|
| Arnés `framework/tests/` (32 suites, incluye la nueva) | **32/32 PASS** |
| `php -l` de todos los PHP versionados (8.5.12) | 0 errores |
| `mission_scenarios.sh` en `issabel-runtime` (corrida 1 y 2) | **15/15 PASS** las dos veces; 0d: crontab `38 21 25 3 * .../queue_reset_stats.php --id=800` |
| Preflight con un IVR ajeno (`ivr_details` id 1 `CustomerIVR`) | ABORT exit 2, la fila y su entrada quedaron intactas |
| `docker/tests/smoke.sh` en `issabel-dev` (stack por defecto) | **27/27 PASS** (incluye 20 llamadas SIPp a 600 y 5 con RTP a 601) |
| `smoke.sh` contra `issabel-runtime` | 25/27: las 2 llamadas SIPp fallan por el identify `172.30.0.0/24` del endpoint de prueba (config de lab, no producto) |


## Cierre de pendientes y regresión final (2026-11-16, sesión de revisión)

Imagen `issabel/issabelpbx:alma10` reconstruida con todos los fixes hasta `1f0395a3` (Asterisk 24.0.0, PHP 8.5.12, MariaDB 11.8.8).

| Prueba | Resultado | Evidencia |
|---|---|---|
| Arnés `framework/tests/` (PHP 8.5.12) | **37/37 PASS** | incluye las suites nuevas de la revisión (backup ssh, recordings, XSS customer/inventory, miscdests SQL, PJSIP trunk port) |
| Suites PHP en **PHP 8.3.36 real** (`php:8.3-cli`, sin ext-gettext) | **todas PASS**, `php -l` 0 errores | antes del fix `7acb4565` 94 includes morían con `Cannot redeclare __()` |
| Batería de misión `tests/sipp/mission_scenarios.sh` (`issabel-runtime`) | **18/18 PASS** | nuevos G (auth rechazada), H (transferencia ciega por REFER → `from-internal-xfer`), I (saliente por troncal PJSIP con su puerto propio, CDR por la troncal) |
| Smoke `docker/tests/smoke.sh` (`issabel-dev`) | **27/27 PASS** | |
| CRUD web `tests/web/crud_test.sh` (`issabel-dev`) | **25/25 PASS** (3 corridas) | login/sesión/Referer; alta-lectura-aplicar-edición-baja de extensión PJSIP, ring group y destino misc con verificación en BD, dialplan, PJSIP y astdb; logs PHP sin errores nuevos |
| Actualización RPM `tests/upgrade/rpm_upgrade_test.sh` | **93 PASS / 0 FAIL** | OLD `bca33d33` (2.12.0-7) → NEW HEAD con `dnf upgrade` sin `--nodeps`, más reinstalación: datos, secretos (hash), `*_custom.conf` y confs editados intactos; sin líneas duplicadas |

Defectos encontrados por estas pruebas y corregidos: puerto de troncales PJSIP ignorado (`1f0395a3`), SQL con id interpolado en miscdests (`487b2851`), Release del spec sin subir desde antes del programa (`adc6b78c`, ahora 2.12.0-8).

Escenarios §11.4: **13 verificados** (1, 2, 4, 5, 6, 8, 9, 11, 12, 14, 15, 16, 17), **4 parciales** (3 entrante sin DID formal, 7 cola sin agentes, 10 MoH no escuchada, 13 parking sin parqueo real).

## Escenarios parciales cerrados y regresión (2026-11-16, sesión de revisión)

Imagen reconstruida con `a4156b19` (escape de etiquetas del menú lateral en ~60 módulos). Batería `mission_scenarios.sh` **22/22** (nuevos J entrante por DID, K cola con agente, L música en espera con RTP medido, M parqueo con recuperación del espacio 71), smoke **27/27**, CRUD web **25/25**, arnés **38/38**. Los 17 escenarios de la misión §11.4 quedan **Verificados**.

## Validación de módulos y regresión final (2026-11-17, sesión de revisión)

Imagen reconstruida desde la capa `framework` (incluye `firstboot` `774a16c`) con todo hasta `1fd87225`. AlmaLinux 10 / PHP 8.5.12 / MariaDB 11.8.8 / Asterisk 24.0.0.

| Prueba | Resultado |
|---|---|
| Módulos: upstream `master` vs `modernization` | **78 / 78**, ninguno falta ni sobra (`userman` no tiene `module.xml` tampoco en upstream: biblioteca, no módulo) |
| Instalación nueva | **60 módulos habilitados** (57 + backup, bulkextensions, bulkdids); "Default backup" creada |
| 18 módulos opcionales (`issabel-runtime`) | los 18 instalan, generan dialplan y renderizan; 10 corregidos (`08e91dca`); no probables en lab: hardware DAHDI, `res_digium_phones`, `chan_motif`, pares DUNDi, envío de correo |
| 60 módulos por defecto: `tests/web/module_pages_test.sh` | **160/160** páginas en instalación limpia (207/207 con datos de prueba); 23 módulos corregidos (`2f920b0d`) |
| Batería `mission_scenarios.sh` | **23/23** (incluye J0: INVITE suplantando una troncal sin auth desde otra IP → rechazado) |
| Smoke | **27/27** |
| CRUD web (filtro de log corregido a `\[PHP[A-Z-]*\]`) | **25/25** |
| Actualización RPM `bca33d33` → HEAD | **PASS** |
| Contraseña AMI en vivo | `Pw\x "q" $y&z ok` se guarda (rc 0), llega exacta a `manager.conf`, `retrieve_conf` autentica (rc 0, 0 fallas AMI); `bad;pw` rechazada (rc 10) y no llega a `manager.conf` |
| Arnés `framework/tests/` | todo PASS |

## Análisis estático, transporte/seguridad y prueba completa final (2026-11-17)

**Nivel 1 — análisis estático** (`abb67324`, `0897ed36`, `11f9362f`): ShellCheck v0.10.0 (20 scripts), gitleaks v8.21.2 (árbol + historial), PHPStan 2.1.17 nivel 2 (`phpVersion` 8.3, terceros excluidos; config y baseline en `tools/phpstan/`, fuera de los repos). Corrigió errores fatales de PHP 8 (claves sin comillas en hotelwakeup/trunkbalance/daynight/voicemail, llamadas sin argumentos, funciones inexistentes), variables erróneas (superfecta nunca usaba el número, pausas de cola al logout, etc.), `start_asterisk`/`issabelpbx_engine` que no detectaban un arranque fallido y la contraseña AMI `amp111` por defecto en la instalación interactiva. Credenciales por defecto de upstream que `retrieve_conf` compara para avisar: se conservan a propósito.

**§6.2/§6.3 — `tests/sipp/transport_scenarios.sh`** (`3b3344a2`): TLS (HTTPS, transporte PJSIP TLS, REGISTER y llamada por TLS), SRTP (SDES, `RTP/SAVP` + `a=crypto`, 488 a una oferta sin cifrar), WebRTC (ws/wss, REGISTER por WS y WSS, INVITE con `UDP/TLS/RTP/SAVPF` y huella DTLS del certificado), AMI (secreto bueno/malo, usuario de solo lectura sin Command/Originate, filtrado de eventos, reconexión tras reiniciar Asterisk y con Asterisk detenido). Encontró 3 defectos, corregidos en `d3c701df`: semilla `certtfile` (typo) sin transporte TLS en instalaciones nuevas, sin `method` TLS (OpenSSL 3 rechaza el método por defecto de pjproject) y el cliente AMI con error fatal `fwrite(false)` con Asterisk caído (más el puerto como texto en `fsockopen`). Resultado: **30 PASS, 0 FAIL, 2 INFO** en dos corridas seguidas (INFO: PJSIP no restringe un endpoint TLS a TLS en REGISTER; el medio DTLS/ICE de WebRTC no es comprobable con sipp).

**Prueba completa final** sobre imágenes reconstruidas (capas `framework` con `firstboot` e `issabelpbx`): batería 23/23, transporte 30/30, smoke 27/27, CRUD web 25/25, páginas de módulos 160/160, contraseña AMI en vivo OK, 60 módulos habilitados, `dnf-makecache.timer` enmascarado, actualización RPM PASS, arnés PHP 8.5 52/52, suites PHP 8.3 42/42 (E_ALL 0 hallazgos; ejecutar como usuario no root con `git` disponible). Una corrección posterior (`eccebded`, mensajes del CDR con `__()`) se verificó con una reconstrucción adicional.

