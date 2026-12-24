<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once __DIR__.'/../class/pvconsuellibrary.class.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
require_once __DIR__.'/../class/consuel.class.php';
require_once __DIR__.'/../class/pvconsuelsources.class.php';

/** Apply the same project/third-party policy on every entry point, including hooks. */
function pvConsuelRows(int $projectId = 0, int $plant = 0, int $status = -1, string $search = ''): array
{
	global $db, $user, $langs, $conf;
	$langs->loadLangs(array('procedurespv@procedurespv', 'projects'));
	if (!isModEnabled('procedurespv') || !isModEnabled('powerplantpv') || !isModEnabled('project') || !empty($user->socid) || !$user->hasRight('procedurespv','consuel','read')) {
		return array();
	}
	$sql = 'SELECT c.rowid, c.fk_user_creat, f.fk_project, f.fk_plant'.($search !== '' ? ', f.answers' : '').' FROM '.MAIN_DB_PREFIX.'pvproc_consuel c'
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
		if ($search !== '') {
			$answers = json_decode($row->answers, true);
			$extra = array($answers['client'] ?? '', $answers['commune'] ?? '');
		}
		if (!$id) {
			$item = new Consuel($db);
			if ((int) $row->fk_user_creat === (int) $user->id && $item->fetch((int) $row->rowid) > 0
				&& ($search === '' || mb_stripos(implode(' ', array_merge($extra, array($item->ref,PvConsuelForm::MODELS[$item->form_code]))), $search) !== false)) {
				$rows[] = array($item, null);
			}
			continue;
		}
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
		if ($projects[$id] && $item->fetch((int) $row->rowid) > 0
			&& ($search === '' || mb_stripos(implode(' ', array_merge($extra, array($item->ref,PvConsuelForm::MODELS[$item->form_code], $projects[$id]->ref,$projects[$id]->title))), $search) !== false)) {
			$rows[] = array($item, $projects[$id]);
		}
	}
	$db->free($res);
	return $rows;
}

function pvConsuelFiles(Consuel $item): string
{
	global $langs, $user;
	if (!$item->fk_project || !$user->hasRight('procedurespv','consuel','export')) {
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
		$out .= '<tr class="oddeven"><td>'.$item->getNomUrl(1).'</td><td>'.($project ? $project->getNomUrl(1) : $langs->trans('PVUnlinked')).'</td>'
			.'<td>'.PvConsuelForm::MODELS[$item->form_code].'</td><td>'.$item->getLibStatut(5).'</td><td>'.pvConsuelFiles($item).'</td></tr>';
	}
	if (!$rows) {
		$out .= '<tr><td class="opacitymedium" colspan="5">'.$langs->trans('None').'</td></tr>';
	}
	return $out.'</table></div>';
}

function pvConsuelPosted(string $model, ?array &$submitted = null): array
{
	$values = array();
	foreach (PvConsuelForm::definition($model)['fields'] as $key=>$options) {
		$values[$key] = GETPOST('pv_'.$key, 'alphanohtml', 2);
	}
	$values['exception_case'] = GETPOST('exception_case', 'aZ09', 2);
	$values['exception_reason'] = GETPOST('exception_reason', 'alphanohtml', 2);
	$d = GETPOSTINT('pv_date_refday', 2);
	$m = GETPOSTINT('pv_date_refmonth', 2);
	$y = GETPOSTINT('pv_date_refyear', 2);
	$values['date_ref'] = ($d || $m || $y) ? sprintf('%02d/%02d/%04d', $d, $m, $y) : '';
	foreach (PvConsuelForm::PANEL as $name) {
		$values[$name] = GETPOST('pv_'.$name, 'alphanohtml', 2);
	}
	$submitted = $values;
	return PvConsuelForm::validate($model, $values);
}

function pvConsuelToolbar(): string
{
	global $langs, $user;
	$root = dol_buildpath('/procedurespv/consuel/', 1);
	$html = '<div class="tabsAction">';
	if ($user->hasRight('procedurespv','consuel','write')) {
		$html .= '<a class="butAction" href="'.$root.'blank.php">'.$langs->trans('PVNew').'</a>';
		$html .= '<a class="butAction" href="'.$root.'library.php">'.$langs->trans('PVLibrary').'</a>';
	}
	return $html.'<a class="butAction" href="'.$root.'list.php">'.$langs->trans('PVDossiers').'</a></div>';
}

/** Suggestions are optional. A saved worksheet remains usable if preferences are unavailable. */
function pvConsuelPreferences(?array $values = null): array
{
	global $db, $user, $langs;
	if (!$user->hasRight('procedurespv','consuel','write')) {
		return array();
	}
	try {
		$library = new PvConsuelLibrary($db, $user);
		if ($values === null) {
			return $library->entries();
		}
		$library->learnTown($values);
	} catch (Throwable $e) {
		setEventMessages($langs->trans('PVLibraryError'), null, 'warnings');
	}
	return array();
}
