<?php
/**
 * Clase gettext de TlaniaPBX basada en módulos
 *
 * short traduce según el dominio de un módulo, con autoinicialización
 *
 * @author Philippe Lindheimer
 */
class modgettext {

    // Este hash asocia un nombre de módulo dado con el dominio de texto inicializado que debe usar.
    // Si el hash no está inicializado, se configura la primera vez que se intenta.
    static private $tdhash = array();

    // pila de dominios de texto guardados
    static private $textdomain_stack = array();

    /**
     * _() traduce una cadena dado el módulo del que proviene
     * short traduce una cadena dados la cadena y el módulo propietario
     *
     * @access    static public
     * @param    string
     * @param    string
     * @return string
     *
     * Dados una cadena y un módulo, esta función intenta traducir la cadena
     * con el dominio de texto del módulo si existen traducciones. Depende del método
     * privado _bindtextdomain para comprobar si los dominios ya se inicializaron y, si no,
     * inicializarlos. Espera que ese método devuelva el dominio correcto para usar,
     * de modo que baste con intentar la traducción. Si el texto traducido
     * es igual al original Y el dominio NO es amp (el predeterminado de core/framework),
     * hace un último intento de búsqueda en core, pues muchas traducciones antiguas
     * de algunos módulos se colocaron en amp porque antes esto no funcionaba bien.
     */
    static public function _($string, $module) {
        $domain = self::_bindtextdomain($module);
        $tstring = _dgettext($domain,$string);

        // si la traducción no cambió y aún no usamos 'amp', se intenta con amp
        if ($tstring == $string && $domain != 'amp') {
            $tstring = _dgettext('amp',$string);
        }
        return $tstring;
    }

    /**
     * textdomain
     * short establece el dominio de texto al definido para este módulo
     *
     * @access static public
     * @param string
     * @return string
     */
    static public function textdomain($module) {
        // se comporta como textdomain() al recibir null, aunque ese no es el uso previsto
        if ($module === null) {
            return _textdomain(null);
        }
        _textdomain($module);
        return textdomain(self::_bindtextdomain($module));
    }

    /**
     * 
     * get_stack
     * obtiene la pila de dominios de texto
     *
     * @access static public
     * @return array
     */
    static public function get_stack() {
        return self::$textdomain_stack;
    }

    /**
     *
     * push_textdomain
     * short establece el dominio de texto y guarda el dominio actual en una pila
     *
     * @access static public
     * @param string
     * @return string
     */
    static public function push_textdomain($module,$fromgettext=0) {
        // si se llama a push_textdomain desde gettextinc.php no se debe entrar en un ciclo recursivo al llamar a _textdomain, la función que lo invoca
        array_push(self::$textdomain_stack, $module);
        if($fromgettext==0) {
            _textdomain($module);
        }
        return self::textdomain($module);
    }

    /**
     *
     * pop_textdomain
     * short restablece el dominio de texto al valor anterior o lo deja sin cambios
     *
     * @access static public
     * @return string
     */
    static public function pop_textdomain() {
        // si el arreglo está vacío se pasa null a textdomain(), que es el efecto deseado
        $module =  array_pop(self::$textdomain_stack);
        _textdomain(end(self::$textdomain_stack));
        return $module;
    }

    /**
     *
     * se usa el arreglo estático $tdhash para saber si ya se asoció un directorio
     * a un dominio. Si no, se comprueba si existe el directorio i18n del módulo
     * dado y, de ser así, se hace la asociación. Si no, se usa 'amp', que es el dominio de core.
     * También se trata aparte el dominio de core, porque actualmente TlaniaPBX lo hace así
     * (algo que convendría cambiar algún día).
     */
    static private function _bindtextdomain($module) {
        global $dirname;
        if (isset(self::$tdhash[$module])) {
            return self::$tdhash[$module];
        } else {
            // Se trata core como caso especial y se supone que existe, pues así se asume en todo el código
            //
            if ($module == 'core') {
                _bindtextdomain('amp',"$dirname/i18n");
                _bind_textdomain_codeset('amp', 'utf8');
                _textdomain('amp');
                self::$tdhash[$module] = 'amp';
            }
            if (php_sapi_name() == 'cli') {
                $currentLocale = T_setlocale(LC_ALL, 0);
                if (is_dir("$dirname/modules/" . $module . '/i18n/' . $currentLocale)) {
                    $fullpath = _bindtextdomain($module, "$dirname/modules/". $module . '/i18n');
                    _bind_textdomain_codeset($module, 'utf8');
                    _textdomain($module);
                    self::$tdhash[$module] = $module;
                } else {
                    self::$tdhash[$module] = 'amp';
                }

            } else {

                if (isset($_COOKIE['lang']) && is_dir("$dirname/modules/" . $module . '/i18n/' . $_COOKIE['lang'])) {
                    $fullpath = _bindtextdomain($module, "$dirname/modules/". $module . '/i18n');
                    _bind_textdomain_codeset($module, 'utf8');
                    _textdomain($module);
                    self::$tdhash[$module] = $module;
                } else {
                    self::$tdhash[$module] = 'amp';
                }
            }
            return self::$tdhash[$module];
        }
    }
}

/*
echo modgettext::_("hello world","paging") . "\n";
echo modgettext::_("how are you","paging") . "\n";
echo modgettext::_("hello world","core") . "\n";
 */
