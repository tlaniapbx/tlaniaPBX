<?php
//This file is part of IssabelPBX.
//
//

global $db;
global $amp_conf;


// es necesario quitar el trunk creado en la tabla 'trunk' y quitar la referencia hecha en las rutas salientes.


$sql = "DROP TABLE IF EXISTS `trunkbalance`";
$check = $db->query($sql);
if (DB::IsError($check)) {
        die_issabelpbx( "Can not remove `trunkbalance` table: " . $check->getMessage() .  "\n");
}
$sql = "DELETE FROM `trunks` WHERE tech='custom' and name LIKE 'BAL_%' and channelid LIKE 'Balancedtrunk%'";
$check = $db->query($sql);
if (DB::IsError($check)) {
        die_issabelpbx( "Can not remove balanced trunk from `trunks` table: " . $check->getMessage() .  "\n");
}




needreload();

?>
