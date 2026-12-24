<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'card');
require __DIR__.'/bootstrap.inc.php';
$form = new Form($db);
$action = GETPOST('action','aZ09');
$view = GETPOST('view','aZ09');
if (!in_array($view, array('history','contacts','documents','agenda'), true)) {
	$view = 'card';
}
$write = !$project || Consuel::allowed($project, $user, true);
$missing = array_diff($saved['files'], array_keys($source->files ?? array()));
if ($action === 'builddoc' || GETPOSTISSET('sendit')) {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !currentToken() || !hash_equals(currentToken(), GETPOST('token','alpha',2))) {
		accessforbidden();
	}
	if ($action === 'builddoc') {
		$kind = GETPOST('model', 'aZ09', 2);
		if (!$user->hasRight('procedurespv','consuel','export') || !in_array($kind, $project ? array('form','diagram','zip') : array('form'), true)) {
			accessforbidden();
		}
		header('Location: '.$root.'file.php?id='.$id.'&kind='.$kind);
		exit;
	}
	if (!$write || $view !== 'documents' || !getDolGlobalString('MAIN_UPLOAD_DOC')) {
		accessforbidden();
	}
	try {
		pvConsuelUpload($object, $_FILES['userfile'] ?? array());
		setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
	} catch (Throwable $e) {
		setEventMessages($langs->trans('PVAttachmentError'), null, 'errors');
	}
	header('Location: '.$card.'&view=documents');
	exit;
}
if ($action === 'transition') {
	if (!$project || !$write || $_SERVER['REQUEST_METHOD'] !== 'POST' || !currentToken() || !hash_equals(currentToken(), GETPOST('token','alpha',2))
		|| !ctype_digit(GETPOST('next','alphanohtml',2)) || GETPOSTINT('entitycheck',2) !== $object->entity) {
		accessforbidden();
	}
	try {
		$next = GETPOSTINT('next',2);
		if ($missing && in_array($next, array(Consuel::READY,Consuel::SUBMITTED), true)) {
			throw new RuntimeException('PVProtected');
		}
		$object->transition($project, $user, GETPOSTINT('revision',2), $next, GETPOST('note','alphanohtml',2));
		setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
	} catch (Throwable $e) {
		$msg = $e->getMessage();
		setEventMessages($langs->trans(in_array($msg, array('PVInvalid','PVConflict','PVRequired','PVProtected','PVDatabase'), true) ? $msg : 'PVFailure'), null, 'errors');
	}
	header('Location: '.$card);
	exit;
}
llxHeader('', $langs->trans('PVConsuel').' '.$object->ref);
pvConsuelBanner($object, $view, $project, $saved);
$answers = $saved['values'];
$case = $answers['exception_case'] ?? $answers['cas_raccordement'] ?? '';
$address = implode(' ', array_filter(array($answers['adresse'] ?? '', $answers['code_postal'] ?? '', $answers['commune'] ?? '')));
if ($view === 'contacts') {
	require __DIR__.'/tpl/contacts.tpl.php';
} elseif ($view === 'agenda') {
	require __DIR__.'/tpl/agenda.tpl.php';
} elseif ($view === 'history') {
	require __DIR__.'/tpl/history.tpl.php';
} elseif ($view === 'documents') {
	require __DIR__.'/tpl/documents.tpl.php';
} else {
	$field = static function (string $label, string $html) use ($langs): void {
		print '<tr><td class="titlefield">'.$langs->trans($label).'</td><td>'.($html !== '' ? $html : '<span class="opacitymedium">—</span>').'</td></tr>';
	};
	print '<div class="fichecenter"><div class="fichehalfleft">';
	print '<table class="border centpercent tableforfield">';
	$field('DateCreation', dol_print_date($object->date_creation, 'dayhour'));
	$field('PVQinstallateur', dol_escape_htmltag($answers['installateur'] ?? ''));
	$field('PVQentreprise', dol_escape_htmltag($answers['entreprise'] ?? ''));
	$field('PVQadresse', dol_escape_htmltag($address));
	print '</table></div><div class="fichehalfright">';
	print '<table class="border centpercent tableforfield">';
	$field('PVPlant', $object->fk_plant ? $plants[$object->fk_plant]->getNomUrl(1) : '');
	$field('PVConnection', !empty($answers['raccordement']) ? $langs->trans('PVO'.$answers['raccordement']) : '');
	$field('PVQcas_raccordement', $case ? $langs->trans('PVO'.$case) : '');
	$field('PVWorksheet', '<a href="'.dol_escape_htmltag($worksheet).'">'.PvConsuelForm::MODELS[$object->form_code].'</a>');
	print '</table></div></div><div class="clearboth"></div>';
}
print dol_get_fiche_end();

if ($view === 'card') {
	print '<div class="tabsAction">';
	if ($project && $write && $object->nextStatuses()) {
		$options = array(''=>$langs->trans('PVChangeStatus'));
		foreach ($object->nextStatuses() as $key) {
			$options[$key] = $langs->trans(Consuel::LABELS[$key]);
		}
		print '<form method="post" class="inline-block" action="'.$card.'"><input type="hidden" name="token" value="'.newToken().'">'
			.'<input type="hidden" name="action" value="transition"><input type="hidden" name="entitycheck" value="'.$object->entity.'">'
			.'<input type="hidden" name="revision" value="'.$object->revision.'">'
			.Form::selectarray('next', $options, '').' <input class="flat minwidth200" name="note" maxlength="500" placeholder="'.$langs->trans('PVNote').'">'
			.' <button class="butAction" type="submit">'.$langs->trans('PVChangeStatus').'</button></form>';
	}
	$editLabel = !$project ? 'PVLinkProject' : ($write && Consuel::editable($object->status) ? 'Modify' : 'PVOpen');
	print '<a class="butAction" href="'.dol_escape_htmltag($worksheet).'">'.$langs->trans($editLabel).'</a></div>';
	print '<div class="fichecenter"><div class="fichehalfleft">';
	require __DIR__.'/tpl/documents.tpl.php';
	if ($project) {
		require __DIR__.'/tpl/related.tpl.php';
	}
	print '</div><div class="fichehalfright">';
	require __DIR__.'/tpl/agenda.tpl.php';
	print '</div></div><div class="clearboth"></div>';
	print '<p class="opacitymedium">'.img_info($langs->trans('PVInternal')).' '.$langs->trans($project ? 'PVInternal' : 'PVLinkHelp').'</p>';
}
llxFooter();
$db->close();
