<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/*
 * Versiones de Tlania de algunos auxiliares de formulario. El form_helper.php original de
 * CodeIgniter define cada función solo si aún no existe, de modo que cargar este archivo antes
 * las reemplaza sin tocar el archivo original. Qué difiere del original:
 *  - form_input(), form_upload(), form_dropdown(), form_button() y form_switch() numeran los
 *    campos con un atributo tabindex tomado del contador global $tabindex, que las páginas de
 *    administración usan para navegar con el teclado;
 *  - form_textarea() usa por defecto 90 columnas y 12 filas;
 *  - form_switch() es un campo de Tlania (una casilla dibujada como interruptor) y no existe en
 *    el original.
 * Los auxiliares de atributos _parse_form_attributes() y _attributes_to_string() vienen del
 * archivo original y se llaman cuando las funciones se ejecutan, así que el orden de carga solo
 * importa para las definiciones.
 */

if (!function_exists('tlania_next_tabindex')) {
    /* ' tabindex="N" ' con el siguiente valor del contador global. */
    function tlania_next_tabindex()
    {
        global $tabindex;
        return 'tabindex="' . ++$tabindex . '" ';
    }
}

if (!function_exists('form_input')) {
    function form_input($data = '', $value = '', $extra = '')
    {
        $defaults = array(
            'type' => 'text',
            'name' => is_array($data) ? '' : $data,
            'value' => $value
        );

        return '<input ' . tlania_next_tabindex() . _parse_form_attributes($data, $defaults) . _attributes_to_string($extra) . " />\n";
    }
}

if (!function_exists('form_upload')) {
    function form_upload($data = '', $value = '', $extra = '')
    {
        $defaults = array('type' => 'file', 'name' => '');
        is_array($data) or $data = array('name' => $data);
        $data['type'] = 'file';

        return '<input ' . tlania_next_tabindex() . _parse_form_attributes($data, $defaults) . _attributes_to_string($extra) . " />\n";
    }
}

if (!function_exists('form_button')) {
    function form_button($data = '', $content = '', $extra = '')
    {
        $defaults = array(
            'name' => is_array($data) ? '' : $data,
            'type' => 'button'
        );

        if (is_array($data) && isset($data['content'])) {
            $content = $data['content'];
            unset($data['content']); // content no es un atributo
        }

        return '<button ' . tlania_next_tabindex() . _parse_form_attributes($data, $defaults) . _attributes_to_string($extra) . '>'
            . $content
            . "</button>\n";
    }
}

if (!function_exists('form_textarea')) {
    function form_textarea($data = '', $value = '', $extra = '')
    {
        $defaults = array(
            'name' => is_array($data) ? '' : $data,
            'cols' => '90',
            'rows' => '12'
        );

        if (!is_array($data) || !isset($data['value'])) {
            $val = $value;
        } else {
            $val = $data['value'];
            unset($data['value']); // los textarea no tienen el atributo value
        }

        return '<textarea ' . _parse_form_attributes($data, $defaults) . _attributes_to_string($extra) . '>'
            . html_escape($val)
            . "</textarea>\n";
    }
}

if (!function_exists('form_dropdown')) {
    /*
     * Campo de selección. $data es el nombre del campo o un arreglo de atributos que puede traer
     * 'options' y 'selected'; $options asigna etiquetas a valores, y un valor que a su vez es un
     * arreglo genera un optgroup; $selected es un valor o una lista de valores. Más de un valor
     * seleccionado vuelve el campo múltiple, salvo que $extra ya lo indique.
     */
    function form_dropdown($data = '', $options = array(), $selected = array(), $extra = '')
    {
        $defaults = array();

        if (is_array($data)) {
            if (isset($data['selected'])) {
                $selected = $data['selected'];
                unset($data['selected']);
            }
            if (isset($data['options'])) {
                $options = $data['options'];
                unset($data['options']);
            }
        } else {
            $defaults = array('name' => $data);
        }

        is_array($selected) or $selected = array($selected);
        is_array($options) or $options = array($options);

        // si no hay nada seleccionado, el valor enviado para este campo es la selección
        if (empty($selected)) {
            $name = is_array($data) ? (isset($data['name']) ? $data['name'] : null) : $data;
            if ($name !== null && isset($_POST[$name])) {
                $selected = array($_POST[$name]);
            }
        }

        $extra = _attributes_to_string($extra);
        $multiple = (count($selected) > 1 && stripos($extra, 'multiple') === false) ? ' multiple="multiple"' : '';

        $form = '<select ' . tlania_next_tabindex() . rtrim(_parse_form_attributes($data, $defaults)) . $extra . $multiple . ">\n";

        foreach ($options as $key => $val) {
            $key = (string) $key;

            if (is_array($val)) {
                if (empty($val)) {
                    continue;
                }
                $form .= '<optgroup label="' . html_escape($key) . "\">\n";
                foreach ($val as $group_key => $group_val) {
                    $form .= '<option value="' . html_escape($group_key) . '"'
                        . (in_array($group_key, $selected) ? ' selected="selected"' : '') . '>'
                        . (string) $group_val . "</option>\n";
                }
                $form .= "</optgroup>\n";
            } else {
                $form .= '<option value="' . html_escape($key) . '"'
                    . (in_array($key, $selected) ? ' selected="selected"' : '') . '>'
                    . (string) $val . "</option>\n";
            }
        }

        return $form . "</select>\n";
    }
}

if (!function_exists('form_switch')) {
    /* Una casilla dibujada como interruptor: la etiqueta que le sigue es lo que el tema estiliza. */
    function form_switch($data = '', $value = '', $checked = false, $extra = '')
    {
        $randid = substr(md5((string) mt_rand()), 0, 7);

        $defaults = array('type' => 'checkbox', 'name' => !is_array($data) ? $data : '', 'value' => $value, 'class' => 'switch', 'id' => $randid);

        if (is_array($data) && array_key_exists('checked', $data)) {
            $checked = $data['checked'];

            if ($checked == false) {
                unset($data['checked']);
            } else {
                $data['checked'] = 'checked';
            }
        }

        if ($checked == true) {
            $defaults['checked'] = 'checked';
        } else {
            unset($defaults['checked']);
        }

        return '<input ' . tlania_next_tabindex() . _parse_form_attributes($data, $defaults) . _attributes_to_string($extra)
            . " /><label style='padding-left:3em;' for='" . $defaults['id'] . "'>&nbsp;</label>";
    }
}
