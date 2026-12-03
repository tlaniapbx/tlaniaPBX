$(function(){
	// eliminar filas al hacer clic
	$(document).on('click', '.delete_entrie', function(){
		$(this).closest('tr').fadeOut('normal', function(){$(this).closest('tr').remove();})
	});
	
	// mover el cuadro de selección de la fila nueva justo después del botón agregar: así es más fácil mostrarlo y ocultarlo
	$('select[name=add_tr_select]').insertAfter($('#add_entry'));
	
	// mostrar el select al hacer clic en agregar
	$('#add_entry').on('click',function(){
		$(this).hide();
		$('select[name=add_tr_select]').val('').show();
	});
	
	// ocultar el select y agregar una fila nueva cuando se selecciona add_tr_select
	$('select[name=add_tr_select]').on('change',function(){
		$(this).hide();
		$('#add_entry').show();
		add_template_row($(this).val());
	});
	
	$('#template_table').closest('form').on('submit',function(){
		var table = [];
		$('#template_table > tbody > tr:not(:first)').each(function(){
			row = {};
			row.type 	= $(this).find('td').eq(0).find('input').val();
			if ($(this).find('td').eq(1).find('select').length > 0) {
				row.path = $(this).find('td').eq(1).find('select').val();
			} else if ($(this).find('td').eq(1).find('input').length > 0) {
				row.path = $(this).find('td').eq(1).find('input').val();
			} else {
				row.path = '';
			}
		
            if($(this).find('td').eq(2).find('textarea').length>0) {
			// asegurar que todas las "exclusiones" sean únicas
			row.exclude	= $(this).find('td').eq(2).find('textarea').val()
								.split("\n")
								.filter(function(element){return element})
								.sort()
								.filter(function(element, index, array){
									if ($.trim(element) != $.trim(array[index + 1])) {
										return $.trim(element);
									}
								})
								.join("\n");
            }
			$(this).find('td').eq(2).find('textarea').val(row.exclude);
					
			row.index = $(this).index();
			table.push(row);
		});
		
		// recorrer el arreglo dos veces, ignorando el mismo índice (¡siempre coinciden!)
		// si hay un duplicado, dar la alarma
		for (var row in table) {
			for (var hash in table) {
				if (table[row].index != table[hash].index
					&& table[row].type == table[hash].type 
					&& table[row].path == table[hash].path
				) {
					alert('Duplicate items detected. Lines: ' + table[row].index + ', ' + table[hash].index);
					
					// desplazar hasta la línea problemática más alta
					line = table[row].index < table[hash].index ? table[row].index : table[hash].index;
					var scrollto = $('#template_table > tbody > tr').eq(line).offset().top;
					$('body,html').animate({scrollTop:scrollto}, 500);
					
					// no enviar la página
					return false;
				}
			}
		}
		
	});
	
})

function add_template_row(type) {
	// agregar fila
	id = new Date().getTime();// debe guardarse en caché, pues hay muchos reemplazos por hacer y la hora puede cambiar
	tr = template_tr[type].replace(/TR_UID/g, id);
	$('#template_table > tbody:last').find('tr:last').after(tr);
}
