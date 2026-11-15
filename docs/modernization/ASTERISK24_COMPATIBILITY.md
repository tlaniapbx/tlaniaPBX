# ASTERISK24_COMPATIBILITY — compatibilidad Asterisk 24 (Gosub, PJSIP, AMI, AGI, CDR/CEL)

Fuente: mapa de riesgos del explorador (Fase 2, 2026-11-15, evidencia path:line sobre el árbol `modernization`) + tests del motor de dialplan. La misión exige comprobar comportamiento con llamadas de prueba — eso es Fase 6 (SIPp) y se marca como **No probado** hasta entonces.

## Dialplan: Macro() → Gosub() — **Verificado (generación)** / llamadas: No probado

- `ext_macro` emite **solo Gosub**: `framework/.../libraries/extensions.class.php:961-978` — `Gosub(macro-X,s,1(args))` con split en la primera coma.
- `ext_macroexit` → `Return(${GOSUB_RETVAL})`; `ext_execif::modernApp()` remapea macro→Gosub, macroexit→Return, nocdr→CDR_PROP (:1004-1020).
- Llamadores vivos de `new ext_macro(` (queues dialplan :583,585,753; speeddial :46,67; queues `U(macro-auto-blkvm)` :120) emiten Gosub.
- Regresión: `framework/tests/dialplan_engine_test.php` — 19 asserts **ALL PASS** (2026-11-15): h sintetizado una sola vez, unwinding, guard de contexto, "no Macro(/MacroExit( en output", "no NoCDR/SetMusicOnHold/SetCallerPres".
- Pendiente (S10 de la misión): comprobar con llamadas reales argumentos, alcance, `STACK_PEEK`, `GOSUB_RETVAL`, transferencias y colgados → Fase 6 SIPp.

## APIs eliminadas — estado

| API | Estado en el árbol | Evidencia |
|---|---|---|
| `NoCDR` | corregido → `Set(CDR_PROP(disable)=1)` (ext_nocdr :915-920; core :2272,2283,3542,2602,4538) | explorador |
| `SetMusicOnHold` | corregido → `Set(CHANNEL(musicclass)=…)` (:1732-1736); `MusicOnHold()` app sigue existiendo en 24 | explorador |
| `DeadAGI` | clase `ext_deadagi` (:1402-1404) **sin llamadores** — código muerto, candidato a borrado (TD-11) | explorador |
| `MYSQL(` | clases `ext_mysql_*` (:1614-1696) **sin llamadores** — cidlookup/dynroute usan AGI `issabelpbx-mysql-lookup.php` (tests :98-112) | explorador |
| `VALID_EXTEN` | 0 uso; los hits grep eran nombres de variable | explorador |
| `Monitor()/StopMonitor()` | solo helpers AMI (php-asmanager.php:606,830; copias phpagi) — sin emisor de dialplan; `Record()` OK en 24 | explorador |
| `MeetMe` | `ext_meetme` conmuta por `ASTCONFAPP` (default `app_confbridge`, initial_settings.csv:50); `retrieve_conf` auto-corrige si falta el app (:646-663). Residuales: TD-12/TD-13 | explorador |

## chan_sip → PJSIP — **Verificado (estático)** / llamadas: No probado

- Todo el camino de chan_sip está tras `core_chan_sip_available()` (core/functions.inc.php:1601): stubs sip.conf :93-101, retrieve_conf omite links de sip.conf (:126-166), rechazo de troncales SIP (core:61-62,2827,3086-3097), rechazo de dispositivos SIP (core:5856,8640-8642,9397).
- Cabeceras SIP vía `HASH(__SIPHEADERS)` + `func-apply-sipheaders` (:842-844; parking/dialplan.php:241-242); `SIPAddHeader/SIPRemoveHeader` solo dentro del gate (core:2207-2219; clase `ext_sipremoveheader` :877-879 raw pero sin llamadores).
- `sip show peers/registry` solo tras `mod_loaded('chan_sip')` (dashboard/class.astinfo.php:99-101, restart:103-104, asteriskinfo:221,487); paging SIPPEER gated (:316-325).
- **Criterio de aceptación "Asterisk 24 | Sin dependencias obligatorias de APIs eliminadas": cumplido a nivel estático.** Validación con endpoints PJSIP reales → Fase 6.

## CDR/CEL por ODBC

- CDR vía ODBC configurado por el generador (`core/functions.inc.php` res_odbc para asteriskcdrdb); MYSQL() eliminado del dialplan (AGI propio). Persistencia real contra MariaDB 11.8 → **No probado** (Fase 6).

## Incertidumbres que requieren runtime (Fase 6 / laboratorio)

| # | Ítem | Por qué |
|---|---|---|
| TD-12 | `framework/amp_conf/astetc/cbmysql.conf:11-12` fija `ConfApp=MeetMe` | si ese callback conf carga en Asterisk 24, confbridge intentaría MeetMe — verificar si está en `#include` activo |
| TD-13 | dahdiconfig + DAHDI en AlmaLinux 10 | kernel/userspace sin probar; probes `exec('which wanrouter')` (sangoma.module:134-136); irrelevante sin HW DAHDI |
| TD-14 | dashboard/phpsysinfo parsing de /proc en kernels EL10 | phpsysinfo viejo puede no parsear formatos nuevos |
| TD-15 | disponibilidad de `res_digium_phone` para Asterisk 24 | digium_phones depende de él; sin el módulo el phone module no sirve |
| — | ruta manual de `app_meetme` en settings | el setting manual `MeetMe(` sigue emitible; considerarse dato heredado a migrar (misión S11) |

## Código muerto confirmado (candidatos a borrado — Fase 5, misión §4.2 ya verificado: cero llamadores)

`ext_deadagi` (:1402-1404), `ext_mysql_*` (:1614-1696), emisor `MeetMeAdmin` (:1273), helpers `SIPAddHeader` de phpagi (:810-818 y copia superfecta :817). Borrado quirúrgico con `dialplan_engine_test.php` como regresión.
