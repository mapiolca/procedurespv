<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__.'/consuel.class.php';
require_once __DIR__.'/pvconsuelblank.class.php';

/** One versioned worksheet per project, plant and form. Attachments are live references. */
final class PvConsuelDraft
{
	/** @var DoliDB */
	private $db;
	private int $entity;
	private string $scope;
	private int $projectId;
	private int $plantId;
	private string $model;

	/** @param DoliDB $db */
	public function __construct($db, Project $project, int $plant, string $model)
	{
		global $conf;
		$this->db = $db;
		$this->entity = (int) $project->entity;
		if ($this->entity <= 0 || $plant < 0 || $this->entity !== (int) $conf->entity || (int) $project->id <= 0 || !isset(PvConsuelForm::MODELS[$model])) {
			throw new RuntimeException('PVInvalid');
		}
		$this->projectId = (int) $project->id;
		$this->plantId = $plant;
		$this->model = $model;
		$this->scope = 'entity = '.$this->entity.' AND fk_project = '.((int) $project->id).' AND fk_plant = '.$plant." AND form_code = '".$db->escape($model)."'";
	}

	/** @return array{revision:int,values:array,files:array,roles:array<int,string>} */
	public function load(): array
	{
		$db = $this->db;
		$res = $db->query('SELECT rowid, answers, revision FROM '.MAIN_DB_PREFIX.'pvproc_project_form WHERE '.$this->scope);
		if (!$res) {
			throw new RuntimeException('PVDatabase');
		}
		$item = $db->fetch_object($res);
		$db->free($res);
		$out = array('id'=>0, 'revision'=>0, 'values'=>array(), 'files'=>array(), 'roles'=>array());
		if (is_object($item)) {
			$out['id'] = (int) $item->rowid;
			$out['revision'] = (int) $item->revision;
			$out['values'] = json_decode($item->answers, true, 8, JSON_THROW_ON_ERROR);
			$res = $db->query('SELECT file_key FROM '.MAIN_DB_PREFIX.'pvproc_form_file WHERE entity = '.$this->entity.' AND fk_form = '.((int) $item->rowid));
			if (!$res) {
				throw new RuntimeException('PVDatabase');
			}
			while (is_object($line = $db->fetch_object($res))) {
				$out['files'][] = $line->file_key;
			}
			$db->free($res);
			$res = $db->query('SELECT fk_product, family FROM '.MAIN_DB_PREFIX.'pvproc_form_product WHERE entity = '.$this->entity.' AND fk_form = '.((int) $item->rowid));
			if (!$res) {
				throw new RuntimeException('PVDatabase');
			}
			while (is_object($line = $db->fetch_object($res))) {
				$out['roles'][(int) $line->fk_product] = $line->family;
			}
			$db->free($res);
		}
		return $out;
	}

	/**
	 * @param list<int> $productIds
	 * @return list<string>
	 */
	public function preferences(array $productIds): array
	{
		if (!$productIds) {
			return array();
		}
		foreach ($productIds as $id) {
			if (!is_int($id) || $id <= 0) {
				throw new RuntimeException('PVInvalid');
			}
		}
		$res = $this->db->query('SELECT file_key FROM '.MAIN_DB_PREFIX.'pvproc_preference WHERE entity = '.$this->entity.' AND fk_product IN ('.$this->db->sanitize(implode(',', $productIds)).')');
		if (!$res) {
			throw new RuntimeException('PVDatabase');
		}
		$keys = array();
		while (is_object($row = $this->db->fetch_object($res))) {
			$keys[] = $row->file_key;
		}
		$this->db->free($res);
		return $keys;
	}

	/**
	 * @param array<string,string> $values
	 * @param array<string,array> $offered Server-side inventory rebuilt with current permissions
	 * @param list<string> $selected
	 * @param array<int,string> $roles
	 */
	public function save(Project $project, int $plant, string $model, User $actor, int $revision, array $values, array $offered, array $selected, bool $remember, array $roles, ?PvConsuelSources $source = null, array $documents = array(), int $blankId = 0): int
	{
		$db = $this->db;
		$uid = (int) $actor->id;
		$entity = $this->entity;
		if ((int) $project->id !== $this->projectId || (int) $project->entity !== $entity || $plant !== $this->plantId || $model !== $this->model
			|| !Consuel::allowed($project, $actor, true) || array_diff($selected, array_keys($offered))) {
			throw new RuntimeException('PVInvalid');
		}
		$values = PvConsuelForm::validate($model, $values);
		$table = MAIN_DB_PREFIX.'pvproc_project_form';
		$json = $db->escape(json_encode($values, JSON_THROW_ON_ERROR));
		if (!$db->begin()) {
			throw new RuntimeException('PVDatabase');
		}
		try {
			$res = $db->query('SELECT rowid, revision FROM '.$table.' WHERE '.$this->scope.' FOR UPDATE');
			if (!$res) {
				throw new RuntimeException('PVDatabase');
			}
			$row = $db->fetch_object($res);
			$db->free($res);
			if ($blankId) {
				$blank = (new PvConsuelBlank($db, $actor))->read($blankId, true);
				if ($row || $blank['revision'] !== $revision || $blank['model'] !== $model) {
					throw new RuntimeException($row ? 'PVAlreadyLinked' : 'PVConflict');
				}
				if (!$db->query('UPDATE '.$table.' SET fk_project='.$this->projectId.', fk_plant='.$plant
					.' WHERE rowid='.$blankId.' AND entity='.$entity.' AND fk_project IS NULL')) {
					throw new RuntimeException('PVDatabase');
				}
				$row = (object) array('rowid'=>$blankId, 'revision'=>$revision);
			}
			if ((int) ($row->revision ?? 0) !== $revision) {
				throw new RuntimeException('PVConflict');
			}
			$dossier = new Consuel($db);
			if (!$row) {
				throw new RuntimeException('PVConflict');
			}
			$id = (int) $row->rowid;
			if ($dossier->fetch($id) <= 0 || !Consuel::editable($dossier->status)) {
				throw new RuntimeException('PVLocked');
			}
			$ok = $db->query("UPDATE ".$table." SET revision = revision + 1, answers = '".$json."', fk_user_modif = ".$uid." WHERE ".$this->scope);
			if (!$ok || !$id || !$db->query('DELETE FROM '.MAIN_DB_PREFIX.'pvproc_form_file WHERE entity = '.$entity.' AND fk_form = '.$id)) {
				throw new RuntimeException('PVDatabase');
			}
			$dossier->linkScope($id, $this->projectId, $plant);
			foreach ($source->commercial ?? array() as $item) {
				$dossier->link($id, $item['type'], $item['id']);
			}
			if ($source) {
				PvConsuelPdf::replace($db, $entity, $id, $revision+1, $documents);
			}
			// Update only the products still visible to this editor.
			foreach ($roles as $product => $family) {
				if (!is_int($product) || $product <= 0 || !in_array($family, PvConsuelForm::FAMILIES, true)) {
					throw new RuntimeException('PVInvalid');
				}
				$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'pvproc_form_product (entity,fk_form,fk_product,family) VALUES ('.$entity.','.$id.','.$product.",'".$db->escape($family)."')"
					.' ON DUPLICATE KEY UPDATE family = '."'".$db->escape($family)."'";
				if (!$db->query($sql)) {
					throw new RuntimeException('PVDatabase');
				}
			}
			foreach ($offered as $key => $file) {
				$pick = in_array($key, $selected, true);
				$hash = $db->escape($key);
				if ($pick && !$db->query('INSERT INTO '.MAIN_DB_PREFIX."pvproc_form_file (entity,fk_form,file_key) VALUES (".$entity.",".$id.",'".$hash."')")) {
					throw new RuntimeException('PVDatabase');
				}
				$product = (int) $file['product'];
				if ($remember && $product > 0) {
					$pref = MAIN_DB_PREFIX.'pvproc_preference';
					$sql = $pick ? 'INSERT INTO '.$pref." (entity,fk_product,file_key,fk_user_modif) VALUES (".$entity.",".$product.",'".$hash."',".$uid.') ON DUPLICATE KEY UPDATE fk_user_modif = '.$uid
						: 'DELETE FROM '.$pref.' WHERE entity = '.$entity.' AND fk_product = '.$product." AND file_key = '".$hash."'";
					if (!$db->query($sql)) {
						throw new RuntimeException('PVDatabase');
					}
				}
			}
			$dossier->revision++;
			PvConsuelLifecycle::notify($dossier, $blankId ? 'LINK' : 'MODIFY', $actor, $project);
			if (!$db->commit()) {
				throw new RuntimeException('PVDatabase');
			}
			return $id;
		} catch (Throwable $e) {
			$db->rollback();
			throw $e;
		}
	}
}
