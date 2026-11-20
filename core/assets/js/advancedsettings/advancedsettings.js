$(function() {
	//guardar ajustes
	function savebinder(e) {
		if (!can_write_amportalconf) {
			sweet_alert(amportalconf_error);
			return false;
		}
		var mythis = $(this);
		var mykey = $(this).attr('data-key');
		switch ($(this).attr('data-type')) {
			case 'BOOL':
				var myval = $('input[name="' + mykey + '"]:checked').val();
				break;
			default:
				var myval = $('#' + mykey).val();
				break;
		}
		switch (mykey) {
			case 'AMPMGRUSER':
			case 'AMPMGRPASS':
				var skipastman = 0;
				break;
			default:
				var skipastman = 1;
				break;
		}
		$.ajax({
			type: 'POST',
			url: location.href,
			data: {
					quietmode: 1,
					skip_astman: skipastman,
					restrictmods: 'core',
					action: 'setkey',
					keyword: mykey,
					value: myval
					},
			beforeSend: function(XMLHttpRequest, set) {
                                saveclass = $(mythis).attr('class');
                                $(mythis).attr('class','fa fa-spinner fa-spin');
				//mythis.attr({src: '/admin/images/spinner.gif'})
			},
			dataType: 'json',
			success: function(data, textStatus, XMLHttpRequest) {
				//console.log(data);
				mythis.attr({src: '/admin/images/accept.png'});
                                $(mythis).attr('class',saveclass);
				if (!data.validated) {
					sweet_alert(data.msg);
				}
				if (!data.validated && data.saved) {
				  $('#' + mykey).val(data.saved_value);
				}
				if (data.saved) {
					//quitar el botón de guardar
					mythis.off('click');
					mythis.data('isbound', false);
					mythis.fadeOut('normal', function(){
						mythis.closest('.columns').find('.savetd').css('visibility','hidden');
					});
					
					// Si cambiaron el diseño de la página
					switch (mykey) {
						case 'AS_DISPLAY_HIDDEN_SETTINGS':
						case 'AS_DISPLAY_READONLY_SETTINGS':
						case 'AS_DISPLAY_FRIENDLY_NAME':
						case 'AS_OVERRIDE_READONLY':
							if (page_reload_check()) {
								location.href=location.href;
							} else {
								sweet_alert(msgChangesRefresh);
							}
							break;
						default:
  						toggle_reload_button('show');
							break;
						}
					}
				//restablecer data-valueinput-orig al nuevo valor
				switch (mythis.attr('data-type')) {
					case 'BOOL':
						$('input[name="' + mykey + '"]').attr('data-valueinput-orig', mykey);
						break;
					default:
						var myval = $('#' + mykey).attr('data-valueinput-orig', mykey);
						break;
				}
			},
			error: function(data, textStatus, XMLHttpRequest) {
				sweet_alert('Ajax Web ERROR: When saving key ' + mykey + ': ' + textStatus);
			}
		})
	}
	//establecer valores predeterminados
	$('.adv_set_default').on('click',function(){
		switch ($(this).attr('data-type')) {
		case 'BOOL':
			$('input[name="' + $(this).attr('data-key')).attr("checked",false);
			$('input[name="' + $(this).attr('data-key') + '"]').filter('[value=' + $(this).attr('data-default') + ']').attr("checked",true).trigger('change');
			break;
		default:
			$('#'+$(this).attr('data-key')).val($(this).attr('data-default')).trigger('change');
			break;
		}
		$(this).hide();
	});

	//mostrar el botón de guardar
	$('.valueinput').on('keyup keypress keydown paste change', function(){
		var save = $(this).closest('.columns').find('i.save');
		var savetd = $(this).closest('.columns').find('.savetd');
		var adv_set_default = $(this).closest('.columns').find('i.adv_set_default');
		
		//si el valor cambió desde la última recarga de la página
		if($(this).val() != $(this).attr('data-valueinput-orig')){
			if (savetd.css('visibility')=='hidden') {
				savetd.css('visibility','visible');
			}
			save.stop(true, true).delay(100).fadeIn();
			//enlazar solo si aún no está enlazado
			if (typeof(save.data("isbound")) == 'undefined' || !save.data('isbound')) {
				save.data("isbound", true);
				save.on('click', savebinder);
			}
		} else {
			save.data("isbound", false);
			save.stop(true, true).delay(100).fadeOut('normal', function(){
				if (!savetd.css('visibility')=='hidden') {
					savetd.css('visibility','hidden');
				}
			}).off('click'); 
		}
		if($(this).val() != adv_set_default.attr('data-default')){
			if (adv_set_default.is(':hidden')) {
				adv_set_default.show()
			}
		} else {
			if (!adv_set_default.is(':hidden')) {
				adv_set_default.fadeOut()
			}
		}
	})

	$("#page_reload").on('click',function(){
		if (!page_reload_check()) {
			if (!confirm(msgUnsavedChanges)) {
				return false;
			}
		}
		location.href=location.href;
	});
});

function page_reload_check(msgUnsavedChanges) {
	var reload = true;
	$(".save").each(function() {
        if($._data($(this)[0],"events") != undefined) {
			reload = false;
			return false;
		}
	});
	return reload;
}
