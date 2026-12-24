<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** Immutable approved versions. A worksheet revision is only a concurrency token. */
final class PvConsuelVersion
{
	private $db;
	private string $scope;
	private Consuel $item;

	public function __construct(Consuel $item)
	{
		global $conf;
		if (!$item->id || !$item->fk_project || !$item->entity || (int) $conf->entity !== $item->entity) {
			throw new RuntimeException('PVAccess');
		}
		$this->item = $item;
		$this->db = $item->db;
		$this->scope = 'entity='.(int) $item->entity.' AND fk_consuel='.(int) $item->id;
	}

	private function query(string $sql)
	{
		$res = $this->db->query($sql);
		if (!$res) {
			throw new RuntimeException('PVDatabase');
		}
		return $res;
	}

	/** Metadata only, even when the dossier has many large archives. */
	public function versions(): array
	{
		$res = $this->query('SELECT version_no,revision,date_validation,date_deposit,reason,proof_name,fk_user_valid,fk_user_deposit'
			.' FROM '.MAIN_DB_PREFIX.'pvproc_consuel_version WHERE '.$this->scope.' ORDER BY version_no DESC');
		$rows = array();
		while ($row = $this->db->fetch_object($res)) {
			$rows[(int) $row->version_no] = $row;
		}
		$this->db->free($res);
		return $rows;
	}

	/** Validate the same answers as the PDFs, before taking the worksheet lock. */
	public function prepare(Project $project, PvConsuelSources $source, array $saved, array $proof = array()): array
	{
		global $langs;
		require_once __DIR__.'/pvconsuelpdf.class.php';
		$item = $this->item;
		if ($saved['id'] !== $item->id || $saved['revision'] !== $item->revision || $item->fk_project !== (int) $project->id) {
			throw new RuntimeException('PVConflict');
		}
		$values = PvConsuelForm::validate($item->form_code, $saved['values']);
		PvConsuelForm::checkComplete($values);
		if (array_diff($saved['files'], array_keys($source->files))) {
			throw new RuntimeException('PVProtected');
		}
		$roles = $saved['roles'];
		foreach ($source->products as $pid=>$line) {
			$roles[$pid] ??= $line['family'];
		}
		PvConsuelPdf::requireModels($this->db, $item->form_code, 'zip');
		$files = PvConsuelPdf::read($this->db, $item, $source);
		if (empty($files['technical']) || empty($files['diagram'])) {
			$files = PvConsuelPdf::generate($project, $source, $item->form_code, $values, $roles, $langs);
		}
		if (empty($files['technical']) || empty($files['diagram']) || !class_exists('ZipArchive')) {
			throw new RuntimeException('PVSetupNeeded');
		}
		require_once __DIR__.'/pvconsuelrenderer.class.php';
		$archive = (new PvConsuelRenderer())->archive($source, $item->form_code, $values, $saved['files'], $files);
		$documents = array('form'=>$files['technical'], 'diagram'=>$files['diagram'], 'zip'=>$archive);
		if ($proof) {
			$documents['proof'] = $proof['bytes'];
		}
		return array('revision'=>$item->revision, 'documents'=>$documents, 'proof_name'=>$proof['name'] ?? '',
			'files'=>$saved['files'], 'products'=>array_keys($source->products), 'commercial'=>array_keys($source->commercial));
	}

	/** The caller owns the transaction and holds the shared worksheet lock. */
	public function validate(int $revision, int $uid, string $reason, string $answers, array $prepared): void
	{
		$db = $this->db;
		$files = $prepared['documents'] ?? array();
		if (($prepared['revision'] ?? 0) !== $revision || empty($files['form']) || empty($files['diagram']) || empty($files['zip'])
			|| !empty($prepared['proof_name']) !== !empty($files['proof'])) {
			throw new RuntimeException('PVVersionError');
		}
		$number = (int) array_key_first($this->versions()) + 1;
		$snapshot = array('values'=>json_decode($answers, true, 8, JSON_THROW_ON_ERROR), 'files'=>$prepared['files'],
			'products'=>$prepared['products'], 'commercial'=>$prepared['commercial'], 'hashes'=>array());
		foreach ($files as $kind=>$bytes) {
			if (!in_array($kind, array('form','diagram','zip','proof'), true)) {
				throw new RuntimeException('PVInvalid');
			}
			$snapshot['hashes'][$kind] = hash('sha256', $bytes);
		}
		$key = $this->item->entity.','.$this->item->id.','.$number;
		$this->query('INSERT INTO '.MAIN_DB_PREFIX.'pvproc_consuel_version'
			.' (entity,fk_consuel,version_no,revision,date_validation,fk_user_valid,reason,proof_name,snapshot)'
			.' VALUES ('.$key.','.($revision + 1).',CURRENT_TIMESTAMP,'.$uid.",'".$db->escape($reason)."','"
			.$db->escape($prepared['proof_name'])."','".$db->escape(json_encode($snapshot, JSON_THROW_ON_ERROR))."')");
		// Split large ZIPs below max_allowed_packet. Rollback includes every part.
		foreach ($files as $kind=>$bytes) {
			$size = strlen($bytes);
			for ($offset = 0, $part = 0; $offset < $size; $offset += 524288, $part++) {
				$this->query('INSERT INTO '.MAIN_DB_PREFIX.'pvproc_consuel_version_file (entity,fk_consuel,version_no,kind,part_no,content)'
					.' VALUES ('.$key.",'".$kind."',".$part.",'".base64_encode(substr($bytes, $offset, 524288))."')");
			}
		}
	}

	public function deposit(int $revision, int $uid): void
	{
		$rows = $this->versions();
		$latest = reset($rows);
		if (!$latest || (int) $latest->revision !== $revision || $latest->date_deposit) {
			throw new RuntimeException('PVVersionRequired');
		}
		$this->query('UPDATE '.MAIN_DB_PREFIX.'pvproc_consuel_version SET date_deposit=CURRENT_TIMESTAMP,fk_user_deposit='.$uid
			.' WHERE '.$this->scope.' AND revision='.$revision.' AND date_deposit IS NULL');
	}

	public function snapshot(int $number): array
	{
		$res = $this->query('SELECT snapshot FROM '.MAIN_DB_PREFIX.'pvproc_consuel_version WHERE '.$this->scope.' AND version_no='.$number);
		$row = $this->db->fetch_object($res);
		$this->db->free($res);
		if (!$row) {
			throw new RuntimeException('PVAccess');
		}
		return json_decode($row->snapshot, true, 10, JSON_THROW_ON_ERROR);
	}

	/** Only the ZIP also requires access to every annex. */
	public static function sourcesAllowed(array $snapshot, string $kind, array $products, array $commercial, array $files): bool
	{
		return $kind === 'proof' || (!array_diff($snapshot['products'], $products) && !array_diff($snapshot['commercial'], $commercial)
			&& ($kind !== 'zip' || !array_diff($snapshot['files'], $files)));
	}

	/** Enforce current access to the dossier, products and supporting files even for historical exports. */
	public function download(int $number, string $kind, array $products, array $commercial, array $files): string
	{
		$snapshot = $this->snapshot($number);
		if (!isset($snapshot['hashes'][$kind]) || !in_array($kind, array('form','diagram','zip','proof'), true)) {
			throw new RuntimeException('PVAccess');
		}
		if (!self::sourcesAllowed($snapshot, $kind, $products, $commercial, $files)) {
			throw new RuntimeException('PVProtected');
		}
		$res = $this->query('SELECT content FROM '.MAIN_DB_PREFIX.'pvproc_consuel_version_file WHERE '.$this->scope
			.' AND version_no='.$number." AND kind='".$kind."' ORDER BY part_no");
		$bytes = '';
		while ($part = $this->db->fetch_object($res)) {
			$bytes .= base64_decode($part->content, true);
		}
		$this->db->free($res);
		if (!$bytes || !hash_equals($snapshot['hashes'][$kind], hash('sha256', $bytes))) {
			throw new RuntimeException('PVVersionError');
		}
		return $bytes;
	}
}
