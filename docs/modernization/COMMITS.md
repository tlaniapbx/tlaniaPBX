# COMMITS — registro completo de commits del programa

Rama `modernization` vs `main` (`bca33d33`). 101 commits con mensaje completo (título + cuerpo). Generado: 2026-11-16T12:29:30-06:00 · HEAD: d2c9a292.

## Olas del programa

| Ola | Área | Contenido |
|---|---|---|
| Wave SEC (SEC-1..12) | 12 módulos | shell injection, SQLi, RCE restore-hooks, dialplan, conf injection (commits `fix(security)`) |
| Wave SEC-2/TD-30 | framework + módulos | SIPAddHeader→SIPHEADERS, código muerto, dialplan args |
| F4-A/B/C | core/ivr/queues/findmefollow/paging/voicemail/ringgroups | fixes de tránsito de llamada + SQL |
| F4-D/E | customerdb/inventorydb/phpagiconf/asternicivr/superfecta/backup/tts/cidlookup/digium_phones | tier-3 + módulos MEDIUM |
| DAHDI | patches/dahdi-3.4.0-modern-kernels + framework/tests | build kernels modernos + EL10 |
| docs(modernization) | docs/modernization/ | inventario, auditorías, TD/SEC, plan de pruebas, migración, arquitectura |

---

## Commits en orden cronológico (mensajes completos)

### 486dbeb8 — fix(engine): stop Asterisk gracefully under systemd and report failures

fix(engine): stop Asterisk gracefully under systemd and report failures

Task T15b of odd/tasks/issabelpbx-el10.md (spec S8), deferred fix
[T10]: under systemd, `amportal stop/restart` used `systemctl stop`,
whose SIGTERM drops active calls, and it always printed "Asterisk
Stopped".

issabelpbx_engine and start_asterisk now always send
`core stop gracefully` first and wait up to ASTSTOPTIMEOUT
(start_asterisk: ${ASTSTOPTIMEOUT:-120}). If the wait times out they
send `core stop now`; without systemd the engine then falls back to
killall as before. Only then do they run `systemctl stop
asterisk.service` (so the unit state matches) and check its result.
They never report "Stopped" while an Asterisk is still running
(exit 1), and they still never start a second Asterisk. The engine
loads its settings with eval "$(gen_amp_conf.php)".

Evidence (shell harness with stub asterisk/systemctl, scenarios A-F
for both scripts):
- Stuck unit: HEAD rc=0 "Asterisk Stopped" -> rc=1 "[FATAL] Could
  not stop Asterisk".
- Graceful case: HEAD skipped `core stop gracefully`; it is now sent.
- Live (issabel-dev-pbx-1): amportal restart printed "Waiting for
  Asterisk to Stop Gracefully... Asterisk Stopped" in 8 s, and the
  unit came back active on 24.0.0.

---

### 632ca043 — fix(amportal): export settings with escapeshellarg and load them with eval

fix(amportal): export settings with escapeshellarg and load them with eval

Task T15b of odd/tasks/issabelpbx-el10.md (spec S8), deferred fix
[T14c].

- gen_amp_conf.php printed `export K=escapeshellcmd(v)`, which is not
  safe to source: it dropped every value containing a space and
  turned `;` into `\;`. It now prints `export K='v'` with
  escapeshellarg(), and only for keys that are valid shell names.
- amportal ran that output through backticks. Backticks split words
  but keep the quotes, so the new output produced
  "export: 'Format'': not a valid identifier". It now uses
  eval "$(gen_amp_conf.php)".
- The `php -r` branch before it is removed: its `php -r >/dev/null`
  check passes no code, always fails, and the branch never ran.

Evidence:
- gen output (W17 probe):
  - HEAD drops the values with spaces and escapes `;`.
  - New: all 243 values are kept, and a $(touch PWNED) value is not
    executed.
- Live (issabel-dev-pbx-1):
  - eval gives AMPBIN=[/var/lib/asterisk/bin], unquoted.
  - `amportal chown`: 0 "not a valid identifier", "Permissions OK".
  - Asterisk active, 24.0.0.
- bash -n and php -l clean.

---

### d124c07f — fix(install): safer odbc.ini writes, reject ';' in AMI values, require Asterisk 13+

fix(install): safer odbc.ini writes, reject ';' in AMI values, require Asterisk 13+

Task T15b of odd/tasks/issabelpbx-el10.md (spec S8; installer and
credentials), deferred fixes [T10], [T13] and [T14c].

- install_odbc_ini() returns 'added', 'unchanged' or 'error' (before,
  false meant either "nothing to do" or "failed", and install_amp
  printed OK after a failure).
  - It writes only when DSNs are missing, through a temp file in the
    same directory plus rename.
  - A new file gets 0640 root:<group>.
  - An existing file keeps its owner, group and mode; a symlink is
    followed.
- An AMI password or user containing ';' or a line break is rejected
  with a clear message and manager.conf is left unchanged. ';' starts
  an Asterisk comment, so the value was silently truncated. This
  applies to apply_conf.sh, install_amp change_ami_password and
  ipbx_manager_conf_edit.
- install_amp requires Asterisk 13 to 24. CDR_PROP(disable), used
  since 16be6cb8, needs >= 12, and the PJSIP-only design needs >= 13.
  It refuses older versions and Business Edition with "Asterisk 13 to
  24 is required"; >= 25 is still refused.

Evidence:
- odbc_test.php: 8 FAIL -> ALL PASS. As root in the container: a new
  file is root:asterisk 640; an existing asterisk:root 644 is kept;
  the live /etc/odbc.ini reports 'unchanged' with its mode kept.
- `;` in the password: HEAD wrote `secret = abc;def`, and install_amp
  accepted a line break. Both are rejected now, with the file
  unchanged. a/b&c\d|e@:?#x is still written literally.
- ver_test.php: 6 FAIL -> ALL PASS over 15 version strings.
- php -l and bash -n clean.

---

### bc030a9b — fix(spec): replace the unowned el8 cron file instead of leaving .rpmnew

fix(spec): replace the unowned el8 cron file instead of leaving .rpmnew

Task T15b of odd/tasks/issabelpbx-el10.md (spec S8), deferred fix
[T10]. On an upgrade from el8, /etc/cron.hourly/issabelPBX already
exists: retrieve_conf wrote it, and no package owns it. So the new
%config(noreplace) file landed as .rpmnew and was never used.

A Lua %pretrans removes the old file only when it is byte for byte
the content retrieve_conf wrote (with or without the #!/bin/sh line
32c27695 added). It never touches a symlink or edited content. It
has to be %pretrans: rpm 4.19 decides on .rpmnew before %pre runs, so
a %pre left only issabelPBX.rpmnew and no working file. Every % in
the Lua patterns is doubled for rpm macro expansion.

Evidence (rpm upgrade simulation in a throwaway issabel/framework:
alma10 container):
- No scriptlet and %pre: both give .rpmnew.
- %pretrans: the new file is installed for both old forms.
- Custom content and a symlink are kept (the new file goes to
  .rpmnew).
- rpmspec -P rc 0.

---

### 4d0c6269 — fix(retrieve_conf): do not link sip.conf when chan_sip is unavailable

fix(retrieve_conf): do not link sip.conf when chan_sip is unavailable

Task T15b of odd/tasks/issabelpbx-el10.md (spec S8, A1), deferred fix
[T15c]. symlink_subdirs links every file of a module's etc/ folder
into /etc/asterisk on every run, so core's sip.conf and
sip_notify.conf stayed linked on Asterisk 21+ and core could not stop
it.

retrieve_conf skips sip.conf and sip_notify.conf when chan_sip is
unavailable (core_chan_sip_available() when loaded, else Asterisk
>= 21 from engine_getinfo). It removes an existing link only when the
link points into the modules directory; regular files and foreign
links are kept.

Evidence (issabel-dev-pbx-1, Asterisk 24.0.0):
- Both links present; after retrieve_conf (rc 0) both are gone.
- A regular sip.conf and a foreign link are kept.
- A re-created stale link is removed again.
- php -l clean.

---

### 908e236d — fix(cdr): reject unsupported CDRDBTYPE and split host:port and unix sockets

fix(cdr): reject unsupported CDRDBTYPE and split host:port and unix sockets

Task T15b of odd/tasks/issabelpbx-el10.md (spec S8, S7c), deferred
fixes [T14a] and [T14v]. The CDR SQL and limit logic are unchanged.

- An unknown CDRDBTYPE gave an undefined index, and postgres mapped
  to pgsql, a driver that isn't vendored. Both are now refused with a
  clear message.
- `mysql` maps to the mysqli driver. The old mysql mapping pointed to
  a driver that isn't shipped, so this is a behaviour change.
- The array DSN passed CDRDBHOST verbatim. A host:port value is split
  into hostspec and port, and unix(/path) into protocol=unix plus
  socket, as libraries/db_connect.php does (a59afba2). A non-numeric
  CDRDBPORT is omitted.

Evidence: dsn_test.php: 6 FAIL per file -> ALL PASS. php -l clean;
PHPCompatibility 0 errors.

---

### 2ae1f9c6 — fix(framework,backup): map CDRDBTYPE mysql to mysqli for the cdrdb connection

fix(framework,backup): map CDRDBTYPE mysql to mysqli for the cdrdb connection

Task T15b of odd/tasks/issabelpbx-el10.md (spec S8), a gap W17
reported outside its surface.

bootstrap.php (when $bootstrap_settings['cdrdb'] is set) and
backup/bin/restore.php built the cdrdb DSN with phptype = CDRDBTYPE
or AMPDBENGINE. Only the mysqli PEAR DB driver is shipped (vendored
libraries/pear), so a value of "mysql", the usual setting on older
installs, made DB::connect fail with "DB Error: not found". Both now
map "mysql" to "mysqli", as cdr/ does since 908e236d. They also split
a host:port CDRDBHOST into hostspec and port when CDRDBPORT is empty.
backup/functions.inc/class.backup.php only reads the resulting
$cdrdb->dsn and needs no change.

Evidence (issabel-dev-pbx-1):
- DB::connect(phptype=mysql) -> "DB Error: not found" (no driver).
  phptype=mysqli loads its driver.
- On this stack CDRDBTYPE comes from issabelpbx_settings (empty, so
  it falls back to AMPDBENGINE=mysqli), so the live cdrdb connection
  worked before and after (cdr rows=70). The failure only affects
  installs whose setting is "mysql".
- php -l clean.

---

### 12f9940f — docs: document the S8 installer, engine and test changes in the README

docs: document the S8 installer, engine and test changes in the README

Task T15 of odd/tasks/issabelpbx-el10.md (spec S8): Asterisk 13 to 24 accepted by install_amp, graceful Asterisk stop under systemd, amportal loading settings with eval and escapeshellarg, the %pretrans cleanup of the el8 cron file, and the new framework/tests scripts.

---

### 2efc1f4a — fix(framework): guard the stop wait loop and tighten an existing odbc.ini

fix(framework): guard the stop wait loop and tighten an existing odbc.ini

Two low-severity regressions found by the T15v verifier in 5f65b289..12f9940f.

issabelpbx_engine: wait_asterisk_stop was called with unquoted
$ASTSTOPTIMEOUT $ASTSTOPPOLLINT. An empty ASTSTOPTIMEOUT (only possible
by hand-editing amportal.conf or the settings table) shifted the
arguments, left the poll interval empty and made the loop spin forever
while calls were up. The call now quotes both arguments, and the
function falls back to 120 s / 2 s for empty or non-numeric values (and
for a 0 poll interval, which also never ended before).
Probe: `T= engine_harness.sh now` went from rc 124 (timeout) to rc 0;
graceful, now, killable, unkillable (rc 1), sysd and sysdstuck unchanged.

libissabelpbx.install.php: install_odbc_ini kept the mode of an existing
/etc/odbc.ini. unixODBC ships it root:root 0644, so it stayed world
readable, contradicting the README ("con modo 0640"). An existing file
now loses its world bits and keeps group read; when its group is root the
group becomes AMPASTERISKGROUP (default asterisk) so res_odbc can still
read it. Probe: "existing 0644: added mode=640"; fresh, unchanged,
symlink, dangling-symlink and no-leftover-tmp cases unchanged.

---

### 8393b295 — fix(framework): amportal start/stop/restart/chown exit 0 on success

fix(framework): amportal start/stop/restart/chown exit 0 on success

call_hook returns 1 when no <name>_hook_* function is defined, which is
how the default "*)" branch of issabelpbx_engine detects an unknown
command. It was also the last command of chown_asterisk, check_asterisk,
run_asterisk, stop_asterisk and kill_amp, so every amportal lifecycle
action exited 1 even when it worked. After 486dbeb8 a stop that really
fails also exits 1, so callers could not tell the two apart.

The five lifecycle hook calls are now "call_hook ... || true"; call_hook
itself keeps its return value for the unknown-command dispatch.

Found by the T15v live run. Checked live in issabel-dev-pbx-1:
amportal restart rc 0 (was 1, Asterisk active, 1 process),
amportal chown rc 0 (was 1), amportal bogus still rc 1 with usage.

---

### 25b3d23a — fix(framework): never leave group write on an existing odbc.ini

fix(framework): never leave group write on an existing odbc.ini

Follow-up to 2efc1f4a from the native review of 12f9940f..8393b295
(finding R1-odbc-group-write). The existing-file mask was 07770, which
kept group write. Combined with the new root -> asterisk group change, a
root:root 0664 odbc.ini would have become writable by the asterisk user,
while root-run ODBC consumers load the Driver/Setup libraries it names.
The mask is now 07750 | 0040: group read only, no world bits.

Probe: "existing 0644 (unixODBC default): added mode=640", no leftover
temp files.

---

### 8ab9a01d — fix: log AMI failure details, fax fallback without AMI and S9 leftovers

fix: log AMI failure details, fax fallback without AMI and S9 leftovers

T16d (S9), five deferred items:

- utility.functions.php: the three sprintf(__("AMI failure details:"),$line)
  calls had no %s, so the details were never logged. They now go through
  ipbx_ami_failure_detail(), which appends the detail to the translated
  label (the msgid has no placeholder in any .po) and masks
  secret/password/passwd/pass values and any AMPMGRPASS literal.
- extensions.class.php addMacroReturns: the noparent NoOp printed a
  possibly stale ${GOSUB_H_CONTEXT}; it now prints ${CONTEXT}.
- fax/functions.inc.php: with AMI down during retrieve_conf, fax_detect()
  found nothing and ext-fax was not generated. New fax_detect_without_ami()
  assumes res_fax (ReceiveFAX, spandsp) on Asterisk >= 18; older, empty
  or unparseable versions keep the old "nothing detected" result, and
  detection with AMI up is unchanged.
- findmefollow/ucp/: removed; dead code with no UCP base class in this
  repo and no references left.
- build/5.0/files/rqlite.php nextId(): compared query() (a decoded array)
  with DB_OK, which could never match; now !DB::isError(). Without APCu
  the id is read from results[0].last_insert_id, and on-demand sequence
  creation also matches a "no such table" message (this driver never
  sets DB_ERROR_NOSUCHTABLE).

Tests: framework/tests/t16d_fixes_test.php (AMI detail + masking, fax
fallback for 13/16/18/20/22/24, empty and unknown versions, AMI up) and
one NoOp assertion in dialplan_engine_test.php. RED observed for the
NoOp, the AMI detail and the fax fallback (against the HEAD fax file);
all three scripts ALL PASS, php -l and PHPCompatibility clean.

---

### 7e6a14ce — fix(cdr): show DB errors and accept unix/IPv6 hosts in the cdrdb DSN

fix(cdr): show DB errors and accept unix/IPv6 hosts in the cdrdb DSN

T16a (S9), deferred items [T14v] "DB errors render as empty CSV/charts"
and [T15v] "IPv6 [::1]:port not split; bootstrap.php ignores unix(...)".

bootstrap.php gains two guarded helpers:
- issabelpbx_db_host_dsn($host) maps a host value to PEAR DB array DSN
  keys: unix(/path) -> protocol=unix, hostspec=localhost, socket=/path;
  [ipv6]:port and [ipv6] lose their brackets; host:port is split as in
  db_connect.php; a plain host (or bare unbracketed IPv6) is kept.
- issabelpbx_cdrdb_dsn($amp_conf) builds the whole cdrdb DSN: CDRDB*
  settings with AMPDB* fallback, mysql -> mysqli, explicit CDRDBPORT wins.
bootstrap's $cdrdb and backup/bin/restore.php now use the second one
(restore had its own copy; bootstrap no longer leaves a global $dsn
holding the password). cdr/install.php and cdr/page.cdr.php use the
host helper instead of their own host:port regex.

cdr/page.cdr.php: new cdr_db_error() shows an escaped message and logs
the PEAR message plus query/native error (never the DSN or credentials)
through issabelpbx_log. The CSV export (no CSV is sent on error), the
call graph and both concurrent-call queries used to swap a DB error for
array() and render empty; the search path now shares the same helper.

Test: framework/tests/cdrdb_dsn_test.php extracts the helpers with the
tokenizer and checks every host form, mysql->mysqli, CDRDBPORT over
host:port and [ipv6]:port, AMPDB* fallback, and that the callers have no
private host:port regex left. RED "2 FAILED" (helpers missing; ipv6 and
unix hosts passed through verbatim with port 3306), GREEN 29 assertions.
db_connect_test and dialplan_engine_test ALL PASS; php -l and
PHPCompatibility clean.

Open: db_connect.php (AMPDBHOST) still only splits host:port.

---

### ca912bae — fix(core): stop exporting AMPDBPASS and AMPMGRPASS as dialplan globals

fix(core): stop exporting AMPDBPASS and AMPMGRPASS as dialplan globals

T16b (S9), deferred item [T15v] "AMPMGRPASS/AMPDBPASS emitted as
dialplan globals, printed in clear text in the Asterisk full log on
every reload". Asterisk logs every [globals] assignment with its value,
so both passwords reached /var/log/asterisk/full on each reload (the
retrieve_conf mask from aa3a6e97 only covered its own output).

core/functions.inc.php: the amp_conf globals list moved into
core_amp_conf_globals(); it drops AMPDBPASS and AMPMGRPASS and filters
any name matching /PASS|SECRET/i. Other names and their order are
unchanged; core_do_get_config() calls it.

The seven AGI readers of those globals now read the password from
/etc/amportal.conf (KEY=value lines with "\ " escapes, rewritten by
retrieve_conf, the format issabel-tts.agi and issabelpbx_engine already
read) through an identical guarded issabelpbx_amportal_setting() block:
- AMPDBPASS: directory/agi-bin/directory.lib.php,
  trunkbalance/agi-bin/sqltrunkbal.php
- AMPMGRPASS: core/agi-bin/dialparties.agi, parking/agi-bin/parkuser.php,
  parking/agi-bin/parkfetch.agi, queues/agi-bin/queue_devstate.agi,
  pbdirectory/agi-bin/pbdirectory
Including /etc/issabelpbx.conf instead would run the full bootstrap and
load php-asmanager.php next to phpagi-asmanager.php. Non-secret DB/AMI
globals (user, host, name, engine) are still exported and read with
get_var. The loader returns '' silently when the file or key is missing
and logs nothing.

Test: framework/tests/core_globals_test.php checks the generated globals
(no password keys, known non-secret keys kept), the loader against a
temp amportal.conf (escapes, last match wins, missing file/key), that
all loader copies are identical, and a repo-wide scan that no AGI or
dialplan reader of the removed globals remains. RED 19 FAIL, GREEN ALL
PASS. Loader checked in issabel-dev-pbx-1 as user asterisk: AMPDBPASS,
AMPMGRPASS and AMPDBUSER equal bootstrap's $amp_conf (values not
printed). dialplan_engine_test and db_connect_test ALL PASS; php -l
clean; PHPCompatibility shows only the pre-existing 0x68 and directory
__construct_* findings. README updated.

---

### 3d49eb66 — fix(framework): validate gen_amp_conf output before amportal evals it

fix(framework): validate gen_amp_conf output before amportal evals it

T16c (S9), the five [T15v-review] deferred items from the native review
of 632ca043/486dbeb8/d124c07f.

gen_amp_conf.php:
- values are trimmed again (base behaviour: escapeshellcmd(trim($v)));
- a newline inside a value is written as '$'\n'' so every setting is
  one line; values with a NUL byte are skipped (escapeshellarg throws a
  ValueError on PHP 8 and would abort mid-output);
- output ends with "# gen_amp_conf.php: end of settings";
- "Forbidden - must be root" and a missing $amp_conf go to stderr with
  exit 1 (they printed to stdout and exited 0).

amportal and issabelpbx_engine: new load_amp_conf_settings() replaces the
plain eval "$(gen_amp_conf.php)". It evals only when the script exits 0,
the last line is the end marker and every other line is empty or matches
  ^export NAME=(TRUE|FALSE|('[^']*'|\\'|\$'\\n')+)$
(exactly what escapeshellarg plus the newline splice produce). Otherwise
it reports the line number (never its content) on stderr and the caller
falls back to sourcing /etc/amportal.conf, as amportal already did when
the script was missing.
amportal now finds gen_amp_conf.php through AMPBIN read from
/etc/amportal.conf as plain text (not sourced), defaulting to
/var/lib/asterisk/bin when missing or not absolute.

issabelpbx_engine stop_asterisk: when asterisk.service has Restart=always
or Restart=on-success, a clean CLI stop would be restarted by systemd, so
the CLI graceful path is skipped and the unit is stopped with systemctl
stop only. Graceful wait, timeout fallback, FATAL exit 1 and
"call_hook || true" are unchanged elsewhere.

libissabelpbx.install.php install_odbc_ini: when the temp file cannot be
created next to the target (directory not writable) an existing writable
odbc.ini is rewritten in place, mode tightened first, chown/chgrp as root
only; result strings and the 0640 / 07750|0040 rules are unchanged.

Tests (new, framework/tests/):
- gen_amp_conf_test.sh runs the real generator under unshare -r against a
  stub config ($( ), backticks, ;, &, newline, ', spaces, NUL) and the
  loader extracted from both scripts, plus polluted stdout, die() text
  and the AMPBIN lookup. RED 22 failures, GREEN 31 assertions.
- engine_stop_test.sh: the verifier's stop harness committed, 9 scenarios
  plus empty timeout. RED 3 (Restart=always/on-success used the CLI
  stop), GREEN.
- odbc_ini_test.php: result strings, modes, read-only directory. RED 4,
  GREEN.
dialplan_engine_test and db_connect_test ALL PASS; bash -n, php -l and
PHPCompatibility clean.

---

### a54e88dc — fix: confirm res_fax_spandsp before assuming fax, keep shell names out

fix: confirm res_fax_spandsp before assuming fax, keep shell names out

Non-blocking findings of the T16v verifier on 25b3d23a..3d49eb66.

fax/functions.inc.php: with AMI down on Asterisk >= 18 the fallback
assumed res_fax + spandsp even on a host without res_fax_spandsp, so a
boot-time retrieve_conf generated ext-fax/ReceiveFAX that a reload with
AMI up would not. fax_detect_without_ami() now takes ASTMODDIR and, when
that directory exists, requires res_fax_spandsp.so in it; an unknown
directory keeps the version-only guess.

gen_amp_conf.php (pre-existing): any shell-valid key from the settings
DB was exported into the root amportal/issabelpbx_engine shell, so a DB
value named PATH, IFS or BASH_ENV changed how root ran (verifier probe
loaded PATH=/evil and BASH_ENV). Names that steer the shell are skipped:
PATH, IFS, ENV, BASH_ENV, BASHOPTS, SHELLOPTS, CDPATH, GLOBIGNORE, PS4,
PROMPT_COMMAND, HOME, SHELL, LD_*, BASH_FUNC_*.

README: describes the validated loader, the AMPBIN lookup, the skipped
names and the Restart=always stop path (it still said eval "$(...)").

Tests: t16d_fixes_test adds module-present/missing cases;
gen_amp_conf_test adds PATH/BASH_ENV/LD_PRELOAD to the stub config and
asserts they are never exported. All framework/tests scripts pass.

---

### 91452553 — fix(framework): Restart= probe without --value, wider shell-name denylist

fix(framework): Restart= probe without --value, wider shell-name denylist

Advisory findings of the S9 native review (3d49eb66, a54e88dc).

issabelpbx_engine: asterisk_unit_restarts_on_clean_exit() used
"systemctl show -p Restart --value", which needs systemd >= 230; on older
systemd the call failed silently and a Restart=always unit took the CLI
stop path again. It now reads "Restart=<value>" and strips the prefix,
which works on every systemd. engine_stop_test stubs now print the
Restart= form.

gen_amp_conf.php: the skipped names also cover BASH_XTRACEFD,
BASH_LOADABLES_PATH, POSIXLY_CORRECT, TMPDIR and the interpreter hooks
PYTHONPATH, PYTHONSTARTUP, PERL5LIB, PERL5OPT and NODE_OPTIONS, which
would reach the children that root amportal starts.
gen_amp_conf_test adds PERL5OPT to the stub config. README updated.

All framework/tests scripts pass.

---

### 8309fc83 — fix(framework): read amportal.conf as data instead of sourcing it as root

fix(framework): read amportal.conf as data instead of sourcing it as root

T17a (S10), deferred items [T16c] "root sources /etc/amportal.conf" and
"amportal:28 eval grep ^LANGUAGE", [T16v-review] "unit_restart global".

/etc/amportal.conf is asterisk:asterisk 0660, yet root amportal and
issabelpbx_engine ran ". /etc/amportal.conf" in five fallback branches
(amportal :84 :89 :99, engine :133 :136) and amportal:28 ran
eval `grep ^LANGUAGE /etc/amportal.conf`, so the asterisk user could make
root run code.

Both scripts now carry an identical load_amportal_conf() parser:
- reads KEY=value lines as written by amportal_generate (unquoted values,
  "\ " for spaces, "\c" read as c) and tolerates hand edits: leading
  blanks, an "export " prefix, blanks around "=", one pair of matching
  quotes (content kept literal), # and ; comment lines, blank lines, CRLF;
- assigns with declare -gx -- NAME plus printf -v, never eval (declare
  "k=v" would treat "(...)" as an array and expand it);
- last duplicate wins; invalid names, lines without "=" and the parser's
  own _acp_* names are reported on stderr by line number only;
- skips the same shell-control names as gen_amp_conf.php, case
  insensitive (the test compares both lists);
- optional name arguments restrict what is loaded (used for LANGUAGE).
The gen_amp_conf loader, fallback order, the -w check, the AMPBIN lookup
and the engine exit codes are unchanged. unit_restart is now local.

Behaviour change: values are no longer shell-expanded, so a hand-edited
"$VAR" stays literal (README notes it).

Test: framework/tests/amportal_conf_parse_test.sh (fixture with $( ),
backticks, ;, a\ b, quotes, comments, CRLF, PATH=/evil, LD_PRELOAD,
bad keys, duplicates; parser copies identical; name list = PHP regex;
end-to-end amportal run under unshare -r). RED 9 assertions at
91452553 (sourcing even aborted on a "; comment" line), GREEN all.
A clean generated file gives identical values with source and with the
parser. gen_amp_conf_test and engine_stop_test still pass.

---

### 4c94f5d5 — fix(framework): unix/IPv6 AMPDBHOST, AGI password diagnostics, odbc.ini restore

fix(framework): unix/IPv6 AMPDBHOST, AGI password diagnostics, odbc.ini restore

T17b (S10), deferred items [T16a] db_connect.php host forms,
[T16v-review] silent AGI loader and non-atomic in-place odbc.ini write.

- New libraries/db_host_dsn.php holds issabelpbx_db_host_dsn() and
  issabelpbx_cdrdb_dsn(), moved unchanged from bootstrap.php (with their
  function_exists guards). db_connect.php runs before bootstrap defines
  anything, so it now loads the library and builds the AMPDB DSN with
  issabelpbx_db_host_dsn($amp_conf['AMPDBHOST']): unix(/path), [ipv6]:port,
  [ipv6], host:port and a plain host all work. Error text and password
  masking are unchanged; for host:port the port is now an int. bootstrap
  loads the library before db_connect.php; cdr and backup restore keep
  calling the helpers after bootstrap. The spec installs the tree with
  cp -a, so no packaging change.
- issabelpbx_amportal_setting() (7 byte-identical AGI copies) now writes
  one stderr line when it returns '': the key and the file, never a value
  ("KEY not loaded: FILE is not readable" / "KEY is empty or not set in
  FILE"). AGI stderr reaches the Asterisk log.
- install_odbc_ini: the in-place fallback (directory not writable) goes
  through install_odbc_ini_write_in_place(), which writes, reads back to
  verify, and writes the original content back when either step fails.
  Result strings and mode rules unchanged; modes stay tightened on
  failure.

Tests: db_connect_test runs each AMPDBHOST form through the real
db_connect.php (RED 3: unix/IPv6 passed through raw, and the raw
unix(...) string even triggered a slow DNS lookup); cdrdb_dsn_test loads
the helpers from the new file and checks every caller loads it first;
core_globals_test covers all 7 loader copies and the stderr diagnostics
via proc_open (RED 4); odbc_ini_test injects a failing and a lying
writer and checks the original comes back (RED 3). All framework/tests
pass; php -l clean; PHPCompatibility only the pre-existing directory
__construct_* warnings.

---

### 4b2b5159 — fix(framework): linear-time amportal.conf parsing, more names kept from root

fix(framework): linear-time amportal.conf parsing, more names kept from root

Non-blocking findings of the T17v verifier on 91452553..4c94f5d5.

load_amportal_conf (identical in amportal and issabelpbx_engine): the
trailing-blank trim removed one character per loop and the unescape
walked the value backslash by backslash, both quadratic; a 16k value
took ~19 s, so a long line in the asterisk-writable amportal.conf could
hang root amportal. The trim is now one regex match (keeping a blank
escaped by a trailing backslash) and "\c" -> c is three global
replacements ("\\" via a \001 placeholder). Verifier probes p1
(injection) and p3 (amportal_generate round-trip) give byte-identical
results before and after; 8000 trailing blanks went from 7.5 s to
0.009 s.

Skipped names (shell list and the gen_amp_conf.php regex, kept equal):
also PHPRC, PHP_INI_SCAN_DIR, GCONV_PATH, OPENSSL_CONF, PYTHONHOME,
PERL5DB, RUBYOPT, NODE_PATH, FUNCNEST, BASH_COMPAT, BASH_ARGV0,
EXECIGNORE, TMOUT, HISTFILE. PHP_INI_SCAN_DIR with auto_prepend_file
would run code in every PHP script root starts (verifier probe p2);
EXECIGNORE=* made every later command "not found".

Test: amportal_conf_parse_test adds 20000 trailing blanks plus 5000
escaped backslashes in <= 3 s (RED with the old parser, GREEN now).
All framework/tests pass.

---

### 5e79852e — fix(framework): escape amportal.conf values written into issabelpbx.conf

fix(framework): escape amportal.conf values written into issabelpbx.conf

Pre-existing issue reported by the T17v verifier. When /etc/issabelpbx.conf
is missing, issabelpbx_engine's write_issabelpbxconf() generated it by
pasting AMPDBUSER/AMPDBPASS/AMPDBHOST/AMPDBNAME/AMPDBENGINE/AMPWEBROOT
(read from the asterisk-writable amportal.conf) between PHP single
quotes. A ' in any of them turned the rest of the value into PHP code
that root later includes through bootstrap.

New php_single_quoted() escapes \ and ' for a PHP single-quoted string;
every pasted value goes through it.

Test: amportal_conf_parse_test writes the file with AMPDBUSER="u'x" and
a password carrying '; touch(...); and a trailing backslash, includes it
and checks both values come back literally and nothing ran (RED with the
previous engine, GREEN now). All framework/tests pass.

---

### bdacd3e1 — feat(sipsettings): default PJSIP UDP port to 5060 when chan_sip is absent

feat(sipsettings): default PJSIP UDP port to 5060 when chan_sip is absent

S11, product decision taken in the session: "5060 sin chan_sip".
PJSIP used 5066 because chan_sip historically held 5060; on Asterisk 21+
chan_sip does not exist, so phones and trunks had to be pointed at 5066.

core/functions.inc.php: new core_pjsip_default_bindport() returns '5060'
when core_chan_sip_available() is false (Asterisk >= 21, or chan_sip not
loaded according to AMI) and '5066' otherwise (Asterisk <= 20 with
chan_sip, or AMI down where chan_sip is assumed). It replaces the
hard-coded default in:
- core_do_get_config pjsip transport generation ($bindport_df), used
  only when pjsipsettings has no bindport;
- sipsettings/install.php: the bindport row inserted on a new install
  (an existing row is never changed, so upgrades keep their port);
- sipsettings/functions.inc.php defaults and page.pjsipsettings.php
  form default (with a '5060' fallback if core is not loaded).

Test: framework/tests/pjsip_port_test.php covers Asterisk 24, 21 (even
with AMI reporting chan_sip), 20 with/without chan_sip, 20 with AMI down
and an unknown version, and that the four old defaults are gone. RED 9
failures on the previous code, GREEN ALL PASS; all framework/tests pass.
README documents the default and that stored ports win.

---

### 18b7a34f — feat(cidlookup,dynroute): run MySQL sources through a mysqli AGI

feat(cidlookup,dynroute): run MySQL sources through a mysqli AGI

S12, product decision taken in the session: "Reemplazar con un AGI".
The MySQL sources of cidlookup and dynroute used MYSQL() from app_mysql,
which does not exist on Asterisk 21+, so they were skipped with a NoOp.
MYSQL(Connect ...) also put the source password in the dialplan and the
full log, and pasted ${CALLERID(num)} into the SQL unescaped.

New framework/amp_conf/agi-bin/issabelpbx-mysql-lookup.php, called as
AGI(issabelpbx-mysql-lookup.php,<cidlookup|dynroute>,<id>,<target>):
- sets fetchid=0, validates module, numeric id and target
  (CALLERID(name) or CDR(userfield) for cidlookup, dynroute for dynroute);
- reads the asterisk DB login from /etc/amportal.conf (the shared,
  byte-identical issabelpbx_amportal_setting() block) and the host form
  through issabelpbx_db_host_dsn() from AMPWEBROOT's db_host_dsn.php;
- loads the source row by id and connects with mysqli using the stored
  host, user, password, database and charset (3 s connect, 5 s read
  timeout, mysqli_report off);
- replaces the placeholders each module supported ([NUMBER], and for
  dynroute [INPUT], [DID], [NAME]) and any ${...}/$[...] expression with
  the channel value from GET FULL VARIABLE, escaped with
  real_escape_string;
- writes the first column of the first row to the target, fetchid=1;
- on any error sets only fetchid=0, logs one VERBOSE line without the
  password and exits 0 so the call continues.
It speaks AGI through a small client of its own: phpagi's parser splits
on spaces and "=", which would mangle a caller ID like x' OR '1'='1.

cidlookup: the mysql case emits only the AGI call (caching and the
setvariable choice unchanged); dynroute: Set(fetchid=0) + AGI, keeping
__DYNROUTE_<res> and the GotoIf. The app_mysql availability helpers and
NoOps are removed. ext_mysql_* classes stay in extensions.class.php.
Escaping protects quoted placeholders ('[NUMBER]'); an unquoted
placeholder in a stored query is still the administrator's SQL (README).

Tests: framework/tests/mysql_lookup_test.php covers the generated
dialplan (AGI call, no MYSQL(, no password), query building with a
hostile caller ID, and the AGI flow with stubs; integration case runs
with MYSQL_LOOKUP_TEST_DSN. RED "FAILED: 11", GREEN OK. core_globals
test includes the new loader copy. All framework/tests pass; php -l and
PHPCompatibility clean.

---

### 9f66ed0d — fix(agi): read lookup channel values base64-encoded

fix(agi): read lookup channel values base64-encoded

Non-blocking findings of the T19v verifier on 5e79852e..18b7a34f.

issabelpbx-mysql-lookup.php read each ${...} placeholder with GET FULL
VARIABLE and parsed the one-line "200 result=1 (value)" reply. Asterisk
does not escape that reply, so a channel value containing a newline cut
the value short and left the rest to be read as the next command's
reply (verifier probe P13): a crafted value could change another
placeholder's value. Values are now requested as
${BASE64_ENCODE(<expression>)} and decoded in PHP (func_base64 is a core
module; an undecodable reply counts as empty), so the reply is always a
single safe token.

core/functions.inc.php: core_pjsip_default_bindport() was placed between
core_chan_sip_available()'s docblock and that function; the docblocks
are back with their functions (no code change).

Test: mysql_lookup_test asserts channel values are only read through
${BASE64_ENCODE(...)} and that a value with a newline and ")" reaches the
query intact and escaped (RED 4 with the previous AGI, GREEN OK). All
framework/tests pass.

---

### a48d89de — fix: GUI errors on an empty PBX, lookup password fields, test DSN case

fix: GUI errors on an empty PBX, lookup password fields, test DSN case

Findings of the T19v live run (all pre-existing except the test).

- framework/tests/mysql_lookup_test.php: the optional integration case
  passed "SELECT '[NUMBER]'" straight to build_query(), which only
  expands ${...}, so with MYSQL_LOOKUP_TEST_DSN set it failed; it now
  goes through issabelpbx_mysql_lookup_template('cidlookup', ...).
- extensionsettings: with no extensions the page returned HTTP 500
  (uksort()/uasort() on undefined arrays) and then warned about the
  undefined $sub_heading; both arrays start empty and the closing tag
  is only appended when a section exists.
- queues: foreach over core_users_list(), which returns null with no
  users (two places); cast to array.
- dynroute_do_edit(): a new route was inserted with the undefined $name
  (empty displayname, "Undefined variable $name"); uses the escaped
  $displayname.
- cidlookup: a GET with action=add created an empty source (19 warnings
  and a fatal); add now requires POST.
- cidlookup and dynroute edit pages showed the stored MySQL password in
  a type="text" field (cidlookup without escaping); both are now
  type="password" with autocomplete="new-password", cidlookup escapes
  the value.

Checked live in issabel-dev-pbx-1 (no extensions): extensionsettings,
queues, cidlookup action=add (GET), dynroute: HTTP 200, 0 new PHP log
lines, no cidlookup row created. All framework/tests pass.

---

### 4aa2c33f — fix(framework): root amportal runs only root-owned copies in /usr/libexec

fix(framework): root amportal runs only root-owned copies in /usr/libexec

S13, user decision "Copias de root en /usr/libexec": root amportal ran
issabelpbx_engine and gen_amp_conf.php from AMPBIN
(/var/lib/asterisk/bin), which the asterisk user can write, so that user
(e.g. through the web GUI) could make root run its code.

- issabelPBX.spec installs issabelpbx_engine and gen_amp_conf.php to
  %{_libexecdir}/issabelpbx (root:root 0755) and lists them in %files;
  install_amp's install_root_libexec() refreshes those copies (copy +
  rename) for source-tree installs and uses that engine itself.
- amportal runs only /usr/libexec/issabelpbx/issabelpbx_engine (clear
  error and exit 1 when missing, no AMPBIN fallback). gen_amp_conf.php
  requires /etc/issabelpbx.conf and bootstrap.php (asterisk-writable),
  so it runs as AMPASTERISKUSER via run_as_asterisk (runuser, or
  su -s /bin/sh); its output still goes through the validated loader.
  The AMPBIN lookup from 3d49eb66 is gone.
- gen_amp_conf.php accepts root or the AMPASTERISKUSER uid (default
  asterisk) and rejects anyone else; output format unchanged.
- issabelpbx_engine (root):
  - PIDOF is fixed to pidof instead of coming from the settings;
  - it no longer moves $AMPBIN/amportal over $AMPSBIN/amportal as
    root:root (that let asterisk replace /usr/sbin/amportal), it warns;
  - hooks in AMPBIN are announced, not sourced;
  - admin subcommands (module_admin, issabelpbx_setting, mysql with
    quoted arguments, unlock's php -r) run as the asterisk user; unlock no
    longer runs PHP output in backticks and passes the session id as
    $argv[1].
- README: new "Lo que ejecuta root" section.

Tests: new root_layout_test.sh (38 assertions: libexec paths, spec
%files ownership, run_as_asterisk argv, no AMPBIN engine/hook/move);
gen_amp_conf_test for the new user rule; amportal_conf_parse_test's
end-to-end run fails if the AMPBIN stub engine runs. RED 38 / 1 / 2,
GREEN all; all framework/tests pass. rpmspec not available here; the
live run builds the RPM.

---

### dc1ae2af — fix(framework): root sources engine hooks only when root owns them

fix(framework): root sources engine hooks only when root owns them

S13 follow-up. The engine sources issabelpbx_engine_hook_* files from
its own directory. From /usr/libexec/issabelpbx that is root-owned, but
the AMPBIN copy of the engine can still be run by root (module_admin
setPerms -> issabelpbx_engine chown), and there it sourced hooks the
asterisk user can write (dahdiconfig installs its hook in AMPBIN).

Decision (L57): a hook is sourced by root only when root owns it and it
is not group- or world-writable; otherwise it is reported on stderr and
skipped. Non-root runs are unchanged. A package that needs a hook
(dahdiconfig) installs it as root next to /usr/libexec/issabelpbx's
engine, as the comment already says.

The glob no longer goes through `ls` and the path is quoted.
root_layout_test: as (namespaced) root a 0666 hook is skipped and a 0644
root-owned one loads; all framework/tests pass.

---

### d6d5949c — fix(framework): allowlist the setting names root amportal accepts

fix(framework): allowlist the setting names root amportal accepts

Blocker B1 of the T20v verifier on a48d89de..dc1ae2af. Since 4aa2c33f
gen_amp_conf.php runs as asterisk, and it includes /etc/issabelpbx.conf
and bootstrap.php, which asterisk can write: its output is controlled by
the asterisk user. load_amp_conf_settings only checked the line shape
(export NAME='...') before eval as root, and the list of forbidden names
lived only inside gen_amp_conf.php, so a hostile but well-formed output
exported LD_PRELOAD, BASH_ENV, PATH or ISSABELPBX_CONF to root
(probe p1). A DB row or amportal.conf line named ISSABELPBX_CONF also
pointed write_issabelpbxconf at any root path (pre-existing, probe p2).

Decision (L58): an allowlist, enforced in the shell where root consumes
the settings. New ipbx_setting_name_allowed() (identical in amportal and
issabelpbx_engine) accepts AMP*/AST* names (upper case) plus the few
others the engine and the dahdiconfig hook read (DAHDI*LOC, DAHDIEXEC,
DYNAMICHINTS, IPBXDBUGFILE, MOHDIR, SESSDIR, LANGUAGE). Both loaders
use it:
- load_amp_conf_settings evals each validated line on its own and only
  for allowed names;
- load_amportal_conf skips names that are not allowed (the denylist
  check stays).
ISSABELPBX_CONF, FORCE_AMPORTAL_CONF, PIDOF, PATH, LD_* etc. can no
longer come from settings.

run_as_asterisk (verifier N1): AMPASTERISKUSER comes from those settings
too, so the target must now own /etc/amportal.conf (or be "asterisk"
before the file exists) and must not have gid 0.

Tests: gen_amp_conf_test feeds a well-formed hostile output (LD_PRELOAD,
BASH_ENV, PATH, ISSABELPBX_CONF, PIDOF, AMPOK) — RED on the previous
amportal, GREEN now (only AMPOK set, PATH kept); amportal_conf_parse_test
checks the allowlist on amportal.conf; fixtures renamed to AMP* keys;
root_layout_test refuses another AMPASTERISKUSER without amportal.conf.
All 12 framework/tests pass.

---

### 6ef281dc — fix(core): no warning when the inbound route being opened does not exist

fix(core): no warning when the inbound route being opened does not exist

T20v live walk: opening display=did&extdisplay=<missing DID> logged
"Undefined variable $destination" and "explode(): Passing null" at
page.did.php:233 (pre-existing). The direct-DID link check now explodes
an empty string when there is no destination. Checked live: HTTP 200,
0 new issabelpbx.log lines.

---

### ba4c96fd — fix(install): stop when the root-owned libexec engine cannot be installed

fix(install): stop when the root-owned libexec engine cannot be installed

Advisory R4-002 of the native review of 4aa2c33f: install_amp ignored
install_root_libexec()'s result, so a failed mkdir/copy into
/usr/libexec/issabelpbx let the install continue and the next exec of
the libexec engine failed silently. It is now fatal(), since amportal
refuses to run without those copies. root_layout_test passes.

---

### 0248e093 — fix(install): drop to asterisk for module code, allowlist chown paths

fix(install): drop to asterisk for module code, allowlist chown paths

S14 (decided under L56): finish the root/asterisk boundary left in T20.

install_amp / libissabelpbx.install.php (root, from the RPM %post):
- module_admin install/enable/checkdepends, retrieve_conf, the seven
  issabelpbx_setting calls and the #include touch now run as the
  asterisk user through install_run_as_user() (setsid -w runuser, no
  shell; refuses a missing user or uid/gid 0). They executed module
  install.php and bootstrap from the asterisk-writable web root as root;
  the #include touch was a root shell injection from asterisk-writable
  /etc/asterisk/*.conf.
- install_modules copies as root (lchown/lchgrp), runs the libexec
  engine chown before and after the asterisk-user module_admin steps.
- chmod/grep/rm -Rf no longer build unescaped shell strings; amportal
  chown / a r are replaced by the libexec engine; the issabelpbx_conf and
  cronmanager classes are included from the root-owned source tree.
module_admin setPerms: runs /usr/libexec/issabelpbx/issabelpbx_engine
chown, and only as root (it ran the asterisk-writable AMPBIN engine).

issabelpbx_engine chown_asterisk: targets come from settings, so each
resolved path must be under an allowlist built from the defaults the
code uses (/etc/asterisk, /var/lib/asterisk, /usr/share/asterisk,
/var/spool/asterisk, /var/log/asterisk, /run/asterisk, /var/run/asterisk,
below /var/www, /var/lib/php/session, /tmp/issabelpbx_debug.log); never
/, /etc, /usr, /var. Owner names are validated (a group like
"asterisk /etc" added an argument). chown -R -P / -h never follow
symlinks; single-file chmods and remove_dangling_links' find -L run as
asterisk.

run_as_asterisk (amportal and engine, byte-identical, now tested): setsid
-w detaches the asterisk process from root's terminal (no TIOCSTI); a
pty was rejected because it would turn \n into \r\n in the parsed
gen_amp_conf output. Refuses to run without setsid.

README: "Lo que ejecuta root" covers installation and permissions.

Tests: new install_privilege_test.sh (60 assertions: no root
module_admin/issabelpbx_setting, setPerms engine path, chown_asterisk
with ASTETCDIR=/etc, AMPWEBROOT=/ etc. refused via stubbed argv,
setsid). RED 50 + 8 (root_layout) on ba4c96fd, GREEN all; all
framework/tests pass; php -l, bash -n and PHPCompatibility clean.
Remaining root writes into asterisk-owned trees (recursive_copy,
voicemail.conf, msgfmt without setsid) are listed in the plan.

---

### c7ab1814 — fix(install): close root injection and symlink writes found by the verifier

fix(install): close root injection and symlink writes found by the verifier

T21v verifier on ba4c96fd..0248e093 (no blockers in S14; these were
pre-existing except N1/N2, decided under L56):

- P1 (high) amp_mkdir(): ran exec("chown -R $runas_uid:$runas_gid
  $directory") and mkdir -p unescaped; install_amp passes
  ASTSPOOLDIR/monitor, which comes from the asterisk-writable
  asterisk.conf/amportal.conf, so asterisk could run a root command on
  the next RPM upgrade (verifier probe p4). New amp_mkdir_chown() runs
  chown -R -P with escapeshellarg; mkdir arguments are escaped.
- P2 (high) voicemail.conf: root copy() of the asterisk-owned template
  over a possibly planted (dangling) symlink wrote anywhere; the copy now
  runs as asterisk (cp --remove-destination via install_run_as_user).
- P3 modules dir: root chown() of AMPWEBROOT/admin/modules followed a
  symlink (could hand /etc to asterisk); now lchown and only when it is
  not a symlink.
- N1 ipbx_chmod_r: chmod -R follows a symlink named on the command line,
  so resolving with readlink -f and then chmod as root raced a swapped
  directory; the chmod -R g+w now runs as the tree's owner via
  run_as_asterisk.
- N2 spec: util-linux (runuser, setsid) and coreutils are Requires(post),
  since %post's install_amp needs them.

Tests: install_privilege_test adds a live amp_mkdir probe with a
";touch" directory name, plus voicemail/modules checks — RED 4 on the
previous install code, GREEN; all 13 framework/tests pass; verifier
probe p4 now "injected command ran: false".

---

### 08fb2fa8 — fix(install): framework session dir in the chown allowlist, DB password off argv

fix(install): framework session dir in the chown allowlist, DB password off argv

T21v live run findings:
- chown_asterisk warned and skipped /var/lib/php/session-asterisk, the
  Issabel framework's PHP session directory (php.d/issabel.ini,
  issabel-framework.spec); it is now in the allowlist.
- %post ran install_amp --dbpass="$MYSQL_ROOTPWD", so the MariaDB root
  password showed in ps for the whole install (pre-existing). The spec
  passes it as IPBX_INSTALL_DBPASS in the environment; install_amp reads
  and clears it (putenv) and --dbpass still overrides it.
install_privilege_test covers both; all framework/tests pass.

---

### c6bf157c — fix(install): root no longer writes through asterisk-controlled paths

fix(install): root no longer writes through asterisk-controlled paths

S15 (decided under L56): the remaining root file operations of the RPM
%post install into asterisk-owned trees, which follow symlinks the
asterisk user can plant.

- recursive_copy() queues its operations and runs them once per call as
  the asterisk user (new install_file_ops worker): each file goes to an
  O_EXCL temp file renamed over the destination, so a planted symlink is
  replaced, never followed; --make-links still makes links. Root writes
  amportal only when the real AMPSBIN is /usr/sbin, /usr/local/sbin or
  /sbin with root-owned, non-writable components (install_root_sbin_dir).
- amp_mkdir() creates directories as asterisk (amp_mkdir_root for the
  interactive install-path questions); the module and _cache dirs, the
  --update-links copies, asterisk.conf, ASTETCDIR/version (0444) and the
  manager.conf read/write in change_ami_password go through the same
  helpers. The source-tree modules/_cache stays root's.
- compile_gettext's msgfmt, the AMPBIN tool chmod, apply_conf.sh (it
  included the AMPWEBROOT bootstrap and rewrote manager.conf through
  links with cp -p / cat >), the #include grep and the uninstall rm run
  as asterisk via install_step (no shell on root's side).
- upgrades/2.10.1, 2.11.0.47, 2.12.0.0 (upgrades from < 2.12.0.0)
  include issabelpbx_conf.class.php from the root-owned source tree, not
  AMPWEBROOT; 2.10.1's manager.conf read/write use the helpers.
- Return codes: issabelpbx_setting (incl. AMPMGRPASS), module_admin and
  file steps record failures (install_error); install_finish() makes
  install_amp exit 1 when any step failed instead of printing OK.

Behaviour change: amp_conf/sounds now lands in ASTDATADIR/sounds (it
went to /sounds) and no empty /htdocs is created.

Tests: new install_file_ops_test.sh (30 assertions, root probes under
unshare -r: no write through planted links, errors counted, amp_mkdir
does not follow a link) — RED 29 on 08fb2fa8 (root copy() overwrote a
file outside the tree), GREEN; install_privilege_test updated; all 14
framework/tests pass; php -l and PHPCompatibility clean. The real
root→asterisk drop is verified by the live RPM upgrade + fresh install.

---

### 52d90fbb — fix(install): root writes only amportal into AMPSBIN, no exit-0 dies

fix(install): root writes only amportal into AMPSBIN, no exit-0 dies

T22v verifier on 08fb2fa8..c6bf157c (no blockers):
- N1: recursive_copy decided "root writes this" from
  realpath(dirname(dst)) for every file, so an asterisk-owned dir
  (e.g. AMPBIN) symlinked to /usr/local/sbin made root install
  retrieve_conf, module_admin, issabelpbx_engine... there, root-owned
  and first in root's PATH. The root path now applies only to
  amp_conf/sbin/amportal and only when the destination resolves to the
  real AMPSBIN.
- N2: the two "modules directory" failures used die(), which exits 0
  and skipped install_finish(); they now record an error and exit 1.
  The uninstall path calls install_finish() before printing success.
install_file_ops_test covers both; all framework/tests pass.

---

### c357b110 — fix(install): root creates the first webroot dir on a fresh install

fix(install): root creates the first webroot dir on a fresh install

T22v live run, blocker: on a fresh install the asterisk file-ops worker
could not create AMPWEBROOT/admin, because systemd-tmpfiles
(/usr/lib/tmpfiles.d/httpd.conf) resets /var/www/html to root:root 0755
at every boot; the GUI was never installed (upgrades passed only because
admin/ already existed).

install_file_ops() now calls install_root_prepare_parent() for every
destination before starting the worker: when the first missing component
sits in a directory only root can write (root-owned, not group/world
writable, not a symlink), root creates that single directory (0755) and
lchowns it to the install user; deeper levels stay with the worker. This
is safe because asterisk cannot write the parent, so nothing can be
swapped there. Shared or symlinked parents are left to the worker.

install_file_ops_test: under unshare -r only rootonly/admin is created
(not deeper, not under a 0777 parent, not through a symlink); all
framework/tests pass. Live fresh-install check follows.

---

### f7625efe — fix(install): file-ops worker keeps shared PHP extensions

fix(install): file-ops worker keeps shared PHP extensions

Correction for native review finding R4-worker-php-n-json on c6bf157c:
the asterisk file-ops worker ran php -n, which drops shared extensions;
on PHP builds where json is shared the worker would crash and every
install file operation would be reported as not done. It now loads the
root-owned php.ini/php.d and only clears auto_prepend_file and
auto_append_file. (On PHP 8 json is always built in; the live run on
PHP 8.5 passed with -n.)

---

### cba30504 — fix(install): keep locally changed configs on upgrade, AMPMGRPASS off argv

fix(install): keep locally changed configs on upgrade, AMPMGRPASS off argv

S16 (decided under L56), from the T22v live run.

Every RPM upgrade re-runs install_amp, and recursive_copy overwrote
every shipped file: the "previous shipped" md5 map came from
upgrades/<db version>.md5, which exists only for 2.10.1 and 2.11.0, so
the map was always empty. res_mysql.conf and cbmysql.conf were replaced
by templates with an empty DB password (wiping firstboot's values) and
~130 .old_<date> backups piled up per upgrade in /etc/asterisk and the
web module copies.

- recursive_copy: amp_conf/astetc files (except *_additional.conf, which
  retrieve_conf regenerates) get RPM-style noreplace semantics: an
  existing file that differs from what the previous install shipped is
  kept and the new version is written once to <file>.ipbxnew; an
  unmodified file is updated; a missing one is created (fresh install
  unchanged). *_custom.conf are never touched. The destination md5 is
  read by the asterisk worker (new md5 op, regular files only). The
  .old_<date> backups are gone everywhere.
- install_amp keeps the shipped md5s in upgrades/installed-config.md5
  (saved only when no file op failed; ignored by git) and lists the kept
  files once. On the first upgrade without that map every differing
  astetc file is kept (conservative). --force-overwrite works again (the
  copy step used to reset $check_md5s).
- AMPMGRPASS: install_set_manager_password() runs
  `issabelpbx_setting AMPMGRPASS -`, which reads the value from stdin, so
  the password is no longer in argv/ps. issabelpbx_setting's root
  re-exec line now uses escapeshellarg.
- voicemail: voicemail_vmops_defaults() defaults attach/saycid/envelope/
  delete to 'no' before extract() (undefined $vmops_* warnings).
README documents the upgrade behaviour.

Tests: new install_config_noreplace_test.sh (22 checks: kept files,
.ipbxnew, no .old_, md5 map, map-less first upgrade, --force-overwrite,
module copies, AMPMGRPASS via stdin) RED 17 → GREEN; new
voicemail_vmops_test.php RED 2 → GREEN; existing tests updated; all 16
framework/tests pass; php -l, bash -n, PHPCompatibility clean.

---

### 289b694e — fix(install): a fresh install replaces Asterisk's sample configs

fix(install): a fresh install replaces Asterisk's sample configs

T23v verifier blocker B1 on cba30504: with no md5 map (always the case
on a fresh install) every existing /etc/asterisk file that differed from
the shipped one was kept as "locally modified". The Asterisk package's
sample manager.conf and modules.conf therefore stayed in place: no
[admin] AMI user, no #include of the *_additional.conf files.

install_amp sets $install_config_fresh when the IssabelPBX DB is empty
(--installdb inserting the standard rows) or has no version; for a file
with no previous record, install_config_overwrite() then replaces it.
Upgrades keep the noreplace behaviour.

Also (verifier N4): the spec removes framework/upgrades/
installed-config.md5 from the build root, so a stray copy in a build
tree is never packaged.

install_config_noreplace_test: "fresh install over Asterisk sample
configs" RED on cba30504, GREEN; all 16 framework/tests pass.

---

### bca33d33 — fix: voicemail mailbox options without the radios, indications.conf not kept

fix: voicemail mailbox options without the radios, indications.conf not kept

T23v live run findings:
- voicemail_mailbox_add(): a client that does not post the
  attach/saycid/envelope/delete radios got "Undefined variable",
  "Undefined array key 1" and explode(null) messages and wrote broken
  options ("1001 => 1001,name,,,=") to voicemail.conf. Each option now
  takes the posted "key=yes|no" value or defaults to "no", and stored
  options without "=" are skipped.
- indications.conf is regenerated by core (general_generate_indications),
  so install_amp listed it as "kept" with a meaningless .ipbxnew on every
  upgrade; it is excluded from noreplace like *_additional.conf.
Tests: voicemail_vmops_test and install_config_noreplace_test extended;
all framework/tests pass.

---

### 9a926a99 — docs(modernization): program scaffolding, full inventory and static baseline

docs(modernization): program scaffolding, full inventory and static baseline

- 12 mandatory docs + README per mission section 13
- INVENTORY: 1921 versioned files classified, 82 top-level trees
- MODULE_AUDIT matrix generated for all trees
- static baseline: php -l 571/571 OK on PHP 8.5.12; PHPCompatibility 8.3-8.5 = 3E/22W in 14 files, classified into TECHNICAL_DEBT (TD-1..TD-10)

---

### 1abc4c90 — fix(core): write sip tos as decimal to clear hex-numeric-string error

fix(core): write sip tos as decimal to clear hex-numeric-string error

The '0x68' literal in the pre-1.4-only sip_general branch is a string
written to sip.conf, but PHPCompatibility 8.3-8.5 flags it as a removed
hexadecimal numeric string. Same value, decimal form; branch is dead on
Asterisk >= 1.4 (target: 24).

Verified: php -l OK; phpcs scoped exit 0; dialplan_engine_test.php ALL PASS.

---

### 5b4a083c — fix(pear): document track_errors ini_set as proven no-op on PHP >= 8.0

fix(pear): document track_errors ini_set as proven no-op on PHP >= 8.0

Vendor line left intact: ini_set('track_errors') does nothing since the
directive was removed in PHP 8.0 (floor 8.3 / target 8.5), but the sniff
cannot know that. Comment + phpcs:ignore make the accepted vendor debt
explicit instead of restructuring PEAR internals.

Verified: php -l OK; db_connect_test.php ALL PASS; repo-wide
PHPCompatibility now 1E+22W (remaining error is the accepted TD-3/E3).

---

### d8fee299 — docs(modernization): close static audit phase, record blocker fixes

docs(modernization): close static audit phase, record blocker fixes

- Explorer risk map integrated: chan_sip fully gated, ext_macro emits
  Gosub only, dead emitters with zero callers (TD-11), module tiers
- ASTERISK24_COMPATIBILITY produced; TECHNICAL_DEBT TD-1..TD-16
- Static phase results: phpcs 3E+22W -> 1E+22W; php -l 571/571 OK

---

### baaef10d — docs(modernization): close static blocker phase (Fase 3), record regression harness

docs(modernization): close static blocker phase (Fase 3), record regression harness

- full framework/tests harness 11/11 PASS as program regression baseline
- TD-7 closed verified (debug_backtrace sites mutate nothing; sniff heuristic false positive)
- delivery decision recorded: chained PRs by area (human choice); DAHDI/TD-13 still open
- Fase 4 opened: deep audit of remaining 61 trees running in background

---

### 20cc47e6 — docs(modernization): full module tiers (82/82) and security audit SEC-1..SEC-10

docs(modernization): full module tiers (82/82) and security audit SEC-1..SEC-10

Deep audit second pass found 7 real vulnerabilities (shell injection via
inbound caller-id in fax, path traversal + shell in music MoH uploads,
SQLi + AMI secret reflection in manager, AMI newline chaining in
asterisk-cli, shell injection in callback/dictate/timeconditions) plus
dead-tech (motif) and dialplan injection (writequeuelog). SECURITY_AUDIT
records vectors and the 5-writer remediation wave with disjoint surfaces.

---

### 69a7dd01 — fix(security): neutralize caller-id shell injection in fax (SEC-1, CWE-78)

fix(security): neutralize caller-id shell injection in fax (SEC-1, CWE-78)

Replace quote-only STRREPLACE/REPLACE blacklisting with an Asterisk
FILTER() whitelist (A-Za-z0-9 +.():@_<>-) on the generated System() line,
mirrored by fax_sanitize_callerid() in PHP. Attacker-controlled inbound
caller-id can no longer inject shell metacharacters; legit caller-ids
stay readable. Collapsed the dead pre-1.4 branch.

Verified: RED 17 failed -> GREEN 22 PASS; phpcs 8.3-8.5 scoped exit 0;
full harness 21/21 PASS. Runtime FILTER() semantics -> Fase 6 lab.

---

### 5d351d25 — fix(security): validate MoH uploads, escapeshellarg exec args (SEC-2, CWE-78+CWE-22)

fix(security): validate MoH uploads, escapeshellarg exec args (SEC-2, CWE-78+CWE-22)

music_validate_filename() whitelist (alnum/space/dot/hyphen/underscore,
<=100, no separators) guards uploaded names; destination paths built from
the validated name; all 6 exec() calls escapeshellarg()-quoted; rm -rf
interpolations replaced with @unlink() of validated paths; deletefile
basename()-guarded.

Verified: RED->GREEN 30 PASS; phpcs scoped exit 0; full harness 21/21.

---

### ab85dbe0 — fix(security): manager SQLi + secret escaping, CLI newline strip (SEC-4/5)

fix(security): manager SQLi + secret escaping, CLI newline strip (SEC-4/5)

manager_get/manager_del now bind the name as a PEAR DB '?' placeholder
(same mechanism manager_add already used); every secret/name HTML echo
goes through manager_html_escape() (ENT_QUOTES). asterisk-cli strips
CR/LF via cli_sanitize_command() before the AMI Command action; two dead
no-echo htmlspecialchars statements removed (zero behavior change).

Verified: RED 14 failed -> GREEN 23 PASS; phpcs scoped exit 0; harness 21/21.
Follow-up filed: deny/permit fields still reflected unescaped (SEC-11).

---

### 89b33670 — fix(security): System() arg whitelists in callback/dictate/timeconditions (SEC-6/7/8)

fix(security): System() arg whitelists in callback/dictate/timeconditions (SEC-6/7/8)

Two-layer fix per module: PHP whitelist helpers at generation time for
admin-set literals, Asterisk FILTER() around runtime-resolved values
(caller CID, ASTDB, DICTEMAIL/NAME); SLEEP forced to digits; DICTEMAIL
charset-stripped + FILTER_VALIDATE_EMAIL at storage.

Verified: RED 6 failed -> GREEN 19 PASS; phpcs scoped exit 0; harness 21/21.
Follow-ups filed: DICTFILE/DICTFMT and recordings RECFILE (SEC-12).

---

### b812542a — fix(security): dialplan arg sanitizer, ConfBridge flip, motif gate (SEC-3/9/10)

fix(security): dialplan arg sanitizer, ConfBridge flip, motif gate (SEC-3/9/10)

writequeuelog sanitizes DB-sourced QueueLog/NoOp args against
dialplan-specials; conferences flips ASTCONFAPP to ConfBridge when
app_meetme is unavailable (mirrors retrieve_conf auto-flip, one-shot
warning); motif gates Motif/ emission behind a chan_motif availability
check with an admin notice (chan_motif removed in Asterisk 21+) and
hardens all 9 unserialize() sites with allowed_classes=false.

Verified: RED->GREEN 27 PASS; phpcs scoped exit 0; harness 21/21.
Lab check pending: ASTCONFAPP flip convergence with paging (Fase 6).

---

### 954b3871 — docs(modernization): record SEC wave results and follow-up findings

docs(modernization): record SEC wave results and follow-up findings

SEC-1..SEC-10 -> corrected with RED->GREEN tests (5 commits); harness
now 21/21 runners; phpcs stable at 1E+22W (accepted vendor). New
follow-ups filed: SEC-11 (deny/permit escaping), SEC-12 (DICTFILE/
DICTFMT + recordings RECFILE shell candidates), SEC-13 (fax ASCII
whitelist limitation, documented). Runtime validation of the wave ->
Fase 6 lab.

---

### e4e4af34 — fix(security): escape manager deny/permit output (SEC-11, CWE-79)

fix(security): escape manager deny/permit output (SEC-11, CWE-79)

Route the remaining stored-value echoes (deny/permit) through
manager_html_escape() like name/secret already are; test now renders the
real edit page with a hostile row and pins the escaped attributes.

Verified: RED 2 failed -> GREEN 32 PASS; phpcs scoped exit 0;
dialplan/db_connect suites ALL PASS.

---

### ba9b830f — refactor(dialplan): remove four verified-dead emitters (TD-11)

refactor(dialplan): remove four verified-dead emitters (TD-11)

Delete ext_deadagi, the five ext_mysql_* classes, ext_meetmeadmin and
ext_sipremoveheader from extensions.class.php (111 lines, zero callers
proven by grep per class). Generator output for live paths is
byte-identical (dialplan_engine_test ALL PASS). The phpagi
exec_sipaddheader helper was NOT deleted: dialparties.agi and
directory.agi call it live (TD-30 migration filed). DeadAGI( and MYSQL(
emissions are gone from the generator.

Verified: new dead_api_removal_test 25 PASS; full harness 22/22;
phpcs: modified file clean, no new findings.

---

### 4bce9bbb — fix(security): sanitize dictate DICTFILE/DICTFMT and recordings RECFILE (SEC-12)

fix(security): sanitize dictate DICTFILE/DICTFMT and recordings RECFILE (SEC-12)

Dataflow audit: DICTFILE comes from caller DTMF (Read), DICTFMT from
ASTDB written by a crafted-able POST, recordings RECFILE from the DB via
recordings_add/set_file where the intended str_replace('..') guard was
dead code (never assigned). Fix follows the 89b33670 two-layer pattern:
dictate_safe_filename()/dictate_safe_format() + FILTER() on both shell
interpolations (including the sink inside audio-email.pl's caller line);
recordings_safe_filename() at storage + FILTER() at the rm sink; dead
guard replaced by a live sanitize call. Safe-by-construction values
(AMPUSER, fcode_pass, *77 internal paths) documented, untouched.

Verified: RED 7 failed -> GREEN 32 PASS; phpcs scoped exit 0;
full harness 22/22. Edge: names needing shell-escaping now reject at
storage with an explicit error (intended trade-off).

---

### dbb995ab — fix(dialplan): migrate AGI SIPAddHeader calls to HASH(__SIPHEADERS) (TD-30/SEC-14)

fix(dialplan): migrate AGI SIPAddHeader calls to HASH(__SIPHEADERS) (TD-30/SEC-14)

dialparties.agi and directory.agi set Alert-Info/arbitrary headers via
exec_sipaddheader() (chan_sip-only; no-op on Asterisk 24). Both phpagi
twins gain set_sipheader() (EXEC Set HASH(__SIPHEADERS,h)=v) and
set_alertinfo() routes through it; dialparties packs a guarded
b(func-apply-sipheaders^s^1) into the dialopts it builds, so every
macro-dial normdial/huntdial Dial applies the inherited hash.
exec_sipaddheader() retained as documented chan_sip-only legacy API.

Verified: new agi_sipheaders_migration_test 33 asserts RED(14 FAIL)->
GREEN; full harness 23/23; phpcs: no new findings. Live INVITE/ring
cadence validation -> Fase 6 lab.

---

### 99fe25a9 — docs(modernization): close Wave SEC-2 (SEC-11/12, TD-11, TD-30)

docs(modernization): close Wave SEC-2 (SEC-11/12, TD-11, TD-30)

SEC-11..14 corrected with tests; dead guard in recordings replaced;
SIPAddHeader AGI migration landed; harness 23/23 runners; phpcs stable
1E+22W. All security work now pending only runtime validation (Fase 6).

---

### 97fd2fb4 — test(framework): E_ALL include sweep harness for all modules (Fase 4)

test(framework): E_ALL include sweep harness for all modules (Fase 4)

94 files (20 framework bootstrap set + 74 module functions.inc.php)
loaded in isolated php -d error_reporting=E_ALL children with faithful
bootstrap stubs; NEEDS-RUNTIME fatal-on-connect files excluded from the
gate; vendor findings reported but non-gating.

First run: exit 1 with 2 live findings (findmefollow:568,
ringgroups:437 undefined array keys) — the acceptance baseline for the
upcoming fix waves. db_connect.php:1004 E_USER_ERROR deprecation is
known-accepted vendor (TD-3).

---

### 4ae26a43 — fix(ivr): destination-update table typo and parameterized lookups (TD-31/SEC-15)

fix(ivr): destination-update table typo and parameterized lookups (TD-31/SEC-15)

ivr_change_destination() UPDATEd 'ivr_entires' (typo) and silently
never applied destination changes; parameterize ivr_get_details/
ivr_recordings_usage/ivr_check_destinations with ? placeholders
(admin-reachable SQLi via extdisplay), following ivr_save_details
style with IsError handling.

---

### 4e593052 — fix(queues): PHP 8 cron TypeError and positional-arg escapes (TD-32/36/39)

fix(queues): PHP 8 cron TypeError and positional-arg escapes (TD-32/36/39)

in_array had needle/haystack reversed -> TypeError during retrieve_conf
with cron_random weekly/annually queues; comma-escape of member display
names is now assigned at both member sites (positional member= args);
qregex semicolon escape assigned (QREGEX dialplan).

---

### ba6a712c — fix(findmefollow): GotoIf label, pjsip toggle hints, config guard (TD-33/35)

fix(findmefollow): GotoIf label, pjsip toggle hints, config guard (TD-33/35)

Malformed '$[${PRIORITY}+2])}' label meant calls already carrying
ALERT_INFO took the wrong branch and __ALERT_INFO got clobbered;
fmf-toggle per-device hints now include pjsip (BLF keys on PJSIP-only);
FOLLOWME_AUTO_CREATE include-time read isset-guarded (E_ALL gate).

---

### 0e578271 — fix(paging): whisper/spy paging reaches PJSIP devices (TD-34)

fix(paging): whisper/spy paging reaches PJSIP devices (TD-34)

SPAGE branch skipped everything not sip; accept pjsip after an
in-AGI PJSIP_ENDPOINT() existence check via GET VARIABLE (same
mechanism as the existing DEVICE_STATE call), preserving skip
semantics for stale devices without needing AMI.

---

### d644c3a7 — fix(voicemail): imap guard writes and dead switch removal (TD-37)

fix(voicemail): imap guard writes and dead switch removal (TD-37)

Second guard condition now tests imappassword (was a duplicated
imapuser check) so empty imappassword= lines are never written;
delete the unreachable 35-line switch after voicemail_get_title()'s
early return.

---

### 47dd2a86 — fix(ringgroups): isset guard for EXTENSION_LIST_RINGGROUPS (TD-38/E_ALL gate)

fix(ringgroups): isset guard for EXTENSION_LIST_RINGGROUPS (TD-38/E_ALL gate)

---

### f39fb88b — fix(meetme): option-pruning typo in ext_meetme (TD-40)

fix(meetme): option-pruning typo in ext_meetme (TD-40)

$stra[$i] -> $str_array[$i]: options mixing vars and literals no
longer drop literal characters (reproduced live by the new test:
'ConfBridge(777,${PIN},,)' dropped 'ac').

---

### eda11fdb — test(callpath): pin Phase-4 call-path fixes (41 assertions)

test(callpath): pin Phase-4 call-path fixes (41 assertions)

Source-level and helper-level pins for all 13 findings: table name,
in_array order + TypeError pin, GotoIf label, pjsip branches, assigned
escapes, imap guard, dead switch, parameterized ivr queries, meetme
pruning, E_ALL guards. RED 29 FAIL -> GREEN 41 PASS.

---

### f0f2390c — docs(modernization): record Fase 4-A results, E_ALL gate and deferred follow-ups

docs(modernization): record Fase 4-A results, E_ALL gate and deferred follow-ups

13 call-path fixes (ivr/queues/findmefollow/paging/voicemail/ringgroups/
extensions.class.php) with 41-assertion suite; E_ALL include gate now
exit 0 over 94 files; harness 25/25; phpcs stable. Adjacent SQL
interpolation sites filed as SEC-16/TD-41 (F4-B, non-blocking per user
directive); runtime validation queue for Fase 6 lab.

---

### 4edb2c0c — fix(ivr): parameterize remaining SQL sites (SEC-16/TD-41)

fix(ivr): parameterize remaining SQL sites (SEC-16/TD-41)

ivr_change_destination (UPDATE dest=?) and ivr_delete (both DELETEs)
move to ? binding + IsError checks; ivr_save_entries DELETE bound too,
dropping the escapeSimple on the id that the INSERT binds (it
double-escaped quoted inputs; helper test pins raw binding of
O'Brien-style values).

---

### 4f80a680 — fix(findmefollow): parameterize destinations/usage SQL + guard (SEC-16/TD-41)

fix(findmefollow): parameterize destinations/usage SQL + guard (SEC-16/TD-41)

change_destination, check_destinations (IN() via array_fill),
recordings_usage and destinations move to ? binding + IsError;
FOLLOWME_AUTO_CREATE read at :531 isset-guarded like :568.

---

### 90042856 — fix(paging): parameterize page-group lookup (SEC-16/TD-41)

fix(paging): parameterize page-group lookup (SEC-16/TD-41)

paging_get_config page_number query via getCol(?); note:
paging_get_devs() (:735) keeps its escapeSimple guard, filed as TD-42.

---

### 061108d1 — test(callpath): extend suite to 78 assertions (F4-B)

test(callpath): extend suite to 78 assertions (F4-B)

37 new pins: placeholder presence, hostile-input binding via stub $db
(captured SQL + params, never interpolated), :531 guard, queue iface
safe-by-construction pins; f1 needle updated to the new parameterized
form preserving the table-name regression.

---

### ecbf8c11 — docs(modernization): close Wave F4-B, record DAHDI version research

docs(modernization): close Wave F4-B, record DAHDI version research

SEC-16/TD-41 corrected (78-assert suite); harness 25/25; E_ALL gate 0.
TD-13 now carries the DAHDI decision data: upstream final release is
dahdi-linux-complete 3.4.0+3.4.0 (Jun 2024, Asterisk 22/24 need 3.x),
3.4.0 needs 6.x-kernel backports, Openvox fork ships current builds,
EPEL 10 does not package it -> keep/drop decision remains with the
human; if kept, own RPM goes through the M10 pipeline.

---

### af0f845e — build(dahdi): patch series building dahdi-linux 3.4.0 on modern kernels

build(dahdi): patch series building dahdi-linux 3.4.0 on modern kernels

Working series (buildroot 0001,0003-0006 + ours 7000,7100) that takes a
clean dahdi-linux-3.4.0 tarball to a full build on kernel 7.3.4 / gcc 16
(exit 0, 33 .ko). 7000: kbuild >=6.3 dropped .o_shipped support ->
materialize the vpmadt032 blob explicitly, exclude it from objtool and
make the closed-source loader opt-in (VPMADT032_LOADER=y; no ENDBR under
IBT). 7100: opvxa1200 wrote its DAHDI_SPAN_OPS define into EXTRA_CFLAGS
which modern kbuild ignores -> ccflags-y, unconditional (dahdi >=3.x
always has span_ops). pr77 kept under patches/reference (conflicts, docs
only). Validates the DAHDI half of TD-13 for the M10 RPM pipeline.

---

### d35bca4d — docs(modernization): DAHDI patch package validated and recorded (TD-13 mitigated)

docs(modernization): DAHDI patch package validated and recorded (TD-13 mitigated)

patches/dahdi-3.4.0-modern-kernels/ builds dahdi-linux 3.4.0 on kernel
7.3.4/gcc 16 (exit 0, 33 .ko) from a clean tarball. Remaining: EL10
kernel-devel revalidation in the M10 container, dahdi-tools, runtime
with real hardware, and the keep/drop hardware decision.

---

### 13fd79b3 — fix(sql): bind the last escapeSimple sites (TD-42/F4-C)

fix(sql): bind the last escapeSimple sites (TD-42/F4-C)

paging_get_devs and findmefollow_get move to ? placeholders + IsError
die (sql() wrapper cannot bind). findmefollow_get's  UPDATE was
worse than TD-42 recorded: grptime, pre_ring and needsconf were
interpolated completely unescaped from astdb-derived values; all five
columns now bind. escapeSimple remains only on AMI astdb writes.

Verified: callpath suite 41->82 asserts ALL PASS; full harness 25/25;
E_ALL gate exit 0; phpcs scoped clean.

---

### 02eb68e7 — docs(modernization): close Wave F4-C (TD-42), queue deep-audit integration

docs(modernization): close Wave F4-C (TD-42), queue deep-audit integration

findmefollow_get's  UPDATE interpolated grptime/pre_ring/
needsconf unescaped (astdb-derived) - all five columns now bind.
callpath suite 82 asserts; harness 25/25; E_ALL gate 0. Two background
deep audits running (8 unreviewed trees + 6 MEDIUM-tier modules).

---

### c0443a2b — fix(modules): restore drawListMenu signature and parameterize CRUD (tier-3)

fix(modules): restore drawListMenu signature and parameterize CRUD (tier-3)

customerdb/inventorydb pages used the legacy 6-arg drawListMenu call:
undefined $skip, suppressed Add button, dead rnav links -> remapped to
the modernized framework signature. extract($_REQUEST) removed with
explicit isset defines; all CRUD queries bind via ? placeholders +
IsError die; null-row ?? guards and htmlspecialchars on echoed
name/delURL.

Verified: tier_wave_db_fixes_test 50 asserts RED(37)->GREEN; full
harness 27/27; E_ALL gate 0; phpcs scoped clean.

---

### be45a416 — fix(modules): phpagiconf AMI credential wipe and asternicivr PHP 8 fatal (tier-3)

fix(modules): phpagiconf AMI credential wipe and asternicivr PHP 8 fatal (tier-3)

phpagiconf: the GUI never had the asmanager user/secret fields, so every
save wrote empty AMI credentials into phagi.conf breaking AGIs; restored
the two form fields (folded into the combined asmanager string) and made
update() keep stored values on empty input - credentials cannot be
blanked via the GUI by design. CRUD moves to ? binding.
asternicivr: page.asternic.php called asternicivr_get_details() which
upstream commit b97c524a deleted together with its table -> PHP 8 fatal
white screen; replaced with an explicit admin notice pointing at the
replacement setting IVR_REGISTER_OPTIONS_ASTERNIC (degrade path; the
dead form carried an unescaped REQUEST_URI echo and is gone).

Verified: tier_wave_pages_fixes_test 24 asserts RED(16)->GREEN; harness
27/27; E_ALL gate 0; phpcs clean.

---

### da332fed — fix(superfecta): parameterize SQL, validate sources, quote command sinks (tier-3)

fix(superfecta): parameterize SQL, validate sources, quote command sinks (tier-3)

ajax.inc.php and getConfig/processors SQL move to ? placeholders;
$_REQUEST['source'] whitelisted against installed source modules before
include/instantiation; every exec/proc_open dynamic argument
escapeshellarg'd; Send_to_YAC CNAM (remote data) whitelist-sanitized at
the sink; disabled-scheme ordering now executes the query it builds
($sql2 bug).

Verified: superfecta_fixes_test 44 asserts; full harness 30/30; E_ALL
gate 0; phpcs no new findings.

---

### 914d584a — fix(backup): refuse tarball restore hooks by default, quote command sinks (tier-3)

fix(backup): refuse tarball restore hooks by default, quote command sinks (tier-3)

Restore hooks read from the restored tarball were exec'd verbatim (RCE
via crafted backup): now refused unless restore.php runs with explicit
--allow-restore-hooks (logged refusal; GUI/warm-spare restores refuse by
design). --items entries validated (relative, charset, no ..) and
escapeshellarg'd at the tar sink with an empty-list guard. ps/tar/
mysqldump/ssh/scp sinks escapeshellarg their dynamic args; empty-dump
DivisionByZeroError guarded; astdb unserialize hardened (allowed_classes
false; the object-bearing --opts payload left alone deliberately).

Verified: backup_fixes_test 84 asserts RED(54)->GREEN; full harness
30/30; E_ALL gate 0; phpcs no new findings.

---

### 96e5433e — fix(modules): tts switch fall-through, cidlookup SQL, digium conf sanitization (tier-3)

fix(modules): tts switch fall-through, cidlookup SQL, digium conf sanitization (tier-3)

issabel-tts.agi engine switch was missing break: elevenlabs fell through
to azure/google/polly/custom (up to five execs per synthesis, last
without --text) -> one engine per call now; dynamic exec args
escapeshellarg'd; tts_get_config sanitizes dialplan text (CR/LF folded,
quotes/commas stripped) and tts_getdestinfo reads tts_description.
cidlookup CRUD parameterized (? + IsError die). digium_phones conf
writes sanitized (CR/LF, #, ;, leading [) so admin names cannot inject
res_digium_phone directives.

Verified: tts_cid_digium_fixes_test 72 asserts RED(44)->GREEN; full
harness 30/30; E_ALL gate 0; phpcs no new findings.

---

### dc389a16 — docs(modernization): Phase 4 complete - tier-3 and MEDIUM module waves recorded

docs(modernization): Phase 4 complete - tier-3 and MEDIUM module waves recorded

SEC-17..22 corrected (customerdb/inventorydb, phpagiconf, superfecta,
backup RCE, tts, cidlookup/digium); TD-43..53 functional fixes recorded;
harness 30/30 with 8 new suites; E_ALL gate 0. Phase 5 deferred backlog
(TD-53/SEC-23); next: Phase 6 runtime validation on the docker lab.

---

### 028e05ba — docs(modernization): real TEST_PLAN - 6 levels, acceptance criteria per scenario

docs(modernization): real TEST_PLAN - 6 levels, acceptance criteria per scenario

Static/unit levels already Verified (30-runner harness, E_ALL gate).
Integration/functional levels: I1-I6 integration checks, 5 call-path
audit scenarios (A1-A5), the mission's 17 PBX scenarios and web level,
each with method and acceptance criteria; known non-runtime blocks
listed (DAHDI HW, external SIP).

---

### fa21aafc — docs(modernization): Phase 6 runtime evidence - clean install smoke 27/27 on Asterisk 24

docs(modernization): Phase 6 runtime evidence - clean install smoke 27/27 on Asterisk 24

install_amp completes (~5 min first boot), admin login + extensions
page OK, retrieve_conf regenerates with zero removed-API matches, Gosub/
FILTER/__SIPHEADERS present, dialplan reload clean. Smoke timing issue
documented (needs install-wait gate in docker workspace).

---

### 961a56a8 — docs(modernization): delivery recorded - 4 stacked area PRs (#1-#4)

docs(modernization): delivery recorded - 4 stacked area PRs (#1-#4)

(cherry picked from commit 2643f0448749def76a4ba67014ac8e539b7a5eb2)

---

### cab09c76 — docs(modernization): I2/I6 verified - idempotent retrieve, E_ALL runtime findings (TD-54), packaging gap (TD-55)

docs(modernization): I2/I6 verified - idempotent retrieve, E_ALL runtime findings (TD-54), packaging gap (TD-55)

---

### 15b7432f — docs(modernization): scenarios A1-A5 verified at runtime; TD-56 discovered

docs(modernization): scenarios A1-A5 verified at runtime; TD-56 discovered

---

### eaf0d687 — docs(modernization): I2/I6 verified + mission scenario matrix (8 verified, 9 pending with method)

docs(modernization): I2/I6 verified + mission scenario matrix (8 verified, 9 pending with method)

---

### b1e629ab — docs(modernization): register/auth scenarios attempted - documented pending with debug method

docs(modernization): register/auth scenarios attempted - documented pending with debug method

---

### 39f725e3 — docs(modernization): delivery merged to main (ff bca33d33..b1e629ab), program state 0.6.0

docs(modernization): delivery merged to main (ff bca33d33..b1e629ab), program state 0.6.0

---

### c456df3e — docs(modernization): register/auth scenarios blocked by lab infra - method, XMLs and fix documented

docs(modernization): register/auth scenarios blocked by lab infra - method, XMLs and fix documented

---

### f338ea9e — docs(modernization): scenarios 1/16 pending - sipp digest auth needs trace_msg debug (method+infra saved)

docs(modernization): scenarios 1/16 pending - sipp digest auth needs trace_msg debug (method+infra saved)

---

### cd7cc707 — docs(modernization): scenarios 1/16 blocked by shared-lab concurrency (TD-57) - rig saved

docs(modernization): scenarios 1/16 blocked by shared-lab concurrency (TD-57) - rig saved

---

### c505b113 — docs(modernization): MIGRATION_GUIDE - install/upgrade/migration procedures with validated guards

docs(modernization): MIGRATION_GUIDE - install/upgrade/migration procedures with validated guards

---

### 9e147371 — build(dahdi): EL10 6.12 kernel support - from_timer wrapper backport + reproducible build test

build(dahdi): EL10 6.12 kernel support - from_timer wrapper backport + reproducible build test

EL10 6.12 backported the from_timer->timer_container_of rename (below the
6.16 version gate that buildroot 0006 guards), so dahdi-linux 3.4.0 failed
with implicit from_timer declarations in wcte13xp/wcte12xp/wcte43x/
wctc4xxp/xpp. Patch 7200 backports the kernel.h hunk of upstream 276c914
(RHEL_VERSION_GE(9,8) guard; EL10 = 2563). Adds the reproducible EL10
build test (fresh container + tarball + full series -> make modules).

Verified: fresh extract + 8-patch series -> exit 0, 33 .ko on
kernel-devel 6.12.0-264.16.1.el10_3 x86_64_v2. BUILD-ONLY: runtime card
probe/dahdi_cfg requires real hardware (TD-13 runtime pending).

---

### e09dd6ce — docs(modernization): DAHDI EL10 build verified (TD-13 build mitigated)

docs(modernization): DAHDI EL10 build verified (TD-13 build mitigated)

---

### 584151d5 — docs(modernization): runtime suite blocked by shared-lab churn (TD-57 amplified) - dedicated compose project designed

docs(modernization): runtime suite blocked by shared-lab churn (TD-57 amplified) - dedicated compose project designed

---

### 2a18a4c2 — docs(modernization): ARCHITECTURE - layers, dialplan engine, dual DB, AMI/AGI, lab topology

docs(modernization): ARCHITECTURE - layers, dialplan engine, dual DB, AMI/AGI, lab topology

---

### f5737786 — docs(modernization): dedicated-stack battery final - runtime matrix 10/17 verified, CDR ODBC persistence confirmed

docs(modernization): dedicated-stack battery final - runtime matrix 10/17 verified, CDR ODBC persistence confirmed

---

### 569bbbb2 — docs(modernization): scenarios 1/16 pending - res_pjsip identify+REGISTER 403 without challenge needs source-level debug

docs(modernization): scenarios 1/16 pending - res_pjsip identify+REGISTER 403 without challenge needs source-level debug

---

### d2c9a292 — docs(modernization): register/auth final debug state - 403 without challenge, investigation clues saved

docs(modernization): register/auth final debug state - 403 without challenge, investigation clues saved

---

