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
$version = GETPOSTINT('version');
$export = $user->hasRight('procedurespv','consuel','export');
$actions = pvConsuelActions($object);
$archive = $project ? new PvConsuelVersion($object) : null;
$versions = $archive ? $archive->versions() : array();
if ($versions && !$version && !Consuel::editable($object->status) && $object->status !== Consuel::ABANDONED) {
	$saved['validated_version'] = (int) array_key_first($versions);
}
if ($version) {
	if (!isset($versions[$version]) || $view !== 'card' || $_SERVER['REQUEST_METHOD'] !== 'GET') {
		accessforbidden();
	}
	$old = $archive->snapshot($version);
	if (array_diff($old['products'], array_keys($source->products)) || array_diff($old['commercial'], array_keys($source->commercial))) {
		accessforbidden();
	}
	$saved['values'] = $old['values'];
	$saved['revision'] = (int) $versions[$version]->revision;
	$saved['files'] = $old['files'];
	$write = false;
}
$missing = array_diff($saved['files'], array_keys($source->files ?? array()));
if ($action === 'builddoc' || GETPOSTISSET('sendit')) {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !currentToken() || !hash_equals(currentToken(), GETPOST('token','alpha',2))) {
		accessforbidden();
	}
	if ($action === 'builddoc') {
		require_once __DIR__.'/../core/modules/procedurespv/modules_consuel.php';
		$model = GETPOST('model', 'aZ09', 2);
		if (!$export || !isset(ModelePDFConsuel::availableFor($db, $object)[$model])) {
			accessforbidden();
		}
		$previous = $object->model_pdf;
		if ($object->generateDocument($model, $langs) <= 0 || !$object->generatedFile) {
			setEventMessages($object->error ?: $langs->trans('PVGenerationError'), null, 'errors');
		} else {
			if ($write && $previous !== $model && $object->setDocModel($user, $model) <= 0) {
				setEventMessages($langs->trans('PVSetupError'), null, 'warnings');
			}
			$file = $object->generatedFile;
			if (basename(dirname($file)) === 'temp') {
				header('Content-Type: application/pdf');
				header('Cache-Control: private, no-store');
				header('X-Content-Type-Options: nosniff');
				header('Content-Disposition: attachment; filename="'.dol_sanitizeFileName($object->ref).'-'.$model.'.pdf"');
				readfile($file);
				unlink($file);
				exit;
			}
			setEventMessages($langs->trans('FileGenerated', basename($file)), null, 'mesgs');
		}
		header('Location: '.$card.($view === 'documents' ? '&view=documents' : ''));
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
if ($action !== '') {
	if (!$project || !$write || !isset($actions[$action]) || $_SERVER['REQUEST_METHOD'] !== 'POST'
		|| !currentToken() || !hash_equals(currentToken(), GETPOST('token','alpha',2))
		|| GETPOSTINT('entitycheck',2) !== $object->entity
		|| (in_array($action, array('finishcorrection','refuse','abandon'), true) && GETPOST('confirm','aZ09',2) !== 'yes')) {
		accessforbidden();
	}
	$redirect = $card;
	try {
		$next = $actions[$action][0];
		$revision = GETPOSTINT('revision',2);
		if ($revision !== $object->revision || $revision !== $saved['revision']) {
			throw new RuntimeException('PVConflict');
		}
		$note = trim(GETPOST('note','alphanohtml',2));
		if ($next === Consuel::CORRECTED && $note === '') {
			throw new RuntimeException('PVReasonRequired');
		}
		$prepared = array();
		if (in_array($next, array(Consuel::READY,Consuel::CORRECTED), true)) {
			$proof = $next === Consuel::CORRECTED ? pvConsuelProof($_FILES['proof'] ?? array()) : array();
			$prepared = $archive->prepare($project, $source, $saved, $proof);
		} elseif ($next === Consuel::SUBMITTED && $missing) {
			throw new RuntimeException('PVProtected');
		}
		$object->transition($project, $user, $revision, $next, $note, $prepared);
		if ($action === 'modify' || $action === 'correct') {
			$redirect = $worksheet;
		}
		setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
	} catch (Throwable $e) {
		$msg = $e->getMessage();
		$keys = array('PVInvalid','PVConflict','PVRequired','PVProtected','PVDatabase','PVVersionRequired','PVVersionError',
			'PVReasonRequired','PVProofError','PVModelDisabled','PVNumberError','PVSetupNeeded','PVSize','PVZipError','PVTemplateError');
		setEventMessages($langs->trans(in_array($msg, $keys, true) ? $msg : 'PVFailure'), null, 'errors');
		if ($action === 'finishcorrection') {
			$redirect .= '&popup=finishcorrection';
		}
	}
	header('Location: '.$redirect);
	exit;
}
llxHeader('', $langs->trans('PVConsuel').' '.$object->ref, '', '', 0, 0, array('/procedurespv/js/consuel-card.js'));
pvConsuelBanner($object, $view, $project, $saved, $version);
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
	if ($version) {
		$selectedVersion = $versions[$version];
		print '<div class="info">'.img_picto('', 'fa-history', 'class="pictofixedwidth"')
			.$langs->trans('PVReadOnlyVersion', $version, dol_print_date($db->jdate($selectedVersion->date_validation), 'dayhour')).'</div>';
	}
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
	if ($version) {
		$field('PVCorrectionReason', dol_escape_htmltag($selectedVersion->reason));
		$field('PVDepositedOn', $selectedVersion->date_deposit ? dol_print_date($db->jdate($selectedVersion->date_deposit), 'dayhour') : '');
	} else {
		$field('PVWorksheet', '<a href="'.dol_escape_htmltag($worksheet).'">'.PvConsuelForm::MODELS[$object->form_code].'</a>');
	}
	print '</table></div></div><div class="clearboth"></div>';
}
print dol_get_fiche_end();

if ($view === 'card') {
	require __DIR__.'/tpl/actions.tpl.php';
	if ($version) {
		require __DIR__.'/tpl/version.tpl.php';
	} else {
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
}
llxFooter();
$db->close();
