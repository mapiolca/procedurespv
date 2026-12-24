<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('PV_CONSUEL_ENTRY', 'list');
require __DIR__.'/bootstrap.inc.php';
require __DIR__.'/list.inc.php';

llxHeader('', $title);
require __DIR__.'/tpl/list.tpl.php';
llxFooter();
$db->close();
