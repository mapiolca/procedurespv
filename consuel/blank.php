<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'blank');
require __DIR__.'/bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formprojet.class.php';
require_once __DIR__.'/../class/pvconsuelpdf.class.php';

if (!$user->hasRight('procedurespv','consuel','write')) {
	accessforbidden();
}
$service = new PvConsuelBlank($db, $user);
$id = GETPOSTINT('id');
$action = GETPOST('action','aZ09');
$url = $root.'blank.php';
$target = GETPOSTINT('target');
$plant = max(0, GETPOSTINT('plant'));
$plants = array();
$project = new Project($db);
$ready = false;
if ($action && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !currentToken() || !hash_equals(currentToken(), GETPOST('token','alpha',2))
	|| GETPOSTINT('entitycheck',2) !== (int) $conf->entity)) {
	accessforbidden();
}
try {
	if ($action === 'create') {
		$id = $service->create(GETPOST('model','aZ09',2));
		header('Location: '.$url.'?id='.$id.($target > 0 ? '&target='.$target.'&plant='.$plant : ''));
		exit;
	}
	if ($id) {
		$saved = $service->read($id);
		$dossier = new Consuel($db);
		if ($dossier->fetch($id) <= 0 || $dossier->fk_project) {
			accessforbidden();
		}
		$model = $saved['model'];
		$def = PvConsuelForm::definition($model);
		$values = $saved['values'];
		$ready = true;
		if ($action) {
			if (!GETPOSTISSET('complete') || $saved['revision'] !== GETPOSTINT('revision',2)) {
				throw new RuntimeException('PVConflict');
			}
			$values = pvConsuelPosted($model, $values);
			if ($action === 'save') {
				$service->save($id, $saved['revision'], $values);
				pvConsuelPreferences($values);
				setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
				header('Location: '.$url.'?id='.$id.($target > 0 ? '&target='.$target.'&plant='.$plant : ''));
				exit;
			}
		}
		if ($target > 0) {
			if ($project->fetch($target) <= 0 || !Consuel::allowed($project, $user, true)) {
				accessforbidden();
			}
			restrictedArea($user, 'projet', $target, 'projet&project');
			// Match FormProjets, which disables unvalidated projects.
			if ((int) $project->status === 0) {
				$target = 0;
				$plant = 0;
				throw new RuntimeException('PVDraftProject');
			}
			$plants = PvConsuelSources::visiblePlants($db, $project, $user);
			if ($plant && !isset($plants[$plant])) {
				$plant = 0;
				if ($action === 'attach') {
					throw new RuntimeException('PVChoosePlant');
				}
			}
			if (count($plants) === 1) {
				$plant = (int) array_key_first($plants);
			}
		}
		if ($action === 'attach') {
			if (!$project->id || (!$plant && $plants)) {
				throw new RuntimeException($plants ? 'PVChoosePlant' : 'PVChooseProject');
			}
			$draft = new PvConsuelDraft($db, $project, $plant, $model);
			if ($draft->load()['id']) {
				throw new RuntimeException('PVAlreadyLinked');
			}
			$source = new PvConsuelSources($db, $project, $user);
			if ($plant) {
				$source->loadPlant($project, $user, $plant);
			}
			$source->loadCommercial($project, $user, $plant, count($plants) > 1);
			foreach (pvConsuelPreferences() as $item) {
				if ($item['type'] === 'installer') {
					$values = PvConsuelBlank::complete($model, $values, $item['specs']);
				}
			}
			$values = PvConsuelBlank::complete($model, $values, $source->suggestions($model, array(), $values));
			$roles = array();
			foreach ($source->products as $pid=>$item) {
				$roles[$pid] = $item['family'];
			}
			$selected = PvConsuelSources::recommendedFiles($source->files, $draft->preferences(array_keys($roles)));
			$documents = array();
			try {
				$documents = PvConsuelPdf::generate($project, $source, $model, $values, $roles, $langs);
			} catch (Throwable $e) {
				setEventMessages($langs->trans('PVGenerationError'), null, 'warnings');
			}
			$draft->save($project, $plant, $model, $user, $saved['revision'], $values, $source->files, $selected, false, $roles, $source, $documents, $id);
			pvConsuelPreferences($values);
			setEventMessages($langs->trans('PVLinked'), null, 'mesgs');
			header('Location: '.dol_buildpath('/procedurespv/project/consuel.php', 1).'?id='.$target.'&plant='.$plant.'&model='.$model.'&fromconsuel=1');
			exit;
		}
	}
} catch (Throwable $e) {
	$key = $e->getMessage();
	if ($key === 'PVAccess') {
		accessforbidden();
	}
	setEventMessages($langs->trans(in_array($key, array('PVConflict','PVInvalid','PVExceptionError','PVChoosePlant','PVChooseProject','PVDraftProject','PVAlreadyLinked','PVDatabase'), true) ? $key : 'PVFailure'), null, 'errors');
}
$form = new Form($db);
llxHeader('', $langs->trans('PVNew'), '', '', 0, 0, array('/procedurespv/js/consuel.js'), array('/procedurespv/js/consuel.css'));
if (!$ready) {
	print load_fiche_titre($langs->trans('PVNewConsuel'), '', 'fa-file-contract');
	print '<form method="post" action="'.$url.'"><input type="hidden" name="token" value="'.newToken().'">'
		.'<input type="hidden" name="action" value="create"><input type="hidden" name="entitycheck" value="'.(int) $conf->entity.'">';
	print '<table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('PVModel').'</th><th>'.$langs->trans('PVUse').'</th></tr>';
	foreach (PvConsuelForm::MODELS as $code=>$name) {
		print '<tr class="oddeven"><td><button class="button" type="submit" name="model" value="'.$code.'">'.$name.'</button></td><td>'.$langs->trans('PVUse'.$code).'</td></tr>';
	}
	print '</table></form>';
} else {
	$blankMode = true;
	$write = true;
	$export = $user->hasRight('procedurespv','consuel','export');
	$import = $user->hasRight('procedurespv','consuel','import');
	$protected = $canDownload = false;
	$availability = PvConsuelForm::availability();
	$source = (object) array('products'=>array(), 'values'=>array(), 'commercial'=>array(), 'inventorySource'=>'');
	$fileOptions = $selected = $roles = array();
	$object = $dossier;
	$inConsuel = true;
	pvConsuelBanner($dossier, 'worksheet', null, $saved);
	require __DIR__.'/../lib/worksheet.inc.php';
	print dol_get_fiche_end();
}
llxFooter();
$db->close();
