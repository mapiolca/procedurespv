<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** Dolibarr dictionaries are shared, Agenda choices and dossiers belong to one entity. */
final class PvConsuelLifecycle
{
	public const ELEMENT = 'consuel@procedurespv';
	public const PREFIX = 'PROCEDURESPV_CONSUEL_';
	public const TRANSITIONS = array(
		Consuel::DRAFT=>'REOPEN', Consuel::READY=>'READY', Consuel::SUBMITTED=>'SUBMIT',
		Consuel::CHANGES=>'CHANGES', Consuel::CORRECTED=>'CORRECTED', Consuel::REFUSED=>'REFUSE', Consuel::VISA=>'VISA', Consuel::ABANDONED=>'ABANDON',
	);
	private const EVENTS = array(
		'CREATE'=>'Création du brouillon Consuel', 'LINK'=>'Rattachement du Consuel au projet',
		'MODIFY'=>'Modification du formulaire Consuel', 'READY'=>'Validation du dossier Consuel',
		'SUBMIT'=>'Dépôt du Consuel', 'CHANGES'=>'Mise en correction du Consuel',
		'REFUSE'=>'Refus du Consuel', 'REOPEN'=>'Retour du Consuel en brouillon',
		'VISA'=>'Clôture du Consuel', 'ABANDON'=>'Abandon du Consuel',
		'CORRECTED'=>'Validation de la correction du Consuel',
	);
	private const ROLES = array('AUTHOR'=>'Auteur', 'SUBMITTER'=>'Responsable du dépôt', 'FOLLOWUP'=>'Responsable du suivi');

	public static function install($db, int $entity): void
	{
		$prefix = MAIN_DB_PREFIX;
		$run = static function (string $sql) use ($db) {
			$res = $db->query($sql);
			if (!$res) {
				// Save the database diagnostic before rollback clears it. Only the module
				// administrator sees this, and no worksheet answers are queried here.
				throw new RuntimeException('ProceduresPV • '.$db->lasterror());
			}
			return $res;
		};
		if (!$db->begin()) {
			throw new RuntimeException('PVDatabase');
		}
		try {
			$rank = 4500;
			$marker = 'PROCEDURESPV_AGENDA_INITIALIZED';
			$existing = $run("SELECT rowid,value FROM ".$prefix."const WHERE entity=".$entity." AND name='".$marker."'");
			$installed = $db->fetch_object($existing);
			$db->free($existing);
			foreach (self::EVENTS as $key=>$name) {
				$code = self::PREFIX.$key;
				$label = $db->escape($name);
				$element = self::ELEMENT;
				$run("INSERT INTO ".$prefix."c_action_trigger (code,label,description,elementtype,rang)"
					." VALUES ('".$code."','".$label."','".$label."','".$element."',".(++$rank).")"
					." ON DUPLICATE KEY UPDATE elementtype='".$element."', label='".$label."', description='".$label."'");
				if (!$installed || ($key === 'CORRECTED' && (int) $installed->value < 2)) {
					// Agenda deletes unchecked keys on some versions. Never re-enable them on reload.
					$run("INSERT INTO ".$prefix."const (name,value,type,visible,entity) VALUES ('MAIN_AGENDA_ACTIONAUTO_".$code."','1','chaine',0,".$entity.")"
						." ON DUPLICATE KEY UPDATE name=name");
				}
			}
			$run("INSERT INTO ".$prefix."const (name,value,type,visible,entity) VALUES ('".$marker."','2','chaine',0,".$entity.")"
				." ON DUPLICATE KEY UPDATE value='2'");
			// The native link timestamp was renamed between Dolibarr 20 and 25.
			$columns = $run("SHOW COLUMNS FROM ".$prefix."element_contact LIKE 'date_creation'");
			$dateColumn = $db->fetch_object($columns) ? 'date_creation' : 'datecreate';
			$db->free($columns);
			$position = 0;
			foreach (self::ROLES as $role=>$label) {
				$run("INSERT INTO ".$prefix."c_type_contact (element,source,code,libelle,active,module,position)"
					." VALUES ('consuel','internal','".$role."','".$db->escape($label)."',1,'procedurespv',".(++$position).")"
					." ON DUPLICATE KEY UPDATE module='procedurespv', active=1");
				// Backfill missing links only. The first draft event is creation, not follow-up.
				$from = $prefix.'pvproc_consuel c';
				$actor = 'c.fk_user_creat';
				$date = 'c.date_creation';
				if ($role !== 'AUTHOR') {
					$states = $role === 'SUBMITTER' ? '2' : '2,3,4,5,6,7';
					$from .= ' JOIN '.$prefix.'pvproc_consuel_event e ON e.entity=c.entity AND e.fk_consuel=c.rowid'
						.' AND e.revision=(SELECT MAX(h.revision) FROM '.$prefix.'pvproc_consuel_event h'
						.' WHERE h.entity=c.entity AND h.fk_consuel=c.rowid AND h.status IN ('.$states.'))';
					$actor = 'e.fk_user';
					$date = 'e.date_event';
				}
				$run('INSERT INTO '.$prefix.'element_contact ('.$dateColumn.',statut,element_id,fk_c_type_contact,fk_socpeople)'
					.' SELECT '.$date.',4,c.rowid,t.rowid,'.$actor.' FROM '.$from
					." JOIN ".$prefix."c_type_contact t ON t.element='consuel' AND t.source='internal' AND t.code='".$role."'"
					.' LEFT JOIN '.$prefix.'element_contact l ON l.element_id=c.rowid AND l.fk_c_type_contact=t.rowid'
					.' WHERE c.entity='.$entity.' AND l.rowid IS NULL AND '.$actor.'>0');
			}
			if (!$db->commit()) {
				throw new RuntimeException('PVDatabase');
			}
		} catch (Throwable $e) {
			$db->rollback();
			throw $e;
		}
	}

	/** The worksheet lock serializes changes to these internal roles. */
	private static function assign(Consuel $item, string $role, int $uid): void
	{
		$contacts = $item->liste_contact(-1, 'internal', 0, $role);
		if (!is_array($contacts)) {
			throw new RuntimeException('PVDatabase');
		}
		$assigned = false;
		foreach ($contacts as $link) {
			if ((int) $link['id'] === $uid && (int) $link['status'] === 4) {
				$assigned = true;
			} elseif ($item->delete_contact($link['rowid'], 1) <= 0) {
				throw new RuntimeException('PVDatabase');
			}
		}
		if (!$assigned && $item->add_contact($uid, $role, 'internal', 1) <= 0) {
			throw new RuntimeException('PVDatabase');
		}
	}

	/** Called inside the business transaction. Agenda itself handles disabled actions. */
	public static function notify(Consuel $item, string $event, User $actor, ?Project $project = null): void
	{
		global $langs;
		if ($event === 'CREATE') {
			self::assign($item, 'AUTHOR', (int) $item->fk_user_creat);
		}
		if ($event === 'SUBMIT') {
			self::assign($item, 'SUBMITTER', (int) $actor->id);
		}
		if (in_array($event, array('SUBMIT','CHANGES','CORRECTED','REFUSE','VISA','ABANDON'), true)) {
			self::assign($item, 'FOLLOWUP', (int) $actor->id);
		}
		$item->socid = (int) ($project->socid ?? 0);
		// Avoid disclosing worksheet contents or notes in the shared calendar.
		$item->context['actionmsg'] = $item->context['actionmsg2'] = $langs->transnoentities('PVEvent'.$event, $item->ref);
		if ($item->call_trigger(self::PREFIX.$event, $actor) < 0) {
			throw new RuntimeException('PVDatabase');
		}
	}
}
