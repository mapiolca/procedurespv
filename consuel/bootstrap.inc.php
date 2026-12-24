<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY')) {
	exit;
}
// A bookmark or Agenda link can be opened from an unrelated top menu.
if (in_array(PV_CONSUEL_ENTRY, array('card','blank','index','list','stats','library'), true)) {
	$_GET['mainmenu'] ??= 'powerplantpv';
}
// FormFile opens the rename form with a read-only GET without a token since Dolibarr 24.
// Leave Dolibarr's normal protection in place for this view. The rename POST requires a token.
if (PV_CONSUEL_ENTRY !== 'card' || $_SERVER['REQUEST_METHOD'] !== 'GET'
	|| ($_GET['view'] ?? '') !== 'documents' || ($_GET['action'] ?? '') !== 'editfile') {
	define('CSRFCHECK_WITH_TOKEN', 1);
}
require is_file(__DIR__.'/../../main.inc.php') ? __DIR__.'/../../main.inc.php' : __DIR__.'/../../../main.inc.php';
require_once __DIR__.'/../lib/consuel.lib.php';
require_once __DIR__.'/../class/pvconsueldraft.class.php';
require_once __DIR__.'/../class/pvconsuelsources.class.php';
$langs->loadLangs(array('procedurespv@procedurespv','projects','products','admin','agenda','companies','orders','bills','propal','other'));
if (!isModEnabled('procedurespv') || !isModEnabled('powerplantpv') || !isModEnabled('project') || !empty($user->socid) || !$user->hasRight('procedurespv','consuel','read')
	|| (!$user->hasRight('projet','lire') && !$user->hasRight('projet','all','lire'))) {
	accessforbidden();
}
$root = dol_buildpath('/procedurespv/consuel/', 1);
if (in_array(PV_CONSUEL_ENTRY, array('index','list','blank','library','products','preview','stats','ziptown'), true)) {
	return;
}
$object = new Consuel($db);
$id = GETPOSTINT('id');
if ($id <= 0 || $object->fetch($id) <= 0) {
	accessforbidden();
}
$card = $root.'card.php?id='.$id;
if (!$object->fk_project) {
	if (!in_array(PV_CONSUEL_ENTRY, array('card','file'), true)) {
		accessforbidden();
	}
	try {
		$saved = (new PvConsuelBlank($db, $user))->read($id);
	} catch (Throwable $e) {
		accessforbidden();
	}
	$saved += array('roles'=>array(), 'files'=>array());
	$project = null;
	$worksheet = $root.'blank.php?id='.$id;
	return;
}
try {
	[$project, $source, $plants] = PvConsuelSources::forDossier($object, $user);
} catch (Throwable $e) {
	accessforbidden();
}
restrictedArea($user, 'projet', $object->fk_project, 'projet&project');
$object->socid = (int) $project->socid;
$worksheet = pvConsuelWorksheetUrl($object);
$draft = new PvConsuelDraft($db, $project, $object->fk_plant, $object->form_code);
$saved = $draft->load();
