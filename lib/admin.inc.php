<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if (!defined('DOL_DOCUMENT_ROOT') || !isset($section)) {
	exit;
}

/** @var Translate $langs */
/** @var User $user */
/** @var DoliDB $db */
/** @var Conf $conf */
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once __DIR__.'/../class/pvconsuelform.class.php';
require_once __DIR__.'/../core/modules/modProceduresPV.class.php';
if (empty($user->admin) || !empty($user->socid)) {
	accessforbidden();
}
$info = new modProceduresPV($db);
$root = dol_buildpath('/procedurespv/admin/', 1);
$canConfigure = isModEnabled('procedurespv') && $user->hasRight('procedurespv','consuel','configure');
$action = GETPOST('action', 'aZ09');
if ($section === 'setup') {
	require_once __DIR__.'/consuel_models.lib.php';
	require_once __DIR__.'/consuel.lib.php';
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
	$langs->loadLangs(array('bills','other'));
}
if ($section === 'setup' && !$action && GETPOSTISSET('specimen')) {
	$name = GETPOST('specimen', 'aZ09');
	if (!$canConfigure || !in_array($name, ModelePDFConsuel::MODELS, true)) {
		accessforbidden();
	}
	try {
		$model = ModelePDFConsuel::model($db, $name);
		$code = $model::CODE === 'diagram' ? 'a5' : $model::CODE;
		$values = PvConsuelForm::validate($code, array('client'=>'SPECIMEN', 'raccordement'=>'autoconso', 'cas_raccordement'=>'cas1'));
		$project = new Project($db);
		$project->ref = 'SPECIMEN';
		$pdf = $model->render($code, $values, $langs, $project, new PvConsuelSources($db, $project, $user));
		header('Content-Type: application/pdf');
		header('Content-Disposition: inline; filename="SPECIMEN-'.$name.'.pdf"');
		header('Cache-Control: private, no-store');
		echo $pdf;
		exit;
	} catch (Throwable $e) {
		setEventMessages($langs->trans('PVGenerationError'), null, 'errors');
	}
}
$ajaxAction = GETPOST('modelajax', 'aZ09', 1);
if ($ajaxAction || in_array($action, array('setmod','updateMask','set','del','setdoc','unsetdoc'), true)) {
	$post = $_SERVER['REQUEST_METHOD'] === 'POST';
	$method = $post ? 2 : 1;
	// Native setConstant/delConstant send a model name and a binary operation.
	$operations = array('setmod'=>'set', 'set'=>'set', 'del'=>'del', 'setdoc'=>'set', 'unsetdoc'=>'del');
	if (!$canConfigure || $section !== 'setup' || !currentToken()
		|| !hash_equals(currentToken(), GETPOST('token', 'alpha', $method))
		|| GETPOSTINT($ajaxAction ? 'entity' : 'entitycheck', $method) !== (int) $conf->entity
		|| ($ajaxAction && (!isset($operations[$ajaxAction]) || $operations[$ajaxAction] !== GETPOST('action', 'aZ09', 2)))
		|| (!$post && ($ajaxAction || $action === 'updateMask' || $_SERVER['REQUEST_METHOD'] !== 'GET'))) {
		if ($ajaxAction) {
			http_response_code(403);
			exit;
		}
		accessforbidden();
	}
	$name = GETPOST($ajaxAction ? 'name' : 'value', 'aZ09', $method);
	try {
		pvUpdateConsuelModel($db, (int) $conf->entity, $ajaxAction ?: $action, $name);
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	} catch (Throwable $e) {
		setEventMessages($langs->trans($e->getMessage() === 'PVNumberError' ? 'PVNumberError' : 'PVSetupError'), null, 'errors');
		if ($ajaxAction) {
			http_response_code(400);
			exit;
		}
	}
	if ($ajaxAction) {
		http_response_code(204);
		exit;
	}
	header('Location: '.$root.'setup.php');
	exit;
}
if ($action === 'templates') {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !currentToken() || !hash_equals(currentToken(), GETPOST('token', 'alpha', 2)) || $section !== 'setup' || !isModEnabled('procedurespv') || !$user->hasRight('procedurespv','consuel','configure')) {
		accessforbidden();
	}
	try {
		$file = $_FILES['selector'] ?? null;
		if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || filesize($file['tmp_name']) > 4194304) {
			throw new RuntimeException('PVTemplateError');
		}
		PvConsuelForm::templates((string) file_get_contents($file['tmp_name']));
		setEventMessages($langs->trans('PVInstalled'), null, 'mesgs');
		header('Location: '.$root.'setup.php');
		exit;
	} catch (Throwable $e) {
		setEventMessages($langs->trans('PVTemplateError'), null, 'errors');
	}
}
$tabs = array();
foreach (array('setup'=>'Setup','compatibility'=>'PVCompatibility','about'=>'About') as $key=>$label) {
	$tabs[] = array($root.$key.'.php', $langs->trans($label), $key);
}
$scripts = ($section === 'setup' && $canConfigure && !empty($conf->use_javascript_ajax)) ? array('/procedurespv/js/consuel-models.js') : array();
llxHeader('', $langs->trans('PVConsuel'), '', '', 0, 0, $scripts);
print load_fiche_titre($langs->trans('Module450009Name'), '<a href="'.DOL_URL_ROOT.'/admin/modules.php?search_keyword=procedurespv">'.$langs->trans('BackToModuleList').'</a>', $info->picto);
print dol_get_fiche_head($tabs, $section, $langs->trans('Module450009Name'), -1, $info->picto);
if ($section === 'setup') {
	require __DIR__.'/../admin/models.tpl.php';
	print '<p>'.$langs->trans('PVSetupHelp').'</p>';
	if (isModEnabled('procedurespv') && $user->hasRight('procedurespv','consuel','configure')) {
		print '<form method="post" enctype="multipart/form-data" action="'.$root.'setup.php">';
		print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="templates">';
		print '<input required type="file" name="selector" accept=".html"><button class="button">'.$langs->trans('PVInstall').'</button></form>';
	}
	print '<p>'.$langs->trans('PVSetupRights').'</p>';
} elseif ($section === 'compatibility') {
	print '<p>PHP '.dol_escape_htmltag(PHP_VERSION).' / Dolibarr '.dol_escape_htmltag(DOL_VERSION).' — '.$langs->trans('PVTarget').'</p>';
	print '<table class="noborder centpercent">';
	foreach (PvConsuelForm::availability() as $key=>$on) {
		print '<tr class="oddeven"><td>'.(PvConsuelForm::MODELS[$key] ?? $langs->trans($key)).'</td><td>';
		print dolGetBadge($langs->trans($on ? 'PVAvailable' : 'PVUnavailable'), '', $on ? 'status4' : 'status1');
		print '</td><td>'.($on ? '' : $langs->trans(isset(PvConsuelForm::MODELS[$key]) ? 'PVTemplateError' : $key.'Help')).'</td></tr>';
	}
	print '</table>';
} else {
	print '<p>'.dol_escape_htmltag($info->name.' '.$info->version.' — '.$info->editor_name).'</p>';
	print '<p>'.$langs->trans($info->description).'</p><p>'.$langs->trans('PVTarget').' • GPL-3.0-or-later</p>';
	print '<p>'.$langs->trans('PVSetupRights').'</p>';
}
print dol_get_fiche_end();
llxFooter();
$db->close();
