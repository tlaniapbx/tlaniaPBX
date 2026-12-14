# MIGRATION_GUIDE — actualización y migración

Procedimientos para actualizar una instalación de tlaniaPBX y para migrar desde una instalación heredada (FreePBX 2.x, o un servidor basado en Issabel o en Tlania sobre EL8). Para instalar Tlania desde cero, use el manual de [tlania-docs](https://github.com/tlaniapbx/tlania-docs).

## 1. Actualización sobre instalación existente

Cómo se comporta `install_amp` al actualizar:

- `install_amp` **conserva** las configs locales modificadas (semántica `.ipbxnew`: el archivo local se mantiene y el nuevo llega como `.ipbxnew`).
- Root **no escribe** en rutas controladas por asterisk (lo vigila `framework/tests/install_privilege_test.sh`).
- Desinstalación de módulos: `module_uninstall()` invalida la lista cacheada, de modo que `retrieve_conf` ya no falla por un módulo desinstalado.

Antes de actualizar un servidor en producción, haga un respaldo completo (bases asterisk/asteriskcdrdb/call_center, SQLite, configuraciones personalizadas y grabaciones).

## 2. Migración desde instalaciones legacy (Tlania/FreePBX 2.x)

### 2.1 Pre-migración (escáner obligatorio)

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

### 2.2 Backup en el origen / restore en el destino

- `backup` module → tarball con DBs + configs + grabaciones.
- Restore en el destino con los **guards nuevos**: los hooks embebidos en el tarball **se rechazan por defecto** (ejecución remota de código mediante un respaldo manipulado); opt-in explícito con `--allow-restore-hooks` solo si el origen del tarball es confiable.
- La migración de dispositivos `sip` → PJSIP se hace con la conversión del framework (`extensions_batch` con tecnología `sip` → `pjsip`).

#### Qué avisa y qué convierte la restauración

- `backupengine` avisa con líneas `WARN:` cuántos dispositivos y troncales usan `tech=sip` y cada línea de `*_custom.conf` con una API retirada (`Macro()` no existe en Asterisk 24). Se avisa, no se reescribe.
- **Dispositivos `chan_sip` → PJSIP:** `sip2pjsip` los convierte con las mismas palabras clave que guarda el formulario de la GUI. En una actualización del paquete se ejecuta solo tras un `install_amp` correcto (`sip2pjsip --upgrade`, como asterisk): deja el plan en `/var/log/asterisk/sip2pjsip-<AAAAMMDD>.log`, convierte únicamente si hay dispositivos convertibles, ejecuta `retrieve_conf` y `core reload`, y deja en el dashboard un aviso (`core/SIP2PJSIP`) con los ids omitidos, las troncales `sip` o el fallo; una segunda ejecución no hace nada. Si `install_amp` se difiere al primer arranque, o tras un restore con `backupengine`, la conversión es manual:

  ```bash
  runuser -u asterisk -- /usr/libexec/tlaniapbx/sip2pjsip              # solo muestra el plan, no cambia nada
  runuser -u asterisk -- /usr/libexec/tlaniapbx/sip2pjsip --apply      # guarda las filas originales (0600) y convierte en una transacción
  runuser -u asterisk -- /var/lib/asterisk/bin/retrieve_conf && asterisk -rx "core reload"
  ```

  Las troncales no se convierten (otra estructura: registro y servidor): se recrean a mano. El archivo de respaldo contiene los secretos de las extensiones; bórrelo (`shred -u`) cuando ya no haga falta.
- Haga una restauración de prueba antes de migrar un servidor en producción: un respaldo real puede traer otras versiones de módulos, buzones IMAP o un `astdb` de otra versión de Asterisk.

### 2.3 Post-migración

1. Propietario de `/etc/amportal.conf`: debe pertenecer al usuario asterisk (`AMPASTERISKUSER`, por defecto `asterisk`). `tlaniapbx_engine` se niega a ejecutar `module_admin`, `retrieve_conf` y demás herramientas como ese usuario si el archivo pertenece a otro (p. ej. root tras copiarlo o restaurarlo a mano): `ERROR: will not run ... /etc/amportal.conf belongs to another user` (exit 126). Corregir con `chown asterisk:asterisk /etc/amportal.conf && chmod 660 /etc/amportal.conf` (o `tlaniapbx_engine chown` como root, que además fija `/etc/tlaniapbx.conf`).
2. `retrieve_conf` + reload.
3. Pruebe en el destino las llamadas internas, entrantes y salientes, el buzón de voz y las grabaciones.
4. El servidor heredado se conserva como respaldo (rollback) hasta aprobar el piloto.

## 3. Limitaciones conocidas y documentadas

| Limitación | Referencia |
|---|---|
| Las troncales `chan_sip` hay que recrearlas como PJSIP (el restore lo avisa); haga una restauración de prueba antes de migrar un servidor en producción | §2.2 |
| `motif` no se instala solo (Asterisk 24 no trae `chan_motif` ni `res_xmpp`); `digium_phones` necesita `res_digium_phone`, un binario cerrado aparte | sección de módulos |
| Restore hooks embebidos en tarballs: rechazados por defecto | [SECURITY_AUDIT.md](SECURITY_AUDIT.md) |
| Dialplan custom con APIs eliminadas: port manual (nunca silencioso) | §2.1 |

## Módulos instalados por defecto y opcionales

El paquete instala los módulos de tlaniaPBX en `/usr/src/tlaniaPBX/`. `install_amp` instala y habilita **76**: los 60 de `$base_modules` más 16 que antes no se instalaban (`accountcodepreserve`, `asternicivr`, `customerdb`, `dahdiconfig`, `dictate`, `directory`, `dundicheck`, `fax`, `fw_langpacks`, `inventorydb`, `pbdirectory`, `phpagiconf`, `phpinfo`, `queuemetrics`, `restart`, `superfecta`).

- **Instalación nueva:** los 76 juntos.
- **Actualización:** los 16 se instalan una sola vez, la primera vez que corre un `install_amp` que los conoce (queda registrado en `admin.pkg_modules_batch`). Si después un administrador borra uno con Module Admin, las siguientes actualizaciones no lo reinstalan.
- **Menú de Tlania:** el login de Tlania solo da acceso a las páginas de módulos con `<embedcategory>` en su `module.xml`; los 12 de estos que tienen página la declaran.
- `dahdiconfig` no escribe la configuración DAHDI mientras `DAHDIDISABLEWRITE` siga activo (valor por defecto), así que no pisa la del detector de hardware de Tlania.

No se instalan solos:

| Módulo | Motivo |
|---|---|
| `motif` | Google Voice/XMPP: Asterisk 24 ya no trae `chan_motif` ni `res_xmpp` |
| `digium_phones` | se empaqueta aparte (`tlaniapbx-module-digium-phones`) y necesita `res_digium_phone` (DPMA), un binario cerrado de Sangoma que Tlania no incluye |

Para instalar `motif` a mano: copiar el directorio a `<AMPWEBROOT>/admin/modules/`, darle dueño `asterisk` y ejecutar `module_admin install motif`.
