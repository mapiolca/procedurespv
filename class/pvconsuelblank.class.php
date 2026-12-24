<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
require_once __DIR__.'/consuel.class.php';

/** An unlinked worksheet is private to its creator until it acquires a project ACL. */
final class PvConsuelBlank
{
	private $db;
	private int $entity;
	private int $uid;
	private User $actor;

	public function __construct($db, User $actor)
	{
		global $conf;
		if (!$actor->id || !empty($actor->socid) || !$actor->hasRight('procedurespv','consuel','read')
			|| !$actor->hasRight('procedurespv','consuel','write') || !$conf->entity) {
			throw new RuntimeException('PVAccess');
		}
		$this->db = $db;
		$this->actor = $actor;
		$this->uid = (int) $actor->id;
		$this->entity = (int) $conf->entity;
	}

	public function create(string $model): int
	{
		$db = $this->db;
		$answers = PvConsuelForm::validate($model, array());
		$table = MAIN_DB_PREFIX.'pvproc_project_form';
		if (!$db->begin()) {
			throw new RuntimeException('PVDatabase');
		}
		try {
			$sql = 'INSERT INTO '.$table.' (entity,fk_project,fk_plant,form_code,answers,fk_user_modif)'
				.' VALUES ('.$this->entity.",NULL,0,'".$db->escape($model)."','".$db->escape(json_encode($answers, JSON_THROW_ON_ERROR))."',".$this->uid.')';
			if (!$db->query($sql) || !($id = (int) $db->last_insert_id($table))) {
				throw new RuntimeException('PVDatabase');
			}
			$dossier = new Consuel($db);
			$dossier->createForForm($id, $this->entity, $this->uid, 1);
			if ($dossier->fetch($id) <= 0) {
				throw new RuntimeException('PVDatabase');
			}
			PvConsuelLifecycle::notify($dossier, 'CREATE', $this->actor);
			if (!$db->commit()) {
				throw new RuntimeException('PVDatabase');
			}
			return $id;
		} catch (Throwable $e) {
			$db->rollback();
			throw $e;
		}
	}

	public function read(int $id, bool $lock = false): array
	{
		$sql = 'SELECT f.answers,f.revision,f.form_code FROM '.MAIN_DB_PREFIX.'pvproc_project_form f'
			.' JOIN '.MAIN_DB_PREFIX.'pvproc_consuel c ON c.rowid=f.rowid AND c.entity=f.entity'
			.' WHERE f.rowid='.$id.' AND f.entity='.$this->entity.' AND f.fk_project IS NULL AND c.status=0 AND c.fk_user_creat='.$this->uid
			.($lock ? ' FOR UPDATE' : '');
		$res = $this->db->query($sql);
		if (!$res) {
			throw new RuntimeException('PVDatabase');
		}
		$row = $this->db->fetch_object($res);
		$this->db->free($res);
		if (!$row) {
			throw new RuntimeException('PVAccess');
		}
		return array('id'=>$id, 'revision'=>(int) $row->revision, 'model'=>$row->form_code,
			'values'=>json_decode($row->answers, true, 8, JSON_THROW_ON_ERROR));
	}

	public function save(int $id, int $revision, array $values): void
	{
		$db = $this->db;
		if (!$db->begin()) {
			throw new RuntimeException('PVDatabase');
		}
		try {
			$row = $this->read($id, true);
			if ($row['revision'] !== $revision) {
				throw new RuntimeException('PVConflict');
			}
			$clean = PvConsuelForm::validate($row['model'], $values);
			$sql = 'UPDATE '.MAIN_DB_PREFIX."pvproc_project_form SET revision=revision+1, answers='".$db->escape(json_encode($clean, JSON_THROW_ON_ERROR))."'"
				.' WHERE rowid='.$id.' AND entity='.$this->entity.' AND fk_project IS NULL';
			$dossier = new Consuel($db);
			if (!$db->query($sql) || $dossier->fetch($id) <= 0) {
				throw new RuntimeException('PVDatabase');
			}
			PvConsuelLifecycle::notify($dossier, 'MODIFY', $this->actor);
			if (!$db->commit()) {
				throw new RuntimeException('PVDatabase');
			}
		} catch (Throwable $e) {
			$db->rollback();
			throw $e;
		}
	}

	/** Merge only empty, applicable answers. Never import a second connection case. */
	public static function complete(string $model, array $values, array $suggestions): array
	{
		$fields = array_merge(array_keys(PvConsuelForm::definition($model)['fields']), PvConsuelForm::PANEL);
		foreach ($fields as $name) {
			if (($values[$name] ?? '') !== '' || ($suggestions[$name] ?? '') === ''
				|| ($name === 'cas_raccordement' && (!empty($values['exception_case']) || ($values['raccordement'] ?? '') !== 'autoconso'))) {
				continue;
			}
			$values[$name] = $suggestions[$name];
			try {
				PvConsuelForm::validate($model, $values);
			} catch (InvalidArgumentException $e) {
				$values[$name] = '';
			}
		}
		return PvConsuelForm::validate($model, $values);
	}
}
