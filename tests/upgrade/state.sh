#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Se ejecuta DENTRO del contenedor de pruebas (como root). Imprime el estado que la actualización debe
# conservar como líneas "clave=valor"; los secretos se imprimen solo como sha256 truncado, de modo que
# la salida pueda guardarse y compararse con diff en el host.
set -uo pipefail

h() { sha256sum | cut -c1-16; }
fh() { if [[ -f $1 ]]; then h <"$1"; else echo missing; fi; }
q() { MYSQL_PWD=$ROOTPW mariadb -uroot -N -B asterisk -e "$1" 2>/dev/null; }
qc() { MYSQL_PWD=$ROOTPW mariadb -uroot -N -B asteriskcdrdb -e "$1" 2>/dev/null; }

ROOTPW=$(sed -n 's/^mysqlrootpwd=//p' /etc/tlania.conf 2>/dev/null | head -n 1)
AST=/etc/asterisk

# archivos de usuario que deben permanecer idénticos byte a byte
echo "file.extensions_custom.conf=$(fh $AST/extensions_custom.conf)"
echo "file.pjsip_custom.conf=$(fh $AST/pjsip_custom.conf)"
echo "file.musiconhold.conf=$(fh $AST/musiconhold.conf)"
echo "file.tlaniapbx.logrotate=$(fh /etc/logrotate.d/tlaniapbx)"
echo "file.cron.hourly.tlaniaPBX=$(fh /etc/cron.hourly/tlaniaPBX)"

# secretos (solo hashes)
echo "secret.AMPDBPASS=$(sed -n 's/^\$amp_conf\[.AMPDBPASS.\][^=]*=[[:space:]]*//p' /etc/tlaniapbx.conf | h)"
echo "secret.AMPDBUSER=$(sed -n 's/^\$amp_conf\[.AMPDBUSER.\][^=]*=[[:space:]]*//p' /etc/tlaniapbx.conf | h)"
echo "secret.AMPMGRPASS.db=$(q "SELECT value FROM tlaniapbx_settings WHERE keyword='AMPMGRPASS'" | h)"
echo "secret.AMPMGRUSER.db=$(q "SELECT value FROM tlaniapbx_settings WHERE keyword='AMPMGRUSER'" | h)"
echo "secret.manager.conf=$(grep -E '^[[:space:]]*secret[[:space:]]*=' $AST/manager.conf 2>/dev/null | h)"
echo "secret.mysqlrootpwd=$(printf '%s' "$ROOTPW" | h)"
echo "secret.ampusers.admin=$(q "SELECT password_sha1 FROM ampusers WHERE username='admin'" | h)"
echo "secret.res_odbc=$(grep -iE '^[[:space:]]*(username|password)[[:space:]]*=' $AST/res_odbc_additional.conf 2>/dev/null | h)"

# datos de tlaniaPBX sembrados mediante core_*/voicemail_* (filas con hash)
echo "db.users.7001=$(q "SELECT * FROM users WHERE extension='7001'" | h)"
echo "db.devices.7001=$(q "SELECT * FROM devices WHERE id='7001'" | h)"
echo "db.sip.7001.rows=$(q "SELECT COUNT(*) FROM sip WHERE id='7001'")"
echo "db.sip.7001=$(q "SELECT keyword,data FROM sip WHERE id='7001' ORDER BY keyword" | h)"
trunkid=$(q "SELECT trunkid FROM trunks WHERE channelid='upgtrunk'")
echo "db.trunks.upgtrunk=$(q "SELECT * FROM trunks WHERE channelid='upgtrunk'" | h)"
echo "db.sip.trunk.rows=$(q "SELECT COUNT(*) FROM sip WHERE id='pjsip-${trunkid:-x}'")"
echo "db.sip.trunk=$(q "SELECT keyword,data FROM sip WHERE id='pjsip-${trunkid:-x}' ORDER BY keyword" | h)"

# cola 7100 (queues) y registros CDR sembrados
echo "db.queues_config.7100=$(q "SELECT * FROM queues_config WHERE extension='7100'" | h)"
echo "db.queues_details.7100.rows=$(q "SELECT COUNT(*) FROM queues_details WHERE id='7100'")"
echo "db.queues_details.7100=$(q "SELECT keyword,data,flags FROM queues_details WHERE id='7100' ORDER BY keyword,data" | h)"
echo "db.cdr.upgtest.rows=$(qc "SELECT COUNT(*) FROM cdr WHERE uniqueid LIKE 'upgtest-%'")"
echo "db.cdr.upgtest=$(qc "SELECT * FROM cdr WHERE uniqueid LIKE 'upgtest-%' ORDER BY uniqueid" | h)"
echo "db.cdr.rows=$(qc "SELECT COUNT(*) FROM cdr")"
# filas de cada tabla de las dos bases (una línea por tabla: rows.<base>.<tabla>=N)
for b in asterisk asteriskcdrdb; do
    MYSQL_PWD=$ROOTPW mariadb -uroot -N -B -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$b' AND table_type='BASE TABLE' ORDER BY table_name" 2>/dev/null |
    while read -r t; do
        echo "rows.$b.$t=$(MYSQL_PWD=$ROOTPW mariadb -uroot -N -B "$b" -e "SELECT COUNT(*) FROM \`$t\`" 2>/dev/null)"
    done
done

# configuración generada y lo que Asterisk cargó
echo "gen.files.7001=$(grep -lE '^\[7001\]' $AST/*.conf 2>/dev/null | xargs -r -n1 basename | tr '\n' ',')"
echo "gen.files.upgtrunk=$(grep -lE '^\[upgtrunk\]' $AST/*.conf 2>/dev/null | xargs -r -n1 basename | tr '\n' ',')"
echo "ast.endpoint.7001=$(asterisk -rx 'pjsip show endpoint 7001' 2>/dev/null | grep -c 'Endpoint:  7001')"
echo "ast.endpoint.upgtrunk=$(asterisk -rx 'pjsip show endpoint upgtrunk' 2>/dev/null | grep -c 'Endpoint:  upgtrunk')"
echo "ast.dialplan.7001=$(asterisk -rx 'dialplan show 7001@ext-local' 2>/dev/null | grep -c "'7001' =>")"
echo "ast.queue.7100=$(asterisk -rx 'queue show 7100' 2>/dev/null | grep -c '^7100 has')"
echo "ast.dialplan.custom7999=$(asterisk -rx 'dialplan show 7999@upgrade-test-custom' 2>/dev/null | grep -c "'7999' =>")"
echo "ast.macro.calls=$(asterisk -rx 'dialplan show' 2>/dev/null | grep -c 'Macro(')"
echo "gen.macro.extensions_additional=$(grep -c 'Macro(' $AST/extensions_additional.conf 2>/dev/null)"

# buzón de voz
echo "vm.conf.7001=$(grep -cE '^7001[[:space:]]*=>' $AST/voicemail.conf 2>/dev/null)"
echo "vm.ast.7001=$(asterisk -rx 'voicemail show users for default' 2>/dev/null | grep -cE '^default[[:space:]]+7001[[:space:]]')"

# líneas duplicadas que una reejecución de install_amp podría añadir
echo "dup.odbc.dsn=$(grep -cE '^\[MySQL-asteriskcdrdb\]' /etc/odbc.ini 2>/dev/null)"
echo "dup.crontab.asterisk=$(crontab -l -u asterisk 2>/dev/null | grep -v '^#' | sort | uniq -d | wc -l)"
echo "dup.extensions_custom.include=$(grep -c 'NoOp(upgrade-test custom line)' $AST/extensions_custom.conf 2>/dev/null)"
echo "dup.tlania.conf=$(grep -v '^#' /etc/tlania.conf 2>/dev/null | sort | uniq -d | wc -l)"
echo "dup.amportal.conf=$(grep -v '^#' /etc/amportal.conf 2>/dev/null | grep . | sort | uniq -d | wc -l)"

# archivos laterales que dpkg/install_amp dejan junto a la configuración conservada
echo "newfiles=$(find /etc /usr/src/tlaniaPBX /var/www/html /var/lib/asterisk -xdev \( -name '*.dpkg-new' -o -name '*.dpkg-old' -o -name '*.dpkg-dist' -o -name '*.ipbxnew' \) 2>/dev/null | sort | tr '\n' ',')"
