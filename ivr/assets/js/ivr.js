$('body').on('click','input[type=submit]',function(){
    //quitar el último campo en blanco para que no se someta a validación, suponiendo que no fue establecido
    //llamado desde .click() ya que se dispara antes de la validación
    last = $('#ivr_entries > tbody:last').find('tr:last');
    if(last.find('input[name="entries[ext][]"]').val() == ''
        && last.find('.destdropdown').val() == ''){
        last.remove()
    }
});

$('body').on('click','.delete_entrie',function() {
    $(this).closest('tr').fadeOut('normal', function(){$(this).closest('tr').remove();})
});

$('body').on('submit','form[name=frm_ivr]',function(){
    //establecer el destino timeout/invalid, quitando el campo oculto si no se está estableciendo ningún valor
    if ($('#invalid_loops').val() != 'disabled') {
        if($('[name=gotoinvalid]').val()!='') {
            invalid = $('#'+$('[name=gotoinvalid]').val()).val()
            $('#invalid_destination').val(invalid)
        }
    } else {
        $('#invalid_destination').remove()
    }

    if ($('#timeout_loops').val() != 'disabled') {
        if($('[name=gototimeout]').val()!='') {
            timeout = $('#'+$('[name=gototimeout]').val()).val()
            $('#timeout_destination').val(timeout)
        }
    } else {
        $('#timeout_destination').remove()
    }

    //establecer los campos goto de los destinos
    $('[name^=goto]').each(function(){
        num = $(this).attr('name').replace('goto', '');
        if(num=='invalid') return;
        if(num=='timeout') return;
        dest = $('#'+$(this).val()).val();
        $(this).parent().find('input[name="entries[goto][]"]').val(dest)
        //console.log(num, dest, $(this).parent().find('input[name="entries[goto][]"]').val())
    })

    //establecer las casillas ret_ivr en ALGO para que se envíen de vuelta
    $('[name="entries[ivr_ret][]"]').not(':checked').each(function(){
        $(this).prop('checked', true).val('uncheked')
    })

    //deshabilitar los destinos para que no se envíen por POST
    $('.destdropdown, .destdropdown2').attr("disabled", "disabled");

    setTimeout(restore_form_elemens, 100);    
});


// Agregar entradas de IVR - Clon especial para funcionar con Chosen
jQuery(function($){ 
    $('body').on('click', '#add_entrie', function(event) {
        event.preventDefault();
        var ParentRow = $("#ivr_entries tr").last();
        nextid = $("#ivr_entries tr").length;
        clone.clone(true).insertAfter(ParentRow).find('select:first').attr('id','goto'+nextid).data('id',nextid).attr('data-id',nextid).attr('name','goto'+nextid);
        $('#goto'+nextid+' > option').each(function() {
            valor = this.value.replace(/DESTID/,nextid);
            $(this).val(valor);
        });
        $('#goto'+nextid).parent().find('.destdropdown2').each(
            function(idx,el) { 
                curname = $(el).attr('name'); 
                curname = curname.replace(/DESTID/,nextid); 
                $(el).attr('name',curname); 
                $(el).data('id',nextid).attr('data-id',nextid).attr('id',curname).removeClass('gotoDESTID').addClass('goto'+nextid);
            })
        bind_dests_double_selects(); // enlazar eventos antes de chosen en el elemento clonado
        $('.destdropdown:not(".haschosen")').addClass('haschosen').chosen({disable_search: false, inherit_select_classes: true, width: '100%'});
        $('.destdropdown2:not(".haschosen")').addClass('haschosen').chosen({disable_search: true, inherit_select_classes: true, width: '100%'});
    });
});

up.compiler('.content', function(element,data) {

    //al cargar, ocultar los elementos que puedan necesitar ocultarse
    invalid_elements();
    timeout_elements();

    //mostrar/ocultar los elementos inválidos al cambiar
    $('#invalid_loops').on('change', invalid_elements)

    //mostrar/ocultar los elementos de timeout al cambiar
    $('#timeout_loops').on('change', timeout_elements)
});

function restore_form_elemens() {
    $('.destdropdown, .destdropdown2').prop('disabled',false)
    $('[name="entries[ivr_ret][]"][value=uncheked]').each(function(){
        $(this).prop('checked',false)
    })
    invalid_elements();
    timeout_elements();
}

//deshabilitar siempre los elementos ocultos para que no disparen la validación
function invalid_elements() {
    var invalid_elements = $('#invalid_retry_recording, #invalid_recording, #invalid_append_announce, #invalid_ivr_ret, [name=gotoinvalid]');
    var invalid_element_tr = invalid_elements.parent().parent();
    switch ($('#invalid_loops').val()) {
        case 'disabled':
            invalid_elements.prop('disabled', true)
            invalid_element_tr.hide()
            break;
        case '0':
            invalid_elements.prop('disabled',false)
            invalid_element_tr.show();
            $('#invalid_retry_recording').parent().parent().hide();
            $('#invalid_append_announce').parent().parent().hide();
            break;
        default:
            invalid_elements.prop('disabled',false)
            invalid_element_tr.show()
            break;
    }
}

//deshabilitar siempre los elementos ocultos para que no disparen la validación
function timeout_elements() {
    var timeout_elements = $('#timeout_retry_recording, #timeout_recording, #timeout_append_announce, #timeout_ivr_ret, [name=gototimeout]');
    var timeout_element_tr = timeout_elements.parent().parent();
    switch ($('#timeout_loops').val()) {
        case 'disabled':
            timeout_elements.prop('disabled', true)
            timeout_element_tr.hide()
            break;
        case '0':
            timeout_elements.prop('disabled', false)
            timeout_element_tr.show();
            $('#timeout_retry_recording').parent().parent().hide();
            $('#timeout_append_announce').parent().parent().hide();
        default:
            timeout_elements.prop('disabled',false)
            timeout_element_tr.show()
            break;
    }
}
