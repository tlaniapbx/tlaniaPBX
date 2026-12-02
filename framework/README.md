TlaniaPBX
==========

TlaniaPBX es una interfaz gráfica (GUI) de código abierto que controla y administra Asterisk (PBX).

TlaniaPBX deriva (es una bifurcación) de FreePBX, que a su vez fue bifurcado y renombrado a partir del
AMP original publicado en 2004 por Coalescent Systems Inc.


Versión
-------

2.12

Tecnologías
-----------

TlaniaPBX utiliza varios proyectos de código abierto para funcionar correctamente:

* [Asterisk] - Asterisk es una implementación en software de una central telefónica privada (PBX) (versiones compatibles 1.8 a 12). Licencia GPL
* [Pear DB] - Una capa de abstracción de bases de datos. Licencia PHP License
* [Pear Console::Getopt] - Implementación en PHP de «getopt» con opciones cortas y largas. Licencia PHP License
* [jQuery] - Biblioteca JavaScript multinavegador diseñada para simplificar la programación del lado del cliente. Licencia MIT
* [jQueryUI] - jQuery UI es una biblioteca JavaScript que ofrece abstracciones para la interacción y la animación de bajo nivel, efectos avanzados y widgets de alto nivel con temas, construida sobre jQuery, que sirve para crear aplicaciones web interactivas. Licencia MIT
* [CDR (Call Detail Records) Application] - Originalmente de Arezqui Belaid, licencia GPL (depende de JPGraph, que es QPL)
* [CssMin] - Un minificador de CSS (sencillo) con extras. De Joe Scylla, Copyright (c) 2008 - 2010. Licencia MIT
* [Codeigniter helpers/librarires] - Copyright (c) 2008 - 2011, EllisLab, Inc., todos los derechos reservados. Licencia GPL

Elementos visuales
------------------

TlaniaPBX utiliza varios paquetes de gráficos para mostrarse correctamente:

* [Silk Icon Set] - Versión 1.3, licencia Creative Commons Attribution 2.5: http://creativecommons.org/licenses/by/2.5/, originalmente de Mark James

Música
------

TlaniaPBX incorpora varios archivos de música libres de regalías y con licencia Creative Commons. Estos archivos se distribuyen bajo la licencia Creative Commons Attribution-ShareAlike 3.0, con el permiso explícito de sus autores. La licencia puede consultarse en: http://creativecommons.org/licenses/by-sa/3.0/

* [macroform-cold_day] - Paul Shuler (Macroform), paulshuler@gmail.com

* [macroform-robot_dity] - Paul Shuler (Macroform), paulshuler@gmail.com

* [macroform-the_simplicity] - Paul Shuler (Macroform), paulshuler@gmail.com

* [manolo_camp-morning_coffee] - Manolo Camp, beatbastard@gmx.net

* [reno_project-system] - Reno Project, renoproject@hotmail.com

Instalación
-----------

```sh
./install_amp --username <usuario_mysql> -password <contraseña_mysql> --installdb
```

Licencia
--------

[![GNU GPL v3.0](http://www.gnu.org/graphics/gplv3-127x51.png)](http://www.gnu.org/licenses/gpl.html)

Consulte el sitio oficial de GNU <http://www.gnu.org/licenses/gpl.html>.

Para más información, consulte los archivos de licencia incluidos en cada módulo.

  [asterisk]: http://www.asterisk.org
  [jQueryUI]: http://jqueryui.com 
  [jQuery]: http://jquery.com
  [dialparties.agi]: http://www.sprackett.com
  [CDR (Call Detail Records) Application]: http://www.asterisk-stats.org
  [spandsp]: http://opencall.org
  [Silk Icon Set]: http://www.famfamfam.com/lab/icons/silk/
  [CssMin]: http://opensource.org/licenses/mit-license.php
  [Codeigniter helpers/librarires]: http://codeigniter.com/user_guide/license.html
  [macroform-cold_day]: http://macroform.bandcamp.com/
  [macroform-robot_dity]: http://macroform.bandcamp.com/
  [macroform-the_simplicity]: http://macroform.bandcamp.com/
  [manolo_camp-morning_coffee]: http://ccmixter.org/people/ManoloCamp
  [reno_project-system]: http://www.jamendo.com/en/album/23661
  [pear db]: http://pear.php.net/package/DB
  [pear console::getopt]: http://pear.php.net/package/Console_Getopt

AVISO SOBRE TERCEROS
--------------------
Todos los nombres de productos y empresas son marcas comerciales™ o marcas registradas® de sus respectivos titulares. Su uso no implica afiliación ni respaldo alguno por parte de ellos.

ASTERISK es una marca registrada de Digium, Inc.

DAHDI es una marca registrada de Digium, Inc.

FREEPBX es una marca registrada de Sangoma Technologies
