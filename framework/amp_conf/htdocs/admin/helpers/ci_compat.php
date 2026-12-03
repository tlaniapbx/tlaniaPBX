<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/*
 * Sustitutos mínimos de las partes del framework CodeIgniter 3 que llaman los archivos de
 * CodeIgniter de este directorio (html_helper.php, form_helper.php, Table.php y Email.php). Esos
 * archivos son los originales y aquí se ejecutan sin el framework: este archivo aporta BASEPATH,
 * get_instance() y las pocas funciones del núcleo que usan. Todo se define solo cuando aún no
 * existe, así que es seguro cargarlo más de una vez y junto a un CodeIgniter real.
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', '');
}

if (!class_exists('ci_lan_def')) {
    /* get_instance()->lang: sin archivos de idioma; los mensajes se usan tal como llegan. */
    class ci_lan_def
    {
        public function load()
        {
            return false;
        }

        public function line()
        {
            return false;
        }
    }

    /* get_instance()->config: las URL se usan tal como llegan. */
    class ci_config
    {
        public function site_url($uri = '')
        {
            return $uri;
        }

        public function base_url($uri = '')
        {
            return $uri;
        }

        public function slash_item($item)
        {
            return '';
        }

        public function item($item = '')
        {
            return false;
        }
    }

    class ci_uri_string
    {
        public function uri_string()
        {
            return '';
        }
    }

    /* get_instance()->input: solo lo que leen set_value() y funciones afines. */
    class ci_input
    {
        public function post($field = null, $xss = false)
        {
            if ($field === null) {
                return $_POST;
            }
            return isset($_POST[$field]) ? $_POST[$field] : null;
        }

        public function method($upper = false)
        {
            $method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
            return $upper ? strtoupper($method) : strtolower($method);
        }
    }

    /* get_instance()->load: por aquí nunca se carga ninguna biblioteca. */
    class ci_loader
    {
        public function is_loaded($class = '')
        {
            return false;
        }
    }

    class ci_def
    {
        public $lang;
        public $config;
        public $uri;
        public $input;
        public $load;

        public function __construct()
        {
            $this->lang = new ci_lan_def();
            $this->config = new ci_config();
            $this->uri = new ci_uri_string();
            $this->input = new ci_input();
            $this->load = new ci_loader();
        }
    }
}

/* Constantes que CodeIgniter define en su controlador frontal y que lee CI_Email. */
if (!defined('ICONV_ENABLED')) {
    define('ICONV_ENABLED', extension_loaded('iconv'));
}
if (!defined('MB_ENABLED')) {
    define('MB_ENABLED', extension_loaded('mbstring'));
}

if (!function_exists('get_instance')) {
    function &get_instance()
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new ci_def();
        }
        return $instance;
    }
}

if (!function_exists('config_item')) {
    function config_item($item)
    {
        return $item === 'charset' ? 'UTF-8' : false;
    }
}

if (!function_exists('log_message')) {
    function log_message($level = '', $message = '')
    {
    }
}

if (!function_exists('is_php')) {
    function is_php($version)
    {
        static $is_php = array();
        $version = (string) $version;
        if (!isset($is_php[$version])) {
            $is_php[$version] = version_compare(PHP_VERSION, $version, '>=');
        }
        return $is_php[$version];
    }
}

if (!function_exists('function_usable')) {
    function function_usable($function_name)
    {
        return function_exists($function_name) && !in_array($function_name, array_map('trim', explode(',', (string) ini_get('disable_functions'))), true);
    }
}

if (!function_exists('html_escape')) {
    function html_escape($var, $double_encode = true)
    {
        if (empty($var)) {
            return $var;
        }
        if (is_array($var)) {
            foreach (array_keys($var) as $key) {
                $var[$key] = html_escape($var[$key], $double_encode);
            }
            return $var;
        }
        return htmlspecialchars($var, ENT_QUOTES, config_item('charset'), $double_encode);
    }
}

if (!function_exists('_stringify_attributes')) {
    /* ' key="value" key2="value2"' a partir de un arreglo u objeto, y ' text' a partir de una cadena. */
    function _stringify_attributes($attributes, $js = false)
    {
        $atts = null;
        if (empty($attributes)) {
            return $atts;
        }
        if (is_string($attributes)) {
            return ' ' . $attributes;
        }
        foreach ((array) $attributes as $key => $val) {
            $atts .= $js ? $key . '=' . $val . ',' : ' ' . $key . '="' . $val . '"';
        }
        return rtrim($atts, ',');
    }
}

if (!function_exists('get_mimes')) {
    /* Extensión de archivo a tipo MIME, para los adjuntos de CI_Email. */
    function &get_mimes()
    {
        static $mimes = array(
            'csv' => 'text/csv',
            'txt' => 'text/plain',
            'text' => 'text/plain',
            'log' => 'text/plain',
            'html' => 'text/html',
            'htm' => 'text/html',
            'xml' => 'text/xml',
            'pdf' => 'application/pdf',
            'tif' => 'image/tiff',
            'tiff' => 'image/tiff',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'bmp' => 'image/bmp',
            'svg' => 'image/svg+xml',
            'wav' => 'audio/x-wav',
            'mp3' => 'audio/mpeg',
            'gsm' => 'audio/x-gsm',
            'ogg' => 'audio/ogg',
            'zip' => 'application/zip',
            'gz' => 'application/gzip',
            'tgz' => 'application/gzip',
            'tar' => 'application/x-tar',
            'json' => 'application/json',
            'doc' => 'application/msword',
            'xls' => 'application/vnd.ms-excel',
            'eml' => 'message/rfc822',
        );
        return $mimes;
    }
}
