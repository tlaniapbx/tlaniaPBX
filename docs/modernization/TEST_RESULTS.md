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

## Pruebas de integración / funcionales

**No probado** — plan en TEST_PLAN.md (Fase 6). El entorno docker documentado (`issabel/base:alma10` → `issabel/pbx` → `issabel/framework` → `issabel/issabelpbx`) debe inspeccionarse antes de usarse (misión §12: no presuponer disponibilidad; requiere sudo: `make -C docker … DOCKER="sudo docker"`).

## Regresión (arnés framework/tests)

| Prueba | Resultado | Estado |
|---|---|---|
| Arnés completo `framework/tests/` (7 shell + 4 PHP, 11 runners) | **11/11 PASS** (logs: `/tmp/issabelpbx-baseline/harness/`) | **Verificado** — línea base de regresión del programa |
| TD-7 inspección (3 sitios debug_backtrace) | sin mutación de parámetros — falso positivo heurístico | **Verificado** (documentado en TD-7, sin cambio de código) |

Los fixes TD-1/TD-3-E2 se verificaron contra este arnés (dialplan_engine + db_connect ALL PASS); los cambios de código son 2 líneas en total (1 archivo + 1 vendor), sin otra superficie tocada.
