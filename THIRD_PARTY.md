# Componentes de terceros

Código escrito por otros e incluido (vendorizado) en este repositorio. Cada componente conserva su
propia licencia; la autoridad es el archivo de licencia o la cabecera que se nombra aquí. Las
versiones y las licencias se leen de los propios archivos; «not stated» significa que el archivo
incluido no la declara.

`admin/` stands for `framework/amp_conf/htdocs/admin/`.

## Bibliotecas PHP y AGI

| Componente | Versión | Licencia | Path |
|---|---|---|---|
| PEAR DB (con el controlador mysqli) | 1.12.3 | PHP-3.0 (`admin/libraries/pear/LICENSE`) | `admin/libraries/pear/DB.php`, `admin/libraries/pear/DB/` |
| Clase base de PEAR | 1.10.18 (parche de Issabel) | BSD-3-Clause, «New BSD License» (cabecera) | `admin/libraries/pear/PEAR.php` |
| Cliente REST Pest | not stated | MIT (cabecera) | `admin/libraries/pest/` |
| CssMin (Joe Scylla) | not stated | MIT (cabecera) | `admin/libraries/cssmin.class.php` |
| php-gettext (Danilo Segan, Nico Kaiser, Steven Armstrong) | not stated | GPL-2.0-or-later (cabecera) | `admin/libraries/gettext.php`, `gettextinc.php`, `streams.php` |
| phpagi (Matthew Asham, David Eder) | 2.x (not stated) | LGPL-2.1-only (la cabecera dice «v2.1», sin «or later») | `framework/amp_conf/agi-bin/phpagi.php`, `superfecta/agi/phpagi.php` |
| phpagi-asmanager (Matthew Asham, David Eder) | not stated | NOASSERTION (la cabecera solo remite al archivo de licencia del módulo; no se indican los términos originales) | `framework/amp_conf/agi-bin/phpagi-asmanager.php`, `superfecta/agi/phpagi-asmanager.php` |
| php-asmanager (Matthew Asham) | not stated | GPL-2.0-only (la cabecera dice «GNU Public License v2», sin «or later») | `admin/libraries/php-asmanager.php` |
| phpSysInfo (partes) | not stated | GPL-2.0-or-later (cabecera) | `dashboard/phpsysinfo/` |
| RainTPL (Federico Ulfo) | 2.6.4 | LGPL-3.0 (la cabecera dice «GNU/LGPL 3»; no indica «or later») | `superfecta/includes/rain.tpl.class.php` |
| PEAR Net_Growl (Laurent Laville) | 0.9.0 | BSD-3-Clause (texto de la cabecera; la cabecera dice «BSD») | `superfecta/includes/pear/Net/` |
| picotts.agi (Lefteris Zafiris, Steven Mirabito) | not stated | GPL-2.0-only (la cabecera dice «Version 2», sin «or later») | `announcement/agi-bin/picotts.agi` |
| PEAR XML_Unserializer y XML_Parser (The PHP Group, Stephan Schmidt) | CVS Id 1.39 (2005) para XML_Unserializer; versión no indicada | PHP-3.0 (cabecera) | `core/XML_Unserializer.php`, `core/XML_Parser.php` |
| Bibliotecas y ayudantes de CodeIgniter 3.1.13: Email, Table, form_helper, html_helper (EllisLab, Inc. 2008-2014; British Columbia Institute of Technology 2014-2019; CodeIgniter Foundation 2019-2022) | MIT | Los archivos originales, con el texto MIT en `LICENSES/MIT.txt` y junto a ellos (`helpers/CodeIgniter-LICENSE-MIT.txt`). `Table.php` tiene dos cambios pequeños, descritos en su cabecera (la clase de tabla predeterminada del tema de administración y la declaración de una propiedad para PHP 8.2). Los sustitutos del framework que necesitan (`ci_compat.php`) y las sobrescrituras de formularios de Tlania (`tlania_form_overrides.php`) son código propio, GPL-3.0-or-later | `admin/helpers/{Email,Table,form_helper,html_helper}.php` |
| `callerid.html.php` del Endpoint Manager (Andrew Nagy) | not stated | NOASSERTION (la cabecera dice «MPL / GPLv2 / LGPL», sin indicar versiones) | `superfecta/callerid.html.php` |

## JavaScript y CSS

| Componente | Versión | Licencia | Path |
|---|---|---|---|
| jQuery | 1.6.2, 1.7.1, 3.6.0 | 1.6.2: doble licencia «MIT or GPL Version 2» (cabecera; Sizzle: MIT, BSD o GPL). 1.7.1 y 3.6.0: la cabecera solo remite a `jquery.org/license` (MIT en el original, no se indica en el archivo) | `admin/assets/js/jquery-*.min.js` |
| jQuery Migrate | 3.4.0 | MIT (licencia del proyecto original; la cabecera del archivo nombra solo «Copyright OpenJS Foundation and other contributors» y no la repite) | `admin/assets/js/jquery-migrate-3.4.0.js` |
| Chosen | 1.8.7 | MIT (cabecera) | `admin/assets/js/chosen.jquery.js`, `admin/assets/css/chosen*` |
| jQuery Cookie (Klaus Hartl) | not stated | MIT y GPL, versión de la GPL no indicada (cabecera) | `admin/assets/js/jquery.cookie.js` |
| jquery.dirty (Simon Reynolds) | not stated | MIT (cabecera) | `admin/assets/js/jquery.dirty.js` |
| jQuery Hotkeys (John Resig) | 0.8 | MIT o GPL Version 2 (cabecera) | `admin/assets/js/jquery.hotkeys.js` |
| ToggleVal (Aaron Kuzemchak) | 3.0 | MIT (cabecera) | `admin/assets/js/jquery.toggleval.3.0.js` |
| jQuery LoadingOverlay | 2.1.7 | MIT (cabecera) | `admin/assets/js/loadingoverlay.js` |
| fg.menu (Michael Lang) | not stated | MIT y GPL, versión de la GPL no indicada (cabecera) | `admin/assets/js/menu.js` |
| SweetAlert2 | 11.4.23 | MIT (`LICENSE` original de la etiqueta v11.4.23; `js/sweetalert2.LICENSE.txt`) | `admin/assets/js/sweetalert2.min.js`, `admin/assets/css/sweetalert2.min.css` |
| Unpoly (Henning Koch) | 2.6.1 | MIT (`LICENSE` original de la etiqueta v2.6.1; `js/unpoly.LICENSE.txt`) | `admin/assets/js/unpoly.min.js`, `admin/assets/css/unpoly.min.css` |
| HTML5 Progress polyfill (Lea Verou) | not stated | MIT (`LICENSE` original; `js/progress-polyfill.LICENSE.txt`) | `admin/assets/js/progress-polyfill.min.js`, `admin/assets/css/progress-polyfill.css` |
| Tabber (Patrick Fitzgerald) | 1.9 | MIT (cabecera del `tabber.js` original sin minificar; `js/tabber.LICENSE.txt`) | `admin/assets/js/tabber-minimized.js` |
| Bulma | 0.9.4 | MIT (cabecera) | `admin/assets/css/bulma.min.css` |
| bulma-switch, bulma-tooltip (Wikiki) | 2.0.4, 3.0.2 (idénticos a los archivos de npm) | MIT (`LICENSE` del paquete npm; `css/bulma-switch.LICENSE.txt`, `css/bulma-tooltip.LICENSE.txt`) | `admin/assets/css/bulma-switch.min.css`, `admin/assets/css/bulma-tooltip.min.css` |
| Animate.css | 4.1.1 | MIT (cabecera) | `admin/assets/css/animate.min.css` |
| SortableJS | 1.15.0 | MIT (cabecera) | `*/assets/js/Sortable.min.js`, `core/assets/js/{routing,trunks}/Sortable.min.js` |
| jsTree (Ivan Bozhanov) | 1.0-rc3 | MIT (`LICENSE-MIT` original; la 1.0 era MIT o GPL; `jquery.jstree.LICENSE.txt`) | `backup/assets/js/views/jquery.jstree.min.js` |
| Moment.js (con idiomas) | 2.15.0 | MIT (cabecera) | `cdr/assets/js/moment-with-locales.min.js` |
| Date Range Picker | 2.1.24 | MIT (cabecera) | `cdr/assets/js/zdaterangepicker.js` |
| jquery.alphanum (Kevin Sheedy) | not stated | MIT (`MIT-LICENSE.txt` original; `jquery.alphanum.LICENSE.txt` junto a cada copia) | `{cidlookup,hotelwakeup,parking,superfecta}/assets/js/jquery.alphanum.js` |
| jQuery Form plugin (M. Alsup) | 2.96 | MIT y GPL, versión de la GPL no indicada (cabecera) | `{dahdiconfig,superfecta}/assets/js/jquery.form.js` |
| HTML5 Sortable | not stated | MIT (cabecera) | `dahdiconfig/assets/js/jquery.sortable.min.js` |
| CodeMirror (núcleo, active-line, modo javascript, json-lint) | not stated | MIT (cabecera) | `tts/assets/js/` |
| Recorder.js (Matt Diamond) | `dist/recorder.js` del master original (idéntico) | MIT (README y `package.json` originales; `recorder.LICENSE.txt`) | `recordings/assets/js/recorder.js` |

## Recursos de datos y atribuciones

| Componente | Licencia | Path |
|---|---|---|
| Music on hold, asterisk-moh-opsound-wav 2.03 (Paul Shuler (Macroform), Manolo Camp, Reno Project; opsound.org) | CC-BY-SA-3.0 (créditos en `debian/copyright`); son datos, no código: se mantienen separados del código GPL | `tgzassets/moh/*.wav` |
| Iconos sólidos de Font Awesome Free (Fonticons, Inc.), adaptados en los emblemas de Tlania | CC-BY-4.0 para las formas de los iconos (`docs/images/icons/ATTRIBUTION.md`); licencia del arte de los emblemas: NOASSERTION | `docs/images/icons/` |
| famfamfam Silk Icon Set 1.3 (Mark James) | CC-BY-2.5, atribuido en `framework/README.md:34`; no está comprobado qué archivos de imagen provienen de él (solo coinciden los nombres) | imágenes de módulos y del framework, por ejemplo `digium_phones/images/resultset_*.png` |

## Archivos de licencia de los módulos

La mayoría de los módulos conservan el archivo LICENSE de su linaje de FreePBX 2.x. Son licencias de
módulos propios, no de código incluido de terceros:

| Texto de la licencia | Módulos |
|---|---|
| GPL-3.0 | 62 módulos, entre ellos `framework/` y `core/` |
| GPL-2.0 | 3 módulos |
| AGPL-3.0 | `callforward`, `iaxsettings`, `managersettings`, `sipsettings`, `userman` |

## Notas

- **Licencias originales confirmadas:** SweetAlert2, Unpoly, el polyfill HTML5 Progress, Tabber,
  bulma-switch, bulma-tooltip, jsTree, jquery.alphanum y Recorder.js son MIT; el texto de cada licencia
  original se incluye junto a la copia incluida como `<nombre>.LICENSE.txt` (Recorder.js no tiene archivo
  de licencia en el original: su texto sale del README; el de Tabber, de la cabecera del archivo sin
  minificar).
- `admin/assets/css/bulma-checkbox.css` (`label.is-checkbox`) es código original de Tlania desde la versión 2.12.0-25: la copia anterior no tenía origen ni licencia conocidos y se reemplazó.
- **Módulos AGPL-3.0:** `callforward`, `sipsettings` y `userman` dicen AGPLv3+ en `module.xml`
  (AGPL-3.0-or-later); `iaxsettings` y `managersettings` enlazan el texto de la AGPL-3.0 sin «or
  later» (AGPL-3.0-only). La etiqueta `License:` del paquete y `NOTICE` listan ambos. La sección 13
  (uso en red) se cumple con el enlace «Código fuente / Source code» del pie de cada página de
  administración, que apunta al repositorio público y muestra la versión exacta del paquete.

- **Puntos de revisión abiertos (este archivo no los resuelve; véanse `COPYRIGHT.md` y los informes de auditoría `reports/license-audit/` en tlania-distro):**
  el código PHP-3.0 (PEAR DB, XML_Unserializer, XML_Parser) está enlazado en una obra GPL, y la FSF lista
  PHP-3.0 como incompatible con la GPL; RainTPL (LGPL-3.0) lo usa un módulo cuyos archivos incluyen
  texto GPL-2.0-only; los ayudantes de CodeIgniter son los archivos de CodeIgniter 3.1.13 (MIT), que reemplazaron las copias 2.x y su acuerdo de licencia; `digium_phones` (10 archivos)
  y `trunkbalance` (1 archivo) llevan cabeceras AGPL aunque `NOTICE` lista cinco módulos AGPL;
  unos 10 archivos propios dicen GPL «version 2» sin «or later» dentro de módulos que incluyen un
  `LICENSE` GPLv3. Esto está registrado, no decidido.

## Verificación cruzada

Cada archivo `LICENSE*` y `COPYING*` del repositorio, salvo el `LICENSE` de la raíz, corresponde a una
entrada de arriba: `framework/amp_conf/htdocs/admin/libraries/pear/LICENSE` es PEAR DB; los 70
archivos `<módulo>/LICENSE` son los archivos de licencia de módulos de la tabla de arriba; cada
`<nombre>.LICENSE.txt` es la licencia original del archivo incluido que tiene al lado.
