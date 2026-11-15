# MODERNIZATION_STATUS — continuidad entre sesiones

> Verificar contra el estado real de Git antes de continuar: `git -C <repo> status --short --branch && git log -1 --oneline`. Nunca asumir que una tarea está terminada porque aparece aquí (misión §17).

## Objetivo actual
Modernización integral de issabelPBX para Tlania: auditoría de los 1921 archivos versionados, corrección, pruebas reproducibles y documentación en `docs/modernization/`. Plataforma: AlmaLinux 10 x86_64 / Asterisk 24 / PHP 8.5 (piso 8.3) / MariaDB 11.8 / Apache 2.4 + PHP-FPM / PJSIP / CDR-CEL ODBC / systemd / RPM-DNF.

## Fase activa
**Fase 1 — Descubrimiento: completada.** **Fase 2 — Auditoría estática: completada** (inventario 100%, mapa del explorador, tiers 21 árboles). **Fase 3 — Bloqueadores estáticos: completada** (TD-1 corregido+verificado, TD-3 resuelto/aceptado, TD-7 verificado, arnés 11/11 PASS). **Fase 4 — módulos: abierta** (auditoría profunda de los 61 árboles restantes corriendo en background; olas de writers al recibirla). Fases 5–7: pendientes.

## Último commit de referencia
- Ver `git log --oneline -5` en este repo: fixes TD-1 (core hex string) y TD-3/E2 (PEAR no-op documentado) + commits de docs del programa.
- Código al inicio del programa: `bca33d33` (2026-11-15), rama `modernization`.

## Archivos revisados
- Inventariados y clasificados por tipo/módulo: **1921 / 1921** (INVENTORY.md + INVENTORY_FILES.md).
- Auditoría estática de compatibilidad (explorador + linter): **completada** — 21 de 82 árboles con tier HIGH/MEDIUM/LOW en MODULE_AUDIT.md; los 61 restantes: auditoría profunda por módulo pendiente (Fase 4).

## Archivos modificados (código) en este programa
1. `core/functions.inc.php:2086` — `'0x68'` → `'104'` (TD-1, rama muerta Asterisk < 1.4). Verificado: phpcs scoped exit 0 + dialplan_engine_test ALL PASS.
2. `framework/.../pear/PEAR.php:52-54` — comentario + `phpcs:ignore` sobre `ini_set('track_errors')` (TD-3/E2, no-op probado en PHP ≥ 8.0, línea vendor intacta). Verificado: db_connect_test ALL PASS.
Historial previo del port (olas T0–T23v): `odd/tasks/issabelpbx-el10.md`.

## Módulos terminados
0 de 82 árboles con auditoría profunda + E_ALL completa. 21 con tier estático asignado; 61 en auditoría profunda (explorador en background).

## Problemas encontrados (evidencia en TECHNICAL_DEBT.md)
TD-1 HIGH (corregido) · TD-3 MEDIUM vendor (E2 resuelto, E3 aceptado) · TD-7 verificado falso positivo · TD-11 LOW código muerto con cero llamadores (borrado Fase 5) · TD-12..TD-15 MEDIUM/HIGH runtime (cbmysql ConfApp=MeetMe, DAHDI EL10, phpsysinfo EL10, res_digium_phone) → Fase 6 · TD-16 estructural (core 9.4k líneas). Falsos positivos resueltos: each() (jQuery), mysql_* (columnas), strftime (shim), PHP4 ctors (shims delegantes).

## Problemas corregidos (verificados)
TD-1 y TD-3/E2 — ver detalle y pruebas en TEST_RESULTS.md. Global phpcs: 3E+22W → **1E+22W** (solo vendor aceptado). TD-7 cerrado sin cambio (falso positivo verificado).

## Pruebas ejecutadas (2026-11-15)
| Prueba | Resultado | Estado |
|---|---|---|
| `php -l` sweep 571 PHP (8.5.12) | 571/571 OK | **Verificado** |
| PHPCompatibility 8.3–8.5 (651 archivos) | pre 3E+22W → post 1E+22W (vendor aceptado) | **Verificado** |
| `dialplan_engine_test.php` | 19 asserts ALL PASS | **Verificado** |
| `db_connect_test.php` / `cdrdb_dsn_test.php` | ALL PASS | **Verificado** |
| Arnés completo `framework/tests/` (9 runners más) | no corrido completo en este programa | **No probado** — próximo paso de Fase 3 |

## Pruebas pendientes
E_ALL por módulo (Fase 4), unitarias PHPUnit (no hay suite), integración (MariaDB 11.8, AMI, AGI, ODBC), funcionales SIPp (17 escenarios misión §11.4), web (Playwright), RPM install limpia/actualización, regresión final.

## Bloqueadores
Ninguno técnico. Decisiones del humano:
1. ~~Estrategia de entrega~~ **RESUELTA (2026-11-15, Log L11)**: chained PRs por área al momento del push (el push/PR sigue siendo acción explícita del humano).
2. **DAHDI (TD-13)**: PENDIENTE — ¿se soporta hardware DAHDI en Tlania o se degrada/quita? (dahdiconfig es el único tier HIGH; mientras tanto se trata como dato heredado).

## Siguiente tarea concreta
1. Recibir auditoría profunda de los 61 árboles (explorador, background) → actualizar MODULE_AUDIT tiers + TECHNICAL_DEBT/SECURITY_AUDIT candidatos.
2. Fase 4 (M7): olas de writers por módulo (surface de edición por árbol), empezando por tránsito crítico de llamada (voicemail, paging, ivr, queues ya tiered; el resto según la auditoría profunda).
3. TD-11 (borrado de código muerto en extensions.class.php con tests de regresión) como unidad quirúrgica propia.
