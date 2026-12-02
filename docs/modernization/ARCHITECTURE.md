# ARCHITECTURE — arquitectura actual de TlaniaPBX

Repo: `tlaniapbx/tlaniaPBX` (derivado de IssabelFoundation/issabelPBX; upstream = referencia histórica). Rama de trabajo `modernization` (= `main` del fork). **Estado**: auditoría y correcciones de código completas; la validación en tiempo de ejecución está documentada en [TEST_RESULTS.md](TEST_RESULTS.md).

## 1. Capas del sistema

> Empaquetado actual: Debian 13, paquete `.deb` `tlaniapbx` (`debian/`), que depende de
> `tlania-framework` y `tlania-asterisk`; `install_amp` corre desde un trigger propio de dpkg
> (`debian/tlaniapbx.triggers`) o, con los servicios detenidos, en el primer arranque. El esquema
> siguiente es el de la línea AlmaLinux 10/RPM (etiqueta `el10-final`).

```
AlmaLinux 10 x86_64 (kernel 6.12, PHP 8.5 remi, MariaDB 11.8, Apache 2.4 + PHP-FPM, Asterisk 24)
 └─ tlania/pbx:alma10-ast24.0.0     Asterisk 24 compilado desde fuente (sin chan_sip)
     └─ tlania/framework:alma10     RPMs: config_helpers + firstboot + framework
         └─ tlania/tlaniapbx:alma10  tlaniaPBX (install_amp --scripted primer arranque)
             └─ módulos (78 en el RPM: 76 instalados por install_amp, 2 manuales)
```

- El repo `tlaniaPBX` contiene el árbol instalable: `framework/amp_conf/` (webroot + binarios + configs) y un dir por módulo en el top-level (78 módulos con `module.xml`; `install_amp` instala 76 y deja `motif` y `digium_phones` para instalación manual, ver [MIGRATION_GUIDE.md](MIGRATION_GUIDE.md)).
- `install_amp` instala el framework + módulos en el primer arranque (`--scripted`, docker-init no interactivo).
- El lab docker (`docker/tests/runtime-compose.yaml`, proyecto `tlania-runtime`, red `172.31.0.0/24`) es el entorno de validación runtime dedicado.

## 2. Internos de TlaniaPBX

### 2.1 Generación de dialplan

- **`framework/amp_conf/htdocs/admin/libraries/extensions.class.php`**: motor de generación (clases `ext_*`). `ext_macro` emite **Gosub** (migración Macro→Gosub completada: 0 `Macro(`/`MacroExit(` en el dialplan generado — verificado en runtime).
- `retrieve_conf` (framework/amp_conf/bin/retrieve_conf) ejecuta el hook `genConf` de cada módulo → `extensions_additional.conf` + `sip/pjsip/queues/voicemail_additional.conf` etc. Idempotente (verificado: diff=0 entre corridas).
- Contextos clave: `from-internal`, `ext-group`, `macro-dial`, `sub-*.`, `app-*`, `ivr-N`, `from-trunk`.
- El dialplan custom del usuario vive en `*_custom.conf` (nunca regenerado — includes `-custom`).
- Las cabeceras SIP se escriben con `HASH(__SIPHEADERS)` + `func-apply-sipheaders` (`dialparties.agi` se migró desde `SIPAddHeader`, que depende de `chan_sip`).

### 2.2 Módulos (84)

Estructura estándar: `functions.inc.php` (lógica + genConf de dialplan), `page.<name>.php` (GUI), `install.php`/`uninstall.php` (DB + hooks), `views/`, `agi-bin/`. Instalados por `install_amp` en `/var/www/html/admin/modules/`.

Los 6 de tránsito crítico de llamada (verificados en runtime): **core, ivr, queues, ringgroups, findmefollow, paging** (+ voicemail). Matriz completa: [MODULE_AUDIT.md](MODULE_AUDIT.md) (82/82 árboles clasificados por riesgo).

### 2.3 Doble capa de acceso a datos

| Capa | Tecnología | Usado por |
|---|---|---|
| Tlania framework | **paloDB** (PDO) sobre SQLite `/var/www/db/*.db` + MariaDB (`asterisk`) | framework, core |
| tlaniaPBX módulos | **PEAR DB** (vendido en `libraries/pear/`) sobre MariaDB (`asterisk`) vía mysqli | módulos (el CRUD se migró a placeholders) |
| CDR/CEL | **ODBC** → `asteriskcdrdb` (MariaDB) | Asterisk (res_odbc) |

Los hallazgos relacionados están en [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md): el comportamiento de `escapeSimple` del driver PEAR con conexión nula y la familia de sitios SQL sin parametrizar, ya corregidos.

### 2.4 AMI / AGI

- AMI: `manager.conf` (usuario admin generado), eventos usados por dashboard/queues/backup. Las credenciales AMI nunca se pasan por argv: `AMPMGRPASS` viaja por variable de entorno o por stdin.
- AGI: `dialparties.agi` (routing de llamadas — migrado a `HASH(__SIPHEADERS)`), `page.agi` (paging con rama PJSIP), `queue_devstate.agi`, `superfecta.agi` (callerid), `tlaniapbx-mysql-lookup.php` (cidlookup/dynroute — reemplazo de `MYSQL()`).
- Todos los sinks de comando con `escapeshellarg` + whitelists (véase [SECURITY_AUDIT.md](SECURITY_AUDIT.md)).

### 2.5 Privilegios y seguridad

- `install_amp` ejecuta como root SOLO las operaciones que lo requieren; el resto con drop a asterisk (arnés `install_privilege_test.sh`).
- Los módulos sensibles validan la entrada con listas blancas (detalle en [SECURITY_AUDIT.md](SECURITY_AUDIT.md)).
- Sin secretos en código/argv/logs; los hooks de restauración incluidos en tarballs se rechazan por defecto.

## 3. Lab de validación (docker)

```
docker/tests/runtime-compose.yaml  (proyecto tlania-runtime, red 172.31.0.0/24 dedicada)
 ├─ pbx (tlania/tlaniapbx:alma10, 172.31.0.10, puertos 28xxx localhost-only)
 ├─ sipptest (sipp, 172.31.0.50 fija → identify /32 endpoint 700 para registro/auth)
 └─ sipp (efímero, llamadas)
```

- Smoke: `docker/tests/runtime_scenarios.sh` (fixtures idempotentes + originates + aserciones CDR/dialplan/logs).
- Arnés de regresión: `framework/tests/` (30 runners: dialplan engine, privilegios install, DSN, E_ALL gate). La prueba de compilación de DAHDI contra EL10 salió con la línea EL (`el10-final`).
- El proyecto `tlania-dev` (otro laboratorio) usa 172.30.0.0/24; no debe interferirse con él.

## 4. Riesgos residuales (cierre, 2026-11-19)

Los hallazgos de los últimos ciclos de corrección ya están resueltos o documentados como comportamiento por diseño (ver [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md)). Lo que queda:

- **Archivo `core/functions.inc.php`:** (9.4k líneas) sigue siendo la mayor superficie de regresión; se parte solo con pruebas previas por área.
- **Sin probar por falta de equipo** ([MODERNIZATION_STATUS.md](MODERNIZATION_STATUS.md), sección Pendientes): migración desde EL8, DAHDI con tarjetas reales (sin tarjeta ya carga y funciona en la VM), teléfonos Digium, proveedor SIP de Internet (la llamada real por una pasarela FXO y WebRTC con un navegador real ya se validaron) y correo hacia Internet.
- **Dependencia de Remi:** PHP 8.5 y GeoIP vienen de Remi; el código sigue funcionando con el PHP 8.3 de AlmaLinux (CI), pero GeoIP necesita ese repositorio.
- **Pruebas que solo corren en el laboratorio:** la batería del servidor real, SIPp, las pruebas web y la de actualización (`tests/real-server`, `tests/sipp`, `tests/web`, `tests/upgrade`) no corren en CI.
