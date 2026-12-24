<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY')) {
	exit;
}
if ($export) {
	print load_fiche_titre($langs->trans('PVDocuments').' · '.$langs->trans('PVVersion', $version));
	print '<p>'.pvConsuelVersionLink($id, $version, 'form', PvConsuelForm::MODELS[$object->form_code].' PDF').' &nbsp; '
		.pvConsuelVersionLink($id, $version, 'diagram', $langs->trans('PVDiagramLink')).' &nbsp; ';
	if (!$missing) {
		print pvConsuelVersionLink($id, $version, 'zip', 'ZIP');
	}
	if ($selectedVersion->proof_name) {
		print ' &nbsp; '.pvConsuelVersionLink($id, $version, 'proof', $selectedVersion->proof_name).dol_escape_htmltag($selectedVersion->proof_name);
	}
	print '</p>';
	if ($missing) {
		print '<div class="warning">'.$langs->trans('PVArchiveProtected').'</div>';
	}
}
print load_fiche_titre($langs->trans('PVWorksheet'));
print '<table class="border centpercent tableforfield">';
$fields = PvConsuelForm::definition($object->form_code)['fields'];
foreach ($answers as $key=>$value) {
	if ($value === '') {
		continue;
	}
	$title = $langs->trans('PVQ'.$key);
	$label = !empty($fields[$key]) || $key === 'exception_case' ? $langs->trans('PVO'.$value) : '';
	print '<tr class="oddeven"><td class="titlefield">'.($title === 'PVQ'.$key ? dol_escape_htmltag($key) : $title).'</td>'
		.'<td>'.($label && $label !== 'PVO'.$value ? $label : dol_escape_htmltag($value)).'</td></tr>';
}
print '</table>';
