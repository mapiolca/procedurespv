<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

define('CSRFCHECK_WITH_TOKEN', 1);
$loaded = 0;
if (file_exists(__DIR__.'/../../main.inc.php')) {
	$loaded = require __DIR__.'/../../main.inc.php';
} elseif (file_exists(__DIR__.'/../../../main.inc.php')) {
	$loaded = require __DIR__.'/../../../main.inc.php';
}
if (!$loaded) {
	die('Include of main fails');
}
/** @var Translate $langs */
/** @var User $user */
/** @var DoliDB $db */
/** @var Conf $conf */
$langs->loadLangs(array('procedurespv@procedurespv', 'projects', 'products', 'admin'));

require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/project.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once __DIR__.'/../class/pvconsuelform.class.php';
require_once __DIR__.'/../class/pvconsuelsources.class.php';
require_once __DIR__.'/../class/pvconsueldraft.class.php';

$id = GETPOSTINT('id');
$plant = max(0, GETPOSTINT('plant'));
$action = GETPOST('action','aZ09');
$model = GETPOST('model','aZ09');
$object = new Project($db);
if (!isModEnabled('procedurespv') || !isModEnabled('project') || !empty($user->socid) || $id <= 0
	|| !$user->hasRight('procedurespv','consuel','read') || (!$user->hasRight('projet','lire') && !$user->hasRight('projet','all','lire'))
	|| $object->fetch($id) <= 0 || (int) $object->entity !== (int) $conf->entity || $object->restrictedProjectArea($user, 'read') <= 0) {
	accessforbidden();
}
restrictedArea($user, 'projet', $id, 'projet&project');
$write = ($user->hasRight('projet','creer') || $user->hasRight('projet','all','creer')) && $user->hasRight('procedurespv','consuel','write') && $object->restrictedProjectArea($user, 'write') > 0;
$export = $user->hasRight('procedurespv','consuel','export');
$import = $write && $user->hasRight('procedurespv','consuel','import');
$posted = in_array($action, array('save','download'), true);
if ($posted && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !currentToken() || !hash_equals(currentToken(), GETPOST('token','alpha',2))
	|| ($action === 'save' && !$write) || ($action === 'download' && !$export))) {
	accessforbidden();
}
$url = dol_buildpath('/procedurespv/project/consuel.php', 1);
$form = new Form($db);
$ready = false;
$families = array();
foreach (PvConsuelForm::FAMILIES as $family) {
	$families[$family] = $langs->trans('PVF'.$family);
}
try {
	$source = new PvConsuelSources($db, $object, $user);
	$plants = $source->plants($object, $user);
	if (!$plant && count($plants) === 1 && !$posted) {
		$plant = (int) array_key_first($plants);
	}
	if ($plant) {
		$source->loadPlant($object, $user, $plant);
	} elseif ($plants && $posted) {
		accessforbidden();
	} else {
		$source->warnings[] = $plants ? 'PVChoosePlant' : 'PVAddress';
	}
	$model = $model ?: $source->model;
	$availability = PvConsuelForm::availability();
	$plantOptions = array();
	foreach ($plants as $pid=>$item) {
		$plantOptions[$pid] = $item->ref.' - '.$item->label;
	}
	if ($model && ($plant || !$plants)) {
		$def = PvConsuelForm::definition($model);
		$draft = new PvConsuelDraft($db, $object, $plant, $model);
		$saved = $draft->load();
		$values = $saved['revision'] ? $saved['values'] : $source->values;
		$choices = $saved['revision'] ? $saved['files'] : $draft->preferences(array_keys($source->products));
		$fileOptions = array();
		foreach ($source->files as $key=>$f) {
			$fileOptions[$key] = ($f['product'] > 0 ? $source->products[$f['product']]['name'] : $langs->trans($f['product'] < 0 ? 'PVProjectFiles' : 'PVLegal')).' / '.$f['name'];
		}
		$selected = array_values(array_intersect($choices, array_keys($fileOptions)));
		$protected = $saved['revision'] && count($choices) !== count($selected);
		if ($protected) {
			$source->warnings[] = 'PVProtected';
		}
		$roles = array();
		foreach ($source->products as $pid=>$line) {
			$roles[$pid] = $saved['roles'][$pid] ?? $line['family'];
		}
		$ready = true;
		$canDownload = $export && $availability['PVZip'] && $availability['PVEngine'] && $availability[$model];
		if ($posted) {
			if (GETPOSTINT('entitycheck', 2) !== (int) $conf->entity || GETPOSTINT('revision', 2) !== $saved['revision'] || !GETPOSTISSET('complete')) {
				$ready = false;
				throw new RuntimeException('PVConflict');
			}
			$values = array();
			foreach ($def['fields'] as $key=>$options) {
				$values[$key] = GETPOST('pv_'.$key, 'alphanohtml', 2);
			}
			$values['exception_case'] = GETPOST('exception_case', 'aZ09', 2);
			$values['exception_reason'] = GETPOST('exception_reason', 'alphanohtml', 2);
			$d = GETPOSTINT('pv_date_refday', 2);
			$m = GETPOSTINT('pv_date_refmonth', 2);
			$y = GETPOSTINT('pv_date_refyear', 2);
			$values['date_ref'] = ($d || $m || $y) ? sprintf('%02d/%02d/%04d', $d, $m, $y) : '';
			$selected = GETPOST('pdfs', 'array', 2);
			if (!is_array($selected)) {
				$selected = array();
			}
			foreach ($selected as $key) {
				if (!is_string($key) || !isset($fileOptions[$key])) {
					accessforbidden();
				}
			}
			$selected = array_values(array_unique($selected));
			foreach ($roles as $pid=>$role) {
				$roles[$pid] = GETPOST('role_'.$pid, 'aZ09', 2);
				if (!isset($families[$roles[$pid]])) {
					throw new RuntimeException('PVInvalid');
				}
			}
			$values = PvConsuelForm::validate($model, $values);
			if ($action === 'save') {
				if ($protected) {
					throw new RuntimeException('PVProtected');
				}
				$draft->save($object, $plant, $model, $user, $saved['revision'], $values, $source->files, $selected, GETPOST('reuse','aZ09',2) === 'remember', $roles);
				setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
				header('Location: '.$url.'?id='.$id.'&plant='.$plant.'&model='.$model);
				exit;
			}
			if (!$canDownload) {
				accessforbidden();
			}
			require_once __DIR__.'/../core/modules/procedurespv/doc/pdf_pvconsuel.modules.php';
			$pdf = new pdf_pvconsuel();
			$bytes = $pdf->archive($object, $source, $model, $values, $roles, $selected, $langs);
			header('Content-Type: application/zip');
			header('Cache-Control: private, no-store');
			header('X-Content-Type-Options: nosniff');
			header('Content-Disposition: attachment; filename="Consuel-'.$id.'-'.$model.'-projet.zip"');
			echo $bytes;
			exit;
		}
	}
} catch (LengthException $e) {
	setEventMessages($langs->trans('PVTooLong', $langs->trans('PVQ'.$e->getMessage())), null, 'errors');
} catch (Throwable $e) {
	$message = $e->getMessage();
	if ($message === 'PVAccess') {
		accessforbidden();
	}
	setEventMessages($langs->trans(in_array($message, array('PVInvalid','PVExceptionError','PVProtected','PVZipError','PVDatabase','PVConflict','PVRequired','PVSize','PVPlantsError','PVTemplateError','PVDirectory'), true) ? $message : 'PVFailure'), null, 'errors');
}
llxHeader('', $langs->trans('PVConsuel'), '', '', 0, 0, array('/procedurespv/js/consuel.js'));
$head = project_prepare_head($object);
print dol_get_fiche_head($head, 'pvconsuel', $langs->trans('Project'), -1, 'project');
dol_banner_tab($object, 'ref', '', 0, 'ref', 'ref');
if (isset($plantOptions, $source)) {
	print '<form method="get" action="'.$url.'"><input type="hidden" name="id" value="'.$id.'">';
	if ($plantOptions) {
		print $langs->trans('PVPlant').' '.Form::selectarray('plant', array(''=>'') + $plantOptions, $plant).' ';
	}
	print $langs->trans('PVModel').' '.Form::selectarray('model', array(''=>'') + PvConsuelForm::MODELS, $model);
	print ' <button class="button">'.$langs->trans('PVOpen').'</button></form>';
	print '<p>'.$langs->trans('PVModels').'</p>';
	foreach (array_unique($source->warnings) as $warning) {
		print '<div class="warning">'.$langs->trans($warning).'</div>';
	}
}
if ($ready) {
	require __DIR__.'/../lib/worksheet.inc.php';
}
print dol_get_fiche_end();
llxFooter();
$db->close();
