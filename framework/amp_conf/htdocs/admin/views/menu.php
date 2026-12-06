<?php
/*
 * Tlania PBX
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modified by Tlania: the menu bar shows the Tlania emblem instead of the old default logos.
 * Modifications Copyright (c) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
global $amp_conf;
global $_item_sort;

$out = '';
$out .= '<div id="header">';
$out .= '<nav class="navbar has-shadow is-dark is-fixed-top" aria-label="main navigation">';
//logo del lado izquierdo
$out .= '<div class="navbar-brand">'
	. "<a class='navbar-item' href='".htmlspecialchars(ipbx_brand_link('BRAND_IMAGE_TLANIAPBX_LINK_LEFT'), ENT_QUOTES)."'>";

// emblema de Tlania (tema tlania) en lugar de los valores por omisión anteriores: el de upstream (images/tango.png)
// y la marca del tema tania3, que ya no se instala (install_amp también la cambia en la base de datos); un logotipo
// propio del administrador se respeta
$brand_logo = $amp_conf['BRAND_IMAGE_TANGO_LEFT'];
if ($brand_logo == '' || $brand_logo === 'images/tango.png' || $brand_logo === '../themes/tania3/images/tania/tania-mark.png') {
    $brand_logo = '../themes/tlania/images/tlania/logo/emblema.svg';
}
$out .= '<img src="' . htmlspecialchars($brand_logo, ENT_QUOTES)
    . '" alt="' . $amp_conf['BRAND_TLANIAPBX_ALT_LEFT']
    . '" title="' . $amp_conf['BRAND_TLANIAPBX_ALT_LEFT']
    . '" id="MENU_BRAND_IMAGE_TANGO_LEFT" /></a>';

$out .= '<a id="button_reload" href="#" data-button-icon-primary="ui-icon-gear" class="mt-2 button is-danger animate__animated animate__tada">' . __("Apply Config") .'</a>';
$out .= '<a role="button" class="navbar-burger" aria-label="menu" aria-expanded="false" data-target="mainnavbar">
      <span aria-hidden="true"></span>
      <span aria-hidden="true"></span>
      <span aria-hidden="true"></span>
    </a>
  </div>';
$out .= '  <div id="mainnavbar" class="navbar-menu">
    <div class="navbar-start">';

// Si tlaniapbx_menu.conf existe, usarlo para definir/redefinir categorías
//
if ($amp_conf['USE_TLANIAPBX_MENU_CONF']) {
    $fd = $amp_conf['ASTETCDIR'].'/tlaniapbx_menu.conf';
    if (file_exists($fd)) {
        $favorites = @parse_ini_file($fd,true);
        if ($favorites !== false) foreach ($favorites as $menuitem => $setting) {
            if (isset($ipbx_menu[$menuitem])) {
                foreach($setting as $key => $value) {
                    switch ($key) {
                    case 'category':
                    case 'name':
                        $ipbx_menu[$menuitem][$key] = htmlspecialchars($value);
                        break;
                    case 'type':
                        // esto realmente está obsoleto, pero ???
                        if (strtolower($value)=='setup' || strtolower($value)=='tool') {
                            $ipbx_menu[$menuitem][$key] = strtolower($value);
                        }
                        break;
                    case 'sort':
                        if (is_numeric($value) && $value > -10 && $value < 10) {
                            $ipbx_menu[$menuitem][$key] = $value;
                        }
                        break;
                    case 'remove':
                        // parse_ini_file establece todas las formas de yes/true en 1 y no/false en nada
                        if ($value == '1') {
                            unset($ipbx_menu[$menuitem]);
                        }
                        break;
                    }
                }
            }
        } else {
            tlaniapbx_log('IPBX_LOG_ERROR', __("Syntax error in your tlaniapbx_menu.conf file"));
        }
    }
}


// TODO: estas categorías no son localizables
//
$menu = array();
if (isset($ipbx_menu) && is_array($ipbx_menu)) {    // && tlaniapbx_menu.conf no definido
    if (empty($favorites)) foreach ($ipbx_menu as $mod => $deets) {
        switch(strtolower($deets['category'])) {
        case 'admin':
        case 'applications':
        case 'connectivity':
        case 'reports':
        case 'settings':
        case 'user panel':
            $menu[strtolower($deets['category'])][] = $deets;
            break;
        default:
            $menu['other'][] = $deets;
            break;
        }
    } else {
        foreach ($ipbx_menu as $mod => $deets) {
            $menu[$deets['category']][] = $deets;
        }
    }

    $count = 0;
    // $menu está vacío para un usuario no autenticado: uksort()/implode() necesitan arrays.
    $mods = array();
    foreach($menu as $t => $cat) { //categorías
        if (count($cat) == 1) {
            if (isset($cat[0]['hidden']) && $cat[0]['hidden'] == 'true') {
                continue;
            }
            $href = isset($cat[0]['href']) ? $cat[0]['href'] : 'config.php?display=' . $cat[0]['display'];
            $target = isset($cat[0]['target']) ? ' target="' . $cat[0]['target'] . '"'  : '';
            $hclass = $cat[0]['display'] == $display ? 'ui-state-highlight' : '';
	        $mods[$t] = '<a class="navbar-item" href="' . $href . '" ' . $target .'>'.modgettext::_(ucwords($cat[0]['name']),$cat[0]['module']['rawname']) . '</a>';
            continue;
        }
        // $t es un encabezado, por lo que no se puede aislar a un módulo; la traducción debe venir de amp
	    //$mods[$t] = '<div class="navbar-item has-dropdown is-hoverable"><a class="navbar-link">'. __(ucwords($t)) .'</a>';
	    $mods[$t] = '<button class="navbar-item has-dropdown is-hoverable"><a class="navbar-link">'. __(ucwords($t)) .'</a>';

        if(count($cat)>7) {
            $multico=' multicolumn ';
            $scroll_div_open  = '<div class="scroll-container">';
            $scroll_div_close = '</div>';
            $scroll_p_open    = '<p class="scroll">';
            $scroll_p_close   = '</p>';
        } else {
            $multico='';
            $scroll_div_open  = '';
            $scroll_div_close = '';
            $scroll_p_open    = '';
            $scroll_p_close   = '';
        }
        $mods[$t] .= '<div class="navbar-dropdown '.$multico.'">'."\n";

        $items = array();
        $_item_sort = array();
        foreach ($cat as $c => $mod) { //módulos
            if (isset($mod['hidden']) && $mod['hidden'] == 'true') {
                continue;
            }
            $classes = array();

            //construir la url de módulo por defecto
            $href = isset($mod['href'])
                ? $mod['href']
                : "config.php?display=" . $mod['display'];

            $target = isset($mod['target'])
                ? ' target="' . $mod['target'] . '" '  : '';

            //resaltar el módulo actualmente en uso
            if ($display == $mod['display']) {
                $classes[] = 'is-active';
            }

            //resaltar los módulos deshabilitados
            if (isset($mod['disabled']) && $mod['disabled']) {
                $classes[] = 'is-disabled';
            }

	        // probar primero el dominio de traducción del módulo
	        $trans_name = modgettext::_(ucwords($mod['name']), $mod['module']['rawname']);
            $items[$trans_name] = $scroll_div_open.'<a href="' . $href . '"'
                . $target
                . ' class="navbar-item ' . implode(' ', $classes) .'">' 
                . $scroll_p_open
		        . $trans_name
                . $scroll_p_close
                . '</a>'.$scroll_div_close. "\n";

	        $_item_sort[$mod['name']] = $mod['sort'];
        }
        uksort($items,'_item_sort');
	    $mods[$t] .= implode($items);

	    $mods[$t].="</div></button>";
//	    $mods[$t].="</div></div>";
        unset($items);
        unset($_item_sort);
    }
    uksort($mods,'_menu_sort');
    $out .= implode($mods);
}

$out.='</div><div class="navbar-end">';

$out.='
  <div class="navbar-item">
    <input class="input" size=10 id="menusearch" type="search" placeholder="'.__('Search').'">
  </div>
';

$current_lang = isset($_COOKIE['lang']) ? $_COOKIE['lang'] : '';

$aval_lang = array();
$aval_lang["en_US"]=__('English');
$aval_lang["es_ES"]= __('Español');
$aval_lang["pt_BR"]= __('Português');
$aval_lang["bg_BG"]= __('Български');
$aval_lang["zh_CN"]= __('中文');
$aval_lang["de_DE"]= __('Deutsch');
$aval_lang["fr_FR"]= __('Français');
$aval_lang["he_IL"]= __('עִברִית');
$aval_lang["hu_HU"]= __('Magyar');
$aval_lang["it_IT"]= __('Italiano');
$aval_lang["pt_PT"]= __('Português');
$aval_lang["ru_RU"]= __('Русский');
$aval_lang["sv_SE"]= __('Svenska');
$aval_lang["ja_JP"]= __('日本');

if($amp_conf['SHOWLANGUAGE']) {
    $out .= '<button class="navbar-item has-dropdown is-hoverable"><a class="navbar-link" id="language-menu-button">';
    $out .= '<i class="fa fa-language mr-2"></i>';
    $out .= __('Language') . '</a>';
    $out .= '<div class="navbar-dropdown is-right">';
    foreach($aval_lang as $iso=>$desc) {
        $parts = preg_split("/_/",strtolower($iso));
        $flag='';
        if(file_exists("images/".$parts[1].".svg")) {
            $flag = "images/".$parts[1].".svg";
        } else {
            if(file_exists("images/".$parts[0].".svg")) {
                $flag = "images/".$parts[0].".svg";
            }
        }
        $current = ($current_lang == $iso)?" current":"";
        $out .= '<a href="javascript:void(0)" class="navbar-item onelang'.$current.'" data-lang="'.$iso.'">';
        $out .= '<img alt="flag icon" style="width:1em;height:1em;" src="'.$flag.'" class="mr-2"/>';
        $out.= $desc . '</a>';
    }
    $out .= '</div>';
    $out .= '</button>';
}

$out .= '<div class="navbar-item"><div class="buttons">';
if ( isset($_SESSION['AMP_user']) && ($authtype != 'none')) {
    $out .= '<a id="user_logout" href="#"'
        . ' class="button is-primary" title="logout">'
        . __('Logout') . ': ' . (isset($_SESSION['AMP_user']->username) ? $_SESSION['AMP_user']->username : 'ERROR')
	. '</a>';
}
 
$out .= '</div></div></div></div>';

$out .= '</nav>';

$out .= '</div>';//encabezado

$out .= '<div id="page_body">';

echo $out;

// ordenar por clave pero mantener Favorites en el extremo izquierdo y Other en el extremo derecho
//
function _menu_sort($a, $b) {
    $a = strtolower($a);
    $b = strtolower($b);
    if ($a == $b)
        return 0;
    else if ($a == 'favorites')
        return -1;
    else if ($b == 'favorites')
        return 1;
    else if ($a == 'other')
        return 1;
    else if ($b == 'other')
        return -1;
    else
        return $a <=> $b;
}

function _item_sort($a, $b) {
    global $_item_sort;

    if (!empty($_item_sort[$a]) && !empty($_item_sort[$b]) && $_item_sort[$a] != $_item_sort[$b])
        return $_item_sort[$a] <=> $_item_sort[$b];
    else
        return $a <=> $b;
}

?>
