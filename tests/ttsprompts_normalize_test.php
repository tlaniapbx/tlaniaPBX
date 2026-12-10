<?php
/*
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Mensajes de voz sintetizada (ttsprompts), normalización del texto y llave de caché (tts-piper S3):
 *  - el mismo texto con otros espacios, tabuladores o saltos de línea da el mismo texto normalizado y la misma llave;
 *  - otra voz, otro motor u otra versión del modelo dan otra llave;
 *  - el nombre base de los archivos es «ttsp-» y 16 dígitos hexadecimales de la llave;
 *  - un texto vacío (o solo espacios o caracteres de control) se rechaza con text_empty y uno de más de
 *    TTSPROMPTS_MAX_CHARS (2000) caracteres con text_too_long; justo 2000 se acepta (se cuentan caracteres, no bytes);
 *  - con intl, la forma descompuesta (NFD) y la compuesta (NFC) de «canción» dan la misma llave.
 *
 * Uso: php tests/ttsprompts_normalize_test.php   (termina con código 1 si hay algún FAIL)
 */
require __DIR__.'/lib/ttsprompts_fixture.php';
$repo = dirname(__DIR__);
require $repo.'/ttsprompts/lib/engine.php';
require $repo.'/ttsprompts/lib/audio.php';

$a = ttsprompts_normalize_text("  Gracias por llamar.\n\nSu llamada\t es importante.  ");
$b = ttsprompts_normalize_text("Gracias por llamar. Su llamada es importante.");
$c = ttsprompts_normalize_text("Gracias por llamar.\r\nSu   llamada\nes importante.");
check('whitespace and newlines collapse to one space and are trimmed', $a === 'Gracias por llamar. Su llamada es importante.', var_export($a, true));
check('same text with different whitespace normalizes identically', $a === $b && $b === $c);
check('control characters are dropped', ttsprompts_normalize_text("Ho\x00la\x07 mundo") === 'Hola mundo');
check('invalid UTF-8 bytes are dropped', ttsprompts_normalize_text("Men\xff\xfeú") === 'Menú', bin2hex(ttsprompts_normalize_text("Men\xff\xfeú")));

$k1 = ttsprompts_cache_key($a, 'piper', 'es_MX-claude-high', '100-1');
check('same normalized text gives the same key', $k1 === ttsprompts_cache_key($c, 'piper', 'es_MX-claude-high', '100-1'));
check('key is a sha256 hex digest', preg_match('/^[0-9a-f]{64}$/', $k1) === 1);
check('another voice gives another key', $k1 !== ttsprompts_cache_key($a, 'piper', 'es_MX-ald-medium', '100-1'));
check('another model version gives another key', $k1 !== ttsprompts_cache_key($a, 'piper', 'es_MX-claude-high', '100-2'));
check('another engine gives another key', $k1 !== ttsprompts_cache_key($a, 'cloud', 'es_MX-claude-high', '100-1'));
check('another text gives another key', $k1 !== ttsprompts_cache_key($a.'!', 'piper', 'es_MX-claude-high', '100-1'));
$base = ttsprompts_base_name($k1);
check('base name is ttsp- plus 16 hex digits of the key', $base === 'ttsp-'.substr($k1, 0, 16) && ttsprompts_valid_base($base), $base);
check('a base name with a path is not valid', !ttsprompts_valid_base('../ttsp-0123456789abcdef') && !ttsprompts_valid_base('ttsp-0123456789abcdeg'));

function kind_of($text)
{
	try {
		ttsprompts_prepare_text($text);
		return 'ok';
	} catch (TtsPromptsError $e) {
		return $e->kind;
	}
}
check('empty text is refused (text_empty)', kind_of('') === 'text_empty');
check('whitespace-only text is refused (text_empty)', kind_of(" \n\t \r\n ") === 'text_empty');
check('control-only text is refused (text_empty)', kind_of("\x01\x02") === 'text_empty');
check('max length is 2000 characters', TTSPROMPTS_MAX_CHARS === 2000);
check('2000 characters are accepted', kind_of(str_repeat('a', 2000)) === 'ok');
check('2001 characters are refused (text_too_long)', kind_of(str_repeat('a', 2001)) === 'text_too_long');
check('2000 multibyte characters are accepted (characters, not bytes)', kind_of(str_repeat('ñ', 2000)) === 'ok');
check('3000 characters that collapse to 2000 are accepted', kind_of(str_repeat('a ', 1000).str_repeat(' ', 1000)) === 'ok');
check('prepare returns the normalized text', ttsprompts_prepare_text(" a\n b ") === 'a b');

if (class_exists('Normalizer')) {
	$nfd = "cancio\u{301}n";
	check('NFD and NFC forms give the same key (intl)', ttsprompts_normalize_text($nfd) === "canción");
} else {
	echo "SKIP: intl not installed (NFC normalization)\n";
}
finish();
