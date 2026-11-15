# MODERNIZATION_STATUS — continuidad entre sesiones

> Verificar contra el estado real de Git antes de continuar: `git -C <repo> status --short --branch && git log -1 --oneline`. Nunca asumir que una tarea está terminada porque aparece aquí (misión §17).

## Objetivo actual
Modernización integral de issabelPBX para Tlania: auditoría de los 1921 archivos versionados, corrección, pruebas reproducibles y documentación en `docs/modernization/`. Plataforma: AlmaLinux 10 x86_64 / Asterisk 24 / PHP 8.5 (piso 8.3) / MariaDB 11.8 / Apache 2.4 + PHP-FPM / PJSIP / CDR-CEL ODBC / systemd / RPM-DNF.

## Fase activa
**Fase 1 — Descubrimiento: completada.** **Fase 2 — Auditoría: abierta** (mapa de riesgos del explorador en curso; triage manual each()/mysql_* pendiente). Fase 3 definida con candidatos concretos (ver TECHNICAL_DEBT.md TD-1…TD-5).

## Último commit de referencia
- Código al inicio del programa: `bca33d33` (2026-11-15), rama `modernization`, árbol limpio.
- Commits del programa: `git log --oneline -- docs/modernization` en este repo.

## Archivos revisados
- Inventariados y clasificados por tipo/módulo: **1921 / 1921** (INVENTORY.md + INVENTORY_FILES.md).
- Clasificación por propósito y riesgo (Fase 2): en curso — 0/82 árboles completados (matriz MODULE_AUDIT.md).

## Archivos modificados (código)
Ninguno todavía en este programa. Historial previo del port (olas T0–T23v): `odd/tasks/issabelpbx-el10.md`.

## Módulos terminados
0 de 82 árboles (MODULE_AUDIT.md, estado inicial "en auditoría / No probado").

## Módulos pendientes
Los 82 descubiertos. Mayores por archivos: framework/ (240), superfecta (119), backup (78), core (75).

## Problemas encontrados (con evidencia)
- **TD-1 HIGH**: `core/functions.inc.php:2086` string hex `'0x68'` (phpcs ERROR, código vivo).
- **TD-2 HIGH\***: `userman/functions.inc/auth/issabelpbx.php` sin código PHP detectado (¿short tags?) — inspección urgente.
- **TD-3 MEDIUM**: vendor PEAR (track_errors eliminado, E_USER_ERROR deprecado, dl(), debug_backtrace).
- **TD-4/TD-5 MEDIUM**: 29 `each()` reales + 27 `mysql_*` API sin clasificar (el linter no las marca — triage manual).
- **TD-10**: dependencias de APIs Asterisk eliminadas (ext_macro/chan_sip/Monitor/MeetMe/…) — bajo verificación del explorador (M5).
- W7/TD-6/7/8/9 menores: ver TECHNICAL_DEBT.md.

## Problemas corregidos
0 en este programa (hardening previo: issabelpbx-el10.md T0–T23v).

## Pruebas ejecutadas (2026-11-15)
| Prueba | Comando | Resultado | Estado |
|---|---|---|---|
| Sintaxis PHP 8.5.12 | `php -l` sweep sobre 571 PHP versionados | TOTAL=571 FAIL=0 | **Verificado** |
| PHPCompatibility 8.3–8.5 | `tools/phpcs/vendor/bin/phpcs --standard=tools/phpcs/phpcs.xml --runtime-set testVersion 8.3-8.5 --report=summary issabelPBX` (exit 2) | 3 ERROR + 22 WARNING en 14 archivos / 651 | **ejecutada — hallazgos clasificados** |

## Pruebas pendientes
Ejecución E_ALL por módulo (Fase 4), unitarias (no hay suite), integración (PHP↔MariaDB, AMI, AGI, ODBC), funcionales SIPp (17 escenarios de la misión §11.4), web (Playwright), instalación limpia RPM, actualización con preservación de datos, regresión.

## Bloqueadores
Ninguno.

## Siguiente tarea concreta
1. Integrar el mapa del explorador (M5, en curso) en TECHNICAL_DEBT.md TD-10 y ASTERISK24_COMPATIBILITY.md.
2. Abrir Fase 3 (M6): fix TD-1 (`core/functions.inc.php:2086`), inspección TD-2 (userman auth), triage TD-4/TD-5.
