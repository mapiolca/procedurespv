<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'stats');
require __DIR__.'/bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/dolgraph.class.php';

require_once __DIR__.'/../lib/consuel_list.lib.php';
[$rows, $filters, $years] = pvConsuelListData();
$buttons = pvConsuelListButtons($root, http_build_query($filters), true, $user->hasRight('procedurespv','consuel','write'));
$counts = array('status'=>array_fill_keys(array_keys(Consuel::LABELS), 0), 'model'=>array_fill_keys(array_keys(PvConsuelForm::MODELS), 0));
foreach ($rows as [$item]) {
	$counts['status'][$item->status]++;
	$counts['model'][$item->form_code]++;
}
$total = array_sum($counts['status']);
llxHeader('', $langs->trans('PVConsuelStats'));
print load_fiche_titre($langs->trans('PVConsuelStats'), $buttons, 'stats');
print '<form method="get" action="'.$root.'stats.php">';
pvConsuelListFilters($root.'stats.php', $filters, $years);
print '</form>';
print '<p class="opacitymedium">'.$langs->trans('PVStatsScope').'</p><div class="fichecenter">';
foreach ($counts as $dimension=>$distribution) {
	$byStatus = $dimension === 'status';
	$title = $langs->trans($byStatus ? 'PVByStatus' : 'PVByModel');
	print '<div class="'.($byStatus ? 'fichehalfleft' : 'fichehalfright').'">';
	print '<table class="noborder centpercent"><tr class="liste_titre"><th>'.$title.'</th><th class="right">'.$langs->trans('PVCount').'</th><th class="right">'.$langs->trans('PVShare').'</th></tr>';
	$data = array();
	foreach ($distribution as $key=>$count) {
		$label = $byStatus ? $langs->trans(Consuel::LABELS[$key]) : PvConsuelForm::MODELS[$key];
		if ($count) {
			$data[] = array($label, $count);
			$link = $root.'list.php?'.dol_escape_htmltag(http_build_query(array($dimension=>$key) + $filters));
			$label = '<a href="'.$link.'">'.$label.'</a>';
		}
		print '<tr class="oddeven"><td>'.$label.'</td><td class="right">'.$count.'</td>'
			.'<td class="right">'.($total ? price(100 * $count / $total, 0, $langs, 1, 0, 1).' %' : '—').'</td></tr>';
	}
	print '<tr class="liste_total"><td>'.$langs->trans('Total').'</td><td class="right">'.$total.'</td><td></td></tr></table>';
	$graph = new DolGraph();
	if ($data && !$graph->isGraphKo()) {
		$graph->SetData($data);
		$graph->SetType(array('pie'));
		$graph->setShowLegend(2);
		$graph->setHeight(250);
		$graph->draw('pvconsuel_'.$dimension);
		print $graph->show(0);
	}
	print '</div>';
}
print '</div><div class="clearboth"></div>';
llxFooter();
$db->close();
