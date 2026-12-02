# MIGRATION_GUIDE — instalación, actualización y migración

Procedimientos basados en lo **validado en ejecución real** durante el programa (laboratorio Docker: instalación limpia y smoke 27/27 con Asterisk 24 y PHP 8.5.12; endurecimiento de `install_amp`, descrito en [CHANGELOG.md](CHANGELOG.md)). Los estados siguen el vocabulario de [README.md](README.md): Verificado, Corregido pendiente de validación, No probado, Bloqueado y No compatible.

## 1. Instalación limpia en AlmaLinux 10

Paso a paso (repositorios, Asterisk 24, orden de paquetes, funciones opcionales y bibliotecas incluidas): **[INSTALL_EL10.md](INSTALL_EL10.md)**.

### Flujo validado en el lab (docker)

```
tlania/base:alma10        (EL10 + systemd + Apache/PHP-FPM remi-8.5 + MariaDB 11.8)
  ↓ rpmbuild
tlania/pbx:alma10-ast24.0.0   (Asterisk 24 desde fuente)
  ↓ rpmbuild (framework + firstboot + config_helpers RPMs, dnf sin --nodeps)
tlania/framework:alma10   (config_helpers + firstboot + framework instalados)
  ↓ rpmbuild
tlania/tlaniapbx:alma10  (tlaniaPBX: install_amp --scripted primer arranque, 82 módulos)
```

Validado: primer arranque ejecuta `install_amp --dbuser=root --installdb --scripted` (~5 min, 80+ módulos), credenciales sin interacción (`tlania-admin-passwords`), `retrieve_conf` genera el dialplan sin APIs eliminadas, smoke 27/27 (TEST_RESULTS.md).

### En hardware real (EL10, rpm/dnf)

1. AlmaLinux 10 x86_64 + LVM estándar (el hardware objetivo es moderno/AVX2 — sin variante v2).
2. Instalar los RPMs del stack con `dnf` (los spec de `framework/`, `firstboot/`, `config_helpers/`; **sin** `--nodeps`, como criterio de aceptación).
3. Primer arranque: `install_amp --scripted` (instala los 82 módulos del RPM), credenciales por `tlania-admin-passwords`.
4. Verificar: `retrieve_conf` exit 0, dialplan sin `Macro(`, smoke, CDR/CEL en `asteriskcdrdb` vía ODBC.

**Estados**: verificado en contenedor (equivalente de paquetes); en hardware real: pendiente.

## 2. Actualización sobre instalación existente

Mecanismo validado (endurecimiento de `install_amp`, ver [CHANGELOG.md](CHANGELOG.md)):

- `install_amp` **conserva** las configs locales modificadas (semántica `.ipbxnew`: el archivo local se mantiene y el nuevo llega como `.ipbxnew`).
- Root **no escribe** en paths controlados por asterisk (drops validados por el arnés `install_privilege_test.sh`).
- Los archivos `.rpmnew` legacy se reemplazan de forma controlada (`bc030a9b`).
- Desinstalación de módulos: `module_uninstall()` invalida la lista cacheada, de modo que `retrieve_conf` ya no falla por un módulo desinstalado.

**Pendiente de validación formal**: actualización con datos reales de producción (bases asterisk/asteriskcdrdb/call_center, SQLite, configuraciones personalizadas y grabaciones), con un escenario de respaldo y restauración.

## 3. Migración desde instalaciones legacy (Tlania/FreePBX 2.x)

### 3.1 Pre-migración (escáner obligatorio)

Antes de migrar, escanear el servidor origen por dialplan custom que use APIs eliminadas (paso previo obligatorio):

```bash
grep -nE "Macro\(|chan_sip|Monitor\(|MeetMe|DeadAGI|VALID_EXTEN|NoCDR|SetMusicOnHold" \
  /etc/asterisk/extensions_custom.conf /etc/asterisk/extensions_additional.conf \
  /var/lib/asterisk/agi-bin/*.agi 2>/dev/null
```

Reporte los hallazgos — **nunca reescribir el dialplan personalizado en silencio**. Los contextos con APIs eliminadas requieren port manual o reemplazo funcional.

#### Dialplan custom tras el port Macro→Gosub

El dialplan generado ya no usa `Macro()`: los contextos `macro-*` se llaman con `Gosub(macro-NOMBRE,s,1(args))` y terminan en `Return()`. Revisar **todos** los `*_custom.conf` (no solo `extensions_custom.conf`):

```bash
grep -nE "MacroExit|Macro\(|MACRO_(CONTEXT|EXTEN|PRIORITY|OFFSET|DEPTH)|\[macro-" \
  /etc/asterisk/*_custom.conf 2>/dev/null
```

- `MacroExit()` → `Return()`. Un `MacroExit` en un contexto llamado por Gosub no existe en Asterisk 21+ y la llamada termina con error.
- `Macro(nombre,args)` → `Gosub(macro-nombre,s,1(args))`; en `Dial()` usar `U(macro-nombre)` en lugar de `M(nombre)`.
- `${MACRO_CONTEXT}`, `${MACRO_EXTEN}`, `${MACRO_PRIORITY}` → `${STACK_PEEK(1,c,1)}`, `${STACK_PEEK(1,e,1)}`, `${STACK_PEEK(1,p,1)}` (o `LOCAL_PEEK` para variables locales del llamador).
- Macros que terminan **por caída** (la última prioridad no es `MacroExit`/`Return`, o un `GotoIf` salta a una prioridad inexistente): con `Macro()` la caída volvía al llamador; con `Gosub` el canal **cuelga**. Agregar `Return()` explícito al final de cada `macro-*` custom y en cada rama que antes caía al final.
- Los `macro-*` custom que sobrescriben uno de TlaniaPBX deben seguir la misma forma (Gosub + `Return()`); `retrieve_conf` agrega `Return()` y el manejo de `h` solo a los contextos que genera, no a los de `*_custom.conf`.

Reportar cada hallazgo y portarlo a mano antes del corte; `dialplan show macro-NOMBRE` en el CLI permite verificar el resultado tras `core reload`.

### 3.2 Backup en el origen / restore en el destino

- `backup` module → tarball con DBs + configs + grabaciones.
- Restore en el destino con los **guards nuevos**: los hooks embebidos en el tarball **se rechazan por defecto** (ejecución remota de código mediante un respaldo manipulado); opt-in explícito con `--allow-restore-hooks` solo si el origen del tarball es confiable.
- La migración de dispositivos `sip` → PJSIP se hace con la conversión del framework (`extensions_batch` con tecnología `sip` → `pjsip`).

#### Probado con un respaldo sintético estilo EL8 (2026-11-20)

Mientras no hay un respaldo real de un Tlania en EL8, se armó uno sintético en la VM AlmaLinux 10 con el propio motor (`backupengine --backup`), cambiado a mano para parecerse al origen: dump de la base sin los comentarios de MariaDB 11, una extensión y una troncal `chan_sip`, `sip_custom.conf`, `load => chan_sip.so` y un dialplan custom con `Macro()`, `MacroExit()`, `${MACRO_CONTEXT}` y `NoCDR()`. Restaurado con `backupengine --restore` (componentes `as_db`, `as_config_files`, `menus_permissions`, `calendar_db`, `address_db`, `ep_db`):

- **Funciona:** restore con salida 0, servicios activos, `/etc` sigue en `root:root`, la contraseña del administrador se conserva, las páginas de la GUI responden 200, 0 AVC de SELinux y `retrieve_conf` termina bien.
- **No se porta solo:** la extensión `sip` sigue en la base pero no existe como endpoint PJSIP, y `Macro()` no existe en Asterisk 24 (`core show application Macro` falla). Antes el restore no decía nada; ahora `backupengine` avisa con líneas `WARN:` (`system 5.0.0-24`): cuántos dispositivos y troncales usan `tech=sip` y cada línea de `*_custom.conf` con una API retirada. Se avisa, no se reescribe.
- **Dispositivos `chan_sip` → PJSIP:** `sip2pjsip` (`tlaniaPBX 2.12.0-22`) los convierte con las mismas palabras clave que guarda el formulario de la GUI. En una actualización del paquete (`tlaniaPBX 2.12.0-23`) el `%posttrans` lo ejecuta solo tras un `install_amp` correcto (`sip2pjsip --upgrade`, como asterisk): deja el plan en `/var/log/asterisk/sip2pjsip-<AAAAMMDD>.log`, convierte únicamente si hay dispositivos convertibles, ejecuta `retrieve_conf` y `core reload`, y deja en el dashboard un aviso (`core/SIP2PJSIP`) con los ids omitidos, las troncales `sip` o el fallo; una segunda ejecución no hace nada. Si `install_amp` se difiere al primer arranque, o tras un restore con `backupengine`, la conversión es manual:

  ```bash
  runuser -u asterisk -- /usr/libexec/tlaniapbx/sip2pjsip              # solo muestra el plan, no cambia nada
  runuser -u asterisk -- /usr/libexec/tlaniapbx/sip2pjsip --apply      # guarda las filas originales (0600) y convierte en una transacción
  runuser -u asterisk -- /var/lib/asterisk/bin/retrieve_conf && asterisk -rx "core reload"
  ```

  Probado en la VM con una extensión `chan_sip` (`nat=force_rport,comedia`, `transport=udp`, `mailbox=N@device`): quedó como endpoint PJSIP y se registró por SIP con su secreto original (401 → 200). Las troncales no se convierten (otra estructura: registro y servidor): se recrean a mano. El archivo de respaldo contiene los secretos de las extensiones, bórrelo (`shred -u`) cuando ya no haga falta.
- **Ruido del log, ya corregido (`tlaniaPBX 2.12.0-20`):** `Context 'X' tries to include nonexistent context 'X-custom'` en cada recarga (decenas de miles de líneas al día). El generador de dialplan crea ahora un encabezado vacío para todo contexto incluido que nadie define; en la VM pasó de 8 a 20 avisos por recarga a 0.
- **Sigue sin probarse:** un respaldo real (otras versiones de módulos, grabaciones, buzones IMAP, `astdb` de otra versión de Asterisk).

### 3.3 Post-migración

1. Propietario de `/etc/amportal.conf`: debe pertenecer al usuario asterisk (`AMPASTERISKUSER`, por defecto `asterisk`). `tlaniapbx_engine` se niega a ejecutar `module_admin`, `retrieve_conf` y demás herramientas como ese usuario si el archivo pertenece a otro (p. ej. root tras copiarlo o restaurarlo a mano): `ERROR: will not run ... /etc/amportal.conf belongs to another user` (exit 126). Corregir con `chown asterisk:asterisk /etc/amportal.conf && chmod 660 /etc/amportal.conf` (o `tlaniapbx_engine chown` como root, que además fija `/etc/tlaniapbx.conf`).
2. `retrieve_conf` + reload.
3. Escenarios funcionales (niveles 4 y 5 de [TEST_PLAN.md](TEST_PLAN.md)) sobre el destino.
4. El servidor heredado se conserva como respaldo (rollback) hasta aprobar el piloto.

## 4. Limitaciones conocidas y documentadas

| Limitación | Referencia |
|---|---|
| La migración desde un Tlania en EL8 se probó con un respaldo sintético, no con uno real: hacer una restauración de prueba antes de migrar un servidor en producción. Las extensiones y troncales `chan_sip` hay que recrearlas como PJSIP (el restore lo avisa) | §3.2, [MODERNIZATION_STATUS.md](MODERNIZATION_STATUS.md) |
| `motif` y `digium_phones` vienen en el RPM pero no se instalan solos (sin `chan_motif`/`res_xmpp` en Asterisk 24; `res_digium_phone` es un binario cerrado aparte) | esta guía, sección de módulos |
| Restore hooks embebidos en tarballs: rechazados por defecto | [SECURITY_AUDIT.md](SECURITY_AUDIT.md) |
| Dialplan custom con APIs eliminadas: port manual (nunca silencioso) | §3.1 |

## 5. Matriz de criterios de aceptación

Véase la sección de criterios de aceptación de [MODERNIZATION_STATUS.md](MODERNIZATION_STATUS.md), que se mantiene actualizada.

## Módulos instalados por defecto y opcionales (2026-11-19)

El RPM incluye los 78 módulos de tlaniaPBX en `/usr/src/tlaniaPBX/`. `install_amp` instala y habilita **76**: los 60 de `$base_modules` más 16 que antes no se instalaban (`accountcodepreserve`, `asternicivr`, `customerdb`, `dahdiconfig`, `dictate`, `directory`, `dundicheck`, `fax`, `fw_langpacks`, `inventorydb`, `pbdirectory`, `phpagiconf`, `phpinfo`, `queuemetrics`, `restart`, `superfecta`).

- **Instalación nueva:** los 76 juntos.
- **Actualización:** los 16 se instalan una sola vez, la primera vez que corre un `install_amp` que los conoce (lote 1, guardado en `admin.pkg_modules_batch`). Si después un administrador borra uno con Module Admin, las siguientes actualizaciones no lo reinstalan.
- **Menú de Tlania:** el login de Tlania solo da acceso a las páginas de módulos con `<embedcategory>` en su `module.xml`; los 12 de estos que tienen página la declaran.
- `dahdiconfig` no escribe la configuración DAHDI mientras `DAHDIDISABLEWRITE` siga activo (valor por defecto), así que no pisa la del detector de hardware de Tlania.

Quedan en el RPM pero sin instalarse solos:

| Módulo | Motivo |
|---|---|
| `motif` | Google Voice/XMPP: Asterisk 24 ya no trae `chan_motif` ni `res_xmpp` |
| `digium_phones` | necesita `res_digium_phone` (DPMA), un binario cerrado de Sangoma que no viene en el RPM |

Para instalarlos a mano: copiar el directorio a `<AMPWEBROOT>/admin/modules/`, darle dueño `asterisk`, `restorecon -R` y `module_admin install <módulo>`.
