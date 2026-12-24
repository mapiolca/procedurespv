<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY')) {
	exit;
}
define('CSRFCHECK_WITH_TOKEN', 1);
require is_file(__DIR__.'/../../main.inc.php') ? __DIR__.'/../../main.inc.php' : __DIR__.'/../../../main.inc.php';
require_once __DIR__.'/../lib/consuel.lib.php';
require_once __DIR__.'/../class/pvconsueldraft.class.php';
require_once __DIR__.'/../class/pvconsuelsources.class.php';
$langs->loadLangs(array('procedurespv@procedurespv','projects','products','admin'));
if (!isModEnabled('procedurespv') || !isModEnabled('powerplantpv') || !isModEnabled('project') || !empty($user->socid) || !$user->hasRight('procedurespv','consuel','read')
	|| (!$user->hasRight('projet','lire') && !$user->hasRight('projet','all','lire'))) {
	accessforbidden();
}
$root = dol_buildpath('/procedurespv/consuel/', 1);
if (in_array(PV_CONSUEL_ENTRY, array('list','blank','library','preview'), true)) {
	return;
}
$object = new Consuel($db);
$project = new Project($db);
$id = GETPOSTINT('id');
if ($id <= 0 || $object->fetch($id) <= 0 || $project->fetch($object->fk_project) <= 0 || !Consuel::allowed($project, $user)) {
	accessforbidden();
}
restrictedArea($user, 'projet', $object->fk_project, 'projet&project');
$card = $root.'card.php?id='.$id;
$worksheet = dol_buildpath('/procedurespv/project/consuel.php', 1).'?id='.$object->fk_project.'&plant='.$object->fk_plant.'&model='.$object->form_code;
$draft = new PvConsuelDraft($db, $project, $object->fk_plant, $object->form_code);
$saved = $draft->load();
try {
	$source = new PvConsuelSources($db, $project, $user);
	$plants = $source->plants($project, $user);
	if ($object->fk_plant) {
		$source->loadPlant($project, $user, $object->fk_plant);
	}
	$source->loadCommercial($project, $user, $object->fk_plant, count($plants) > 1);
} catch (Throwable $e) {
	accessforbidden();
}
