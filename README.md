<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/logo-horizontal-fondo-oscuro-640.png">
    <img src="docs/images/logo-horizontal-640.png" alt="Logotipo de Tlania PBX: emblema de la T con greca y el nombre TLANIA PBX" width="420">
  </picture>
</p>

<h1 align="center">TlaniaPBX</h1>

<p align="center">
  <strong>La central telefónica de Tlania, administrada desde el navegador.</strong><br>
  Basada en <strong>Issabel 5</strong> · Software libre · Licencias GPL, LGPL y AGPL según cada archivo (ver NOTICE)<br>
  <strong>Versión 0.1.0-alpha.3 (alfa)</strong>
</p>

> **Versión alfa.** Tlania está en su primera etapa pública de pruebas: ya funciona de punta a
> punta, pero todavía puede cambiar y tener errores. Recomendamos probarla en equipos de prueba
> y no en una central que esté dando servicio. Los comentarios y reportes de errores son
> bienvenidos.

<p align="center">
  <img src="docs/images/greca_escalonada_piramide.png" alt="" width="820">
</p>

## ¿Qué es Tlania?

**Tlania** es una central telefónica IP de código abierto, pensada para oficinas, negocios,
escuelas y centros de atención. Se instala en un equipo o servidor y, en pocos minutos, deja
lista una PBX completa: extensiones, líneas, buzón de voz, colas de atención, menús de voz,
grabaciones, reportes y seguridad, todo desde una sola pantalla en el navegador.

**TlaniaPBX** es el corazón de Tlania: la consola web donde se configura la telefonía de la
empresa sin tocar archivos de configuración ni escribir comandos.

Su guía es **Tania**, la VTuber mascota del proyecto, que también pone la voz en español de
México a los mensajes de la central.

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
  <img src="docs/images/friso_serpientes_y_piramide.png" alt="" width="820">
</p>

## ¿Qué se puede hacer con TlaniaPBX?

- **Extensiones y teléfonos:** dar de alta a cada persona con su extensión, su buzón de voz y
  su teléfono IP, de escritorio o en el celular.
- **Llamadas entrantes y salientes:** conectar líneas con proveedores de telefonía, decidir a
  dónde llega cada llamada y por qué ruta sale.
- **Atención a clientes:** menús de voz ("marque 1 para ventas…"), colas de espera con música,
  grupos de timbrado, horarios de oficina y desvíos.
- **Comunicación interna:** conferencias, mensajería instantánea, correo y directorio.
- **Grabaciones y reportes:** escuchar grabaciones, consultar el historial de llamadas y medir
  la atención.
- **Seguridad:** firewall integrado, bloqueo de intentos de acceso y respaldos programados.
- **En español:** la interfaz y los mensajes de voz vienen en español de México de serie, con
  el inglés disponible.

## La voz de Tania

Tlania incluye de serie un juego completo de **mensajes de voz en español de México**,
locutados con la voz de Tania. Son los audios que escuchan quienes llaman y los usuarios de la
central:

- **Más de 1,900 mensajes:** saludos, menús, buzón de voz ("tiene un mensaje nuevo…"),
  números, fechas y horas, conferencias, colas de espera, desvíos, avisos del sistema y mucho
  más.
- **Español por defecto:** una instalación nueva ya contesta y guía en español; el inglés
  sigue disponible para quien lo necesite.
- **Calidad para telefonía:** en los formatos que usan los teléfonos y proveedores (GSM,
  G.711 µ-law y A-law, y G.722 de alta definición).
- **Se actualizan solos:** llegan como paquetes del sistema y se instalan y actualizan junto con
  la central.

Los audios viven en su propio repositorio,
[tlania-sounds-es-mx](https://github.com/tlaniapbx/tlania-sounds-es-mx).

## Cómo obtenerlo

Tlania se distribuye como un sistema completo listo para instalar:

- **Imagen de instalación (ISO):** se graba en una memoria USB, se arranca el equipo y el
  instalador hace el resto.
- **Instalación por red:** sobre un Debian 13 recién instalado, un solo comando agrega Tlania.

Las instrucciones, descargas y el manual del usuario están en el repositorio
[tlania-distro](https://github.com/tlaniapbx/tlania-distro). Una vez instalado, todo se
administra desde el navegador y se mantiene al día con las actualizaciones del sistema.

¿Viene de Issabel 5? Tlania incluye una herramienta para llevar extensiones, configuración,
grabaciones, buzones y reportes al sistema nuevo, sin modificar el equipo original.

## Sobre qué funciona

Tlania usa una base moderna y con soporte a largo plazo:

- **Debian 13** como sistema operativo.
- **Asterisk 24 LTS** como motor de telefonía.
- **PHP 8.4** y **MariaDB** para la consola web y los datos.

## Versiones

Tlania numera sus versiones con [Versionado Semántico](https://semver.org/lang/es/)
(`MAYOR.MENOR.PARCHE`):

- **0.x — desarrollo inicial:** mientras la versión empiece con 0, cualquier cosa puede
  cambiar entre una versión y otra.
- **Etapas antes de cada versión estable:** `alpha` (primeras pruebas, funciones todavía en
  cambio) → `beta` (funciones completas, se corrigen errores) → `rc` (candidata final) →
  versión estable. Ejemplo: `0.1.0-alpha.3` < `0.1.0-beta.1` < `0.1.0-rc.1` < `0.1.0`.
- **1.0.0** será la primera versión estable, recomendada para producción.

En los paquetes del sistema la etapa se escribe con tilde, como manda Debian
(`0.1.0~alpha2`), para que la versión estable `0.1.0` siempre se instale como actualización.

## Basado en Issabel 5

Tlania continúa el trabajo de **Issabel 5**, que a su vez deriva de FreePBX 2.x y del AMP
original. Se conservan las licencias y los avisos de autoría del software original; el
proyecto se renovó para una plataforma actual y lleva ahora el nombre de Tlania.

## El proyecto Tlania

TlaniaPBX es una de las piezas del proyecto, que vive en
[github.com/tlaniapbx](https://github.com/tlaniapbx): la consola web, los módulos (reportes,
seguridad, correo, sistema y más), el motor de telefonía, las voces de Tania y la
distribución completa con su instalador y su manual.

**Para desarrolladores:** la guía para contribuir está en [CONTRIBUTING.md](CONTRIBUTING.md).

<p align="center">
  <img src="docs/images/divisor_rombos_puntos.png" alt="" width="820">
</p>

## Componentes y créditos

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

## Sobre este repositorio

Este repositorio contiene el motor PBX y las páginas de administración de Tlania: 78 módulos
de la central (cada uno en su carpeta en la raíz: `core`, `queues`, `ivr`, `voicemail`,
`timeconditions`, etc.), el núcleo `framework/` con el instalador `install_amp`, el
empaquetado en `debian/` y las pruebas en `tests/` y `framework/tests/`.

Produce el paquete Debian `tlaniapbx`, que instala el árbol en `/usr/src/tlaniaPBX` y lo
despliega al configurar el sistema. El detalle de cómo construir y probar está en
[CONTRIBUTING.md](CONTRIBUTING.md); en el CI, `.github/ci/deb13.sh` ejecuta las pruebas sobre Debian 13.

Si encuentra un problema, repórtelo en los
[Issues](https://github.com/tlaniapbx/tlaniaPBX/issues) del repositorio.

## Licencia

Cada archivo conserva la licencia que indica su propia cabecera (principalmente GPL-2.0-or-later y
GPL-3.0-or-later; módulos AGPL-3.0 listados en `NOTICE`; algunos archivos GPL-2.0-only). El archivo `LICENSE` de
la raíz es el texto de la GNU GPL v3.0 (<http://www.gnu.org/licenses/gpl.html>) y no sustituye la
licencia de cada archivo. Cada módulo puede incluir sus propios archivos de licencia. Ver `NOTICE`,
`COPYRIGHT.md` y `THIRD_PARTY.md`. El PEAR DB incluido se distribuye bajo la PHP License
3.01 y `PEAR.php` bajo la licencia BSD (New BSD License).

Los módulos `tts` (texto a voz) y `digium_phones` contienen archivos GPL-2.0-only, que no pueden
combinarse con el framework GPL-3.0-or-later. Por eso no forman parte del paquete `tlaniapbx` ni de
la instalación predeterminada: viajan en los paquetes opcionales `tlaniapbx-module-tts` y
`tlaniapbx-module-digium-phones`, que usted instala por su cuenta y bajo su criterio
(`apt install tlaniapbx-module-tts`). Una central actualizada desde una versión anterior conserva el
módulo que ya tenía instalado, pero no recibe actualizaciones de él mientras no instale el paquete
opcional; para retirarlo, desinstale el módulo desde la administración de módulos de la PBX.

Tlania se distribuye con paquetes de Debian 13; Tlania no es Debian ni está respaldada por el
proyecto Debian.

## Aviso sobre terceros

Todos los nombres de productos y empresas son marcas comerciales™ o marcas registradas® de sus
respectivos titulares; su uso no implica afiliación ni respaldo. ASTERISK y DAHDI son marcas
registradas de Digium, Inc. FREEPBX es una marca registrada de Sangoma Technologies.

## Créditos

Tlania está basada en [Issabel 5](https://www.issabel.org/) y es software de código abierto.
Las siluetas de los iconos de `docs/images/icons/` derivan de
[Font Awesome Free](https://fontawesome.com/license/free) (Fonticons, Inc.,
[CC BY 4.0](https://creativecommons.org/licenses/by/4.0/)), adaptadas a los emblemas de Tlania
(ver `docs/images/icons/ATTRIBUTION.md`). La voz de Tania en los mensajes en español fue
generada con [ElevenLabs](https://elevenlabs.io) a partir de una voz propia del proyecto; los
textos adaptan los mensajes originales de Asterisk (CC BY-SA 3.0).

Tlania es desarrollada por **Evert Daniel Romero Garrido**
([tlaniapbx@gmail.com](mailto:tlaniapbx@gmail.com)).
