<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
// Roles are managed by the business actions, never manually reassigned here.
$permission = $permissiontoadd = 0;
print '<p class="opacitymedium">'.$langs->trans('PVRoleInfo').'</p>';
require DOL_DOCUMENT_ROOT.'/core/tpl/contacts.tpl.php';
print load_fiche_titre($langs->trans('PVQadresse'), '', 'address');
print '<table class="border centpercent tableforfield">';
foreach (array('client'=>$answers['client'] ?? '', 'adresse'=>$address, 'telephone'=>$answers['telephone'] ?? '', 'email'=>$answers['email'] ?? '') as $key=>$value) {
	print '<tr><td class="titlefield">'.$langs->trans('PVQ'.$key).'</td><td>'.dol_escape_htmltag($value).'</td></tr>';
}
print '</table>';
