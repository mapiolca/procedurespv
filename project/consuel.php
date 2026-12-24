<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

$_GET['mainmenu'] ??= 'powerplantpv';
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
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once __DIR__.'/../class/pvconsuelform.class.php';
require_once __DIR__.'/../class/pvconsuelsources.class.php';
require_once __DIR__.'/../class/pvconsueldraft.class.php';

require_once __DIR__.'/../lib/consuel.lib.php';
$id = GETPOSTINT('id');
$plant = max(0, GETPOSTINT('plant'));
$action = GETPOST('action','aZ09');
$model = GETPOST('model','aZ09');
$object = new Project($db);
if (!isModEnabled('procedurespv') || !isModEnabled('powerplantpv') || !isModEnabled('project') || !empty($user->socid) || $id <= 0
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
// Old project-tab bookmarks now point to the linked dossiers in the native overview.
$overview = DOL_URL_ROOT.'/projet/element.php?id='.$id.'&mainmenu=project#table_procedurespv_consuel';
if (!$posted && $model === '') {
	header('Location: '.$overview);
	exit;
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
	if (!$plant && count($plants) === 1 && !$posted && !GETPOSTISSET('plant')) {
		$plant = (int) array_key_first($plants);
	}
	if ($plant) {
		$source->loadPlant($object, $user, $plant);
	} elseif ($plants && $posted && !GETPOSTISSET('plant')) {
		accessforbidden();
	} else {
		$source->warnings[] = $plants ? 'PVChoosePlant' : 'PVAddress';
	}
	if ($plant || !$plants) {
		$source->loadCommercial($object, $user, $plant, count($plants) > 1);
	}
	$availability = PvConsuelForm::availability();
	if ($model && ($plant || !$plants || GETPOSTISSET('plant'))) {
		$def = PvConsuelForm::definition($model);
		$draft = new PvConsuelDraft($db, $object, $plant, $model);
		$saved = $draft->load();
		$dossier = new Consuel($db);
		if ($saved['id']) {
			if ($dossier->fetch($saved['id']) <= 0) {
				throw new RuntimeException('PVDatabase');
			}
			if (!Consuel::editable($dossier->status)) {
				$write = $import = false;
				if ($posted) {
					accessforbidden();
				}
			}
		} elseif ($posted) {
			accessforbidden();
		} elseif ($plants && !$plant) {
			throw new RuntimeException('PVChoosePlant');
		}
		$values = $saved['values'];
		$choices = $saved['revision'] ? $saved['files'] : PvConsuelSources::recommendedFiles($source->files, $draft->preferences(array_keys($source->products)));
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
		require_once __DIR__.'/../core/modules/procedurespv/modules_consuel.php';
		$enabledModels = ModelePDFConsuel::enabled($db);
		$canDownload = isset($enabledModels[$model], $enabledModels['diagram']) && (!$saved['id'] || Consuel::editable($dossier->status)) && $export && $availability['PVZip'] && $availability['PVEngine'] && $availability[$model];
		if ($posted) {
			if (GETPOSTINT('entitycheck', 2) !== (int) $conf->entity || GETPOSTINT('revision', 2) !== $saved['revision'] || !GETPOSTISSET('complete')) {
				$ready = false;
				throw new RuntimeException('PVConflict');
			}
			$values = pvConsuelPosted($model, $values);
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
			if ($action === 'save') {
				if ($protected) {
					throw new RuntimeException('PVProtected');
				}
				require_once __DIR__.'/../class/pvconsuelpdf.class.php';
				$documents = array();
				try {
					$documents = PvConsuelPdf::generate($object, $source, $model, $values, $roles, $langs);
				} catch (LengthException $e) {
					setEventMessages($langs->trans('PVTooLong', $langs->trans('PVQ'.$e->getMessage())), null, 'warnings');
				} catch (Throwable $e) {
					setEventMessages($langs->trans('PVGenerationError'), null, 'warnings');
				}
				$draft->save($object, $plant, $model, $user, $saved['revision'], $values, $source->files, $selected, GETPOST('reuse','aZ09',2) === 'remember', $roles, $source, $documents);
				setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
				header('Location: '.$url.'?id='.$id.'&plant='.$plant.'&model='.$model);
				exit;
			}
			if (!$canDownload) {
				accessforbidden();
			}
			require_once __DIR__.'/../class/pvconsuelpdf.class.php';
			require_once __DIR__.'/../class/pvconsuelrenderer.class.php';
			$files = PvConsuelPdf::generate($object, $source, $model, $values, $roles, $langs);
			$bytes = (new PvConsuelRenderer())->archive($source, $model, $values, $selected, $files);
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
	setEventMessages($langs->trans(in_array($message, array('PVLocked','PVChoosePlant','PVInvalid','PVExceptionError','PVProtected','PVZipError','PVDatabase','PVConflict','PVRequired','PVSize','PVPlantsError','PVTemplateError','PVDirectory'), true) ? $message : 'PVFailure'), null, 'errors');
}
if (!$ready || !$saved['id']) {
	header('Location: '.$overview);
	exit;
}
llxHeader('', $langs->trans('PVConsuel'), '', '', 0, 0, array('/procedurespv/js/consuel.js'), array('/procedurespv/js/consuel.css'));
pvConsuelBanner($dossier, 'worksheet', $object, $saved);
if ($write && ($source->model || !empty($source->values['cas_raccordement']))) {
	print '<p><strong>'.$langs->trans('PVSuggestion').'</strong> '.(PvConsuelForm::MODELS[$source->model] ?? '')
		.(!empty($source->values['cas_raccordement']) ? ' '.$langs->trans('PVDetail'.$source->values['cas_raccordement']) : '').'</p>';
}
foreach (array_unique($source->warnings) as $warning) {
	print '<div class="warning">'.$langs->trans($warning).'</div>';
}
require __DIR__.'/../lib/worksheet.inc.php';
print dol_get_fiche_end();
llxFooter();
$db->close();
