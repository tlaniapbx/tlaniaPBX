<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/*
 * Tlania versions of a few form helpers. The upstream CodeIgniter form_helper.php defines every
 * function only if it does not exist yet, so loading this file before it replaces them without
 * touching the upstream file. What differs from upstream:
 *  - form_input(), form_upload(), form_dropdown(), form_button() and form_switch() number the fields with a
 *    tabindex attribute taken from the global counter $tabindex, which the admin pages use for
 *    keyboard navigation;
 *  - form_textarea() defaults to 90 columns and 12 rows;
 *  - form_switch() is a Tlania field (a checkbox drawn as a switch) and has no upstream version.
 * The attribute helpers _parse_form_attributes() and _attributes_to_string() come from the upstream
 * file and are called when the functions run, so the load order only matters for the definitions.
 */

if (!function_exists('tlania_next_tabindex')) {
    /* ' tabindex="N" ' with the next value of the global counter. */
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
            unset($data['content']); // content is not an attribute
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
            unset($data['value']); // textareas have no value attribute
        }

        return '<textarea ' . _parse_form_attributes($data, $defaults) . _attributes_to_string($extra) . '>'
            . html_escape($val)
            . "</textarea>\n";
    }
}

if (!function_exists('form_dropdown')) {
    /*
     * Select field. $data is the field name or an array of attributes that may carry 'options' and
     * 'selected'; $options maps values to labels, and a value that is itself an array makes an
     * optgroup; $selected is one value or a list of values. More than one selected value makes the
     * field multiple unless $extra already says so.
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

        // with nothing selected, a posted value for this field is the selection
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
    /* A checkbox drawn as a switch: the label after it is what the theme styles. */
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
