Para crear un nuevo idioma, cree la estructura de directorios i18n/<código_de_idioma>/LC_MESSAGES.
Copie el archivo amp.pot a i18n/<código_de_idioma>/LC_MESSAGES/amp.po
Traduzca las cadenas de texto de ese archivo y luego genere el archivo .mo:

msgfmt -v amp.po -o amp.mo
