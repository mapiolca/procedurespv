<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('DOL_DOCUMENT_ROOT') || empty($ready)) {
	exit;
}
$library = $write ? pvConsuelPreferences() : array();
$encode = static fn($data)=>dol_escape_htmltag(json_encode($data, JSON_THROW_ON_ERROR | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_TAG));
if ($write) {
	print '<div class="pvtools" data-library="'.$encode(array_values($library)).'" data-source="'.$encode($suggestions).'">';
	if (!$blankMode) {
		print '<button class="button" type="button" id="pvsource">'.$langs->trans('PVRefresh').'</button> ';
	}
	foreach ($library as $entry) {
		if ($entry['type'] === 'installer') {
			print '<button type="button" class="button" id="pvinstaller">'.$langs->trans('PVInstaller').'</button>';
		}
	}
	if (!empty($conf->use_javascript_ajax) && PvConsuelProducts::allowed($user)) {
		require_once DOL_DOCUMENT_ROOT.'/core/lib/ajax.lib.php';
		print '<div class="marginbottomonly margintoponly"><label for="search_pvproduct">'.$langs->trans('Product').'</label> ';
		print '<input class="flat minwidth250 maxwidthonsmartphone" id="search_pvproduct" name="search_pvproduct" autocomplete="off" placeholder="'.$langs->trans('PVProductSearch').'">';
		print '<input type="hidden" id="pvproductdata">';
		print ajax_autocompleter('', 'pvproduct', dol_buildpath('/procedurespv/consuel/products.php', 1),
			'model='.$model.'&entitycheck='.(int) $conf->entity, 2, 0,
			array('update'=>array('pvproductdata'=>'productdata'), 'noresultlabel'=>$langs->trans('NoRecordFound')));
		print ' <button type="button" class="button" id="pvuseproduct" data-conflict="'.dol_escape_htmltag($langs->transnoentities('PVProductConflict')).'" disabled>'.$langs->trans('PVFill').'</button>';
		print '<div id="pvproductinfo" hidden><a target="_blank" rel="noopener">'.$langs->trans('PVProductDetails').'</a> · ';
		print '<span data-empty="'.dol_escape_htmltag($langs->transnoentities('PVProductNoFields')).'"></span></div></div>';
	}
	print '<span id="pvchanged" role="status" data-label="'.dol_escape_htmltag($langs->transnoentities('PVChanged')).'"></span></div>';
}
if ($export && !$locked) {
	print '<div class="pvtools">';
	print '<button class="button" id="pvjson" type="button">'.$langs->trans('PVExportJSON').'</button>';
	require_once __DIR__.'/../core/modules/procedurespv/modules_consuel.php';
	$enabledModels = ModelePDFConsuel::enabled($db);
	if (!isset($enabledModels[$model]) || (!$blankMode && !isset($enabledModels['diagram']))) {
		print '<span class="warning">'.$langs->trans('PVModelDisabled').'</span>';
	}
	if (isset($enabledModels[$model]) && $availability['PVEngine'] && $availability[$model]) {
		print '<button type="button" class="button" id="pvtoggle" aria-expanded="false">'.$langs->trans('PVPreview').'</button>';
		print '<button type="button" class="button" id="pvpdf">'.$langs->trans('PVExportPDF').'</button>';
		if ($write && extension_loaded('gd')) {
			print '<details><summary>'.$langs->trans('PVMarked').'</summary><p>'.$langs->trans('PVMarkHelp').'</p>';
			foreach (array('signature','cachet') as $kind) {
				print '<label>'.$langs->trans('PVMark'.$kind).' <input type="file" id="pv'.$kind.'" accept="image/png,image/jpeg"></label> ';
			}
			print '<label>'.$langs->trans('Date').' <input type="date" id="pvmarkdate"></label>';
			print '<p><label><input id="pvconfirm" type="checkbox"> '.$langs->trans('PVMarkConfirm').'</label></p>';
			print '<button type="button" class="button" id="pvmarked">'.$langs->trans('PVMarked').'</button></details>';
		}
	}
	print '<div id="pvmessage" role="status" data-error="'.dol_escape_htmltag($langs->transnoentities('PVFailure')).'"></div></div>';
}
print '<div id="pvlayout"><div class="pvquestions">';
$pages = array();
foreach ($def['placements'] as [$page,$x,$y,$field,$when]) {
	$field = $field ?: array_key_last($when);
	if ($field) {
		$pages[$field] ??= $page;
	}
}
