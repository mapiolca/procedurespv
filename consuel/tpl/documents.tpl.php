<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY')) {
	exit;
}
$export = $user->hasRight('procedurespv','consuel','export');
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
$formfile = new FormFile($db);
$dir = '';
try {
	$path = pvConsuelAttachmentDir($object);
	// A non-existent directory would display “None” above the stored PDFs.
	$dir = is_dir($path) ? $path : '';
} catch (Throwable $e) {
	// No file area yet. Generated documents remain available through the protected route.
}
$subdir = 'consuel-'.$object->entity.'/'.$object->documentKey();
if ($view === 'documents' && $write) {
	$formfile->form_attach_new_file($card.'&view=documents', $langs->trans('PVAttachPDF'), 0, 0, 1, 50, $object, '', 0, '', 0, 'formuserfile', '.pdf', '', 0, 0, 1);
}
if ($export) {
	require_once __DIR__.'/../../core/modules/procedurespv/modules_consuel.php';
	$models = ModelePDFConsuel::availableFor($db, $object);
	$selected = ModelePDFConsuel::preferred($object, $models);
	$target = $card.($view === 'documents' ? '&view=documents' : '');
	print $formfile->showdocuments('procedurespv:consuel', $subdir, $dir, $target, (int) (bool) $models, 0, $selected, 0, 1, 0, 0, 0, '',
		$langs->trans('PVDocuments'), $langs->trans('Generate'), '', '', $object);
	if (!$models) {
		print '<p class="warning">'.$langs->trans('PVModelDisabled').'</p>';
	}
} else {
	print load_fiche_titre($langs->trans('PVDocuments'));
	print '<p class="opacitymedium">'.$langs->trans('PVExportRequired').'</p>';
}
if (!$project) {
	return;
}
if ($export) {
	print '<p>'.pvConsuelFiles($object).'</p>';
}
if ($view === 'documents') {
	print load_fiche_titre($langs->trans('PVFiles'));
	print '<table class="noborder centpercent">';
	foreach ($saved['files'] as $key) {
		if (isset($source->files[$key])) {
			print '<tr class="oddeven"><td class="tdoverflowmax400">'.img_picto('', 'fa-paperclip', 'class="pictofixedwidth"')
				.dol_escape_htmltag($source->files[$key]['name']).'</td></tr>';
		}
	}
	if (!$saved['files']) {
		print '<tr><td class="opacitymedium">'.$langs->trans('None').'</td></tr>';
	}
	print '</table>';
}
if ($missing) {
	print '<div class="warning">'.$langs->trans('PVProtected').'</div>';
}
