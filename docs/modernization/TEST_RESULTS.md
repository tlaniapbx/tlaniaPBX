# TEST_RESULTS — resultados reales con evidencia

Estados válidos: Verificado / Corregido, pendiente de validación / No probado / Bloqueado / No compatible. Nunca declarar una prueba exitosa si no fue ejecutada.

## Línea base estática — 2026-11-15 (Fase 1) — completada

### Sintaxis PHP (php -l) — **Verificado**

- Entorno: PHP 8.5.12 CLI (`/tmp/issabelpbx-baseline/php-version.txt`).
- Comando: `git ls-files -z '*.php' | while read -d '' f; do php -l "$f" … done` (sweep completo).
- Resultado: **TOTAL=571 FAIL=0** (`/tmp/issabelpbx-baseline/php-lint-summary.txt`). Los 571 PHP versionados compilan sin errores de sintaxis en PHP 8.5.12.
- Criterio de aceptación "Código PHP instalable | 100 % con sintaxis válida": **cumplido** (nota: cubre `.php`; los `.inc/.agi/.module` se validan con phpcs abajo y en la Fase 4 por ejecución E_ALL).

### Compatibilidad PHP 8.3–8.5 (PHPCompatibility) — **ejecutada, con hallazgos**

- Comando: `cd /home/desarrollo/github/PBX && tools/phpcs/vendor/bin/phpcs --standard=tools/phpcs/phpcs.xml --runtime-set testVersion 8.3-8.5 --report=summary issabelPBX` (exit **2** = violaciones encontradas).
- Alcance: 651 archivos (`.php,.inc,.agi,.module` según phpcs.xml), 15.4 s, 150 MB.
- Resultado: **3 ERROR + 22 WARNING en 14 archivos**. Detalle completo: `/tmp/issabelpbx-baseline/phpcompat-detail-8.3-8.5.txt`; clasificación y disposición en [PHP85_COMPATIBILITY.md](PHP85_COMPATIBILITY.md) y [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md).

### Triage grep manual (señales, no sustituye al linter)

- `each(` real (`\beach\(`): 29 ocurrencias en 13 archivos — **PHPCompatibility no las marcó**; triage manual pendiente (código vivo vs comentario) antes de Fase 3.
- `mysql_*` API real: 27 ocurrencias — clasificación mysqli/PDO-adjacente vs ext/mysql pendiente.
- `ereg/split`: los hits grep eran JavaScript `.split(` — sin problema PHP detectado por esa vía.
- `strftime()`: 3 archivos (cdr/page.cdr.php, hotelwakeup/functions.inc.php, logfiles/views/settings.php) — deprecada en PHP 8.1+… pendiente decidir reemplazo.

## Pruebas de integración / funcionales

**No probado** — plan en TEST_PLAN.md (Fase 6). El entorno docker documentado (`issabel/base:alma10` → `issabel/pbx` → `issabel/framework` → `issabel/issabelpbx`) debe inspeccionarse antes de usarse (misión §12: no presuponer disponibilidad; requiere sudo: `make -C docker … DOCKER="sudo docker"`).

## Regresión

La línea base estática de arriba es la referencia inicial del programa. No hay cambios de código todavía, luego no hay regresión que medir.
