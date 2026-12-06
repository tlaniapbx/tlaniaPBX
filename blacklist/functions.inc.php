<?php /* $Id */
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: product name changed to Tlania; comments translated to Spanish; security and SQL fixes.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: Copyright (C) 2006 Magnus Ullberg (magnus@ullberg.us)
 * SPDX-FileCopyrightText: Portions Copyright (C) 2010 Mikael Carlsson (mickecamino@gmail.com)
 * SPDX-FileCopyrightText: Copyright 2013 Schmooze Com Inc.
 * SPDX-FileCopyrightText: Copyright 2022 Issabel Foundation
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }
//  License for all code of this IssabelPBX module can be found in the license file inside the module directory
//  Copyright (C) 2006 Magnus Ullberg (magnus@ullberg.us)
//  Portions Copyright (C) 2010 Mikael Carlsson (mickecamino@gmail.com)
//  Copyright 2013 Schmooze Com Inc.
//  Copyright 2022 Issabel Foundation

function blacklist_get_config($engine) {
    global $ext;
    global $version;
    global $astman;

    switch($engine) {
    case "asterisk":

        $id = "app-blacklist";
        $c  = "s";
        $ext->addInclude('from-internal-additional', $id, _dgettext('blacklist','Blacklist')); // Agregar el include desde from-internal
        $ext->add($id, $c, '', new ext_macro('user-callerid'));

        $id = "app-blacklist-check";
        // LookupBlackList no parece coincidir con una entrada vacía de astdb para "blacklist/", por lo que
        // hay que revisar la configuración y, si está activa, enviar al área de lista negra
        // El gotoif de abajo no es un error tipográfico. Por alguna razón se ha visto el número de CID establecido en Unknown o Unavailable
        // no generar el dialplan si no se usa la función
        //
        if ($astman->database_get("blacklist","blocked") == '1') {
            $ext->add($id, $c, '', new ext_gotoif('$["${CALLERID(number)}" = "Unknown"]','check-blocked'));
            $ext->add($id, $c, '', new ext_gotoif('$["${CALLERID(number)}" = "Unavailable"]','check-blocked'));
            $ext->add($id, $c, '', new ext_gotoif('$["foo${CALLERID(number)}" = "foo"]','check-blocked','check'));
            $ext->add($id, $c, 'check-blocked', new ext_gotoif('$["${DB(blacklist/blocked)}" = "1"]','blacklisted'));
        }

        if (version_compare($version, "1.6", "ge")) {
            $ext->add($id, $c, 'check', new ext_gotoif('$["${BLACKLIST()}"="1"]', 'blacklisted'));
        } else {
            $ext->add($id, $c, 'check', new ext_lookupblacklist(''));
            $ext->add($id, $c, '', new ext_gotoif('$["${LOOKUPBLSTATUS}"="FOUND"]', 'blacklisted'));
        }
        $ext->add($id, $c, '', new ext_setvar('CALLED_BLACKLIST','1'));
        $ext->add($id, $c, '', new ext_return(''));
        $ext->add($id, $c, 'blacklisted', new ext_answer(''));
        $ext->add($id, $c, '', new ext_wait(1));
        $ext->add($id, $c, '', new ext_zapateller(''));
        $ext->add($id, $c, '', new ext_playback('ss-noservice'));
        $ext->add($id, $c, '', new ext_hangup(''));

        $modulename = 'blacklist';

        if (is_array($featurelist = featurecodes_getModuleFeatures($modulename))) {
            foreach($featurelist as $item) {
                $featurename = $item['featurename'];
                $fname = $modulename.'_'.$featurename;
                if (function_exists($fname)) {
                    $fcc = new featurecode($modulename, $featurename);
                    $fc = $fcc->getCodeActive();
                    unset($fcc);

                    if ($fc != '') {
                        $fname($fc);
                    }
                } else {
                    $ext->add('from-internal-additional', 'debug', '', new ext_noop($modulename.": No func $fname"));
                    var_dump($item);
                }
            }
        }

        break;
    }
}

function blacklist_blacklist_add($fc) {
    global $ext;

    $ext->add('app-blacklist', $fc, '', new ext_goto('1', 's', 'app-blacklist-add'));

    $id = "app-blacklist-add";
    $c = "s";
    $ext->add($id, $c, '', new ext_answer);
    $ext->add($id, $c, '', new ext_wait(1));
    $ext->add($id, $c, '', new ext_set('NumLoops', 0));
    $ext->add($id, $c, 'start', new ext_playback('enter-num-blacklist'));
    $ext->add($id, $c, '', new ext_digittimeout(5));
    $ext->add($id, $c, '', new ext_responsetimeout(60));
    $ext->add($id, $c, '', new ext_read('blacknr', 'then-press-pound'));
    $ext->add($id, $c, '', new ext_saydigits('${blacknr}'));
    $ext->add($id, $c, '', new ext_playback('if-correct-press&digits/1'));
    $ext->add($id, $c, '', new ext_noop('Waiting for input'));
    $ext->add($id, $c, 'end', new ext_waitexten(60));
    $ext->add($id, $c, '', new ext_playback('sorry-youre-having-problems&goodbye'));
    $c = "1";
    $ext->add($id, $c, '', new ext_gotoif('$[ "${blacknr}" != ""]','','app-blacklist-add-invalid,s,1'));
    $ext->add($id, $c, '', new ext_set('DB(blacklist/${blacknr})', 1));
    $ext->add($id, $c, '', new ext_playback('num-was-successfully&added'));
    $ext->add($id, $c, '', new ext_wait(1));
    $ext->add($id, $c, '', new ext_hangup);

    $id = "app-blacklist-add-invalid";
    $c = "s";
    $ext->add($id, $c, '', new ext_set('NumLoops','$[${NumLoops} + 1]'));
    $ext->add($id, $c, '', new ext_playback('pm-invalid-option'));
    $ext->add($id, $c, '', new ext_gotoif('$[${NumLoops} < 3]','app-blacklist-add,s,start'));
    $ext->add($id, $c, '', new ext_playback('goodbye'));
    $ext->add($id, $c, '', new ext_hangup);

}

function blacklist_blacklist_remove($fc) {
    global $ext;

    $ext->add('app-blacklist', $fc, '', new ext_goto('1', 's', 'app-blacklist-remove'));

    $id = "app-blacklist-remove";
    $c = "s";
    $ext->add($id, $c, '', new ext_answer);
    $ext->add($id, $c, '', new ext_wait(1));
    $ext->add($id, $c, '', new ext_playback('entr-num-rmv-blklist'));
    $ext->add($id, $c, '', new ext_digittimeout(5));
    $ext->add($id, $c, '', new ext_responsetimeout(60));
    $ext->add($id, $c, '', new ext_read('blacknr', 'then-press-pound'));
    $ext->add($id, $c, '', new ext_saydigits('${blacknr}'));
    $ext->add($id, $c, '', new ext_playback('if-correct-press&digits/1'));
    $ext->add($id, $c, '', new ext_noop('Waiting for input'));
    $ext->add($id, $c, 'end', new ext_waitexten(60));
    $ext->add($id, $c, '', new ext_playback('sorry-youre-having-problems&goodbye'));
    $c = "1";
    $ext->add($id, $c, '', new ext_dbdel('blacklist/${blacknr}'));
    $ext->add($id, $c, '', new ext_playback('num-was-successfully&removed'));
    $ext->add($id, $c, '', new ext_wait(1));
    $ext->add($id, $c, '', new ext_hangup);
}

function blacklist_blacklist_last($fc) {
    global $ext;

    $ext->add('app-blacklist', $fc, '', new ext_goto('1', 's', 'app-blacklist-last'));

    $id = "app-blacklist-last";
    $c = "s";
    $ext->add($id, $c, '', new ext_answer);
    $ext->add($id, $c, '', new ext_wait(1));
    $ext->add($id, $c, '', new ext_setvar('lastcaller', '${DB(CALLTRACE/${CALLERID(number)})}'));
    $ext->add($id, $c, '', new ext_gotoif('$[ $[ "${lastcaller}" = "" ] | $[ "${lastcaller}" = "unknown" ] ]', 'noinfo'));
    $ext->add($id, $c, '', new ext_playback('privacy-to-blacklist-last-caller&telephone-number'));
    $ext->add($id, $c, '', new ext_saydigits('${lastcaller}'));
    $ext->add($id, $c, '', new ext_setvar('TIMEOUT(digit)', '3'));
    $ext->add($id, $c, '', new ext_setvar('TIMEOUT(response)', '7'));
    $ext->add($id, $c, '', new ext_playback('if-correct-press&digits/1'));
    $ext->add($id, $c, '', new ext_goto('end'));
    $ext->add($id, $c, 'noinfo', new ext_playback('unidentified-no-callback'));
    $ext->add($id, $c, '', new ext_hangup);
    $ext->add($id, $c, '', new ext_noop('Waiting for input'));
    $ext->add($id, $c, 'end', new ext_waitexten(60));
    $ext->add($id, $c, '', new ext_playback('sorry-youre-having-problems&goodbye'));
    $c = "1";
    $ext->add($id, $c, '', new ext_set('DB(blacklist/${lastcaller})', 1));
    $ext->add($id, $c, '', new ext_playback('num-was-successfully'));
    $ext->add($id, $c, '', new ext_playback('added'));
    $ext->add($id, $c, '', new ext_wait(1));
    $ext->add($id, $c, '', new ext_hangup);
}

function blacklist_hookGet_config($engine) {
    global $ext;
    switch($engine) {
    case "asterisk":
        // Código de modules/core/functions.inc.php core_get_config, rutas entrantes
        $didlist = core_did_list();
        if (is_array($didlist)) {
            foreach ($didlist as $item) {

                $exten = trim($item['extension']);
                $cidnum = trim($item['cidnum']);

                if ($cidnum != '' && $exten == '') {
                    $exten = 's';
                    $pricid = ($item['pricid']) ? true:false;
                } else if (($cidnum != '' && $exten != '') || ($cidnum == '' && $exten == '')) {
                    $pricid = true;
                } else {
                    $pricid = false;
                }
                $context = ($pricid) ? "ext-did-0001":"ext-did-0002";

                if (function_exists("empty_tlaniapbx")) {
                    $exten = empty_tlaniapbx($exten)?"s":$exten;
                } else {
                    $exten = (empty($exten)?"s":$exten);
                }

                $exten = $exten.(empty($cidnum)?"":"/".$cidnum); //si hay un número de CID definido, agregarlo

                $ext->splice($context, $exten, 1, new ext_gosub('1', 's', 'app-blacklist-check'));
            }
        } // de lo contrario no hay DIDs definidos, ni siquiera un catchall.
        break;
    }
}

function blacklist_list() {
    global $amp_conf;
    global $astman;

    $ast_ge_16 =  version_compare($amp_conf['ASTVERSION'], "1.6", "ge");
    if ($astman) {
        $list = $astman->database_show('blacklist');
        if($ast_ge_16) {
            foreach ($list as $k => $v) {
                $numbers = substr($k, 11);
                $blacklisted[] = array('number' => $numbers, 'description' => $v);
            }
            if (isset($blacklisted) && is_array($blacklisted))
                return isset($blacklisted)?$blacklisted:null;
        } else {
            foreach ($list as $k => $v) {
                $numbers[substr($k, 11)] = substr($k, 11);
            }
            if (isset($numbers) && is_array($numbers)) {
                natcasesort($numbers);
            }
            return isset($numbers)?$numbers:null;
        }
    } else {
        fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
    }
}

function blacklist_del($number){
    global $amp_conf;
    global $astman;
    if ($astman) {
        $astman->database_del("blacklist",$number);
    } else {
        fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
    }
}

function blacklist_add($post){
    global $amp_conf;
    global $astman;

    $ast_ge_16 =  version_compare($amp_conf['ASTVERSION'], "1.6", "ge");

    if(!blacklist_chk($post)) {
        return false;
    }

    extract($post);
    if ($astman) {
        if ($ast_ge_16) {
            $post['description']==""?$post['description'] = '1':$post['description'];
            $astman->database_put("blacklist",$post['number'], '"'.$post['description'].'"');
        } else {
            $astman->database_put("blacklist",$number, '1');
        }

    } else {
        fatal("Cannot connect to Asterisk Manager as user ".$amp_conf["AMPMGRUSER"]." on ".($amp_conf["ASTMANAGERHOST"] ?? "localhost"));
    }
}

function blacklist_getblocked() {

    global $amp_conf;
    global $astman;
    if ($astman) {
        if ($astman->database_get("blacklist","blocked") == '1') {
            return true;
        } else {
            return false;
        }
    } else {
        return false;
    }
}

function blacklist_blockblocked($value) {

    global $amp_conf;
    global $astman;

    if ($astman) {
        // Quitar el filtrado de CID bloqueado/desconocido
        $astman->database_del("blacklist","blocked");
        // Volver a agregarlo si está marcado
        if($value == "1")  {
            $astman->database_put("blacklist","blocked", "1");
            needreload();
        }
        return true; 
    } else {
        return false;

    }
}

// asegura que las variables post sean válidas
function blacklist_chk($post){
    return true;
}

?>
