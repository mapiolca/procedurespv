<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once __DIR__.'/../core/modules/procedurespv/modules_consuel.php';
require_once __DIR__.'/../core/modules/procedurespv/mod_consuel_advanced.php';

function pvConsuelConstant($db, string $key, string $value, int $entity): void
{
	if (dolibarr_set_const($db, $key, $value, 'chaine', 0, '', $entity) <= 0) {
		throw new RuntimeException('PVDatabase');
	}
}

/** Install only once per entity. A missing model after initialisation means the admin disabled it. */
function pvInstallConsuelModels($db, int $entity): void
{
	$marker = 'PROCEDURESPV_CONSUEL_MODELS_INITIALIZED';
	$db->begin();
	try {
		$res = $db->query("SELECT name FROM ".MAIN_DB_PREFIX."const WHERE entity=".$entity." AND name LIKE 'PROCEDURESPV_CONSUEL_%'");
		if (!$res) {
			throw new RuntimeException('PVDatabase');
		}
		$existing = array();
		while ($row = $db->fetch_object($res)) {
			$existing[$row->name] = true;
		}
		$db->free($res);
		if (!isset($existing[$marker])) {
			$active = ModelePDFConsuel::enabled($db);
			foreach (array_diff(ModelePDFConsuel::MODELS, $active) as $name) {
				if (addDocumentModel($name, 'consuel') <= 0) {
					throw new RuntimeException('PVDatabase');
				}
			}
			foreach (array(ModeleNumRefConsuel::ADDON=>ModeleNumRefConsuel::STANDARD, mod_consuel_advanced::MASK=>mod_consuel_advanced::INITIAL, $marker=>'1') as $key=>$value) {
				if (!isset($existing[$key])) {
					pvConsuelConstant($db, $key, $value, $entity);
				}
			}
		}
		if (!$db->commit()) {
			throw new RuntimeException('PVDatabase');
		}
	} catch (Throwable $e) {
		$db->rollback();
		throw $e;
	}
}

function pvUpdateConsuelModel($db, int $entity, string $action, string $name): void
{
	$item = new Consuel($db);
	$numbers = ModeleNumRefConsuel::models();
	if ($action === 'updateMask') {
		// Reject an invalid mask intact. The default HTML filter silently removes path separators.
		$input = GETPOST('maskvalue', 'none', 2, null, null, 1);
		$mask = is_string($input) ? trim($input) : '';
		if (!$numbers['mod_consuel_advanced']->nextForMask($item, $mask)) {
			throw new RuntimeException('PVNumberError');
		}
		pvConsuelConstant($db, mod_consuel_advanced::MASK, $mask, $entity);
		return;
	}
	if ($action === 'setmod') {
		if (!isset($numbers[$name]) || !$numbers[$name]->canBeActivated($item)) {
			throw new RuntimeException('PVNumberError');
		}
		pvConsuelConstant($db, ModeleNumRefConsuel::ADDON, $name, $entity);
		return;
	}
	if (!in_array($name, ModelePDFConsuel::MODELS, true)) {
		throw new RuntimeException('PVInvalid');
	}
	$db->begin();
	try {
		$active = in_array($name, ModelePDFConsuel::enabled($db), true);
		$default = getDolGlobalString(ModelePDFConsuel::ADDON);
		if ($action === 'set' && !$active) {
			if (addDocumentModel($name, 'consuel') <= 0) {
				throw new RuntimeException('PVDatabase');
			}
		} elseif ($action === 'del' && $active) {
			if (delDocumentModel($name, 'consuel') <= 0) {
				throw new RuntimeException('PVDatabase');
			}
			if ($name === $default) {
				pvConsuelConstant($db, ModelePDFConsuel::ADDON, '', $entity);
			}
		} elseif ($action === 'setdoc' && $active) {
			pvConsuelConstant($db, ModelePDFConsuel::ADDON, $name, $entity);
		} elseif ($action === 'unsetdoc' && $name === $default) {
			pvConsuelConstant($db, ModelePDFConsuel::ADDON, '', $entity);
		} else {
			throw new RuntimeException('PVInvalid');
		}
		if (!$db->commit()) {
			throw new RuntimeException('PVDatabase');
		}
	} catch (Throwable $e) {
		$db->rollback();
		throw $e;
	}
}
