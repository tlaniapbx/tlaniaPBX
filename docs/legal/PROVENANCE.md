# Provenance of tlaniaPBX

Not legal advice and not a certification of license compliance. Unknown values are written
`NOASSERTION`; none is guessed.

| Item | Value | Evidence |
|---|---|---|
| Upstream project | IssabelFoundation/issabelPBX (https://github.com/IssabelFoundation/issabelPBX) | `git remote -v`: `upstream` = `https://github.com/IssabelFoundation/issabelPBX.git` (confirmed) |
| Lineage | issabelPBX (Issabel 5), derived from FreePBX 2.x; Issabel derived from Elastix (PaloSanto Solutions S.A.) | `NOTICE` lines 4-8 |
| Tlania remotes | `origin` = `https://github.com/evertdaniel/tlaniaPBX.git`; `official` = `https://github.com/tlaniapbx/tlaniaPBX.git` | `git remote -v` |
| Upstream branch | NOASSERTION | not derivable offline |
| Fork-point commit | NOASSERTION | no `upstream/*` refs are fetched; history was rewritten once (filter-repo), so local first-commit dates are indicative only |
| Import date | 2017-10-20 (first local commit, indicative) | `git log --reverse` |
| Original license | Per file, by the text of each file's own header: mostly GPL-2.0-or-later (FreePBX 2.x lineage) and GPL-3.0-or-later (Issabel files); modules `callforward`, `sipsettings`, `userman` (AGPL-3.0-or-later) and `iaxsettings`, `managersettings` (AGPL-3.0-only) per `NOTICE`; a few files GPL-2.0-only; vendored components keep their own licenses | `NOTICE`, `THIRD_PARTY.md`, `REUSE.toml`, file headers |

## Tlania changes

Tlania PBX is an independent open source project based on Issabel 5. The changes by Evert Daniel Romero Garrido
`<tlaniapbx@gmail.com>` since the import are the PHP 8 port and the dialplan port that go with the
Asterisk 22 and Debian 13 targets, Debian packaging (`debian/`), Tlania branding and documentation, the
source-offer link in the admin footer required by AGPL-3.0 section 13, some bundled front-end
libraries added or updated (see `THIRD_PARTY.md`), and tests. Files that Tlania modified carry a Tlania
modification block in their header; the original notices were kept.

## Open points

The license of the files that carry no notice of their own is not determined: they sit under the
placeholder `LicenseRef-Tlania-Unresolved` in `REUSE.toml` and in the incident register
`reports/license-audit/unresolved-licenses.csv` of the tlania-distro repository. Contradictory or
unverified cases (digium_phones, trunkbalance, iaxsettings, managersettings, PHP-3.0 code, CodeIgniter
helpers, audio prompts) are listed in `COPYRIGHT.md`.
