# ASTERISK24_COMPATIBILITY — compatibilidad Asterisk 24 (Gosub, PJSIP, AMI, AGI, CDR/CEL)

Cómo maneja el código las APIs que Asterisk 24 cambió o eliminó. Fuente: auditoría estática del código (evidencia ruta:línea) y pruebas del motor de dialplan; los números de línea son orientativos y pueden haberse movido.

## Dialplan: Macro() → Gosub()

- `ext_macro` emite **solo Gosub**: `framework/.../libraries/extensions.class.php:971-988` — `Gosub(macro-X,s,1(args))` con split en la primera coma.
- `ext_macroexit` → `Return(${GOSUB_RETVAL})`; `ext_execif::modernApp()` remapea macro→Gosub, macroexit→Return, nocdr→CDR_PROP (:1004-1020).
- Llamadores vivos de `new ext_macro(` (queues dialplan :583,585,753; speeddial :46,67; queues `U(macro-auto-blkvm)` :120) emiten Gosub.
- Regresión: `framework/tests/dialplan_engine_test.php`: h sintetizado una sola vez, unwinding, guard de contexto, "no Macro(/MacroExit( en output", "no NoCDR/SetMusicOnHold/SetCallerPres".

## APIs eliminadas — estado

| API | Estado en el árbol | Evidencia |
|---|---|---|
| `NoCDR` | corregido → `Set(CDR_PROP(disable)=1)` (ext_nocdr :925-930; core :2272,2283,3542,2602,4538) | auditoría estática |
| `SetMusicOnHold` | corregido → `Set(CHANNEL(musicclass)=…)` (ext_setmusiconhold :1637-1640); `MusicOnHold()` app sigue existiendo en 24 | auditoría estática |
| `DeadAGI` | la clase `ext_deadagi` se eliminó (no tenía llamadores; ver `framework/tests/dead_api_removal_test.php`) | auditoría estática |
| `MYSQL(` | las clases `ext_mysql_*` se eliminaron (cidlookup y dynroute usan el AGI `tlaniapbx-mysql-lookup.php`; tests :98-112) | auditoría estática |
| `VALID_EXTEN` | 0 uso; los hits grep eran nombres de variable | auditoría estática |
| `Monitor()/StopMonitor()` | solo helpers AMI (php-asmanager.php:626,850; copias phpagi) — sin emisor de dialplan; `Record()` OK en 24 | auditoría estática |
| `MeetMe` | `ext_meetme` conmuta por `ASTCONFAPP` (default `app_confbridge`, initial_settings.csv:50); `retrieve_conf` auto-corrige si falta el app (:646-663). Residual: el `ConfApp=MeetMe` de `cbmysql.conf` (ver «Puntos a vigilar») | auditoría estática |

## chan_sip → PJSIP

- Todo el camino de chan_sip está tras `core_chan_sip_available()` (core/functions.inc.php:1675): stubs sip.conf :93-101, retrieve_conf omite links de sip.conf (:126-166), rechazo de troncales SIP (core:61-62,2827,3086-3097), rechazo de dispositivos SIP (core:5856,8640-8642,9397).
- Cabeceras SIP vía `HASH(__SIPHEADERS)` + `func-apply-sipheaders` (:842-844; parking/dialplan.php:241-242); `SIPAddHeader/SIPRemoveHeader` solo dentro del gate (core:2207-2219; la clase `ext_sipremoveheader` ya se eliminó por no tener llamadores).
- `sip show peers/registry` solo tras `mod_loaded('chan_sip')` (dashboard/class.astinfo.php:99-101, restart:103-104, asteriskinfo:221,487); paging SIPPEER gated (:316-325).
- Ningún camino obligatorio depende de APIs eliminadas en Asterisk 24.

## CDR/CEL por ODBC

- CDR vía ODBC configurado por el generador (`core/functions.inc.php` res_odbc para asteriskcdrdb); MYSQL() eliminado del dialplan (AGI propio).

## Puntos a vigilar

| Ítem | Detalle | Por qué |
|---|---|---|
| `ConfApp=MeetMe` en `cbmysql.conf` | `framework/amp_conf/astetc/cbmysql.conf:11-12` fija `ConfApp=MeetMe` | si ese callback conf carga en Asterisk 24, confbridge intentaría MeetMe — verificar si está en `#include` activo |
| `dashboard`/phpsysinfo | interpretación de `/proc` en kernels recientes | un phpsysinfo antiguo puede no interpretar los formatos nuevos |
| `res_digium_phone` | disponibilidad para Asterisk 24 | `digium_phones` depende de él; sin ese módulo, `digium_phones` no sirve |
| Ruta manual de `app_meetme` en settings | el setting manual `MeetMe(` sigue siendo emitible | debe considerarse un dato heredado que hay que migrar |

## Código muerto eliminado

Se eliminaron `ext_deadagi`, las clases `ext_mysql_*`, `ext_meetmeadmin` y `ext_sipremoveheader` de `extensions.class.php` (cero llamadores; ver `framework/tests/dead_api_removal_test.php`). `dialplan_engine_test.php` sirve de regresión.
