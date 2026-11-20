<?php
/* TODO: algo como esto debe agregarse arriba de la página de módulos para representar esta funcionalidad como Beta. Podría
 *       ser bueno tener un tooltip que diga qué significa, etc. Comentado hasta que esté armado. Se activa
 *       con un atributo beta="yes" en la etiqueta menuitem de module.xml, de modo que páginas específicas puedan ser
 *       beta en lugar de todo el módulo.
 */
$html = '<div id="menuitem_beta">';
$html .= __("-This page is currently BETA-");
$html .= '</div>';

echo $html;
