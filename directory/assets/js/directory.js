//$(function(){
up.compiler('.content', function(element,data) {
    // mostrar/ocultar el botón y la lista de agregar
    $('#addbut').on('click',function(){
        $('#addusersel').val('none');// restablecer el cuadro de selección
        $(this).fadeOut(250,
        function(){
            $('#addrow').fadeIn(250);
        });
        return false;
    });

    // botón de agregar fila
    $('#addrow').on('change',function(){
        $(this).fadeOut(250,
        function(){
            $('#addbut').not("span").fadeIn(250).find("span").hide();
        });
        if($('#addusersel').val() != 'none'){
            var rownum=$('[class^=entrie]').length+1;
            // incrementar el id hasta encontrar uno que no esté en uso
            while($('.entrie' + rownum).length == 1){
                rownum++;
            }
            addrow($('#addusersel').val() + '|' + rownum);
            console.log('pepe');
        }
        return false;
    });

    // establecer el valor del toggle para el texto de ayuda del cuadro de texto
  $(".dpt-title").toggleVal({
    populateFrom: "title",
    changedClass: "text-normal",
    focusClass: "text-normal"
  });

    $('input[type=text]').addClass('input');

    $("form").on('submit',function() {
      $(".dpt-title").each(function() {
        if($(this).val() == $(this).data("defText")) {
          $(this).val("");
        }
      });
    });

    // eliminar la fila al hacer clic en el bote de basura
    $(document).on('click','.trash-tr', function(){
      $(this).parents('tr').fadeOut(500,
        function(){
            $(this).remove()
      })
    });


});

// agregar una entrada nueva a la tabla
function addrow(user){
    $.ajax({
        type: 'POST',
      url: location.href,
      data: 'ajaxgettr='+encodeURIComponent(user)+'&quietmode=1',
      success: function(data) {
        $('#dir_entries_tbl > tbody:last').append(data);

    $('input[type=text]').addClass('input');

      /* ahora se vuelve a aplicar toggleval: es redundante, pero pudieron agregarse varios valores, así que... */
      $(".dpt-title").not('.text-normal').toggleVal({
        populateFrom: "title",
        changedClass: "text-normal",
        focusClass: "text-normal"
      });
          $('.componentSelect').chosen({width:'100%', disable_search: true, placeholder_text_single: ipbx.msg.framework.selectoption, placeholder_text_multiple: ipbx.msg.framework.selectoptions});
      },
      error: function(XMLHttpRequest, textStatus, errorThrown) {
      var msg = "An Error occurred trying to contact the server adding a row, no reply.";
      sweet_alert(msg);
    }
  });
}
