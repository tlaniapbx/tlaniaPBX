# TEST_PLAN — plan de pruebas y criterios de aceptación

Estados por escenario: **Verificado** / **Corregido, pendiente de validación** / **No probado** / **Bloqueado** / **No compatible**. Corrida: contenedor compose servicio `pbx` con `PBX_IMAGE=tlania/tlaniapbx:alma10` (imagen instalada; la variante framework/workspace es solo dev). Fuera del alcance runtime: hardware real (DAHDI con tarjetas), proveedores SIP externos, teléfonos físicos.

## Nivel 1 — estático (implementado, en curso)

| Prueba | Herramienta | Criterio | Estado |
|---|---|---|---|
| Sintaxis PHP | `php -l` (8.5.12) sweep | 100 % OK | **Verificado** (571/571) |
| Compatibilidad PHP | PHPCompatibility 8.3–8.5 | sin hallazgos vivos (el código de terceros de PEAR queda aceptado) | **Verificado** (1E+22W) |
| Barrido E_ALL include | `eall_modules_test.php` (94 archivos) | gate exit 0 | **Verificado** |
| Arnés de regresión | `framework/tests/` completo | 30/30 runners | **Verificado** (se amplía con cada ciclo de correcciones) |

## Nivel 2 — unitario (implementado mediante suites de regresión)

8 suites propias (callpath 82, tier_db 50, tier_pages 24, superfecta 44, backup 84, tts_cid_digium 72, fax 22+ — total ≈ 380 asserts). Criterio: RED→GREEN por fix, ninguna regresión.

## Nivel 3 — integración

| # | Escenario | Método | Criterio de aceptación |
|---|---|---|---|
| I1 | Install limpio | `PBX_IMAGE=tlania/tlaniapbx:alma10 make up` | init sin FATAL; retrieve_conf exit 0; extensions_additional.conf generado |
| I2 | retrieve_conf idempotente | segunda corrida | exit 0; diff del conf estable salvo timestamps |
| I3 | Dialplan sin APIs eliminadas | grep del conf generado | 0× `Macro(`/`DeadAGI(`/`MYSQL(`/`VALID_EXTEN`/`SetMusicOnHold`/`NoCDR(` |
| I4 | Mecanismo Gosub + SIPHEADERS | grep | `Gosub(macro-` presente; `FILTER(` presente (fax/callback/tts/timeconditions); `__SIPHEADERS` presente |
| I5 | Reload sin errores | `module_admin reload` + `asterisk -rx "dialplan reload"` | exit 0; sin errores en `/var/log/asterisk/tlaniapbx.log` |
| I6 | Logs limpios de código propio | E_ALL en logs tras navegar módulos | 0 warnings/notices propios nuevos (pre-existing upstream marcado aparte) |

## Nivel 4 — funcionales PBX con SIPp

Setup: extensiones PJSIP 600/601 + escenario eco; imagen `tlania/sipp:v3.8.0` (smoke ya valida registro+llamada+RTP).

### Escenarios de la auditoría de tránsito de llamadas (los 5)

| # | Escenario | Qué valida | Estado |
|---|---|---|---|
| A1 | Ringgroup con `dring`/alert-info entrante | `__ALERT_INFO` no se pisa y no hay errores de GotoIf en el log | **No probado** |
| A2 | Cola con `cron_random` semanal → reload | `retrieve_conf` no falla (TypeError de PHP 8) | **No probado** |
| A3 | Cambio de destino de una entrada IVR | el UPDATE se aplica (tabla `ivr_entries`) | **No probado** |
| A4 | Paging group con miembro PJSIP busy (SPAGE) | el miembro PJSIP recibe el paging | **No probado** |
| A5 | Hint `*21<device>` findmefollow en PJSIP | el hint queda registrado | **No probado** |

### Escenarios funcionales mínimos (17)

Registro PJSIP · llamada interna · entrante · saliente · IVR · ringgroup · cola · buzón de voz · transferencia · MoH · grabación · desvío · parking · conferencia (ConfBridge) · colgado durante Gosub (`h` unwinding) · fallo de auth PJSIP · recuperación de conexiones. Generación de CDR/CEL y persistencia ODBC ↔ MariaDB 11.8 como nivel transversal.

Método: `sipp` scenarios sobre extensiones PJSIP del lab + verificación de CDR en MariaDB (`asteriskcdrdb` vía ODBC) + log de asterisk limpio por escenario.

## Nivel 5 — interfaz web (tras los niveles 3 y 4)

Login, navegación por módulo, CRUD (extensiones, troncales, IVR, cola, ringgroup), apply config, y los fixes con UI: customerdb/inventorydb (Add y rnav operativos), phpagiconf (el guardado conserva las credenciales) y asternicivr (muestra un aviso sin error fatal). Método: curl/Playwright sobre `https://localhost:PORT/admin`. Criterio: sin fatales PHP en logs por página visitada (E_ALL).

## Nivel 6 — regresión y empaquetado

Construcción del `.deb` (`dpkg-buildpackage -us -uc -b`, ver README) y lintian en CI; instalación sobre una imagen previa (actualización que conserva `*_custom.conf`); ShellCheck y búsqueda de secretos quedan pendientes.

## Integración continua (Debian 13)

Los repositorios de Tlania tienen el mismo workflow, `.github/workflows/deb13.yml`, y el mismo
script, `.github/ci/deb13.sh`. En cada push a `main` o `debian13` (salvo los que solo tocan
documentación), en un contenedor `debian:13`:

1. instala las dependencias de compilación de `debian/control` y las de `.github/ci/deps`;
2. construye con `dpkg-buildpackage` el `.deb` `tlaniapbx` desde `debian/`;
3. revisa los paquetes con `lintian` (un error hace fallar la CI; los avisos se informan);
4. instala los paquetes que puede (`tlaniapbx` figura en `.github/ci/noinstall`: depende de
   `tlania-asterisk`, cuyo repositorio la CI no clona) y corre las pruebas del repo como usuario
   común: `*_test.php`, `*_test.sh`, `check-*.sh`, `check_*.sh`, `test_*.py` y `*_test.lua`.

La CI de AlmaLinux 10 (`el10.yml`, `el10.sh`, RPM) quedó congelada en la etiqueta `el10-final`.

Cada repo puede agregar:

| Archivo | Para qué |
|---|---|
| `.github/ci/deps` | paquetes extra que necesitan sus pruebas |
| `.github/ci/skip` | pruebas que no corren en CI, con el motivo (necesitan la VM, el stack Docker o SIPp) |
| `.github/ci/asroot` | pruebas que corren como root |
| `.github/ci/siblings` | repositorios vecinos cuyos paquetes se construyen e instalan antes |
| `.github/ci/noinstall` | paquetes construidos y probados que no se instalan |

Las pruebas que leen otro repositorio como directorio vecino (`../tlania-framework`,
`../tlania-email_admin`) lo reciben con una deploy key de solo lectura, guardada en los secretos
`TLANIA_FRAMEWORK_DEPLOY_KEY` y `TLANIA_EMAIL_ADMIN_DEPLOY_KEY`. Debian 13 trae PHP 8.4. Si algo
falla, el log de compilación, el informe de lintian y la salida de las pruebas quedan en
`ci-out/` como artefacto.

La prueba de ciclo de vida del paquete (`tests/upgrade/deb_upgrade_test.sh`: instalación con los
servicios detenidos, primer arranque, actualización con datos, remove, purge y reinstalación)
usa el stack Docker y no corre en CI.

## Bloqueos y limitaciones conocidas

- Escenarios externos (trunk real, proveedor SIP) → entornos controlados o marcados **pendientes de validación real**.
- DAHDI en ejecución real requiere hardware (la compilación ya está resuelta en `patches/dahdi-3.4.0-modern-kernels/`).
- phpsysinfo/dashboard, TTS externos y las fuentes HTTP de superfecta requieren pruebas en ejecución real.
