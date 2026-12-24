<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY')) {
	exit;
}
print load_fiche_titre($langs->trans('PVHistory'));
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre">';
foreach (array('Date','User','Status','PVRevisionLabel','PVNote') as $label) {
	print '<th>'.$langs->trans($label).'</th>';
}
print '</tr>';
$res = $db->query('SELECT e.date_event,e.status,e.revision,e.note,u.login FROM '.MAIN_DB_PREFIX.'pvproc_consuel_event e LEFT JOIN '.MAIN_DB_PREFIX.'user u ON u.rowid=e.fk_user'
	.' WHERE e.fk_consuel='.$id.' AND e.entity='.$object->entity.' ORDER BY e.revision DESC');
if ($res) {
	while ($row = $db->fetch_object($res)) {
		print '<tr class="oddeven"><td>'.dol_print_date($db->jdate($row->date_event),'dayhour').'</td><td>'.dol_escape_htmltag($row->login ?? '').'</td>'
			.'<td>'.$langs->trans(Consuel::LABELS[$row->status]).'</td><td>'.(int) $row->revision.'</td><td>'.dol_escape_htmltag($row->note).'</td></tr>';
	}
	$db->free($res);
}
print '</table></div>';
