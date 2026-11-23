<p align="center">
  <img src="docs/images/tlania-logo.webp" alt="Logotipo oficial de Tlania: Tania junto al emblema de la T, la pirámide y la serpiente emplumada" width="360">
</p>

<h1 align="center">TlaniaPBX</h1>

<p align="center">
  <strong>El motor de la central telefónica de Tlania: administra Asterisk desde el navegador.</strong><br>
  Basado en <strong>Issabel 5</strong> · Debian 13 "trixie" · Asterisk 24 LTS · PHP 8.4 · Licencia GPL v3
</p>

<p align="center">
  <img src="docs/images/cenefa-greca-escalonada-01.webp" alt="" width="820">
</p>

## Presentación

**Tlania** es una distribución de código abierto para centrales telefónicas IP: instala en un
equipo x86-64 todo lo necesario para tener una PBX lista para usar (Asterisk, la interfaz web de
administración, correo de voz, colas, IVR, reportes de llamadas, firewall, correo y XMPP) y la
mantiene con paquetes `.deb` firmados desde su propio repositorio apt.

**TlaniaPBX** es el corazón de esa distribución: la interfaz gráfica `/admin` y el motor que
genera la configuración y el dialplan de Asterisk. Desde el navegador se dan de alta
extensiones, troncales, rutas, colas, IVR, grabaciones y horarios, sin editar archivos de texto.

<table align="center">
  <tr>
    <td align="center"><img src="docs/images/icons/pbx.png" width="64" alt=""><br><sub>PBX</sub></td>
    <td align="center"><img src="docs/images/icons/extensiones.png" width="64" alt=""><br><sub>Extensiones</sub></td>
    <td align="center"><img src="docs/images/icons/troncales.png" width="64" alt=""><br><sub>Troncales</sub></td>
    <td align="center"><img src="docs/images/icons/rutas-entrantes.png" width="64" alt=""><br><sub>Rutas</sub></td>
    <td align="center"><img src="docs/images/icons/colas.png" width="64" alt=""><br><sub>Colas</sub></td>
    <td align="center"><img src="docs/images/icons/ivr-menu.png" width="64" alt=""><br><sub>IVR</sub></td>
  </tr>
  <tr>
    <td align="center"><img src="docs/images/icons/buzon-de-voz.png" width="64" alt=""><br><sub>Buzón de voz</sub></td>
    <td align="center"><img src="docs/images/icons/grabaciones.png" width="64" alt=""><br><sub>Grabaciones</sub></td>
    <td align="center"><img src="docs/images/icons/conferencia.png" width="64" alt=""><br><sub>Conferencias</sub></td>
    <td align="center"><img src="docs/images/icons/correo-electronico.png" width="64" alt=""><br><sub>Correo</sub></td>
    <td align="center"><img src="docs/images/icons/reportes.png" width="64" alt=""><br><sub>Reportes</sub></td>
    <td align="center"><img src="docs/images/icons/firewall.png" width="64" alt=""><br><sub>Firewall</sub></td>
  </tr>
</table>

<p align="center">
  <img src="docs/images/friso-serpientes-y-piramide.webp" alt="" width="820">
</p>

### Basado en Issabel 5

Tlania nace de **Issabel 5**: TlaniaPBX es la continuación de la interfaz de administración de Issabel 5, que a
su vez deriva de FreePBX 2.x y del AMP original publicado en 2004 por Coalescent Systems Inc. Se conservan las
licencias y los avisos de copyright del software original (ver *Créditos y licencia*); los
nombres de la marca cambiaron a Tlania y el código se modernizó para una plataforma actual.

### Qué cambió respecto de Issabel 5

- **Plataforma actual:** Debian 13 "trixie" (amd64, cualquier CPU x86-64) con el PHP 8.4 y el
  MariaDB 11.8 de Debian, Apache 2.4 + PHP-FPM y Asterisk 24 LTS (`tlania-asterisk`).
- **Dialplan sin `app_macro` ni `chan_sip`:** las macros pasan a `Gosub` y PJSIP es el canal SIP.
- **Paquete Debian:** `tlaniapbx` se instala con `apt`; `install_amp` corre una vez por
  transacción de dpkg (o en el primer arranque) y nunca escribe como root sobre archivos que
  pueda controlar el usuario `asterisk`.
- **Seguridad:** sin secretos en la línea de comandos, permisos estrictos en `/etc/asterisk`,
  ayudantes privilegiados con entradas validadas.
- **Migración:** `tlania-export` / `tlania-import` llevan los datos de un Issabel 5 al sistema
  nuevo, con reversión.

### Componentes de Tlania

TlaniaPBX es uno de los repositorios del proyecto en
[github.com/tlaniapbx](https://github.com/tlaniapbx): el framework web (`tlania-framework`),
el arranque inicial (`tlania-firstboot`), los módulos (`tlania-pbx`, `tlania-reports`,
`tlania-security`, `tlania-email_admin`, `tlania-system`, …), Asterisk (`tlania-asterisk`) y la
distribución (`tlania-distro`: ISO, repositorio apt, instalador por red y documentación).

Versión de TlaniaPBX: 2.12.0 (paquete `tlaniapbx` 2.12.0.29).

<p align="center">
  <img src="docs/images/divisor-rombos-puntos.webp" alt="" width="820">
</p>

## Historia del código y ramas

- `debian13` contiene el trabajo actual para Debian 13.
- `main` contiene el código renombrado a Tlania sobre la línea anterior; `el10-final` es la
  etiqueta congelada de la línea AlmaLinux 10/RPM (las secciones siguientes que hablan del spec
  RPM describen esa historia).
- El código de origen es [IssabelFoundation/issabelPBX](https://github.com/IssabelFoundation/issabelPBX)
  (commit `0f77edaa`).

Cambios respecto del original
----

### Empaquetado e instalación

- **Spec RPM para EL10** (`tlaniaPBX.spec`, release 7):
  - quita `Requires(pre): asterisk` (Asterisk se compila desde las fuentes; ningún RPM lo
    provee) y `php-pear-DB`, que solo existe para el8;
  - pide `/usr/bin/mysql`, `(mariadb-server or mariadb-server-any)`, `php-pear`,
    `php-process`, `php-xml`, `psmisc`, `procps-ng`, `gettext`, `sudo` y `cronie`, sin
    dependencias de archivo en `/bin` (dnf no las resuelve con usrmerge);
  - `%post` detecta el servidor con `pgrep mariadbd|mysqld`, corrige la comprobación de `$?`
    de la contraseña root de `/etc/tlania.conf` y ya no ejecuta `pear install DB` por red.
- **`install_amp`:** acepta Asterisk 13 a 24 (antes fallaba con 21 o superior; menos de 13 se
  rechaza porque el dialplan usa `CDR_PROP` y PJSIP); corrige tres
  llamadas a `implode()` con los argumentos invertidos; `create_function` pasa a closure;
  `AMPSBIN` por defecto es `/usr/sbin`; oculta en la salida las contraseñas de la base de
  datos y el secreto de AMI. Se eliminan las referencias a `cdr_mysql`, que ya no existe en
  Asterisk.
- **`amportal`, `tlaniapbx_engine`, `start_asterisk`:** localizan la unidad de systemd con
  `systemctl cat asterisk.service`. Para detener Asterisk primero piden `core stop gracefully`
  y esperan `ASTSTOPTIMEOUT` (las llamadas activas terminan), después ejecutan
  `systemctl stop`, y avisan si no se detuvo. `safe_asterisk` solo se usa sin systemd, así que
  nunca se inicia un segundo Asterisk. Si la unidad tiene `Restart=always` u `on-success`,
  se detiene solo con `systemctl stop` (un `core stop` limpio la reiniciaría).
  `amportal` y `tlaniapbx_engine` cargan la configuración con `gen_amp_conf.php`, que exporta
  cada valor con `escapeshellarg()` en una sola línea, omite nombres que alteran el shell de
  root o de los intérpretes que lanza (`PATH`, `IFS`, `BASH_ENV`, `LD_*`, `PERL5OPT`, `PYTHONPATH`, etc.) y termina con una línea de cierre; la salida
  solo se evalúa si cada línea tiene la forma `export NOMBRE='...'` y está la línea de cierre.
  Cuando no se usa `gen_amp_conf.php` (no hay
  `tlaniapbx.conf`, `amportal.conf` no es escribible, `FORCE_AMPORTAL_CONF` o salida
  rechazada) y para leer `LANGUAGE`, ninguno de los dos scripts hace `source` ni `eval` de
  `/etc/amportal.conf` (lo puede modificar el usuario `asterisk`): `load_amportal_conf` lo lee
  como datos `NOMBRE=valor` (formato de `amportal_generate`, con `\ ` para los espacios; acepta
  también valores entre comillas simples o dobles, comentarios `#`/`;`, líneas vacías y CRLF)
  y asigna cada valor de forma literal, sin expandir `$()`, comillas invertidas ni variables.
  Omite los mismos nombres que `gen_amp_conf.php` y avisa por stderr, con el número de línea,
  de las líneas no válidas. A diferencia del `source` anterior, un valor no puede referirse a
  otra variable (`$ASTVARLIBDIR/...` queda literal); `amportal_generate` nunca lo escribe así.
- **Lo que ejecuta root:** `AMPBIN` (`/var/lib/asterisk/bin`), `AMPWEBROOT` e
  `/etc/tlaniapbx.conf` los puede modificar el usuario `asterisk`, así que root ya no ejecuta
  código de esas rutas. El RPM instala `tlaniapbx_engine` y `gen_amp_conf.php` como
  `root:root` (0755) en `/usr/libexec/tlaniapbx/`; `install_amp` instala las mismas copias si
  faltan o son distintas (instalaciones desde el árbol de fuentes). `amportal` solo ejecuta
  `/usr/libexec/tlaniapbx/tlaniapbx_engine` (si falta, termina con error, sin buscar en
  `AMPBIN`) y ejecuta `/usr/libexec/tlaniapbx/gen_amp_conf.php` como el usuario `asterisk`
  (`AMPASTERISKUSER`) con `runuser` (o `su -s /bin/sh` si no existe), porque incluye
  `tlaniapbx.conf` y `bootstrap.php`; su salida se valida como antes. `gen_amp_conf.php`
  acepta root o ese usuario. Las copias de `AMPBIN` se siguen instalando para los módulos y
  la documentación anterior, pero root no las usa y las actualizaciones de módulos ya no
  cambian lo que ejecuta root. En `tlaniapbx_engine`, `amportal admin` ejecuta
  `module_admin`, `tlaniapbx_setting`, `mysql` y el `php` de `unlock` como el usuario
  `asterisk` (se rechaza un usuario con uid 0); ya no mueve un `amportal` dejado en `AMPBIN`
  a `AMPSBIN`, `PIDOF` ya no sale de la configuración y los *hooks*
  `tlaniapbx_engine_hook_*` solo se cargan del directorio del motor: un *hook* que un módulo
  copia en `AMPBIN` (por ejemplo `dahdiconfig`) se anuncia pero no se carga; para usarlo hay
  que copiarlo como root a `/usr/libexec/tlaniapbx/`.
  Todo lo que se ejecuta como `asterisk` corre con `setsid -w` en una sesión propia, sin la
  terminal de root (no puede inyectar teclas en ella con `TIOCSTI`); sin `setsid` no se
  ejecuta nada. Ese usuario debe ser el dueño de `/etc/amportal.conf` y no tener gid 0; si no,
  `amportal` no ejecuta nada como él y usa los datos de `amportal.conf`.
- **Instalación (`install_amp`, `%post` del RPM):** `install_amp` corre como root, pero
  `module_admin` (`install`, `enable`, `checkdepends`), `tlaniapbx_setting`, `retrieve_conf`
  y la creación de los `#include` que faltan corren como el usuario de `--uid` (por defecto
  `asterisk`) con `setsid -w runuser`, con cada argumento sin pasar por el shell: cargan
  `bootstrap.php` y los `install.php` de los módulos desde `AMPWEBROOT`. También corren como
  ese usuario `apply_conf.sh` (reescribe `manager.conf` y carga `bootstrap.php`), la búsqueda
  de `#include` en `ASTETCDIR/*.conf`, `msgfmt` (los `.mo` de `AMPWEBROOT`), la copia de
  `voicemail.conf` y, en `--uninstall`, el borrado de las herramientas de `AMPBIN` y de
  `AMPWEBROOT/admin`.
  Las escrituras en directorios de `asterisk` (`AMPWEBROOT`, `AMPBIN`, `ASTETCDIR`,
  `ASTVARLIBDIR`, `ASTAGIDIR`, sonidos, música en espera, `ASTSPOOLDIR`) ya no las hace root:
  la copia de archivos (`recursive_copy`, también con `--make-links`), los directorios
  (`amp_mkdir`), `ASTETCDIR/version` (0444), `asterisk.conf` si falta, la contraseña de
  `manager.conf` (lectura y escritura) y el `manager.conf` de la migración desde 2.10 se
  hacen en un proceso PHP que corre como `asterisk` (lee el árbol de fuentes, que debe ser
  legible por ese usuario, como el de `/usr/src/tlaniaPBX` del RPM). Cada archivo se escribe
  en un temporal nuevo (`O_EXCL`) y se renombra sobre el destino: un enlace simbólico puesto
  ahí se reemplaza, no se sigue, y los archivos nuevos ya son de `asterisk`. Root solo escribe
  `amportal` en `AMPSBIN` si su ruta real es `/usr/sbin`, `/usr/local/sbin` o `/sbin` y
  ningún componente es de otro usuario ni tiene escritura de grupo u otros; los directorios
  que se escriben en las preguntas interactivas los crea root. Root entrega la propiedad de lo
  que dejaron instalaciones anteriores con `/usr/libexec/tlaniapbx/tlaniapbx_engine chown`
  (antes y después de instalar los módulos; ya no con `AMPSBIN/amportal`, cuya ruta sale de
  `amportal.conf`) y carga `tlaniapbx_conf.class.php` y `cronmanager.class.php` del árbol de
  fuentes (`/usr/src/tlaniaPBX`), no de `AMPWEBROOT`; las migraciones desde versiones
  anteriores a 2.12.0.0 también. Ya no da el directorio de módulos del árbol de fuentes a
  `asterisk` ni crea ahí un `_cache` 0777. `module_admin` ejecutado como root llama a
  `/usr/libexec/tlaniapbx/tlaniapbx_engine chown`, no a la copia de `AMPBIN`.
  Si falla un paso (`tlaniapbx_setting`, `module_admin install/enable` de la segunda
  vuelta, la copia de `voicemail.conf`, una operación de archivo o un cambio de usuario
  rechazado, código 126), se imprime `ERROR: ...`, la instalación sigue y al final se listan
  los errores y `install_amp` termina con código 1. En una instalación nueva,
  `tlaniapbx_setting` no se ejecuta antes de crear la tabla de ajustes (fallaba siempre con
  "Unknown Setting"); esos valores salen de `amportal.conf` y de los valores por defecto. La
  copia de `amp_conf` ya no crea `/htdocs` ni copia sonidos a `/sounds` (van a
  `ASTDATADIR/sounds`). `apply_conf.sh`, al correr como `asterisk`, no puede ejecutar
  `amportal chown` (avisa "you must be root"); la propiedad la arregla el paso
  "Setting permissions on files".
- **Actualizaciones (`rpm -U`, cada una ejecuta `install_amp`):** los archivos de
  configuración de `amp_conf/astetc` se tratan como `%config(noreplace)` de RPM. Si el archivo
  de `ASTETCDIR` difiere de la versión que instaló la actualización anterior (cambiado por
  firstboot, la interfaz o el administrador; por ejemplo `res_mysql.conf`, `cbmysql.conf` o
  `manager.conf`), se conserva y la versión nueva se escribe al lado como `<archivo>.ipbxnew`
  (uno solo, reemplazado en cada actualización); `install_amp` lista los archivos conservados.
  Un archivo sin cambios locales se actualiza; uno que falta se crea. Las sumas md5 de lo
  instalado quedan en `framework/upgrades/installed-config.md5` del árbol de fuentes; en la
  primera actualización sin ese registro se conserva todo archivo que difiera del nuevo. Los
  `*_additional.conf` (los regenera `retrieve_conf`) se siguen reemplazando, los
  `*_custom.conf` no se tocan nunca y `--force-overwrite` reemplaza todo (antes la copia lo
  ignoraba). Ya no se crean copias `.old_<fecha>` ni en `ASTETCDIR` ni en las copias de los
  módulos en `AMPWEBROOT/admin/modules` (las que dejaron versiones anteriores no se borran).
  El secreto de AMI (`AMPMGRPASS`) llega a `tlaniapbx_setting` por la entrada estándar
  (`tlaniapbx_setting AMPMGRPASS -`), no como argumento visible en `ps`.
- **Permisos (`amportal chown`, `start`, `restart`):** las rutas de `chown_asterisk` salen de
  la configuración (`ASTETCDIR`, `AMPWEBROOT`, `AMPBIN`...), que puede cambiar `asterisk`.
  Root solo cambia dueño o permisos si la ruta real (enlaces resueltos) es uno de estos
  directorios o está dentro: `/etc/asterisk`, `/var/lib/asterisk`, `/usr/share/asterisk`,
  `/var/spool/asterisk`, `/var/log/asterisk`, `/run/asterisk` (`/var/run/asterisk`), debajo de
  `/var/www` (no `/var/www` en sí), `/var/lib/php/session` y `/tmp/tlaniapbx_debug.log`; las
  demás se omiten con un aviso. Los nombres de usuario y grupo deben ser nombres o números.
  `chown -R` no sigue enlaces (`-P`), los `chown` de un solo archivo usan `-h`, los `chmod` de
  archivos sueltos (AGI, clave SSH, `MOHDIR`) y la limpieza de enlaces rotos (`find -L ...
  -delete`) corren como `asterisk`. Una instalación con rutas fuera de esa lista debe ajustar
  los permisos a mano.
- **`modules.conf`:** sin precarga de `chan_local` y con `format_mp3` opcional. No desactiva
  `chan_sip`: en Asterisk 21+ no existe, y en Asterisk 20 o anterior apagarlo dejaría sin
  servicio a los dispositivos SIP existentes al actualizar. Quien quiera desactivarlo lo hace
  en `modules_custom.conf`.
- **CDR y CEL en MariaDB por ODBC:** `install_amp` agrega a `/etc/odbc.ini` los DSN
  `asterisk` y `MySQL-asteriskcdrdb` (sin credenciales; `res_odbc` las pasa) sin tocar
  secciones existentes, con modo 0640, e incluye `cdr_adaptive_odbc.conf`. El spec requiere
  `unixODBC` y `mariadb-connector-odbc`.
- **Cron horario:** el RPM instala `/etc/cron.hourly/tlaniaPBX` (al actualizar desde el8,
  un `%pretrans` reemplaza el archivo viejo que escribía `retrieve_conf`), que ejecuta el planificador
  como `asterisk` con `runuser`.
- **PEAR DB 1.12.3 incluido** en `framework/amp_conf/htdocs/admin/libraries/pear/`: EL10, EPEL10
  y Remi no tienen `php-pear-DB`. Es la versión oficial del canal PEAR con un único parche
  (sin `ini_set('track_errors')`), documentado en su `LICENSE`.
- **`PEAR.php` 1.10.18 incluido:** el `php-pear` 1.10.14 de EL10 usa `get_class()` sin
  argumentos (obsoleto desde PHP 8.3) y cada error de PEAR DB generaba un aviso. El resto de
  PEAR (`Console_Getopt`, el instalador) sigue viniendo del paquete del sistema.
  `db_connect.php` pone `libraries/pear/` primero en el `include_path`.

### Dialplan: de Macro a Gosub

Asterisk 21 eliminó `app_macro`. El dialplan generado usa ahora una sola ruta de código con
Gosub, y se conservan los nombres de contexto `macro-*` para que los *splices* y *hooks* de
los módulos sigan funcionando.

- `ext_macro` genera `Gosub(macro-NOMBRE,s,1(args))`, lo que convierte de una vez las 261
  llamadas de 29 módulos. Los nombres combinados (`'user-logon,${EXTEN:2}'`) se separan en la
  primera coma.
- `generateConf()` recorre cada contexto `macro-*`:
  - agrega `Return()` al final de cada extensión que no termina en `Return`, `Hangup` o
    `Goto`;
  - agrega una extensión `h` que desapila el marco y salta a la `h` del llamador, porque con
    Gosub un cuelgue solo ejecuta la `h` del contexto actual (Macro ejecutaba también la del
    llamador).
- Las opciones `M()` de `Dial` pasan a `U()` (`U(macro-confirm)`, `U(macro-auto-blkvm)`, etc.).
- `MACRO_EXTEN`/`MACRO_CONTEXT` pasan a `${STACK_PEEK(1,e|c,1)}` y `__MACRO_RESULT` a
  `__GOSUB_RESULT`.
- El `extensions.conf` estático de `core` usa Gosub/Return en todas sus macros.
- `ext_queue` pasa la macro como `gosub` (el `Queue()` de Asterisk 24 no tiene argumento de
  macro).

Aplicaciones eliminadas y su reemplazo:

| Antes | Ahora |
|---|---|
| `Macro(...)` / `MacroExit()` | `Gosub(macro-...)` / `Return()` |
| `NoCDR()` | `Set(CDR_PROP(disable)=1)` |
| `SetMusicOnHold(...)` | `Set(CHANNEL(musicclass)=...)` |
| `SetCallerPres(...)` | `Set(CALLERID(pres)=...)` |
| `SIPAddHeader` / `SIP_HEADER` | `HASH(__SIPHEADERS,...)` + `PJSIP_HEADER` |
| `SIPPEER(...,useragent)` | `PJSIP_AOR` + `PJSIP_CONTACT` |
| `ChanIsAvail(...,j)` | `ChanIsAvail(...,s)` + `AVAILORIGCHAN` |

### Retiro de chan_sip

PJSIP es la única tecnología SIP en Asterisk 21 o superior.

- `core_chan_sip_available()` devuelve falso en Asterisk 21 o superior, o cuando el manager
  informa que `chan_sip` no está cargado.
- Sin `chan_sip`, `sip_general_additional`, `sip_additional`, `sip_registrations` y
  `sip_notify_additional` se generan como archivos vacíos con un comentario.
- Las cabeceras SIP pasan por el hash `__SIPHEADERS`, que el manejador previo al marcado
  `func-apply-sipheaders` aplica con `PJSIP_HEADER`. Las troncales PJSIP ahora reciben las
  cabeceras guardadas (antes no las recibían).
- Interfaz: no se pueden crear dispositivos SIP/WebRTC ni troncales SIP. Los dispositivos y
  troncales SIP existentes siguen editables, marcados como "Unsupported". Ningún registro
  guardado se borra ni se migra.
- La página `sipsettings` muestra un aviso con enlace a PJSIP Settings; su hook se conserva
  porque también escribe el rango de puertos de `rtp.conf` y las variables globales que usa
  PJSIP.

### PHP 8.5

- `php -d error_reporting=-1 -l` sobre 682 archivos PHP: 0 mensajes en 680; los otros dos están
  en `build/5.0/files/rqlite.php` (ya retirado), que ningún paquete instalaba.
- PHPCompatibility 8.3-8.4: 0 errores reales en el código instalado (los restantes están en
  `rqlite.php` o son falsos positivos).
- Correcciones típicas: `case X;`, comillas invertidas → `shell_exec()` con
  `escapeshellarg`, interpolación `${var}`, conversiones de tipo, `E_STRICT`, `each()`,
  `strftime()`, `utf8_encode/decode`, modificador `/e`, `mysql_*` → mysqli, constructores
  estilo PHP4 → `__construct`, propiedades dinámicas declaradas, llamadas sin efecto a
  `curl_close`/`xml_parser_free`.
- Código incluido sin uso eliminado en lugar de corregido:
  - polyfills `php-upgrade` (33 archivos, se conserva solo `ext/gettext.php`);
  - `superfecta/includes/oauth-php/` y las copias de Services_JSON (95 archivos, donde estaban
    los 5 errores de sintaxis en PHP 8.5);
  - los backends BSD/Darwin de phpsysinfo en `dashboard`;
  - `core/agi-bin/sql.php` (`mysql_*`, sin usos).

### Módulos

- **superfecta:** Net_Growl pasa de mcrypt a openssl; `TAB_Reloaded` usa mysqli.
- **digium_phones:** constructores `__construct` (ahora sí se llama a `load()`); redirección a
  buzón con Gosub; `X-Digium-Call-Feature` se lee con `PJSIP_HEADER` solo para llamadas PJSIP.
- **dahdiconfig:** el constructor vuelve a ejecutarse, como en PHP 7, y escribe
  modprobe/system.conf salvo que `DAHDIDISABLEWRITE` esté definido.
- **dashboard:** cuenta endpoints y registros PJSIP; `sip show` solo si `chan_sip` está cargado.
- **restart:** detecta el teléfono por el *user agent* de PJSIP y envía el NOTIFY con la acción
  AMI `PJSIPNotify`.
- **trunkbalance:** helper `AGIDB` portado a mysqli; el filtro de CDR reconoce `PJSIP/<troncal>-`.
- **fax:** `fax2mail.php` sin `each()`; `continue 2` dentro de `switch`.
- **cidlookup, dynroute:** las fuentes MySQL usan el AGI `tlaniapbx-mysql-lookup.php` en lugar de
  `MYSQL()` (ver *Limitaciones conocidas*).
- **paging, parking, bosssecretary, accountcodepreserve, conferences:** variables y cabeceras
  adaptadas a Gosub y PJSIP (ver la tabla anterior).

### Inicio de sesión en `/admin`

Para un usuario sin sesión el menú de módulos está vacío y en PHP 8 `uksort(null)` lanzaba un
`TypeError`: `/admin/config.php` respondía HTTP 500 en lugar del formulario de acceso. Ahora
responde 200 sin mensajes de PHP.

Compilar e instalar
----

**Paquete Debian 13** (`tlaniapbx`, `debian/`, formato `3.0 (native)`). Construir en un
contenedor `debian:13` (o en `tlania/deb-build:13`) desde la raíz del repositorio:

```bash
apt-get build-dep ./          # solo debhelper
dpkg-buildpackage -us -uc -b  # ../tlaniapbx_<versión>_all.deb
lintian --info ../tlaniapbx_*_amd64.changes
```

**Instalar** con `apt` junto a sus dependencias de Tlania (`tlania-config-helpers`,
`tlania-framework`, `tlania-asterisk`, `tlania-asterisk-odbc`):

```bash
apt-get install ./tlaniapbx_*_all.deb
```

El paquete instala el árbol fuente en `/usr/src/tlaniaPBX` y los ayudantes propiedad de root en
`/usr/libexec/tlaniapbx` (`tlaniapbx_engine`, `gen_amp_conf.php`, `sip2pjsip`,
`post-install-amp`, `run-install-amp`, el hook de dahdiconfig y `dahdi-service`, el
`DAHDIEXEC` por defecto). `install_amp` corre una sola vez por ejecución de dpkg, cuando ya están
configurados todos los paquetes de esa ejecución: `postinst configure` solo activa el
activador propio `tlaniapbx-install-amp` y `postinst triggered` ejecuta
`/usr/libexec/tlaniapbx/run-install-amp` (el antiguo `%posttrans` del RPM). Con Asterisk y MariaDB
en marcha ejecuta `install_amp`, `sip2pjsip --upgrade` y los hooks de
`/usr/share/tlania/post-install-amp.d`; si alguno está detenido (imagen, instalador) deja la
marca `/installamp` y `tlania-firstboot` ejecuta `install_amp` en el primer arranque. A mano:

```bash
cd /usr/src/tlaniaPBX/framework
./install_amp --dbuser=root --installdb --scripted
```

Archivos de configuración del paquete: `/etc/logrotate.d/tlaniapbx` y
`/etc/cron.hourly/tlaniaPBX` (planificador horario; `run-parts` acepta el nombre).

**Quitar y purgar:** `apt-get remove tlaniapbx` conserva las bases `asterisk` y
`asteriskcdrdb`, `/etc/asterisk` y todo lo que generó `install_amp`; el cron horario queda
inactivo. `apt-get purge tlaniapbx` borra además la marca `/installamp`, los archivos de
configuración del paquete y el código que desplegó `install_amp` (árbol web
`/var/www/html/admin`, `/var/lib/asterisk/bin`, `/usr/sbin/amportal`), y conserva las bases de
datos, sus credenciales (`/etc/tlaniapbx.conf`, `/etc/amportal.conf`), `/etc/asterisk`,
grabaciones, buzones y sonidos: una reinstalación vuelve a encontrar los datos. Para borrar las
bases, hacerlo a mano con `mariadb`.

**Pruebas del paquete:** `tests/deb_package_test.sh` y `tests/install_amp_posttrans_test.sh`
leen el `.deb` construido (`TLANIA_DEB_DIR`); la CI (`.github/workflows/deb13.yml`) los
construye y ejecuta las pruebas en `debian:13`. El ciclo completo (instalación con los servicios
detenidos, primer arranque, actualización con datos sembrados, remove, purge y reinstalación)
está en `tests/upgrade/deb_upgrade_test.sh` (ver `tests/upgrade/README.md`).

Crea las bases `asterisk` y `asteriskcdrdb`, el usuario `admin` de `ampusers` y habilita los
módulos. Reemplaza los archivos de `/etc/asterisk/*.conf`: la configuración local debe ir en
los archivos `*_custom.conf`.

**Entorno de pruebas con contenedores:** el espacio de trabajo del proyecto (fuera de este
repositorio) tiene una pila de imágenes en capas: `tlania/base:alma10` →
`tlania/pbx` (Asterisk) → `tlania/framework:alma10` → `tlania/tlaniapbx:alma10`. Esta
última compila el RPM desde este repositorio, lo instala con `dnf` y ejecuta `install_amp` en
el primer arranque. Los puertos se publican solo en `127.0.0.1`. Si Docker necesita sudo:

```bash
make -C docker tlaniapbx DOCKER="sudo docker"
make -C docker up smoke PBX_IMAGE=tlania/tlaniapbx:alma10 DOCKER="sudo docker"
```

Estado de la verificación
----

- **Estática** (PHP 8.5.12): `php -l` con `E_ALL` y PHPCompatibility, con los resultados de la
  sección PHP 8.5.
- **Instalación** (contenedor de prueba, Asterisk 24.0.0, MariaDB 11.8): `rpmbuild` de
  2.12.0-7, `dnf install` sin `--nodeps`, `install_amp` completo (bases `asterisk` y
  `asteriskcdrdb`, usuario `admin`, 57 módulos) y reinstalación sobre una instalación
  existente; `amportal restart/stop/start` mantiene un solo Asterisk bajo systemd.
- **Dialplan** (Asterisk 24.0.0): llamadas `Local` originadas confirman los argumentos
  combinados, `STACK_PEEK`, los `Return` automáticos, `CDR_PROP`, `musicclass` y el
  desapilado de `h` a dos niveles de Gosub, con 0 errores de aplicación inexistente.
- **chan_sip:** el gate se probó con 24.0.0, 21.0.0 y 20.10.0 (con y sin `chan_sip` cargado).

### Pruebas automáticas

`framework/tests/` (no se instala en la interfaz web):

```bash
php framework/tests/dialplan_engine_test.php   # Macro a Gosub, Return, h, ext_execif, ext_queue
php framework/tests/db_connect_test.php        # DSN y ocultamiento de contraseñas
bash framework/tests/install_config_noreplace_test.sh  # .conf conservados en actualizaciones (.ipbxnew), AMPMGRPASS por stdin
php framework/tests/voicemail_vmops_test.php   # opciones de buzón por defecto
```

### Resultados de la verificación integral (T9)

Prueba en vivo sobre imágenes reconstruidas desde cero (AlmaLinux 10.2, PHP 8.5.12, MariaDB
11.8.8, httpd 2.4.63, Asterisk 24.0.0, unixODBC 2.3.12, mariadb-connector-odbc 3.2.4):

| Comprobación | Resultado |
|---|---|
| Build de las 5 capas y `dnf install` de `tlaniaPBX-2.12.0-7` sin `--nodeps` | OK, 0 errores de permisos |
| Smoke `tlania/framework:alma10` / `tlania/tlaniapbx:alma10` | 19/19 y 27/27 |
| `retrieve_conf`, `dialplan reload`, `module reload` | rc 0; sin aplicaciones ni funciones inexistentes |
| Dialplan generado | 0 `Macro(`, `MacroExit`, `NoCDR`, `SetMusicOnHold`, `SIPPEER`, `SIPAddHeader`, `M()`; el 888 usa `ChanSpy(DAHDI,B)` |
| Llamada SIPp 1001 → 1002 sin respuesta | `macro-exten-vm` → `macro-dial-one` → `VoiceMail(1002@default)` y desapilado de `h` sin errores |
| Llamada SIPp a un DID (ruta de entrada creada desde la interfaz) | `from-pstn` → `from-did-direct` → `PJSIP/1001` atendida |
| CDR/CEL | se registran en `asteriskcdrdb` por ODBC |
| Recorrido de la interfaz con `E_ALL` (109 URL: menús y formularios de alta/edición) | 109/109 HTTP 200; el único aviso que quedaba (`pjsipsettings`) se corrigió después |
| "Added to globals" de `retrieve_conf` | `AMPDBPASS` y `AMPMGRPASS` ya no se exportan como variables globales del dialplan; los AGI que los necesitan los leen de `/etc/amportal.conf` |

Revisión nativa de Gentle AI, commit por commit: los candidatos de riesgo alto y los de
seguridad quedaron aprobados. Encontró 3 problemas críticos, ya corregidos:
- paging perdía la búsqueda del *user-agent* de los teléfonos chan_sip;
- un `Return()` vacío borraba `GOSUB_RETVAL` y rompía la detección del bloqueo de buzón en
  grupos de timbrado y sígueme;
- el `noload` de chan_sip.

Los dos commits que solo agregan código de terceros (PEAR DB y la eliminación de librerías sin
uso) superan el tamaño máximo que admite la revisión y se verificaron byte a byte contra los
paquetes oficiales.

Además, un verificador independiente revisó el rango completo (instalador, credenciales, SQL,
dialplan). Encontró un único problema introducido (el `noload => chan_sip.so` descrito arriba),
ya corregido. En PHPCompatibility solo quedan el controlador `rqlite` (no empaquetado), un
falso positivo y 2 avisos inofensivos en el `PEAR.php` oficial incluido sin cambios.

Limitaciones conocidas y pendientes
----

**Fuentes MySQL de cidlookup y dynroute:** `MYSQL()` (`app_mysql`) ya no existe desde
Asterisk 21. El dialplan llama ahora a `AGI(tlaniapbx-mysql-lookup.php,<módulo>,<id>,<variable>)`:
el script PHP lee la fuente por su id en la base `asterisk` (credenciales de `/etc/amportal.conf`),
se conecta con mysqli al host, usuario, contraseña y base que ya guarda la fuente, sustituye
`[NUMBER]` (y en dynroute `[INPUT]`, `[DID]`, `[NOMBRE]`) y cualquier `${...}` por el valor del canal
escapado para SQL, y guarda la primera columna en `CALLERID(name)`, `CDR(userfield)` o `dynroute`
(`fetchid` = 1 si hubo fila). La configuración no cambia, no hace falta `odbc.ini` y la
contraseña ya no aparece en el dialplan ni en el log. Ante cualquier error deja `fetchid` = 0,
escribe una línea en el log y la llamada sigue. El escape protege valores entre comillas
(`'[NUMBER]'`); un marcador sin comillas en la consulta sigue siendo responsabilidad del
administrador. Las clases `ext_mysql_*` de `extensions.class.php` se conservan, pero no
funcionan sin `app_mysql`.

**PJSIP en el puerto estándar:** sin `chan_sip` (Asterisk 21 o posterior, o el módulo no
cargado) el transporte PJSIP UDP usa por defecto el puerto 5060; con `chan_sip` sigue en 5066,
porque `chan_sip` ocupa el 5060. El valor por defecto sale de `core_pjsip_default_bindport()`
y solo se aplica cuando no hay un puerto guardado: las instalaciones existentes conservan el
suyo (se cambia en *Settings → Asterisk PJSIP Settings*).

**Seguridad (corregido en este fork):**

- Contraseñas fijas del original en `res_mysql.conf` y `cbmysql.conf`: quedaron en blanco.
- Contraseñas a la vista: `install_amp`, `apply_conf.sh`, `tlaniapbx_setting`, `retrieve_conf`,
  `bootstrap.php` y los mensajes de error de conexión a AMI de core y de los módulos ya no
  las muestran ni las escriben en el log.
- Inyección SQL en `callback` y en todo el reporte de `cdr`: filtros con *placeholders*,
  operadores, orden y `limit` validados contra listas fijas. Además se cerró un XSS en `cdr`.
- Inyección de comandos:
  - `ipbx_ami_update()` armaba un `sed` con la contraseña de AMI; ahora reescribe
    `manager.conf` en PHP.
  - `install_amp` pasaba la contraseña sin comillas a `tlaniapbx_setting`.
  - `apply_conf.sh` hacía `source` de `amportal.conf`; ahora lo lee como datos.
  - `enumlookup.agi` usaba comillas invertidas con un número sin escapar.
- Contraseñas con caracteres especiales (`/ & \ | @ : ? # %`, espacios, comillas) funcionan en
  `apply_conf.sh` y en las conexiones a la base (DSN en forma de array).

**Seguridad (pendiente):**

- Asterisk trata `;` como comienzo de comentario, así que una contraseña de AMI con `;` queda
  cortada; conviene rechazarla.
- El reporte de `cdr` acepta un patrón de Asterisk que se convierte en una expresión regular de
  MariaDB; un patrón muy costoso puede cargar la base.

**Otros:**

- El controlador `rqlite` (solo para `AMPDBENGINE=rqlite`) se retiró con el árbol `build/`: no
  estaba portado a PHP 8 y ningún paquete lo instalaba.
- Sin inicio de sesión único desde la interfaz de Tlania hacia `/admin` hasta que se porte el
  repositorio del módulo `pbx`.
- `tlania-framework` instala `/etc/yum.repos.d/Issabel5.repo`, que habilita en EL10 un
  repositorio con paquetes el8; se corrige en el repositorio `framework`.
- Con systemd, `amportal stop/restart` detiene Asterisk con `systemctl stop`, que corta las
  llamadas activas en lugar de esperar a que terminen.
- Los dispositivos y troncales `chan_sip` guardados siguen generando `SIP/` en *hints* y
  cadenas de marcado (sin efecto en Asterisk 24 más allá de "canal no disponible").

Componentes y créditos
----

TlaniaPBX usa, entre otros: [Asterisk], [Pear DB], [Pear Console::Getopt], [jQuery],
[CDR (Call Detail Records) Application] (de Arezqui Belaid, GPL; depende de JPGraph, QPL),
[CssMin] (MIT), los helpers/librerías de [Codeigniter] y el [Silk Icon Set] (Mark James,
Creative Commons Attribution 2.5).

La música en espera incluida se distribuye bajo Creative Commons Attribution-ShareAlike 3.0
(<http://creativecommons.org/licenses/by-sa/3.0/>) con permiso explícito de sus autores:
[macroform-cold_day], [macroform-robot_dity] y [macroform-the_simplicity] (Paul Shuler,
Macroform), [manolo_camp-morning_coffee] (Manolo Camp) y [reno_project-system] (Reno Project).

  [asterisk]: http://www.asterisk.org
  [jQuery]: http://jquery.com
  [CDR (Call Detail Records) Application]: http://www.asterisk-stats.org
  [Silk Icon Set]: http://www.famfamfam.com/lab/icons/silk/
  [CssMin]: http://opensource.org/licenses/mit-license.php
  [Codeigniter]: http://codeigniter.com/user_guide/license.html
  [macroform-cold_day]: http://macroform.bandcamp.com/
  [macroform-robot_dity]: http://macroform.bandcamp.com/
  [macroform-the_simplicity]: http://macroform.bandcamp.com/
  [manolo_camp-morning_coffee]: http://ccmixter.org/people/ManoloCamp
  [reno_project-system]: http://www.jamendo.com/en/album/23661
  [pear db]: http://pear.php.net/package/DB
  [pear console::getopt]: http://pear.php.net/package/Console_Getopt

Licencia
----

GNU GPL v3.0 (ver `LICENSE` y <http://www.gnu.org/licenses/gpl.html>). Cada módulo puede
incluir sus propios archivos de licencia. PEAR DB incluido se distribuye bajo la PHP License
3.01 y `PEAR.php` bajo la licencia BSD (New BSD License).

Aviso sobre terceros
----

Todos los nombres de productos y empresas son marcas comerciales™ o marcas registradas® de sus
respectivos titulares; su uso no implica afiliación ni respaldo. ASTERISK y DAHDI son marcas
registradas de Digium, Inc. FREEPBX es una marca registrada de Sangoma Technologies.

Créditos y licencia
----

Tlania está basada en [Issabel 5](https://www.issabel.org/) y es software de código abierto. Las siluetas de los iconos de `docs/images/icons/` derivan de [Font Awesome Free](https://fontawesome.com/license/free) (Fonticons, Inc., [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/)), adaptadas a los emblemas de Tlania (ver `docs/images/icons/ATTRIBUTION.md`). Este repositorio conserva las licencias y los avisos de copyright del software original (ver el archivo `LICENSE`, la etiqueta `License` del paquete y las cabeceras de cada archivo).

La modernización de esta versión (Debian 13, PHP 8.4, Asterisk 24 y MariaDB 11.8; antes AlmaLinux 10) fue realizada por **Evert Daniel Romero Garrido** ([taniapbx@gmail.com](mailto:taniapbx@gmail.com)).
