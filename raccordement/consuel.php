<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

define('CSRFCHECK_WITH_TOKEN', 1);
$res = 0;
if (is_file(__DIR__.'/../../main.inc.php')) {
	$res = require __DIR__.'/../../main.inc.php';
}
if (!$res && is_file(__DIR__.'/../../../main.inc.php')) {
	$res = require __DIR__.'/../../../main.inc.php';
}
if (!$res) {
	http_response_code(500);
	exit('Dolibarr environment unavailable');
}

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once __DIR__.'/../class/raccordement.class.php';
require_once __DIR__.'/../class/raccordementconsuel.class.php';
require_once __DIR__.'/../class/consueldocument.class.php';
require_once __DIR__.'/../class/procedurespvcompatibility.class.php';
require_once __DIR__.'/../lib/procedurespv.lib.php';

/** @var DoliDB $db */
/** @var Translate $langs */
/** @var User $user */
global $db, $langs, $user;

$langs->loadLangs(array('companies', 'errors', 'documents', 'procedurespv@procedurespv'));

if (!isModEnabled('procedurespv') || !empty($user->socid) || !$user->hasRight('procedurespv', 'raccordement', 'read')) {
	accessforbidden();
}

$id = GETPOSTINT('id');
$object = new Raccordement($db);
if ($id <= 0 || $object->fetch($id) <= 0 || !RaccordementConsuel::canAccessBeneficiary($object, $user)) {
	accessforbidden($langs->trans('ErrorRecordNotFound'));
}

$canWrite = $user->hasRight('procedurespv', 'raccordement', 'manage_mes');
$canRender = ProceduresPVCompatibility::canRenderConsuelPdf();
$store = new RaccordementConsuel($db);
$listUrl = dol_buildpath('/procedurespv/raccordement/consuel.php', 1).'?id='.$id;
$mesUrl = dol_buildpath('/procedurespv/raccordement/mes.php', 1).'?id='.$id;
$key = (string) GETPOST('draft', 'aZ09', 1);
$action = GETPOST('action', 'aZ09', 2);
$isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$isNew = GETPOSTINT('new', 1) === 1;
$preview = defined('PROCEDURESPV_CONSUEL_PREVIEW');
$draft = null;
$values = array();
$errors = array();
$sections = ConsuelSc144c22::sections();

if ($isPost && (!$canWrite || !in_array($action, array('save_draft', 'generate'), true)
	|| !hash_equals(currentToken(), (string) GETPOST('token', 'alpha', 2)))) {
	accessforbidden();
}
if ($key !== '' && preg_match('/^[a-f0-9]{32}$/D', $key) !== 1) {
	accessforbidden();
}
if ($key !== '') {
	$draft = $store->findDraft($object, $key);
	if ($draft === false) {
		setEventMessages($langs->trans('ConsuelDatabaseUnavailable'), null, 'errors');
		$draft = null;
		$key = '';
	}
	if (!$isPost && $key !== '' && $draft === null) {
		accessforbidden($langs->trans('ErrorRecordNotFound'));
	}
	if ($draft !== null) {
		$values = $draft['values'];
	}
}
if ($isNew) {
	if (!$canWrite || $isPost || $key !== '') {
		accessforbidden();
	}
	$key = bin2hex(random_bytes(16));
	$values = $store->prefill($object, $user, $langs);
}

$draftUrl = $listUrl.'&draft='.$key;
$revision = $draft['revision'] ?? 0;
if ($preview) {
	if ($isPost || $draft === null || !$canRender) {
		accessforbidden();
	}
	try {
		$bytes = (new pdf_raccordement_consuel())->render($values, true);
		header('Content-Type: application/pdf');
		header('Cache-Control: private, no-store');
		header('X-Content-Type-Options: nosniff');
		header('Content-Disposition: inline; filename="apercu-sc-144c2-2.pdf"');
		echo $bytes;
		exit;
	} catch (LengthException $exception) {
		$errors[$exception->getMessage()] = 'ConsuelPdfShortenField';
		setEventMessages($langs->trans('ConsuelCheckFields'), null, 'errors');
	} catch (Throwable $exception) {
		dol_syslog(__FILE__.' CONSUEL preview failed ('.get_class($exception).')', LOG_ERR);
		setEventMessages($langs->trans('ConsuelPdfFailed'), null, 'errors');
	}
}

if ($draft === null && $isPost && $key !== '' && GETPOSTINT('revision', 2) > 0) {
	accessforbidden($langs->trans('ErrorRecordNotFound'));
}

if ($isPost && $key !== '') {
	$values = array();
	$postedRevision = GETPOSTINT('revision', 2);
	foreach ($sections as $section) {
		foreach ($section as $name => $field) {
			if ($field[1] === 'date') {
				$day = GETPOSTINT($name.'day', 2);
				$month = GETPOSTINT($name.'month', 2);
				$year = GETPOSTINT($name.'year', 2);
				$values[$name] = ($day || $month || $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : '';
			} else {
				$values[$name] = trim((string) GETPOST($name, 'alphanohtml', 2));
			}
		}
	}

	$isGenerate = $action === 'generate';
	$errors = ConsuelSc144c22::validate($values, $isGenerate);
	$message = '';
	if (!$errors && !$isGenerate) {
		$message = $store->saveDraft($object, $user, $key, $postedRevision, $values);
	} elseif (!$errors && $isGenerate) {
		if (!$canRender) {
			$message = 'ConsuelPdfUnavailable';
		} elseif ($draft === null || $revision !== $postedRevision || $draft['values'] !== $values) {
			$message = 'ConsuelSaveBeforeGeneration';
		} elseif ($db->begin() <= 0) {
			$message = 'ConsuelPdfFailed';
		} else {
			$createdFile = '';
			try {
				if (!$store->lockParent($object)) {
					throw new RuntimeException('Failed to lock the raccordement');
				}
				$current = $store->findDraft($object, $key);
				if (!is_array($current) || $current['revision'] !== $revision || $current['values'] !== $values) {
					$message = 'ConsuelDraftConflict';
					$db->rollback();
				} else {
					$filename = ConsuelDocument::filename($object, $draft['id'], $revision);
					$createdFile = ConsuelDocument::attach($object, $filename, $values);
					if ($createdFile !== '' && $object->triggerUserAction($user, 'document_change', array('documents')) < 0) {
						throw new RuntimeException('Failed to notify native document integrations');
					}
					if ($db->commit() <= 0) {
						throw new RuntimeException('Failed to commit the document index');
					}
				}
			} catch (Throwable $exception) {
				$db->rollback();
				if ($createdFile !== '') {
					dol_delete_file($createdFile, 1, 1, 1, null, false, 0);
				}
				dol_syslog(__FILE__.' CONSUEL generation failed ('.get_class($exception).')', LOG_ERR);
				$message = 'ConsuelPdfFailed';
				if ($exception instanceof LengthException) {
					$errors[$exception->getMessage()] = 'ConsuelPdfShortenField';
				}
			}
		}
	}

	if (!$errors && $message === '') {
		setEventMessages($langs->trans($isGenerate ? 'ConsuelPdfGenerated' : 'ConsuelDraftSaved'), null, 'mesgs');
		header('Location: '.$draftUrl, true, 303);
		exit;
	}
	if ($message !== '') {
		setEventMessages($langs->trans($message), null, 'errors');
	}
	if ($errors) {
		setEventMessages($langs->trans('ConsuelCheckFields'), null, 'errors');
	}
	// Keep the submitted version after a conflict to avoid allowing a silent overwrite on retry.
	$revision = $postedRevision;
}

llxHeader('', $langs->trans('ConsuelTechnicalDossier'), '', '', 0, 0, array('/procedurespv/js/consuel.js'));
$head = procedurespvRaccordementPrepareHead($object);
print dol_get_fiche_head($head, 'mes', $langs->trans('Raccordement'), -1, $object->picto);
dol_banner_tab($object, 'ref', '<a href="'.dol_escape_htmltag($mesUrl).'">'.$langs->trans('MiseEnService').'</a>', 1, 'ref', 'ref');
print load_fiche_titre($langs->trans('ConsuelTechnicalDossier'), '', 'fa-file-pdf');

if ($key === '') {
	$drafts = $store->listDrafts($object);
	if ($drafts === null) {
		print '<div class="warning">'.$langs->trans('ConsuelDatabaseUnavailable').'</div>';
	} else {
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
		print '<tr class="liste_titre"><th>'.$langs->trans('ConsuelDraft').'</th><th>'.$langs->trans('ConsuelMicroinverterModel').'</th></tr>';
		foreach ($drafts as $entry) {
			$url = $listUrl.'&draft='.$entry['key'];
			print '<tr class="oddeven"><td><a href="'.dol_escape_htmltag($url).'">'.$langs->trans('ConsuelDraftNumber', $entry['id']).'</a></td>';
			print '<td>'.dol_escape_htmltag($entry['model']).'</td></tr>';
		}
		if ($drafts === array()) {
			print '<tr class="oddeven"><td colspan="2"><span class="opacitymedium">'.$langs->trans('NoRecordFound').'</span></td></tr>';
		}
		print '</table></div>';
		if ($canWrite) {
			print '<div class="tabsAction"><a class="butAction" href="'.dol_escape_htmltag($listUrl.'&new=1').'">'.$langs->trans('ConsuelNewDraft').'</a></div>';
		}
	}
} else {
	$form = new Form($db);
	print '<p>'.$langs->trans('ConsuelScope').'</p>';
	print '<p><a href="'.ConsuelSc144c22::OFFICIAL_FORMS.'" target="_blank" rel="noopener noreferrer">'.$langs->trans('ConsuelOfficialForms').'</a></p>';
	if ($draft !== null) {
		$filename = ConsuelDocument::filename($object, $draft['id'], $draft['revision']);
		$directory = ConsuelDocument::directory($object);
		if ($directory !== '' && is_file($directory.'/'.$filename) && !is_link($directory.'/'.$filename)) {
			print '<p>'.$langs->trans('ConsuelLatestRevision').' '.procedurespvRenderRaccordementDocumentLink($object, $filename).'</p>';
		}
	}

	if ($canWrite) {
		print '<form method="POST" action="'.dol_escape_htmltag($draftUrl).'" id="consuel-draft-form">';
		print '<input type="hidden" name="token" value="'.dol_escape_htmltag(newToken()).'">';
		print '<input type="hidden" name="revision" value="'.$revision.'">';
	}
	foreach ($sections as $title => $section) {
		print '<div class="div-table-responsive-no-min" data-consuel-section><table class="noborder border centpercent tableforfield">';
		print '<tr class="liste_titre"><th colspan="2">'.$langs->trans($title).'</th></tr>';
		foreach ($section as $name => $field) {
			$label = $langs->transnoentitiesnoconv($field[0]);
			$type = $field[1];
			$value = $values[$name] ?? '';
			$conditions = $field[3] ?? array();
			if (!$canWrite && !ConsuelSc144c22::applies($values, $conditions)) {
				continue;
			}
			$dependencies = $conditions ? ' data-consuel-when="'.dol_escape_htmltag((string) json_encode($conditions)).'"' : '';
			$invalid = isset($errors[$name]);
			$labelId = $type === 'date' ? $name.'day' : $name;
			print '<tr'.$dependencies.'><td class="titlefield"><label for="'.$labelId.'">'.dol_escape_htmltag($label).'</label></td><td>';
			if (!$canWrite) {
				$choice = $type === 'select' && $value !== '' ? $langs->transnoentitiesnoconv('ConsuelChoice_'.$value) : $value;
				if ($type === 'confirmation') {
					$choice = $langs->transnoentitiesnoconv($value === '1' ? 'Yes' : 'No');
				}
				print dol_escape_htmltag($choice);
			} elseif ($type === 'select') {
				$choices = array();
				foreach (array_keys($field[2]) as $option) {
					$choices[$option] = $langs->transnoentitiesnoconv('ConsuelChoice_'.$option);
				}
				print $form->selectarray($name, $choices, $value, 1, 0, 0, $invalid ? ' aria-invalid="true"' : '', 0, 0, 0, '', 'minwidth200 maxwidthonsmartphone');
			} elseif ($type === 'date') {
				$timestamp = $value !== '' && !isset($errors[$name]) ? dol_stringtotime($value) : -1;
				$form->selectDate($timestamp, $name, 0, 0, 1);
			} elseif ($type === 'confirmation') {
				print '<input type="checkbox" name="'.$name.'" id="'.$name.'" value="1"'.($value === '1' ? ' checked' : '').'>';
			} else {
				$inputmode = in_array($type, array('decimal', 'integer', 'countmark', 'year', 'zip'), true)
					? ' inputmode="'.($type === 'decimal' ? 'decimal' : 'numeric').'"' : '';
				print '<input class="flat minwidth150 maxwidthonsmartphone" type="text" name="'.$name.'" id="'.$name.'" maxlength="160"'.$inputmode
					.($invalid ? ' aria-invalid="true"' : '').' value="'.dol_escape_htmltag($value).'">';
			}
			if ($invalid) {
				print ' <span class="error">'.$langs->trans($errors[$name]).'</span>';
			}
			print '</td></tr>';
		}
		print '</table></div>';
	}
	print '<p data-consuel-notice="cas_raccordement:cas4">'.$langs->trans('ConsuelCaseFour').'</p>';
	print '<p data-consuel-notice="branchement_type:surveillee">'.$langs->trans('ConsuelMonitoredSupply').'</p>';
	print '<p>'.$langs->trans('ConsuelSignatureInstructions').'</p>';
	if (!$canRender) {
		print '<div class="warning">'.$langs->trans('ConsuelPdfUnavailable').'</div>';
	}
	print '<div class="tabsAction">';
	print '<a class="butAction" href="'.dol_escape_htmltag($listUrl).'">'.$langs->trans('BackToList').'</a>';
	if ($draft !== null && $canRender) {
		$previewUrl = dol_buildpath('/procedurespv/raccordement/consuel_preview.php', 1).'?id='.$id.'&draft='.$key;
		print '<a class="butAction" target="_blank" rel="noopener noreferrer" href="'.dol_escape_htmltag($previewUrl).'">'.$langs->trans('ConsuelPreviewDraft').'</a>';
	}
	if ($canWrite) {
		print '<button type="submit" class="button button-save" name="action" value="save_draft">'.$langs->trans('ConsuelSaveDraft').'</button>';
		if ($draft !== null && $canRender) {
			print '<button type="submit" class="button" name="action" value="generate">'.$langs->trans('ConsuelGeneratePdf').'</button>';
		}
	}
	print '</div>';
	if ($canWrite) {
		print '</form>';
	}
}
print dol_get_fiche_end();
llxFooter();
$db->close();
