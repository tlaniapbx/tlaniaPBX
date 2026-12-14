# ARCHITECTURE — arquitectura actual de TlaniaPBX

Repositorio `tlaniapbx/tlaniaPBX`, basado en Issabel (derivado de FreePBX 2.x vía IssabelFoundation/issabelPBX). Este documento describe cómo está organizado el código.

## 1. Capas del sistema

Paquete Debian 13 `tlaniapbx` (`debian/`), que depende de `tlania-framework`, `tlania-asterisk` y
`tlania-config-helpers`. El paquete instala el árbol en `/usr/src/tlaniaPBX`; `install_amp` lo
despliega en la raíz web, en AMPBIN y en `/etc/asterisk`, desde un trigger propio de dpkg
(`debian/tlaniapbx.triggers`) o, con los servicios detenidos, en el primer arranque.

```
Debian 13 (Apache 2.4 + PHP-FPM, MariaDB, Asterisk 24 LTS)
 └─ tlania-asterisk           Asterisk 24 (sin chan_sip)
     └─ tlania-framework       consola web, acceso y menús
         └─ tlaniapbx           este repositorio: install_amp + módulos
             └─ tlaniapbx-module-*   módulos empaquetados aparte (tts, ttsprompts, digium-phones)
```

- El repo `tlaniaPBX` contiene el árbol instalable: `framework/amp_conf/` (raíz web, binarios y configuraciones) y un directorio por módulo en el primer nivel; `tts`, `ttsprompts` y `digium_phones` se empaquetan aparte (`debian/control`).

## 2. Internos de TlaniaPBX

### 2.1 Generación de dialplan

- **`framework/amp_conf/htdocs/admin/libraries/extensions.class.php`**: motor de generación (clases `ext_*`). `ext_macro` emite **Gosub** (el dialplan generado no contiene `Macro(` ni `MacroExit(`).
- `retrieve_conf` (framework/amp_conf/bin/retrieve_conf) ejecuta el hook `genConf` de cada módulo → `extensions_additional.conf` + `sip/pjsip/queues/voicemail_additional.conf` etc. Es idempotente: dos corridas seguidas generan los mismos archivos.
- Contextos clave: `from-internal`, `ext-group`, `macro-dial`, `sub-*.`, `app-*`, `ivr-N`, `from-trunk`.
- El dialplan custom del usuario vive en `*_custom.conf` (nunca regenerado — includes `-custom`).
- Las cabeceras SIP se escriben con `HASH(__SIPHEADERS)` + `func-apply-sipheaders` (`dialparties.agi` se migró desde `SIPAddHeader`, que depende de `chan_sip`).

### 2.2 Módulos (84)

Estructura estándar: `functions.inc.php` (lógica + genConf de dialplan), `page.<name>.php` (GUI), `install.php`/`uninstall.php` (DB + hooks), `views/`, `agi-bin/`. Instalados por `install_amp` en `/var/www/html/admin/modules/`.

Los de tránsito crítico de llamada: **core, ivr, queues, ringgroups, findmefollow, paging** (+ voicemail).

### 2.3 Doble capa de acceso a datos

| Capa | Tecnología | Usado por |
|---|---|---|
| Tlania framework | **paloDB** (PDO) sobre SQLite `/var/www/db/*.db` + MariaDB (`asterisk`) | framework, core |
| tlaniaPBX módulos | **PEAR DB** (vendido en `libraries/pear/`) sobre MariaDB (`asterisk`) vía mysqli | módulos (el CRUD se migró a placeholders) |
| CDR/CEL | **ODBC** → `asteriskcdrdb` (MariaDB) | Asterisk (res_odbc) |

El SQL de los módulos usa placeholders `?` del driver PEAR en lugar de interpolar valores.

### 2.4 AMI / AGI

- AMI: `manager.conf` (usuario admin generado), eventos usados por dashboard/queues/backup. Las credenciales AMI nunca se pasan por argv: `AMPMGRPASS` viaja por variable de entorno o por stdin.
- AGI: `dialparties.agi` (routing de llamadas — migrado a `HASH(__SIPHEADERS)`), `page.agi` (paging con rama PJSIP), `queue_devstate.agi`, `superfecta.agi` (callerid), `tlaniapbx-mysql-lookup.php` (cidlookup/dynroute — reemplazo de `MYSQL()`).
- Todos los sinks de comando con `escapeshellarg` + whitelists (véase [SECURITY_AUDIT.md](SECURITY_AUDIT.md)).

### 2.5 Privilegios y seguridad

- `install_amp` ejecuta como root SOLO las operaciones que lo requieren; el resto con drop a asterisk (arnés `install_privilege_test.sh`).
- Los módulos sensibles validan la entrada con listas blancas (detalle en [SECURITY_AUDIT.md](SECURITY_AUDIT.md)).
- Sin secretos en código/argv/logs; los hooks de restauración incluidos en tarballs se rechazan por defecto.

## 3. Pruebas

- Arnés de regresión: `framework/tests/` (motor de dialplan, privilegios de `install_amp`, DSN, compuerta E_ALL) y `tests/` (paquete, i18n, licencias y páginas).
- El CI (`.github/workflows/deb13.yml`, `.github/ci/deb13.sh`) construye los paquetes en Debian 13 y ejecuta todas las pruebas, salvo las que necesitan un servidor instalado: `tests/real-server`, `tests/sipp`, `tests/web` y `tests/upgrade` (`.github/ci/skip`).

## 4. Riesgos conocidos

- **Archivo `core/functions.inc.php`** (9.4k líneas): sigue siendo la mayor superficie de regresión; se parte solo con pruebas previas por área.
- **Sin probar por falta de equipo:** teléfonos Digium (necesitan `res_digium_phone`, que Tlania no incluye) y un proveedor SIP de Internet.
