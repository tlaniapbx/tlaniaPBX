# MODULE_AUDIT — matriz de auditoría de módulos

Actualizada: 2026-11-15T16:47:44-06:00 · HEAD: baaef10d. la auditoría estática está completa (dos pasadas que clasifican los 82 árboles por nivel de riesgo). Estados: Verificado / Corregido, pendiente de validación / No probado / Bloqueado / No compatible / en auditoría.

PHP 8.5 (estático) = sintaxis OK (php -l 571/571) + PHPCompatibility sin hallazgos vivos; la ejecución E_ALL por módulo está pendiente en esta matriz.

| Módulo | Archivos | Auditoría | Riesgo | PHP 8.5 (estático) | Asterisk 24 (estático) | Notas |
|---|---|---|---|---|---|---|
| accountcodepreserve | 3 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| announcement | 20 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| asterisk-cli | 14 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | inyección de saltos de línea en el comando AMI `Command` (corregido, pendiente de validación en tiempo de ejecución) |
| asteriskinfo | 16 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| asternicivr | 10 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | grep-clean; lectura profunda pendiente |
| backup | 78 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | transportes FTP/SSH/MySQL + restore sobre árboles vivos |
| blacklist | 19 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| bosssecretary | 16 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| build | 4 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| bulkdids | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| bulkextensions | 14 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| callback | 21 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | inyección de comandos de shell (corregido, pendiente de validación en tiempo de ejecución) |
| callforward | 15 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| callrecording | 14 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| callwaiting | 13 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| cdr | 27 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | ODBC/CSV + función de compatibilidad strftime propia; SQL parametrizado |
| cidlookup | 24 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | AGI mysqli propio + fuentes HTTP TLS |
| conferences | 20 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | MeetMe residual según ASTCONFAPP (corregido, pendiente de validación en tiempo de ejecución) |
| core | 75 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | generador de dialplan + compuertas de chan_sip; `functions.inc.php` es muy grande y está pendiente de dividir; compuertas verificadas |
| customappsreg | 18 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| customcontexts | 16 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| customerdb | 11 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | grep-clean; lectura profunda pendiente |
| dahdiconfig | 39 | estática completada | HIGH | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | DAHDI en EL10: compila, carga y crea spans dinámicos en la VM sin tarjeta; faltan los drivers de tarjetas (decisión de hardware pendiente) |
| dashboard | 25 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | lectura de `/proc` de phpsysinfo en EL10 (verificada después en la VM) |
| daynight | 20 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | agrupado con timeconditions en la auditoría; sin hallazgos propios |
| dialplaninjection | 11 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| dictate | 19 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | inyección de comandos de shell (corregido, pendiente de validación en tiempo de ejecución) |
| digium_phones | 46 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | depende de `res_digium_phone` en Asterisk 24 |
| directory | 29 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | AGI corregido; sin deps chan_sip |
| disa | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| docs | 14 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| donotdisturb | 14 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| dundicheck | 11 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| dynamicfeatures | 10 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| dynroute | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| extensionsettings | 9 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | grep-clean; lectura profunda pendiente |
| fax | 15 | estática completada | HIGH | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | CRITICAL: inyección de comandos de shell con el caller-ID entrante (corregido; validado en vivo el 2026-11-19) |
| featurecodeadmin | 15 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | grep-clean; lectura profunda pendiente |
| findmefollow | 19 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| framework | 240 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| fw_langpacks | 11 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | grep-clean; lectura profunda pendiente |
| hotelwakeup | 14 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| iaxsettings | 16 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| infoservices | 15 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| inventorydb | 11 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | grep-clean; lectura profunda pendiente |
| ivr | 25 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | basado en Gosub; sin apps eliminadas |
| languages | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| logfiles | 27 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | lista de apps Ast-24 ya reconstruida |
| manager | 16 | estática completada | HIGH | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | inyección SQL y secreto AMI reflejado en HTML (corregido, pendiente de validación en tiempo de ejecución) |
| managersettings | 10 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| miscapps | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| miscdests | 19 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| motif | 13 | estática completada | HIGH | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | chan_motif se eliminó desde Asterisk 21 y el módulo emitía sin compuerta (corregido, pendiente de validación en tiempo de ejecución) |
| music | 17 | estática completada | HIGH | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | traversal de rutas y comandos de shell en la carga de música en espera (corregido, pendiente de validación en tiempo de ejecución) |
| outroutemsg | 12 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| paging | 26 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | ConfBridge/MeetMe dual por ASTCONFAPP |
| parking | 24 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | dialplan PJSIP-aware; AGI parkuser limpio |
| pbdirectory | 54 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | AGI chico; secrets enmascarados |
| phonebook | 14 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| phpagiconf | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | grep-clean; lectura profunda pendiente |
| phpinfo | 8 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| pinsets | 19 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| printextensions | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | grep-clean; lectura profunda pendiente |
| queuemetrics | 10 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| queueprio | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| queues | 32 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | ext_macro→Gosub verificado; solo opciones U() |
| recordings | 32 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | Record()/System() OK en 24; Crypt convertido |
| restart | 11 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| ringgroups | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| setcid | 11 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| sipsettings | 18 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | página chan_sip stubbed; la viva es PJSIP |
| speeddial | 54 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | lookups Gosub puros |
| superfecta | 119 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | superficie vendorizada grande (rain.tpl, Net_Growl, phpagi propio) |
| tgzassets | 5 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| timeconditions | 23 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | inyección de comandos de shell en schedtc (corregido, pendiente de validación en tiempo de ejecución) |
| trunkbalance | 12 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| tts | 25 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | AGIs con APIs externas; runtime sin probar |
| userman | 24 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | PDO DB_Helper; driver tlaniapbx = stub vacío upstream |
| vmblast | 18 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| voicemail | 26 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | vmx + VMAuthenticate + sip_general gated |
| weakpasswords | 11 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| writequeuelog | 11 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | inyección de comas en QueueLog (corregido, pendiente de validación en tiempo de ejecución) |

La modernización se hace módulo por módulo (analizar, corregir, probar y documentar) y esta matriz se actualiza por módulo. Las correcciones de seguridad están en [SECURITY_AUDIT.md](SECURITY_AUDIT.md).
