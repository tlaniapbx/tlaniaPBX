# Third-party components

Code written by others and bundled (vendored) in this repository. Each component keeps its own
license; the license file or header named here is the authority. Versions and licenses are read
from the files themselves; "not stated" means the bundled file does not say it.

`admin/` stands for `framework/amp_conf/htdocs/admin/`.

## PHP and AGI libraries

| Component | Version | License | Path |
|---|---|---|---|
| PEAR DB (with the mysqli driver) | 1.12.3 | PHP-3.0 (`admin/libraries/pear/LICENSE`) | `admin/libraries/pear/DB.php`, `admin/libraries/pear/DB/` |
| PEAR base class | 1.10.18 (Issabel patch) | BSD-3-Clause, "New BSD License" (header) | `admin/libraries/pear/PEAR.php` |
| Pest REST client | not stated | MIT (header) | `admin/libraries/pest/` |
| CssMin (Joe Scylla) | not stated | MIT (header) | `admin/libraries/cssmin.class.php` |
| php-gettext (Danilo Segan, Nico Kaiser, Steven Armstrong) | not stated | GPL-2.0-or-later (header) | `admin/libraries/gettext.php`, `gettextinc.php`, `streams.php` |
| phpagi (Matthew Asham, David Eder) | 2.x (not stated) | LGPL-2.1 (header) | `framework/amp_conf/agi-bin/phpagi.php`, `superfecta/agi/phpagi.php` |
| phpagi-asmanager (Matthew Asham) | not stated | module license (header points to the module LICENSE) | `framework/amp_conf/agi-bin/phpagi-asmanager.php`, `superfecta/agi/phpagi-asmanager.php` |
| php-asmanager (Matthew Asham) | not stated | GPL-2.0 (header) | `admin/libraries/php-asmanager.php` |
| phpSysInfo (parts) | not stated | GPL-2.0-or-later (header) | `dashboard/phpsysinfo/` |
| RainTPL | 2.6.4 | LGPL-3.0 (header) | `superfecta/includes/rain.tpl.class.php` |
| PEAR Net_Growl (Laurent Laville) | 0.9.0 | BSD (header) | `superfecta/includes/pear/Net/` |
| picotts.agi (Lefteris Zafiris, Steven Mirabito) | not stated | GPL-2.0 (header) | `announcement/agi-bin/picotts.agi` |

## JavaScript and CSS

| Component | Version | License | Path |
|---|---|---|---|
| jQuery | 1.6.2, 1.7.1, 3.6.0 | MIT (header) | `admin/assets/js/jquery-*.min.js` |
| jQuery Migrate | 3.4.0 | MIT (OpenJS Foundation header) | `admin/assets/js/jquery-migrate-3.4.0.js` |
| Chosen | 1.8.7 | MIT (header) | `admin/assets/js/chosen.jquery.js`, `admin/assets/css/chosen*` |
| jQuery Cookie (Klaus Hartl) | not stated | MIT or GPL (header) | `admin/assets/js/jquery.cookie.js` |
| jquery.dirty (Simon Reynolds) | not stated | MIT (header) | `admin/assets/js/jquery.dirty.js` |
| jQuery Hotkeys (John Resig) | 0.8 | MIT or GPL (header) | `admin/assets/js/jquery.hotkeys.js` |
| ToggleVal (Aaron Kuzemchak) | 3.0 | MIT (header) | `admin/assets/js/jquery.toggleval.3.0.js` |
| jQuery LoadingOverlay | 2.1.7 | MIT (header) | `admin/assets/js/loadingoverlay.js` |
| fg.menu (Michael Lang) | not stated | MIT or GPL (header) | `admin/assets/js/menu.js` |
| SweetAlert2 | 11.4.23 | not stated | `admin/assets/js/sweetalert2.min.js`, `admin/assets/css/sweetalert2.min.css` |
| Unpoly | 2.6.1 | not stated | `admin/assets/js/unpoly.min.js`, `admin/assets/css/unpoly.min.css` |
| progress-polyfill | not stated | not stated | `admin/assets/js/progress-polyfill.min.js`, `admin/assets/css/progress-polyfill.css` |
| Tabber (Patrick Fitzgerald) | not stated | not stated (copyright header only) | `admin/assets/js/tabber-minimized.js` |
| Bulma | 0.9.4 | MIT (header) | `admin/assets/css/bulma.min.css` |
| Bulma extensions (switch, tooltip, checkbox) | not stated | not stated | `admin/assets/css/bulma-*.css` |
| Animate.css | 4.1.1 | MIT (header) | `admin/assets/css/animate.min.css` |
| SortableJS | 1.15.0 | MIT (header) | `*/assets/js/Sortable.min.js`, `core/assets/js/{routing,trunks}/Sortable.min.js` |
| jsTree (Ivan Bozhanov) | 1.0-rc3 | not stated | `backup/assets/js/views/jquery.jstree.min.js` |
| Moment.js (with locales) | 2.15.0 | MIT (header) | `cdr/assets/js/moment-with-locales.min.js` |
| Date Range Picker | 2.1.24 | MIT (header) | `cdr/assets/js/zdaterangepicker.js` |
| jquery.alphanum (Kevin Sheedy) | not stated | not stated | `{cidlookup,hotelwakeup,parking,superfecta}/assets/js/jquery.alphanum.js` |
| jQuery Form plugin | 2.96 | MIT or GPL (header) | `{dahdiconfig,superfecta}/assets/js/jquery.form.js` |
| HTML5 Sortable | not stated | MIT (header) | `dahdiconfig/assets/js/jquery.sortable.min.js` |
| CodeMirror (core, active-line, javascript mode, json-lint) | not stated | MIT (header) | `tts/assets/js/` |
| Recorder.js | not stated | not stated | `recordings/assets/js/recorder.js` |

## Module license files

Most modules keep the LICENSE file of their FreePBX 2.x lineage. They are licenses of first-party
modules, not of vendored code:

| License text | Modules |
|---|---|
| GPL-3.0 | 62 modules, among them `framework/` and `core/` |
| GPL-2.0 | 3 modules |
| AGPL-3.0 | `callforward`, `iaxsettings`, `managersettings`, `sipsettings`, `userman` |

## Notes for review

- **Not stated:** SweetAlert2 and Unpoly (MIT upstream), progress-polyfill, Tabber, the Bulma
  extensions, jsTree, jquery.alphanum and Recorder.js carry no license in the bundled file. Confirm
  their upstream license before a release.
- **AGPL-3.0 modules:** five modules ship the AGPL-3.0 text (their `module.xml` says AGPLv3 or
  AGPLv3+). The repository license expression in `NOTICE` does not list AGPL-3.0; review it.

## Cross-check

Every `LICENSE*` and `COPYING*` file of the repository, except the root `LICENSE`, maps to an
entry above: `framework/amp_conf/htdocs/admin/libraries/pear/LICENSE` is PEAR DB; the 70
`<module>/LICENSE` files are the module license files of the table above.
