# MODULE_AUDIT — matriz de auditoría de módulos

Actualizada: 2026-11-15T16:47:44-06:00 · HEAD: baaef10d. Fase 2 estática completa (2 pasadas del explorador: tiers para los 82 árboles). Estados: Verificado / Corregido, pendiente de validación / No probado / Bloqueado / No compatible / en auditoría.

PHP 8.5 (estático) = sintaxis OK (php -l 571/571) + PHPCompatibility sin hallazgos vivos; ejecución E_ALL por módulo (Fase 4) pendiente.

| Módulo | Archivos | Auditoría | Riesgo | PHP 8.5 (estático) | Asterisk 24 (estático) | Notas |
|---|---|---|---|---|---|---|
| accountcodepreserve | 3 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| announcement | 20 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| asterisk-cli | 14 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | SEC-5/TD-21: inyección de newlines en AMI Command (W3) |
| asteriskinfo | 16 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| asternicivr | 10 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | grep-clean; lectura profunda pendiente |
| backup | 78 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | transportes FTP/SSH/MySQL + restore sobre árboles vivos |
| blacklist | 19 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| bosssecretary | 16 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| build | 4 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| bulkdids | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| bulkextensions | 14 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| callback | 21 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | SEC-7/TD-23: shell injection (W4) |
| callforward | 15 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| callrecording | 14 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| callwaiting | 13 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| cdr | 27 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | ODBC/CSV + shim strftime propio; SQL parametrizado |
| cidlookup | 24 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | AGI mysqli propio + fuentes HTTP TLS |
| conferences | 20 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | SEC-9/TD-25: MeetMe residual por ASTCONFAPP (W5) |
| core | 75 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | generador de dialplan + gates chan_sip; TD-16; gates verificados |
| customappsreg | 18 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| customcontexts | 16 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| customerdb | 11 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | grep-clean; lectura profunda pendiente |
| dahdiconfig | 39 | estática completada | HIGH | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | TD-13: DAHDI en EL10 sin probar (decisión HW pendiente) |
| dashboard | 25 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | phpsysinfo /proc EL10 sin verificar (TD-14) |
| daynight | 20 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | agrupado con timeconditions en la auditoría; sin hallazgos propios |
| dialplaninjection | 11 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| dictate | 19 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | SEC-6/TD-22: shell injection (W4) |
| digium_phones | 46 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | depende de res_digium_phone en Ast 24 (TD-15) |
| directory | 29 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | AGI corregido; sin deps chan_sip |
| disa | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| docs | 14 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| donotdisturb | 14 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| dundicheck | 11 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| dynamicfeatures | 10 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| dynroute | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| extensionsettings | 9 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | grep-clean; lectura profunda pendiente |
| fax | 15 | estática completada | HIGH | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | SEC-1/TD-17 CRITICAL: shell injection con caller-ID entrante (W1) |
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
| manager | 16 | estática completada | HIGH | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | SEC-4/TD-20: SQLi + secreto AMI en HTML (W3) |
| managersettings | 10 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| miscapps | 17 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| miscdests | 19 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| motif | 13 | estática completada | HIGH | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | SEC-3/TD-19: chan_motif eliminado en A21+, emite sin gate (W5) |
| music | 17 | estática completada | HIGH | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | SEC-2/TD-18: traversal + shell en uploads MoH (W2) |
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
| timeconditions | 23 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | SEC-8/TD-24: shell injection en schedtc (W4) |
| trunkbalance | 12 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| tts | 25 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | AGIs con APIs externas; runtime sin probar |
| userman | 24 | estática completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | PDO DB_Helper; driver issabelpbx = stub vacío upstream |
| vmblast | 18 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| voicemail | 26 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | vmx + VMAuthenticate + sip_general gated |
| weakpasswords | 11 | profunda completada | LOW | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | auditoría profunda: sin hallazgos |
| writequeuelog | 11 | estática completada | MEDIUM | sintaxis OK; E_ALL No probado | sin APIs eliminadas; llamadas No probadas | SEC-10/TD-26: inyección de comas en QueueLog (W5) |

Fase 4 moderniza módulo por módulo (ANALIZAR → CORREGIR → PROBAR → DOCUMENTAR); esta matriz se actualiza por módulo. Correcciones de seguridad en curso: ver SECURITY_AUDIT.md.
