<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY') || !in_array(PV_CONSUEL_ENTRY, array('list','stats'), true)) {
	exit;
}
require_once __DIR__.'/../lib/consuel_list.lib.php';

$stats = PV_CONSUEL_ENTRY === 'stats';
$contextpage = 'procedurespvconsuellist';
$url = $root.PV_CONSUEL_ENTRY.'.php';
$form = new Form($db);
$action = 'list';
$changingColumns = !$stats && $_SERVER['REQUEST_METHOD'] === 'POST' && GETPOST('formfilteraction', 'alphanohtml') === 'listafterchangingselectedfields';
if ($changingColumns) {
	require DOL_DOCUMENT_ROOT.'/core/actions_changeselectedfields.inc.php';
}

$clear = GETPOSTISSET('button_removefilter') || GETPOSTISSET('button_removefilter_x');
$filters = pvConsuelListFilters($clear);
[$sortfield, $sortorder] = pvConsuelListSort(GETPOST('sortfield','aZ09comma'), GETPOST('sortorder','aZ09comma'));
$limit = min(1000, max(1, GETPOSTINT('limit') ?: $conf->liste_limit));
$page = GETPOSTISSET('pageplusone') ? GETPOSTINT('pageplusone') - 1 : GETPOSTINT('page');
if ($stats || $clear || GETPOSTISSET('button_search') || GETPOSTISSET('button_search_x')) {
	$page = 0;
}

$left = !empty($conf->main_checkbox_left_column);
$arrayfields = pvConsuelListFields();
$selectedfields = $form->multiSelectArrayWithCheckbox('selectedfields', $arrayfields, $contextpage, $left);
foreach ($arrayfields as $key=>$column) {
	if (empty($column['checked']) && isset($column['filter'], $filters[$column['filter']])) {
		// Dropping a column clears its filter. Opening a filtered link must show the criterion.
		if ($changingColumns) {
			unset($filters[$column['filter']]);
		} else {
			$arrayfields[$key]['checked'] = 1;
		}
	}
}
if ($stats) {
	// Reuse the list preferences, but keep the column chooser on the list itself.
	$selectedfields = '';
	unset($arrayfields['documents']);
}
$columns = array_filter($arrayfields, static fn($column)=>!empty($column['checked']));
if (!$columns) {
	$columns['c.ref'] = $arrayfields['c.ref'];
}
if ($changingColumns && !isset($columns[$sortfield])) {
	$sortfield = isset($columns['c.date_creation']) ? 'c.date_creation' : 'c.ref';
	$sortorder = 'DESC';
}
$details = isset($columns['f.client']) || isset($columns['f.commune']);
$rows = pvConsuelRows(0, 0, $filters['search_status'] ?? -1, $filters['search_all'] ?? '', compact('filters','sortfield','sortorder','details'));
$years = pvConsuelYears($rows);
if (isset($filters['search_year'])) {
	$year = $filters['search_year'];
	$years[$year] = $year;
	$rows = array_filter($rows, static fn($row)=>(int) dol_print_date($row[0]->date_creation, '%Y') === $year);
}
// Count only accessible dossiers. The native pager needs to know if a further row exists.
$total = count($rows);
$page = max(0, min($page, (int) ceil($total / $limit) - 1));
$offset = $page * $limit;
$param = '&'.http_build_query($filters + array('limit'=>$limit));
$viewParams = $filters + compact('sortfield','sortorder','limit');
$buttons = pvConsuelListButtons($root, http_build_query($viewParams), $stats, $user->hasRight('procedurespv','consuel','write'));
$title = $langs->trans($stats ? 'PVConsuelStats' : 'PVConsuelList');
