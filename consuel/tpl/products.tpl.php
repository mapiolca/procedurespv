<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY') || PV_CONSUEL_ENTRY !== 'library') {
	exit;
}
$form = new Form($db);
$clear = GETPOSTISSET('button_removefilter') || GETPOSTISSET('button_removefilter_x');
$filters = array();
foreach (array('ref','label','category') as $key) {
	$filters[$key] = $clear ? '' : trim(GETPOST('search_'.$key, 'alphanohtml'));
}
$sortfield = GETPOST('sortfield','aZ09comma');
$sortfield = in_array($sortfield, PvConsuelProducts::SORT, true) ? $sortfield : 'p.ref';
$sortorder = GETPOST('sortorder','aZ09') === 'DESC' ? 'DESC' : 'ASC';
$limit = min(100, max(1, GETPOSTINT('limit') ?: $conf->liste_limit));
$page = $clear || GETPOSTISSET('button_search') || GETPOSTISSET('button_search_x') ? 0 : min(1000000, max(0, GETPOSTINT('page')));
$param = '&'.http_build_query(array('search_ref'=>$filters['ref'],'search_label'=>$filters['label'],'search_category'=>$filters['category'],'limit'=>$limit));
try {
	$lines = PvConsuelProducts::read($db, $user, null, $filters, $limit + 1, $page * $limit, $sortfield, $sortorder);
} catch (Throwable $e) {
	print '<p class="error">'.$langs->trans('PVDatabase').'</p>';
	return;
}
print '<form method="get" id="searchFormList" action="'.$url.'">';
print '<input type="hidden" name="sortfield" value="'.$sortfield.'"><input type="hidden" name="sortorder" value="'.$sortorder.'">';
print_barre_liste($langs->trans('PVMaterial'), $page, $url, $param, $sortfield, $sortorder, '', count($lines), '', 'product', 0, '', '', $limit);
print '<p class="opacitymedium">'.$langs->trans('PVLibraryHelp').'</p>';
print '<div class="div-table-responsive"><table class="tagtable liste">';
print '<tr class="liste_titre_filter">';
foreach (array('ref'=>'Ref','label'=>'Label') as $key=>$label) {
	print '<td class="liste_titre"><input class="flat maxwidth125" aria-label="'.$langs->trans($label).'" name="search_'.$key.'" value="'.dol_escape_htmltag($filters[$key]).'"></td>';
}
$categories = array(''=>$langs->trans('All'));
foreach (PvConsuelProducts::CATEGORIES as $code=>$family) {
	$categories[$code] = $langs->trans('PVF'.$family);
}
print '<td class="liste_titre">'.Form::selectarray('search_category', $categories, $filters['category']).'</td>';
print '<td class="liste_titre"></td><td class="liste_titre center">'.$form->showFilterButtons().'</td></tr><tr class="liste_titre">';
foreach (array('p.ref'=>'Ref','p.label'=>'Label','cat.code'=>'PVProductCategory') as $column=>$label) {
	print_liste_field_titre($label, $url, $column, '', $param, '', $sortfield, $sortorder, '', '', 1);
}
print '<th colspan="2">'.$langs->trans('PVProductDetails').'</th></tr>';
foreach (array_slice($lines, 0, $limit, true) as $pid=>$line) {
	$product = $line['product'];
	print '<tr class="oddeven"><td>'.$product->getNomUrl(1).'</td><td>'.dol_escape_htmltag($product->label).'</td>';
	$family = $line['family'] === 'other' ? 'inverter' : $line['family'];
	print '<td>'.$langs->trans('PVF'.$family).'</td><td>'.pvConsuelProductDetails($line).'</td>';
	print '<td class="center"><a href="'.pvConsuelProductUrl($pid).'">'.img_picto($langs->trans('PVProductDetails'), 'fa-list-alt').'</a></td></tr>';
}
if (!$lines) {
	print '<tr><td class="opacitymedium" colspan="5">'.$langs->trans('NoRecordFound').'</td></tr>';
}
print '</table></div></form>';
