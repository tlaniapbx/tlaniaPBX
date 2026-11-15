# MODULE_AUDIT — matriz de auditoría de módulos

Generada: 2026-11-15T16:29:53-06:00 · HEAD: 9a926a99. Fase 2 estática (explorador + línea base). Estados: Verificado / Corregido, pendiente de validación / No probado / Bloqueado / No compatible / en auditoría.

PHP 8.5 (estático) = sintaxis OK (php -l 571/571) + PHPCompatibility sin hallazgos vivos; la ejecución E_ALL por módulo (Fase 4) sigue pendiente.
Asterisk 24 (estático) = sin APIs eliminadas obligatorias en emisión; llamadas de prueba → Fase 6.

| Módulo | Archivos | Auditoría | Riesgo | PHP 8.5 (estático) | Asterisk 24 (estático) | Notas |
|---|---|---|---|---|---|---|
| accountcodepreserve | 3 | en auditoría | en auditoría | No probado | No probado |  |
| announcement | 20 | en auditoría | en auditoría | No probado | No probado |  |
| asterisk-cli | 14 | en auditoría | en auditoría | No probado | No probado |  |
| asteriskinfo | 16 | en auditoría | en auditoría | No probado | No probado |  |
| asternicivr | 10 | en auditoría | en auditoría | No probado | No probado |  |
| backup | 78 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | transportes FTP/SSH/MySQL + restore sobre árboles vivos; sin deps Asterisk |
| blacklist | 19 | en auditoría | en auditoría | No probado | No probado |  |
| bosssecretary | 16 | en auditoría | en auditoría | No probado | No probado |  |
| build | 4 | en auditoría | en auditoría | No probado | No probado |  |
| bulkdids | 17 | en auditoría | en auditoría | No probado | No probado |  |
| bulkextensions | 14 | en auditoría | en auditoría | No probado | No probado |  |
| callback | 21 | en auditoría | en auditoría | No probado | No probado |  |
| callforward | 15 | en auditoría | en auditoría | No probado | No probado |  |
| callrecording | 14 | en auditoría | en auditoría | No probado | No probado |  |
| callwaiting | 13 | en auditoría | en auditoría | No probado | No probado |  |
| cdr | 27 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | ODBC/CSV + shim propio de strftime; SQL parametrizado |
| cidlookup | 24 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | AGI mysqli propio + fuentes HTTP con TLS |
| conferences | 20 | en auditoría | en auditoría | No probado | No probado |  |
| core | 75 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | generador de dialplan + gates chan_sip; 9.4k líneas (TD-16); gates verificados |
| customappsreg | 18 | en auditoría | en auditoría | No probado | No probado |  |
| customcontexts | 16 | en auditoría | en auditoría | No probado | No probado |  |
| customerdb | 11 | en auditoría | en auditoría | No probado | No probado |  |
| dahdiconfig | 39 | estática completada | HIGH | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | DAHDI en EL10 sin probar; probes exec() (TD-13) |
| dashboard | 25 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | phpsysinfo /proc EL10 sin verificar (TD-14) |
| daynight | 20 | en auditoría | en auditoría | No probado | No probado |  |
| dialplaninjection | 11 | en auditoría | en auditoría | No probado | No probado |  |
| dictate | 19 | en auditoría | en auditoría | No probado | No probado |  |
| digium_phones | 46 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | depende de res_digium_phone en Ast 24 (TD-15) |
| directory | 29 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | AGI corregido; sin deps chan_sip |
| disa | 17 | en auditoría | en auditoría | No probado | No probado |  |
| docs | 14 | en auditoría | en auditoría | No probado | No probado |  |
| donotdisturb | 14 | en auditoría | en auditoría | No probado | No probado |  |
| dundicheck | 11 | en auditoría | en auditoría | No probado | No probado |  |
| dynamicfeatures | 10 | en auditoría | en auditoría | No probado | No probado |  |
| dynroute | 17 | en auditoría | en auditoría | No probado | No probado |  |
| extensionsettings | 9 | en auditoría | en auditoría | No probado | No probado |  |
| fax | 15 | en auditoría | en auditoría | No probado | No probado |  |
| featurecodeadmin | 15 | en auditoría | en auditoría | No probado | No probado |  |
| findmefollow | 19 | en auditoría | en auditoría | No probado | No probado |  |
| framework | 240 | en auditoría | en auditoría | No probado | No probado |  |
| fw_langpacks | 11 | en auditoría | en auditoría | No probado | No probado |  |
| hotelwakeup | 14 | en auditoría | en auditoría | No probado | No probado |  |
| iaxsettings | 16 | en auditoría | en auditoría | No probado | No probado |  |
| infoservices | 15 | en auditoría | en auditoría | No probado | No probado |  |
| inventorydb | 11 | en auditoría | en auditoría | No probado | No probado |  |
| ivr | 25 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | basado en Gosub; sin apps eliminadas |
| languages | 17 | en auditoría | en auditoría | No probado | No probado |  |
| logfiles | 27 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | lista de apps Ast-24 ya reconstruida (:82-85) |
| manager | 16 | en auditoría | en auditoría | No probado | No probado |  |
| managersettings | 10 | en auditoría | en auditoría | No probado | No probado |  |
| miscapps | 17 | en auditoría | en auditoría | No probado | No probado |  |
| miscdests | 19 | en auditoría | en auditoría | No probado | No probado |  |
| motif | 13 | en auditoría | en auditoría | No probado | No probado |  |
| music | 17 | en auditoría | en auditoría | No probado | No probado |  |
| outroutemsg | 12 | en auditoría | en auditoría | No probado | No probado |  |
| paging | 26 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | ConfBridge/MeetMe dual por ASTCONFAPP; originados por AMI |
| parking | 24 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | dialplan PJSIP-aware; AGI parkuser limpio |
| pbdirectory | 54 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | AGI chico; secrets enmascarados |
| phonebook | 14 | en auditoría | en auditoría | No probado | No probado |  |
| phpagiconf | 17 | en auditoría | en auditoría | No probado | No probado |  |
| phpinfo | 8 | en auditoría | en auditoría | No probado | No probado |  |
| pinsets | 19 | en auditoría | en auditoría | No probado | No probado |  |
| printextensions | 17 | en auditoría | en auditoría | No probado | No probado |  |
| queuemetrics | 10 | en auditoría | en auditoría | No probado | No probado |  |
| queueprio | 17 | en auditoría | en auditoría | No probado | No probado |  |
| queues | 32 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | ext_macro→Gosub verificado; solo opciones U() |
| recordings | 32 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | Record()/System() OK en 24; Crypt convertido |
| restart | 11 | en auditoría | en auditoría | No probado | No probado |  |
| ringgroups | 17 | en auditoría | en auditoría | No probado | No probado |  |
| setcid | 11 | en auditoría | en auditoría | No probado | No probado |  |
| sipsettings | 18 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | página chan_sip stubbed; la viva es PJSIP |
| speeddial | 54 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | lookups Gosub puros |
| superfecta | 119 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | superficie vendorizada grande (rain.tpl, Net_Growl, phpagi propio, 300+ sources) |
| tgzassets | 5 | en auditoría | en auditoría | No probado | No probado |  |
| timeconditions | 23 | en auditoría | en auditoría | No probado | No probado |  |
| trunkbalance | 12 | en auditoría | en auditoría | No probado | No probado |  |
| tts | 25 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | AGIs con APIs externas (azure/elevenlabs/piper) — runtime sin probar |
| userman | 24 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | PDO DB_Helper; driver issabelpbx = stub vacío upstream (TD-2) |
| vmblast | 18 | en auditoría | en auditoría | No probado | No probado |  |
| voicemail | 26 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | vmx + VMAuthenticate + sip_general gated |
| weakpasswords | 11 | en auditoría | en auditoría | No probado | No probado |  |
| writequeuelog | 11 | en auditoría | en auditoría | No probado | No probado |  |

Fase 4 moderniza módulo por módulo (ANALIZAR → CORREGIR → PROBAR → DOCUMENTAR); esta matriz se actualiza por módulo.
