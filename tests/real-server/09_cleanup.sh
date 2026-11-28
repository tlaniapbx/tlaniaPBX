#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Elimina cada objeto GUITEST mediante la GUI (página de edición + su formulario enviado con la acción de borrado),
# Apply Config, luego descarta los residuos de AstDB/registrar y las grabaciones de prueba de las llamadas 79xx hechas
# desde 00_start, y lista los sobrantes (la consulta "leftovers" no debe imprimir nada). Las filas de CDR/CEL permanecen.
. ./lib.sh; need_tlania
sipp_stop_all; hangup_ours
del() { # consulta formid [anulaciones]
  local q=$1 id=$2; shift 2; local code; code=$(gpost "$q" "$id" "$@"); echo "del $q HTTP $code"; }
for m in $(mx "SELECT miscapps_id FROM miscapps WHERE description LIKE 'GUITEST%'"); do del "display=miscapps&extdisplay=$m" mainform action=delete; done
RID=$(mx "SELECT route_id FROM outbound_routes WHERE name='GUITEST-OUT'"); [ -n "$RID" ] && del "display=routing&extdisplay=$RID" mainform action=delete
[ -n "$(mx "SELECT 1 FROM incoming WHERE extension='7977'")" ] && del "display=did&extdisplay=7977/" mainform action=delete
ast "database show blacklist" | grep -q 5550199123 && del "display=blacklist&extdisplay=5550199123" mainform action=delete extdisplay=5550199123
[ -n "$(mx "SELECT 1 FROM paging_config WHERE page_group='7950'")" ] && del "display=paging&extdisplay=7950&action=modify" mainform action=delete
[ -n "$(mx "SELECT 1 FROM findmefollow WHERE grpnum='7905'")" ] && del "display=findmefollow&extdisplay=GRP-7905" mainform action=delGRP
[ -n "$(mx "SELECT 1 FROM vmblast WHERE grpnum='7960'")" ] && del "display=vmblast&extdisplay=GRP-7960" mainform action=delete
[ -n "$(mx "SELECT 1 FROM ringgroups WHERE grpnum='7910'")" ] && del "display=ringgroups&extdisplay=GRP-7910" mainform action=delete
[ -n "$(mx "SELECT 1 FROM ringgroups WHERE grpnum='7911'")" ] && del "display=ringgroups&extdisplay=GRP-7911" mainform action=delete
[ -n "$(mx "SELECT 1 FROM queues_config WHERE extension='7920'")" ] && del "display=queues&extdisplay=7920" mainform action=delete
[ -n "$(mx "SELECT 1 FROM meetme WHERE exten='7930'")" ] && del "display=conferences&extdisplay=7930" mainform action=delete
for i in $(mx "SELECT cid_id FROM setcid WHERE description='GUITEST SETCID'"); do del "display=setcid&extdisplay=$i" mainform action=delete; done
for i in $(mx "SELECT callback_id FROM callback WHERE description='GUITEST CB'"); do del "display=callback&itemid=$i&extdisplay=$i" mainform action=delete; done
for i in $(mx "SELECT disa_id FROM disa WHERE displayname='GUITEST DISA'"); do del "display=disa&itemid=$i&extdisplay=$i" mainform action=delete; done
for i in $(mx "SELECT id FROM miscdests WHERE description='GUITEST MD'"); do del "display=miscdests&extdisplay=$i" mainform action=delete; done
[ -n "$(mx "SELECT 1 FROM custom_destinations WHERE description='GUITEST CD'")" ] && del "display=customdests&extdisplay=from-internal,7902,1" mainform action=delete
for i in $(mx "SELECT ext FROM daynight WHERE dmode='fc_description' AND dest='GUITEST DN'"); do del "display=daynight&extdisplay=$i&action=edit" mainform action=delete; done
for i in $(mx "SELECT timeconditions_id FROM timeconditions WHERE displayname='GUITEST TC'"); do del "display=timeconditions&itemid=$i&extdisplay=$i" mainform action=delete; done
for i in $(mx "SELECT id FROM timegroups_groups WHERE description='GUITEST TG'"); do web $W/tgdel.html "/admin/config.php?display=timegroups&extdisplay=$i&action=del" -e "$U" >/dev/null; echo "del timegroup $i"; done
for i in $(mx "SELECT id FROM ivr_details WHERE name='GUITEST IVR'"); do del "display=ivr&action=edit&extdisplay=$i" frm_ivr action=delete; done
for i in $(mx "SELECT announcement_id FROM announcement WHERE description='GUITEST ANN'"); do del "display=announcement&extdisplay=$i" mainform action=delete; done
for e in 7901 7902 7903 7905 7906 7907; do [ -n "$(mx "SELECT 1 FROM users WHERE extension='$e' AND name LIKE 'GUITEST%'")" ] && del "display=extensions&extdisplay=$e" frm_extensions action=del; done
apply && echo APPLIED
# residuo de AstDB dejado por códigos de función / registros de los dispositivos GUITEST eliminados
# (nunca el teléfono del laboratorio PHONE_EXT, que vive en el mismo rango 79xx)
ast "database show" | grep -E "^/(CALLTRACE|RECCONF)/79[0-9][0-9] |^/CustomDevstate/(DEV)?(CF|DND|FOLLOWME|PAGE)79[0-9][0-9] " | grep -vE "[/A-Z]$PHONE_EXT " | awk '{print $1}' | while read k; do ast "database del $(dirname "${k#/}") $(basename "$k")" >/dev/null; done
for k in $(ast "database show registrar/contact" | grep -oE "^/registrar/contact/79[0-9][0-9];@[0-9a-f]+" | grep -v "/$PHONE_EXT;"); do ast "database del registrar/contact ${k#/registrar/contact/}" >/dev/null; done
[ -s $T45/start ] && find /var/spool/asterisk/monitor -type f -newermt "@$(cat $T45/start)" -name '*-79[0-9][0-9]-*' ! -name "*-$PHONE_EXT-*" -delete
echo "== leftovers (must be empty):"
mx "SELECT 'users',extension FROM users WHERE extension BETWEEN '7900' AND '7999' AND extension <> '$PHONE_EXT' UNION ALL SELECT 'devices',id FROM devices WHERE id BETWEEN '7900' AND '7999' AND id <> '$PHONE_EXT' UNION ALL SELECT 'sip',id FROM sip WHERE id BETWEEN '7900' AND '7999' AND id <> '$PHONE_EXT' GROUP BY id
 UNION ALL SELECT 'miscapps',ext FROM miscapps WHERE description LIKE 'GUITEST%' UNION ALL SELECT 'route',name FROM outbound_routes WHERE name LIKE 'GUITEST%' UNION ALL SELECT 'did',extension FROM incoming WHERE extension='7977'
 UNION ALL SELECT 'paging',page_group FROM paging_config WHERE page_group='7950' UNION ALL SELECT 'fm',grpnum FROM findmefollow WHERE grpnum='7905' UNION ALL SELECT 'vmblast',grpnum FROM vmblast WHERE grpnum='7960'
 UNION ALL SELECT 'rg',grpnum FROM ringgroups WHERE grpnum IN ('7910','7911') UNION ALL SELECT 'queue',extension FROM queues_config WHERE extension='7920' UNION ALL SELECT 'queue_details',id FROM queues_details WHERE id='7920' GROUP BY id UNION ALL SELECT 'meetme',exten FROM meetme WHERE exten='7930'
 UNION ALL SELECT 'setcid',description FROM setcid WHERE description LIKE 'GUITEST%' UNION ALL SELECT 'callback',description FROM callback WHERE description LIKE 'GUITEST%' UNION ALL SELECT 'disa',displayname FROM disa WHERE displayname LIKE 'GUITEST%'
 UNION ALL SELECT 'miscdests',description FROM miscdests WHERE description LIKE 'GUITEST%' UNION ALL SELECT 'customdest',description FROM custom_destinations WHERE description LIKE 'GUITEST%' UNION ALL SELECT 'daynight',ext FROM daynight WHERE dest='GUITEST DN'
 UNION ALL SELECT 'tc',displayname FROM timeconditions WHERE displayname LIKE 'GUITEST%' UNION ALL SELECT 'tg',description FROM timegroups_groups WHERE description LIKE 'GUITEST%' UNION ALL SELECT 'ivr',name FROM ivr_details WHERE name LIKE 'GUITEST%' UNION ALL SELECT 'ivr_entries',ivr_id FROM ivr_entries WHERE ivr_id NOT IN (SELECT id FROM ivr_details)
 UNION ALL SELECT 'ann',description FROM announcement WHERE description LIKE 'GUITEST%' UNION ALL SELECT 'featurecode',featurename FROM featurecodes WHERE featurename LIKE 'miscapp_%' AND featurename NOT IN (SELECT CONCAT('miscapp_',miscapps_id) FROM miscapps)"
ast "database show" | grep -E "/(AMPUSER|DEVICE|CW|CF|CFB|CFU|DND|DAYNIGHT|blacklist|TC|RINGGROUP|QPENALTY)/?[^ ]*79[0-9][0-9]|5550199123|/DAYNIGHT/C0|/TC/1 " | grep -v "/${PHONE_EXT}[/ ]" | head
for d in /var/spool/asterisk/voicemail/default/79* /var/spool/asterisk/voicemail/device/79*; do [ -e "$d" ] && [ "${d##*/}" != "$PHONE_EXT" ] && echo "$d"; done
ast "pjsip show endpoints" | grep -E "Endpoint: +79" | grep -v "Endpoint: +${PHONE_EXT}[ /]" ; ast "dialplan show $PSTN_NUMBER@outbound-allroutes" | grep -c outrt
echo "== preserved: $TRUNK $(ast 'pjsip show contacts' | grep -o "$TRUNK/[^ ]* *[0-9a-f]* *[A-Za-z]*" | tr -s ' ') | DID 400 $(mx "SELECT destination FROM incoming WHERE extension='400'") | test-echo $(grep -c '^\[tlania-test-echo\]' /etc/asterisk/extensions_custom.conf) | route 9_outside $(mx "SELECT COUNT(*) FROM outbound_routes WHERE name='9_outside'")"
