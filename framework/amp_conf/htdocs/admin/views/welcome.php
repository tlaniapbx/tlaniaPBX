<?php

printf( "<h1 class='title'>%s</h1>", __("Welcome to TlaniaPBX.") );
	
$notify =& notifications::create($db);
$items = $notify->list_all(true);
if (count($items)) {
	$notify_names = array(
		NOTIFICATION_TYPE_CRITICAL => __('Critical'),
		NOTIFICATION_TYPE_SECURITY => __('Security'),
		NOTIFICATION_TYPE_UPDATE => __('Update'),
		NOTIFICATION_TYPE_ERROR => __('Error'),
		NOTIFICATION_TYPE_WARNING => __('Warning'),
		NOTIFICATION_TYPE_NOTICE => __('Notice'),
	);

	echo "<div class=\"box has-background-warning\">";
	echo '<ul>';
	// Los textos de las notificaciones vienen de la base de datos: notification_text_html() los escapa.
	foreach ($items as $item) {
		echo '<li><strong>'.$notify_names[ $item['level'] ].':</strong>&nbsp;'.notification_text_html($item['display_text']);
		if (!empty($item['extended_text'])) {
			if (isset($_GET['item']) && $_GET['item'] == $item['module'].'.'.$item['id']) {
				echo '<p>'.nl2br(notification_text_html($item['extended_text'])).'</p>';
			} else {
				// PHP_SELF (con la ruta adicional que escribe el navegador) y display vienen de la petición:
				// se codifican para la URL y se escapan para el atributo href.
				$dis = isset($_GET['display']) ? urlencode($_GET['display']) : '';
				$link = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8').'?display='.htmlspecialchars($dis, ENT_QUOTES, 'UTF-8')
					.'&amp;item='.htmlspecialchars(urlencode($item['module'].'.'.$item['id']), ENT_QUOTES, 'UTF-8');
				echo '&nbsp;&nbsp;<a href="'.$link.'"><i>more..</i></a>';
			}
		}
		echo '</td></li>';
	}
	echo '</ul></div>';
}



echo "<div class='box'>";
echo __( "If you're new to TlaniaPBX, Welcome. Here are some quick instructions to get you started");

echo "<br><br><div>";
printf( __(
"There are a large number of Plug-in modules available from the Online Repository. This is
available by clicking on the <a href='%s'>Tools menu</a> up the top, then
<a href='%s'>Module Admin</a>, then
<a href='%s'>Check for updates online</a>.
Modules are updated and patched often, so if you are having a problem, it's worth checking there to see if there's
a new version of the module available."), 
	"config.php?type=tool",
	"config.php?display=modules&amp;type=tool",
	"config.php?display=modules&amp;type=tool&amp;extdisplay=online"
);
echo "</div><br/>\n";

echo "<div>";
printf( __( 
"If you are having any problems there is a community based <a href='%s' target='_new'>TlaniaPBX Web Forum</a> where you can post
questions and search for answers for any problems you may be having."),
TLANIAPBX_PROJECT_URL."/issues"  );
echo "</div><br/>\n";

print( "<p>" . __("We hope you enjoy using TlaniaPBX!") . "</p>\n" );
echo "</div>";
?>
