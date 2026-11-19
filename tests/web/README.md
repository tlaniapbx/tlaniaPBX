# Prueba CRUD web de la GUI de IssabelPBX

`crud_test.sh` maneja la GUI de administración real (`/admin/config.php`) por
HTTPS con `curl` contra el stack docker por defecto (`issabel-dev`, contenedor
`issabel-dev-pbx-1`, imagen `issabel/issabelpbx:alma10`) y comprueba alta,
lectura, edición y baja con persistencia y regeneración de la configuración de
Asterisk.

## Uso

```sh
# con el stack levantado: make -C docker up DOCKER="sudo docker" PBX_IMAGE=issabel/issabelpbx:alma10
DOCKER="sudo docker" issabelPBX/tests/web/crud_test.sh
```

Termina con `RESUMEN: PASS=n FAIL=m`; sale con 0 si todo pasa, 1 si algo falla
y 2 si aborta antes de tocar datos. Tarda alrededor de un minuto.

| Variable | Por defecto | Uso |
| --- | --- | --- |
| `PBX_CONTAINER` | `issabel-dev-pbx-1` | contenedor a probar |
| `PBX_URL` | `https://127.0.0.1:18443` | URL base de la GUI |
| `ISSABEL_ADMIN_USER` / `ISSABEL_ADMIN_PW` | `admin` / clave de desarrollo de `docker/README.md` | login de issabelPBX |
| `WEB_TEST_TMP` | `mktemp -d` (se borra al terminar) | cookies y HTML de cada paso; si se indica, se conserva |
| `ISSABEL_SSO` | `0` | `1`: inicia sesión por el login de Issabel (`index.php`, `input_user`/`input_pass`) en vez del de issabelPBX; sin sesión `config.php` muestra la vista *noaccess* |

## Qué comprueba

| Paso | Comprobación |
| --- | --- |
| 0 | sin sesión `config.php?display=extensions` muestra el login; un POST sin sesión no escribe; clave errónea rechazada; login correcto; POST con sesión y `Referer` ajeno rechazado |
| 1 | extensión PJSIP 7701: `users`/`devices`/`sip`, `'7701'` en `from-internal`, `pjsip show endpoint`; edición de nombre y `max_contacts` (BD, `pjsip show aor`, astdb `AMPUSER/7701/cidname`) |
| 2 | grupo de timbrado 7790 con miembro 7701: fila en `ringgroups`, `ext-group` con `RingGroupMethod` y `Gosub(macro-dial,...)`; edición a `hunt`/25 s |
| 3 | destino misc `WebCRUD MD 7701`: fila en `miscdests`, `ext-miscdests` con `Goto(from-internal,7701,1)`; edición del número marcado |
| D | bajas por el botón Delete (`action=delete`) en orden de dependencias; nada queda en BD, dialplan, PJSIP ni astdb tras Apply Config |
| L | ninguna línea nueva de error/warning PHP en `/var/log/php-fpm/*.log`, `/var/log/httpd/*error_log` ni `[PHP]`/`[ERROR]`/`[WARNING]`/`[FATAL]`/`[CRITICAL]` en `/var/log/asterisk/issabelpbx.log` |

"Apply Config" es el mismo POST `handler=reload` que hace `ipbx_reload()` en
`assets/js/pbxlib.js`; la prueba exige `"status":true` en la respuesta.

## Cómo envía los formularios

- `formpost.py` (solo biblioteca estándar de Python 3) serializa el formulario
  renderizado como lo haría el navegador: campos ocultos, opciones seleccionadas,
  casillas marcadas, sin controles deshabilitados. La prueba solo sobrescribe
  los campos que cambia, así los nombres de campo salen siempre de la página.
- La GUI **no usa token CSRF**: la defensa es `CHECKREFERER` (`config.php`
  muestra `badrefer` si el `Referer` no coincide con el servidor). La prueba
  envía como `Referer` la página del formulario, igual que el navegador.
- La baja reproduce `confirm_delete()`: el mismo formulario con `action=delete`.

## Datos y credenciales

- Usa solo la extensión 7701, el grupo 7790 y destinos misc con descripción
  `WebCRUD MD…`; todo lo que crea lleva el prefijo `WebCRUD`. Si esos IDs están
  ocupados por datos sin esa marca, aborta sin tocar nada. Si quedan restos
  propios de una corrida interrumpida, los borra antes de empezar.
- La limpieza corre también por `trap` (fallo, Ctrl-C, `SIGTERM`): primero por
  la GUI y, si no basta, por SQL/astdb solo sobre filas con la marca; después
  aplica la configuración.
- La clave root de MariaDB se lee y se usa dentro del contenedor
  (`/etc/issabel.conf`, `mysqlrootpwd`). La clave web se pasa a `curl` por
  stdin, nunca en el argv del host.
- El intento con clave errónea deja una línea `[SECURITY] Invalid Login` en
  `issabelpbx.log`; es esperada y no cuenta como error.

# Recorrido de páginas de todos los módulos

`module_pages_test.sh` abre, con la sesión de `admin`, cada página de cada
módulo habilitado de IssabelPBX y falla si alguna no se ve bien. Solo hace
`GET`: no crea, modifica ni borra datos.

## Uso

```sh
DOCKER="sudo docker" issabelPBX/tests/web/module_pages_test.sh
# solo algunos módulos:
MODULES="core queues" DOCKER="sudo docker" issabelPBX/tests/web/module_pages_test.sh
```

Termina con `RESUMEN: PASS=n FAIL=m` y la lista de fallos; sale con 0 si todo
pasa, 1 si algo falla y 2 si aborta (contenedor caído, login imposible).
Con la instalación limpia del stack `issabel-dev` (60 módulos) visita unas 160
páginas en alrededor de un minuto; con datos visita también sus vistas de
edición. `VERBOSE=1` imprime cada `PASS`.

| Variable | Por defecto | Uso |
| --- | --- | --- |
| `PBX_CONTAINER`, `PBX_URL`, `ISSABEL_ADMIN_USER`, `ISSABEL_ADMIN_PW` | como `crud_test.sh` | contenedor, URL y login |
| `MODULES` | los de `modules.enabled=1` | lista de módulos a recorrer |
| `MAX_SUBPAGES` | `8` | enlaces extra visitados por página |
| `WEB_TEST_TMP` | `mktemp -d` (se borra) | cookies y el HTML de cada página (`pN.html`, en el orden de la salida) |

## Qué páginas visita

- Los módulos salen de MariaDB (`SELECT modulename FROM modules WHERE
  enabled=1`) y sus páginas, del `module.xml` instalado en el contenedor: cada
  hijo de `<menuitems>` es un `display=` (el atributo `display` manda si
  existe, como en el panel `index`), incluidos los ocultos.
- De cada página sigue los enlaces del cuerpo a la misma página que abren
  otra vista: alta vacía (`action=add`), tecnologías de troncales
  (`tech=PJSIP`, `tech=IAX2`…), elementos ya creados (`extdisplay=…`),
  pestañas (`view=…`). Visita una por forma de enlace (mismas claves y mismos
  `action`/`tech`/`view`/`type`) y como mucho `MAX_SUBPAGES`.
- En extensiones y dispositivos, cada opción del selector `tech_hardware`
  (el formulario de alta por tecnología).
- Descarta todo enlace cuya clave o valor empiece por un verbo que cambia
  estado (`del…`, `remov…`, `restart`, `reload`, `save`, `upload`,
  `install`, `enable`, `disable`, `download`, `export`…) y los de AJAX
  (`handler=`, `quietmode=`).

## Qué comprueba en cada página

| Comprobación | Falla si |
| --- | --- |
| HTTP | el código no es 200 |
| sesión | aparece el formulario de login o falta la cabecera de sesión (`user_logout`) |
| contenido | el cuerpo dice *Not found*, *Potential Security Breach* (`CHECKREFERER`) o queda vacío |
| HTML | contiene `Fatal error`, `Uncaught …Error`, `Stack trace:`, `<b>Warning</b>:`/`Notice`/`Deprecated`, `SQLSTATE[`, `DB Error:` |
| logs | aparece alguna línea nueva de error/warning/deprecación PHP en `/var/log/php-fpm/*.log`, `/var/log/httpd/*error_log` o `[PHP…]` (el manejador de issabelPBX escribe `[PHP-WARNING]`, `[PHP-DEPRECATED]`…)/`[ERROR]`/`[WARNING]`/`[FATAL]`/`[CRITICAL]`/`[DEPRECATED]` en `/var/log/asterisk/issabelpbx.log`; se cuentan las líneas antes y después de **cada** página, así cada línea se atribuye a la página que la produjo |

Si una página pierde la sesión, vuelve a iniciarla para no arrastrar el fallo
al resto. La clave web va a `curl` por stdin y la de MariaDB no sale del
contenedor, igual que en `crud_test.sh`.

# Servidor Issabel real (sin docker)

Ambas pruebas corren en el propio servidor, como root, con los comandos
locales y la sesión de Issabel:

```sh
ISSABEL_ADMIN_PW=... PBX_CONTAINER=local ISSABEL_SSO=1 PBX_URL=https://127.0.0.1 ./crud_test.sh
ISSABEL_ADMIN_PW=... PBX_CONTAINER=local ISSABEL_SSO=1 PBX_URL=https://127.0.0.1 ./module_pages_test.sh
```

`PBX_CONTAINER=local` ejecuta en el host lo que normalmente iría por
`docker exec`. Con `ISSABEL_SSO=1`, `module_pages_test.sh` omite (y lista como
`SKIP`) los módulos sin `<embedcategory>` en su `module.xml` y la página
`core/ampusers`: `issabel_issabelpbx_auth.php` (repo `pbx`) solo habilita esas
secciones dentro de Issabel, así que muestran *noaccess* por diseño.
