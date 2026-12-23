<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
require_once __DIR__.'/../class/consuel.class.php';
require_once __DIR__.'/../class/pvconsuelsources.class.php';

/** Apply the same project/third-party policy on every entry point, including hooks. */
function pvConsuelRows(int $projectId = 0, int $plant = 0, int $status = -1): array
{
	global $db, $user, $langs, $conf;
	$langs->loadLangs(array('procedurespv@procedurespv', 'projects'));
	if (!isModEnabled('procedurespv') || !isModEnabled('project') || !empty($user->socid) || !$user->hasRight('procedurespv','consuel','read')) {
		return array();
	}
	$sql = 'SELECT c.rowid, f.fk_project, f.fk_plant FROM '.MAIN_DB_PREFIX.'pvproc_consuel c'
		.' INNER JOIN '.MAIN_DB_PREFIX.'pvproc_project_form f ON f.rowid=c.rowid AND f.entity=c.entity'
		.' WHERE c.entity='.(int) $conf->entity.($projectId ? ' AND f.fk_project='.$projectId : '')
		.($plant ? ' AND f.fk_plant='.$plant : '').($status >= 0 ? ' AND c.status='.$status : '').' ORDER BY c.rowid DESC';
	$res = $db->query($sql);
	if (!$res) {
		setEventMessages($langs->trans('PVDatabase'), null, 'errors');
		return array();
	}
	$rows = $projects = $plants = array();
	while ($row = $db->fetch_object($res)) {
		$id = (int) $row->fk_project;
		if (!isset($projects[$id])) {
			$project = new Project($db);
			$projects[$id] = ($project->fetch($id) > 0 && Consuel::allowed($project, $user)) ? $project : false;
		}
		if ($projects[$id] && $row->fk_plant) {
			try {
				$plants[$id] ??= PvConsuelSources::visiblePlants($db, $projects[$id], $user);
			} catch (RuntimeException $e) {
				$plants[$id] = array();
			}
			if (!isset($plants[$id][$row->fk_plant])) {
				continue;
			}
		}
		$item = new Consuel($db);
		if ($projects[$id] && $item->fetch((int) $row->rowid) > 0) {
			$rows[] = array($item, $projects[$id]);
		}
	}
	$db->free($res);
	return $rows;
}

function pvConsuelFiles(Consuel $item): string
{
	global $langs, $user;
	if (!$user->hasRight('procedurespv','consuel','export')) {
		return '';
	}
	$url = dol_buildpath('/procedurespv/consuel/file.php', 1).'?id='.$item->id.'&amp;kind=';
	$links = array();
	foreach (array('form'=>PvConsuelForm::MODELS[$item->form_code].' PDF','diagram'=>$langs->trans('PVDiagramLink'),'zip'=>'ZIP') as $kind=>$title) {
		$links[] = '<a href="'.$url.$kind.'">'.$title.'</a>';
	}
	return implode(' &nbsp;·&nbsp; ', $links);
}

function pvConsuelTable(array $rows): string
{
	global $langs;
	$out = '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre">';
	foreach (array('Ref','Project','PVModel','Status','PVGenerated') as $label) {
		$out .= '<th>'.$langs->trans($label).'</th>';
	}
	$out .= '</tr>';
	foreach ($rows as [$item,$project]) {
		$out .= '<tr class="oddeven"><td>'.$item->getNomUrl(1).'</td><td>'.$project->getNomUrl(1).'</td>'
			.'<td>'.PvConsuelForm::MODELS[$item->form_code].'</td><td>'.$item->getLibStatut(5).'</td><td>'.pvConsuelFiles($item).'</td></tr>';
	}
	if (!$rows) {
		$out .= '<tr><td class="opacitymedium" colspan="5">'.$langs->trans('None').'</td></tr>';
	}
	return $out.'</table></div>';
}
