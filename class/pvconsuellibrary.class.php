<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** Personal, entity-scoped suggestions. No client file, account or signature is stored here. */
final class PvConsuelLibrary
{
	public const TYPES = array('panneau'=>'panel','micro'=>'micro','onduleur'=>'inverter','batterie'=>'battery');
	public const ENUMS = array('phase'=>array('mono','tri'), 'decouplage'=>array('integre','externe'), 'isolation'=>array('avec','sans'));
	public const NUMBERS = array('pmax'=>'Pmax (W)', 'voc'=>'Voc (V)', 'isc'=>'Isc (A)', 'tension_dc'=>'Udc (V)', 'energie_kwh'=>'kWh', 'nb_sous_ensembles'=>'PVQnb_sous_ensembles');
	public const INSTALLER = array('installateur','entreprise','telephone_technique');
	private $db;
	private int $entity;
	private int $uid;
	private string $scope;

	public function __construct($db, User $actor)
	{
		global $conf;
		if (empty($actor->id) || !empty($actor->socid) || !$actor->hasRight('procedurespv','consuel','write') || !$conf->entity) {
			throw new RuntimeException('PVAccess');
		}
		$this->db = $db;
		$this->uid = (int) $actor->id;
		$this->entity = (int) $conf->entity;
		$this->scope = 'entity='.$this->entity.' AND fk_user='.$this->uid;
	}

	private static function field($value): string
	{
		if ((!is_string($value) && !is_numeric($value)) || mb_strlen((string) $value) > 160 || preg_match('/[[:cntrl:]<>]/u', (string) $value)) {
			throw new InvalidArgumentException('PVInvalid');
		}
		return trim((string) $value);
	}

	public static function clean(array $entry): array
	{
		$type = self::field($entry['type'] ?? '');
		$name = self::field($entry['nom'] ?? '');
		$source = $entry['specs'] ?? array();
		if (!is_array($source) || ($type !== 'installer' && $name === '')) {
			throw new InvalidArgumentException('PVInvalid');
		}
		$specs = array();
		if ($type === 'installer') {
			$name = 'installer';
			foreach (self::INSTALLER as $key) {
				$specs[$key] = self::field($source[$key] ?? '');
			}
		} elseif ($type === 'town') {
			$specs['zip'] = self::field($source['zip'] ?? '');
			if (!preg_match('/^[0-9]{5}$/D', $specs['zip'])) {
				throw new InvalidArgumentException('PVInvalid');
			}
		} elseif (isset(self::TYPES[$type])) {
			foreach (self::ENUMS + self::NUMBERS as $key=>$allowed) {
				$value = self::field($source[$key] ?? '');
				if ($value === '') {
					continue;
				}
				if (is_array($allowed) ? !in_array($value, $allowed, true)
					: !preg_match($key === 'nb_sous_ensembles' ? '/^[1-9][0-9]{0,4}$/D' : '/^[0-9]{1,6}(?:[.,][0-9]{1,9})?$/D', $value)) {
					throw new InvalidArgumentException('PVInvalid');
				}
				$specs[$key] = $value;
			}
		} else {
			throw new InvalidArgumentException('PVInvalid');
		}
		return array('type'=>$type,'nom'=>$name,'specs'=>$specs);
	}

	public function entries(): array
	{
		$res = $this->db->query('SELECT rowid, payload FROM '.MAIN_DB_PREFIX.'pvproc_library WHERE '.$this->scope.' ORDER BY tms DESC, rowid DESC');
		if (!$res) {
			throw new RuntimeException('PVDatabase');
		}
		$out = array();
		while ($row = $this->db->fetch_object($res)) {
			$out[(int) $row->rowid] = json_decode($row->payload, true, 6, JSON_THROW_ON_ERROR);
		}
		$this->db->free($res);
		return $out;
	}

	public function forget(int $id): void
	{
		if (!$this->db->query('DELETE FROM '.MAIN_DB_PREFIX.'pvproc_library WHERE '.$this->scope.' AND rowid='.$id)) {
			throw new RuntimeException('PVDatabase');
		}
	}

	public function store(array $entries): void
	{
		$db = $this->db;
		if (!$entries || count($entries) > 1000) {
			throw new InvalidArgumentException('PVInvalid');
		}
		if (!$db->begin()) {
			throw new RuntimeException('PVDatabase');
		}
		try {
			foreach ($entries as $entry) {
				if (!is_array($entry)) {
					throw new InvalidArgumentException('PVInvalid');
				}
				$item = self::clean($entry);
				$kind = $item['type'];
				$key = hash('sha256', $kind.'|'.($item['specs']['zip'] ?? '').'|'.mb_strtolower($item['nom']));
				$data = $db->escape(json_encode($item, JSON_THROW_ON_ERROR));
				$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'pvproc_library (entity,fk_user,item_key,kind,payload) VALUES ('
					.$this->entity.','.$this->uid.",'".$key."','".$kind."','".$data."') ON DUPLICATE KEY UPDATE payload='".$data."'";
				if (!$db->query($sql)) {
					throw new RuntimeException('PVDatabase');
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

	public function learnTown(array $values): void
	{
		if (!empty($values['commune']) && preg_match('/^[0-9]{5}$/D', $values['code_postal'] ?? '')) {
			$this->store(array(array('type'=>'town','nom'=>$values['commune'],'specs'=>array('zip'=>$values['code_postal']))));
		}
	}
}
