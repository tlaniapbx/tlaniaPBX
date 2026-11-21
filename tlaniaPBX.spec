Name:           tlaniaPBX
Version:        2.12.0
Release:        26
Summary:        tlaniaPBX

License:        GPL-2.0-or-later AND GPL-3.0-or-later AND AGPL-3.0-or-later AND AGPL-3.0-only
URL:            https://github.com/tlaniapbx/tlania-distro
Source0:        tlaniaPBX-2.12.0.tar.gz
BuildArch:      noarch

BuildRequires:  bash php-cli
# D5: tlaniaPBX continúa la línea de versiones del paquete anterior y lo reemplaza
Obsoletes:      issabelPBX < 2.12.0-24
Provides:       issabelPBX = %{version}-%{release}
# Asterisk se compila desde código fuente en el destino (ningún RPM lo provee);
# install_amp comprueba en la instalación que haya un Asterisk 1.6-24 en ejecución.
# dnf en EL10 no puede resolver requires de archivos /bin o /sbin: requerir paquetes.
# Los streams de MariaDB 11.x (p. ej. mariadb11.8 en EL10) solo proveen mariadb-server-any.
Requires:       /usr/bin/mysql, (mariadb-server or mariadb-server-any)
Requires:       php php-cli php-mysqlnd php-mbstring php-pear php-process php-xml
Requires:       perl-Digest-MD5 perl-URI perl-libwww-perl perl-LWP-Protocol-https
Requires:       sox mpg123
# fax2mail convierte los faxes recibidos a PDF con tiff2pdf/gs; libtiff-tools está
# en CRB en EL10, así que son dependencias débiles (se instalan si están disponibles)
Recommends:     ghostscript libtiff-tools
# Text to speech (módulo tts, motor "flite"): festival no se distribuye en
# EL10; flite viene de EPEL 10 (verificado de extremo a extremo en Asterisk 24)
Recommends:     flite
# CDR/CEL llegan a asteriskcdrdb mediante res_odbc (cdr_adaptive_odbc, cel_odbc);
# install_amp agrega los DSN a /etc/odbc.ini
Requires:       unixODBC mariadb-connector-odbc
# runuser, usado por /etc/cron.hourly/tlaniaPBX
Requires:       util-linux
# killall, pidof/pgrep, msgfmt, sudo -u, crontab
Requires:       psmisc procps-ng gettext sudo cronie diffutils
# %%posttrans puede ejecutar install_amp de inmediato
Requires(posttrans): procps-ng gettext sudo php-cli php-mysqlnd php-pear php-process util-linux coreutils sed
# PEAR DB 1.12.3 va incluido en framework/amp_conf/htdocs/admin/libraries/pear
# (no hay paquete php-pear-DB en EL10).

%undefine __brp_mangle_shebangs
%define debug_package %{nil}

%description
tlaniaPBX

%prep
%setup -q

%build

%install
mkdir -p %{buildroot}/usr/src/tlaniaPBX
cp -a * %{buildroot}/usr/src/tlaniaPBX
# versión exacta del paquete para la oferta de código fuente del pie de la GUI (sección 13 de la AGPL-3.0, T6.11)
echo '%{version}-%{release}' > %{buildroot}/usr/src/tlaniaPBX/PACKAGE-VERSION
# estado de instalación por host (install_amp lo escribe al instalar), nunca se empaqueta
rm -f %{buildroot}/usr/src/tlaniaPBX/framework/upgrades/installed-config.md5

mkdir -p  %{buildroot}/etc/logrotate.d/
cp        %{buildroot}/usr/src/tlaniaPBX/build/5.0/files/tlaniapbx.logrotate  %{buildroot}/etc/logrotate.d/
chmod 644 %{buildroot}/etc/logrotate.d/*

# Planificador cron horario de TlaniaPBX. retrieve_conf se ejecuta como asterisk y no puede
# crearlo en /etc/cron.hourly; este es el archivo que solía escribir.
mkdir -p %{buildroot}/etc/cron.hourly
cat > %{buildroot}/etc/cron.hourly/tlaniaPBX <<'CRONEOF'
#!/bin/sh
# Planificador cron de TlaniaPBX (instalado por el paquete tlaniaPBX)
[ -x /var/lib/asterisk/bin/tlaniapbx-cron-scheduler.php ] || exit 0
exec runuser -u asterisk -- /var/lib/asterisk/bin/tlaniapbx-cron-scheduler.php
CRONEOF
chmod 755 %{buildroot}/etc/cron.hourly/tlaniaPBX

# Copias propiedad de root de los scripts que ejecuta amportal (como root: el motor; como el
# usuario asterisk: gen_amp_conf.php). Las copias en AMPBIN (/var/lib/asterisk/bin)
# que escriben install_amp y las actualizaciones de módulos son escribibles por el usuario asterisk,
# así que root nunca las ejecuta.
mkdir -p %{buildroot}%{_libexecdir}/tlaniapbx
install -m 0755 framework/amp_conf/bin/tlaniapbx_engine %{buildroot}%{_libexecdir}/tlaniapbx/tlaniapbx_engine
install -m 0755 framework/amp_conf/bin/gen_amp_conf.php %{buildroot}%{_libexecdir}/tlaniapbx/gen_amp_conf.php
# Conversor de dispositivos chan_sip a PJSIP para migraciones (se ejecuta como asterisk, ver su cabecera)
install -m 0755 framework/amp_conf/bin/sip2pjsip %{buildroot}%{_libexecdir}/tlaniapbx/sip2pjsip
# Ejecutor de los hooks post-install-amp.d (como root, tras cada install_amp correcto): otros
# paquetes dejan ahí lo que necesita el directorio web ya creado (p. ej. el SSO de tlania-pbx)
install -m 0755 build/5.0/files/post-install-amp %{buildroot}%{_libexecdir}/tlaniapbx/post-install-amp
install -d -m 0755 %{buildroot}/usr/share/tlania/post-install-amp.d
# El motor carga hooks como root solo desde su propio directorio propiedad de root; la
# copia que dahdiconfig escribe en AMPBIN es escribible por asterisk y nunca se carga.
install -m 0755 dahdiconfig/bin/tlaniapbx_engine_hook_dahdiconfig %{buildroot}%{_libexecdir}/tlaniapbx/tlaniapbx_engine_hook_dahdiconfig

%pretrans -p <lua>
-- Upgrades from el8: retrieve_conf used to write /etc/cron.hourly/tlaniaPBX
-- itself (owned by no package). Being %%config(noreplace) here, that old file
-- would stay and the packaged one would land as .rpmnew, so remove the old
-- file when it is exactly what retrieve_conf wrote (with or without the
-- "#!/bin/sh" line). This must be %%pretrans: rpm decides the .rpmnew before
-- %%pre runs. Lua, because no shell may exist yet on a fresh install.
local f = "/etc/cron.hourly/tlaniaPBX"
if posix.access(f, "f") and not posix.readlink(f) then
  local h = io.open(f, "r")
  if h then
    local c = h:read("*a")
    h:close()
    local cmd = "sudo %%-u asterisk /[^%%s]*/tlaniapbx%%-cron%%-scheduler%%.php\n?$"
    if c and (c:match("^" .. cmd) or c:match("^#!/bin/sh\n" .. cmd)) then
      os.remove(f)
    end
  end
end

%post
chmod 644 /etc/logrotate.d/tlaniapbx.logrotate

%posttrans
# install_amp (a manual step in install-el10/05-tlaniapbx.md before) needs a running Asterisk
# and MariaDB and the whole transaction installed (/etc/tlania.conf comes from
# tlania-framework), so it runs here, once per install or upgrade transaction. Otherwise
# (image build, installer, services stopped, or install_amp failed) it is deferred to first
# boot with the /installamp marker: tlania-firstboot runs it then. Idempotent: --installdb
# only loads the schema into an empty asterisk database. install_amp compiles the .po files
# into the asterisk-owned web root, never into the root-owned /usr/src/tlaniaPBX.
# rpm runs this as root in the caller's environment: the path seams of
# tests/install_amp_posttrans_test.sh are honoured only with TLANIA_SCRIPTLET_TEST=1
if [ "${TLANIA_SCRIPTLET_TEST:-}" = 1 ]; then
    IPBX_SRC=${IPBX_SRC:-/usr/src/tlaniaPBX}
    IPBX_MARKER=${IPBX_MARKER:-/installamp}
    TLANIA_CONF=${TLANIA_CONF:-/etc/tlania.conf}
    IPBX_SIP2PJSIP=${IPBX_SIP2PJSIP:-/usr/libexec/tlaniapbx/sip2pjsip}
    IPBX_POST_HOOKS=${IPBX_POST_HOOKS:-/usr/libexec/tlaniapbx/post-install-amp}
else
    IPBX_SRC=/usr/src/tlaniaPBX IPBX_MARKER=/installamp TLANIA_CONF=/etc/tlania.conf
    IPBX_SIP2PJSIP=/usr/libexec/tlaniapbx/sip2pjsip
    IPBX_POST_HOOKS=/usr/libexec/tlaniapbx/post-install-amp
fi
ipbx_defer() {
    echo "$1, installation process has been skipped (first boot runs it: $IPBX_MARKER)"
    touch "$IPBX_MARKER"
}
if ! pgrep -x asterisk >/dev/null 2>&1; then
    ipbx_defer "asterisk is not running"
# MariaDB >= 10.5 se ejecuta como mariadbd; los servidores anteriores como mysqld
elif ! pgrep -x 'mariadbd|mysqld' >/dev/null 2>&1; then
    echo "asterisk is up and running"
    ipbx_defer "mariadb is not running"
else
    echo "asterisk is up and running"
    echo "mariadb is up and running"
    echo "perform installation"
    MYSQL_ROOTPWD=$(sed -n 's/^mysqlrootpwd=//p' "$TLANIA_CONF" 2>/dev/null | head -n 1)
    # mediante el entorno, solo cuando hay contraseña: un argumento --dbpass se ve en ps
    unset IPBX_INSTALL_DBPASS
    [ -n "$MYSQL_ROOTPWD" ] && export IPBX_INSTALL_DBPASS="$MYSQL_ROOTPWD"
    if "$IPBX_SRC/framework/install_amp" --dbuser=root --installdb --scripted --language=en; then
        rm -f "$IPBX_MARKER"
        # Asterisk 21+ has no chan_sip: devices still stored as tech=sip (an upgraded or restored
        # Tlania) get no endpoint. sip2pjsip --upgrade logs the dry run in
        # /var/log/asterisk/sip2pjsip-<date>.log, converts only when there is something to convert
        # and leaves skipped ids on the dashboard; a second run does nothing. Never fails the
        # transaction.
        if [ -x "$IPBX_SIP2PJSIP" ]; then
            runuser -u asterisk -- "$IPBX_SIP2PJSIP" --upgrade \
                || echo "sip2pjsip --upgrade failed: see /var/log/asterisk/sip2pjsip-*.log"
        fi
        # hooks of other packages that need the web root install_amp just created (the SSO
        # file of tlania-pbx, whose %%post ran before it existed); never fails the transaction
        if [ -x "$IPBX_POST_HOOKS" ]; then
            "$IPBX_POST_HOOKS" || echo "post-install-amp hooks failed"
        fi
    else
        ipbx_defer "install_amp failed"
    fi
fi
:


%files
/usr/src/tlaniaPBX/
%config(noreplace) /etc/logrotate.d/tlaniapbx.logrotate
%config(noreplace) %attr(0755,root,root) /etc/cron.hourly/tlaniaPBX
%dir %attr(0755,root,root) %{_libexecdir}/tlaniapbx
%attr(0755,root,root) %{_libexecdir}/tlaniapbx/tlaniapbx_engine
%attr(0755,root,root) %{_libexecdir}/tlaniapbx/gen_amp_conf.php
%attr(0755,root,root) %{_libexecdir}/tlaniapbx/sip2pjsip
%attr(0755,root,root) %{_libexecdir}/tlaniapbx/post-install-amp
%dir %attr(0755,root,root) /usr/share/tlania/post-install-amp.d
%attr(0755,root,root) %{_libexecdir}/tlaniapbx/tlaniapbx_engine_hook_dahdiconfig

%doc

%changelog
* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-26
- New /usr/libexec/tlaniapbx/post-install-amp: after every successful install_amp (%%posttrans
  and the install_amp deferred to the first boot by tlania-firstboot) it runs, as root, the
  hooks in /usr/share/tlania/post-install-amp.d in lexical order; hooks not owned by root or
  group/world writable are skipped and logged, a failing hook never fails the caller. Fresh
  installs get the web single sign-on file of tlania-pbx this way; part of Tlania 0.1.0 alpha.

* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-25
- License tag lists the AGPL-3.0 modules: AGPL-3.0-or-later (callforward, sipsettings,
  userman) and AGPL-3.0-only (iaxsettings, managersettings).
- AGPL-3.0 section 13: every admin page footer links the public source repository and
  shows the exact package version (/usr/src/tlaniaPBX/PACKAGE-VERSION, written at build).
- Upstream license texts of the vendored JavaScript/CSS files whose bundled copy states
  none ship next to them (<name>.LICENSE.txt) (T6.11).
- admin/assets/css/bulma-checkbox.css (label.is-checkbox) rewritten as original
  Tlania CSS: the earlier copy had no known origin or license (T6.11).

* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-24
- Renamed from issabelPBX; part of Tlania 0.1.0 alpha.

* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-23
- BREAKING: Module Admin no longer contacts the Issabel module repository. MODULE_REPO is empty
  by default (an upgrade empties a value pointing at cloud.issabel.org/cloud2.issabel.org; an
  own repository is kept); with it empty nothing is fetched online and the page says modules
  are updated with dnf (local upload unchanged). The install id, first-install flag and the
  version/user-count parameters are no longer sent to any repository.
- SIP/PJSIP Settings NAT Auto Configure and 'issabelpbx_engine externalip' no longer ask
  myip.issabel.org: new setting NAT_IP_DETECTION_URL ("STUN/IP detection server", System
  Setup), empty by default; while empty the button is disabled with a hint and nothing is
  requested. The external IP entered by hand is unchanged.
- No links to the Issabel sites: the logo links (BRAND_IMAGE_ISSABELPBX_LINK_LEFT/FOOT, empty
  by default), the footer and the welcome page use ISSABELPBX_PROJECT_URL (an upgrade empties
  Issabel values, own links are kept); modules without an info URL get no wiki link; module
  changelog ticket numbers stay plain text; generated config banners point at the
  *_custom.conf files. PDFAUTHOR defaults to IssabelPBX (www.issabel.org is replaced), backup
  and user manager mails default to <user>@<host>, FAX_RX_FROM starts empty.
- License tag in SPDX form (GPL-2.0-or-later AND GPL-3.0-or-later), matching the license texts and source headers.
- issabelpbx.logrotate rotates as asterisk ("su asterisk asterisk"):
  /var/log/asterisk is 0775 asterisk, so logrotate skipped issabelpbx.log
  ("parent directory has insecure permissions") and it was never rotated.
- install_amp runs from %%posttrans instead of %%post, when the whole
  transaction is installed (/etc/issabel.conf comes from issabel-framework)
  and Asterisk and MariaDB are running; otherwise, or when install_amp fails,
  /installamp is left and issabel-firstboot runs it on the next boot. A later
  successful run removes a stale marker.
- %%posttrans exports IPBX_INSTALL_DBPASS only when /etc/issabel.conf has a
  MariaDB root password (an inherited value is dropped), as before %%posttrans.
- %%posttrans ignores IPBX_SRC, IPBX_MARKER and ISSABEL_CONF from the
  environment rpm runs in; they are test seams honoured only with
  TLANIA_SCRIPTLET_TEST=1.
- tests/logrotate_test.sh fails in CI (CI set) instead of skipping when
  logrotate is missing or the root-only control cannot run.
- Upgrade converts stored chan_sip devices: after a successful install_amp,
  %%posttrans runs 'sip2pjsip --upgrade' as asterisk. It writes the dry run
  plan to /var/log/asterisk/sip2pjsip-<date>.log, converts (0600 backup of the
  original rows, one transaction) only when there are convertible devices,
  then runs retrieve_conf and 'core reload'. Skipped ids, tech=sip trunks or a
  failed conversion become a dashboard notification (core/SIP2PJSIP). A
  second run does nothing. A failure never fails the transaction; when
  install_amp is deferred to first boot the conversion is not run (run
  'sip2pjsip --upgrade' by hand). Manual dry run and --apply unchanged.

* Fri Nov 20 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-22
- sip2pjsip: new tool, /usr/libexec/issabelpbx/sip2pjsip, that converts the chan_sip devices of a
  migrated install into PJSIP devices (dry run by default, --apply saves the original rows first).

* Fri Nov 20 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-21
- modules.conf: res_phoneprov and its PJSIP provider are not loaded (nothing here uses Asterisk
  phoneprov and it logged "Unable to find a valid server address or name" on every load).
  A site that wants it adds "load =>" to modules_custom.conf.

* Fri Nov 20 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-20
- dialplan: contexts that are included but that nobody creates (every X-custom, ext-queues,
  ext-meetme, fmgrps, and the -custom contexts of extensions.conf) now get an empty header, so
  Asterisk stops logging "tries to include nonexistent context" on every reload (tens of
  thousands of lines a day).
- callforward, parking: the device hints are also built for PJSIP devices (only sip and iax2
  before), so the ext-cf-hints context exists.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-19
- core: a PJSIP trunk with authentication "none" no longer gets an auth section with an empty
  password: nothing uses it and Asterisk 24 logged an ERROR for it on every configuration load.
- trunkbalance: the AGI accepts AMPDBENGINE=mysqli (the only engine since PEAR DB 1.12); it
  answered "Unknown database type: mysqli" on every outbound call and never read its rules.
  Both were found in the Asterisk log during a real outbound call through the lab gateway.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-18
- core no longer writes the PJSIP endpoint option stir_shaken=off (the default): Asterisk 24
  does not support the option any more and logged "Option 'stir_shaken' is no longer
  supported" for every endpoint on every configuration load. Other values are written as before.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-17
- dahdiconfig: the DAHDI page filled the log with PHP 8 warnings for any newly detected
  digital span (framing, coding and additional_groups are not stored yet: undefined keys,
  json_decode(null), foreach over null), and the Framing/Coding label showed a stray
  fragment. Found on the AlmaLinux 10 VM with DAHDI 3.4.0 dynamic spans.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-16
- install_amp run by root with umask 077 wrote upgrades/installed-config.md5
  0600, and every later run failed copying the framework module ("cannot
  read ...installed-config.md5"): the file is written 0644.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-15
- install_amp installs 16 more packaged modules (accountcodepreserve,
  asternicivr, customerdb, dahdiconfig, dictate, directory, dundicheck, fax,
  fw_langpacks, inventorydb, pbdirectory, phpagiconf, phpinfo, queuemetrics,
  restart, superfecta): on new installs, and once on upgrade (recorded in
  admin.pkg_modules_batch, so a deleted module is not reinstalled). motif and
  digium_phones stay manual: nothing drives them on Asterisk 24.
- Their pages declare an embedcategory: the Issabel login only grants pages
  of modules that have one, the others answered "not found".
- fax: no PHP warning when fax_details has no FAX_RX_EMAIL row or a route
  never had fax detection.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-14
- Dashboard network rates read 0 with a stats refresh of 10 seconds or more
  (DASHBOARD_STATS_UPDATE_TIME): the samples now live three refreshes.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-13
- Dashboard: the AJAX refresh failed on every call (NOTIFICATION_TYPE_*
  constants used before their class was loaded).
- Translations: invalid printf conversions that made sprintf() throw on PHP 8
  (findmefollow es/pt_BR "%%S" broke the Follow Me page; customcontexts pt_BR,
  ringgroups he_IL, amp ru_RU); framework/tests/i18n_printf_test.php checks
  every .po.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-12
- recordings: only integer ids reach SQL and the page (the request id was
  used unescaped in DELETE/UPDATE and in a hidden field); the SQL helpers
  cast the id.
- voicemail: a mailbox saved without options/email/pager no longer logs
  undefined-variable warnings.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-11
- cdr: CEL peer and appdata are varchar(1024) (existing tables widened by
  the cdr module upgrade): strict MariaDB refused bridge events with several
  peers (paging, conferences) and those CEL rows were lost.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-10
- Found on a real AlmaLinux 10 server:
  - paging/intercom: macro-autoanswer returns explicitly on each path (after
    the Gosub port the page legs fell through and hung up; no phone rang);
  - ivr: an absent "Return" switch stores 0 (strict MariaDB refused '' in
    the tinyint ivr_ret and the IVR entries were lost);
  - PJSIP TLS default port is 5061 without chan_sip (the Issabel firewall
    opens 5061; 5067 left TLS phones blocked); the old 5067 default moves
    to 5061 on upgrade;
  - timeconditions: week-day selects closed; findmefollow: no warning when
    there are no users yet.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-9
- PJSIP trunks the device registers to (registration receive, no server and
  no match, e.g. a Grandstream GXW410x) no longer get an empty identify
  section, which Asterisk refused on every reload.

* Mon Nov 16 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 2.12.0-8
- Modernization for AlmaLinux 10 / PHP 8.5 (8.3 floor) / Asterisk 24 (PJSIP).
- Security fixes SEC-1..22 and review fixes R1-R9 (shell, SQL and XSS
  injection paths in backup, fax, music, manager, tts, customerdb,
  inventorydb, phpagiconf, miscdests and others).
- PJSIP trunks dial their configured SIP server port; queue-stats reset
  cron is scheduled again; no fatal without ext-gettext.
- install_amp reads installed files in asterisk-owned directories (md5,
  diff, voicemail.conf check) as the install user, never as root (SEC-24).
- The dahdiconfig engine hook is installed root-owned in
  /usr/libexec/issabelpbx (DAHDI start/stop never ran); as root it runs
  only a root-owned DAHDIEXEC and hands asterisk only system.conf (SEC-25).
  It runs the resolved trusted path, so a swapped symlink can't race it.
- install_amp reads /tmp/ipbx.lang only when it is a root-owned regular
  file nobody else can write.
- ConfbridgeUnmute() sends the Channel (both phpagi-asmanager copies); fax
  logs when it assumes res_fax; Requires diffutils (install_amp diff check).
- install_amp no longer loops forever asking about a changed file when
  stdin is at its end (%post): the installed file is kept, with a warning.
