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
| phpagi (Matthew Asham, David Eder) | 2.x (not stated) | LGPL-2.1-only (header says "v2.1", no "or later") | `framework/amp_conf/agi-bin/phpagi.php`, `superfecta/agi/phpagi.php` |
| phpagi-asmanager (Matthew Asham, David Eder) | not stated | NOASSERTION (the header only points to the module license file; the original terms are not stated) | `framework/amp_conf/agi-bin/phpagi-asmanager.php`, `superfecta/agi/phpagi-asmanager.php` |
| php-asmanager (Matthew Asham) | not stated | GPL-2.0-only (header says "GNU Public License v2", no "or later") | `admin/libraries/php-asmanager.php` |
| phpSysInfo (parts) | not stated | GPL-2.0-or-later (header) | `dashboard/phpsysinfo/` |
| RainTPL (Federico Ulfo) | 2.6.4 | LGPL-3.0 (header says "GNU/LGPL 3"; "or later" not stated) | `superfecta/includes/rain.tpl.class.php` |
| PEAR Net_Growl (Laurent Laville) | 0.9.0 | BSD-3-Clause (text of the header; the header says "BSD") | `superfecta/includes/pear/Net/` |
| picotts.agi (Lefteris Zafiris, Steven Mirabito) | not stated | GPL-2.0-only (header says "Version 2", no "or later") | `announcement/agi-bin/picotts.agi` |
| PEAR XML_Unserializer and XML_Parser (The PHP Group, Stephan Schmidt) | CVS Id 1.39 (2005) for XML_Unserializer; release not stated | PHP-3.0 (header) | `core/XML_Unserializer.php`, `core/XML_Parser.php` |
| CodeIgniter 3.1.13 libraries and helpers Email, Table, form_helper, html_helper (EllisLab, Inc. 2008-2014; British Columbia Institute of Technology 2014-2019; CodeIgniter Foundation 2019-2022) | MIT | The upstream files, with the MIT text in `LICENSES/MIT.txt` and next to them (`helpers/CodeIgniter-LICENSE-MIT.txt`). `Table.php` has two small changes, described in its header (the default table class of the admin theme, and a property declaration for PHP 8.2). The framework stand-ins they need (`ci_compat.php`) and the Tlania form overrides (`tlania_form_overrides.php`) are first-party, GPL-3.0-or-later | `admin/helpers/{Email,Table,form_helper,html_helper}.php` |
| Endpoint Manager `callerid.html.php` (Andrew Nagy) | not stated | NOASSERTION (header says "MPL / GPLv2 / LGPL", versions not stated) | `superfecta/callerid.html.php` |

## JavaScript and CSS

| Component | Version | License | Path |
|---|---|---|---|
| jQuery | 1.6.2, 1.7.1, 3.6.0 | 1.6.2: "MIT or GPL Version 2" dual (header; Sizzle: MIT, BSD or GPL). 1.7.1 and 3.6.0: the header only points to `jquery.org/license` (MIT upstream, not stated in the file) | `admin/assets/js/jquery-*.min.js` |
| jQuery Migrate | 3.4.0 | MIT (upstream project license; the file header names only "Copyright OpenJS Foundation and other contributors" and does not restate it) | `admin/assets/js/jquery-migrate-3.4.0.js` |
| Chosen | 1.8.7 | MIT (header) | `admin/assets/js/chosen.jquery.js`, `admin/assets/css/chosen*` |
| jQuery Cookie (Klaus Hartl) | not stated | MIT and GPL, GPL version not stated (header) | `admin/assets/js/jquery.cookie.js` |
| jquery.dirty (Simon Reynolds) | not stated | MIT (header) | `admin/assets/js/jquery.dirty.js` |
| jQuery Hotkeys (John Resig) | 0.8 | MIT or GPL Version 2 (header) | `admin/assets/js/jquery.hotkeys.js` |
| ToggleVal (Aaron Kuzemchak) | 3.0 | MIT (header) | `admin/assets/js/jquery.toggleval.3.0.js` |
| jQuery LoadingOverlay | 2.1.7 | MIT (header) | `admin/assets/js/loadingoverlay.js` |
| fg.menu (Michael Lang) | not stated | MIT and GPL, GPL version not stated (header) | `admin/assets/js/menu.js` |
| SweetAlert2 | 11.4.23 | MIT (upstream `LICENSE` of tag v11.4.23; `js/sweetalert2.LICENSE.txt`) | `admin/assets/js/sweetalert2.min.js`, `admin/assets/css/sweetalert2.min.css` |
| Unpoly (Henning Koch) | 2.6.1 | MIT (upstream `LICENSE` of tag v2.6.1; `js/unpoly.LICENSE.txt`) | `admin/assets/js/unpoly.min.js`, `admin/assets/css/unpoly.min.css` |
| HTML5 Progress polyfill (Lea Verou) | not stated | MIT (upstream `LICENSE`; `js/progress-polyfill.LICENSE.txt`) | `admin/assets/js/progress-polyfill.min.js`, `admin/assets/css/progress-polyfill.css` |
| Tabber (Patrick Fitzgerald) | 1.9 | MIT (header of the unminified upstream `tabber.js`; `js/tabber.LICENSE.txt`) | `admin/assets/js/tabber-minimized.js` |
| Bulma | 0.9.4 | MIT (header) | `admin/assets/css/bulma.min.css` |
| bulma-switch, bulma-tooltip (Wikiki) | 2.0.4, 3.0.2 (identical to the npm files) | MIT (npm package `LICENSE`; `css/bulma-switch.LICENSE.txt`, `css/bulma-tooltip.LICENSE.txt`) | `admin/assets/css/bulma-switch.min.css`, `admin/assets/css/bulma-tooltip.min.css` |
| Animate.css | 4.1.1 | MIT (header) | `admin/assets/css/animate.min.css` |
| SortableJS | 1.15.0 | MIT (header) | `*/assets/js/Sortable.min.js`, `core/assets/js/{routing,trunks}/Sortable.min.js` |
| jsTree (Ivan Bozhanov) | 1.0-rc3 | MIT (upstream `LICENSE-MIT`; 1.0 was MIT or GPL; `jquery.jstree.LICENSE.txt`) | `backup/assets/js/views/jquery.jstree.min.js` |
| Moment.js (with locales) | 2.15.0 | MIT (header) | `cdr/assets/js/moment-with-locales.min.js` |
| Date Range Picker | 2.1.24 | MIT (header) | `cdr/assets/js/zdaterangepicker.js` |
| jquery.alphanum (Kevin Sheedy) | not stated | MIT (upstream `MIT-LICENSE.txt`; `jquery.alphanum.LICENSE.txt` next to each copy) | `{cidlookup,hotelwakeup,parking,superfecta}/assets/js/jquery.alphanum.js` |
| jQuery Form plugin (M. Alsup) | 2.96 | MIT and GPL, GPL version not stated (header) | `{dahdiconfig,superfecta}/assets/js/jquery.form.js` |
| HTML5 Sortable | not stated | MIT (header) | `dahdiconfig/assets/js/jquery.sortable.min.js` |
| CodeMirror (core, active-line, javascript mode, json-lint) | not stated | MIT (header) | `tts/assets/js/` |
| Recorder.js (Matt Diamond) | `dist/recorder.js` of the upstream master (identical) | MIT (upstream README and `package.json`; `recorder.LICENSE.txt`) | `recordings/assets/js/recorder.js` |

## Data assets and attributions

| Component | License | Path |
|---|---|---|
| Music on hold, asterisk-moh-opsound-wav 2.03 (Paul Shuler (Macroform), Manolo Camp, Reno Project; opsound.org) | CC-BY-SA-3.0 (credits in `debian/copyright`); data, not code, keep it separate from the GPL code | `tgzassets/moh/*.wav` |
| Font Awesome Free solid icons (Fonticons, Inc.), adapted into the Tlania emblems | CC-BY-4.0 for the icon shapes (`docs/images/icons/ATTRIBUTION.md`); license of the emblem artwork: NOASSERTION | `docs/images/icons/` |
| famfamfam Silk Icon Set 1.3 (Mark James) | CC-BY-2.5, attributed at `framework/README.md:34`; which image files come from it is not proven (name matches only) | module and framework images, for example `digium_phones/images/resultset_*.png` |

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
- `admin/assets/css/bulma-checkbox.css` (`label.is-checkbox`) is original Tlania code since 2.12.0-25 (T6.11): the earlier copy had no known origin or license and was replaced.
- **AGPL-3.0 modules:** `callforward`, `sipsettings` and `userman` say AGPLv3+ in `module.xml`
  (AGPL-3.0-or-later); `iaxsettings` and `managersettings` link the AGPL-3.0 text without "or
  later" (AGPL-3.0-only). The spec `License:` tag and `NOTICE` list both. Section 13 (network use)
  is met by the "Código fuente / Source code" link in the footer of every admin page, which points
  to the public repository and shows the exact package version (T6.11).

- **Open review items (not resolved by this file; see `COPYRIGHT.md` and the Tlania incident register `reports/license-audit/` in tlania-distro):**
  PHP-3.0 code (PEAR DB, XML_Unserializer, XML_Parser) is linked into a GPL work, and the FSF lists
  PHP-3.0 as GPL-incompatible; RainTPL (LGPL-3.0) is used by a module whose files include
  GPL-2.0-only text; the CodeIgniter helpers are the CodeIgniter 3.1.13 files (MIT), which replaced the 2.x copies and their license agreement; `digium_phones` (10 files)
  and `trunkbalance` (1 file) carry AGPL headers although `NOTICE` lists five AGPL modules;
  about 10 first-party files say GPL "version 2" with no "or later" inside modules that ship a
  GPLv3 `LICENSE`. These are recorded, not decided.

## Cross-check

Every `LICENSE*` and `COPYING*` file of the repository, except the root `LICENSE`, maps to an
entry above: `framework/amp_conf/htdocs/admin/libraries/pear/LICENSE` is PEAR DB; the 70
`<module>/LICENSE` files are the module license files of the table above; every
`<name>.LICENSE.txt` is the upstream license of the vendored file next to it.
