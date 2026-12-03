$(document).ready(function() {
    moment.locale($.cookie('lang').substr(0,$.cookie('lang').indexOf('_')));
    $('input[name="dates"]').daterangepicker({
	timePicker: true,
	locale: { format: 'YYYY-MM-DD HH:mm', cancelLabel: ipbx.msg.framework.cancel, applyLabel: ipbx.msg.framework.apply },
        alwaysShowCalendars: true,
        showCustomRangeLabel: false,
    });
});

function cdr_play(row_num, link) {
	var i = 0;
	var playbackId = "CURRENT_MSG";
	var file=encodeURIComponent(link)
	var cmTable = document.getElementById('cdr_table');
	// Solo se permite una fila de reproducción abierta a la vez.
	// Si ya hay una abierta, cerrarla.
	for (i = 0; i < cmTable.rows.length; i++) {
		if (cmTable.rows[i].id == playbackId) {
			// Eliminar la fila; es una fila de control de reproducción.
			cmTable.deleteRow(cmTable.rows[i].rowIndex);
		}
	}
	// Crear nuestra fila de reproducción.
	playback_src = "<iframe width='100%' height='25px' marginheight='0' marginwidth='0' frameborder='0' scrolling='no' src=" + link + "></iframe>";
	newRow = cmTable.insertRow(row_num);
	newRow.id = playbackId;
	cell_left = newRow.insertCell(0);
	cell_left.colSpan = 15;
	cell_left.innerHTML = playback_src;
}
