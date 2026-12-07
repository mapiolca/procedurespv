<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__.'/../core/modules/procedurespv/doc/pdf_raccordement_consuel.modules.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

/**
 * Storage and publication of a completed technical PDF on the parent record.
 */
final class ConsuelDocument
{
	public const NAME_PREFIX = 'CONSUEL-SC144C2-2-';

	/**
	 * Protect the generated identifier used by the native document access hook from renaming.
	 */
	public static function blocksRename(string $from, string $to): bool
	{
		return stripos(dol_sanitizeFileName($from, '_', 0), self::NAME_PREFIX) === 0
			|| stripos(dol_sanitizeFileName($to, '_', 0), self::NAME_PREFIX) === 0;
	}

	/** @param Raccordement $parent */
	public static function filename($parent, int $draftId, int $revision): string
	{
		return self::NAME_PREFIX.((int) $parent->id).'-'.$draftId.'-R'.$revision.'.pdf';
	}

	/** @param Raccordement $parent */
	public static function directory($parent, bool $create = false): string
	{
		global $conf;

		$entity = (int) $parent->entity;
		$root = $conf->procedurespv->multidir_output[$entity] ?? null;
		$ref = dol_sanitizeFileName((string) $parent->ref);
		if ($entity <= 0 || !is_string($root) || trim($root) === '' || in_array($ref, array('', '.', '..'), true)) {
			return '';
		}

		$directory = getMultidirOutput($parent, 'procedurespv', 1);
		if (!is_string($directory) || $directory === '' || str_starts_with($directory, 'error-')
			|| is_link($directory)) {
			return '';
		}

		if ($create && dol_mkdir($directory) < 0) {
			return '';
		}
		$realRoot = realpath($root);
		$realDir = realpath($directory);
		if ($realRoot === false || $realDir === false || $realDir !== rtrim($realRoot, '/\\').DIRECTORY_SEPARATOR.$ref) {
			return '';
		}

		return $realDir;
	}

	/**
	 * Render and attach an immutable revision. The caller locks the parent and commits the DB transaction.
	 *
	 * @param Raccordement $parent
	 * @param array<string,string> $values
	 * @return string Newly created file path, or empty when that revision is already present
	 */
	public static function attach($parent, string $filename, array $values): string
	{
		$dir = self::directory($parent, true);
		if ($dir === '') {
			throw new RuntimeException('CONSUEL document directory unavailable');
		}
		$path = $dir.DIRECTORY_SEPARATOR.$filename;
		if (is_link($path)) {
			throw new RuntimeException('CONSUEL document path is a link');
		}
		if (is_file($path)) {
			return '';
		}

		$bytes = (new pdf_raccordement_consuel())->render($values, false);
		$temporary = $dir.'/.'.bin2hex(random_bytes(16)).'.tmp';
		try {
			if (file_put_contents($temporary, $bytes, LOCK_EX) !== strlen($bytes)
				|| dol_move($temporary, $path, '0', 0, 0, 0) <= 0) {
				throw new RuntimeException('CONSUEL file write failed');
			}
		} finally {
			if (is_file($temporary)) {
				dol_delete_file($temporary, 1, 1, 1, null, false, 0);
			}
		}

		if (addFileIntoDatabaseIndex($dir, $filename, '', 'generated', 0, $parent) < 0) {
			dol_delete_file($path, 1, 1, 1, null, false, 0);
			throw new RuntimeException('CONSUEL native file index failed');
		}

		return $path;
	}
}
