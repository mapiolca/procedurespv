<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('NOTOKENRENEWAL', 1);
define('PV_CONSUEL_ENTRY', 'ziptown');
require __DIR__.'/bootstrap.inc.php';
require_once __DIR__.'/../class/pvconsuelziptown.class.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if (!$user->hasRight('procedurespv','consuel','write') || GETPOSTINT('entitycheck') !== (int) $conf->entity) {
	accessforbidden();
}
header('Content-Type: application/json');
$fetch = static function (string $url) use ($conf) {
	require_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';
	// Older Dolibarr versions only support timeouts through request-local settings.
	$conf->global->MAIN_USE_CONNECT_TIMEOUT = 2;
	$conf->global->MAIN_USE_RESPONSE_TIMEOUT = 4;
	return getURLContent($url, 'GET', '', 0, array('Accept: application/json'), array('https'), 0, 1);
};
echo json_encode(PvConsuelZipTown::suggestions($db, GETPOST('pv_code_postal','alphanohtml'), GETPOST('pv_commune','alphanohtml'), $fetch), JSON_THROW_ON_ERROR);
$db->close();
