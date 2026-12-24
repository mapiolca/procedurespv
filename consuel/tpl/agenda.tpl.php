<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY')) {
	exit;
}
if (isModEnabled('agenda') && ($user->hasRight('agenda','myactions','read') || $user->hasRight('agenda','allactions','read'))) {
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formactions.class.php';
	$all = $view === 'agenda';
	if ($all) {
		$hookmanager->initHooks(array('pvconsuelagenda'));
	}
	$limit = $all ? 0 : max(1, getDolGlobalInt('MAIN_SIZE_SHORTLIST_LIMIT', 10));
	$more = $all ? '' : dolGetButtonTitle($langs->trans('SeeAll'), '', 'fa fa-bars imgforviewmode', $card.'&view=agenda');
	$formactions = new FormActions($db);
	$formactions->showactions($object, PvConsuelLifecycle::ELEMENT, 0, 1, 'listactions', $limit, $all ? 'view=agenda' : '', $more);
} else {
	print '<p class="opacitymedium">'.$langs->trans('PVNoAgenda').'</p>';
}
