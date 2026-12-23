<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
global $db, $langs, $user, $linkedObjectBlock;
require_once __DIR__.'/../../lib/consuel.lib.php';
$langs->load('procedurespv@procedurespv');
$pvShown = false;
foreach ($linkedObjectBlock as $pvDossier) {
	$pvProject = new Project($db);
	if ($pvDossier instanceof Consuel && $pvProject->fetch($pvDossier->fk_project) > 0 && Consuel::allowed($pvProject, $user)) {
		if ($pvDossier->fk_plant) {
			try {
				if (!isset(PvConsuelSources::visiblePlants($db, $pvProject, $user)[$pvDossier->fk_plant])) {
					continue;
				}
			} catch (RuntimeException $exception) {
				continue;
			}
		}
		print '<tr class="oddeven"><td>'.$langs->trans('PVConsuel').'</td><td>'.$pvDossier->getNomUrl(1).'</td>';
		print '<td colspan="3">'.PvConsuelForm::MODELS[$pvDossier->form_code].'</td><td class="right">'.$pvDossier->getLibStatut(5).'</td><td></td></tr>';
		$pvShown = true;
	}
}
return $pvShown;
