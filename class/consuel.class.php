<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

require_once __DIR__.'/pvconsuelform.class.php';
require_once __DIR__.'/pvconsuellifecycle.class.php';
require_once __DIR__.'/pvconsuelversion.class.php';

/** The dossier and its technical worksheet share a primary key and a revision. */
class Consuel extends CommonObject
{
	public $module = 'procedurespv';
	public $element = 'consuel';
	public const TYPE = 'procedurespv_consuel';
	public $table_element = 'pvproc_consuel';
	public $ismultientitymanaged = 1;
	public $isextrafieldmanaged = 0;
	public $picto = 'fa-file-contract';
	public $entity;
	public $fk_project;
	public $fk_plant;
	public $form_code;
	public $generatedFile = '';
	public $revision;
	public $date_creation;
	public $fk_user_creat;

	public const DRAFT = 0;
	public const READY = 1;
	public const SUBMITTED = 2;
	public const CHANGES = 3;
	public const REFUSED = 4;
	public const VISA = 5;
	public const ABANDONED = 6;
	public const CORRECTED = 7;
	public const LABELS = array(
		self::DRAFT=>'PVStatusDraft', self::READY=>'PVStatusReady', self::SUBMITTED=>'PVStatusSubmitted',
		self::CHANGES=>'PVStatusChanges', self::REFUSED=>'PVStatusRefused',
		self::VISA=>'PVStatusVisa', self::ABANDONED=>'PVStatusAbandoned', self::CORRECTED=>'PVStatusCorrected',
	);
	private const NEXT = array(
		self::DRAFT=>array(self::READY,self::ABANDONED),
		self::READY=>array(self::SUBMITTED,self::DRAFT,self::ABANDONED),
		self::SUBMITTED=>array(self::CHANGES,self::REFUSED,self::VISA,self::ABANDONED),
		self::CHANGES=>array(self::CORRECTED,self::ABANDONED),
		self::CORRECTED=>array(self::CHANGES,self::SUBMITTED,self::ABANDONED),
		self::REFUSED=>array(self::CHANGES,self::ABANDONED),
		self::VISA=>array(), self::ABANDONED=>array(),
	);

	public function __construct($db)
	{
		$this->db = $db;
	}

	public static function editable(int $status): bool
	{
		return in_array($status, array(self::DRAFT,self::CHANGES), true);
	}

	/** @return list<int> */
	public function nextStatuses(): array
	{
		return self::NEXT[(int) $this->status] ?? array();
	}

	/** Both list and card respect the project's visibility and third-party permissions. */
	public static function allowed(Project $project, User $actor, bool $write = false): bool
	{
		global $conf;
		if (!empty($actor->socid) || (int) $project->entity !== (int) $conf->entity || (int) $project->id <= 0
			|| (!$actor->hasRight('projet','lire') && !$actor->hasRight('projet','all','lire'))
			|| ($write && !$actor->hasRight('projet','creer') && !$actor->hasRight('projet','all','creer'))
			|| !$actor->hasRight('procedurespv','consuel','read') || $project->restrictedProjectArea($actor, 'read') <= 0
			|| ($write && (!$actor->hasRight('procedurespv','consuel','write') || $project->restrictedProjectArea($actor, 'write') <= 0))) {
			return false;
		}
		return empty($project->socid) || ($actor->hasRight('societe','lire')
			&& restrictedArea($actor, 'societe', (int) $project->socid, '&societe', '', 'fk_soc', 'rowid', 0, 1) > 0);
	}

	/** Native numbering is requested only on the first successful validation. */
	public function getNextNumRef()
	{
		require_once __DIR__.'/../core/modules/procedurespv/modules_consuel.php';
		$selected = getDolGlobalString(ModeleNumRefConsuel::ADDON, ModeleNumRefConsuel::STANDARD);
		$model = ModeleNumRefConsuel::models()[$selected] ?? null;
		$number = $model ? $model->getNextValue($this) : 0;
		if (!$number) {
			$this->error = 'PVNumberError';
			return -1;
		}
		return $number;
	}

	public function generateDocument($modele, $outputlangs, $hidedetails = 0, $hidedesc = 0, $hideref = 0, $moreparams = null)
	{
		require_once __DIR__.'/../core/modules/procedurespv/modules_consuel.php';
		$this->generatedFile = '';
		$models = ModelePDFConsuel::availableFor($this->db, $this);
		$modele = $modele ?: ModelePDFConsuel::preferred($this, $models);
		if (!isset($models[$modele])) {
			$this->error = $outputlangs->trans('PVModelDisabled');
			return -1;
		}
		return $this->commonGenerateDocument('core/modules/procedurespv/doc/', $modele, $outputlangs, $hidedetails, $hidedesc, $hideref, $moreparams);
	}

	/** Stable storage key for attachments, including those added before validation. */
	public function documentKey(): string
	{
		return 'CSL-'.sprintf('%06d', $this->id);
	}

	/** Called inside the worksheet transaction. The ID never depends on a count or a clock. */
	public function createForForm(int $id, int $entity, int $userId, int $revision): void
	{
		$ref = '(PROV'.$id.')';
		$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'pvproc_consuel (rowid,entity,ref,status,date_creation,fk_user_creat,fk_user_modif)'
			." VALUES (".$id.",".$entity.",'".$ref."',0,CURRENT_TIMESTAMP,".$userId.",".$userId.")";
		if (!$this->db->query($sql)) {
			throw new RuntimeException('PVDatabase');
		}
		$this->record($id, $entity, $userId, self::DRAFT, $revision, '');
	}

	/** Native links point from the existing business object to this dossier. */
	public function link(int $id, string $type, int $source): void
	{
		if ($id <= 0 || $source <= 0 || !in_array($type, array('project','powerplantpv_powerplant','propal','commande','facture'), true)) {
			throw new RuntimeException('PVInvalid');
		}
		$table = MAIN_DB_PREFIX.'element_element';
		$target = self::TYPE;
		$sql = "SELECT rowid FROM ".$table." WHERE (sourcetype='".$type."' AND fk_source=".$source." AND targettype='".$target."' AND fk_target=".$id.")"
			." OR (sourcetype='".$target."' AND fk_source=".$id." AND targettype='".$type."' AND fk_target=".$source.")";
		$res = $this->db->query($sql);
		if (!$res) {
			throw new RuntimeException('PVDatabase');
		}
		$exists = $this->db->fetch_object($res);
		$this->db->free($res);
		if (!$exists && !$this->db->query("INSERT INTO ".$table." (sourcetype,fk_source,targettype,fk_target) VALUES ('".$type."',".$source.",'".$target."',".$id.")")) {
			throw new RuntimeException('PVDatabase');
		}
	}

	public function linkScope(int $id, int $project, int $plant): void
	{
		$this->link($id, 'project', $project);
		if ($plant) {
			$this->link($id, 'powerplantpv_powerplant', $plant);
		}
	}

	/** Backfill previous drafts on first activation in each entity. */
	public function migrateDrafts(int $entity): void
	{
		$db = $this->db;
		$db->begin();
		try {
			$res = $db->query('SELECT f.rowid, f.fk_user_modif, f.revision, f.fk_project, f.fk_plant FROM '.MAIN_DB_PREFIX.'pvproc_project_form f'
				.' LEFT JOIN '.MAIN_DB_PREFIX.'pvproc_consuel c ON c.rowid=f.rowid AND c.entity=f.entity'
				.' WHERE f.entity='.$entity.' AND c.rowid IS NULL FOR UPDATE');
			if (!$res) {
				throw new RuntimeException('PVDatabase');
			}
			while ($row = $db->fetch_object($res)) {
				$this->createForForm((int) $row->rowid, $entity, (int) $row->fk_user_modif, (int) $row->revision);
				if ($row->fk_project) {
					$this->linkScope((int) $row->rowid, (int) $row->fk_project, (int) $row->fk_plant);
				}
			}
			$db->free($res);
			if (!$db->commit()) {
				throw new RuntimeException('PVDatabase');
			}
		} catch (Throwable $e) {
			$db->rollback();
			throw $e;
		}
	}

	public function fetch($id, $ref = null): int
	{
		global $conf;
		$sql = 'SELECT c.*, f.fk_project, f.fk_plant, f.form_code, f.revision'
			.' FROM '.MAIN_DB_PREFIX.'pvproc_consuel c INNER JOIN '.MAIN_DB_PREFIX.'pvproc_project_form f ON f.rowid=c.rowid AND f.entity=c.entity'
			.' WHERE c.entity='.((int) $conf->entity).' AND '.($id ? 'c.rowid='.((int) $id) : "c.ref='".$this->db->escape((string) $ref)."'");
		$res = $this->db->query($sql);
		if (!$res) {
			return -1;
		}
		$row = $this->db->fetch_object($res);
		$this->db->free($res);
		if (!$row) {
			return 0;
		}
		$this->setFromRow($row);
		return 1;
	}

	/** Same projection for fetch, list and navigation. */
	public function setFromRow($row): void
	{
		$this->id = (int) $row->rowid;
		$this->entity = (int) $row->entity;
		$this->ref = $row->ref;
		$this->model_pdf = $row->model_pdf ?? '';
		$this->status = (int) $row->status;
		$this->fk_user_creat = (int) $row->fk_user_creat;
		$this->date_creation = $this->db->jdate($row->date_creation);
		$this->fk_project = (int) $row->fk_project;
		$this->fk_plant = (int) $row->fk_plant;
		$this->form_code = $row->form_code;
		$this->revision = (int) $row->revision;
	}

	/** Dolibarr's default navigation only checks the entity. Respect project and private draft visibility too. */
	public function load_previous_next_ref($filter, $fieldid, $nodbprefix = 0)
	{
		require_once __DIR__.'/../lib/consuel.lib.php';
		$this->ref_previous = $this->ref_next = null;
		foreach (pvConsuelRows() as [$other]) {
			if ($other->id > $this->id) {
				$this->ref_next = $other->id;
			} elseif ($other->id < $this->id) {
				$this->ref_previous = $other->id;
				break;
			}
		}
		return 1;
	}

	public function getNomUrl($withpicto = 0, $option = ''): string
	{
		$url = dol_buildpath('/procedurespv/consuel/card.php', 1).'?id='.(int) $this->id.'&amp;mainmenu=powerplantpv&amp;leftmenu=pvconsuel_list';
		return '<a href="'.$url.'">'.($withpicto ? img_picto('', $this->picto, 'class="pictofixedwidth"') : '').dol_escape_htmltag($this->ref).'</a>';
	}

	public function getLibStatut($mode = 0): string
	{
		global $langs;
		$label = $langs->trans(self::LABELS[$this->status]);
		$types = array('status0','status1','status3','status1','status8','status4','status6','status2');
		return dolGetStatus($label, $label, '', $types[$this->status], $mode);
	}

	private function record(int $id, int $entity, int $uid, int $status, int $revision, string $note): void
	{
		$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'pvproc_consuel_event (fk_consuel,entity,fk_user,status,revision,date_event,note)'
			.' VALUES ('.$id.','.$entity.','.$uid.','.$status.','.$revision.",CURRENT_TIMESTAMP,'".$this->db->escape($note)."')";
		if (!$this->db->query($sql)) {
			throw new RuntimeException('PVDatabase');
		}
	}

	/** Lock the same worksheet as save() so a concurrent edit cannot change a submitted dossier. */
	public function transition(Project $project, User $actor, int $revision, int $next, string $note = '', array $prepared = array()): void
	{
		if (!$this->id || !self::allowed($project, $actor, true) || (int) $project->id !== $this->fk_project
			|| (int) $project->entity !== $this->entity || !in_array($next, $this->nextStatuses(), true)
			|| mb_strlen($note) > 500) {
			throw new RuntimeException('PVInvalid');
		}
		$note = trim($note);
		if ($next === self::CORRECTED && $note === '') {
			throw new RuntimeException('PVReasonRequired');
		}
		if ($next !== self::CORRECTED && !empty($prepared['proof_name'])) {
			throw new RuntimeException('PVInvalid');
		}
		$db = $this->db;
		$where = ' WHERE rowid='.(int) $this->id.' AND entity='.(int) $this->entity;
		if (!$db->begin()) {
			throw new RuntimeException('PVDatabase');
		}
		try {
			$res = $db->query('SELECT answers,revision FROM '.MAIN_DB_PREFIX.'pvproc_project_form'.$where.' AND fk_project='.$this->fk_project.' FOR UPDATE');
			if (!$res) {
				throw new RuntimeException('PVDatabase');
			}
			$row = $db->fetch_object($res);
			$db->free($res);
			if (!$row || $revision !== $this->revision || $revision !== (int) $row->revision) {
				throw new RuntimeException('PVConflict');
			}
			if (in_array($next, array(self::READY, self::CORRECTED, self::SUBMITTED), true)) {
				PvConsuelForm::checkComplete(PvConsuelForm::validate($this->form_code, json_decode($row->answers, true, 8, JSON_THROW_ON_ERROR)));
			}
			$uid = (int) $actor->id;
			$reference = $this->ref;
			$versions = new PvConsuelVersion($this);
			if (in_array($next, array(self::READY, self::CORRECTED), true)) {
				if ($reference === '(PROV'.$this->id.')') {
					// Serialize first validations in this entity before reading the native counter.
					$lock = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."const WHERE name='PROCEDURESPV_CONSUEL_ADDON' AND entity=".$this->entity." FOR UPDATE");
					if (!$lock) {
						throw new RuntimeException('PVDatabase');
					}
					$db->free($lock);
					$reference = $this->getNextNumRef();
					if (!is_string($reference)) {
						throw new RuntimeException('PVNumberError');
					}
				}
				$versions->validate($revision, $uid, $note, $row->answers, $prepared);
			} elseif ($next === self::SUBMITTED) {
				$versions->deposit($revision, $uid);
			}
			if (!$db->query('UPDATE '.MAIN_DB_PREFIX."pvproc_consuel SET ref='".$db->escape($reference)."', status=".$next.', fk_user_modif='.$uid.$where)
				|| !$db->query('UPDATE '.MAIN_DB_PREFIX.'pvproc_project_form SET revision=revision+1, fk_user_modif='.$uid.$where)) {
				throw new RuntimeException('PVDatabase');
			}
			$this->record((int) $this->id, $this->entity, $uid, $next, $revision+1, trim($note));
			$changed = clone $this;
			$changed->status = $next;
			$changed->ref = $reference;
			$changed->revision++;
			PvConsuelLifecycle::notify($changed, PvConsuelLifecycle::TRANSITIONS[$next], $actor, $project);
			if (!$db->commit()) {
				throw new RuntimeException('PVDatabase');
			}
			$this->status = $next;
			$this->ref = $reference;
			$this->revision++;
		} catch (Throwable $e) {
			$db->rollback();
			throw $e;
		}
	}
}
