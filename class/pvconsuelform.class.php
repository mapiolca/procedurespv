<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

final class PvConsuelForm
{
	public const FAMILIES = array('panel','micro','inverter','battery','ac','dc','protection','backup','gateway','optimizer','other');
	public const PANEL = array('panneau_modele','panneau_nb_serie','panneau_voc','panneau_isc');
	public const MODELS = array('c22'=>'SC 144C2-2', 'a5'=>'SC 144A-5', 'c5'=>'SC 144C-5');

	/** @param array<string,string> $answers */
	public static function checkComplete(array $answers): void
	{
		foreach (array('client','adresse','commune','code_postal','raccordement') as $key) {
			if (empty($answers[$key])) {
				throw new RuntimeException('PVRequired');
			}
		}
		if ($answers['raccordement'] === 'autoconso' && empty($answers['cas_raccordement']) && empty($answers['exception_case'])) {
			throw new RuntimeException('PVRequired');
		}
	}

	/** @return array{sha256:string,pages:int,fields:array<string,list<string>>,placements:array} */
	public static function definition(string $model): array
	{
		if (!isset(self::MODELS[$model])) {
			throw new InvalidArgumentException('PVInvalid');
		}
		static $models = array();
		return $models[$model] ??= json_decode((string) file_get_contents(__DIR__.'/../resources/sc-'.$model.'.json'), true, 16, JSON_THROW_ON_ERROR);
	}

	/**
	 * @param array<string,string> $values
	 * @param array<string,string> $conditions
	 */
	public static function applies(array $values, array $conditions): bool
	{
		foreach ($conditions as $key => $expected) {
			$actual = $values[$key] ?? '';
			if ($actual === '' || ($expected[0] === '!' ? $actual === substr($expected, 1) : $actual !== $expected)) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param array<string,mixed> $input
	 * @return array<string,string>
	 */
	public static function validate(string $model, array $input): array
	{
		$clean = array();
		foreach (self::definition($model)['fields'] as $key => $options) {
			$value = $input[$key] ?? '';
			if (!is_string($value) || mb_strlen($value) > 160 || preg_match('/[\x00-\x1f<>]/u', $value)) {
				throw new InvalidArgumentException('PVInvalid');
			}
			$value = trim($value);
			if ($value !== '') {
				if ($options && !in_array($value, $options, true)) {
					throw new InvalidArgumentException('PVInvalid');
				}
				if (!$options && !in_array($key, array('adresse','client','code_postal','commune','email','entreprise','installateur','telephone','telephone_technique','reference_ensemble_batterie','reference_onduleur_chargeur','marque_modele','marque_modele_5a','source_ac','source_dc','autre_type_batterie','date_ref','date_mise_sous_tension'), true)) {
					if (!preg_match('/^\d+(?:[,.]\d+)?$/D', $value) || (preg_match('/^nb_|_nombre$/', $key) && (!ctype_digit($value) || (int) $value < 1))) {
						throw new InvalidArgumentException('PVInvalid');
					}
				}
				if ($key === 'date_mise_sous_tension' && !preg_match('/^[12][0-9]{3}$/D', $value)) {
					throw new InvalidArgumentException('PVInvalid');
				}
				if ($key === 'date_ref' && (!preg_match('~^(\d\d)/(\d\d)/(\d{4})$~D', $value, $parts) || !checkdate((int) $parts[2], (int) $parts[1], (int) $parts[3]))) {
					throw new InvalidArgumentException('PVInvalid');
				}
				if ($key === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
					throw new InvalidArgumentException('PVInvalid');
				}
			}
			$clean[$key] = $value;
		}
		if (!empty($clean['cas_raccordement']) && !in_array($clean['cas_raccordement'], array('cas1','cas2'), true)) {
			throw new InvalidArgumentException('PVInvalid');
		}
		if ($clean['raccordement'] !== 'autoconso') {
			$clean['cas_raccordement'] = $clean['tableau_type'] = '';
		}
		// Exceptional cases have their own explicit entry. They are never inferred from equipment or history.
		$exception = $input['exception_case'] ?? '';
		$reason = $input['exception_reason'] ?? '';
		if ($exception !== '' || $reason !== '') {
			if ($clean['raccordement'] !== 'autoconso' || $clean['cas_raccordement'] !== ''
				|| !in_array($exception, array('cas3','cas4'), true) || !is_string($reason)
				|| trim($reason) === '' || mb_strlen($reason) > 160 || preg_match('/[\x00-\x1f<>]/u', $reason)) {
				throw new InvalidArgumentException('PVExceptionError');
			}
			$clean['exception_case'] = $exception;
			$clean['exception_reason'] = trim($reason);
		}
		foreach (self::PANEL as $name) {
			$value = $input[$name] ?? '';
			if ($value === '') {
				continue;
			}
			if (!is_string($value) || mb_strlen($value) > 160 || preg_match('/[[:cntrl:]<>]/u', $value)
				|| ($name === 'panneau_nb_serie' && !preg_match('/^[1-9][0-9]{0,4}$/D', $value))
				|| (in_array($name, array('panneau_voc','panneau_isc'), true) && !preg_match('/^[0-9]{1,6}(?:[.,][0-9]{1,9})?$/D', $value))) {
				throw new InvalidArgumentException('PVInvalid');
			}
			$clean[$name] = trim($value);
		}
		return $clean;
	}

	/**
	 * Extract dependencies shared by all printed occurrences of a field.
	 * @param array $placements
	 * @return array<string,array<string,string>>
	 */
	public static function dependencies(array $placements): array
	{
		$rules = array();
		foreach ($placements as [, , , $key, $when]) {
			if ($key === '') {
				$key = array_key_last($when);
				foreach (array('cas_raccordement','tableau_type','branchement_type','exception_case') as $candidate) {
					if (isset($when[$candidate])) {
						$key = $candidate;
						break;
					}
				}
				unset($when[$key]);
			}
			if ($key !== null) {
				$rules[$key] = isset($rules[$key]) ? array_intersect_assoc($rules[$key], $when) : $when;
			}
		}
		return array_filter($rules);
	}

	public static function directory(bool $create = false): string
	{
		global $conf;
		$id = (int) $conf->entity;
		$base = $conf->procedurespv->multidir_output[$id] ?? null;
		if ($id <= 0 || !is_string($base) || trim($base) === '') {
			throw new RuntimeException('PVDirectory');
		}
		$root = getMultidirOutput(null, 'procedurespv', 0);
		if (!$root || str_starts_with($root, 'error-') || realpath($base) === false || realpath($base) !== realpath($root)) {
			throw new RuntimeException('PVDirectory');
		}
		$path = $root.'/consuel-'.$id;
		if ($create && !is_dir($path) && dol_mkdir($path) < 0) {
			throw new RuntimeException('PVDirectory');
		}
		if (!is_dir($path) || is_link($path) || dirname((string) realpath($path)) !== realpath($base)) {
			throw new RuntimeException('PVDirectory');
		}
		return $path;
	}

	/** Recover only allowlisted PDF bytes. Never serve, persist or evaluate the uploaded HTML. */
	public static function templates(string $html): void
	{
		$files = array();
		foreach (self::MODELS as $code => $label) {
			if (!preg_match('~\b'.$code.':\s*\{\s*b64:\s*"([A-Za-z0-9+/=]+)"~', $html, $match)
				|| !preg_match('~const TEMPLATE_B64 = "([A-Za-z0-9+/=]+)"~', (string) base64_decode($match[1], true), $part)) {
				throw new RuntimeException('PVTemplateError');
			}
			$pdf = base64_decode($part[1], true);
			if (!$pdf || !hash_equals(self::definition($code)['sha256'], hash('sha256', $pdf))) {
				throw new RuntimeException('PVTemplateError');
			}
			$files[$code] = $pdf;
		}
		$dir = self::directory(true);
		foreach ($files as $code => $bytes) {
			$path = $dir.'/'.$code.'.pdf';
			if (is_link($path) || (file_exists($path) && hash_file('sha256', $path) !== hash('sha256', $bytes))) {
				throw new RuntimeException('PVTemplateError');
			}
			if (!file_exists($path)) {
				$fp = fopen($path, 'xb');
				if (!$fp) {
					throw new RuntimeException('PVDirectory');
				}
				try {
					if (fwrite($fp, $bytes) !== strlen($bytes)) {
						throw new RuntimeException('PVDirectory');
					}
				} finally {
					fclose($fp);
				}
			}
		}
	}

	public static function template(string $code): string
	{
		$def = self::definition($code);
		$path = self::directory().'/'.$code.'.pdf';
		if (!is_file($path) || is_link($path) || !hash_equals($def['sha256'], (string) hash_file('sha256', $path))) {
			throw new RuntimeException('PVTemplateError');
		}
		return $path;
	}

	/** @return array<string,bool> */
	public static function availability(): array
	{
		$tests = array('PVZip'=>class_exists('ZipArchive'), 'PVEngine'=>!getDolGlobalString('MAIN_DISABLE_TCPDI') && is_readable(DOL_DOCUMENT_ROOT.'/includes/tcpdi/tcpdi.php'),
			'PVPlants'=>isModEnabled('powerplantpv') && is_readable(dol_buildpath('/powerplantpv/class/powerplantpvprojectlink.class.php', 0)),
			'PVLegal'=>isModEnabled('lmdbattestationslegales') && is_readable(dol_buildpath('/lmdbattestationslegales/class/attestationdocuments.class.php', 0)));
		foreach (self::MODELS as $code => $label) {
			try {
				self::template($code);
				$tests[$code] = true;
			} catch (RuntimeException $exception) {
				$tests[$code] = false;
			}
		}
		return $tests;
	}
}
