#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# dest/dpick imprimen dos sobrescrituras de formulario ("gotoN=sel sel=value"): su $(...) sin comillas se divide a propósito
# shellcheck disable=SC2046
# Etapa 4: cada objeto GUITEST mediante los formularios de la GUI de tlaniaPBX: grupo de timbre 7910, cola 7920,
# conferencia 7930, anuncio, IVR, grupo horario + condición horaria, control de flujo de llamadas (día/noche),
# destino misceláneo, destino personalizado, DISA, callback, vmblast 7960, set CallerID, paging 7950,
# follow-me 7905 (y grupo de timbre 7911 → 7905), aplicaciones misceláneas 7941-7949 (puntos de entrada), ruta entrante DID 7977, lista negra,
# ruta saliente GUITEST-OUT (solo $PSTN_NUMBER, mediante $TRUNK, primera en el orden).
# Defecto conocido del producto sorteado aquí: las entradas de IVR con "Return to IVR" desactivado fallan en MariaDB
# en modo estricto (ivr/functions.inc.php:708 inserta '' en ivr_ret tinyint) -> entries[ivr_ret][]=0.
. ./lib.sh; need_tlania
EXT="from-did-direct,7902,1"; EXT3="from-did-direct,7903,1"; HUP="app-blackhole,hangup,1"
row() { echo "  db: $(mx "$1" | tr '\n' ' ' | cut -c1-200)"; }
mk() { local label=$1; shift; local code; code=$(gpost "$@"); echo "$label HTTP $code $(grep -o 'class="[^"]*error[^"]*"[^<]*<[^>]*>[^<]*' $W/last.html | head -1 | cut -c1-150)"; }
# preflight: los números GUITEST están libres de datos ajenos
for id in 7910 7911 7920 7930 7941 7942 7943 7944 7945 7946 7947 7948 7949 7950 7960 7977; do
  n=$(mx "SELECT (SELECT COUNT(*) FROM ringgroups WHERE grpnum='$id' AND description NOT LIKE 'GUITEST%')+(SELECT COUNT(*) FROM queues_config WHERE extension='$id' AND descr NOT LIKE 'GUITEST%')+(SELECT COUNT(*) FROM meetme WHERE exten='$id' AND description NOT LIKE 'GUITEST%')+(SELECT COUNT(*) FROM miscapps WHERE ext='$id' AND description NOT LIKE 'GUITEST%')+(SELECT COUNT(*) FROM users WHERE extension='$id')")
  [ "$n" = 0 ] || { echo "ABORT: $id in use"; exit 2; }
done
[ -z "$(mx "SELECT 1 FROM ringgroups WHERE grpnum='7910'")" ] && mk RG "display=ringgroups" mainform account=7910 description="GUITEST RG" grplist=$'7902\n7903' strategy=ringall grptime=15 alertinfo='<http://127.0.0.1/guitest>;info=guitest-rg' $(dest 0 core_032059588d9d2d4bb67c6abeccbb6b51 $HUP)
row "SELECT grpnum,strategy,grplist,postdest,alertinfo FROM ringgroups WHERE grpnum=7910"
[ -z "$(mx "SELECT 1 FROM queues_config WHERE extension='7920'")" ] && mk QUEUE "display=queues" mainform account=7920 name="GUITEST Q" members="7903,0" strategy=ringall timeout=15 maxwait=30 $(dest 0 core_032059588d9d2d4bb67c6abeccbb6b51 $HUP)
row "SELECT extension,descr,dest FROM queues_config WHERE extension=7920"; row "SELECT data FROM queues_details WHERE id=7920 AND keyword='member'"
[ -z "$(mx "SELECT 1 FROM meetme WHERE exten='7930'")" ] && mk CONF "display=conferences" mainform account=7930 name="GUITEST CONF"
row "SELECT exten,description,options FROM meetme WHERE exten=7930"
[ -z "$(mx "SELECT 1 FROM announcement WHERE description='GUITEST ANN'")" ] && mk ANN "display=announcement" mainform description="GUITEST ANN" $(dest 0 core0 $EXT)
ANN=$(mx "SELECT announcement_id FROM announcement WHERE description='GUITEST ANN'"); row "SELECT announcement_id,recording_id,post_dest FROM announcement WHERE description='GUITEST ANN'"
[ -z "$(mx "SELECT 1 FROM ivr_details WHERE name='GUITEST IVR'")" ] && mk IVR "display=ivr&action=add" frm_ivr name="GUITEST IVR" description="GUITEST IVR" "entries[ext][]=1" "entries[goto][]=$EXT" "+entries[ivr_ret][]=0" invalid_destination=$HUP timeout_destination=$HUP timeout_time=10 action=save
IVR=$(mx "SELECT id FROM ivr_details WHERE name='GUITEST IVR'"); row "SELECT ivr_id,selection,dest FROM ivr_entries WHERE ivr_id='$IVR'"
[ -z "$(mx "SELECT 1 FROM timegroups_groups WHERE description='GUITEST TG'")" ] && mk TG "display=timegroups" frm_timegroups description="GUITEST TG" "times[new][hour_start]=0" "times[new][minute_start]=0" "times[new][hour_finish]=23" "times[new][minute_finish]=59" "times[new][wday_start]=mon" "times[new][wday_finish]=sun" "times[new][mday_start]=-" "times[new][mday_finish]=-" "times[new][month_start]=-" "times[new][month_finish]=-"
TG=$(mx "SELECT id FROM timegroups_groups WHERE description='GUITEST TG'"); row "SELECT timegroupid,time FROM timegroups_details WHERE timegroupid='$TG'"
[ -z "$(mx "SELECT 1 FROM timeconditions WHERE displayname='GUITEST TC'")" ] && mk TC "display=timeconditions" mainform displayname="GUITEST TC" time=$TG $(dest 0 core0 $EXT) $(dest 1 core1 $EXT3)
TC=$(mx "SELECT timeconditions_id FROM timeconditions WHERE displayname='GUITEST TC'"); row "SELECT timeconditions_id,time,truegoto,falsegoto FROM timeconditions WHERE timeconditions_id='$TC'"
DN=$(mx "SELECT MIN(n) FROM (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) t WHERE n NOT IN (SELECT ext FROM daynight)")
[ -z "$(mx "SELECT 1 FROM daynight WHERE dmode='fc_description' AND dest='GUITEST DN'")" ] && mk DAYNIGHT "display=daynight&action=add" mainform extdisplay=$DN fc_description="GUITEST DN" state=DAY $(dest 0 core0 $EXT) $(dest 1 core1 $EXT3) action=edited
DN=$(mx "SELECT ext FROM daynight WHERE dmode='fc_description' AND dest='GUITEST DN'"); row "SELECT ext,dmode,dest FROM daynight WHERE ext='$DN'"
[ -z "$(mx "SELECT 1 FROM miscdests WHERE description='GUITEST MD'")" ] && mk MISCDEST "display=miscdests" mainform description="GUITEST MD" destdial=7902 action=add
MD=$(mx "SELECT id FROM miscdests WHERE description='GUITEST MD'"); row "SELECT id,destdial FROM miscdests WHERE id='$MD'"
[ -z "$(mx "SELECT 1 FROM custom_destinations WHERE description='GUITEST CD'")" ] && mk CUSTOMDEST "display=customdests" mainform extdisplay="from-internal,7902,1" description="GUITEST CD" action=add
row "SELECT custom_dest,description FROM custom_destinations WHERE description='GUITEST CD'"
[ -z "$(mx "SELECT 1 FROM disa WHERE displayname='GUITEST DISA'")" ] && mk DISA "display=disa" mainform displayname="GUITEST DISA" pin=4321 context=from-internal digittimeout=5 resptimeout=10 action=add
DISA=$(mx "SELECT disa_id FROM disa WHERE displayname='GUITEST DISA'"); row "SELECT disa_id,pin,context FROM disa WHERE disa_id='$DISA'"
[ -z "$(mx "SELECT 1 FROM callback WHERE description='GUITEST CB'")" ] && mk CALLBACK "display=callback" mainform description="GUITEST CB" callbacknum=7902 sleep=1 $(dest 0 core0 $EXT3) action=add
CB=$(mx "SELECT callback_id FROM callback WHERE description='GUITEST CB'"); row "SELECT callback_id,callbacknum,destination FROM callback WHERE callback_id='$CB'"
[ -z "$(mx "SELECT 1 FROM vmblast WHERE grpnum='7960'")" ] && mk VMBLAST "display=vmblast" mainform account=7960 description="GUITEST VMB" "vmblast_list[]=7901" "+vmblast_list[]=7902" action=addGRP
row "SELECT grpnum,ext FROM vmblast_groups WHERE grpnum=7960"
[ -z "$(mx "SELECT 1 FROM setcid WHERE description='GUITEST SETCID'")" ] && mk SETCID "display=setcid" mainform description="GUITEST SETCID" cid_name="GTSETCID" cid_num=7999 $(dest 0 core0 $EXT) action=add
SC=$(mx "SELECT cid_id FROM setcid WHERE description='GUITEST SETCID'"); row "SELECT cid_id,cid_name,cid_num,dest FROM setcid WHERE cid_id='$SC'"
[ -z "$(mx "SELECT 1 FROM paging_config WHERE page_group='7950'")" ] && mk PAGING "display=paging&action=add" mainform pagenbr=7950 description="GUITEST PAGE" "pagelist[]=7902" "+pagelist[]=7903" action=submit
row "SELECT page_number,ext FROM paging_groups WHERE page_number=7950"
mk FOLLOWME "display=findmefollow&extdisplay=GRP-7905" mainform account=7905 grplist=$'7905\n7903' strategy=ringallv2 grptime=20 pre_ring=0 $(dest 0 core0 $EXT3) action=addGRP
row "SELECT grpnum,strategy,grplist,postdest FROM findmefollow WHERE grpnum=7905"
# grupo de timbre cuyo único miembro es 7905# (marcado a través de from-internal, así que corre su follow-me): su Alert-Info debe sobrevivir a los saltos Local FMPR/FMGL
[ -z "$(mx "SELECT 1 FROM ringgroups WHERE grpnum='7911'")" ] && mk RG2 "display=ringgroups" mainform account=7911 description="GUITEST RG FM" grplist='7905#' strategy=ringall grptime=15 alertinfo='<http://127.0.0.1/guitest>;info=guitest-fm' $(dest 0 core_032059588d9d2d4bb67c6abeccbb6b51 $HUP)
row "SELECT grpnum,grplist,alertinfo FROM ringgroups WHERE grpnum=7911"
# --- aplicaciones misceláneas 7941-7949 como puntos de entrada de marcado
f=$(gform "display=miscapps")
declare -A MA=( [7941]="announcement|GUITEST ANN" [7942]="ivr|GUITEST IVR" [7943]="timeconditions|GUITEST TC" [7944]="setcid|GUITEST SETCID" [7945]="customdests|GUITEST CD" [7946]="miscdests|GUITEST MD" [7947]="disa|GUITEST DISA" [7948]="callback|GUITEST CB" [7949]="daynight|GUITEST DN" )
for e in 7941 7942 7943 7944 7945 7946 7947 7948 7949; do
  sel=${MA[$e]%%|*}; lab=${MA[$e]#*|}
  [ -n "$(mx "SELECT 1 FROM miscapps WHERE ext='$e'")" ] && continue
  d=$(dpick $f 0 $sel "$lab") || { echo "no option '$lab' in $sel"; continue; }
  code=$(gpost "display=miscapps" mainform description="GUITEST MA $e" ext=$e enabled=1 $d action=add)
  echo "miscapp $e -> ${d##*=} HTTP $code"
done
mx "SELECT m.miscapps_id,m.ext,m.dest,f.enabled FROM miscapps m LEFT JOIN featurecodes f ON f.featurename=CONCAT('miscapp_',m.miscapps_id) WHERE m.description LIKE 'GUITEST%'"
# --- ruta entrante, lista negra, ruta saliente; Apply Config; dialplan generado
if [ -z "$(mx "SELECT 1 FROM incoming WHERE extension='7977'")" ]; then
  f=$(gform "display=did"); d=$(dpick $f 0 extensions "GUITEST 7902")
  code=$(gpost "display=did" mainform extension=7977 cidnum= description="GUITEST DID" $d action=addIncoming); echo "DID HTTP $code"
fi
mx "SELECT extension,cidnum,destination,description FROM incoming WHERE extension='7977'"
if ! ast "database show blacklist" | grep -q 5550199123; then
  code=$(gpost "display=blacklist" mainform number=5550199123 description="GUITEST BL" action=add); echo "BL HTTP $code"
fi
ast "database show blacklist" | grep -E "5550199123|blocked"
TR=$(mx "SELECT trunkid FROM trunks WHERE channelid='$TRUNK'")
if [ -z "$(mx "SELECT 1 FROM outbound_routes WHERE name='GUITEST-OUT'")" ]; then
  code=$(gpost "display=routing" mainform routename=GUITEST-OUT "pattern_pass[0]=$PSTN_NUMBER" "match_cid[0]=" "pattern_prefix[0]=" "prepend_digit[0]=" "trunkpriority[0]=$TR" route_seq=0 action=addroute); echo "ROUTE HTTP $code"
fi
RID=$(mx "SELECT route_id FROM outbound_routes WHERE name='GUITEST-OUT'")
mx "SELECT r.route_id,r.name,p.match_pattern_pass,t.trunk_id,s.seq FROM outbound_routes r JOIN outbound_route_patterns p USING(route_id) JOIN outbound_route_trunks t USING(route_id) JOIN outbound_route_sequence s USING(route_id) ORDER BY s.seq"
apply && echo APPLIED
for c in "7910@ext-group" "7920@ext-queues" "7930@ext-meetme" "7950@ext-paging" "7960@vmblast-grp" "7977@ext-did-0002" "7941@app-miscapps" "s@ivr-$IVR" "s@app-announcement-$ANN" "$TC@timeconditions" "$DN@app-daynight" "7904@ext-findmefollow"; do
  n=$(ast "dialplan show $c" | grep -c "^ *\[\?'\?\|=>"); echo "$c: $(ast "dialplan show $c" | grep -m2 -E "=>|^ +[0-9]" | tr -s ' ' | cut -c1-110 | tr '\n' ' ')"; done
ast "dialplan show $PSTN_NUMBER@outbound-allroutes" | grep -E "outrt|Include" | head -3; ast "dialplan show outrt-$RID" | grep -E "$PSTN_NUMBER|Gosub|dialout" | head -3
ast "queue show 7920" | head -4; ast "database show DAYNIGHT"
# Actualización AJAX del dashboard (quietmode info=info): JSON, no una respuesta vacía por un fatal de PHP
gget "type=tool&display=index&quietmode=1&info=info" $W/dash_info.json
check "DASHBOARD AJAX info: JSON with procinfo/sysinfo/syslog" "$(python3 -c 'import json,sys; d=json.load(open(sys.argv[1])); sys.exit(0 if all(k in d for k in ("procinfo","sysinfo","syslog")) else 1)' $W/dash_info.json 2>/dev/null && echo 0 || echo 1)" "$(head -c 120 $W/dash_info.json)"
# Página de follow-me en el idioma del servidor (es: "Modificar %s %S" hacía que sprintf lanzara excepción en PHP 8)
gget "display=findmefollow&extdisplay=GRP-7905" $W/fm_page.html
check "FOLLOW-ME page renders its form in the server language" "$(grep -q 'mainform' $W/fm_page.html && echo 0 || echo 1)" "$(wc -c < $W/fm_page.html) bytes"
summary
