<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once __DIR__.'/modules_consuel.php';

class mod_consuel_standard extends ModeleNumRefConsuel
{
	public $name = 'standard';
	public function info($langs)
	{
		return $langs->trans('PVStandardNumber');
	}

	public function getNextValue($object)
	{
		return $this->nextForMask($object, 'CSL-{000000}');
	}
}
