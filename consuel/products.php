<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
define('NOTOKENRENEWAL', 1);
define('PV_CONSUEL_ENTRY', 'products');
require __DIR__.'/bootstrap.inc.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$model = GETPOST('model','aZ09');
if (!PvConsuelProducts::allowed($user) || !$user->hasRight('procedurespv','consuel','write')
	|| GETPOSTINT('entitycheck') !== (int) $conf->entity || !isset(PvConsuelForm::MODELS[$model])) {
	accessforbidden();
}
header('Content-Type: application/json');
$term = trim(GETPOST('pvproduct','alphanohtml'));
$items = array();
if (mb_strlen($term) >= 2 && mb_strlen($term) <= 128) {
	$lines = PvConsuelProducts::read($db, $user, null, array('term'=>$term), 20);
	foreach ($lines as $id=>$line) {
		$info = PvConsuelProducts::details($line['specs'], $langs);
		$info[] = PvConsuelProducts::missing($line, $langs);
		$text = implode(' · ', array_filter($info));
		$fields = PvConsuelProducts::fields($line, $model);
		// Dolibarr renders the result label as HTML and writes the selected value into an input.
		$items[] = array('key'=>$id, 'value'=>$line['name'], 'label'=>dol_escape_htmltag($line['name'].($text ? ' — '.$text : '')),
			'productdata'=>json_encode(array('fields'=>$fields,'summary'=>$text,'url'=>pvConsuelProductUrl($id)), JSON_THROW_ON_ERROR));
	}
}
echo json_encode($items, JSON_THROW_ON_ERROR);
$db->close();
