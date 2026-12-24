<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

/** Read-only view of Dolibarr products and the detailed characteristics provided by PowerPlantPV. */
final class PvConsuelProducts
{
	public const CATEGORIES = array('MODULE'=>'panel', 'ONDULE'=>'inverter', 'BATTER'=>'battery');
	public const SORT = array('p.ref','p.label','cat.code');

	public static function allowed(User $user): bool
	{
		return isModEnabled('product') && isModEnabled('powerplantpv') && empty($user->socid) && $user->hasRight('produit','lire');
	}

	/**
	 * The catalogue, autocomplete and project inventory all use the same product ACL and data.
	 * A null inventory restricts the result to PV categories. An empty inventory must stay empty.
	 */
	public static function read($db, User $user, ?array $quantities, array $filters = array(), int $limit = 0, int $offset = 0, string $sort = 'p.ref', string $order = 'ASC'): array
	{
		if (!self::allowed($user) || $quantities === array()) {
			return array();
		}
		require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
		$prefix = MAIN_DB_PREFIX;
		$entities = explode(',', getEntity('product'));
		// Do not multiply installed quantities by joining raw component and detail rows.
		// Older panel tables have no unique index. Ambiguous specifications stay blank.
		$sql = 'SELECT p.rowid, cat.code, cat.label AS category, panel.pmax, panel.isc, panel.voc,'
			.' inv.is_microinverter, inv.phase_count, inv.ac_nominal_power, inv.ac_max_power, inv.nominal_dc_voltage,'
			.' bat.storage_type, bat.chemistry, bat.nominal_energy, bat.nominal_voltage, bat.voltage_max,'
			." CASE WHEN cat.code='BATTER' AND EXISTS (SELECT 1 FROM ".$prefix.'product_association pa WHERE pa.fk_product_pere=p.rowid) THEN 1 ELSE 0 END AS battery_kit'
			.' FROM '.$prefix.'product p LEFT JOIN '.$prefix.'product_extrafields pe ON pe.fk_object=p.rowid'
			.' LEFT JOIN '.$prefix.'c_powerplantpv_categorypv cat ON cat.rowid=pe.categorie_photovoltaique AND cat.active=1'
			.' LEFT JOIN '.$prefix.'powerplantpv_product_pvpanel panel ON panel.fk_product=p.rowid AND panel.entity=p.entity'
			.' AND (SELECT COUNT(*) FROM '.$prefix.'powerplantpv_product_pvpanel pp WHERE pp.fk_product=p.rowid AND pp.entity=p.entity)=1'
			.' LEFT JOIN '.$prefix.'powerplantpv_product_inverter inv ON inv.fk_product=p.rowid AND inv.entity=p.entity'
			.' LEFT JOIN '.$prefix.'powerplantpv_product_battery bat ON bat.fk_product=p.rowid AND bat.entity=p.entity'
			.' WHERE p.fk_product_type=0 AND p.entity IN ('.implode(',', array_map('intval', $entities)).')';
		if ($quantities === null) {
			$sql .= " AND cat.code IN ('MODULE','ONDULE','BATTER')";
			if (isset(self::CATEGORIES[$filters['category'] ?? ''])) {
				$sql .= " AND cat.code='".$db->escape($filters['category'])."'";
			}
			foreach (array('ref'=>'p.ref', 'label'=>'p.label', 'term'=>array('p.ref','p.label')) as $key=>$columns) {
				if (($filters[$key] ?? '') !== '') {
					$sql .= natural_search($columns, $filters[$key]);
				}
			}
		} else {
			$sql .= ' AND p.rowid IN ('.implode(',', array_map('intval', array_keys($quantities))).')';
		}
		$sql .= ' ORDER BY '.(in_array($sort, self::SORT, true) ? $sort : 'p.ref').($order === 'DESC' ? ' DESC' : ' ASC').', p.rowid';
		if ($limit > 0) {
			$sql .= $db->plimit($limit, max(0, $offset));
		}
		$res = $db->query($sql);
		if (!$res) {
			throw new RuntimeException('PVDatabase');
		}
		$lines = array();
		while ($row = $db->fetch_object($res)) {
			$id = (int) $row->rowid;
			$product = new Product($db);
			if (restrictedArea($user, 'produit', $id, 'product&product', '', '', 'rowid', 0, 1) <= 0
				|| $product->fetch($id) <= 0 || (int) $product->type !== 0 || !in_array((string) $product->entity, $entities, true)) {
				if ($quantities !== null) {
					throw new RuntimeException('PVAccess');
				}
				continue;
			}
			$name = trim($product->ref.' '.$product->label);
			$family = PvConsuelSources::family((string) $row->code, (string) $row->category.' '.$name, $row->is_microinverter);
			$lines[$id] = array('product'=>$product, 'name'=>$name, 'family'=>$family, 'category'=>(string) $row->code,
				'model'=>self::modelName($product), 'qty'=>isset($quantities[$id]) ? (string) (float) $quantities[$id] : '',
				'specs'=>self::specifications($row));
		}
		$db->free($res);
		return $lines;
	}

	public static function modelName($product): string
	{
		$options = $product->array_options ?? array();
		$brand = trim((string) ($options['options_product_photovoltaic_brand'] ?? ''));
		if ($brand === '') {
			$brand = trim((string) ($options['options_product_photovoltaic_manufacturer'] ?? ''));
		}
		$label = trim((string) $product->label) ?: (string) $product->ref;
		$name = $brand === '' || mb_stripos($label, $brand) !== false ? $label : $brand.' '.$label;
		if ($brand === '' && mb_stripos($label, (string) $product->ref) === false) {
			$name = $product->ref.' '.$label;
		}
		return mb_strlen($name) <= 160 && !preg_match('/[[:cntrl:]<>]/u', $name) ? $name : '';
	}

	/** Ignore stale detail rows left over from an earlier product category. */
	public static function specifications(object $row): array
	{
		$specs = $numbers = array();
		$code = $row->code ?? '';
		if ($code === 'MODULE') {
			$numbers = array('pmax','voc','isc');
		}
		if ($code === 'BATTER') {
			if (!empty($row->battery_kit)) {
				return array('kit'=>true);
			}
			$numbers = array('nominal_energy','nominal_voltage','voltage_max');
			$specs['storage'] = (string) ($row->storage_type ?? '');
			$specs['chemistry'] = match ($row->chemistry ?? '') {
				'LFP','NMC','LTO'=>'lithium', 'LEAD_ACID'=>'plomb', 'OTHER'=>'autre', default=>'',
			};
		}
		if ($code === 'ONDULE' || in_array($specs['storage'] ?? '', array('AC_COUPLED_ALL_IN_ONE','HYBRID_ALL_IN_ONE'), true)) {
			array_push($numbers, 'ac_nominal_power', 'ac_max_power', 'nominal_dc_voltage');
			$specs['phase'] = match ((string) ($row->phase_count ?? '')) {
				'1'=>'mono', '3'=>'tri', default=>'',
			};
			if (in_array((string) ($row->is_microinverter ?? ''), array('0','1'), true)) {
				$specs['micro'] = (bool) $row->is_microinverter;
			}
		}
		foreach ($numbers as $field) {
			$number = (string) ($row->$field ?? '');
			if (preg_match('/^[0-9]{1,6}(?:\.[0-9]{1,9})?$/D', $number) && (float) $number > 0) {
				$specs[$field] = str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
			}
		}
		return array_filter($specs, static fn($value)=>$value !== '');
	}

	/** The same units are used in the catalogue, worksheet and inventory PDF. */
	public static function details(array $specs, $langs): array
	{
		$details = array();
		foreach (array('phase','chemistry') as $key) {
			if (isset($specs[$key])) {
				$details[] = $langs->transnoentities('PVO'.$specs[$key]);
			}
		}
		foreach (array('pmax'=>'Pmax', 'voc'=>'Voc STC', 'isc'=>'Isc STC', 'ac_nominal_power'=>'Pac nom.',
			'ac_max_power'=>'Pac max.', 'nominal_dc_voltage'=>'Udc nom.', 'nominal_energy'=>'',
			'nominal_voltage'=>'U nom.', 'voltage_max'=>'U max.') as $field=>$label) {
			if (isset($specs[$field])) {
				$unit = match ($field) {
					'pmax','ac_nominal_power','ac_max_power'=>'W', 'isc'=>'A', 'nominal_energy'=>'kWh', default=>'V',
				};
				$details[] = trim($label.' '.$specs[$field].' '.$unit);
			}
		}
		return $details;
	}

	public static function missing(array $line, $langs): string
	{
		$s = $line['specs'];
		if (!empty($s['kit'])) {
			return $langs->transnoentities('PVProductKit');
		}
		$fields = match ($line['category']) {
			'MODULE'=>array('pmax'=>'Pmax','voc'=>'Voc','isc'=>'Isc'),
			'ONDULE'=>array('micro'=>$langs->transnoentities('PVFmicro'),'phase'=>$langs->transnoentities('PVSpecphase')),
			'BATTER'=>array('chemistry'=>$langs->transnoentities('PVQbatterie_famille'),'nominal_energy'=>'kWh','nominal_voltage'=>'U nom.', 'voltage_max'=>'U max.'),
			default=>array(),
		};
		$missing = array_diff_key($fields, $s);
		return $missing ? $langs->transnoentities('PVProductMissing').' · '.implode(', ', $missing) : '';
	}

	public static function microStorage(array $specs): bool
	{
		return ($specs['storage'] ?? '') === 'AC_COUPLED_ALL_IN_ONE' && !empty($specs['micro']);
	}

	/** Never infer wiring, protection, isolation or absolute generator maxima from nameplate values. */
	public static function fields(array $line, string $model): array
	{
		$s = $line['specs'];
		$name = $line['model'];
		$family = $line['family'];
		$qty = preg_match('/^[1-9][0-9]{0,4}$/D', $line['qty']) ? $line['qty'] : null;
		$out = array();
		if ($family === 'panel') {
			$out = array('panneau_modele'=>$name, 'panneau_voc'=>$s['voc'] ?? null, 'panneau_isc'=>$s['isc'] ?? null);
		} elseif (($family === 'micro' && $model === 'c22') || ($family === 'inverter' && $model === 'a5')) {
			$out = array('marque_modele'=>$name, 'onduleur_type'=>$s['phase'] ?? null);
			if ($model === 'c22') {
				$out['nb_onduleurs'] = $qty;
			}
		} elseif ($model === 'c5' && in_array($family, array('inverter','micro'), true)) {
			$out = array('marque_modele_5a'=>$name, 'onduleur_type_5a'=>$s['phase'] ?? null);
		} elseif ($family === 'battery' && $model === 'c22' && self::microStorage($s)) {
			$out = array('batterie'=>'oui', 'reference_ensemble_batterie'=>$name, 'onduleur_batterie_type'=>$s['phase'] ?? null,
				'tension_dc_batterie'=>$s['nominal_voltage'] ?? null);
			if (($s['chemistry'] ?? '') === 'lithium') {
				$out['energie_unitaire'] = $s['nominal_energy'] ?? null;
				$out['nb_sous_ensembles'] = $qty;
			}
		} elseif ($family === 'battery' && $model === 'c5' && !self::microStorage($s) && empty($s['kit'])) {
			$out['batterie_famille'] = $s['chemistry'] ?? null;
			if ($out['batterie_famille'] === 'lithium' && ($s['storage'] ?? '') === 'BATTERY_MODULE') {
				$out['nb_batteries_lithium'] = $qty;
			}
			// SC 144C-5 asks for the maximum voltage of the complete charged bank.
			if ($qty === '1') {
				$out['tension_dc_batterie'] = $s['voltage_max'] ?? null;
			}
			if (in_array($s['storage'] ?? '', array('AC_COUPLED_ALL_IN_ONE','HYBRID_ALL_IN_ONE'), true)) {
				$out['reference_onduleur_chargeur'] = $name;
				$out['onduleur_type_5b'] = $s['phase'] ?? null;
			}
		}
		return array_filter($out, static fn($value)=>$value !== null && $value !== '');
	}

	/** Do not complete one model with nameplate data from a different one. */
	public static function compatible(array $fields, array $answers): array
	{
		foreach (array('panneau_modele','marque_modele','marque_modele_5a','reference_ensemble_batterie','reference_onduleur_chargeur','batterie_famille','batterie') as $key) {
			if (isset($fields[$key]) && ($answers[$key] ?? '') !== '' && $fields[$key] !== $answers[$key]) {
				return array();
			}
		}
		return $fields;
	}
}
