<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'file');
define('NOTOKENRENEWAL', 1);
require __DIR__.'/bootstrap.inc.php';
$kind = GETPOST('kind','aZ09');
$version = GETPOSTINT('version');
if (!$user->hasRight('procedurespv','consuel','export') || !in_array($kind, $version ? array('form','diagram','zip','proof') : array('form','diagram','zip','menu'), true)) {
	accessforbidden();
}
if (!$project && ($version || !in_array($kind, array('form','menu'), true))) {
	accessforbidden();
}
require_once __DIR__.'/../class/pvconsuelpdf.class.php';
try {
	$values = PvConsuelForm::validate($object->form_code, $saved['values']);
	$extension = $kind === 'zip' ? 'zip' : 'pdf';
	if ($project) {
		$archive = new PvConsuelVersion($object);
		$versions = $archive->versions();
		if (!$version && $versions && in_array($object->status, array(Consuel::READY, Consuel::CORRECTED, Consuel::SUBMITTED, Consuel::VISA, Consuel::REFUSED), true)) {
			$version = (int) array_key_first($versions);
		}
	}
	if ($kind === 'menu') {
		require_once __DIR__.'/../lib/consuel_documents.lib.php';
		$menu = pvConsuelDocumentMenu($object, $project ? $source : null, $saved, $values, $version);
		header('Cache-Control: private, no-store');
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(array('html'=>$menu), JSON_THROW_ON_ERROR);
		exit;
	}
	if (!$version) {
		PvConsuelPdf::requireModels($db, $object->form_code, $kind);
	}
	if ($version) {
		if (!isset($versions[$version])) {
			accessforbidden();
		}
		$bytes = $archive->download($version, $kind, array_keys($source->products), array_keys($source->commercial), array_keys($source->files));
		if ($kind === 'proof') {
			$extension = pathinfo($versions[$version]->proof_name, PATHINFO_EXTENSION);
		}
	} elseif (!$project) {
		$bytes = ModelePDFConsuel::model($db, ModelePDFConsuel::MODELS[$object->form_code])->render($object->form_code, $values, $langs);
	} else {
		$roles = $saved['roles'];
		foreach ($source->products as $pid=>$line) {
			$roles[$pid] ??= $line['family'];
		}
		$files = PvConsuelPdf::read($db, $object, $source);
		if (!$files || ($kind !== 'diagram' && !$files['technical']) || ($kind !== 'form' && !$files['diagram'])) {
			$files = PvConsuelPdf::generate($project, $source, $object->form_code, $values, $roles, $langs);
		}
		if ($kind !== 'diagram' && !$files['technical']) {
			throw new RuntimeException('PVSetupNeeded');
		}
		if ($kind === 'zip') {
			if (array_diff($saved['files'], array_keys($source->files))) {
				throw new RuntimeException('PVProtected');
			}
			require_once __DIR__.'/../class/pvconsuelrenderer.class.php';
			$bytes = (new PvConsuelRenderer())->archive($source, $object->form_code, $values, $saved['files'], $files);
		} else {
			$bytes = $files[$kind === 'form' ? 'technical' : 'diagram'];
		}
	}
	if (!$bytes || $saved['revision'] !== $object->revision || $object->fetch($id) <= 0 || $saved['revision'] !== $object->revision) {
		throw new RuntimeException('PVConflict');
	}
	header('Cache-Control: private, no-store');
	header('X-Content-Type-Options: nosniff');
	$types = array('zip'=>'application/zip','pdf'=>'application/pdf','jpeg'=>'image/jpeg','jpg'=>'image/jpeg','png'=>'image/png');
	if (!isset($types[$extension])) {
		accessforbidden();
	}
	header('Content-Type: '.$types[$extension]);
	$inline = in_array($kind, array('form','diagram'), true) && GETPOST('attachment','alpha') === '0';
	header('Content-Disposition: '.($inline ? 'inline' : 'attachment').'; filename="'.dol_sanitizeFileName($object->ref).($version ? '-V'.$version : '').'-'.$kind.'.'.$extension.'"');
	echo $bytes;
} catch (Throwable $e) {
	$msg = $e->getMessage();
	if ($msg === 'PVAccess') {
		accessforbidden();
	}
	if ($kind === 'menu') {
		http_response_code(500);
		exit;
	}
	setEventMessages($langs->trans(in_array($msg, array('PVConflict','PVRequired','PVSetupNeeded','PVVersionError','PVModelDisabled','PVProtected','PVSize','PVZipError'), true) ? $msg : 'PVFailure'), null, 'errors');
	header('Location: '.$card);
}
exit;
