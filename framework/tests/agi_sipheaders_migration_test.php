<?php
/*
 * Regression test for the TD-30 migration of the live SIPAddHeader users in
 * the call-routing AGIs onto the HASH(__SIPHEADERS)/func-apply-sipheaders
 * mechanism. SIPAddHeader is a chan_sip-only application (chan_sip was
 * removed in Asterisk 21, target platform is Asterisk 24), so the old AGI
 * calls were silent no-ops on PJSIP: Alert-Info / ring-style headers never
 * reached the outbound INVITE.
 *
 * Migrated call sites:
 *   core/agi-bin/dialparties.agi     ALERT_INFO -> set_alertinfo() and
 *                                     SIPADDHEADER -> set_sipheader(); both
 *                                     now store the header in the inherited
 *                                     SIPHEADERS hash, and a guarded
 *                                     b(func-apply-sipheaders^s^1) is
 *                                     appended to the dialopts the AGI packs
 *                                     into ${ds}, because macro-dial's
 *                                     Dial(${ds}) (core/etc/extensions.conf)
 *                                     has no pre-dial hook of its own.
 *   directory/agi-bin/directory.agi  alert_info -> set_alertinfo() (migrated
 *                                     at library level; the call site is
 *                                     unchanged). Its dial path jumps into
 *                                     from-internal, whose generated Dials
 *                                     (macro-dial-one, macro-dialout-trunk)
 *                                     already carry the pre-dial hook.
 *   framework/amp_conf/agi-bin/phpagi.php + superfecta/agi/phpagi.php (twin):
 *                                     set_sipheader() emits
 *                                     Set(HASH(__SIPHEADERS,<h>)=<v>) via
 *                                     EXEC; set_alertinfo() wraps it; the
 *                                     chan_sip-only exec_sipaddheader() is
 *                                     kept as legacy (pinned by
 *                                     dead_api_removal_test.php).
 *
 * What this test CAN prove (source level):
 *   - no live call site invokes SIPAddHeader/exec_sipaddheader any more,
 *   - the hash store, the guarded dialopts pre-dial append, and the
 *     generator-side hooks exist,
 *   - chan_sip legacy emissions stay behind core_chan_sip_available() and
 *     the PJSIP emission (Asterisk 24 path) stays ungated.
 *
 * What this test CANNOT prove without a live PBX (needs lab validation):
 *   - that PJSIP_HEADER actually lands the header on the outbound INVITE and
 *     the phone changes its ring cadence,
 *   - that the __SIPHEADERS two-level inheritance survives every Local
 *     channel hop (ringallv2 FMPR/FMGL legs, ring-group confirmation legs),
 *   - runtime behavior on a chan_sip-loaded system (Asterisk <= 20) where
 *     func-apply-sipheaders falls back to SIPAddHeader,
 *   - AGI EXEC argument quoting/round-trip of header values with spaces.
 *
 * Usage: php framework/tests/agi_sipheaders_migration_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
 * Not packaged into the web root: install_amp copies amp_conf/ only.
 */

error_reporting(E_ALL);

$failures = 0;
function check($name, $ok, $detail = '') {
	global $failures;
	echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
	if (!$ok) {
		$failures++;
	}
}

/* Source body of a named function/method (first match, no nested closing
 * brace at the indentation level of the declaration is expected here). */
function fn_body($src, $func) {
	$m = array();
	if (!preg_match('/function\s+'.$func.'\s*\([^)]*\)\s*\{(.*?)\n[ \t]*\}/s', $src, $m)) {
		return false;
	}
	return $m[1];
}

$root = dirname(dirname(__DIR__));

/* 1. phpagi twins: hash-based storage, legacy helper kept. */
foreach (array(
	__DIR__.'/../amp_conf/agi-bin/phpagi.php' => 'framework/amp_conf/agi-bin/phpagi.php',
	$root.'/superfecta/agi/phpagi.php' => 'superfecta/agi/phpagi.php',
) as $path => $label) {
	$src = @file_get_contents($path);
	if ($src === false) {
		check("phpagi copy readable: $label", false, "cannot read $path");
		continue;
	}
	$body = fn_body($src, 'set_sipheader');
	check("set_sipheader() declared in $label", $body !== false);
	check("set_sipheader() stores HASH(__SIPHEADERS,...) via EXEC Set in $label",
		$body !== false && strpos($body, 'HASH(__SIPHEADERS,') !== false && strpos($body, "exec('Set'") !== false);

	$alert = fn_body($src, 'set_alertinfo');
	check("set_alertinfo() routes through set_sipheader() in $label",
		$alert !== false && strpos($alert, 'set_sipheader(') !== false);
	check("set_alertinfo() no longer calls exec_sipaddheader() in $label",
		$alert !== false && strpos($alert, 'exec_sipaddheader') === false);

	$pos = strpos($src, 'function exec_sipaddheader(');
	check("legacy exec_sipaddheader() kept (chan_sip-only API) in $label", $pos !== false);
	$legacy = fn_body($src, 'exec_sipaddheader');
	check("legacy exec_sipaddheader() still emits SIPAddHeader (chan_sip behavior unchanged) in $label",
		$legacy !== false && strpos($legacy, 'SIPAddHeader') !== false);
	check("exec_sipaddheader() documented chan_sip-only in $label",
		$pos !== false && stripos(substr($src, max(0, $pos - 500), 500), 'chan_sip') !== false);
}

/* 2. dialparties.agi: call sites migrated, pre-dial hook appended. */
$dp = @file_get_contents($root.'/core/agi-bin/dialparties.agi');
if ($dp === false) {
	check('dialparties.agi readable', false, 'cannot read '.$root.'/core/agi-bin/dialparties.agi');
	exit(1);
}
check('dialparties.agi no longer calls exec_sipaddheader()',
	strpos($dp, '->exec_sipaddheader(') === false);
check('dialparties.agi routes SIPADDHEADER through set_sipheader()',
	strpos($dp, '->set_sipheader(') !== false);
check('dialparties.agi still passes ALERT_INFO through set_alertinfo() (hash-based since TD-30)',
	strpos($dp, '->set_alertinfo(') !== false);
check('dialparties.agi contains no raw SIPAddHeader invocation',
	strpos($dp, "exec('SIPAddHeader'") === false);
check('dialparties.agi appends the func-apply-sipheaders pre-dial hook to the dialopts packed into ${ds}',
	strpos($dp, 'b(func-apply-sipheaders^s^1)') !== false);
check('dialparties.agi guards the append against an already-present b() option (no double application)',
	strpos($dp, 'strpos($dialopts,"b(func-apply-sipheaders")') !== false);

/* 3. directory.agi: no direct SIPAddHeader path; alert_info goes through the
 *    migrated library helper. */
$dsrc = @file_get_contents($root.'/directory/agi-bin/directory.agi');
check('directory.agi readable', $dsrc !== false);
if ($dsrc !== false) {
	check('directory.agi has no direct SIPAddHeader/exec_sipaddheader call',
		strpos($dsrc, 'exec_sipaddheader') === false && strpos($dsrc, 'SIPAddHeader') === false);
	check('directory.agi still calls set_alertinfo() (hash-based through phpagi)',
		strpos($dsrc, 'set_alertinfo(') !== false);
}

/* 4. Downstream hook availability and chan_sip gating (static evidence from
 *    the dialplan generator; core/functions.inc.php is not modified). */
$core = @file_get_contents($root.'/core/functions.inc.php');
check('core/functions.inc.php readable', $core !== false);
if ($core !== false) {
	check('generator still emits func-set-sipheader storing into the hash',
		strpos($core, 'func-set-sipheader') !== false
		&& strpos($core, 'HASH(__SIPHEADERS,${ARG1})') !== false);

	$start = strpos($core, "'func-apply-sipheaders'");
	$end = $start === false ? false : strpos($core, 'ext_return()', $start);
	$block = $start === false || $end === false ? '' : substr($core, $start, $end - $start);
	check('func-apply-sipheaders block found in generator', $block !== '');
	if ($block !== '') {
		check('func-apply-sipheaders emits headers on PJSIP channels (Asterisk 24 path)',
			strpos($block, 'PJSIP_HEADER(add,${sipkey})') !== false);
		$lines = explode("\n", $block);
		$gated = true;
		$found = 0;
		for ($i = 0; $i < count($lines); $i++) {
			if (strpos($lines[$i], 'SIPAddHeader') === false && strpos($lines[$i], 'SIPRemoveHeader') === false) {
				continue;
			}
			$found++;
			$ok = false;
			for ($j = $i; $j >= max(0, $i - 3); $j--) {
				if (strpos($lines[$j], 'core_chan_sip_available') !== false) {
					$ok = true;
					break;
				}
			}
			if (!$ok) {
				$gated = false;
			}
		}
		check('every SIPAddHeader/SIPRemoveHeader emission in func-apply-sipheaders sits behind core_chan_sip_available()',
			$gated && $found >= 2);
	}

	check('macro-dial-one Dial (directory internal target) carries the pre-dial hook',
		strpos($core, "ext_dial('\${DSTRING}', '\${ARG1},\${D_OPTIONS}b(func-apply-sipheaders^s^1)')") !== false);
	check('outbound/confirm Dials (directory external target, RG legs) carry the pre-dial hook',
		substr_count($core, 'b(func-apply-sipheaders^s^1)') >= 4);
}

/* 5. Static macro-dial contract: its Dial(${ds}) lines have no pre-dial hook
 *    of their own, so the dialparties dialopts append is the hook source;
 *    either source alone satisfies the path, and the AGI guard keeps them
 *    from ever doubling up. */
$extconf = @file_get_contents($root.'/core/etc/extensions.conf');
check('core/etc/extensions.conf readable', $extconf !== false);
if ($extconf !== false) {
	$mpos = strpos($extconf, '[macro-dial]');
	$npos = strpos($extconf, '[macro-get-vmcontext]');
	$mblock = ($mpos === false || $npos === false || $npos <= $mpos) ? '' : substr($extconf, $mpos, $npos - $mpos);
	check('macro-dial block found with the normdial/huntdial ${ds} dials',
		$mblock !== '' && strpos($mblock, 'Dial(${ds})') !== false && strpos($mblock, 'Dial(${${HuntMember}}${ds})') !== false);
	$staticHook = $mblock !== '' && strpos($mblock, 'func-apply-sipheaders') !== false;
	$agiAppend = strpos($dp, 'b(func-apply-sipheaders^s^1)') !== false;
	check('dialparties path reaches func-apply-sipheaders (static Dial hook or AGI-appended b() into ${ds})',
		$staticHook || $agiAppend);
}

exit($failures > 0 ? 1 : 0);
