<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY')) {
	exit;
}
print '<div id="pv-dialog-versions" title="'.$langs->trans('PVShowVersion').'"'.($popup === 'versions' ? ' data-pv-open="1"' : ' hidden').'>';
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre">';
foreach (array('PVVersionNumber','PVValidatedOn','PVDepositedOn','PVCorrectionReason','PVValidatedBy','PVDocuments') as $label) {
	print '<th>'.$langs->trans($label).'</th>';
}
print '</tr>';
$people = array();
foreach ($versions as $number=>$entry) {
	$uid = (int) $entry->fk_user_valid;
	if (!isset($people[$uid])) {
		$author = new User($db);
		$people[$uid] = $author->fetch($uid) > 0 ? $author->getNomUrl(-1) : '—';
	}
	$link = $card.'&amp;version='.$number;
	print '<tr class="oddeven"><td><a class="nowraponall" href="'.$link.'">'.$langs->trans('PVVersion', $number).'</a></td>';
	print '<td>'.dol_print_date($db->jdate($entry->date_validation), 'dayhour').'</td>'
		.'<td>'.($entry->date_deposit ? dol_print_date($db->jdate($entry->date_deposit), 'dayhour') : '—').'</td>';
	print '<td class="wordbreak">'.($entry->reason !== '' ? dol_escape_htmltag($entry->reason) : '—');
	if ($entry->proof_name && $export) {
		print ' '.pvConsuelVersionLink($id, $number, 'proof', $entry->proof_name);
	}
	print '</td><td>'.$people[$uid].'</td><td class="nowraponall">';
	if ($export) {
		print pvConsuelVersionLink($id, $number, 'form', 'PDF').' '.pvConsuelVersionLink($id, $number, 'zip', 'ZIP');
	}
	print '</td></tr>';
}
print '</table></div><div class="center"><a class="button button-cancel" href="'.$card.'" data-pv-cancel>'.$langs->trans('PVDismiss').'</a></div></div>';
