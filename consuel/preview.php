<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('NOTOKENRENEWAL', 1);
define('PV_CONSUEL_ENTRY', 'preview');
require __DIR__.'/bootstrap.inc.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !currentToken() || !hash_equals(currentToken(), GETPOST('token','alpha',2))
	|| GETPOSTINT('entitycheck',2) !== (int) $conf->entity) {
	accessforbidden();
}
// Use the local dictionary only. No project or customer data goes to a third party.
if (GETPOSTISSET('postal')) {
	$zip = GETPOST('postal','alphanohtml',2);
	$towns = array();
	if (preg_match('/^[0-9]{5}$/D', $zip)) {
		$res = $db->query('SELECT DISTINCT z.town FROM '.MAIN_DB_PREFIX.'c_ziptown z JOIN '.MAIN_DB_PREFIX.'c_country c ON c.rowid=z.fk_pays'
			." WHERE z.active=1 AND c.code='FR' AND z.zip='".$zip."' ORDER BY z.town LIMIT 200");
		if ($res) {
			while ($row = $db->fetch_object($res)) {
				$towns[] = $row->town;
			}
			$db->free($res);
		}
	}
	header('Content-Type: application/json');
	echo json_encode($towns);
	exit;
}
if (!$user->hasRight('procedurespv','consuel','export') || !GETPOSTISSET('complete')) {
	accessforbidden();
}
require_once __DIR__.'/../core/modules/procedurespv/modules_consuel.php';
try {
	$model = GETPOST('model','aZ09',2);
	$answers = pvConsuelPosted($model);
	$marks = array();
	if (GETPOSTINT('manual',2)) {
		if (!GETPOSTINT('confirm_marks',2) || !$user->hasRight('procedurespv','consuel','write') || !extension_loaded('gd')) {
			throw new RuntimeException('PVMarkError');
		}
		PvConsuelForm::checkComplete($answers);
		foreach (array('signature','cachet') as $key) {
			$file = $_FILES[$key] ?? null;
			if (!$file) {
				continue;
			}
			if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2097152 || !is_uploaded_file($file['tmp_name'])) {
				throw new RuntimeException('PVMarkError');
			}
			$size = @getimagesize($file['tmp_name']);
			if (!$size || !in_array($size[2], array(IMAGETYPE_PNG, IMAGETYPE_JPEG), true) || $size[0] * $size[1] > 4000000
				|| !($image = @imagecreatefromstring(file_get_contents($file['tmp_name'])))) {
				throw new RuntimeException('PVMarkError');
			}
			imagesavealpha($image, true);
			ob_start();
			imagepng($image);
			$marks[$key] = array(ob_get_clean(), $size[0], $size[1]);
		}
		$date = GETPOST('mark_date','alphanohtml',2);
		if (!$marks || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
			throw new RuntimeException('PVMarkError');
		}
		$marks['date'] = $parts[3].'/'.$parts[2].'/'.$parts[1];
	}
	$enabled = ModelePDFConsuel::enabled($db);
	if (!isset($enabled[$model])) {
		throw new RuntimeException('PVModelDisabled');
	}
	$bytes = ModelePDFConsuel::model($db, $enabled[$model])->render($model, $answers, $langs, null, null, array(), $marks);
	header('Content-Type: application/pdf');
	header('Content-Disposition: inline; filename="Consuel-'.$model.'.pdf"');
	echo $bytes;
} catch (Throwable $e) {
	http_response_code(422);
	header('Content-Type: text/plain; charset=UTF-8');
	$key = $e->getMessage();
	echo $e instanceof LengthException ? $langs->transnoentities('PVTooLong', $langs->transnoentities('PVQ'.$key))
		: $langs->transnoentities(in_array($key, array('PVInvalid','PVExceptionError','PVRequired','PVMarkError','PVTemplateError','PVModelDisabled'), true) ? $key : 'PVFailure');
}
exit;
