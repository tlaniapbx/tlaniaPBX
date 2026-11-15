# CHANGELOG — programa de modernización Tlania

Formato: unidades de trabajo commiteadas en `modernization` (Conventional Commits). El historial previo del port (PHP 8/EL10, olas T0–T23v) está en `odd/tasks/issabelpbx-el10.md`, no se duplica aquí.

## [0.3.1] — 2026-11-15 — Wave SEC-2

- `e4e4af34` SEC-11: manager deny/permit escapados (test renderiza la página real con fila hostil; 32 asserts).
- `ba9b830f` TD-11: 8 clases muertas del generador eliminadas (111 líneas, cero llamadores probados, emisión byte-idéntica); `exec_sipaddheader` RETENIDO por llamadores vivos → TD-30/SEC-14.
- `4bce9bbb` SEC-12: DICTFILE/DICTFMT/RECFILE sanitizados (patrón doble capa), guard muerto de recordings reemplazado, auditoría de flujo por variable.
- TD-30: migración `SIPAddHeader`→`HASH(__SIPHEADERS)` en dialparties.agi + directory.agi (hook b() agregado al dialopts de macro-dial; twins phpagi con `set_sipheader()`; 33 asserts RED→GREEN; test nuevo en el arnés → 23/23).
- Arnés 23/23 PASS; phpcs estable 1E+22W.

## [0.3.0] — 2026-11-15 — Wave SEC: los 10 hallazgos de seguridad corregidos

- 5 writers paralelos (superficies disjuntas): `69a7dd01` fax SEC-1 (CRITICAL) · `5d351d25` music SEC-2 · `ab85dbe0` manager SEC-4 + asterisk-cli SEC-5 · `89b33670` callback/dictate/timeconditions SEC-6/7/8 · `b812542a` writequeuelog SEC-10 + conferences SEC-9 + motif SEC-3.
- 5 tests de regresión nuevos (121 assertions totales) con evidencia RED→GREEN; arnés completo **21/21 PASS**; phpcs global estable 1E+22W.
- Estado honesto: **Corregido, pendiente de validación runtime** (Fase 6 lab).
- Follow-ups registrados: SEC-11 (deny/permit escaping), SEC-12 (DICTFILE/DICTFMT + RECFILE), SEC-13 (doc fax ASCII).
- MODULE_AUDIT 82/82 tiers + SECURITY_AUDIT.md producidos con la auditoría profunda.

## [0.2.1] — 2026-11-15 — Fase 3 estática cerrada

- Arnés completo `framework/tests/`: **11/11 PASS** — línea base de regresión del programa.
- TD-7 cerrado sin cambio: los 3 sitios debug_backtrace no mutan parámetros (falso positivo heurístico, verificado por lectura).
- Decisión de entrega registrada: chained PRs por área (elección del humano); DAHDI/TD-13 sigue pendiente.
- Auditoría profunda de los 61 árboles restantes lanzada en background (Fase 4).

## [0.2.0] — 2026-11-15 — Fase 2 estática completada + primeros bloqueadores corregidos

- Mapa de riesgos del explorador integrado: PHP 8.5 vivo esencialmente limpio (falsos positivos resueltos: each()=jQuery, mysql_*=columnas, strftime=shim, ctors PHP4=shims); chan_sip 100% gated; ext_macro emite solo Gosub.
- ASTERISK24_COMPATIBILITY.md producido con evidencia path:line; TECHNICAL_DEBT.md TD-1..TD-16; MODULE_AUDIT.md con tiers (21 árboles).
- **fix TD-1**: `core/functions.inc.php:2086` `'0x68'`→`'104'` — phpcs scoped exit 0, dialplan_engine_test ALL PASS.
- **fix TD-3/E2**: `PEAR.php` track_errors no-op documentado con phpcs:ignore — db_connect_test ALL PASS.
- phpcs global: 3E+22W → **1E+22W** (restante: vendor aceptado TD-3/E3).

## [0.1.1] — 2026-11-15 — Línea base estática (Fase 1 cerrada)

- php -l sweep: 571/571 sin errores de sintaxis (PHP 8.5.12) — criterio de aceptación de sintaxis cumplido y documentado.
- PHPCompatibility 8.3–8.5: 3 ERROR + 22 WARNING en 14 archivos (exit 2), detalle y clasificación en PHP85_COMPATIBILITY.md y TECHNICAL_DEBT.md (TD-1…TD-10).
- Corrección de conteo: 82 árboles top-level (no 84); matriz MODULE_AUDIT generada por script.

## [0.1.0] — 2026-11-15 — Fase 1 Descubrimiento

- Creado `docs/modernization/` con los 12 documentos obligatorios de la misión + este changelog.
- Inventario completo versionado: 1921 archivos clasificados (INVENTORY.md + INVENTORY_FILES.md generado), 84 módulos descubiertos + framework + build.
- Línea base estática lanzada: `php -l` sweep (571 PHP, PHP 8.5.12) y PHPCompatibility `testVersion 8.3-8.5` sobre el repo completo (resultados a TEST_RESULTS.md al finalizar).
- Matriz MODULE_AUDIT.md generada con los 84 módulos en estado inicial "en auditoría".
- Triage inicial crudo documentado (señales, no hallazgos): ver MODERNIZATION_STATUS.md §Problemas encontrados.
- Sin cambios de código todavía.
