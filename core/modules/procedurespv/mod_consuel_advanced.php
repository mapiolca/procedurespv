<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once __DIR__.'/modules_consuel.php';

class mod_consuel_advanced extends ModeleNumRefConsuel
{
	public $name = 'advanced';
	public const MASK = 'PROCEDURESPV_CONSUEL_ADVANCED_MASK';
	public const INITIAL = 'CSL{yy}{mm}-{0000}';

	public function info($langs)
	{
		return $langs->trans('GenericNumRefModelDesc');
	}

	public function getNextValue($object)
	{
		return $this->nextForMask($object, getDolGlobalString(self::MASK, self::INITIAL));
	}
}
