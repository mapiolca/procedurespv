<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'index');
require __DIR__.'/bootstrap.inc.php';
require_once __DIR__.'/../lib/consuel_list.lib.php';
if (is_file(DOL_DOCUMENT_ROOT.'/core/lib/dashboard.lib.php')) {
	require_once DOL_DOCUMENT_ROOT.'/core/lib/dashboard.lib.php';
}

// Use the same access checks and stable creation order as the unfiltered list.
$rows = pvConsuelRows(list: array('filters'=>array(), 'sortfield'=>'c.date_creation', 'sortorder'=>'DESC', 'details'=>false));
$total = count($rows);
$counts = pvConsuelCounts($rows);
$limit = max(1, getDolUserInt('MAIN_SIZE_SHORTLIST_LIMIT', getDolGlobalInt('MAIN_SIZE_SHORTLIST_LIMIT', 5)));
$listUrl = $root.'list.php';
$title = $langs->trans('PVConsuelHome');
$buttons = dolGetButtonTitle($langs->trans('PVConsuelList'), '', 'fa fa-bars imgforviewmode', $listUrl);
if ($user->hasRight('procedurespv','consuel','write')) {
	$buttons .= dolGetButtonTitleSeparator().dolGetButtonTitle($langs->trans('PVNewConsuel'), '', 'fa fa-plus-circle', $root.'blank.php');
}

llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-procedurespv page-index');
print load_fiche_titre($title, $buttons, 'fa-file-contract');
require __DIR__.'/tpl/index.tpl.php';
llxFooter();
$db->close();
