$(document).ready(function(){

	var new_entry = '<tr>' + $('#logfile_entries > tbody:last').find('tr:last').html() + '</tr>';
	$('#add_entry').on('click',function(){
		$('#logfile_entries > tbody:last').find('tr:last').after(new_entry);
	});
	
	// eliminar filas al hacer clic
	$('.delete_entry').on('click', function(){
		$(this).closest('tr').fadeOut('normal', function(){$(this).closest('tr').remove();})
	});
	
	$('input[type=submit]').on('click',function(){
		// quitar el último campo vacío para que no se valide, suponiendo que no se estableció
		// llamado desde .click() porque se dispara antes de la validación
		last = $('#logfile_entries > tbody:last').find('tr:last');
		if(last.find('input[name="logfiles[name][]"]').val() == ''){
			last.remove();
		}
	});
});
