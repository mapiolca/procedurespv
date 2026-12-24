<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'file');
require __DIR__.'/bootstrap.inc.php';
$kind = GETPOST('kind','aZ09');
if (!$user->hasRight('procedurespv','consuel','export') || !in_array($kind, array('form','diagram','zip'), true)) {
	accessforbidden();
}
if (!$project && $kind !== 'form') {
	accessforbidden();
}
require_once __DIR__.'/../class/pvconsuelpdf.class.php';
try {
	$values = PvConsuelForm::validate($object->form_code, $saved['values']);
	if (!$project) {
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
	header('Content-Type: application/'.($kind === 'zip' ? 'zip' : 'pdf'));
	header('Content-Disposition: attachment; filename="'.$object->ref.'-'.$kind.'.'.($kind === 'zip' ? 'zip' : 'pdf').'"');
	echo $bytes;
} catch (Throwable $e) {
	$msg = $e->getMessage();
	setEventMessages($langs->trans(in_array($msg, array('PVConflict','PVRequired','PVSetupNeeded','PVProtected','PVSize','PVZipError'), true) ? $msg : 'PVFailure'), null, 'errors');
	header('Location: '.$card);
}
exit;
