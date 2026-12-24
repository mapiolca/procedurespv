<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if (isset($_GET['specimen']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
	define('NOTOKENRENEWAL', 1);
}
define('CSRFCHECK_WITH_TOKEN', 1);
$loaded = 0;
if (file_exists(__DIR__.'/../../main.inc.php')) {
	$loaded = require __DIR__.'/../../main.inc.php';
} elseif (file_exists(__DIR__.'/../../../main.inc.php')) {
	$loaded = require __DIR__.'/../../../main.inc.php';
}
if (!$loaded) {
	die('Include of main fails');
}
/** @var Translate $langs */
$langs->loadLangs(array('procedurespv@procedurespv', 'projects', 'products', 'admin'));

$section = 'setup';
require __DIR__.'/../lib/admin.inc.php';
