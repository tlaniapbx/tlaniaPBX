#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Servicios del sistema Tlania de extremo a extremo en la VM real.
#   ./11_services.sh SECCIÓN...   secciones: xmpp_pk mail f2b fw backup reports agenda endpoint panel rec
# Se ejecuta como root en la VM desde $TLANIA_INSTALL_DIR/t45 (vm.sh lo sube). Todo objeto que crea
# se marca como GUITEST y lo elimina la misma sección (también ante fallo, mediante un trap de EXIT).
# Contraseñas: generadas en archivos 0600 bajo $W6 y pasadas a curl/python como archivos, nunca por argv.
# Nunca toca las reglas de SSH/HTTP(S)/SIP, $TRUNK, DID 400, [tlania-test-echo] ni la red de administración.
set -u
. ./lib.sh; need_tlania
. $IW/test.env
export LC_ALL=C
base=https://127.0.0.1
W6=$(mktemp -d $T45/t6.XXXXXX); jar=$W6/jar; OUT=$W6/out
my() { MYSQL_PWD="$TLANIA_MYSQL_PW" mariadb -uroot -N -B "$@" 2>/dev/null; }
logs=("${WEBLOGS[@]}")   # bitácoras de PHP, del servidor web y de tlaniaPBX de la plataforma (lib.sh)
logpat='PHP (Fatal|Parse|Warning|Notice|Deprecated)|\[(PHP-[A-Z]+|ERROR|FATAL|CRITICAL)\]|Uncaught|SQLSTATE'
count_logs() { for f in "${logs[@]}"; do [ -f "$f" ] && wc -l < "$f" || echo 0; done | paste -sd' '; }
new_log_lines() { local i=0 f n; read -ra before <<< "$1"
    for f in "${logs[@]}"; do n=${before[$i]:-0}; i=$((i+1)); [ -f "$f" ] || continue
        tail -n "+$((n+1))" "$f" | grep -E "$logpat" | sed "s|^|$(basename "$f"): |"; done; }
login() { rm -f $jar; curl -sk -c $jar -b $jar -o /dev/null $base/
  printf '%s' "$TLANIA_ADMIN_PW" | curl -sk -c $jar -b $jar -o /dev/null --data-urlencode input_user=admin --data-urlencode "input_pass@-" --data-urlencode submit_login= $base/index.php
  curl -sk -b $jar -c $jar -o $W6/l.html $base/index.php; grep -q logout=yes $W6/l.html; }
# req ETIQUETA REGEX-DE-CÓDIGO argumentos-de-curl: el cuerpo queda en $OUT; falla por el código HTTP, un error de PHP en la página o una línea nueva en la bitácora
req() { local label=$1 exp=$2; shift 2; local before; before=$(count_logs)
  CODE=$(curl -sk -b $jar -c $jar -o $OUT -w '%{http_code}' "$@")
  local p=()
  [[ "$CODE" =~ ^($exp)$ ]] || p+=("HTTP $CODE")
  grep -q 'name="input_user"' $OUT && p+=("login form")
  local be; be=$(grep -aoE "(Fatal error|Parse error|Warning|Notice|Deprecated)</b>:[^<]{0,160}|(Fatal error|Warning|Deprecated|Notice): [^<]{0,120} in /[^<]{0,80}|Uncaught [A-Za-z]+[^<]{0,120}|SQLSTATE\[[^<]{0,120}" $OUT | head -3)
  [ -n "$be" ] && p+=("page: $(echo "$be"|tr '\n' ' ')")
  sleep 0.2; local ln; ln=$(new_log_lines "$before" | head -4)
  [ -n "$ln" ] && p+=("log: $(echo "$ln"|cut -c1-300|tr '\n' ' ')")
  if [ ${#p[@]} -eq 0 ]; then pass "$label"; else fail "$label — ${p[*]}"; fi; }
expect() { local label=$1; shift; if "$@"; then pass "$label"; else fail "$label"; fi; }
has() { grep -aq -- "$1" $OUT; }
# restore_wait URL-DEL-MÓDULO SEGUNDOS: la restauración desde la GUI se ejecuta desacoplada (tlania-system), así que su resultado
# proviene del endpoint JSON que consulta la página (backup.tpl: GET action=restore_status&rawmode=yes con
# la cookie de sesión). Consulta hasta un estado final; imprime "ok", "<estado>: <respuesta>" para failed/none,
# o el tiempo de espera agotado con la última respuesta. Una respuesta que no es JSON o el estado "unknown" (el servidor web
# se reinicia durante la restauración) se reintenta hasta el límite, como hace la página.
restore_wait() { local url="$1&action=restore_status&rawmode=yes" end=$((SECONDS + $2)) st; : > $W6/rs.json
  while [ $SECONDS -lt $end ]; do
    curl -sk -b $jar -c $jar -o $W6/rs.json --max-time 20 "$url"
    st=$(grep -aoE '"state":"[a-z]+"' $W6/rs.json | head -1 | cut -d'"' -f4)
    case $st in ok) echo ok; return 0 ;; failed|none) echo "$st: $(head -c 300 $W6/rs.json | tr '\n' ' ')"; return 1 ;; esac
    sleep 2
  done
  echo "no final state after $2 s (last answer, $(stat -c %s $W6/rs.json) bytes: $(head -c 200 $W6/rs.json | tr '\n' ' '))"; return 1; }
Ux() { echo "$base/index.php?menu=$1${2:+&$2}"; }
jsonok() { python3 -c "import json,sys; d=json.load(open('$OUT')); sys.exit(0 if $1 else 1)"; }
secst() { req "csrf page $1" 200 "$(Ux $1)"; ST=$(grep -aoE 'var sec_csrf = "[a-f0-9]{64}"' $OUT | grep -oE '[a-f0-9]{64}'); [ -n "$ST" ]; }
newpw() { python3 -c 'import secrets,sys; sys.stdout.write("Gt6"+secrets.token_hex(8))' > $1; chmod 600 $1; }
CLEAN=()
cleanup_all() { local c; for ((c=${#CLEAN[@]}-1; c>=0; c--)); do eval "${CLEAN[$c]}"; done; rm -rf $W6
  echo "== T6 RESULT: PASS=$PASSED FAIL=$FAILED SKIP=$SKIPPED"; }
trap cleanup_all EXIT
login || { echo "ABORT: admin login"; exit 2; }
# req ignora una bitácora vigilada que no existe: una ruta de plataforma incorrecta ocultaría todos los errores web, así que la
# bitácora de errores del servidor web (siempre presente mientras Apache se ejecuta) debe existir
expect "web logs: web server error log $APACHE_LOG exists (watched: ${logs[*]})" test -f "$APACHE_LOG"
IPT=/var/www/db/iptables.db; ACL=/var/www/db/acl.db
IFACE=$(ip -o route get 192.0.2.1 | grep -oE 'dev [^ ]+' | cut -d' ' -f2)   # interfaz de la ruta predeterminada

########################################################################## 1 + 4
# GUITEST web user -> XMPP (prosody + mod_auth_tlania) -> portknock authorization, md5 key,
# un toque armado por el cliente de ejemplo en Go, tlania-portknock-validate y la regla nft generada.
s_xmpp_pk() {
  echo "=== xmpp + portknock"
  local UN=guitest6 PW=$W6/pw6 PW2=$W6/pw6b BAD=$W6/bad uid pid gid
  [ -z "$(sqlite3 $ACL "select id from acl_user where name='$UN'")" ] || { fail "user $UN already exists (foreign?)"; return; }
  newpw $PW; newpw $PW2; printf 'wrong-password' > $BAD
  gid=$(sqlite3 $ACL "select id from acl_group where name<>'administrator' order by id limit 1")
  CLEAN+=("u=\$(sqlite3 $ACL \"select id from acl_user where name='$UN' and description='GUITEST'\"); [ -n \"\$u\" ] && { sqlite3 $IPT \"delete from portknock_user_current_rule where id_portknock_auth in (select id from portknock_user_auth where id_user=\$u); delete from portknock_user_auth where id_user=\$u\"; curl -sk -b $jar -o /dev/null '$(Ux userlist)' --data \"delete=Delete&id_user=\$u\"; sqlite3 $ACL \"delete from acl_membership where id_user=\$u; delete from acl_user where id=\$u\"; }; sed -i '/^$UN /d' /run/tlania-portknock/last-knock 2>/dev/null; true")
  req "userlist: create $UN" "302|200" "$(Ux userlist action=new)" --data-urlencode name=$UN --data-urlencode description=GUITEST --data-urlencode password1@$PW --data-urlencode password2@$PW --data "group=$gid&extension=&id_user=&save=Save"
  uid=$(sqlite3 $ACL "select id from acl_user where name='$UN'"); expect "userlist: $UN stored" test -n "$uid"
  [ -n "$uid" ] || return
  expect "acl: PBKDF2 hash, no md5 (not a portknock user yet)" test "$(sqlite3 $ACL "select substr(password_hash,1,14)||'|'||coalesce(md5_password,'') from acl_user where id=$uid")" = 'pbkdf2_sha256$|'
  local x
  x=$(python3 -I $T45/xmpp_sasl.py 127.0.0.1 5222 tlania $UN $PW); echo "  xmpp good: $x"
  expect "xmpp: STARTTLS + SASL PLAIN with the web password succeeds" grep -q SUCCESS <<< "$x"
  x=$(python3 -I $T45/xmpp_sasl.py 127.0.0.1 5222 tlania $UN $BAD); echo "  xmpp bad: $x"
  expect "xmpp: wrong password refused (not-authorized)" grep -q 'FAILURE' <<< "$x"
  # port knocking: puerto TCP 9 (discard) de GUITEST, autorizar al usuario para él
  secst sec_ports || { fail "no sec_csrf"; return; }
  CLEAN+=("sqlite3 $IPT \"delete from port where name='GUITEST9'\"")
  req "sec_ports: define GUITEST9 TCP 9" "200|302" "$(Ux sec_ports)" -d sec_csrf=$ST -d save=Save -d mode=new -d name=GUITEST9 -d protocol=TCP -d port=9 -d port2= -d comment=GUITEST
  pid=$(sqlite3 $IPT "select id from port where name='GUITEST9'"); expect "sec_ports: GUITEST9 stored" test -n "$pid"
  req "sec_portknock_users: authorize $UN for GUITEST9" "200|302" "$(Ux sec_portknock_users action=new)" -d sec_csrf=$ST -d id_user=$uid -d apply=1 -d "auth_port[$pid]=on"
  expect "portknock: authorization stored" test "$(sqlite3 $IPT "select count(*) from portknock_user_auth where id_user=$uid and id_port=$pid")" = 1
  req "userlist: set $UN password (portknock user -> md5 kept)" "302|200" "$(Ux userlist "action=edit&id_user=$uid")" --data-urlencode name=$UN --data-urlencode description=GUITEST --data-urlencode password1@$PW2 --data-urlencode password2@$PW2 --data "group=$gid&extension=&id_user=$uid&save=Save"
  local md5; md5=$(sqlite3 $ACL "select md5_password from acl_user where id=$uid")
  expect "acl: md5_password = md5(new password) and PBKDF2 hash kept" test "$md5|$(sqlite3 $ACL "select substr(password_hash,1,14) from acl_user where id=$uid")" = "$(md5sum < $PW2 | cut -c1-32)|pbkdf2_sha256\$"
  printf '%s' "$md5" > $W6/md5; chmod 600 $W6/md5
  x=$(python3 -I $T45/xmpp_sasl.py 127.0.0.1 5222 tlania $UN $PW2); echo "  xmpp new pw: $x"
  expect "xmpp: new web password accepted" grep -q SUCCESS <<< "$x"
  x=$(python3 -I $T45/xmpp_sasl.py 127.0.0.1 5222 tlania $UN $W6/md5); echo "  xmpp md5: $x"
  expect "xmpp: stored MD5 refused as a password" grep -q FAILURE <<< "$x"
  x=$(python3 -I $T45/xmpp_sasl.py 127.0.0.1 5222 tlania $UN $PW); echo "  xmpp old pw: $x"
  expect "xmpp: old password refused after the change" grep -q FAILURE <<< "$x"
  # knock: la criptografía del cliente de ejemplo en Go (copia del arnés knockgen), origen = TEST-NET 192.0.2.77
  local KIP=192.0.2.77 k payload rc
  CLEAN+=("sqlite3 $IPT \"delete from portknock_user_current_rule where ip_source='$KIP'\"; /usr/share/tlania/privileged/fwconfig --load >/dev/null 2>&1; true")
  k=$($T45/knockgen -user $UN -password-file $PW2 -ip $KIP -servicios GUITEST9); payload=${k#*:}
  /usr/bin/tlania-portknock-validate $IFACE $KIP $UN "$payload"; rc=$?
  expect "portknock: valid knock accepted (validate rc=$rc)" test $rc = 0
  expect "portknock: current rule recorded" test "$(sqlite3 $IPT "select eth_in||'|'||ip_source from portknock_user_current_rule where ip_source='$KIP'")" = "$IFACE|$KIP"
  nft list chain inet tlania tlania_input 2>/dev/null | grep -E "$KIP" | head -3 | sed 's/^/  nft: /'
  expect "portknock: nft accepts $KIP -> tcp 9 on $IFACE" sh -c "nft list table inet tlania | grep -E 'iifname \"$IFACE\".*ip saddr $KIP.*tcp dport 9.*accept' -q"
  /usr/bin/tlania-portknock-validate $IFACE $KIP $UN "$payload"; rc=$?
  expect "portknock: replayed knock refused (rc=$rc)" test $rc = 6
  k=$($T45/knockgen -user $UN -password-file $PW -ip $KIP -servicios GUITEST9 -offset 1); /usr/bin/tlania-portknock-validate $IFACE $KIP $UN "${k#*:}"; rc=$?
  expect "portknock: knock with the old password refused (rc=$rc)" test $rc = 6
  k=$($T45/knockgen -user $UN -password-file $PW2 -ip 192.0.2.78 -servicios GUITEST9 -offset 2); /usr/bin/tlania-portknock-validate $IFACE $KIP $UN "${k#*:}"; rc=$?
  expect "portknock: knock for another source IP refused (rc=$rc)" test $rc = 6
  k=$($T45/knockgen -user $UN -password-file $PW2 -ip $KIP -servicios GUITEST9 -offset -400); /usr/bin/tlania-portknock-validate $IFACE $KIP $UN "${k#*:}"; rc=$?
  expect "portknock: knock 400 s old refused (rc=$rc)" test $rc = 6
  # revocar desde la GUI; después el permiso debe salir de nft
  req "sec_portknock_users: revoke $UN" "200|302" "$(Ux sec_portknock_users)" -d sec_csrf=$ST -d delete=1 -d id_user=$uid
  expect "portknock: authorization revoked" test "$(sqlite3 $IPT "select count(*) from portknock_user_auth where id_user=$uid")" = 0
  sqlite3 $IPT "delete from portknock_user_current_rule where ip_source='$KIP'"; /usr/share/tlania/privileged/fwconfig --load >/dev/null 2>&1
  expect "portknock: nft grant gone" sh -c "! nft list table inet tlania | grep -q '$KIP'"
  echo "  md5 after revoke: '$(sqlite3 $ACL "select coalesce(md5_password,'') from acl_user where id=$uid" | sed -E 's/[0-9a-f]{32}/<md5 kept>/')'"
  req "sec_ports: delete GUITEST9" "200|302" "$(Ux sec_ports)" -d sec_csrf=$ST -d delete=Delete -d "$pid=on"
  expect "sec_ports: GUITEST9 gone" test -z "$(sqlite3 $IPT "select id from port where name='GUITEST9'")"
  req "userlist: delete $UN" "200|302" "$(Ux userlist)" --data "delete=Delete&id_user=$uid"
  expect "userlist: $UN gone" test -z "$(sqlite3 $ACL "select id from acl_user where name='$UN'")"
  x=$(python3 -I $T45/xmpp_sasl.py 127.0.0.1 5222 tlania $UN $PW2); expect "xmpp: deleted user refused" grep -q FAILURE <<< "$x"
}

########################################################################## 2 mail
s_mail() {
  echo "=== mail"
  local EDB=/var/www/db/email.db DOM=guitest.invalid A PW=$W6/mpw did subj ET
  etok() { grep -aoE "name=['\"]email_csrf['\"][^>]*value=['\"][a-f0-9]+" $OUT | grep -oE '[a-f0-9]{32,}' | head -1; }
  [ -z "$(sqlite3 $EDB "select id from domain where domain_name='$DOM'")" ] || { fail "domain $DOM exists"; return; }
  for s in postfix cyrus-imapd saslauthd; do echo "  $s: $(systemctl is-active $s)/$(systemctl is-enabled $s 2>/dev/null)"; done
  newpw $PW; A=guitest@$DOM
  CLEAN+=("d=\$(sqlite3 $EDB \"select id from domain where domain_name='$DOM'\"); if [ -n \"\$d\" ]; then curl -sk -b $jar -c $jar -o $W6/c1 '$(Ux email_accounts "action=view&username=guitest%40$DOM")'; t=\$(grep -aoE \"name=['\\\"]email_csrf['\\\"][^>]*value=['\\\"][a-f0-9]+\" $W6/c1 | grep -oE '[a-f0-9]{32,}' | head -1); [ -n \"\$(sqlite3 $EDB \"select username from accountuser where username='$A'\")\" ] && curl -sk -b $jar -c $jar -o /dev/null '$(Ux email_accounts)' -d delete=Delete -d email_csrf=\$t -d username=$A -d domain=\$d -d id_domain=\$d; curl -sk -b $jar -c $jar -o $W6/c1 '$(Ux email_domains)'\"&action=view&id=\$d\"; t=\$(grep -aoE \"name=['\\\"]email_csrf['\\\"][^>]*value=['\\\"][a-f0-9]+\" $W6/c1 | grep -oE '[a-f0-9]{32,}' | head -1); curl -sk -b $jar -c $jar -o /dev/null '$(Ux email_domains)' -d delete=Delete -d email_csrf=\$t -d id=\$d; fi; true")
  req "email_domains: new form" 200 "$(Ux email_domains)" -d submit_create_domain=1; ET=$(etok)
  req "email_domains: create $DOM" "200|302" "$(Ux email_domains)" -d save=Save -d domain_name=$DOM -d id_domain= -d email_csrf=$ET
  did=$(sqlite3 $EDB "select id from domain where domain_name='$DOM'"); expect "email_domains: stored" test -n "$did"; [ -n "$did" ] || return
  req "email_accounts: new form" 200 "$(Ux email_accounts)" -d submit_create_account=1 -d domain=$did; ET=$(etok)
  req "email_accounts: create $A" "200|302" "$(Ux email_accounts)" -d save=Save -d email_csrf=$ET -d id_domain=$did -d domain_name=$DOM -d option_create_account=by_account -d address=guitest --data-urlencode password1@$PW --data-urlencode password2@$PW -d quota=10240
  expect "email_accounts: stored" test -n "$(sqlite3 $EDB "select username from accountuser where username='$A'")"
  expect "cyrus: mailbox created" sh -c "su -s /bin/sh cyrus -c '$CYR_MBOXLIST -d' | grep -q '$DOM!user.guitest'"
  postconf -h virtual_mailbox_domains mydestination virtual_alias_maps 2>/dev/null | head -3 | sed 's/^/  postconf: /'
  subj="GUITEST-$(date +%s)-smtp"
  python3 -I $T45/mail_e2e.py smtp $A "$subj" | sed 's/^/  /'
  printf 'Subject: GUITEST-sendmail-%s\nFrom: root@localhost\n\nGUITEST\n' "${subj#GUITEST-}" | /usr/sbin/sendmail -i $A; echo "  sendmail rc=$?"
  local i; for i in $(seq 1 20); do mailq | grep -q 'Mail queue is empty' && break; sleep 1; done
  journalctl -u "postfix*" --since "-2min" --no-pager 2>/dev/null | grep -E "to=<$A>" | tail -3 | sed -E 's/^.*(postfix\/[a-z]+)/  \1/' | cut -c1-200
  local x; x=$(python3 -I $T45/mail_e2e.py imap $A $PW "$subj"); echo "$x" | sed 's/^/  /'
  expect "mail: SMTP message read over IMAP 143/STARTTLS" grep -q '143-starttls LOGIN-OK messages-with-subject=1' <<< "$x"
  expect "mail: SMTP message read over IMAPS 993" grep -q '993-ssl LOGIN-OK messages-with-subject=1' <<< "$x"
  x=$(python3 -I $T45/mail_e2e.py imap $A $PW "GUITEST-sendmail-${subj#GUITEST-}"); expect "mail: sendmail(1) message delivered" grep -q '143-starttls LOGIN-OK messages-with-subject=1' <<< "$x"
  x=$(python3 -I $T45/mail_e2e.py imapbad $A $PW); echo "$x" | sed 's/^/  /'
  expect "mail: wrong IMAP password refused on 143 and 993" test "$(grep -c LOGIN-REFUSED <<< "$x")/$(grep -c ACCEPTED <<< "$x")" = 2/0
  req "email_accounts: list shows the account and its usage" 200 "$(Ux email_accounts "domain=$did")"; expect "email_accounts: list has $A" has "$A"
  sed -n '/tlania_framework_webCommon/,$p' $OUT | sed 's/<[^>]*>/ /g' | tr -s ' \t' | grep -E "$A" | head -2 | cut -c1-160 | sed 's/^/  /'
  req "email_accounts: quota form" 200 "$(Ux email_accounts "action=viewFormEditQuota&username=guitest%40$DOM&domain=$did")"; ET=$(etok)
  req "email_accounts: set quota 20480" "200|302" "$(Ux email_accounts)" -d edit_quota=Save -d email_csrf=$ET -d username=$A -d quota=20480 -d old_quota=10240 -d domain=$did
  expect "cyrus: quota 20480 applied" sh -c "su -s /bin/sh cyrus -c $CYR_QUOTA | grep 'user/$A' | grep -q 20480"
  su -s /bin/sh cyrus -c $CYR_QUOTA 2>/dev/null | grep "user/$A" | sed 's/^/  cyr_quota: /'
  req "email_stats page" 200 "$(Ux email_stats)"
  if pkg_has $WEBMAIL_PKG; then
    req "webmail: Email -> Webmail menu frames /mail/" 200 "$(Ux webmail)"; expect "webmail: menu page has the /mail/ iframe" has 'src="/mail/"'
    x=$(python3 -I $T45/webmail_e2e.py https://127.0.0.1/mail/ $A $PW "$subj"); echo "$x" | sed 's/^/  /'
    expect "webmail: login with the mail account" grep -q 'WEBMAIL LOGIN-OK' <<< "$x"
    expect "webmail: INBOX lists the SMTP message" grep -q 'inbox-has-subject=1' <<< "$x"
    expect "webmail: logout" grep -q 'WEBMAIL LOGOUT OK' <<< "$x"
    expect "webmail: wrong password refused" grep -q 'WEBMAIL WRONG-PASSWORD REFUSED' <<< "$x"
    for p in /mail/config/config.inc.php /mail/SQL/mysql.initial.sql /mail/installer/ /mail/bin/updatedb.sh /mail/logs/; do
      expect "webmail: $p not served" test "$(curl -sk -o /dev/null -w '%{http_code}' https://127.0.0.1$p)" = 404
    done
  else skip "webmail: package $WEBMAIL_PKG not installed"; fi
  # eliminación mediante la GUI
  req "email_accounts: view" 200 "$(Ux email_accounts "action=view&username=guitest%40$DOM")"; ET=$(etok)
  req "email_accounts: delete $A" "200|302" "$(Ux email_accounts)" -d delete=Delete -d email_csrf=$ET -d username=$A -d domain=$did -d id_domain=$did
  expect "email_accounts: gone" test -z "$(sqlite3 $EDB "select username from accountuser where username='$A'")"
  req "email_domains: view" 200 "$(Ux email_domains "action=view&id=$did")"; ET=$(etok)
  req "email_domains: delete $DOM" "200|302" "$(Ux email_domains)" -d delete=Delete -d email_csrf=$ET -d id=$did
  expect "email_domains: gone" test -z "$(sqlite3 $EDB "select id from domain where domain_name='$DOM'")"
  # delete_mode=delayed de Cyrus 3: el nombre permanece como lápida (mbtype con "d") más DELETED.* hasta cyr_expire
  expect "cyrus: live mailbox gone (only delayed-delete tombstones left)" sh -c "! su -s /bin/sh cyrus -c '$CYR_MBOXLIST -d' | grep '\"$DOM!user.guitest\":' | grep -qv '\"mbtype\": \"[a-z]*d'"
}

########################################################################## 5 firewall
s_fw() {
  echo "=== firewall rule effect"
  local DBf=$IPT pid id
  secst sec_rules || { fail "no sec_csrf"; return; }
  local SH=(-H "X-CSRF-Token: $ST")
  CLEAN+=("i=\$(sqlite3 $DBf \"select id from filter where ip_source='192.0.2.0/24'\"); [ -n \"\$i\" ] && { curl -sk -b $jar -o /dev/null -H 'X-CSRF-Token: $ST' $base/index.php -d menu=sec_rules -d action=deleterules -d rawmode=yes -d rules=\$i; sqlite3 $DBf \"delete from filter where ip_source='192.0.2.0/24'\"; }; sqlite3 $DBf \"delete from port where name='GUITEST9'\"; /usr/share/tlania/privileged/fwconfig --load >/dev/null 2>&1; true")
  req "sec_ports: define GUITEST9 TCP 9" "200|302" "$(Ux sec_ports)" -d sec_csrf=$ST -d save=Save -d mode=new -d name=GUITEST9 -d protocol=TCP -d port=9 -d port2= -d comment=GUITEST
  pid=$(sqlite3 $DBf "select id from port where name='GUITEST9'"); expect "sec_ports: stored" test -n "$pid"
  # los elementos de un conjunto con tiempo de expiración (portknock/whitelist) imprimen una cuenta regresiva
  # ("expires 10h1m31s"): se omite o la tabla nunca resulta igual
  nftlist() { nft list table inet tlania | sed -E 's/ expires [0-9a-z]+//g'; }
  local nft0; nft0=$(mktemp); nftlist > "$nft0"
  req "sec_rules: save DROP 192.0.2.0/24 -> TCP 9" 200 $base/index.php "${SH[@]}" -d menu=sec_rules -d rawmode=yes -d save=1 -d id_traffic=INPUT -d interface_in=ANY -d interface_out= -d ip_source=192.0.2.0 -d mask_source=24 -d ip_destin=0.0.0.0 -d mask_destin=0 -d id_protocol=TCP -d port_in=ANY -d port_out=$pid -d target=DROP -d orden=; head -c 200 $OUT; echo
  id=$(sqlite3 $DBf "select id from filter where ip_source='192.0.2.0/24'"); expect "sec_rules: stored" test -n "$id"
  sqlite3 $DBf "select id,traffic,ip_source,protocol,sport,dport,target,rule_order from filter where id=${id:-0}" | sed 's/^/  filter: /'
  expect "nft: not loaded yet before Apply (exec_in_sys pending)" sh -c "! nft list table inet tlania | grep -q '192.0.2.0/24'"
  req "sec_rules: isexecute reports pending changes" 200 $base/index.php -d menu=sec_rules -d action=isexecute -d rawmode=yes; echo "  $(cat $OUT)"
  req "sec_rules: apply (activatefirewall = Execute rules)" 200 $base/index.php "${SH[@]}" -d menu=sec_rules -d activatefirewall=1 -d rawmode=yes; echo "  $(head -c 150 $OUT)"
  nft list table inet tlania | grep -n '192.0.2.0/24' | sed 's/^/  nft: /'
  expect "nft: rule present after apply" sh -c "nft list table inet tlania | grep -qE 'ip saddr 192.0.2.0/24 tcp dport 9 .*drop'"
  req "sec_rules: delete" 200 $base/index.php "${SH[@]}" -d menu=sec_rules -d action=deleterules -d rawmode=yes -d rules=$id
  expect "sec_rules: gone from DB" test -z "$(sqlite3 $DBf "select id from filter where ip_source='192.0.2.0/24'")"
  req "sec_rules: apply after delete" 200 $base/index.php "${SH[@]}" -d menu=sec_rules -d activatefirewall=1 -d rawmode=yes
  expect "nft: rule gone after delete" sh -c "! nft list table inet tlania | grep -q '192.0.2.0/24'"
  req "sec_ports: delete GUITEST9" "200|302" "$(Ux sec_ports)" -d sec_csrf=$ST -d delete=Delete -d "$pid=on"
  expect "sec_ports: GUITEST9 gone" test -z "$(sqlite3 $DBf "select id from port where name='GUITEST9'")"
  nftsame() { local d; d=$(nftlist | diff "$nft0" -) && return 0; echo "$d" | sed 's/^/  nft diff: /'; return 1; }
  expect "nft table identical to before" nftsame
  rm -f "$nft0"
  expect "SSH still accepted in nft (tcp dport 22 accept)" sh -c "nft list table inet tlania | grep -qE 'tcp dport 22 .*accept'"
}

########################################################################## 3 fail2ban
s_f2b() {
  echo "=== fail2ban"
  local was; was=$(systemctl is-active fail2ban)
  CLEAN+=("fail2ban-client set sshd unbanip 192.0.2.66 >/dev/null 2>&1; [ '$was' = active ] || systemctl stop fail2ban; true")
  systemctl start fail2ban; sleep 4
  expect "fail2ban: starts" systemctl -q is-active fail2ban
  fail2ban-client status | tail -1 | cut -c1-200 | sed 's/^/  /'
  local m; m=$(wc -l < /var/log/fail2ban.log)
  fail2ban-client set sshd banip 192.0.2.66 >/dev/null; sleep 2
  expect "fail2ban: 192.0.2.66 banned in jail sshd" sh -c "fail2ban-client status sshd | grep -q 192.0.2.66"
  expect "nft: 192.0.2.66 in set f2b_v4 (action nftables-tlania)" sh -c "nft list set inet tlania f2b_v4 | grep -q 192.0.2.66"
  tail -n +$((m+1)) /var/log/fail2ban.log | grep -E 'ERROR' | head -3 | cut -c1-220 | sed 's/^/  f2b.log: /'
  fail2ban-client set sshd unbanip 192.0.2.66 >/dev/null; sleep 1
  expect "fail2ban: unbanned" sh -c "! nft list set inet tlania f2b_v4 | grep -q 192.0.2.66 && ! fail2ban-client status sshd | grep -q 192.0.2.66"
}

########################################################################## 6 backup/restore
s_backup() {
  echo "=== backup / restore"
  local BR before BK sumb suma; BR=$(Ux backup_restore)
  # asterisk.admin sin need_reload: la restauración recarga la PBX y lo limpia (backupengine
  # postrestore_as_db), así que un Apply Config pendiente antes del respaldo no es una diferencia
  ck() { { my -e "CHECKSUM TABLE asterisk.users, asterisk.devices, asterisk.trunks, asterisk.incoming, asterisk.outbound_routes, asterisk.pjsip, asterisk.ringgroups, asterisk.queues_config, asterisk.ivr_details, asterisk.recordings, asterisk.music" | awk '{print $1"="$2}'
    echo "asterisk.admin-without-need_reload=$(my -e "SELECT variable, value FROM asterisk.admin WHERE variable <> 'need_reload' ORDER BY variable" | md5sum | cut -c1-32)"; } | paste -sd' '; }
  before=$(ls /var/www/backup | sort)
  CLEAN+=("for f in \$(comm -13 <(echo '$before') <(ls /var/www/backup | sort)); do case \$f in tlaniabackup-*) rm -f /var/www/backup/\$f;; esac; done")
  sumb=$(ck); echo "  before: ${sumb:0:200}..."
  req "backup: full backup (config files + every database)" 200 "$BR" --data "process=Process&option_url=backup&as_config_files=on&as_db=on&em_db=on&ep_db=on&ep_config_files=on&menus_permissions=on&calendar_db=on&address_db=on&conference_db=on&eop_db=on"
  expect "backup: Backup Complete!" has 'Backup Complete!\|Respaldo [Cc]ompletado!'
  BK=$(comm -13 <(echo "$before") <(ls /var/www/backup | sort) | head -1); echo "  file: $BK ($(stat -c %s /var/www/backup/$BK 2>/dev/null) bytes)"
  expect "backup: tar holds mysqldb_asterisk" sh -c "tar tf /var/www/backup/$BK | grep -q mysqldb_asterisk"
  tar tf /var/www/backup/$BK | grep -oE 'backup/[^/]+' | sort -u | head -20 | paste -sd' ' | sed 's/^/  tar: /'
  req "restore: form" 200 "$BR" --data "submit_restore[$BK]=Restore"
  local rsts0; rsts0=$(my -e "select count(*) from mysql.user where user like 'tlania\\_rst\\_%'")
  req "restore: asterisk database only" 200 "$BR" --data "process=Process&option_url=restore&backup_file=$BK&as_db=on"
  expect "restore: started (the page polls restore_status)" has 'id="restore_status"'
  local rr; rr=$(restore_wait "$BR" 900)
  if [ "$rr" = ok ]; then pass "restore: complete (restore_status state ok)"; else fail "restore: complete (restore_status state ok) — $rr"; fi
  local i; for i in $(seq 1 60); do asterisk -rx 'core show uptime' >/dev/null 2>&1 && break; sleep 1; done
  suma=$(ck)
  expect "restore: asterisk tables identical (CHECKSUM TABLE)" test "$suma" = "$sumb"
  expect "restore: no tlania_rst_ MariaDB account left (before=$rsts0)" test "$(my -e "select count(*) from mysql.user where user like 'tlania\\_rst\\_%'")" = 0
  expect "asterisk running after restore" sh -c "asterisk -rx 'core show uptime' | grep -q 'System uptime'"
  sleep 8; asterisk -rx 'pjsip show registrations' | grep -E "$TRUNK" | head -1 | sed 's/^/  /'
  req "backup: delete file" 200 "$BR" --data "delete_backup=Delete&chk[$BK]=on"
  expect "backup: file deleted" test ! -e /var/www/backup/$BK
}

########################################################################## 7 reports
s_reports() {
  echo "=== reports"
  local T D1; T=$(date '+%d %b %Y'); D1=$(date -d '-7 day' '+%d %b %Y')
  local n; n=$(my -e "select count(*) from asteriskcdrdb.cdr where calldate > now() - interval 7 day"); echo "  CDR rows last 7 days: $n"
  req "cdrreport: list" 200 "$(Ux cdrreport)"
  req "cdrreport: filter last 7 days, src 79xx" 200 "$(Ux cdrreport)" --data-urlencode "date_start=$D1" --data-urlencode "date_end=$T" -d field_name=src -d field_pattern=79 -d status=ALL -d filter=Filter
  req "cdrreport: filter status ANSWERED" 200 "$(Ux cdrreport)" --data-urlencode "date_start=$D1" --data-urlencode "date_end=$T" -d status=ANSWERED -d filter=Filter
  req "billing_rates" 200 "$(Ux billing_rates)"; req "billing_setup" 200 "$(Ux billing_setup)"
  req "billing_report: filter" 200 "$(Ux billing_report)" --data-urlencode "date_start=$D1" --data-urlencode "date_end=$T" -d filter_field=dst -d filter_value= -d show=Show
  for e in pdf csv spreadsheet; do
    req "billing_report: export $e" 200 "$(Ux billing_report "date_start=$(date -d '-7 day' '+%d+%b+%Y')&date_end=$(date '+%d+%b+%Y')&export$e=yes&rawmode=yes")"; echo "  $(file -b $OUT | cut -c1-60) $(stat -c %s $OUT)B"
  done
  req "billing_report: export pdf (again, checked)" 200 "$(Ux billing_report "date_start=$(date -d '-7 day' '+%d+%b+%Y')&date_end=$(date '+%d+%b+%Y')&exportpdf=yes&rawmode=yes")"
  expect "billing_report: %PDF- header" test "$(head -c 5 $OUT)" = "%PDF-"
  local DS DE; DS="$(date -d '-7 day' '+%d+%b+%Y')+00%3A00"; DE="$(date '+%d+%b+%Y')+23%3A59"
  req "missed_calls: filter" 200 "$(Ux missed_calls "filter_field=&filter_value=&date_start=$DS&date_end=$DE&show=Show")"
  req "missed_calls: export pdf" 200 "$(Ux missed_calls "filter_field=&filter_value=&date_start=$DS&date_end=$DE&exportpdf=yes&rawmode=yes")"
  expect "missed_calls: %PDF- header" test "$(head -c 5 $OUT)" = "%PDF-"; echo "  $(file -b $OUT | cut -c1-60) $(stat -c %s $OUT)B"
  req "missed_calls: export csv" 200 "$(Ux missed_calls "filter_field=&filter_value=&date_start=$DS&date_end=$DE&exportcsv=yes&rawmode=yes")"; head -2 $OUT | cut -c1-150 | sed 's/^/  csv: /'
  req "sec_accessaudit: export pdf" 200 "$(Ux sec_accessaudit "exportpdf=yes&rawmode=yes")"; expect "sec_accessaudit: %PDF- header" test "$(head -c 5 $OUT)" = "%PDF-"
  for c in Extension Queue Trunk; do req "graphic_report: by $c" 200 "$(Ux graphic_report)" -d classify_by=$c -d call_to=7901 -d trunks= -d show=Show --data-urlencode "date_from=$D1" --data-urlencode "date_to=$T"; done
  req "summary_by_extension" 200 "$(Ux summary_by_extension "option_fil=Ext&value_fil=79&date_from=$(date -d '-7 day' '+%d+%b+%Y')&date_to=$(date '+%d+%b+%Y')&show=Show")"
  req "summary_by_extension: graph" 200 "$(Ux summary_by_extension "action=graph&rawmode=yes&ext=7901&dini=$(date -d '-7 day' +%F)+00%3A00%3A00&dfin=$(date +%F)+23%3A59%3A59")"
  req "asterisk_log: today" 200 "$(Ux asterisk_log "filter=$(date +%F)&show=Show")"; expect "asterisk_log: shows log lines" sh -c "grep -aqE 'VERBOSE|NOTICE|WARNING' $OUT"
  req "asterisk_log: search" 200 "$(Ux asterisk_log)" --data-urlencode filter="$(date +%F)" --data-urlencode busqueda=PJSIP --data-urlencode searchnext=Search --data-urlencode offset=0
  req "channelusage" 200 "$(Ux channelusage)"
}

########################################################################## 8 agenda
s_agenda() {
  echo "=== agenda"
  local CDB=/var/www/db/calendar.db ADB=/var/www/db/address_book.db CT id now st en m
  [ -n "$(mx "SELECT 1 FROM users WHERE extension='7901' AND name LIKE 'GUITEST%'")" ] || { skip "agenda reminder: GUITEST 7901 missing (./vm.sh setup 00 01 first)"; return; }
  CLEAN+=("sqlite3 $CDB \"delete from events where subject like 'GUITEST%'\"; rm -f /var/spool/asterisk/outgoing/*GUITEST* 2>/dev/null; uas_stop 7901; true")
  req "calendar page" 200 "$(Ux calendar)"; CT=$(grep -aoE "name=\"agenda_csrf\" value=\"[a-f0-9]+" $OUT | grep -oE '[a-f0-9]{32,}')
  online 7901 && pass "7901 registered by SIPp (UAS auto-answer)" || fail "7901 not online"
  # recordatorio 1 min antes de un evento que empieza en 1 min 40 s -> archivo de llamada vence en ~40 s
  now=$(date -u +%s); st=$(date -u -d @$((now+100)) +%Y-%m-%dT%H:%M:%S.000Z); en=$(date -u -d @$((now+1900)) +%Y-%m-%dT%H:%M:%S.000Z)
  ls /var/spool/asterisk/outgoing > $W6/og.before
  m=$(logmark)
  req "calendar: create GUITEST event with call reminder to 7901" "200|201" "$base/rest.php/calendar/CalendarEvent" -H "X-CSRF-Token: $CT" -d startdate=$st -d enddate=$en -d subject=GUITEST_rem -d description=GUITEST -d color=#3366CC -d asterisk_call=true --data-urlencode "recording=GUITEST reminder" -d call_to=7901 -d reminder_timer=1
  echo "  $(head -c 200 $OUT)"
  id=$(sqlite3 $CDB "select id from events where subject='GUITEST_rem'"); expect "calendar: event stored" test -n "$id"
  sqlite3 $CDB "select id,startdate,starttime,call_to,asterisk_call,reminderTimer from events where id=${id:-0}" 2>/dev/null | sed 's/^/  ev: /' || sqlite3 $CDB "select * from events where id=${id:-0}" | cut -c1-250 | sed 's/^/  ev: /'
  local cf; cf=$(comm -13 <(sort $W6/og.before) <(ls /var/spool/asterisk/outgoing | sort) | head -1)
  expect "calendar: call file queued in the spool (${cf:-none})" test -n "$cf"
  [ -n "$cf" ] && { ls -lZ --time-style=+%T /var/spool/asterisk/outgoing/$cf | sed 's/^/  /'; sed 's/^/  callfile: /' /var/spool/asterisk/outgoing/$cf | head -8; cp /var/spool/asterisk/outgoing/$cf $W6/cf.copy; }
  local due; due=$(stat -c %Y /var/spool/asterisk/outgoing/$cf 2>/dev/null || echo 0)
  echo "  call file due $(date -d @$due +%T), expected start-1min = $(date -d @$((now+40)) +%T)"
  expect "reminder: call file scheduled 1 min before the event (+-60 s)" test $(( due - (now+40) )) -ge -60 -a $(( due - (now+40) )) -le 60
  # esperar a que Asterisk la origine (mtime = hora del recordatorio)
  local i; for i in $(seq 1 90); do logslice $m | grep -qE 'Local/7901@from-internal|Attempting call on Local/7901' && break; sleep 1; done
  sleep 6
  logslice $m | grep -E 'Local/7901@from-internal|PJSIP/7901|picotts|Festival|pbx_spool|outgoing' | head -8 | cut -c1-220 | sed 's/^/  ast: /'
  expect "reminder: Asterisk originated the call to 7901" sh -c "tail -n +$((m+1)) /var/log/asterisk/full | grep -qE 'Local/7901@from-internal|Called (PJSIP/)?7901'"
  expect "reminder: 7901 (SIPp) received the INVITE" sh -c "grep -q 'INVITE sip:7901' $W/uas_7901.msg 2>/dev/null"
  # recordatorio hablado (flite instalado): el archivo de llamada ejecuta tlania-tts.agi y se reproduce el audio
  if [ -x /usr/bin/flite ]; then
    expect "reminder: call file uses flite through tlania-tts.agi" sh -c "[ -z '$cf' ] || grep -q 'tlania-tts.agi' $W6/cf.copy"
    expect "reminder: tlania-tts.agi ran and generated the audio" sh -c "tail -n +$((m+1)) /var/log/asterisk/full | grep -q 'Launched AGI Script /var/lib/asterisk/agi-bin/tlania-tts.agi' && tail -n +$((m+1)) /var/log/asterisk/full | grep -q 'Generated WAV file'"
    expect "reminder: synthesized audio played" sh -c "tail -n +$((m+1)) /var/log/asterisk/full | grep -qE 'Playing .*(tts|flite)'"
    expect "reminder: no AGI error" sh -c "! tail -n +$((m+1)) /var/log/asterisk/full | grep -qiE 'tlania-tts.agi.*(fail|error)|AGI Script tlania-tts.agi completed, returning -1'"
    tail -n +$((m+1)) /var/log/asterisk/full | grep -E 'tlania-tts|Playing' | head -4 | cut -c1-200 | sed 's/^/  tts: /'
  else skip "reminder audio: flite not installed (package flite)"; fi
  expect "reminder: call file consumed" sh -c "[ -z '$cf' ] || [ ! -e /var/spool/asterisk/outgoing/$cf ]"
  uas_stop 7901
  req "calendar: delete event" "200|204" -X DELETE -H "X-CSRF-Token: $CT" "$base/rest.php/calendar/CalendarEvent/$id"
  expect "calendar: event gone" test -z "$(sqlite3 $CDB "select id from events where subject='GUITEST_rem'")"
  # segundo evento muy adelante en el tiempo: al borrarlo debe quitarse su archivo de llamada pendiente
  ls /var/spool/asterisk/outgoing > $W6/og.before
  now=$(date -u +%s); st=$(date -u -d @$((now+86400)) +%Y-%m-%dT%H:%M:%S.000Z); en=$(date -u -d @$((now+90000)) +%Y-%m-%dT%H:%M:%S.000Z)
  req "calendar: create future reminder event" "200|201" "$base/rest.php/calendar/CalendarEvent" -H "X-CSRF-Token: $CT" -d startdate=$st -d enddate=$en -d subject=GUITEST_rem2 -d description=GUITEST -d color=#3366CC -d asterisk_call=true -d recording= -d call_to=7901 -d reminder_timer=10
  id=$(sqlite3 $CDB "select id from events where subject='GUITEST_rem2'"); cf=$(comm -13 <(sort $W6/og.before) <(ls /var/spool/asterisk/outgoing | sort) | head -1)
  expect "calendar: future call file queued" test -n "$cf"
  due=$(stat -c %Y /var/spool/asterisk/outgoing/$cf 2>/dev/null || echo 0); echo "  future call file due $(date -d @$due '+%F %T'), expected $(date -d @$((now+86400-600)) '+%F %T')"
  sqlite3 $CDB "select startdate,starttime,enddate,endtime from events where id=${id:-0}" | sed 's/^/  stored: /'
  expect "reminder: future call file due 10 min before the event (+-60 s)" test $(( due - (now+86400-600) )) -ge -60 -a $(( due - (now+86400-600) )) -le 60
  req "calendar: delete future event" "200|204" -X DELETE -H "X-CSRF-Token: $CT" "$base/rest.php/calendar/CalendarEvent/$id"
  expect "calendar: pending call file removed with the event" sh -c "[ -n '$cf' ] && [ ! -e /var/spool/asterisk/outgoing/$cf ]"
  # address book CRUD
  tok() { grep -aoE "name=['\"]agenda_csrf['\"][^>]*value=['\"][a-f0-9]+|agenda_csrf['\"]? *[:=] *['\"][a-f0-9]{32,}" $OUT | grep -oE '[a-f0-9]{32,}' | head -1; }
  CLEAN+=("sqlite3 $ADB \"delete from contact where name like 'GUITEST%'\"")
  req "address_book: new" 200 "$(Ux address_book)" -d new=1; local T; T=$(tok)
  req "address_book: create GUITEST contact" "200|302" "$(Ux address_book)" -F save=Save -F agenda_csrf=$T -F type=external -F id= -F address_book_options=new_contact -F name=GUITEST_t6 -F last_name=Contact -F work_phone=5551061 -F email=guitest@example.invalid -F address_book_status=isPublic
  id=$(sqlite3 $ADB "select id from contact where name='GUITEST_t6'"); expect "address_book: stored" test -n "$id"
  req "address_book: show" 200 "$(Ux address_book "action=show&type=external&id=$id")"; expect "address_book: show has phone" has 5551061
  req "address_book: edit" "200|302" "$(Ux address_book)" -F commit=Save -F agenda_csrf=$T -F id=$id -F type=external -F address_book_options=new_contact -F name=GUITEST_t6 -F last_name=Edited -F work_phone=5551062 -F address_book_status=isPrivate
  expect "address_book: edit persisted" test "$(sqlite3 $ADB "select last_name||telefono from contact where id=$id")" = Edited5551062
  req "address_book: delete" "200|302" "$(Ux address_book "select_directory_type=external")" -d delete=Delete -d agenda_csrf=$T -d "contact_$id=on"
  expect "address_book: gone" test -z "$(sqlite3 $ADB "select id from contact where name='GUITEST_t6'")"
}

########################################################################## 9 endpoint provisioning
s_endpoint() {
  echo "=== endpointconfig2"
  local MAC=00:00:5E:00:53:01 id ECT ext=7901
  EPQ() { my -e "use endpointconfig; $1"; }
  [ -n "$(mx "SELECT 1 FROM users WHERE extension='$ext' AND name LIKE 'GUITEST%'")" ] || { skip "endpoint: GUITEST 7901 missing"; return; }
  [ -z "$(EPQ "select id from endpoint where mac_address='$MAC'")" ] || { fail "endpoint $MAC exists"; return; }
  req "endpoint_configurator page" 200 "$(Ux endpoint_configurator)"
  ECT=$(grep -aoE "endpointconfig_csrf['\"][^>]*value=['\"][a-f0-9]+" $OUT | grep -oE '[a-f0-9]{32,}' | head -1); [ -z "$ECT" ] && ECT=$(grep -aoE 'CSRF_TOKEN[^;]{0,20}"[a-f0-9]{32,}' $OUT | grep -oE '[a-f0-9]{32,}' | head -1)
  P() { curl -sk -b $jar -c $jar -o $OUT -w '%{http_code}' -H "X-CSRF-Token: $ECT" "$base/index.php?menu=endpoint_configurator&rawmode=yes" -d menu=endpoint_configurator -d rawmode=yes "$@"; }
  CLEAN+=("i=\$(MYSQL_PWD=\"\$TLANIA_MYSQL_PW\" mariadb -uroot -N -B -e \"select id from endpointconfig.endpoint where mac_address='$MAC'\"); [ -n \"\$i\" ] && curl -sk -b $jar -o /dev/null -H 'X-CSRF-Token: $ECT' '$base/index.php?menu=endpoint_configurator&rawmode=yes' -d menu=endpoint_configurator -d rawmode=yes -d action=forgetSelected -d \"selection[]=\$i\"; find $TFTP_ROOT /var/www/html/provisioning* -maxdepth 2 -iname '*00005e005301*' -delete 2>/dev/null; true")
  echo "  scan: skipped on purpose (only TEST-NET allowed; nothing to discover there)"
  printf 'Vendor,Model,MAC,Ext,IP,Mask,GW,DNS1,Bridge,Time_Zone,DNS2\nGrandstream,GXP2160,%s,%s,192.0.2.51,255.255.255.0,192.0.2.1,192.0.2.1,1,,\n' $MAC $ext > $W6/ep.csv
  req "endpoint: upload CSV (Grandstream GXP2160, $MAC -> $ext)" 200 "$(Ux endpoint_configurator "rawmode=yes&action=upload")" -H "X-CSRF-Token: $ECT" -F "endpointfile=@$W6/ep.csv;type=text/csv"; echo "  $(head -c 200 $OUT)"
  id=$(EPQ "select id from endpoint where mac_address='$MAC'"); expect "endpoint: stored" test -n "$id"; [ -n "$id" ] || return
  EPQ "select e.id,e.mac_address,mo.name,ma.name,a.account from endpoint e left join model mo on mo.id=e.id_model left join manufacturer ma on ma.id=e.id_manufacturer left join endpoint_account a on a.id_endpoint=e.id where e.id=$id" | sed 's/^/  db: /'
  # no hay teléfono en la red y los escaneos se limitan a TEST-NET: se emula lo que registra un escaneo (la
  # IP del endpoint); configStart solo selecciona endpoints con last_known_ipv4 (paloSantoEndpoints:428)
  EPQ "update endpoint set last_known_ipv4='192.0.2.51' where id=$id"
  CODE=$(P -d action=configStart -d "selection[]=$id"); echo "  config $CODE $(head -c 150 $OUT)"; expect "endpoint: configStart success" jsonok "d['status']=='success'"
  local H H2 i; H=$(python3 -c "import json; print(json.load(open('$OUT')).get('estadoClienteHash') or '')")
  for i in $(seq 1 30); do curl -sk -b $jar -c $jar -o $OUT --max-time 10 "$(Ux endpoint_configurator "rawmode=yes&action=configStatus&clientstatehash=$H&endpointconfig_csrf=$ECT")"
    H2=$(python3 -c "import json; print(json.load(open('$OUT')).get('estadoClienteHash') or '')" 2>/dev/null); grep -q quit $OUT && break; [ -n "$H2" ] && [ "$H2" != mismatch ] && H=$H2; done
  for i in $(seq 1 60); do P -d action=loadStatus >/dev/null; python3 -c "import json,sys; sys.exit(0 if json.load(open('$OUT'))['configInProgress'] else 1)" 2>/dev/null || break; sleep 1; done
  P -d action=getConfigLog >/dev/null; python3 -c "import json; print(json.load(open('$OUT'))['log'])" 2>/dev/null | cut -c1-200 | sed 's/^/  log: /'
  local f; f=$(find "$TFTP_ROOT" -maxdepth 2 -iname '*00005e005301*' | head -3); echo "  files: $f"
  expect "endpoint: provisioning file cfg00005e005301xx generated in $TFTP_ROOT" test -n "$f"
  for x in $f; do ls -lZ $x | sed 's/^/  /'; done
  local g; g=$(echo "$f" | head -1)
  expect "endpoint: config carries the SIP account $ext and the server" sh -c "[ -n '$g' ] && grep -aq 'P35=$ext' $g && grep -aqE 'P47=[0-9.]+' $g"
  tr '&' '\n' < $g 2>/dev/null | grep -aE '^P(35|36|47|270)=' | head -4 | sed 's/^/  cfg: /'
  [ -n "$g" ] && curl -s --max-time 10 -o $W6/tftp.bin "tftp://127.0.0.1/$(basename $g)"
  expect "endpoint: TFTP GET returns the same file" sh -c "[ -n '$g' ] && cmp -s $W6/tftp.bin $g"
  CODE=$(P -d action=forgetSelected -d "selection[]=$id"); echo "  forget $CODE $(head -c 100 $OUT)"
  expect "endpoint: forgotten" test -z "$(EPQ "select id from endpoint where mac_address='$MAC'")"
  expect "endpoint: provisioning files removed" sh -c "! find $TFTP_ROOT -maxdepth 2 -iname '*00005e005301*' | grep -q ."
}

########################################################################## 10 panel, geoip, storage, extras
s_panel() {
  echo "=== operator panel, geoip, storage, extras"
  req "control_panel page" 200 "$(Ux control_panel)"
  echo "  page mentions $TRUNK: $(grep -ac "$TRUNK" $OUT), 7901: $(grep -ac 7901 $OUT)"
  # el estado de carga de la página es md5(serialize(array())); el flujo SSE envía después el estado completo de la PBX
  local h0; h0=$(php -r 'echo md5(serialize(array()));')
  CODE=$(curl -sk -b $jar -c $jar -o $OUT -w '%{http_code}' --max-time 8 "$(Ux control_panel "rawmode=yes&action=pbxStatus&clientstatehash=$h0&serverevents=true")"); echo "  pbxStatus SSE HTTP $CODE, $(stat -c %s $OUT) bytes"
  expect "control_panel: pbxStatus SSE answered" test "$CODE" = 200
  head -c 400 $OUT | tr '\n' ' ' | sed 's/^/  /'; echo
  # las extensiones son los objetos "phones" (los estacionamientos y las colas también llevan una clave "extension")
  expect "control_panel: live data lists extensions" sh -c "grep -aq '\"objtype\":\"phones\"' $OUT"
  # $TRUNK es una troncal del servidor del laboratorio que ninguna etapa crea; una instalación nueva no tiene ninguna (la página
  # aun así la "menciona" mediante icon_trunk2.png): se verifica solo donde existe
  if [ "$(mx "SELECT COUNT(*) FROM trunks WHERE channelid='$TRUNK'")" = 1 ]; then
    expect "control_panel: live data shows $TRUNK" sh -c "grep -aq '$TRUNK' $OUT"
  else
    skip "control_panel: live data shows $TRUNK (no trunk $TRUNK in asterisk.trunks on this system)"
  fi
  grep -aoE "\{[^{}]*${TRUNK}[^{}]*\}" $OUT | head -1 | cut -c1-250 | sed "s/^/  $TRUNK: /"
  systemctl status tlania-geoip-update.service --no-pager 2>/dev/null | sed -n '3p;$p' | cut -c1-160 | sed 's/^/  geoip-update: /'
  systemctl list-timers --all --no-pager 2>/dev/null | grep -i geoip | cut -c1-160 | sed 's/^/  timer: /'
  req "control_panel: queueStats" 200 "$(Ux control_panel "rawmode=yes&action=queueStats")"
  req "sec_geoip_key page" 200 "$(Ux sec_geoip_key)"
  req "sec_geoip_map page" 200 "$(Ux sec_geoip_map)"
  echo "  geoip db: $(find /usr/share/GeoIP/ -maxdepth 1 -type f \( -iname '*mmdb*' -o -iname '*dat*' \) -printf '%TF %f\n' 2>/dev/null | head -3 | paste -sd' ')"
  echo "  geoip update: $(systemctl list-timers --all 2>/dev/null | grep -i geoip | awk '{print $NF}' | paste -sd' ') $(ls /etc/cron.*/*geo* 2>/dev/null | paste -sd' ')"
  /usr/sbin/tlania-helper fwconfig --isactivegeoip 2>&1 | head -2 | sed 's/^/  isactivegeoip: /'
  req "storage page" 200 "$(Ux storage)"; sed -n '/tlania_framework_webCommon/,$p' $OUT | sed 's/<[^>]*>/ /g' | tr -s ' \t' | grep -E '/dev/|sd[a-z]|vd[a-z]|nvme' | head -3 | cut -c1-150 | sed 's/^/  /'
  # Tlania Meet se retiró de esta versión (EXT-001): su menú ya no debe existir
  no_meet_menu() { command -v sqlite3 >/dev/null && [ -z "$(sqlite3 /var/www/db/menu.db "select id from menu where id='meet'")" ]; }
  expect "meet menu retired (EXT-001)" no_meet_menu
  local m; for m in $(sqlite3 /var/www/db/menu.db "select id from menu where id like '%extra%' or id in ('vtigercrm','a2billing','sugarcrm')" 2>/dev/null); do req "extras menu $m" "200|302" "$(Ux $m)"; done
}

########################################################################## 11 recordings + MOH
s_rec() {
  echo "=== system recordings + music on hold"
  local A=/admin/config.php R=$W6/guitest.wav rid m
  mkwav() { php -r '$n=8000*(int)$argv[2];$d="";for($i=0;$i<$n;$i++)$d.=pack("v",(int)(3000*sin(2*M_PI*440*$i/8000))&0xFFFF);file_put_contents($argv[1],"RIFF".pack("V",36+strlen($d))."WAVEfmt ".pack("VvvVVvv",16,1,1,8000,16000,2,16)."data".pack("V",strlen($d)).$d);' "$1" "$2"; }
  mkwav $R 2; cp $R $W6/guitest_t6moh.wav
  [ -z "$(mx "select id from recordings where displayname='guitest_t6rec'")" ] || { fail "recording exists"; return; }
  CLEAN+=("for i in \$(MYSQL_PWD=\"\$TLANIA_MYSQL_PW\" mariadb -uroot -N -B -e \"select id from asterisk.recordings where displayname='guitest_t6rec'\"); do $IW/web.sh $W6/rd.html '$A?display=recordings&action=delete&id='\$i -e '$base$A' >/dev/null; done; rm -f /var/lib/asterisk/sounds/custom/guitest_t6rec.wav; [ -d /var/lib/asterisk/moh/guitestt6 ] && $IW/web.sh $W6/md.html '$A?display=music&extdisplay=guitestt6&action=delete' -e '$base$A' >/dev/null; rm -rf /var/lib/asterisk/moh/guitestt6; true")
  web $W6/r1.html "$A?display=recordings" -e "$base$A" >/dev/null
  local c; c=$(web $W6/r2.html "$A?display=recordings" -e "$base$A?display=recordings" -F display=recordings -F action=recordings_start -F usersnum= -F "ivrfile=@$R;filename=guitest_t6rec.wav;type=audio/wav")
  expect "recordings: upload accepted (HTTP $c)" sh -c "grep -q 'successfully uploaded\|fue subido correctamente' $W6/r2.html"
  c=$(web $W6/r3.html "$A?display=recordings" -e "$base$A?display=recordings" --data "display=recordings&action=recorded&usersnum=&rname=guitest_t6rec&suffix=wav&Submit=Save")
  rid=$(mx "select id from recordings where displayname='guitest_t6rec'"); expect "recordings: stored (id=$rid, HTTP $c)" test -n "$rid"
  local f=/var/lib/asterisk/sounds/custom/guitest_t6rec.wav
  expect "recordings: file in sounds/custom" test -s $f
  ls -lZ $f 2>/dev/null | sed 's/^/  /'
  if [ "$OS" = el ]; then expect "recordings: SELinux type is asterisk-readable (not tmp_t/user_tmp_t/httpd_tmp_t)" sh -c "ls -Z $f | grep -vqE 'tmp_t'"
  else expect "recordings: file readable by the asterisk user (no SELinux on $OS)" runuser -u asterisk -- test -r $f; fi
  m=$(logmark)
  ast "channel originate Local/musiconhold@app-blackhole application Playback custom/guitest_t6rec" >/dev/null; sleep 4
  logslice $m | grep -E "guitest_t6rec|Playback" | head -3 | cut -c1-200 | sed 's/^/  ast: /'
  expect "recordings: Asterisk played custom/guitest_t6rec" sh -c "tail -n +$((m+1)) /var/log/asterisk/full | grep -q \"Playing 'custom/guitest_t6rec\""
  expect "recordings: no 'Unable to open' / 'not found'" sh -c "! tail -n +$((m+1)) /var/log/asterisk/full | grep -qiE 'guitest_t6rec.*(unable|not found|failed)'"
  # MOH category + upload
  web $W6/m1.html "$A?display=music" -e "$base$A" --data "display=music&action=addednew&extdisplay=guitestt6" >/dev/null
  expect "music: category directory created" test -d /var/lib/asterisk/moh/guitestt6
  c=$(web $W6/m2.html "$A?display=music&extdisplay=guitestt6" -e "$base$A?display=music&extdisplay=guitestt6" -F display=music -F extdisplay=guitestt6 -F action=addedfile -F "mohfile=@$W6/guitest_t6moh.wav;type=audio/wav")
  ls -lZ /var/lib/asterisk/moh/guitestt6/ 2>/dev/null | tail -n +2 | sed 's/^/  /'
  expect "music: uploaded file in the category (HTTP $c)" sh -c "ls /var/lib/asterisk/moh/guitestt6/ | grep -q guitest_t6moh"
  apply >/dev/null && pass "apply config" || fail "apply config"
  ast "moh reload" >/dev/null; ast "moh show classes" | grep -A2 -i guitestt6 | head -3 | sed 's/^/  /'
  expect "music: class guitestt6 loaded by Asterisk" sh -c "asterisk -rx 'moh show classes' | grep -qi 'Class: guitestt6'"
  m=$(logmark)
  ast "channel originate Local/musiconhold@app-blackhole application MusicOnHold guitestt6,3" >/dev/null; sleep 5
  logslice $m | grep -iE "guitestt6|music on hold" | head -3 | cut -c1-200 | sed 's/^/  ast: /'
  expect "music: Asterisk started MOH class guitestt6" sh -c "tail -n +$((m+1)) /var/log/asterisk/full | grep -qiE \"(Started|start) music on hold.*guitestt6\""
  expect "music: no read errors for the uploaded file" sh -c "! tail -n +$((m+1)) /var/log/asterisk/full | grep -iE 'guitest_t6moh' | grep -qiE 'unable|fail|error'"
  # removal
  web $W6/r4.html "$A?display=recordings&action=delete&id=$rid" -e "$base$A" >/dev/null
  expect "recordings: deleted from DB" test -z "$(mx "select id from recordings where displayname='guitest_t6rec'")"
  echo "  file after delete: $(ls $f 2>&1 | tail -1)"
  web $W6/m3.html "$A?display=music&extdisplay=guitestt6&action=delete" -e "$base$A" >/dev/null
  expect "music: category removed" test ! -d /var/lib/asterisk/moh/guitestt6
  apply >/dev/null
}

for s in "${@:-xmpp_pk mail fw f2b backup reports agenda endpoint panel rec}"; do for t in $s; do s_$t; done; done
[ "$FAILED" = 0 ]
