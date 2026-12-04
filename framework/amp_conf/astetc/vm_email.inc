; Correo que avisa de un mensaje nuevo en el buzón de voz (lo incluye voicemail.conf).
; charset=utf-8 permite los acentos del texto en español.
charset=utf-8
; Variables del asunto y del cuerpo: VM_NAME, VM_DUR, VM_MSGNUM, VM_MAILBOX, VM_CALLERID, VM_DATE
fromstring=Tlania PBX
emailsubject=Nuevo mensaje de voz en el buzón ${VM_MAILBOX} (${VM_NAME})
emaildateformat=%d/%m/%Y %H:%M
emailbody=${VM_NAME}:\n\nHay un mensaje de voz nuevo en el buzón ${VM_MAILBOX}.\n\n\tDe:\t${VM_CALLERID}\n\tDuración:\t${VM_DUR}\n\tFecha:\t${VM_DATE}\n\nEl audio va adjunto a este correo cuando el buzón lo tiene activado.\nPara escucharlo por teléfono marque *97 desde su extensión.\nTambién puede escucharlo en la interfaz web de Tlania, en PBX › Correo de Voz.\n
