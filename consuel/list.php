<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'list');
require __DIR__.'/bootstrap.inc.php';
$status = GETPOSTISSET('status') ? GETPOSTINT('status') : -1;
$search = trim(GETPOST('search','alphanohtml'));
$options = array(-1=>$langs->trans('All'));
foreach (Consuel::LABELS as $key=>$name) {
	$options[$key] = $langs->trans($name);
}
llxHeader('', $langs->trans('PVDossiers'));
print load_fiche_titre($langs->trans('PVDossiers'), '', 'fa-solar-panel');
print pvConsuelToolbar();
print '<form method="get" action="'.$root.'list.php">'.Form::selectarray('status', $options, $status)
	.' <input class="flat minwidth300" name="search" value="'.dol_escape_htmltag($search).'" placeholder="'.$langs->trans('PVSearch').'">'
	.' <button class="button">'.$langs->trans('Search').'</button></form>';
print '<p>'.$langs->trans('PVCreateHelp').'</p>';
print pvConsuelTable(pvConsuelRows(0, 0, $status, $search));
llxFooter();
$db->close();
