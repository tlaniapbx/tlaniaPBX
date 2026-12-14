# Documentación técnica de tlaniaPBX

Documentos para quien desarrolla en tlaniaPBX: cómo está organizado el código, cómo se adaptó a
Asterisk 24, qué hallazgos de seguridad se corrigieron y cómo migrar una instalación heredada. Para
instalar y operar Tlania, use el manual de [tlania-docs](https://github.com/tlaniapbx/tlania-docs).

Tlania está basada en [Issabel](https://www.issabel.org/) y es software de código abierto: se
conservan las licencias y los avisos de copyright del software original.

| Documento | Contenido |
|---|---|
| [ARCHITECTURE.md](ARCHITECTURE.md) | Capas del sistema, generación del dialplan, acceso a datos, AMI/AGI, privilegios y pruebas |
| [ASTERISK24_COMPATIBILITY.md](ASTERISK24_COMPATIBILITY.md) | Gosub, PJSIP, APIs eliminadas, CDR/CEL por ODBC |
| [SECURITY_AUDIT.md](SECURITY_AUDIT.md) | Vulnerabilidades encontradas y medidas correctivas |
| [MIGRATION_GUIDE.md](MIGRATION_GUIDE.md) | Actualización y migración desde instalaciones heredadas |
