<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'file');
require __DIR__.'/bootstrap.inc.php';
$kind = GETPOST('kind','aZ09');
$version = GETPOSTINT('version');
if (!$user->hasRight('procedurespv','consuel','export') || !in_array($kind, $version ? array('form','diagram','zip','proof') : array('form','diagram','zip'), true)) {
	accessforbidden();
}
if (!$project && ($version || $kind !== 'form')) {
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
	if ($version) {
		if (!isset($versions[$version])) {
			accessforbidden();
		}
		$bytes = $archive->download($version, $kind, array_keys($source->products), array_keys($source->commercial), array_keys($source->files));
		if ($kind === 'proof') {
			$extension = pathinfo($versions[$version]->proof_name, PATHINFO_EXTENSION);
		}
	} elseif (!$project) {
		$bytes = (new pdf_pvconsuel())->technical($object->form_code, $values, $langs);
	} else {
		$roles = $saved['roles'];
		foreach ($source->products as $pid=>$line) {
			$roles[$pid] ??= $line['family'];
		}
		$files = PvConsuelPdf::read($db, $object, $source);
		if (!$files || ($kind !== 'diagram' && !$files['technical'])) {
			$files = PvConsuelPdf::generate($project, $source, $object->form_code, $values, $roles, $langs);
		}
		if ($kind !== 'diagram' && !$files['technical']) {
			throw new RuntimeException('PVSetupNeeded');
		}
		if ($kind === 'zip') {
			if (array_diff($saved['files'], array_keys($source->files))) {
				throw new RuntimeException('PVProtected');
			}
			$bytes = (new pdf_pvconsuel())->archive($project, $source, $object->form_code, $values, $roles, $saved['files'], $langs, $files);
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
	header('Content-Disposition: attachment; filename="'.$object->ref.($version ? '-V'.$version : '').'-'.$kind.'.'.$extension.'"');
	echo $bytes;
} catch (Throwable $e) {
	$msg = $e->getMessage();
	if ($msg === 'PVAccess') {
		accessforbidden();
	}
	setEventMessages($langs->trans(in_array($msg, array('PVConflict','PVRequired','PVSetupNeeded','PVVersionError','PVProtected','PVSize','PVZipError'), true) ? $msg : 'PVFailure'), null, 'errors');
	header('Location: '.$card);
}
exit;
