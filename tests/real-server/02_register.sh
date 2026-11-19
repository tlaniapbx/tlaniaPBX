#!/bin/bash
# T4: PJSIP registration with digest auth for 7901-7903, 7907 and rejection of a wrong password
# (401 again, pjsip_distributor "Failed to authenticate" line, no contact added).
. ./lib.sh
LOG0=$(logmark)
for e in 7901 7902 7903 7907; do rc=$(sreg $e); has_contact "$e/sip:$e@127.0.0.1:$(sport $e)"; check "REG $e digest auth (rc=$rc)" "$([ $rc = 0 ] && has_contact "$e/sip:$e@127.0.0.1:$(sport $e)" && echo 0 || echo 1)" "$(tail -3 $W/reg_$e.log | tr '\n' ' ')"; done
rc=$(sreg 7903 3 bad)
sleep 1
logslice $LOG0 | grep -q "Request 'REGISTER' from '<sip:7903@127.0.0.1[^']*' failed for '127.0.0.1:$(sport 7903 3)'.*Failed to authenticate"; L1=$?
has_contact "7903/sip:7903@127.0.0.1:$(sport 7903 3)"; HC=$?
check "REG 7903 wrong password rejected (rc=$rc, logged, no contact)" "$([ $rc != 0 ] && [ $L1 = 0 ] && [ $HC != 0 ] && echo 0 || echo 1)" "rc=$rc log=$L1 contact=$HC; $(logslice $LOG0 | grep -m1 Failed)"
ast "pjsip show contacts" | grep 79
echo "RESUMEN PASS=$PASSED FAIL=$FAILED"
