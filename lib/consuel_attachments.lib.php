<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** Physical attachments only. Working documents and ZIP sources have separate, protected routes. */
function pvConsuelAttachments(Consuel $item, string $sortfield = 'name', string $sortorder = 'ASC', bool $metadata = false): array
{
	require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
	try {
		$dir = pvConsuelAttachmentDir($item);
	} catch (RuntimeException $e) {
		return array();
	}
	if (!is_dir($dir)) {
		return array();
	}
	$files = dol_dir_list($dir, 'files', 0, '\.pdf$', '', $sortfield, $sortorder === 'DESC' ? SORT_DESC : SORT_ASC, (int) $metadata);
	$archive = '/^'.preg_quote(dol_sanitizeFileName($item->ref), '/').'-V[1-9][0-9]*\.(form|diagram)\.pdf$/D';
	$result = array();
	foreach ($files as $file) {
		if (is_link($file['fullname']) || !is_readable($file['fullname'])) {
			continue;
		}
		if (preg_match($archive, $file['name'])) {
			// Recent FormFile versions accept permissions on individual rows.
			$file['permonobject'] = $file['permtoedit'] = 0;
		} elseif (!pvConsuelManualFile($file['name'])) {
			continue;
		}
		$result[] = $file;
	}
	return $result;
}

function pvConsuelAttachmentCount(Consuel $item, ?int $fileCount = null): int
{
	global $user;
	if (!$user->hasRight('procedurespv','consuel','export')) {
		return 0;
	}
	require_once DOL_DOCUMENT_ROOT.'/core/class/link.class.php';
	return ($fileCount ?? count(pvConsuelAttachments($item))) + max(0, (int) Link::count($item->db, $item->element, $item->id));
}

/** A second dot is reserved for immutable, versioned GED copies. */
function pvConsuelManualFile(string $name): bool
{
	return (bool) preg_match('/^[A-Za-z0-9_-]{1,160}\.pdf$/D', $name);
}

function pvConsuelAttachmentName(string $name): string
{
	if (!preg_match('/^(.+)\.pdf$/iD', $name, $match) || strpbrk($name, "/\\") !== false) {
		throw new InvalidArgumentException('PVAttachmentError');
	}
	$name = trim(preg_replace('/[^a-zA-Z0-9_-]+/', '_', dol_string_unaccent($match[1])), '_').'.pdf';
	if (!pvConsuelManualFile($name)) {
		throw new InvalidArgumentException('PVAttachmentError');
	}
	return $name;
}

/** Validate the entire selection before handing the multi-upload to Dolibarr. */
function pvConsuelPrepareUpload(array &$files, string $dir): void
{
	$max = (int) getMaxFileSizeArray()['maxmin'] * 1024;
	$multiple = is_array($files['name'] ?? null);
	$names = $multiple ? $files['name'] : array($files['name'] ?? '');
	if (!$names || array_values($names) !== $names) {
		throw new InvalidArgumentException('PVAttachmentError');
	}
	$clean = array();
	foreach ($names as $i=>$name) {
		$tmp = $multiple ? ($files['tmp_name'][$i] ?? '') : ($files['tmp_name'] ?? '');
		$error = $multiple ? ($files['error'][$i] ?? null) : ($files['error'] ?? null);
		if ($error !== UPLOAD_ERR_OK || !is_string($name) || !is_string($tmp) || !is_uploaded_file($tmp)
			|| ($max && filesize($tmp) > $max) || file_get_contents($tmp, false, null, 0, 5) !== '%PDF-') {
			throw new InvalidArgumentException('PVAttachmentError');
		}
		$filename = pvConsuelAttachmentName($name);
		if (in_array($filename, $clean, true) || file_exists($dir.'/'.$filename) || is_link($dir.'/'.$filename)) {
			throw new InvalidArgumentException('PVAttachmentError');
		}
		$clean[] = $filename;
	}
	$files['name'] = $multiple ? $clean : $clean[0];
}

/** Only store web links without embedded login details. */
function pvConsuelValidateLink(string $url): void
{
	if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~', $url)
		|| preg_match('/["<>]/', $url) || parse_url($url, PHP_URL_USER) !== null) {
		throw new InvalidArgumentException('PVInvalidLink');
	}
}

/** Scope every edit to the current object, including on cores without a link ownership check. */
function pvConsuelCheckLink(Consuel $item, int $linkid): void
{
	$link = new Link($item->db);
	if ($linkid <= 0 || $link->fetch($linkid) <= 0 || (int) $link->entity !== $item->entity
		|| $link->objecttype !== $item->element || (int) $link->objectid !== $item->id) {
		accessforbidden();
	}
}
