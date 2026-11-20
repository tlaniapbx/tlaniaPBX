<?php
out("Installing Hotel Style Wake Up Calls");
// lista de las columnas que deben incluirse en la tabla hotelwakup. Agregue/quite valores de esta lista y dispare una reinstalación para alterar la tabla
// esta tabla se usa para guardar la información de configuración del módulo
$cols['maxretries'] = "INT NOT NULL";
$cols['waittime'] = "INT NOT NULL";
$cols['retrytime'] = "INT NOT NULL";
$cols['extensionlength'] = "INT NOT NULL";
$cols['cid'] = "VARCHAR(30)";
$cols['cnam'] = "VARCHAR(30)";
$cols['operator_mode'] = "INT NOT NULL";
$cols['operator_extensions'] = "VARCHAR(30)";
//nuevas columnas de la tabla de configuración
$cols['application'] = "VARCHAR(30)";
$cols['data'] = "VARCHAR(30)";

// lista de columnas que deben estar en la tabla hotelwakeup_calls. Agregue/quite valores de esta lista y dispare una reinstalación para alterar la tabla
// esta tabla se usa para guardar la información de las llamadas programadas
$sc_cols['time'] = "INT NOT NULL";
$sc_cols['ext'] = "INT NOT NULL";
$sc_cols['maxretries'] = "INT NOT NULL";
$sc_cols['retrytime'] = "INT NOT NULL";
$sc_cols['waittime'] = "INT NOT NULL";
$sc_cols['cid'] = "VARCHAR(30)";
$sc_cols['cnam'] = "VARCHAR(30)";
$sc_cols['application'] = "VARCHAR(30)";
$sc_cols['data'] = "VARCHAR(30)";
$sc_cols['tempdir'] = "VARCHAR(100)";
$sc_cols['outdir'] = "VARCHAR(100)";
$sc_cols['filename'] = "VARCHAR(100)";
$sc_cols['frequency'] = "INT NOT NULL";


// crear la tabla hotelwakeup si no existe
$sql = "CREATE TABLE IF NOT EXISTS hotelwakeup (";
foreach($cols as $key=>$val)
{
	$sql .= $key.' '.$val.', ';
}
$sql .= "PRIMARY KEY (maxretries))";
$check = $db->query($sql);
if (DB::IsError($check))
{
	die_issabelpbx( "Can not create hotelwakeup table: ".$sql." - ".$check->getMessage() .  "<br>");
}

// crear la tabla hotelwakeup_calls si no existe
$sql = "CREATE TABLE IF NOT EXISTS hotelwakeup_calls (";
foreach($sc_cols as $key=>$val)
{
	$sql .= $key.' '.$val.', ';
}
$sql .= "PRIMARY KEY (time))";
$check = $db->query($sql);
if (DB::IsError($check))
{
	die_issabelpbx( "Can not create hotelwakeup_calls table: ".$sql." - ".$check->getMessage() .  "<br>");
}

//revisar el estado de las columnas existentes en la tabla hotelwakup y cambiar/eliminar según se requiera
$curret_cols = array();
$sql = "DESC hotelwakeup";
$res = $db->query($sql);
while($row = $res->fetchRow())
{
	if(array_key_exists($row[0],$cols))
	{
		$curret_cols[] = $row[0];
		//asegurarse de que tenga la definición más reciente
		$sql = "ALTER TABLE hotelwakeup MODIFY ".$row[0]." ".$cols[$row[0]];
		$check = $db->query($sql);
		if (DB::IsError($check))
		{
			die_issabelpbx( "Can not update column ".$row[0].": " . $check->getMessage());
		}
	}
	else
	{
		//eliminar la columna
		$sql = "ALTER TABLE hotelwakeup DROP COLUMN ".$row[0];
		$check = $db->query($sql);
		if(DB::IsError($check))
		{
			die_issabelpbx( "Can not remove column ".$row[0].": " . $check->getMessage());
		}
		else
		{
			out('Removed no longer needed column '.$row[0].' from hotelwakup table.');
		}
	}
}
//agregar las columnas faltantes a la tabla hotelwakeup
foreach($cols as $key=>$val)
{
	if(!in_array($key,$curret_cols))
	{
		$sql = "ALTER TABLE hotelwakeup ADD ".$key." ".$val;
		$check = $db->query($sql);
		if (DB::IsError($check))
		{
			// die_issabelpbx( "Can not add column ".$key.": " . $check->getMessage());
		}
		else
		{
			out('Added column '.$key.' to hotelwakeup table');
		}
	}
}

//revisar el estado de las columnas existentes en la tabla hotelwakup_calls y cambiar/eliminar según se requiera
$sc_curret_cols = array();
$sql = "DESC hotelwakeup_calls";
$res = $db->query($sql);
while($row = $res->fetchRow())
{
	if(array_key_exists($row[0],$sc_cols))
	{
		$sc_curret_cols[] = $row[0];
		//asegurarse de que tenga la definición más reciente
		$sql = "ALTER TABLE hotelwakeup_calls MODIFY ".$row[0]." ".$sc_cols[$row[0]];
		$check = $db->query($sql);
		if (DB::IsError($check))
		{
			die_issabelpbx( "Can not update column ".$row[0].": " . $check->getMessage() .  "<br>");
		}
	}
	else
	{
		//eliminar la columna
		$sql = "ALTER TABLE hotelwakeup_calls DROP COLUMN ".$row[0];
		$check = $db->query($sql);
		if(DB::IsError($check))
		{
			die_issabelpbx( "Can not remove column ".$row[0].": " . $check->getMessage() .  "<br>");
		}
		else
		{
			out('Removed no longer needed column '.$row[0].' from hotelwakeup_calls table');
		}
	}
}
//agregar las columnas faltantes a la tabla hotelwakeup_calls
foreach($sc_cols as $key=>$val)
{
	if(!in_array($key,$sc_curret_cols))
	{
		$sql = "ALTER TABLE hotelwakeup_calls ADD ".$key." ".$val;
		$check = $db->query($sql);
		if (DB::IsError($check))
		{
			//die_issabelpbx( "Can not add column ".$key.": " . $check->getMessage() .  "<br>");
		}
		else
		{
			out('Added column '.$key.' to hotelwakeup_calls table');
		}
	}
}

//  Establecer valores predeterminados; falta un mecanismo para evitar sobrescribir valores existentes 
out("Installing Default Values");
$sql ="INSERT INTO hotelwakeup (maxretries, waittime, retrytime, cnam,             cid,    operator_mode, operator_extensions, extensionlength, application, data) ";
$sql .= "               VALUES ('3',        '60',     '60',      'Wake Up Calls',  '*68',  '1',           '00 , 01',           '4',             'AGI',        'wakeconfirm.php')";

$check = $db->query($sql);

//  Se quitó la siguiente verificación porque impide la instalación si la consulta anterior no logra sobrescribir los valores existentes.
//if (DB::IsError($check)) {
//        die_issabelpbx( "Can not create default values in `hotelwakeup` table: " . $check->getMessage() .  "\n");
//}

// Registrar el FeatureCode - Hotel Wakeup;
$fcc = new featurecode('hotelwakeup', 'hotelwakeup');
$fcc->setDescription('Wake Up Calls');
$fcc->setDefault('*68');
$fcc->update();
unset($fcc);
