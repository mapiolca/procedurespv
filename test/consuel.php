<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
if (PHP_SAPI !== 'cli') {
	exit;
}
require_once __DIR__.'/../class/pvconsuelform.class.php';
require_once __DIR__.'/../class/pvconsueldraft.class.php';

$count = 0;
function verify(bool $ok, string $test): void
{
	global $count;
	if (!$ok) {
		throw new LogicException($test);
	}
	$count++;
}

function rejects(callable $fn, string $message): void
{
	try {
		$fn();
	} catch (InvalidArgumentException|RuntimeException $exception) {
		verify($exception->getMessage() === $message, $message);
		return;
	}
	throw new LogicException('Expected '.$message);
}

foreach (PvConsuelForm::MODELS as $model=>$label) {
	$map = PvConsuelForm::definition($model);
	verify($map['fields']['cas_raccordement'] === array('cas1','cas2'), 'regular cases');
	$dependencies = PvConsuelForm::dependencies($map['placements']);
	verify($dependencies['cas_raccordement'] === array('raccordement'=>'autoconso'), 'case visibility');
	$base = array('raccordement'=>'autoconso', 'date_ref'=>'29/02/2024', 'signature'=>'ignored');
	foreach (array('cas1','cas2','cas3','cas4') as $case) {
		$values = $base + (in_array($case, array('cas1','cas2'), true)
			? array('cas_raccordement'=>$case)
			: array('exception_case'=>$case,'exception_reason'=>'Specific study'));
		$answers = PvConsuelForm::validate($model, $values);
		verify(!isset($answers['signature']) && $answers['date_ref'] === '29/02/2024', 'whitelist');
		$marks = array();
		foreach ($map['placements'] as [$page,$x,$y,$key,$cond]) {
			$choice = $cond['cas_raccordement'] ?? $cond['exception_case'] ?? '';
			if ($choice && PvConsuelForm::applies($answers, $cond)) {
				$marks[] = $choice;
			}
			if ($x < 0 || $x >= 595 || $y < 0 || $y >= 842 || $page < 1 || $page > $map['pages'] || ($key && !isset($map['fields'][$key]))) {
				throw new LogicException('Invalid placement');
			}
		}
		verify($marks === array($case), $label.' '.$case);
	}
	foreach (array('cas3','cas4','cas5',array('cas1')) as $bad) {
		rejects(fn()=>PvConsuelForm::validate($model, $base + array('cas_raccordement'=>$bad)), 'PVInvalid');
	}
	foreach (array(array('exception_case'=>'cas3'), array('exception_case'=>'cas5','exception_reason'=>'x'),
		array('cas_raccordement'=>'cas1','exception_case'=>'cas4','exception_reason'=>'x')) as $bad) {
		rejects(fn()=>PvConsuelForm::validate($model, $base + $bad), 'PVExceptionError');
	}
	foreach (array('date_ref'=>'29/02/2025','client'=>'<script>','iscmax'=>'wrong','date_mise_sous_tension'=>'yesterday') as $key=>$bad) {
		rejects(fn()=>PvConsuelForm::validate($model, array($key=>$bad)), 'PVInvalid');
	}
	$other = PvConsuelForm::validate($model, array('raccordement'=>'point_livraison','cas_raccordement'=>'cas2'));
	verify($other['cas_raccordement'] === '', 'no stale case');
}
rejects(fn()=>PvConsuelForm::definition('../'), 'PVInvalid');
rejects(fn()=>PvConsuelForm::templates('untrusted'), 'PVTemplateError');
verify(!PvConsuelForm::applies(array(), array('k'=>'!oui')), 'unknown is not no');

// Exercise the actual draft service with a disposable in-memory SQL adapter. No ERP data.
define('MAIN_DB_PREFIX', 'erp_');
final class User
{
	public int $id = 8;
	public bool $write = true;
	public function hasRight(...$keys): bool
	{
		return $this->write && $keys === array('procedurespv','consuel','write');
	}
}
final class Project
{
	public int $id = 1;
	public int $entity = 1;
	public function restrictedProjectArea(User $actor, string $mode): int
	{
		return $mode === 'write' ? 1 : 0;
	}
}
final class MemoryDB
{
	public PDO $pdo;
	public bool $fail = false;
	public function __construct()
	{
		$this->pdo = new PDO('sqlite::memory:');
		foreach (glob(__DIR__.'/../sql/*.sql') as $path) {
			$sql = str_replace(array('llx_', 'AUTO_INCREMENT ', ' ENGINE=InnoDB',' DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'),
				array('erp_', '', '', ' DEFAULT CURRENT_TIMESTAMP'), file_get_contents($path));
			$sql = preg_replace('/,\s*KEY \w+ \([^)]+\)/', '', $sql);
			$sql = preg_replace('/UNIQUE KEY \w+ /', 'UNIQUE ', $sql);
			$this->pdo->exec($sql);
		}
	}
	public function sanitize($s) { return $s; }
	public function escape($s) { return substr($this->pdo->quote($s), 1, -1); }
	public function query($sql)
	{
		$sql = str_replace(' FOR UPDATE', '', $sql);
		$sql = str_replace(' ON DUPLICATE KEY UPDATE ', ' ON CONFLICT DO UPDATE SET ', $sql);
		return $this->pdo->query($sql);
	}
	public function fetch_object($res) { return $res->fetchObject(); }
	public function free($res) { $res->closeCursor(); }
	public function last_insert_id($table) { return $this->pdo->lastInsertId(); }
	public function begin() { return $this->pdo->beginTransaction(); }
	public function commit() { return !$this->fail && $this->pdo->commit(); }
	public function rollback() { return $this->pdo->rollBack(); }
}

$db = new MemoryDB();
$conf = (object) array('entity'=>1);
$p = new Project();
$u = new User();
$draft = new PvConsuelDraft($db, $p, 0, 'c22');
$offered = array('datasheet'=>array('product'=>3), 'certificate'=>array('product'=>0), 'drawing'=>array('product'=>-1));
$answers = PvConsuelForm::validate('c22', array('client'=>"L'essai", 'raccordement'=>'autoconso', 'cas_raccordement'=>'cas2'));
$save = fn($rev, $files, $remember)=>$draft->save($p, 0, 'c22', $u, $rev, $answers, $offered, $files, $remember, array(3=>'micro'));
$save(0, array_keys($offered), true);
verify(count($draft->load()['files']) === 3 && $draft->load()['values'] === $answers, 'draft round trip');
rejects(fn()=>$save(0, array(), true), 'PVConflict');
rejects(fn()=>$save(1, array('missing'), true), 'PVInvalid');
$u->write = false;
rejects(fn()=>$save(1, array(), true), 'PVInvalid');
$u->write = true;
$db->fail = true;
rejects(fn()=>$save(1, array(), true), 'PVDatabase');
$db->fail = false;
verify($draft->load()['revision'] === 1 && count($draft->load()['files']) === 3, 'rollback');
$save(1, array(), false);
$p->id = 2;
$next = new PvConsuelDraft($db, $p, 0, 'c22');
verify($next->preferences(array(3)) === array('datasheet') && !$next->load()['revision'], 'product choices only');
verify(!$next->preferences(array(5)) && !$next->preferences(array()), 'product isolation');
verify($draft->load()['roles'] === array(3=>'micro') && !$next->load()['roles'], 'local family override');
$conf->entity = 2;
rejects(fn()=>new PvConsuelDraft($db, $p, 0, 'c22'), 'PVInvalid');
$p->entity = 2;
$other = new PvConsuelDraft($db, $p, 0, 'c22');
verify($other->preferences(array(3)) === array() && !$other->load()['revision'], 'entity isolation');
echo $count." checks passed\n";
