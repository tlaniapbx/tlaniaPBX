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
 * Página de «Mensajes de voz sintetizada»: lista, alta, edición y eliminación de mensajes, y el estado del
 * motor. Al enviar, ttsprompts_save() sintetiza el audio una vez y lo registra como grabación del sistema;
 * los errores se muestran en la página y el formulario conserva lo escrito. Toda salida se escapa.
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

$extdisplay = ctype_digit((string)$extdisplay) ? (string)$extdisplay : '';
$recording = null;
if ($extdisplay !== '') {
	$row = ttsprompts_get($extdisplay);
	if (!$row) {
		$extdisplay = '';
	} else {
		if ($error === null) {
			$description = $row['description'];
			$engine_id   = $row['engine'];
			$voice       = $row['voice'];
			$prompt_text = $row['prompt_text'];
			$post_dest   = $row['post_dest'];
		}
		$recording = function_exists('recordings_get') ? recordings_get($row['recording_id']) : null;
	}
}

$settings = ttsprompts_settings();
$engines = array();
foreach (TtsPromptsEngines::ids() as $id) {
	$engines[$id] = TtsPromptsEngines::get($id, $settings);
}
$current = isset($engines[$engine_id]) ? $engines[$engine_id] : reset($engines);
$voices = $current ? $current->voices() : array();
if ($voice === '' && $voices) {
	$voice = isset($voices['es_MX-claude-high']) ? 'es_MX-claude-high' : key($voices);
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

if ($error !== null) {
	echo "<div class='notification is-danger is-light' id='ttsprompts-error'>".$h(ttsprompts_error_message($error));
	if ($error->detail !== '' && in_array($error->kind, array('engine_failed', 'engine_empty', 'sox_failed'), true)) {
		echo "<br><small>".$h($error->detail)."</small>";
	}
	echo "</div>";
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
			<select name="engine" class="componentSelect" tabindex="<?php echo ++$tabindex; ?>">
<?php foreach ($engines as $id => $eng) { ?>
				<option value="<?php echo $h($id); ?>"<?php echo $current && $id === $current->id() ? ' selected' : ''; ?>><?php echo $h($eng->label()); ?></option>
<?php } ?>
			</select>
		</td>
	</tr>
	<tr>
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
	$engVoices = $eng->voices();
?>
	<tr>
		<td><?php echo $h($eng->label()); ?></td>
		<td><?php echo $why === null ? $h(__("Ready")) : $h(ttsprompts_error_message(new TtsPromptsError($why))); ?></td>
	</tr>
<?php if ($eng instanceof TtsPromptsPiperEngine) { ?>
	<tr><td><?php echo $h(__("Program")); ?></td><td><code><?php echo $h($eng->binary()); ?></code> <?php echo $h(is_executable($eng->binary()) ? __("found") : __("not found")); ?></td></tr>
	<tr><td><?php echo $h(__("Voices directory")); ?></td><td><code><?php echo $h($eng->voicesDir()); ?></code></td></tr>
<?php } ?>
	<tr>
		<td><?php echo $h(__("Voices")); ?></td>
		<td><?php echo $engVoices ? implode('<br>', array_map(function ($v) use ($h) { return $h($v['label']); }, $engVoices)) : $h(__("No voices installed")); ?></td>
	</tr>
<?php } ?>
	<tr><td><?php echo $h(__("Audio converter")); ?></td><td><code><?php echo $h($settings['sox_bin']); ?></code> <?php echo $h(is_executable($settings['sox_bin']) ? __("found") : __("not found")); ?></td></tr>
</table>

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
