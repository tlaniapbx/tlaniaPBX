function backup_log(div, msg) {
	// obtener el color de fondo de la clase apropiada de jquery ui
	var bcolor = div.parent().parent().css('backgroundColor');
	
	// construir el span
	var span = $('<span></span>')
			.html(msg)
			.css('backgroundColor', '#fff2a8');
	
	// agregar al div
	div.append(span);

	// desplazar hacia abajo y mostrar el nuevo span; y quitar el resaltado
	div.animate({scrollTop: div.prop("scrollHeight")}, 
		500,
		function(){
			span.animate({backgroundColor: bcolor},
			1500,
			function() {
				span.css('background-color', '')
			}
			)
		});
}


