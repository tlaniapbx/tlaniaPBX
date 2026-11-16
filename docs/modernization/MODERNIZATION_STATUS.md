# MODERNIZATION_STATUS — continuidad entre sesiones

> Verificar contra el estado real de Git antes de continuar: `git -C <repo> status --short --branch && git log -1 --oneline`. Nunca asumir que una tarea está terminada porque aparece aquí (misión §17).

## Objetivo actual
Modernización integral de issabelPBX para Tlania: auditoría de los 1921 archivos versionados, corrección, pruebas reproducibles y documentación en `docs/modernization/`. Plataforma: AlmaLinux 10 x86_64 / Asterisk 24 / PHP 8.5 (piso 8.3) / MariaDB 11.8 / Apache 2.4 + PHP-FPM / PJSIP / CDR-CEL ODBC / systemd / RPM-DNF.

## Fase activa
**Fase 1–3: completadas** (SEC-1..16). **Fase 4 — módulos: COMPLETA** (F4-A/B/C/D/E: los 82 árboles auditados en profundidad y corregidos — TD-1..52; secuencias: 13+5+2+4+17 fixes; compuerta E_ALL exit 0; arnés 30/30 con 8 suites nuevas). **Fase 5 (deuda estructural): diferida** (TD-16/53 backlog). **Fase 6 — validación runtime: siguiente** (lab docker confirmado: stack ast24 + sipp). Fase 7: pendiente.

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
2. **DAHDI (TD-13)**: estado nuevo (2026-11-16): paquete de parches **commiteado en el repo** (`patches/dahdi-3.4.0-modern-kernels/`, README con receta): serie de 7 parches que compila dahdi-linux 3.4.0 (upstream final) contra kernel 7.3.4/gcc 16 → exit 0 con 33 .ko; loader vpmadt032 opt-in por IBT. Falta tu decisión HW (keep/drop) y validar el build contra el kernel-devel exacto de EL10 dentro del contenedor M10.

## Siguiente tarea concreta
1. Fase 6 (M9) — I1/I3/I4/I5/I2/I6 **Verificados en runtime** (install limpio + smoke 27/27 con imagen instalada; retrieve_conf idempotente con diff=0; dialplan sin APIs eliminadas; FILTER/__SIPHEADERS presentes; reload limpio; navegación E_ALL de 14 módulos capturó 4 hallazgos → TD-54). Escenarios A1–A5 + I1–I6 **Verificados en el stack dedicado** (proyecto `issabel-runtime`, red/puertos propios — inmune al churn de la sesión concurrente). Matriz de los 17: **10 verificados** (interna, IVR, ringgroup, buzón, colgado-en-Gosub, recuperación, registro-auth-acepta, registro-auth-rechaza, entrante-parcial, CDR/CEL + MoH/parking parciales), **7 pendientes** con método documentado (sipp XML 2-canales: transfer/grabación/desvío/conferencia/DTMF + registro digest -trace_msg + saliente-trunk). TD-54/55/56/57 — backlog documentado.
2. M10: pipeline RPM EL10 — DAHDI ya mitigado (`patches/dahdi-3.4.0-modern-kernels/`); revalidar contra kernel-devel EL10 en contenedor + dahdi-tools; decisión HW (TD-13) abierta.
3. Fase 7 (M11): TEST_PLAN/MIGRATION_GUIDE/ARCHITECTURE definitivos + informe final; backlog diferido TD-53/SEC-23 para cierre.

## Entrega (2026-11-16, autorizada por el humano)

Cadena de 4 PRs apilados sobre el fork `tlaniapbx/issabelPBX` (estrategia: por áreas, paths disjuntos; squash por área con SHAs originales citados en cada mensaje):

| PR | Área | Base ← Head | Tamaño |
|---|---|---|---|
| [#1](https://github.com/tlaniapbx/issabelPBX/pull/1) | framework: hardening instalación/engine + arnés | `main` ← `area/1-framework` | 8490+/619− |
| [#2](https://github.com/tlaniapbx/issabelPBX/pull/2) | módulos: SEC-1..16 + F4 + tier-3 | `area/1-framework` ← `area/2-modules` | 1548+/679− |
| [#3](https://github.com/tlaniapbx/issabelPBX/pull/3) | DAHDI 3.4.0 kernels modernos | `area/2-modules` ← `area/3-dahdi` | 796+ |
| [#4](https://github.com/tlaniapbx/issabelPBX/pull/4) | documentación del programa | `area/3-dahdi` ← `area/4-docs` | 2694+ |

**EJECUTADO (2026-11-16, autorizado por el humano)**: `main` avanzó por fast-forward `bca33d33..b1e629ab` con todo el contenido validado (equivalente al árbol de `modernization`) — GitHub marcó los PRs según corresponda: #1–#3 cerrados como superados (heads sintéticos del squash por área, no ancestros de main), #4 fusionado. `main` = `modernization` remotas y locales sincronizadas en `b1e629ab`. SHAs originales citados en los mensajes de commit y en TEST_RESULTS/TD/SEC.
