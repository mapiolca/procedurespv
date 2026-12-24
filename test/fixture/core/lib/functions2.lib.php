<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
function getDolGlobalString($key, $default = '') { return $GLOBALS['settings'][$key] ?? $default; }
function dol_now() { return time(); }
function getListOfModels($db, $type)
{
	return $type === 'consuel' ? $GLOBALS['pdfModels'] : array();
}
// Record the exact native API call. Mask expansion is tested on Dolibarr itself.
function get_next_value($db, $mask, $table, $field, $where, $soc, $date, $mode, $shared, $user, $entity)
{
	$GLOBALS['numberCall'] = array($mask,$table,$field,$mode,$shared,$entity);
	return $GLOBALS['nextNumber'] ?? 'CSL-000001';
}
