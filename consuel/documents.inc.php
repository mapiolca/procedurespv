<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('PV_CONSUEL_ENTRY') || PV_CONSUEL_ENTRY !== 'card') {
	exit;
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/link.class.php';
$langs->loadLangs(array('link', 'errors', 'companies'));
$hookmanager->initHooks(array('consueldocument', 'globalcard'));
$formfile = new FormFile($db);
$modulepart = 'procedurespv';
$relativepathwithnofile = 'consuel-'.$object->entity.'/'.$object->documentKey().'/';
$moreparam = '&view=documents';
$param = '&id='.$object->id.$moreparam;
$backtopage = $card.$moreparam;
$permissiontoadd = $permtoedit = (int) ($write && getDolGlobalString('MAIN_UPLOAD_DOC'));
$sortfield = GETPOST('sortfield', 'aZ09');
if (!in_array($sortfield, array('name','size','date'), true)) {
	$sortfield = 'name';
}
$sortorder = strtoupper(GETPOST('sortorder', 'aZ09')) === 'DESC' ? 'DESC' : 'ASC';
$confirm = GETPOST('confirm', 'aZ09');
$upload = GETPOSTISSET('sendit');
$addlink = GETPOSTISSET('linkit');
$linkid = GETPOSTINT('linkid');
$urlfile = GETPOST('urlfile', 'alpha', 0, null, null, 1);
$mutating = $upload || $addlink || in_array($action, array('renamefile','confirm_updateline','confirm_deletefile'), true);

if (!in_array($action, array('', 'editfile','deletefile','renamefile','update','deletelink','confirm_updateline','confirm_deletefile'), true)
	|| ($upload && $addlink) || (($upload || $addlink) && $action !== '') || (!$upload && !empty($_FILES))
	|| (($action !== '' || $mutating) && (!$permissiontoadd || (!$export && !$upload)))) {
	accessforbidden();
}
// Dolibarr's native confirmation dialog submits a tokenized GET for deletions.
if ($mutating && (($_SERVER['REQUEST_METHOD'] !== 'POST' && $action !== 'confirm_deletefile')
	|| !currentToken() || !hash_equals(currentToken(), GETPOST('token', 'alpha')))) {
	accessforbidden();
}

$upload_dir = '';
try {
	$upload_dir = pvConsuelAttachmentDir($object, $upload);
} catch (RuntimeException $e) {
	// A new dossier may not have a document directory yet.
	if ($upload) {
		setEventMessages($langs->trans('PVDirectory'), null, 'errors');
		header('Location: '.$backtopage);
		exit;
	}
}

if ($mutating || $action !== '') {
	// The native handler also serves the generic file manager. Never allow a different directory,
	// an overwrite, a public share or a file name mask supplied by the request here.
	if (GETPOSTISSET('section') || GETPOSTINT('overwritefile') || GETPOST('savingdocmask', 'alpha')
		|| (GETPOST('section_dir', 'alpha') && GETPOST('section_dir', 'alpha') !== $relativepathwithnofile)
		|| GETPOST('shareenabled', 'alpha')) {
		accessforbidden();
	}
	if ($addlink && (GETPOST('objecttype', 'alpha') !== $object->element || GETPOSTINT('objectid') !== $object->id)) {
		accessforbidden();
	}
	if (in_array($action, array('update','deletelink','confirm_updateline'), true)
		|| ($action === 'confirm_deletefile' && !$urlfile)) {
		pvConsuelCheckLink($object, $linkid);
	}
	if ($action === 'editfile' || $action === 'deletefile' || ($action === 'confirm_deletefile' && $urlfile)) {
		$name = basename($urlfile);
		if ($linkid || !$upload_dir || $urlfile !== $relativepathwithnofile.$name || !pvConsuelManualFile($name)
			|| is_link($upload_dir.'/'.$name) || !is_file($upload_dir.'/'.$name)) {
			accessforbidden();
		}
	}
	try {
		if ($upload) {
			// Some cores infer public product sharing from the entire request URI.
			if (getDolGlobalString('PRODUCT_ALLOW_EXTERNAL_DOWNLOAD') && str_contains($_SERVER['REQUEST_URI'], 'product')) {
				accessforbidden();
			}
			if (!isset($_FILES['userfile'])) {
				throw new InvalidArgumentException('PVAttachmentError');
			}
			pvConsuelPrepareUpload($_FILES['userfile'], $upload_dir);
		}
		if ($action === 'renamefile' && GETPOST('renamefilesave','alpha')) {
			$from = GETPOST('renamefilefrom','alpha');
			if (!$upload_dir || !pvConsuelManualFile($from) || !is_file($upload_dir.'/'.$from) || is_link($upload_dir.'/'.$from)) {
				accessforbidden();
			}
			$to = pvConsuelAttachmentName(GETPOST('renamefileto','alpha'));
			if ($from !== $to && (file_exists($upload_dir.'/'.$to) || is_link($upload_dir.'/'.$to))) {
				throw new InvalidArgumentException('PVAttachmentError');
			}
			// dol_move maintains the GED index. Skip the separate, unscoped share update.
			unset($_GET['ecmfileid'], $_POST['ecmfileid'], $_GET['renamefileto']);
			$_POST['renamefileto'] = $to;
		}
		if ($addlink || ($action === 'confirm_updateline' && GETPOST('save','alpha'))) {
			pvConsuelValidateLink(GETPOST('link','alpha'));
		}
		if ($mutating) {
			include DOL_DOCUMENT_ROOT.'/core/actions_linkedfiles.inc.php';
		}
	} catch (InvalidArgumentException $e) {
		setEventMessages($langs->trans($e->getMessage() === 'PVInvalidLink' ? 'PVInvalidLink' : 'PVAttachmentError'), null, 'errors');
	}
	if ($mutating) {
		header('Location: '.$backtopage);
		exit;
	}
}

$filearray = $export ? pvConsuelAttachments($object, $sortfield, $sortorder, true) : array();
llxHeader('', $langs->trans('PVAttached').' '.$object->ref, '', '', 0, 0,
	array('/procedurespv/js/consuel-card.js'), $permissiontoadd ? array() : array('/procedurespv/js/consuel.css'),
	'', $permissiontoadd ? '' : 'pvconsuel-documents-readonly');
pvConsuelBanner($object, 'documents', $project, $saved, 0, count($filearray));
if ($export) {
	print '<div class="fichecenter"><table class="border tableforfield centpercent">';
	print '<tr><td class="titlefield">'.$langs->trans('NbOfAttachedFiles').'</td><td>'.count($filearray).'</td></tr>';
	print '<tr><td>'.$langs->trans('TotalSizeOfAttachedFiles').'</td><td>'.dol_print_size(array_sum(array_column($filearray, 'size')), 1, 1).'</td></tr>';
	print '</table></div>';
}
print dol_get_fiche_end();

if ($export) {
	// Older FormFile implementations only have permissions for the entire table.
	$readonly = array();
	if ((int) DOL_VERSION < 23 && $permissiontoadd) {
		$readonly = array_filter($filearray, static fn($file)=>isset($file['permtoedit']));
		$filearray = array_values(array_filter($filearray, static fn($file)=>!isset($file['permtoedit'])));
	}
	include DOL_DOCUMENT_ROOT.'/core/tpl/document_actions_post_headers.tpl.php';
	if ($readonly) {
		$formfile->list_of_documents(array_values($readonly), $object, $modulepart, $param, 0, $relativepathwithnofile, 0, 0,
			'', 0, $langs->trans('PVValidatedFiles'), '', 0, 0, $upload_dir, $sortfield, $sortorder);
	}
} else {
	if ($permissiontoadd) {
		$formfile->form_attach_new_file($backtopage, '', 0, 0, 1, 60, $object, '', 1, '', 0, 'formuserfile', '.pdf');
	}
	print '<p class="opacitymedium">'.$langs->trans('PVExportRequired').'</p>';
}
llxFooter();
$db->close();
