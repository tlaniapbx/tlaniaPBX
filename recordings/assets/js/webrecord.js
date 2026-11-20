
var URL = window.URL || window.webkitURL;
var gumStream;                         //stream de getUserMedia()
var rec;                             //objeto Recorder.js
var input;                             //MediaStreamAudioSourceNode que vamos a grabar


// shim de AudioContext cuando no está disponible. 
var AudioContext = window.AudioContext || window.webkitAudioContext;
var audioContext //contexto de audio para ayudarnos a grabar


//webkitURL está obsoleto pero de todos modos
$('#recordButton').on('click', function() { startRecording(); });
$('#stopButton').on('click', function() { stopRecording(); });
$('#pauseButton').on('click', function() { pauseRecording(); });

$(document).ready(function() {
    $('#stopButton').prop('disabled',true);
    $('#pauseButton').prop('disabled',true);
    //$("#tabs" ).tabs(); 
    //
    //
    //

    $('#tabs li').on('click', function() {
    var tab = $(this).data('tab');

    $('#tabs li').removeClass('is-active');
    $(this).addClass('is-active');

    $('#tab-content').children('div').addClass('is-hidden');
    $('div[data-content="' + tab + '"]').removeClass('is-hidden');
  });

});

function startRecording() {
    console.log("recordButton clicked");

    /*
        Objeto de restricciones simple; para funciones de audio más avanzadas ver
        https://addpipe.com/blog/audio-constraints-getusermedia/
    */
    
    var constraints = { audio: true, video:false }

     /*
        Deshabilitar el botón de grabar hasta obtener éxito o fallo de getUserMedia() 
    */

    $('#recordButton').prop('disabled',true);
    $('#stopButton').prop('disabled',false);
    $('#pauseButton').prop('disabled',false);

    /*
        Usamos el getUserMedia() estándar basado en promesas 
        https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia
    */

    navigator.mediaDevices.getUserMedia(constraints).then(function(stream) {
        console.log("getUserMedia() success, stream created, initializing Recorder.js ...");

        /*
            crear un contexto de audio después de llamar a getUserMedia
            el sampleRate puede cambiar después de llamar a getUserMedia, como ocurre en macOS al grabar con AirPods
            el sampleRate por defecto es el configurado en su SO para su dispositivo de reproducción

        */
        audioContext = new AudioContext();

        //actualizar el formato 
        document.getElementById("formats").innerHTML=ipbx.msg.framework.format_one_channel+" "+audioContext.sampleRate/1000+"kHz"

        /*  asignar a gumStream para uso posterior  */
        gumStream = stream;
        
        /* usar el stream */
        input = audioContext.createMediaStreamSource(stream);

        /* 
            Crear el objeto Recorder y configurarlo para grabar sonido mono (1 canal)
            Grabar 2 canales duplicará el tamaño del archivo
        */
        rec = new Recorder(input,{numChannels:1})

        //iniciar el proceso de grabación
        rec.record()

        console.log("Recording started");

    }).catch(function(err) {
          //habilitar el botón de grabar si getUserMedia() falla
        $('#recordButton').prop('disabled',false);
        $('#stopButton').prop('disabled',true);
        $('#pauseButton').prop('disabled',true);
    });
}

function pauseRecording(){
    console.log("pauseButton clicked rec.recording=",rec.recording );
    if (rec.recording){
        //pausa
        rec.stop();
        $('#pauseButton').html(ipbx.msg.framework.resume);
    }else{
        //reanudar
        rec.record()
        $('#pauseButton').html(ipbx.msg.framework.pause);

    }
}

function stopRecording() {
    console.log("stopButton clicked");

    //deshabilitar el botón de detener y habilitar el de grabar para permitir nuevas grabaciones
    $('#recordButton').prop('disabled',false);
    $('#stopButton').prop('disabled',true);
    $('#pauseButton').prop('disabled',true);
    //restablecer el botón por si la grabación se detiene en pausa
    $('#pauseButton').html(ipbx.msg.framework.pause);
    
    //indicar al grabador que detenga la grabación
    rec.stop();

    //detener el acceso al micrófono
    gumStream.getAudioTracks()[0].stop();

    //crear el blob wav y pasarlo a createDownloadLink
    rec.exportWAV(createDownloadLink);
}

function createDownloadLink(blob) {
    
    var url = URL.createObjectURL(blob);
    var au = document.createElement('audio');
    var li = document.createElement('li');
    var link = document.createElement('a');

    //nombre del archivo .wav a usar durante la subida y la descarga (sin extensión)
    var filename = formatDate();

    //agregar controles al elemento <audio>
    au.controls = true;
    au.src = url;

    //enlace para guardar en disco
    link.href = url;
    link.download = filename+".wav"; //download fuerza al navegador a descargar el archivo usando el nombre de archivo
    link.innerHTML = "Save to disk";

    //agregar el nuevo elemento de audio al li
    li.appendChild(au);
    
    //agregar el nombre de archivo al li
//    li.appendChild(document.createTextNode(filename+".wav "))

    //agregar el enlace de guardar en disco al li
    //li.appendChild(link);
 
    var fileid = filename.replace(/[^a-zA-Z0-9]/g,'');  
 
    var name = document.createElement('input');
    name.setAttribute("type", "hidden");
    name.setAttribute("id", fileid);
 
    //enlace de subida
    var upload = document.createElement('a');
    upload.href="#";
    upload.innerHTML = ipbx.msg.framework.upload;
    upload.setAttribute("class","button is-small is-info");
    upload.setAttribute("style","color:#fff;");
    upload.addEventListener("click", function(event){
          var xhr=new XMLHttpRequest();
          xhr.onload=function(e) {
              if(this.readyState === 4) {
                  window.location.search += "&fname="+filename;
                  //window.location.reload(true); 
              }
          };
          var fd=new FormData();
          fd.append("ivrfile",blob, filename+".wav");
          fd.append("display", "recordings");
          fd.append("fname", filename);
          xhr.open("POST",window.location.href,true);
          xhr.send(fd);
          $.LoadingOverlay('show');
    })
//    li.appendChild(upload)//add the upload link to li

    //agregar el elemento li al ol
    recordingsList.appendChild(li);
    li = document.createElement('li');
    li.appendChild(upload);
    recordingsList.appendChild(li);
}

function formatDate() {
    var d = new Date(),
        month = '' + (d.getMonth() + 1),
        day = '' + d.getDate(),
        year = d.getFullYear();

    if (month.length < 2) month = '0' + month;
    if (day.length < 2) day = '0' + day;

    return [year, month, day].join('-');
}
