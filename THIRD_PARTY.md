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
| SweetAlert2 | 11.4.23 | MIT (upstream `LICENSE` of tag v11.4.23; `js/sweetalert2.LICENSE.txt`) | `admin/assets/js/sweetalert2.min.js`, `admin/assets/css/sweetalert2.min.css` |
| Unpoly (Henning Koch) | 2.6.1 | MIT (upstream `LICENSE` of tag v2.6.1; `js/unpoly.LICENSE.txt`) | `admin/assets/js/unpoly.min.js`, `admin/assets/css/unpoly.min.css` |
| HTML5 Progress polyfill (Lea Verou) | not stated | MIT (upstream `LICENSE`; `js/progress-polyfill.LICENSE.txt`) | `admin/assets/js/progress-polyfill.min.js`, `admin/assets/css/progress-polyfill.css` |
| Tabber (Patrick Fitzgerald) | 1.9 | MIT (header of the unminified upstream `tabber.js`; `js/tabber.LICENSE.txt`) | `admin/assets/js/tabber-minimized.js` |
| Bulma | 0.9.4 | MIT (header) | `admin/assets/css/bulma.min.css` |
| bulma-switch, bulma-tooltip (Wikiki) | 2.0.4, 3.0.2 (identical to the npm files) | MIT (npm package `LICENSE`; `css/bulma-switch.LICENSE.txt`, `css/bulma-tooltip.LICENSE.txt`) | `admin/assets/css/bulma-switch.min.css`, `admin/assets/css/bulma-tooltip.min.css` |
| `label.is-checkbox` styles (origin not identified) | not stated | not stated | `admin/assets/css/bulma-checkbox.css` |
| Animate.css | 4.1.1 | MIT (header) | `admin/assets/css/animate.min.css` |
| SortableJS | 1.15.0 | MIT (header) | `*/assets/js/Sortable.min.js`, `core/assets/js/{routing,trunks}/Sortable.min.js` |
| jsTree (Ivan Bozhanov) | 1.0-rc3 | MIT (upstream `LICENSE-MIT`; 1.0 was MIT or GPL; `jquery.jstree.LICENSE.txt`) | `backup/assets/js/views/jquery.jstree.min.js` |
| Moment.js (with locales) | 2.15.0 | MIT (header) | `cdr/assets/js/moment-with-locales.min.js` |
| Date Range Picker | 2.1.24 | MIT (header) | `cdr/assets/js/zdaterangepicker.js` |
| jquery.alphanum (Kevin Sheedy) | not stated | MIT (upstream `MIT-LICENSE.txt`; `jquery.alphanum.LICENSE.txt` next to each copy) | `{cidlookup,hotelwakeup,parking,superfecta}/assets/js/jquery.alphanum.js` |
| jQuery Form plugin | 2.96 | MIT or GPL (header) | `{dahdiconfig,superfecta}/assets/js/jquery.form.js` |
| HTML5 Sortable | not stated | MIT (header) | `dahdiconfig/assets/js/jquery.sortable.min.js` |
| CodeMirror (core, active-line, javascript mode, json-lint) | not stated | MIT (header) | `tts/assets/js/` |
| Recorder.js (Matt Diamond) | `dist/recorder.js` of the upstream master (identical) | MIT (upstream README and `package.json`; `recorder.LICENSE.txt`) | `recordings/assets/js/recorder.js` |

## Module license files

Most modules keep the LICENSE file of their FreePBX 2.x lineage. They are licenses of first-party
modules, not of vendored code:

| License text | Modules |
|---|---|
| GPL-3.0 | 62 modules, among them `framework/` and `core/` |
| GPL-2.0 | 3 modules |
| AGPL-3.0 | `callforward`, `iaxsettings`, `managersettings`, `sipsettings`, `userman` |

## Notes for review

- **Upstream licenses confirmed (T6.11):** SweetAlert2, Unpoly, the HTML5 Progress polyfill, Tabber,
  bulma-switch, bulma-tooltip, jsTree, jquery.alphanum and Recorder.js are MIT; each upstream
  license text ships next to the vendored copy as `<name>.LICENSE.txt` (Recorder.js has no license
  file upstream: its text comes from the README; Tabber's from the header of the unminified file).
- **Open:** `admin/assets/css/bulma-checkbox.css` (`label.is-checkbox` styles, added upstream in
  issabelPBX 2.12) matches no published Bulma extension; its origin and license are unknown.
  Replace it with own CSS or find its source before the public release.
- **AGPL-3.0 modules:** `callforward`, `sipsettings` and `userman` say AGPLv3+ in `module.xml`
  (AGPL-3.0-or-later); `iaxsettings` and `managersettings` link the AGPL-3.0 text without "or
  later" (AGPL-3.0-only). The spec `License:` tag and `NOTICE` list both. Section 13 (network use)
  is met by the "Código fuente / Source code" link in the footer of every admin page, which points
  to the public repository and shows the exact package version (T6.11).

## Cross-check

Every `LICENSE*` and `COPYING*` file of the repository, except the root `LICENSE`, maps to an
entry above: `framework/amp_conf/htdocs/admin/libraries/pear/LICENSE` is PEAR DB; the 70
`<module>/LICENSE` files are the module license files of the table above; every
`<name>.LICENSE.txt` is the upstream license of the vendored file next to it.
