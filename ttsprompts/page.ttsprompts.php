<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
/*
 * Página de «Mensajes de voz sintetizada»: lista, alta, edición y eliminación de mensajes, y el estado de los
 * motores. Al enviar, ttsprompts_save() sintetiza el audio una vez y lo registra como grabación del sistema;
 * los errores se muestran en la página y el formulario conserva lo escrito. Toda salida se escapa.
 *
 * Con view=elevenlabs muestra los «Ajustes de ElevenLabs» (clave, voz y modelo predeterminados, «Probar
 * conexión»). La clave nunca se imprime: el campo siempre llega vacío. La lista de voces de la cuenta solo se pide
 * en esos ajustes o cuando el formulario tiene elegido ElevenLabs, y nunca sin clave.
 *
 * Con view=import muestra «Importar mensajes del módulo anterior» (solo si la tabla del módulo tts tiene mensajes):
 * importar los elegidos con el motor y la voz que se elijan, y por cada mensaje importado quién apunta todavía al
 * mensaje viejo, con «Reapuntar destinos» y «Deshacer». Ninguna acción escribe en las tablas del módulo anterior.
 */
if (!defined('TLANIAPBX_IS_AUTH')) { die('No direct script access allowed'); }

$tabindex = 0;
$h = function ($s) {
	return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
};

$action      = isset($_POST['action'])        ? (string)$_POST['action']        : '';
$prompt_id   = isset($_POST['ttsprompt_id'])  ? (string)$_POST['ttsprompt_id']  : '';
$description = isset($_POST['description'])   ? (string)$_POST['description']   : '';
$engine_id   = isset($_POST['engine'])        ? (string)$_POST['engine']        : 'piper';
$voice       = isset($_POST['voice'])         ? (string)$_POST['voice']         : '';
$prompt_text = isset($_POST['prompt_text'])   ? (string)$_POST['prompt_text']   : '';
$post_dest   = isset($_POST['post_dest'])     ? (string)$_POST['post_dest']     : '';
if (isset($_POST['goto0']) && is_string($_POST['goto0']) && $_POST['goto0'] !== '' && isset($_POST[$_POST['goto0']])) {
	$post_dest = (string)$_POST[$_POST['goto0']];
}
$view        = isset($_REQUEST['view']) && in_array($_REQUEST['view'], array('elevenlabs', 'import'), true) ? (string)$_REQUEST['view'] : '';
$import_results = null;
$cloud_ok    = null;
$settingsUrl = 'config.php?display=ttsprompts&type='.urlencode((string)$type).'&view=elevenlabs';

$error = null;
switch ($action) {
	case 'add':
	case 'edit':
		try {
			$saved = ttsprompts_save($action === 'edit' ? $prompt_id : '', $description, $engine_id, $voice, $prompt_text, $post_dest);
			needreload();
			$_SESSION['msg'] = base64_encode(_dgettext('amp', $action === 'add' ? 'Item has been added' : 'Item has been saved'));
			$_SESSION['msgtype'] = 'success';
			$_SESSION['msgtstamp'] = time();
			$_REQUEST['extdisplay'] = (string)$saved;
			redirect_standard('extdisplay');
		} catch (TtsPromptsError $e) {
			$error = $e;
		}
		break;
	case 'switch':
		// cambio de motor en el formulario: se vuelve a dibujar con lo escrito y la voz predeterminada del motor nuevo
		$voice = '';
		break;
	case 'cloud_save':
		$view = 'elevenlabs';
		try {
			ttsprompts_cloud_save_settings(isset($_POST['el_key']) ? (string)$_POST['el_key'] : '', !empty($_POST['el_key_delete']),
				isset($_POST['el_voice']) ? (string)$_POST['el_voice'] : '', isset($_POST['el_model']) ? (string)$_POST['el_model'] : '');
			// con clave, se comprueba en ese momento: un error (clave inválida, sin red) se dice claro
			$checkError = ttsprompts_cloud_check();
			$_SESSION['msg'] = base64_encode($checkError === null ? __("The ElevenLabs settings were saved.")
				: sprintf(__("The ElevenLabs settings were saved, but ElevenLabs answered: %s Meanwhile Piper is used."), ttsprompts_error_message($checkError)));
			$_SESSION['msgtype'] = $checkError === null ? 'success' : 'warning';
			$_SESSION['msgtstamp'] = time();
			$_REQUEST['view'] = 'elevenlabs';
			redirect_standard('view');
		} catch (TtsPromptsError $e) {
			$error = $e;
		}
		break;
	case 'cloud_test':
		$view = 'elevenlabs';
		try {
			$typedKey = isset($_POST['el_key']) ? trim((string)$_POST['el_key']) : '';
			try {
				$count = TtsPromptsEngines::get('elevenlabs', ttsprompts_settings())->testConnection($typedKey);
			} catch (TtsPromptsError $e) {
				if ($typedKey === '') {
					ttsprompts_config_set('elevenlabs_check', $e->kind);   // la clave guardada falló
				}
				throw $e;
			}
			if ($typedKey === '') {
				ttsprompts_config_set('elevenlabs_check', 'ok');
			}
			$cloud_ok = $count === null ? __("Connection to ElevenLabs works.") : sprintf(__("Connection to ElevenLabs works: the account has %s voices."), $count);
		} catch (TtsPromptsError $e) {
			$error = $e;
		}
		break;
	case 'import':
		$view = 'import';
		$choice = isset($_POST['import_voice']) ? explode('|', (string)$_POST['import_voice'], 2) : array();
		$ids = isset($_POST['legacy_ids']) && is_array($_POST['legacy_ids']) ? array_values(array_filter($_POST['legacy_ids'], 'is_string')) : array();
		if (count($choice) !== 2 || !TtsPromptsEngines::has($choice[0])) {
			$error = new TtsPromptsError('engine_unknown');
		} elseif (!$ids) {
			$error = new TtsPromptsError('import_none');
		} else {
			$import_results = ttsprompts_import_legacy($ids, $choice[0], $choice[1]);
			if (in_array('imported', array_column($import_results, 'status'), true)) {
				needreload();
			}
		}
		break;
	case 'repoint':
	case 'repoint_undo':
		$view = 'import';
		try {
			if ($action === 'repoint') {
				ttsprompts_repoint($prompt_id);
			} else {
				ttsprompts_repoint_undo($prompt_id);
			}
			needreload();
			$_SESSION['msg'] = base64_encode($action === 'repoint' ? __("The destinations now point to the new message.") : __("The destinations point again to the message of the previous module."));
			$_SESSION['msgtype'] = 'success';
			$_SESSION['msgtstamp'] = time();
			$_REQUEST['view'] = 'import';
			redirect_standard('view');
		} catch (TtsPromptsError $e) {
			$error = $e;
		}
		break;
	case 'delete':
		try {
			ttsprompts_delete($prompt_id);
			needreload();
			$_SESSION['msg'] = base64_encode(_dgettext('amp', 'Item has been deleted'));
			$_SESSION['msgtype'] = 'warning';
			$_SESSION['msgtstamp'] = time();
			$_REQUEST['extdisplay'] = '';
			redirect_standard();
		} catch (TtsPromptsError $e) {
			$error = $e;
		}
		break;
}

$rnaventries = array();
foreach (ttsprompts_list() as $row) {
	$rnaventries[] = array($row['id'], $h($row['description']), '', '');
}
drawListMenu($rnaventries, $type, $display, $extdisplay);

$errorBox = function ($error) use ($h) {
	if ($error === null) {
		return;
	}
	echo "<div class='notification is-danger is-light' id='ttsprompts-error'>".$h(ttsprompts_error_message($error));
	if ($error->detail !== '' && in_array($error->kind, array('engine_failed', 'engine_empty', 'sox_failed'), true)) {
		echo "<br><small>".$h($error->detail)."</small>";
	}
	echo "</div>";
};
$settings = ttsprompts_settings();
$engines = array();
foreach (TtsPromptsEngines::ids() as $id) {
	$engines[$id] = TtsPromptsEngines::get($id, $settings);
}
$cloud = isset($engines['elevenlabs']) ? $engines['elevenlabs'] : null;

/* ---------------------------------------------------------------- Ajustes de ElevenLabs */
if ($view === 'elevenlabs' && $cloud) {
	$posted = $action === 'cloud_save' || $action === 'cloud_test';
	$cloudVoice = $posted && isset($_POST['el_voice']) ? (string)$_POST['el_voice'] : $cloud->defaultVoice();
	$cloudModel = $posted && isset($_POST['el_model']) ? (string)$_POST['el_model'] : $cloud->model();
	// solo con la clave del usuario se pide algo a ElevenLabs; sin clave, la lista fija de modelos
	$cloudVoices = $cloud->hasKey() ? $cloud->voices() : array();
	$voicesError = $cloud->voicesError();
	$cloudModels = $cloud->models();
	$modelsError = $cloud->modelsError();
	if (!in_array($cloudModel, $cloudModels, true) && ttsprompts_cloud_valid_model($cloudModel)) {
		$cloudModels[] = $cloudModel;   // el modelo guardado siempre aparece
	}
?>
<div class='content'>
<div class='is-flex'><h2><?php echo $h(__("ElevenLabs settings")); ?></h2></div>
<p><a href="config.php?display=ttsprompts&amp;type=<?php echo $h(urlencode((string)$type)); ?>"><?php echo $h(__("Back to messages")); ?></a></p>
<div class='notification is-warning is-light' id='ttsprompts-privacy'><?php echo $h(__("Privacy: the text of each message is sent to the ElevenLabs servers, outside this PBX, only when you save a message with this engine. Calls never use the internet. The ElevenLabs free plan does not allow commercial use: a company PBX needs a paid plan.")); ?></div>
<?php
	$errorBox($error);
	if ($cloud_ok !== null) {
		echo "<div class='notification is-success is-light' id='ttsprompts-cloud-ok'>".$h($cloud_ok)."</div>";
	}
	if ($voicesError !== null) {
		echo "<p id='ttsprompts-voices-error'>".$h(sprintf(__("The voice list could not be read: %s"), ttsprompts_error_message($voicesError)))."</p>";
	}
	if ($modelsError !== null) {
		echo "<p id='ttsprompts-models-error'>".$h(sprintf(__("The model list could not be read: %s The usual models are shown."), ttsprompts_error_message($modelsError)))."</p>";
	}
?>
<form name="ttsPromptsCloud" id="cloudform" method="post" autocomplete="off">
	<input type="hidden" name="view" value="elevenlabs">
	<table class='table is-narrow is-borderless'>
	<tr>
		<td><a href="#" class="info"><?php echo $h(__("API key")); ?>:<span><?php echo $h(__("Key of your ElevenLabs account. It is stored on this server in a file that only the PBX can read, and it is never shown again.")); ?></span></a></td>
		<td>
			<input type="password" name="el_key" class="input w100" autocomplete="new-password" placeholder="<?php echo $h($cloud->hasKey() ? __("Key saved") : __("No key saved")); ?>" value="">
			<br><small id="ttsprompts-key-state"><?php echo $h($cloud->hasKey() ? __("A key is saved. Leave it empty to keep it, or type another one to replace it.") : __("No key saved")); ?></small>
<?php if ($cloud->hasKey()) { ?>
			<br><label><input type="checkbox" name="el_key_delete" value="1"> <?php echo $h(__("Delete the saved key")); ?></label>
<?php } ?>
		</td>
	</tr>
	<tr>
		<td><a href="#" class="info"><?php echo $h(__("Default voice")); ?>:<span><?php echo $h(__("ID of your ElevenLabs voice (10 to 40 letters and digits), for new messages and for announcements, the directory and other packages. Pick one from your account or type it. Leave it empty to not use ElevenLabs.")); ?></span></a></td>
		<td>
			<input type="text" name="el_voice" class="input w100" list="ttsprompts-cloud-voices" maxlength="40" placeholder="<?php echo $h(__("Type the ID of your voice")); ?>" value="<?php echo $h($cloudVoice); ?>">
<?php if (trim($cloudVoice) === '') { ?>
			<br><small id="ttsprompts-no-voice"><?php echo $h(__("No voice: ElevenLabs is not used and announcements, the directory and other packages use Piper.")); ?></small>
<?php } ?>
			<datalist id="ttsprompts-cloud-voices">
<?php foreach ($cloudVoices as $id => $v) { ?>
				<option value="<?php echo $h($id); ?>"><?php echo $h($v['label']); ?></option>
<?php } ?>
			</datalist>
		</td>
	</tr>
	<tr>
		<td><a href="#" class="info"><?php echo $h(__("Model")); ?>:<span><?php echo $h(__("ElevenLabs model ID. When you change the model, a message is generated again the next time you save it.")); ?></span></a></td>
		<td>
			<select name="el_model" class="componentSelect">
<?php foreach ($cloudModels as $m) { ?>
				<option value="<?php echo $h($m); ?>"<?php echo $m === $cloudModel ? ' selected' : ''; ?>><?php echo $h($m); ?></option>
<?php } ?>
			</select>
			<br><small><?php echo $h(__("Eleven v4 (eleven_v4) does not support <break> pauses nor speed changes.")); ?></small>
		</td>
	</tr>
	</table>
	<button type="submit" class="button is-small is-rounded" name="action" value="cloud_save"><?php echo $h(__("Save settings")); ?></button>
	<button type="submit" class="button is-small is-rounded" name="action" value="cloud_test"><?php echo $h(__("Test connection")); ?></button>
</form>
<script>
<?php echo js_display_confirmation_toasts(); ?>
</script>
</div>
<?php
	return;
}

/* ---------------------------------------------------------------- Importar mensajes del módulo anterior */
if ($view === 'import') {
	$legacy = ttsprompts_legacy_list();
	$imported = ttsprompts_imported_map();
	$typeUrl = 'config.php?display=ttsprompts&type='.urlencode((string)$type);
	$cut = function ($s, $n) {
		$s = (string)$s;
		return function_exists('mb_strlen') && mb_strlen($s, 'UTF-8') > $n ? mb_substr($s, 0, $n, 'UTF-8').'…' : $s;
	};
	$usageList = function ($list) use ($h) {
		echo "<ul>";
		foreach ($list as $u) {
			echo "<li>".($u['edit_url'] !== '' ? "<a href=\"".$h($u['edit_url'])."\">".$h($u['description'])."</a>" : $h($u['description']));
			if (!$u['auto']) {
				echo " — <strong>".$h(__("Change it by hand"))."</strong>";
			}
			echo "</li>";
		}
		echo "</ul>";
	};
?>
<div class='content'>
<div class='is-flex'><h2><?php echo $h(__("Import messages from the previous module")); ?></h2></div>
<p><a href="<?php echo $h($typeUrl); ?>"><?php echo $h(__("Back to messages")); ?></a></p>
<p><?php echo $h(__("Each selected message is generated again with the engine and voice you choose and saved as a new synthesized voice message, with the same destination after playback. The previous module, its messages and the destinations that point to them are not changed nor deleted.")); ?></p>
<?php
	$errorBox($error);
	if ($import_results !== null) {
		$labels = array('imported' => __("Imported"), 'skipped' => __("Already imported"), 'failed' => __("Failed"));
		echo "<table class='table is-narrow' id='ttsprompts-import-results'>";
		foreach ($import_results as $r) {
			echo "<tr><td>".$h($r['description'] !== '' ? $r['description'] : '#'.$r['legacy_id'])."</td><td>".$h($labels[$r['status']]);
			if ($r['id']) {
				echo " — <a href=\"".$h($typeUrl.'&extdisplay='.(int)$r['id'])."\">".$h(__("Open the new message"))."</a>";
			}
			if ($r['error']) {
				echo ": ".$h(ttsprompts_error_message($r['error']));
			}
			echo "</td></tr>";
		}
		echo "</table>";
	}
	if (!$legacy) {
		echo "<p id='ttsprompts-import-none'>".$h(__("There are no messages from the previous module."))."</p>";
	} else {
		// motor y voz: «motor|voz»; de ElevenLabs solo la voz predeterminada (sin pedir la lista a la API)
		$voiceOptions = array();
		foreach ($engines as $id => $eng) {
			if ($eng instanceof TtsPromptsElevenLabsEngine) {
				if ($eng->available() === null && $eng->defaultVoice() !== '') {
					$voiceOptions[$id.'|'.$eng->defaultVoice()] = $eng->label().' — '.$eng->defaultVoice();
				}
				continue;
			}
			foreach ($eng->voices() as $vid => $v) {
				$voiceOptions[$id.'|'.$vid] = $eng->label().' — '.$v['label'];
			}
		}
		$piperDefault = isset($engines['piper']) ? 'piper|'.ttsprompts_default_voice($engines['piper']->voices()) : '';
		$selected = isset($voiceOptions[$piperDefault]) ? $piperDefault : key($voiceOptions);
		if (isset($_POST['import_voice']) && isset($voiceOptions[(string)$_POST['import_voice']])) {
			$selected = (string)$_POST['import_voice'];
		}
?>
<form name="ttsPromptsImport" id="importform" method="post">
	<input type="hidden" name="view" value="import">
	<table class='table is-narrow' id='ttsprompts-import'>
	<tr><th></th><th><?php echo $h(__("Description")); ?></th><th><?php echo $h(__("Text")); ?></th><th><?php echo $h(__("Previous engine")); ?></th><th><?php echo $h(__("Destination after playback")); ?></th></tr>
<?php foreach ($legacy as $row) {
		$lid = (int)$row['tts_id'];
?>
	<tr>
		<td><?php if (isset($imported[$lid])) {
			echo $h(__("Already imported"))." — <a href=\"".$h($typeUrl.'&extdisplay='.(int)$imported[$lid]['id'])."\">".$h($imported[$lid]['description'])."</a>";
		} else { ?><input type="checkbox" name="legacy_ids[]" value="<?php echo $lid; ?>"><?php } ?></td>
		<td><?php echo $h($row['tts_description']); ?></td>
		<td><small><?php echo $h($cut($row['tts_text'], 200)); ?></small></td>
		<td><code><?php echo $h($row['tts_engine']); ?></code></td>
		<td><code><?php echo $h($row['dest']); ?></code></td>
	</tr>
<?php } ?>
	</table>
	<p><?php echo $h(__("Engine and voice")); ?>:
		<select name="import_voice" class="componentSelect">
<?php foreach ($voiceOptions as $value => $label) { ?>
			<option value="<?php echo $h($value); ?>"<?php echo $value === $selected ? ' selected' : ''; ?>><?php echo $h($label); ?></option>
<?php } ?>
		</select>
	</p>
	<button type="submit" class="button is-small is-rounded" name="action" value="import"><?php echo $h(__("Import selected")); ?></button>
</form>
<?php
	}
	if ($imported) {
?>
<h5><?php echo $h(__("Re-point destinations")); ?></h5>
<p><?php echo $h(__("Calls keep going to the message of the previous module until the destinations that point to it are changed. «Re-point destinations» changes them to the new message and «Undo» puts them back. After either one, press «Apply Changes».")); ?></p>
<?php
		foreach ($imported as $lid => $irow) {
			$moved = ttsprompts_repoint_state($irow);
			$usage = ttsprompts_legacy_get($lid) ? ttsprompts_legacy_usage($lid) : null;
			echo "<div class='box' id='ttsprompts-repoint-".(int)$irow['id']."'><p><strong>".$h($irow['description'])."</strong> <code>".$h(ttsprompts_legacy_dest($lid))."</code> → <code>".$h('app-ttsprompts,'.(int)$irow['id'].',1')."</code></p>";
			if ($usage === null) {
				echo "<p>".$h(__("The message of the previous module no longer exists."))."</p>";
			} elseif ($usage) {
				echo "<p>".$h(__("Still pointing to the message of the previous module:"))."</p>";
				$usageList($usage);
			} else {
				echo "<p>".$h(__("Nothing points to the message of the previous module."))."</p>";
			}
			if ($moved) {
				echo "<p>".$h(__("Re-pointed to the new message:"))."</p>";
				$usageList($moved);
			}
			echo "<form method=\"post\"><input type=\"hidden\" name=\"view\" value=\"import\"><input type=\"hidden\" name=\"ttsprompt_id\" value=\"".(int)$irow['id']."\">";
			if ($moved) {
				echo "<button type=\"submit\" class=\"button is-small is-rounded\" name=\"action\" value=\"repoint_undo\">".$h(__("Undo"))."</button>";
			} elseif ($usage && in_array(true, array_column($usage, 'auto'), true)) {
				echo "<button type=\"submit\" class=\"button is-small is-rounded\" name=\"action\" value=\"repoint\">".$h(__("Re-point destinations"))."</button>";
			}
			echo "</form></div>";
		}
	}
?>
<script>
<?php echo js_display_confirmation_toasts(); ?>
</script>
</div>
<?php
	return;
}

/* ---------------------------------------------------------------- mensajes */
$extdisplay = ctype_digit((string)$extdisplay) ? (string)$extdisplay : '';
$recording = null;
if ($extdisplay !== '') {
	$row = ttsprompts_get($extdisplay);
	if (!$row) {
		$extdisplay = '';
	} else {
		if ($error === null && $action !== 'switch') {
			$description = $row['description'];
			$engine_id   = $row['engine'];
			// una voz de Piper retirada se muestra (y se regenera) con su reemplazo
			$voice       = $row['engine'] === 'piper' ? TtsPromptsPiperEngine::currentVoice($row['voice']) : $row['voice'];
			$prompt_text = $row['prompt_text'];
			$post_dest   = $row['post_dest'];
		}
		$recording = function_exists('recordings_get') ? recordings_get($row['recording_id']) : null;
	}
}

$current = isset($engines[$engine_id]) ? $engines[$engine_id] : reset($engines);
$isCloud = $current instanceof TtsPromptsElevenLabsEngine;
// ElevenLabs: la lista de voces solo se pide con clave y con ese motor elegido
$voices = $current && (!$isCloud || $current->available() === null) ? $current->voices() : array();
if ($voice === '' && $isCloud) {
	$voice = $current->defaultVoice();
} elseif ($voice === '' && $voices) {
	$voice = ttsprompts_default_voice($voices);
}
?>

<div class='content'>
<?php
$helptext = __("Writes a text as speech once, when you save it, with a speech engine installed on this server. The audio is registered as a system recording, played back to the caller, and then the call goes to the destination you choose. No speech is synthesized during calls.");
echo "<div class='is-flex'><h2>";
echo $extdisplay !== '' ? $h(__("Edit Synthesized Voice Message").': '.$description) : $h(__("Add Synthesized Voice Message"));
echo "</h2><div class=\"infohelp\">?<span style=\"display:none;\">".$h($helptext)."</span></div></div>";

if ($extdisplay !== '') {
	$usage_list = framework_display_destination_usage(ttsprompts_getdest($extdisplay));
	if (!empty($usage_list)) {
		echo ipbx_usage_info($usage_list['text'], $usage_list['tooltip']);
	}
}

$errorBox($error);
$legacyRows = ttsprompts_legacy_list();
if ($legacyRows) {
	echo "<div class='notification is-info is-light' id='ttsprompts-import-link'>".$h(sprintf(__("The previous Text to Speech module has %s messages."), count($legacyRows)))
		." <a href=\"config.php?display=ttsprompts&amp;type=".$h(urlencode((string)$type))."&amp;view=import\">".$h(__("Import messages from the previous module"))."</a></div>";
}
?>
<form name="editTtsPrompt" id="mainform" method="post" onsubmit="return checkTtsPrompt(this);">
	<input type="hidden" name="extdisplay" value="<?php echo $h($extdisplay); ?>">
	<input type="hidden" name="ttsprompt_id" value="<?php echo $h($extdisplay); ?>">
	<input type="hidden" name="action" value="<?php echo $extdisplay !== '' ? 'edit' : 'add'; ?>">
	<table class='table is-narrow is-borderless'>
	<tr><td colspan="2"><h5><?php echo $h(_dgettext('amp', 'General Settings')); ?></h5></td></tr>
	<tr>
		<td><a href="#" class="info"><?php echo $h(__("Description")); ?>:<span><?php echo $h(__("The name of this message. It is also the name of its system recording.")); ?></span></a></td>
		<td><input type="text" class='input w100' name="description" maxlength="100" value="<?php echo $h($description); ?>" autofocus tabindex="<?php echo ++$tabindex; ?>"></td>
	</tr>
	<tr>
		<td><a href="#" class="info"><?php echo $h(__("Engine")); ?>:<span><?php echo $h(__("Speech engine that generates the audio.")); ?></span></a></td>
		<td>
			<select name="engine" class="componentSelect" tabindex="<?php echo ++$tabindex; ?>" onchange="this.form.elements['action'].value = 'switch'; this.form.submit();">
<?php foreach ($engines as $id => $eng) { ?>
				<option value="<?php echo $h($id); ?>"<?php echo $current && $id === $current->id() ? ' selected' : ''; ?>><?php echo $h($eng->label()); ?></option>
<?php } ?>
			</select>
<?php if ($isCloud) { ?>
			<br><small><?php echo $h(__("The text is sent to ElevenLabs, outside this PBX, when you save.")); ?> <a href="<?php echo $h($settingsUrl); ?>"><?php echo $h(__("ElevenLabs settings")); ?></a></small>
<?php } ?>
		</td>
	</tr>
	<tr>
<?php if ($isCloud) { ?>
		<td><a href="#" class="info"><?php echo $h(__("Voice")); ?>:<span><?php echo $h(__("ElevenLabs voice ID: pick one from your account or type it by hand.")); ?></span></a></td>
		<td>
			<input type="text" class="input w100" name="voice" list="ttsprompts-cloud-voices" maxlength="40" value="<?php echo $h($voice); ?>" tabindex="<?php echo ++$tabindex; ?>">
			<datalist id="ttsprompts-cloud-voices">
<?php foreach ($voices as $id => $v) { ?>
				<option value="<?php echo $h($id); ?>"><?php echo $h($v['label']); ?></option>
<?php } ?>
			</datalist>
<?php if ($current->voicesError() !== null) { ?>
			<br><small><?php echo $h(sprintf(__("The voice list could not be read: %s"), ttsprompts_error_message($current->voicesError()))); ?></small>
<?php } ?>
		</td>
<?php } else { ?>
		<td><a href="#" class="info"><?php echo $h(__("Voice")); ?>:<span><?php echo $h(__("Voices installed on this server for the selected engine.")); ?></span></a></td>
		<td>
			<select name="voice" class="componentSelect" tabindex="<?php echo ++$tabindex; ?>">
<?php if (!$voices) { ?>
				<option value=""><?php echo $h(__("No voices installed")); ?></option>
<?php } foreach ($voices as $id => $v) { ?>
				<option value="<?php echo $h($id); ?>"<?php echo $id === $voice ? ' selected' : ''; ?>><?php echo $h($v['label']); ?></option>
<?php } ?>
			</select>
		</td>
<?php } ?>
	</tr>
	<tr>
		<td><a href="#" class="info"><?php echo $h(__("Text")); ?>:<span><?php echo $h(sprintf(__("Text to be spoken, up to %s characters. Line breaks and repeated spaces are joined into one space."), TTSPROMPTS_MAX_CHARS)); ?></span></a></td>
		<td><textarea name="prompt_text" class="textarea" rows="5" tabindex="<?php echo ++$tabindex; ?>"><?php echo $h($prompt_text); ?></textarea></td>
	</tr>
<?php if ($recording) { ?>
	<tr>
		<td><?php echo $h(__("System recording")); ?>:</td>
		<td><a href="config.php?display=recordings&amp;action=edit&amp;id=<?php echo $h(urlencode((string)$recording['id'])); ?>"><?php echo $h($recording['displayname']); ?></a> <code><?php echo $h($recording['filename']); ?></code></td>
	</tr>
<?php } ?>
	<tr>
		<td colspan="2"><br><h5><?php echo $h(__("Destination after playback")); ?></h5></td>
	</tr>
<?php echo drawselects($post_dest, 0); ?>
	</table>
</form>

<h5><?php echo $h(__("Engine status")); ?></h5>
<table class='table is-narrow is-borderless' id='ttsprompts-status'>
<?php foreach ($engines as $id => $eng) {
	$why = $eng->available();
	$state = $why === null ? __("Ready") : ttsprompts_error_message(new TtsPromptsError($why));
	if ($why === null && $eng instanceof TtsPromptsElevenLabsEngine) {
		// sin llamadas a la API: lo guardado y el resultado de la última comprobación
		$check = ttsprompts_config_all()['elevenlabs_check'];
		if ($eng->defaultVoice() === '') {
			$state = __("A key is saved, but no voice: ElevenLabs is not used (Piper is used).");
		} elseif ($check !== '' && $check !== 'ok') {
			$state = sprintf(__("The last check failed: %s Piper is used."), ttsprompts_error_message(new TtsPromptsError($check)));
		}
	}
?>
	<tr>
		<td><?php echo $h($eng->label()); ?></td>
		<td id="ttsprompts-state-<?php echo $h($id); ?>"><?php echo $h($state); ?></td>
	</tr>
<?php if ($eng instanceof TtsPromptsElevenLabsEngine) { ?>
	<tr><td><?php echo $h(__("API key")); ?></td><td><?php echo $h($eng->hasKey() ? __("A key is saved") : __("No key saved")); ?> — <a href="<?php echo $h($settingsUrl); ?>"><?php echo $h(__("ElevenLabs settings")); ?></a></td></tr>
	<tr><td><?php echo $h(__("Model")); ?></td><td><code><?php echo $h($eng->model()); ?></code></td></tr>
	<tr><td><?php echo $h(__("Default voice")); ?></td><td><?php echo $eng->defaultVoice() === '' ? $h(__("(no voice)")) : '<code>'.$h($eng->defaultVoice()).'</code>'; ?></td></tr>
<?php continue; } ?>
<?php if ($eng instanceof TtsPromptsPiperEngine) { ?>
	<tr><td><?php echo $h(__("Program")); ?></td><td><code><?php echo $h($eng->binary()); ?></code> <?php echo $h(is_executable($eng->binary()) ? __("found") : __("not found")); ?></td></tr>
	<tr><td><?php echo $h(__("Voices directory")); ?></td><td><code><?php echo $h($eng->voicesDir()); ?></code></td></tr>
<?php } ?>
	<tr>
		<td><?php echo $h(__("Voices")); ?></td>
		<td><?php $engVoices = $eng->voices(); echo $engVoices ? implode('<br>', array_map(function ($v) use ($h) { return $h($v['label']); }, $engVoices)) : $h(__("No voices installed")); ?></td>
	</tr>
<?php } ?>
	<tr><td><?php echo $h(__("Audio converter")); ?></td><td><code><?php echo $h($settings['sox_bin']); ?></code> <?php echo $h(is_executable($settings['sox_bin']) ? __("found") : __("not found")); ?></td></tr>
</table>
<p><small><?php echo sprintf($h(__("The Piper program, its voices directory, the sox program and the time limit are changed in %s, section \"%s\".")),
	'<a href="config.php?display=advancedsettings">'.$h(__("Advanced Settings")).'</a>', $h(__("Synthesized Voice Messages"))); ?></small></p>

<script>
function checkTtsPrompt(theForm) {
	var msgInvalidDescription = <?php echo json_encode(__("Please write a description."), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
	var msgInvalidText = <?php echo json_encode(__("Please write the text of the message."), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

	setDestinations(theForm, '_post_dest');

	defaultEmptyOK = false;
	if (isEmpty(theForm.description.value)) {
		$.LoadingOverlay('hide');
		return warnInvalid(theForm.description, msgInvalidDescription);
	}
	if (isEmpty(theForm.prompt_text.value)) {
		$.LoadingOverlay('hide');
		return warnInvalid(theForm.prompt_text, msgInvalidText);
	}
	if (!validateDestinations(theForm, 1, true)) {
		$.LoadingOverlay('hide');
		return false;
	}
	$.LoadingOverlay('show');
	return true;
}
<?php echo js_display_confirmation_toasts(); ?>
</script>
</div>
<?php echo form_action_bar($extdisplay); ?>
