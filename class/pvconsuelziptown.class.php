<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** French site addresses for Dolibarr's ajax_multiautocompleter. */
final class PvConsuelZipTown
{
	/** Only a complete postcode absent from the dictionary may reach the public service. */
	public static function suggestions($db, string $zip, string $town, callable $fetch): array
	{
		$zip = trim($zip);
		$town = trim($town);
		$byZip = $zip !== '';
		if ($byZip ? ($town !== '' || !preg_match('/^[0-9]{2,5}$/D', $zip))
			: (mb_strlen($town) < 2 || !self::validTown($town))) {
			return array();
		}
		$exact = strlen($zip) === 5;
		$where = $byZip ? ($exact ? "z.zip = '".$zip."'" : "z.zip LIKE '".$zip."%'") : "z.town LIKE '".$db->escape($town)."%'";
		$sql = 'SELECT DISTINCT z.zip, z.town FROM '.MAIN_DB_PREFIX.'c_ziptown z'
			.' JOIN '.MAIN_DB_PREFIX.'c_country c ON c.rowid=z.fk_pays'
			." WHERE z.active=1 AND c.active=1 AND c.code='FR' AND ".$where
			.' ORDER BY '.($byZip ? 'z.zip, z.town' : 'z.town, z.zip').($exact ? '' : ' LIMIT 30');
		$res = $db->query($sql);
		if (!$res) {
			return array();
		}
		$items = array();
		while ($row = $db->fetch_object($res)) {
			$city = trim($row->town);
			if (preg_match('/^[0-9]{5}$/D', $row->zip) && self::validTown($city)) {
				$items[] = self::item($row->zip, $city, $byZip, 'dolibarr');
			}
		}
		$db->free($res);
		if ($items || !$exact) {
			return $items;
		}

		try {
			$result = $fetch('https://geo.api.gouv.fr/communes?codePostal='.$zip.'&fields=nom,codesPostaux');
			if (!empty($result['curl_error_no']) || (int) ($result['http_code'] ?? 0) !== 200) {
				return array();
			}
			$communes = json_decode($result['content'], true, 8, JSON_THROW_ON_ERROR);
		} catch (Throwable $e) {
			return array();
		}
		foreach (is_array($communes) ? $communes : array() as $commune) {
			if (!is_string($commune['nom'] ?? null) || !is_array($commune['codesPostaux'] ?? null)
				|| !in_array($zip, $commune['codesPostaux'], true)) {
				continue;
			}
			$city = trim($commune['nom']);
			if (self::validTown($city)) {
				$items[mb_strtolower($city)] = self::item($zip, $city, true, 'gouv');
			}
		}
		ksort($items, SORT_STRING);
		return array_values($items);
	}

	private static function validTown(string $town): bool
	{
		return (bool) preg_match("/^[\\p{L}][\\p{L}\\p{M} '.’()-]{0,159}$/uD", $town);
	}

	private static function item(string $zip, string $town, bool $byZip, string $source): array
	{
		return array('label'=>$zip.' '.$town, 'value'=>$byZip ? $zip : $town,
			'pv_code_postal'=>$zip, 'pv_commune'=>$town, 'source'=>$source);
	}
}
