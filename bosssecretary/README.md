### Módulo bosssecretary de TlaniaPBX

El módulo de jefe-secretaria crea un **grupo de timbrado** especial que incluye
uno o más «jefes» y una o más secretarias. Cuando alguien llama a la extensión
del jefe, suena únicamente la extensión de la secretaria (o de las secretarias),
de modo que la secretaria pueda contestar la llamada de su jefe.

Además, puede definir una o más extensiones de directivo, que pueden llamar
directamente a la extensión del jefe sin hacer sonar la extensión de la secretaria.

El módulo incluye códigos para activar, desactivar y alternar el estado de los
grupos. Por ejemplo, cuando una secretaria termina su jornada, puede apagar el
grupo de jefe-secretaria marcando *152<número de extensión>, de manera que su
jefe reciba las llamadas directamente.

El módulo genera los hints correspondientes para que los teléfonos IP muestren
el estado de los grupos al suscribirse a la extensión *152<número de extensión>.
Puede asignar esta función a un botón BLF de su teléfono.

Por ejemplo, para teléfonos Linksys/Cisco:

`fnc=blf+sd;sub=*152EXT@$PROXY;ext=*152@PROXY`
