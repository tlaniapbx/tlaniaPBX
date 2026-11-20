<?php
print "Hotel Style Wakeups are being uninstalled.<br>";

// eliminar la tabla hotelwakup
$sql = "DROP TABLE IF EXISTS hotelwakeup";

$check = $db->query($sql);
if (DB::IsError($check)) {
        die_issabelpbx( "Can not delete `hotelwakeup` table: " . $check->getMessage() .  "\n");
}

// eliminar la tabla hotelwakup_calls
$sql = "DROP TABLE IF EXISTS hotelwakeup_calls";

$check = $db->query($sql);
if (DB::IsError($check)) {
        die_issabelpbx( "Can not delete `hotelwakeup_calls` table: " . $check->getMessage() .  "\n");
}

// Considerar agregar aquí código para recorrer el directorio spool/asterisk/outgoing y eliminar 
// las llamadas de despertador ya programadas

?>