# MODERNIZATION_STATUS — continuidad entre sesiones

> Verificar contra el estado real de Git antes de continuar: `git -C <repo> status --short --branch && git log -1 --oneline`. Nunca asumir que una tarea está terminada porque aparece aquí (misión §17).

## Objetivo actual
Modernización integral de issabelPBX para Tlania: auditoría de los 1921 archivos versionados, corrección, pruebas reproducibles y documentación en `docs/modernization/`. Plataforma: AlmaLinux 10 x86_64 / Asterisk 24 / PHP 8.5 (piso 8.3) / MariaDB 11.8 / Apache 2.4 + PHP-FPM / PJSIP / CDR-CEL ODBC / systemd / RPM-DNF.

## Fase activa
**Fase 1 — Descubrimiento: completada.** **Fase 2 — Auditoría estática: completada** (82/82 tiers). **Fase 3 — Bloqueadores: completada** (compatibilidad TD-1..TD-3 + Wave SEC: SEC-1..SEC-10 corregidos con tests RED→GREEN; pendiente solo su validación runtime en Fase 6). **Fase 4 — módulos: abierta** (TD-11 borrado quirúrgico + olas de profundización). Fases 5–7: pendientes.

## Último commit de referencia
- Ver `git log --oneline -5` en este repo: fixes TD-1 (core hex string) y TD-3/E2 (PEAR no-op documentado) + commits de docs del programa.
- Código al inicio del programa: `bca33d33` (2026-11-15), rama `modernization`.

## Archivos revisados
- Inventariados y clasificados por tipo/módulo: **1921 / 1921** (INVENTORY.md + INVENTORY_FILES.md).
- Auditoría estática de compatibilidad (explorador + linter): **completada** — 21 de 82 árboles con tier HIGH/MEDIUM/LOW en MODULE_AUDIT.md; los 61 restantes: auditoría profunda por módulo pendiente (Fase 4).

## Archivos modificados (código) en este programa
1. `core/functions.inc.php:2086` — TD-1 (`1abc4c90`).
2. `framework/.../pear/PEAR.php` — TD-3/E2 (`5b4a083c`).
3. Wave SEC (5 writers, 16 archivos en 11 módulos + 5 tests): `69a7dd01` fax SEC-1 · `5d351d25` music SEC-2 · `ab85dbe0` manager+asterisk-cli SEC-4/5 · `89b33670` callback+dictate+timeconditions SEC-6/7/8 · `b812542a` writequeuelog+conferences+motif SEC-3/9/10.
Historial previo del port (olas T0–T23v): `odd/tasks/issabelpbx-el10.md`.

## Módulos terminados
0 de 82 árboles con auditoría profunda + E_ALL completa. 21 con tier estático asignado; 61 en auditoría profunda (explorador en background).

## Problemas encontrados (evidencia en TECHNICAL_DEBT.md)
TD-1 HIGH (corregido) · TD-3 MEDIUM vendor (E2 resuelto, E3 aceptado) · TD-7 verificado falso positivo · TD-11 LOW código muerto con cero llamadores (borrado Fase 5) · TD-12..TD-15 MEDIUM/HIGH runtime (cbmysql ConfApp=MeetMe, DAHDI EL10, phpsysinfo EL10, res_digium_phone) → Fase 6 · TD-16 estructural (core 9.4k líneas). Falsos positivos resueltos: each() (jQuery), mysql_* (columnas), strftime (shim), PHP4 ctors (shims delegantes).

## Problemas corregidos (verificados)
TD-1, TD-3/E2, TD-7 y **SEC-1..SEC-10** (TD-17..26) — todos con test de regresión RED→GREEN; ver SECURITY_AUDIT.md y TEST_RESULTS.md. phpcs global estable: 1E+22W (vendor aceptado). Estado honesto de la Wave SEC: **Corregido, pendiente de validación runtime** (FILTER() en vivo, flip ASTCONFAPP, fax real → Fase 6).

## Pruebas ejecutadas (2026-11-15)
| Prueba | Resultado | Estado |
|---|---|---|
| `php -l` sweep 571 PHP (8.5.12) | 571/571 OK | **Verificado** |
| PHPCompatibility 8.3–8.5 (651 archivos) | pre 3E+22W → post 1E+22W (vendor aceptado); estable tras la Wave SEC | **Verificado** |
| Wave SEC: 5 tests de regresión nuevos (fax 22, music 30, manager/cli 23, syscall 19, wql/conf/motif 27) | todos RED→GREEN **ALL PASS** | **Verificado** |
| Arnés completo `framework/tests/` post-Wave SEC/SEC-2 | **22/22 PASS** (5 sh + 17 PHP, incluye 7 tests de seguridad nuevos RED→GREEN) — `/tmp/issabelpbx-baseline/harness4/` | **Verificado** — línea base de regresión del programa |
| TD-7 inspección (3 sitios debug_backtrace) | sin mutación de parámetros — falso positivo heurístico | **Verificado** |

## Pruebas pendientes
E_ALL por módulo (Fase 4), unitarias PHPUnit (no hay suite), integración (MariaDB 11.8, AMI, AGI, ODBC), funcionales SIPp (17 escenarios misión §11.4), web (Playwright), RPM install limpia/actualización, regresión final.

## Bloqueadores
Ninguno técnico. Decisiones del humano:
1. ~~Estrategia de entrega~~ **RESUELTA (2026-11-15, Log L11)**: chained PRs por área al momento del push (el push/PR sigue siendo acción explícita del humano).
2. **DAHDI (TD-13)**: PENDIENTE — ¿se soporta hardware DAHDI en Tlania o se degrada/quita? (dahdiconfig es el único tier HIGH; mientras tanto se trata como dato heredado).

## Siguiente tarea concreta
1. TD-30 (en curso): migración `exec_sipaddheader`→`HASH(__SIPHEADERS)` en dialparties.agi/directory.agi (investigación completa: el hook b() faltante de macro-dial se resuelve AGI-side).
2. Fase 4 (M7): olas de profundización por tier (E_ALL + revisión por archivo en tránsito de llamada: voicemail, paging, ivr, queues, ringgroups, findmefollow).
3. Fase 6 (M9): lab docker — validar runtime de Wave SEC/SEC-2 + TD-30 + escenarios SIPp.
