<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'list');
require __DIR__.'/bootstrap.inc.php';
$status = GETPOSTISSET('status') ? GETPOSTINT('status') : -1;
$search = trim(GETPOST('search','alphanohtml'));
$model = GETPOST('model','aZ09');
$year = GETPOSTINT('year');
$options = array(-1=>$langs->trans('All'));
foreach (Consuel::LABELS as $key=>$name) {
	$options[$key] = $langs->trans($name);
}
$rows = pvConsuelRows(0, 0, $status, $search);
$years = pvConsuelYears($rows);
if ($year) {
	$years[$year] = $year;
}
$rows = array_filter($rows, static function ($row) use ($year, $model) {
	return (!$year || (int) dol_print_date($row[0]->date_creation, '%Y') === $year)
		&& (!$model || $row[0]->form_code === $model);
});
$limit = min(1000, max(1, GETPOSTINT('limit') ?: $conf->liste_limit));
$page = max(0, min(GETPOSTINT('page'), (int) ceil(count($rows) / $limit) - 1));
$paged = array_slice($rows, $page * $limit, $limit);
$param = '&'.http_build_query(array('year'=>$year, 'status'=>$status, 'model'=>$model, 'search'=>$search));
$new = $user->hasRight('procedurespv','consuel','write') ? dolGetButtonTitle($langs->trans('PVNewConsuel'), '', 'fa fa-plus-circle', $root.'blank.php') : '';
$title = $langs->trans('PVConsuelList');
llxHeader('', $title);
print '<form method="get" action="'.$root.'list.php">';
print_barre_liste($title, $page, $root.'list.php', $param, '', '', '', count($paged), count($rows), 'fa-file-contract', 0, $new, '', $limit);
print '<div class="liste_titre center">';
print '<input class="flat minwidth300" name="search" value="'.dol_escape_htmltag($search).'" placeholder="'.$langs->trans('PVSearch').'"> ';
print $langs->trans('Status').' '.Form::selectarray('status', $options, $status).' ';
print $langs->trans('PVModel').' '.Form::selectarray('model', array(''=>$langs->trans('All')) + PvConsuelForm::MODELS, $model).' ';
print $langs->trans('PVYear').' '.Form::selectarray('year', $years, $year);
print ' <button class="button">'.$langs->trans('Search').'</button> <a href="'.$root.'list.php">'.$langs->trans('Reset').'</a></div>';
print pvConsuelTable($paged);
print '</form>';
llxFooter();
$db->close();
