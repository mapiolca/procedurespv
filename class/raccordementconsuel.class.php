<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__.'/consuelsc144c22.class.php';

/**
 * An editable SC 144C2-2 belongs to a raccordement and uses its entity.
 */
final class RaccordementConsuel
{
	public const TABLE = 'pvproc_consuel';
	/** @var DoliDB */
	private $db;

	/** @param DoliDB $db */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Use the native third-party entity and commercial perimeter for the beneficiary.
	 *
	 * @param Raccordement $parent
	 * @param User $user
	 */
	public static function canAccessBeneficiary($parent, $user): bool
	{
		if ((int) $parent->fk_soc <= 0) {
			return true;
		}

		return restrictedArea($user, 'societe', (int) $parent->fk_soc, '&societe', '', 'fk_soc', 'rowid', 0, 1) > 0;
	}

	/**
	 * @param Raccordement $parent
	 * @param User $user
	 * @param Translate $langs
	 * @return array<string,string>
	 */
	public function prefill($parent, $user, $langs): array
	{
		global $conf, $mysoc;
		$values = array(
			'installateur' => $user->getFullName($langs),
			'address' => trim(preg_replace('/\s+/u', ' ', (string) $parent->site_address_snapshot) ?? ''),
			'zip' => (string) $parent->site_zip_snapshot,
			'town' => (string) $parent->site_town_snapshot,
			'telephone_technique' => (string) $user->office_phone,
			'raccordement' => match ((string) $parent->type_exploitation) {
				'autoconsommation_totale', 'autoconsommation_surplus' => 'autoconso',
				'injection_totale' => 'point_livraison',
				default => '',
			},
		);

		// The current company profile belongs to the authenticated entity.
		if ((int) $parent->entity === (int) $conf->entity && is_object($mysoc)) {
			$values['entreprise'] = (string) $mysoc->name;
		}
		if ((int) $parent->fk_soc > 0 && $parent->fetch_thirdparty() > 0 && is_object($parent->thirdparty)) {
			$values['client'] = (string) $parent->thirdparty->name;
			$values['email'] = (string) $parent->thirdparty->email;
			$values['telephone'] = (string) $parent->thirdparty->phone;
		}
		if ($user->hasRight('produit', 'lire')) {
			require_once __DIR__.'/raccordementequipment.class.php';
			require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
			$equipment = new RaccordementEquipment($this->db);
			$lines = $equipment->fetchLines((int) $parent->id, RaccordementEquipment::TYPE_INVERTER);
			if (count($lines) === 1 && (int) $lines[0]['entity'] === (int) $parent->entity) {
				$product = new Product($this->db);
				if ($product->fetch($lines[0]['fk_product']) > 0
					&& in_array((string) ((int) $product->entity), explode(',', getEntity('product')), true)) {
					$values['marque_modele'] = trim((string) $product->label) ?: (string) $product->ref;
					$values['nb_onduleurs'] = (string) $lines[0]['quantity'];
				}
			}
		}

		return $values;
	}

	/**
	 * @param Raccordement $parent
	 * @return list<array{id:int,key:string,model:string,revision:int}>|null
	 */
	public function listDrafts($parent): ?array
	{
		$result = $this->db->query('SELECT rowid, draft_key, revision, answers FROM '.MAIN_DB_PREFIX.self::TABLE
			.' WHERE '.$this->scope($parent).' ORDER BY rowid');
		if (!$result) {
			return null;
		}
		$drafts = array();
		while (is_object($row = $this->db->fetch_object($result))) {
			$answers = json_decode((string) $row->answers, true);
			$drafts[] = array(
				'id' => (int) $row->rowid,
				'key' => (string) $row->draft_key,
				'model' => is_array($answers) && is_string($answers['marque_modele'] ?? null) ? $answers['marque_modele'] : '',
				'revision' => (int) $row->revision,
			);
		}
		$this->db->free($result);

		return $drafts;
	}

	/**
	 * @param Raccordement $parent
	 * @return array{id:int,revision:int,values:array<string,string>}|null|false
	 */
	public function findDraft($parent, string $key)
	{
		$result = $this->db->query('SELECT rowid, revision, answers FROM '.MAIN_DB_PREFIX.self::TABLE
			.' WHERE '.$this->scope($parent)." AND draft_key = '".$this->db->escape($key)."'");
		if (!$result) {
			return false;
		}
		$row = $this->db->fetch_object($result);
		$this->db->free($result);
		if (!is_object($row)) {
			return null;
		}
		$values = json_decode((string) $row->answers, true);
		if (!is_array($values)) {
			return false;
		}
		/** @var array<string,string> $answers */
		$answers = array_filter($values, 'is_string');

		return array('id' => (int) $row->rowid, 'revision' => (int) $row->revision, 'values' => $answers);
	}

	/**
	 * Parent-scoped lock serializes updates, generation and deletion.
	 *
	 * @param Raccordement $parent
	 */
	public function lockParent($parent): bool
	{
		$result = $this->db->query('SELECT rowid FROM '.MAIN_DB_PREFIX.$parent->table_element
			.' WHERE rowid = '.((int) $parent->id).' AND entity = '.((int) $parent->entity)
			." AND ref = '".$this->db->escape((string) $parent->ref)."' AND COALESCE(fk_soc, 0) = ".((int) $parent->fk_soc).' FOR UPDATE');
		if (!$result) {
			return false;
		}
		$found = is_object($this->db->fetch_object($result));
		$this->db->free($result);

		return $found;
	}

	/**
	 * @param Raccordement $parent
	 * @param User $user
	 * @param array<string,string> $values
	 * @return string Empty on success, otherwise a translation key
	 */
	public function saveDraft($parent, $user, string $key, int $revision, array $values): string
	{
		$payload = json_encode($values, JSON_UNESCAPED_UNICODE);
		if ($payload === false || $this->db->begin() <= 0) {
			return 'ConsuelSaveFailed';
		}
		if (!$this->lockParent($parent)) {
			$this->db->rollback();
			return 'ConsuelSaveFailed';
		}
		$current = $this->findDraft($parent, $key);
		if ($current === false) {
			$this->db->rollback();
			return 'ConsuelSaveFailed';
		}

		// Replaying identical content does not create another draft or revision.
		if ($current !== null && $current['values'] === $values) {
			$this->db->rollback();
			return '';
		}
		if (($current['revision'] ?? 0) !== $revision) {
			$this->db->rollback();
			return 'ConsuelDraftConflict';
		}
		if ($current === null) {
			$sql = 'INSERT INTO '.MAIN_DB_PREFIX.self::TABLE.' (entity, fk_raccordement, draft_key, answers, datec, fk_user_creat, fk_user_modif)'
				.' VALUES ('.((int) $parent->entity).', '.((int) $parent->id).", '".$this->db->escape($key)."', '".$this->db->escape($payload)."', '"
				.$this->db->idate(dol_now())."', ".((int) $user->id).', '.((int) $user->id).')';
		} else {
			$sql = 'UPDATE '.MAIN_DB_PREFIX.self::TABLE." SET answers = '".$this->db->escape($payload)."', revision = revision + 1, fk_user_modif = "
				.((int) $user->id).' WHERE '.$this->scope($parent).' AND rowid = '.$current['id'];
		}
		if (!$this->db->query($sql) || $this->db->commit() <= 0) {
			$this->db->rollback();
			return 'ConsuelSaveFailed';
		}

		return '';
	}

	/**
	 * @param Raccordement $parent
	 */
	public function deleteDrafts($parent): bool
	{
		return (bool) $this->db->query('DELETE FROM '.MAIN_DB_PREFIX.self::TABLE.' WHERE '.$this->scope($parent))
			|| $this->db->errno() === 'DB_ERROR_NOSUCHTABLE';
	}

	/** @param Raccordement $parent */
	private function scope($parent): string
	{
		return 'entity = '.((int) $parent->entity).' AND fk_raccordement = '.((int) $parent->id);
	}
}
