<?php
if (!defined('ISSABELPBX_IS_AUTH')) { die('No direct script access allowed'); }

global $db;
global $amp_conf;

$autoincrement=(preg_match("/qlite/",$amp_conf["AMPDBENGINE"])) ? "AUTOINCREMENT":"AUTO_INCREMENT";

$sql[] = "CREATE TABLE IF NOT EXISTS pinsets ( 
	pinsets_id INTEGER NOT NULL PRIMARY KEY $autoincrement, 
	passwords LONGTEXT, 
	description VARCHAR( 50 ) , 
	addtocdr TINYINT( 1 ) , 
	deptname VARCHAR( 50 )
)";

$sql[] = "CREATE TABLE IF NOT EXISTS pinset_usage ( 
	pinsets_id INTEGER NOT NULL,
	dispname VARCHAR( 30 ),
	foreign_id VARCHAR( 30 ),
  PRIMARY KEY (`dispname`, `foreign_id`)
)";

foreach($sql as $q){
	$check = $db->query($q);
	if(DB::IsError($check)) {
    die_issabelpbx("Can not create pinset tables\n".$check->getDebugInfo());
	}
}
outn(__("checking if migration required.."));
$sql = "SELECT `used_by` FROM pinsets WHERE used_by != ''";
$check = $db->getRow($sql, DB_FETCHMODE_ASSOC);
if(!DB::IsError($check)) {
	outn(__("migrating.."));
  /* Ahora hay que migrar del formato antiguo dispname_id, donde el único dispname soportado
     hasta ahora era "routing" y el "id" usado era el imperfecto nnn-name. Resulta que
     era posible tener el mismo nombre de ruta repetido, así que se intentará detectarlo. Esto era realmente feo,
     así que si no encontramos algo, simplemente se reportarán errores y se dejará que el usuario regrese a corregirlo.
   */
  $sql = "SELECT * FROM pinsets";
  $pinsets = $db->getAll($sql, DB_FETCHMODE_ASSOC);
  if(DB::IsError($result)) { 
    out(__("unknown error fetching table data"));
    out(__("migration aborted"));
  } else {
    /* Si hay filas, obtengamos la información de la ruta. Forzaremos a este módulo a depender de
     * el nuevo core, así que podemos contar con que las APIs estén disponibles. Si hay nombres idénticos,
     * qué le vamos a hacer...
     */
    if (count($pinsets)) {
      $routes = core_routing_list();
      $route_hash = array();
      foreach ($routes as $route) {
        $route_hash[$route['name']] = $route['route_id'];
      }
    }
    $pinset_usage = array();
    foreach ($pinsets as $pinset) {
      $used_by = explode(',',$pinset['used_by']);
      foreach ($used_by as $target) {
        $parts = explode('_',$target,2);
        // solo debería haber routing, pero por si acaso...
        $dispname = $parts[0];
        if ($dispname == 'routing') {
          $lookup = substr($parts[1],4);
          $foreign_id = isset($route_hash[$lookup]) ? $route_hash[$lookup] : false;
        } else {
          $foreign_id = $parts[1];
        }
        if ($foreign_id === false) {
	        out('');
          out(__("FAILED migrating route $lookup NOT FOUND"));
	        outn(__("continuing.."));
        } else {
          $pinset_usage[] = array($pinset['pinsets_id'],$dispname,$foreign_id);
        }
      }
    }
    // Ya tenemos todos los índices, así que guardémoslos
    //
    $compiled = $db->prepare('INSERT INTO `pinset_usage` (`pinsets_id`, `dispname`, `foreign_id`) values (?,?,?)');
    $result = $db->executeMultiple($compiled,$pinset_usage);
    if(DB::IsError($result)) {
      out("FATAL: ".$result->getDebugInfo()."\n".'error inserting into pinsets_uage table');	
    } else {
      out(__("done"));

      outn(__("dropping used_by field.."));
      $sql = "ALTER TABLE `pinsets` DROP `used_by`";
      $result = $db->query($sql);
      if(DB::IsError($result)) { 
        out(__("no used_by field???"));
      } else {
        out(__("ok"));
      }
    }
  }
} else {
	out(__("already done"));
}

?>
