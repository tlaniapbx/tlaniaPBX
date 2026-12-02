#!/bin/bash
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-3.0-or-later
# Escenarios de telefonía sobre los objetos GUITEST de 01/04, UAC/UAS de SIPp en 127.0.0.1.
# Uso: ./05_telephony.sh [escenario ...]   (por omisión: todos excepto la llamada real a la PSTN)
#   rg queue conf ivr ann tc daynight miscdest customdest setcid disa callback paging followme
#   cf dnd cw vm vmblast speeddial blind park atxfer blacklist outbound
# "outbound" realiza UNA llamada real mediante $TRUNK a $PSTN_NUMBER (<= 30 s): solo con PSTN=1, PSTN_NUMBER definido y cuando se nombra
# explícitamente o con PSTN=1.
. ./lib.sh; need_tlania
ONLY=" $* "; want() { [[ "$ONLY" == *" $1 "* ]] && return 0; [ "$ONLY" = "  " ] || return 1; [ "$1" != outbound ] || [ "${PSTN:-0}" = 1 ]; }
gen hold4 "p4000"; gen hold12 "p12000"; gen hold20 "p20000"; gen fc "p3000"
dialed() { logslice $LOG0 | grep -qE "Dial\(\"[^\"]*\", \"[^\"]*PJSIP/$1"; }   # ocurrió un Dial a PJSIP/$1
answered_by() { logslice $LOG0 | grep -qE "PJSIP/$1-[0-9a-f]+ answered"; }
for e in 7902 7903; do online $e >/dev/null || echo "WARN $e not online"; done
start() { hangup_ours; LOG0=$(logmark); T0=$(date '+%F %T'); }
if want rg; then start; M2=$(msgmark 7902); M3=$(msgmark 7903); rc=$(ucall 7901 7910 gen_hold4.xml)
  check "RINGGROUP 7910 ringall (GUI) → 7902&7903 dialed, answered" "$([ $rc = 0 ] && dialed '7902[^&"]*&PJSIP/7903' && echo 0 || echo 1)" "rc=$rc $(logslice $LOG0 | grep -m1 'Dial(' | cut -c60-200)"
  # la alerta Alert-Info del grupo pasa por dialparties.agi set_alertinfo() (hash SIPHEADERS,
  # sin chan_sip SIPAddHeader) y debe llegar al INVITE real de cada miembro
  a2=$(msgslice 7902 $M2 | grep -ciF 'Alert-Info: <http://127.0.0.1/guitest>;info=guitest-rg'); a3=$(msgslice 7903 $M3 | grep -ciF 'Alert-Info: <http://127.0.0.1/guitest>;info=guitest-rg')
  check "RINGGROUP 7910 Alert-Info (GUI) in the INVITE to 7902 and 7903" "$([ "$a2" -ge 1 ] && [ "$a3" -ge 1 ] && echo 0 || echo 1)" "7902=$a2 7903=$a3 $(msgslice 7902 $M2 | grep -i -m1 '^Alert-Info' | cut -c1-120)"; fi
# la cola contesta a quien llama antes de timbrar al miembro, así que la espera de quien llama es todo el presupuesto para
# alcanzar 7903: con 4 s una detención de ~2.5 s de la PBX hacía que quien llamaba abandonara (RINGCANCELED 3488
# y luego ABANDON); 12 s queda por debajo del tiempo de timbrado de 15 s del miembro. La espera más larga no debe ocultar una detención:
# ENTERQUEUE -> CONNECT (marcas de tiempo de queue_log) debe tardar como máximo QUEUE_CONNECT_MAX s (3 por omisión; las
# ejecuciones correctas conectan dentro del mismo segundo)
QUEUE_CONNECT_MAX=${QUEUE_CONNECT_MAX:-3}
[[ $QUEUE_CONNECT_MAX =~ ^[0-9]+$ ]] || { echo "ABORT: QUEUE_CONNECT_MAX must be whole seconds"; exit 2; }
# queue_wait: segundos desde el ENTERQUEUE de una llamada hasta su primer CONNECT en las líneas de queue_log de la entrada estándar
# (época|callid|cola|agente|EVENTO|...); vacío cuando la llamada nunca conectó
queue_wait() {
  awk -F'|' '$5 == "ENTERQUEUE" && !($2 in e) { e[$2] = $1 } $5 == "CONNECT" && ($2 in e) && !d { printf "%d\n", $1 - e[$2]; d = 1 }'
}
# queue_verdict RC QL: 0 cuando el SIPp de quien llama devolvió 0 y QL tiene ENTERQUEUE y un CONNECT dentro de QUEUE_CONNECT_MAX s
queue_verdict() {
  local w; w=$(queue_wait <<< "$2")
  [ "$1" = 0 ] && grep -q ENTERQUEUE <<< "$2" && grep -q '|CONNECT|' <<< "$2" && [ -n "$w" ] && [ "$w" -le "$QUEUE_CONNECT_MAX" ] && echo 0 || echo 1
}
if want queue; then start; QL0=$(wc -l < /var/log/asterisk/queue_log); rc=$(ucall 7901 7920 gen_hold12.xml); sleep 1
  ql=$(tail -n +$((QL0+1)) /var/log/asterisk/queue_log | grep '|7920|')
  qw=$(queue_wait <<< "$ql")
  check "QUEUE 7920 (GUI, static member 7903) → ENTERQUEUE+CONNECT in queue_log within ${QUEUE_CONNECT_MAX} s" "$(queue_verdict "$rc" "$ql")" "rc=$rc wait=${qw:-none}s (max ${QUEUE_CONNECT_MAX}s) ql=$(echo "$ql" | cut -d'|' -f3- | tr '\n' ' ')"
  echo "  queue_log: $(echo "$ql" | cut -d'|' -f3-5 | tr '\n' ' ')"; fi
if want conf; then start; gen hold15 "p15000"
  (ucall 7901 7930 gen_hold15.xml 5 >/dev/null &) ; (ucall 7907 7930 gen_hold15.xml 6 >/dev/null &); sleep 8
  n=$(ast "confbridge list 7930" | grep -cE "PJSIP/790[17]-"); ast "confbridge list 7930" | tail -n +3 | cut -c1-60
  check "CONFERENCE 7930 (GUI) → 2 participants in ConfBridge" "$([ "$n" = 2 ] && echo 0 || echo 1)" "participants=$n"; sleep 9; fi
if want ivr; then IVR=$(mx "SELECT id FROM ivr_details WHERE name='GUITEST IVR'"); start; gen ivr1 "p3000,d1,p5000"; rc=$(ucall 7901 7942 gen_ivr1.xml)
  check "IVR via miscapp 7942 (GUI) + DTMF 1 (SIP INFO) → ivr-$IVR option 1 → 7902" "$([ $rc = 0 ] && logslice $LOG0 | grep -q "Executing \\[1@ivr-$IVR" && dialed 7902 && echo 0 || echo 1)" "rc=$rc $(logslice $LOG0 | grep -E "ivr-$IVR|WARNING" | tail -2 | cut -c1-200)"; fi
if want ann; then ANN=$(mx "SELECT announcement_id FROM announcement WHERE description='GUITEST ANN'"); start; rc=$(ucall 7901 7941 gen_hold4.xml)
  check "ANNOUNCEMENT via miscapp 7941 → app-announcement-$ANN → 7902" "$([ $rc = 0 ] && logslice $LOG0 | grep -q "app-announcement-$ANN" && dialed 7902 && echo 0 || echo 1)" "rc=$rc"; fi
if want tc; then start; rc=$(ucall 7901 7943 gen_hold4.xml)
  check "TIME CONDITION via miscapp 7943 (TG mon-sun 00:00-23:59) → true → 7902" "$([ $rc = 0 ] && logslice $LOG0 | grep -q 'GotoIfTime' && dialed 7902 && echo 0 || echo 1)" "rc=$rc"; fi
if want daynight; then DN=$(mx "SELECT ext FROM daynight WHERE dmode='fc_description' AND dest='GUITEST DN'"); start; rc=$(ucall 7901 7949 gen_hold4.xml); d1=$(dialed 7902 && echo y)
  start; ucall 7901 "*28$DN" gen_fc.xml >/dev/null; s1=$(ast "database get DAYNIGHT C$DN" | sed -n 's/^Value: //p')
  start; rc2=$(ucall 7901 7949 gen_hold4.xml); d2=$(dialed 7903 && echo y)
  start; ucall 7901 "*28$DN" gen_fc.xml >/dev/null; s2=$(ast "database get DAYNIGHT C$DN" | sed -n 's/^Value: //p')
  check "DAY/NIGHT $DN: DAY→7902, *28$DN→NIGHT→7903, *28$DN→DAY" "$([ $rc = 0 ] && [ "$d1" = y ] && [ "$s1" = NIGHT ] && [ $rc2 = 0 ] && [ "$d2" = y ] && [ "$s2" = DAY ] && echo 0 || echo 1)" "rc=$rc d1=$d1 s1=$s1 rc2=$rc2 d2=$d2 s2=$s2"; fi
if want miscdest; then start; rc=$(ucall 7901 7946 gen_hold4.xml)
  check "MISC DESTINATION via miscapp 7946 → ext-miscdests → 7902" "$([ $rc = 0 ] && logslice $LOG0 | grep -q 'ext-miscdests' && dialed 7902 && echo 0 || echo 1)" "rc=$rc"; fi
if want customdest; then start; rc=$(ucall 7901 7945 gen_hold4.xml)
  check "CUSTOM DESTINATION via miscapp 7945 → from-internal,7902,1" "$([ $rc = 0 ] && dialed 7902 && echo 0 || echo 1)" "rc=$rc"; fi
if want setcid; then start; M=$(msgmark 7902); rc=$(ucall 7901 7944 gen_hold4.xml)
  fr=$(msgslice 7902 $M | grep -m1 -i '^From:')
  check "SET CALLERID via miscapp 7944 → 7902 sees From \"GTSETCID\" <sip:7999@" "$([ $rc = 0 ] && grep -q '"GTSETCID" <sip:7999@' <<< "$fr" && echo 0 || echo 1)" "rc=$rc from='$fr'"; fi
if want disa; then start; gen disa "p2500,dS:4321#,p2500,dS:7902#,p6000"; rc=$(ucall 7901 7947 gen_disa.xml)
  check "DISA via miscapp 7947: PIN 4321 + dial 7902" "$([ $rc = 0 ] && logslice $LOG0 | grep -q 'DISA(' && dialed 7902 && echo 0 || echo 1)" "rc=$rc $(logslice $LOG0 | grep -E 'Authenticate|DISA|disa' | tail -3 | cut -c1-160 | tr '\n' ' ')"; fi
if want callback; then start; M2=$(msgmark 7902); M3=$(msgmark 7903); gen cb "p2000"; rc=$(ucall 7901 7948 gen_cb.xml)
  wait_until 20 bash -c "tail -n +$((M3+1)) $W/uas_7903.msg | grep -q '^INVITE sip:7903'"; got3=$?
  i2=$(msgslice 7902 $M2 | grep -c '^INVITE sip:7902')
  check "CALLBACK via miscapp 7948 → callback 7902 → dest 7903" "$([ "$i2" -ge 1 ] && [ $got3 = 0 ] && echo 0 || echo 1)" "rc=$rc invites7902=$i2 got7903=$got3 $(logslice $LOG0 | grep -iE 'callback' | tail -2 | cut -c1-160)"; fi
if want paging; then start; M2=$(msgmark 7902); M3=$(msgmark 7903); rc=$(ucall 7901 7950 gen_hold4.xml)
  a2=$(msgslice 7902 $M2 | grep -ciE '^(Call-Info|Alert-Info):.*(answer|auto|intercom)'); a3=$(msgslice 7903 $M3 | grep -ciE '^(Call-Info|Alert-Info):.*(answer|auto|intercom)')
  check "PAGING 7950 (GUI) → page.agi to 7902+7903 with auto-answer header, both answered" "$([ $rc = 0 ] && logslice $LOG0 | grep -q 'AGI(\"PJSIP/7901-[0-9a-f]*\", \"page.agi\")' && logslice $LOG0 | grep -qE 'PJSIP/7902-[0-9a-f]+ answered Local/PAGE7902' && logslice $LOG0 | grep -qE 'PJSIP/7903-[0-9a-f]+ answered Local/PAGE7903' && [ $a2 -ge 1 ] && [ $a3 -ge 1 ] && echo 0 || echo 1)" "rc=$rc aa7902=$a2 aa7903=$a3 (tlaniaPBX pages with page.agi + ConfBridge, not app_page)"; fi
if want followme; then start; uas_stop 7905; ast "pjsip qualify 7905" >/dev/null; sleep 3; rc=$(ucall 7901 7905 gen_hold4.xml)
  check "FOLLOW-ME 7905 (GUI, 7905 offline) → ringallv2 7905-7903 → 7903 answers" "$([ $rc = 0 ] && logslice $LOG0 | grep -q 'Local/FMGL-7903@from-internal' && logslice $LOG0 | grep -qE 'PJSIP/7903-[0-9a-f]+ answered' && echo 0 || echo 1)" "rc=$rc $(logslice $LOG0 | grep -E 'Dial\(' | head -2 | cut -c60-200 | tr '\n' ' ')"; fi
if want followme; then start; M3=$(msgmark 7903); rc=$(ucall 7901 7911 gen_hold4.xml)
  a3=$(msgslice 7903 $M3 | grep -ciF 'Alert-Info: <http://127.0.0.1/guitest>;info=guitest-fm')
  check "RINGGROUP 7911 → follow-me 7905 → 7903: Alert-Info inherited through Local FMPR/FMGL (TD-30)" "$([ $rc = 0 ] && [ "$a3" -ge 1 ] && logslice $LOG0 | grep -q 'Local/FM' && echo 0 || echo 1)" "rc=$rc 7903=$a3 $(logslice $LOG0 | grep -m1 -o 'Local/FM[^ ,\"]*')"; fi
if want cf; then start; ucall 7902 '*727903' gen_fc.xml >/dev/null; cf=$(ast "database get CF 7902" | sed -n 's/^Value: //p')
  start; rc=$(ucall 7901 7902 gen_hold4.xml); ok=$(logslice $LOG0 | grep -qE 'PJSIP/7903-[0-9a-f]+ answered' && echo y)
  start; ucall 7902 '*73' gen_fc.xml >/dev/null; cf2=$(ast "database get CF 7902" | sed -n 's/^Value: //p')
  check "CALL FORWARD *727903 → DB CF/7902=7903, call to 7902 answered by 7903, *73 clears" "$([ "$cf" = 7903 ] && [ $rc = 0 ] && [ "$ok" = y ] && [ -z "$cf2" ] && echo 0 || echo 1)" "cf=$cf rc=$rc fwd=$ok after*73='$cf2'"; fi
if want dnd; then start; ucall 7903 '*78' gen_fc.xml >/dev/null; dnd=$(ast "database get DND 7903" | sed -n 's/^Value: //p')
  start; M3=$(msgmark 7903); rc=$(ucall 7901 7903 gen_hold4.xml); i3=$(msgslice 7903 $M3 | grep -c '^INVITE sip:7903')
  start; ucall 7903 '*79' gen_fc.xml >/dev/null; dnd2=$(ast "database get DND 7903" | sed -n 's/^Value: //p')
  check "DND *78 → DB DND/7903=YES, call to 7903 not delivered, *79 clears" "$([ "$dnd" = YES ] && [ $rc != 0 ] && [ $i3 = 0 ] && [ -z "$dnd2" ] && echo 0 || echo 1)" "dnd=$dnd rc=$rc invites=$i3 after*79='$dnd2'"; fi
if want cw; then gen hold15 "p15000"
  start; ucall 7902 '*71' gen_fc.xml >/dev/null; cw=$(ast "database get CW 7902" | sed -n 's/^Value: //p')
  M=$(msgmark 7902); (ucall 7901 7902 gen_hold15.xml 5 >/dev/null &); sleep 4; ucall 7903 7902 gen_hold4.xml 6 >/dev/null; sleep 1
  cwb=$(logslice $LOG0 | grep -c 'Set(DIALSTATUS_CW=BUSY)\|"1?Set(DIALSTATUS_CW=BUSY)"'); inv_off=$(msgslice 7902 $M | grep -c '^INVITE sip:7902')
  sleep 12; start; ucall 7902 '*70' gen_fc.xml >/dev/null; cw2=$(ast "database get CW 7902" | sed -n 's/^Value: //p')
  M=$(msgmark 7902); (ucall 7901 7902 gen_hold15.xml 5 >/dev/null &); sleep 4; rcw=$(ucall 7903 7902 gen_hold4.xml 6); inv_on=$(msgslice 7902 $M | grep -c '^INVITE sip:7902'); sleep 12
  check "CALL WAITING *71 off → 2nd call not offered to busy 7902 (goes busy→VM); *70 on → 2nd call offered" "$([ -z "$cw" ] && [ "$inv_off" = 1 ] && [ "$cw2" = ENABLED ] && [ "$inv_on" = 2 ] && [ $rcw = 0 ] && echo 0 || echo 1)" "cw_after*71='$cw' invites_off=$inv_off cwbusy=$cwb cw_after*70=$cw2 invites_on=$inv_on rc2nd_on=$rcw"; fi
if want vm; then start; gen vmleave "p14000" --pcap; n0=$(vmcount 7902 INBOX); rc=$(ucall 7901 '*7902' gen_vmleave.xml); sleep 2; n1=$(vmcount 7902 INBOX)
  check "VOICEMAIL leave *7902 (14 s audio) → INBOX 7902 $n0→$n1" "$([ "$n1" -gt "$n0" ] && echo 0 || echo 1)" "rc=$rc $(logslice $LOG0 | grep -E 'VoiceMail|app_voicemail' | tail -2 | cut -c1-200 | tr '\n' ' ')"
  start; o0=$(vmcount 7902 Old); gen vmget "p3500,dS:79022#,p6000,d1,p9000"; rc=$(ucall 7902 '*97' gen_vmget.xml); sleep 2; o1=$(vmcount 7902 Old)
  check "VOICEMAIL retrieve *97 + password 79022# + 1 (listen) → message moved to Old ($o0→$o1)" "$([ $rc = 0 ] && logslice $LOG0 | grep -q 'VoiceMailMain' && [ "$o1" -gt "$o0" ] && echo 0 || echo 1)" "rc=$rc $(logslice $LOG0 | grep -E 'Playback|VoiceMailMain|Incorrect|NOTICE' | tail -3 | cut -c40-200 | tr '\n' ' ')"; fi
if want vmblast; then start; gen vmleave "p7000,d1,p12000" --pcap; a0=$(vmcount 7901 INBOX); b0=$(vmcount 7902 INBOX); rc=$(ucall 7903 7960 gen_vmleave.xml); sleep 2; a1=$(vmcount 7901 INBOX); b1=$(vmcount 7902 INBOX)
  check "VMBLAST 7960 (GUI, 7901+7902) → one message in each INBOX (7901 $a0→$a1, 7902 $b0→$b1)" "$([ "$a1" -gt "$a0" ] && [ "$b1" -gt "$b0" ] && echo 0 || echo 1)" "rc=$rc"; fi
if want speeddial; then start; gen sdset "p3500,dS:11#,p3500,dS:7902#,p4000"; ucall 7901 '*75' gen_sdset.xml >/dev/null; sd=$(ast "database get AMPUSER/7901/speeddials 11" | sed -n 's/^Value: //p')
  start; rc=$(ucall 7901 '*011' gen_hold4.xml)
  check "SPEED DIAL *75 set 11=7902 (DTMF) then *011 → 7902" "$([ "$sd" = 7902 ] && [ $rc = 0 ] && dialed 7902 && echo 0 || echo 1)" "db=$sd rc=$rc"; ast "database del AMPUSER/7901/speeddials 11" >/dev/null; fi
if want blind; then start; x=$(xmlfor refer_uac.xml 7901); rc=$(cd $W && timeout 60 $SIPP -aa -sf $x -i 127.0.0.1 -p "$(sport 7901 7)" -mp "$(mport 7901 7)" -m 1 -timeout 40s -s 7902 -key caller 7901 -key xfer 7903 $PBX >$W/xfer.log 2>&1; echo $?)
  sleep 2; b2=$(ast "core show channels concise" | awk -F'!' '$1 ~ /^PJSIP\/7902-/ {print $13}'); b3=$(ast "core show channels concise" | awk -F'!' '$1 ~ /^PJSIP\/7903-/ {print $13}')
  check "BLIND TRANSFER (SIP REFER) 7901→7902, REFER to 7903 → 7902+7903 bridged" "$([ $rc = 0 ] && [ -n "$b2" ] && [ "$b2" = "$b3" ] && logslice $LOG0 | grep -q '7903@from-internal-xfer' && echo 0 || echo 1)" "rc=$rc bridge7902=$b2 bridge7903=$b3"; fi
if want park; then start; x=$(xmlfor refer_uac.xml 7901); rc=$(cd $W && timeout 60 $SIPP -aa -sf $x -i 127.0.0.1 -p "$(sport 7901 8)" -mp "$(mport 7901 8)" -m 1 -timeout 40s -s 7902 -key caller 7901 -key xfer 70 $PBX >$W/park.log 2>&1; echo $?)
  sleep 2; slot=$(logslice $LOG0 | grep -oE "Parking 'PJSIP/7902-[0-9a-f]+' in 'default' at space [0-9]+" | grep -oE '[0-9]+$' | head -1)
  rc2=1; [ -n "$slot" ] && rc2=$(ucall 7903 $slot gen_hold4.xml)
  check "PARKING: REFER to 70 → 7902 parked at $slot; 7903 dials $slot → ParkedCall bridged" "$([ $rc = 0 ] && [ -n "$slot" ] && [ "$rc2" = 0 ] && logslice $LOG0 | grep -q 'ParkedCall(' && echo 0 || echo 1)" "rc=$rc slot=$slot rc2=$rc2"; fi
if want atxfer; then start; gen hold25 "p25000"; (ucall 7901 7902 gen_hold25.xml 5 >/dev/null &); sleep 4
  c2=$(ours | grep '^PJSIP/7902-' | head -1); r=$(python3 $T45/ami.py Atxfer Channel=$c2 Exten=7903 Context=from-internal-xfer); sleep 5
  ast "channel request hangup $c2" >/dev/null; sleep 3
  b1=$(ast "core show channels concise" | awk -F'!' '$1 ~ /^PJSIP\/7901-/ {print $13}'); b3=$(ast "core show channels concise" | awk -F'!' '$1 ~ /^PJSIP\/7903-/ {print $13}')
  check "ATTENDED TRANSFER (AMI Atxfer by 7902 to 7903, then 7902 hangs up) → 7901+7903 bridged" "$([ -n "$b1" ] && [ "$b1" = "$b3" ] && echo 0 || echo 1)" "ami=$(echo $r | cut -c1-120) b7901=$b1 b7903=$b3"; sleep 2; fi
if want blacklist; then start; python3 $T45/ami.py Originate Channel=Local/7977@from-pstn Application=Wait Data=6 'CallerID=GT BL <5550199123>' Async=true >/dev/null; sleep 7
  bl=$(logslice $LOG0 | grep -c 'app-blacklist-check'); blk=$(logslice $LOG0 | grep -cE 'blacklisted|Zapateller|ss-noservice|Hangup\(.*app-blacklist|BLACKLIST'); d=$(dialed 7902 && echo y)
  check "BLACKLIST (GUI 5550199123) on inbound route DID 7977: blocked, 7902 not dialed" "$([ $bl -ge 1 ] && [ "$d" != y ] && echo 0 || echo 1)" "check=$bl blockedlines=$blk dialed=$d $(logslice $LOG0 | grep -A3 'app-blacklist-check' | grep -m3 Executing | cut -c60-170 | tr '\n' ' ')"
  start; python3 $T45/ami.py Originate Channel=Local/7977@from-pstn Application=Wait Data=6 'CallerID=GT OK <5550100000>' Async=true >/dev/null; sleep 7
  check "INBOUND ROUTE DID 7977 (GUI) from from-pstn, CID not blacklisted → 7902" "$(logslice $LOG0 | grep -q '__FROM_DID=7977' && dialed 7902 && echo 0 || echo 1)" "$(logslice $LOG0 | grep -m2 -E 'FROM_DID|Dial\(' | cut -c60-180 | tr '\n' ' ')"; fi
if want outbound; then RID=$(mx "SELECT route_id FROM outbound_routes WHERE name='GUITEST-OUT'"); start; gen out "p12000" --wait200 30000 --cancel; rc=$(ucall 7901 $PSTN_NUMBER gen_out.xml); sleep 3
  cdr=$(cdrq "SELECT CONCAT_WS('|',src,dst,disposition,billsec,dstchannel,lastdata) FROM cdr WHERE calldate>='$T0' AND dst='$PSTN_NUMBER' ORDER BY calldate DESC LIMIT 1")
  check "OUTBOUND ROUTE GUITEST-OUT (GUI) 7901→$PSTN_NUMBER via $TRUNK (real PSTN)" "$(ast "dialplan show $PSTN_NUMBER@outbound-allroutes" | grep -q "Included context 'outrt-$RID'" && logslice $LOG0 | grep -qE "macro-dialout-trunk,s,1\\([0-9]+,$PSTN_NUMBER" && [[ "$cdr" == *"|PJSIP/$TRUNK-"* ]] && echo 0 || echo 1)" "rc=$rc cdr=$cdr"
  echo "  cdr: $cdr"; echo "  route: $(logslice $LOG0 | grep -m1 -oE "Executing \\[$PSTN_NUMBER@outrt-[0-9]+" ) $(logslice $LOG0 | grep -m1 -oE 'Dial\("PJSIP/7901[^)]*' | cut -c1-120)"; fi
hangup_ours
summary
