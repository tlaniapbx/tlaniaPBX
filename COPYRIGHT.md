# Copyright and holders

Not legal advice and not a certification of license compliance. The license of each file is the one
stated in that file (SPDX tag or notice), or in `REUSE.toml` for files without one. Nothing was
relicensed. Tlania modifications are credited to Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
only for verified own changes; third-party and inherited code is never attributed to him.

## Holders per component

| Component | Holders (as named in the files) | Original or Tlania |
|---|---|---|
| Modules and framework of the FreePBX 2.x lineage | FreePBX 2.x authors; Coalescent Systems Inc.; PostMet Corporation; Sangoma, Inc.; Bandwidth.com / Philippe Lindheimer; Mikael Carlsson; John Fawcett; and others named in each header | Original (inherited) |
| Files of the Issabel lineage | Issabel Foundation and contributors; PaloSanto Solutions S.A. (Elastix) | Original (inherited) |
| `digium_phones` | Digium, Inc. | Original (inherited) |
| `callforward`, `sipsettings`, `userman`, `iaxsettings`, `managersettings` (AGPL) | FreePBX 2.x authors; Issabel Foundation and contributors | Original (inherited) |
| Vendored libraries and assets | The authors listed in `THIRD_PARTY.md` and in `REUSE.toml` | Third party |
| Music on hold `tgzassets/moh/` | Paul Shuler (Macroform), Manolo Camp, Reno Project (CC-BY-SA-3.0) | Third party |
| Modifications since the import (PHP 8 port, dialplan port, Debian 13 packaging, Tlania branding, tests) | Evert Daniel Romero Garrido | Tlania modification |
| Files first written by Tlania (new tests, packaging files, documents) | Evert Daniel Romero Garrido | Tlania original |

Modified files keep the full original notice and add a "Modifications Copyright" block and SPDX lines
(`SPDX-FileCopyrightText`, `SPDX-License-Identifier`); see `docs/legal/PROVENANCE.md`.

## Pending items (recorded, not decided)

- Files with no notice of their own (about 1,450 of 2,086 tracked files, among them most `module.xml`,
  `.po` templates without a notice, scripts, sounds and images) have the placeholder
  `LicenseRef-Tlania-Unresolved` in `REUSE.toml`. The placeholder grants no license.
- PHP-3.0 code (PEAR DB, XML_Unserializer, XML_Parser) is linked into a GPL work; the FSF lists
  PHP-3.0 as GPL-incompatible. Needs a documented decision.
- `digium_phones` (10 files): the text of each file names both GPL version 2 and the GNU Affero GPL;
  `trunkbalance/agi-bin/sqltrunkbal.php` is AGPL-3.0-or-later; `NOTICE` lists five AGPL modules.
  Evidence, path:line. `trunkbalance/agi-bin/sqltrunkbal.php:14` carries the tag AGPL-3.0-or-later and
  lines 25-34 the GNU Affero General Public License text; it is listed in `NOTICE` as an AGPL file.
  The 10 `digium_phones` files (`classes/digium_phones.php`, `classes/digium_phones_firmware.php`,
  `classes/digium_phones_firmware_conf.php`, `classes/digium_phones_firmware_manager.php`,
  `classes/digium_phones_firmware_package.php`, `conf/digium_phones_contacts.php`,
  `conf/res_digium_phone_applications.php`, `conf/res_digium_phone_devices.php`,
  `conf/res_digium_phone_firmware.php`, `conf/res_digium_phone_general.php`) all read the same:
  line 12 "distributed under the terms of the GNU General Public License Version 2", lines 17 and 19
  "GNU Affero General Public License". They are therefore not AGPL-3.0-or-later headers and are not
  added to the AGPL list.
- UNRESOLVED contradiction, `digium_phones`: `module.xml:9` says `GPLv2`, `module.xml:10` links the
  GPL-3.0 text, the module `LICENSE` file is the GPLv3 text, and the file headers mix GPL version 2 with
  the Affero GPL. Nothing was edited to resolve it; see `docs/legal/LEGAL-REVIEW-DOSSIER.md` in
  tlania-distro (legal review).
- `iaxsettings` and `managersettings` are labelled AGPL-3.0-only in `NOTICE`; the only in-repo text
  that names the version (a `.po` header) says GPL version 2 or later. Needs review.
- About 10 first-party files are GPL-2.0-only inside modules that ship a GPLv3 `LICENSE`.
- CodeIgniter helpers (EllisLab, 2008-2011) are under the CodeIgniter License Agreement, whose text now ships in `LICENSES/` and next to the files. Its indemnity clause is open for counsel (it may not combine with the GPL).
- `phpagi-asmanager.php` header points to the module license file and states no original license.
- 108 audio prompts and 14 flag SVGs have no recording or origin credit; Silk icon matches are unproven.
- `debian/copyright`: the `Files: *` stanza still declares GPL-2.0-or-later and GPL-3.0-or-later for
  files whose headers contradict each other (for example `digium_phones`); left unchanged.

Sources: `NOTICE`, `THIRD_PARTY.md`, `REUSE.toml`, `docs/legal/PROVENANCE.md`, and the tlania-distro
audit reports (`reports/license-audit/`).
