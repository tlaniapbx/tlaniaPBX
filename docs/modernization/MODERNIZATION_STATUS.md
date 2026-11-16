# MODERNIZATION_STATUS — continuidad entre sesiones

> Verificar contra el estado real de Git antes de continuar: `git -C <repo> status --short --branch && git log -1 --oneline`. Nunca asumir que una tarea está terminada porque aparece aquí (misión §17).

## Objetivo actual
Modernización integral de issabelPBX para Tlania: auditoría de los 1921 archivos versionados, corrección, pruebas reproducibles y documentación en `docs/modernization/`. Plataforma: AlmaLinux 10 x86_64 / Asterisk 24 / PHP 8.5 (piso 8.3) / MariaDB 11.8 / Apache 2.4 + PHP-FPM / PJSIP / CDR-CEL ODBC / systemd / RPM-DNF.

## Fase activa
**Fase 1–3: completadas** (SEC-1..14). **Fase 4 — módulos: en curso** (F4-A: 13 fixes + compuerta E_ALL exit 0; F4-B: SEC-16/TD-41 cerrado, 78 asserts; restan: 8 árboles sin lectura profunda, olas tier superfecta/backup/dashboard/tts/digium_phones/cidlookup, TD-42 menor). Fases 5–7: pendientes.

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

## Pruebas ejecutadas (actualizado 2026-11-15, post F4-A)
| Prueba | Resultado | Estado |
|---|---|---|
| `php -l` sweep 571 PHP (8.5.12) | 571/571 OK | **Verificado** |
| PHPCompatibility 8.3–8.5 (651 archivos) | estable 1E+22W (vendor aceptado TD-3) | **Verificado** |
| Compuerta E_ALL (94 archivos include-sweep) | baseline exit 1 → **exit 0** tras F4-A | **Verificado** |
| Wave SEC/SEC-2/F4-A: 8 suites nuevas (122+36+41 asserts) | todas RED→GREEN ALL PASS | **Verificado** |
| Arnés completo `framework/tests/` | **25/25 PASS** — `/tmp/issabelpbx-baseline/harness6/` | **Verificado** — línea base de regresión del programa |

## Pruebas pendientes
E_ALL por módulo (Fase 4), unitarias PHPUnit (no hay suite), integración (MariaDB 11.8, AMI, AGI, ODBC), funcionales SIPp (17 escenarios misión §11.4), web (Playwright), RPM install limpia/actualización, regresión final.

## Bloqueadores
Ninguno técnico. Decisiones del humano:
1. ~~Estrategia de entrega~~ **RESUELTA (2026-11-15, Log L11)**: chained PRs por área al momento del push (el push/PR sigue siendo acción explícita del humano).
2. **DAHDI (TD-13)**: PENDIENTE tu decisión, ahora con datos (investigación 2026-11-16): upstream oficial = **dahdi-linux-complete 3.4.0+3.4.0** (jun 2024 — última estable publicada; Asterisk 22/24 requieren línea 3.x). En EL10: EPEL 10 no lo trae → habría que empacar RPM propio; 3.4.0 necesita backports para kernels 6.x (reporte buildroot oct-2025); forks con builds actuales: **Openvox** (tarball current nov-2026, marcador 3.5.0). Opciones: (a) sin HW → dahdiconfig queda dato heredado no instalado (cero trabajo); (b) con HW → RPM propio de 3.4.0+backports o del fork Openvox, con kernel-devel en el pipeline (M10).

## Siguiente tarea concreta
1. Wave F4-C (menor, no bloquea): TD-42 (escapeSimple→placeholders en paging_get_devs:735 y findmefollow_get).
2. Lectura profunda de los 8 árboles pendientes (explorador) + olas por tier (superfecta/backup/dashboard/tts/digium_phones/cidlookup).
3. Fase 6 (M9): lab docker — validar runtime de Wave SEC/SEC-2/TD-30/F4-A/F4-B + escenarios SIPp (los 5 de la auditoría de tránsito + los 17 de la misión).
4. M10: pipeline RPM EL10 (incluye la decisión DAHDI de arriba).
