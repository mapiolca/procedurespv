<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY') || !isset($columns)) {
	exit;
}
print '<form method="POST" id="searchFormList" action="'.$url.'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="formfilteraction" id="formfilteraction" value="list">';
print '<input type="hidden" name="action" value="list">';
print '<input type="hidden" name="contextpage" value="'.$contextpage.'">';
print '<input type="hidden" name="sortfield" value="'.$sortfield.'">';
print '<input type="hidden" name="sortorder" value="'.$sortorder.'">';
if ($stats) {
	print '<input type="hidden" name="limit" value="'.$limit.'">';
	print load_fiche_titre($title, $buttons, 'stats');
} else {
	print_barre_liste($title, $page, $url, $param, $sortfield, $sortorder, '', min($limit + 1, $total - $offset), $total, 'fa-file-contract', 0, $buttons, '', $limit, 0, 0, 1);
}
if (isset($filters['search_all'])) {
	$value = dol_escape_htmltag($filters['search_all']);
	print '<input type="hidden" name="search_all" value="'.$value.'">';
	print '<div class="divsearchfieldfilter">'.$langs->trans('FilterOnInto', $value).$langs->trans('PVSearch').'</div>';
}

$keys = array_keys($columns);
if ($left) {
	array_unshift($keys, 'actions');
} else {
	$keys[] = 'actions';
}
print '<div class="'.($stats ? 'div-table-responsive-no-min' : 'div-table-responsive').'"><table class="tagtable liste">';
print '<tr class="liste_titre_filter">';
foreach ($keys as $key) {
	$field = $columns[$key] ?? array();
	print '<td class="liste_titre '.($field['css'] ?? '').($key === 'actions' ? 'center' : '').'">';
	if ($key === 'actions') {
		print $form->showFilterButtons($left ? 'left' : '');
	} elseif (isset($field['filter'])) {
		print pvConsuelColumnFilter($field['filter'], $filters, $years, $field['label']);
	}
	print '</td>';
}
print '</tr><tr class="liste_titre">';
foreach ($keys as $key) {
	if ($key === 'actions') {
		print_liste_field_titre($selectedfields, $url, '', '', '', '', '', '', 'maxwidthsearch center ');
	} else {
		$field = $columns[$key];
		$sort = !$stats && isset($field['filter']) ? $key : '';
		print_liste_field_titre($field['label'], $url, $sort, '', $param, '', $sortfield, $sortorder, $field['css'] ?? '', '', 1);
	}
}
print '</tr>';
if (!$stats) {
	foreach (array_slice($rows, $offset, $limit) as [$item,$project,,$answers]) {
		print '<tr class="oddeven">';
		foreach ($keys as $key) {
			$value = match ($key) {
				'c.ref' => pvConsuelReference($item),
				'pr.ref' => $project ? $project->getNomUrl(1) : $langs->trans('PVUnlinked'),
				'f.client', 'f.commune' => dol_escape_htmltag($answers[$key]),
				'f.form_code' => PvConsuelForm::MODELS[$item->form_code],
				'c.date_creation' => dol_print_date($item->date_creation, 'day'),
				'c.status' => $item->getLibStatut(5),
				'actions' => '',
			};
			print '<td class="'.($columns[$key]['css'] ?? '').($key === 'c.ref' ? 'nowraponall' : '').'">'.$value.'</td>';
		}
		print '</tr>';
	}
	if (!$total) {
		print '<tr><td class="opacitymedium" colspan="'.count($keys).'">'.$langs->trans('None').'</td></tr>';
	}
}
print '</table></div></form>';
if (!$stats && $total && isset($columns['c.ref'])) {
	print pvConsuelDocumentScript();
}
