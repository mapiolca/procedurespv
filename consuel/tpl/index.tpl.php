<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY') || PV_CONSUEL_ENTRY !== 'index') {
	exit;
}

if (!$total) {
	startSimpleTable('PVDossiers', '', '', 0, 0);
	addSummaryTableLine(1, 0, 0, 0, 'NoRecordFound');
	finishSimpleTable();
	return;
}

print '<div class="fichecenter pvconsuel-home">';
if (!empty($conf->use_javascript_ajax)) {
	// A resized canvas must not impose its old minimum width on the native table.
	print '<style nonce="'.getNonce().'">
		.pvconsuel-charts table.noborder { table-layout: fixed; }
		.pvconsuel-home .badge-status { white-space: normal; }
	</style>';
	print '<div class="fichethirdleft pvconsuel-charts">';
	$graphWidth = getDolGlobalString('MAIN_JS_GRAPH') === 'jflot' ? 300 : '100%';
	foreach (array('status'=>'PVByStatus', 'model'=>'PVByModel') as $dimension=>$heading) {
		$series = array();
		foreach (array_filter($counts[$dimension]) as $key=>$count) {
			$label = $dimension === 'status' ? $langs->transnoentitiesnoconv(Consuel::LABELS[$key]) : PvConsuelForm::MODELS[$key];
			$series[] = array('label'=>$label, 'nb'=>$count);
		}
		$graphId = 'pvconsuel_'.$dimension;
		if (function_exists('getStatusPieChart')) {
			print getStatusPieChart($langs->trans($heading), $series, array('graphid'=>$graphId, 'width'=>$graphWidth, 'height'=>200, 'total'=>false));
		} else {
			// The shared dashboard helper was introduced after Dolibarr 24.
			require_once DOL_DOCUMENT_ROOT.'/core/class/dolgraph.class.php';
			$graph = new DolGraph();
			if (!$graph->isGraphKo()) {
				$graph->SetData(array_map(static fn($slice)=>array($slice['label'], $slice['nb']), $series));
				$graph->setShowLegend(2);
				$graph->setShowPercent(1);
				$graph->SetType(array('pie'));
				$graph->SetWidth($graphWidth);
				$graph->SetHeight(200);
				$graph->draw($graphId);
				startSimpleTable($heading);
				print '<tr class="nohover"><td class="center">'.$graph->show(0).'</td></tr>';
				finishSimpleTable(true);
			}
		}
	}
	print '</div><div class="fichetwothirdright">';
}

// Keep the counts and drill-down links usable without Javascript.
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('Status').'</th>';
foreach (PvConsuelForm::MODELS as $name) {
	print '<th class="right small nopaddingleftimp">'.str_replace('-', '&#8209;', $name).'</th>';
}
print '<th class="right">'.$langs->trans('Total').'</th></tr>';
foreach (array_filter($counts['status']) as $status=>$count) {
	print '<tr class="oddeven"><td>'.$langs->trans(Consuel::LABELS[$status]).'</td>';
	foreach ($counts['matrix'][$status] as $model=>$number) {
		print '<td class="right">'.pvConsuelCountLink($listUrl, $number, $status, $model).'</td>';
	}
	print '<td class="right bold">'.pvConsuelCountLink($listUrl, $count, $status).'</td></tr>';
}
print '<tr class="liste_total"><td>'.$langs->trans('Total').'</td>';
foreach ($counts['model'] as $model=>$count) {
	print '<td class="right">'.pvConsuelCountLink($listUrl, $count, null, $model).'</td>';
}
print '<td class="right">'.pvConsuelCountLink($listUrl, $total).'</td></tr></table></div><br>';

startSimpleTable('PVLatestConsuels', '', '', 1);
foreach (array_slice($rows, 0, $limit) as [$item,$project]) {
	print '<tr class="oddeven"><td><div class="nowraponall">'.pvConsuelReference($item).'</div>';
	print '<span class="small opacitymedium nowrap">'.PvConsuelForm::MODELS[$item->form_code].'</span>';
	if ($project) {
		print ' <span class="nowraponall">'.$project->getNomUrl(1).'</span>';
	} else {
		print ' &nbsp; '.img_picto($langs->trans('PVUnlinked'), 'fa-lock', 'class="opacitymedium"');
	}
	print '</td><td class="right">'.$item->getLibStatut(5).'<br>';
	print '<span class="small opacitymedium nowrap">'.dol_print_date($item->date_creation, 'day').'</span></td></tr>';
}
finishSimpleTable();
if (!empty($conf->use_javascript_ajax)) {
	print '</div>';
}
print '</div><div class="clearboth"></div>';
print pvConsuelDocumentScript();
