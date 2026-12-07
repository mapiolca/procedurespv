<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Versioned fields and positions for the official July 2025 SC 144C2-2.
 * Positions use PDF points from the upper left of each source page.
 */
final class ConsuelSc144c22
{
	public const TEMPLATE = __DIR__.'/../doc/sc-144c2-2-juillet-2025.pdf';
	public const OFFICIAL_FORMS = 'https://www.consuel.com/dossiers-techniques/';

	/**
	 * @return array<string,array<string,array{0:string,1:string,2?:array<string,list<float|int>>|list<float|int>|list<list<float|int>>,3?:array<string,string>,4?:bool}>>
	 */
	public static function sections(): array
	{
		return array(
			'ConsuelSiteAndInstaller' => array(
				'installateur' => array('ConsuelInstaller', 'text', array(array(1, 126, 87.9, 440), array(3, 131.9, 233.6, 148))),
				'entreprise' => array('Company', 'text', array(1, 84, 108.9, 475)),
				'client' => array('Customer', 'text', array(1, 98, 143.5, 270)),
				'email' => array('Email', 'email', array(1, 417, 143.5, 142), array(), false),
				'address' => array('Address', 'text', array(1, 103, 165.9, 450)),
				'zip' => array('Zip', 'zip', array(1, 150, 192.6, 54)),
				'town' => array('Town', 'text', array(1, 210, 192.6, 220)),
				'telephone' => array('Phone', 'text', array(1, 483, 192.6, 77), array(), false),
				'raccordement' => array('ConsuelConnection', 'select', array('autoconso' => array(1, 130.5, 204.6), 'point_livraison' => array(1, 130.5, 218.5), 'autonome' => array(1, 130.5, 240.5))),
				'section_conducteurs' => array('ConsuelConductorSection', 'decimal', array(1, 511, 235, 35), array('raccordement' => 'point_livraison')),
				'position_champ' => array('ConsuelArrayPosition', 'select', array('toiture' => array(1, 227, 259.7), 'sol' => array(1, 318, 259.7))),
				'batterie' => array('ConsuelBatteryStorage', 'select', array('non' => array(1, 273, 284.8), 'oui' => array(1, 303, 284.8))),
				'mode_autonome' => array('ConsuelBackupCircuits', 'select', array('non' => array(1, 272.3, 322.2), 'oui' => array(1, 301.7, 322.2))),
				'autres_sources_ac' => array('ConsuelOtherAcSources', 'select', array('non' => array(1, 266.9, 349.5), 'oui' => array(1, 298.2, 349.5))),
				'source_ac' => array('ConsuelSourceDescription', 'text', array(1, 493, 355.4, 66), array('autres_sources_ac' => 'oui')),
				'installation_modifiee' => array('ConsuelModifiedInstallation', 'select', array('non' => array(1, 212.3, 400.1), 'oui' => array(1, 251.9, 400.1))),
				'date_ref' => array('ConsuelReferenceDate', 'date', array(1, 299, 409.9, 89)),
				'date_ref_type' => array('ConsuelReferenceProof', 'select', array('depot_pc' => array(1, 397.5, 376.1), 'declaration_prealable' => array(1, 397.5, 390), 'signature_marche' => array(1, 397.5, 404), 'accuse_reception' => array(1, 397.5, 418))),
			),
			'ConsuelModificationSection' => array(
				'date_mise_sous_tension' => array('ConsuelPreviousCommissioningYear', 'year', array(1, 522.2, 471, 40), array('installation_modifiee' => 'oui')),
				'puissance_initiale' => array('ConsuelInitialPower', 'decimal', array(1, 298.7, 485.1, 43), array('installation_modifiee' => 'oui')),
				'protection_surintensite_existante' => array('ConsuelExistingDcProtection', 'select', array('oui' => array(1, 454.3, 493.1), 'non' => array(1, 498.8, 493.1)), array('installation_modifiee' => 'oui')),
				'puissance_nouvelle' => array('ConsuelNewPower', 'decimal', array(1, 362.6, 527.4, 47), array('installation_modifiee' => 'oui')),
				'micro_onduleur_ajoute' => array('ConsuelMicroinvertersAdded', 'select', array('non' => array(1, 255.8, 550), 'oui' => array(1, 298.4, 550)), array('installation_modifiee' => 'oui')),
				'micro_onduleur_ajoute_nombre' => array('ConsuelAddedCount', 'integer', array(1, 394.5, 555.9, 46), array('installation_modifiee' => 'oui', 'micro_onduleur_ajoute' => 'oui')),
				'micro_onduleur_remplace' => array('ConsuelMicroinvertersReplaced', 'select', array('non' => array(1, 255.8, 566.9), 'oui' => array(1, 298.4, 566.9)), array('installation_modifiee' => 'oui')),
				'micro_onduleur_remplace_nombre' => array('ConsuelReplacedCount', 'integer', array(1, 394.5, 572.8, 46), array('installation_modifiee' => 'oui', 'micro_onduleur_remplace' => 'oui')),
				'micro_onduleur_conserve' => array('ConsuelMicroinvertersRetained', 'select', array('non' => array(1, 255.8, 583.9), 'oui' => array(1, 298.4, 583.9)), array('installation_modifiee' => 'oui')),
				'micro_onduleur_conserve_nombre' => array('ConsuelRetainedCount', 'integer', array(1, 394.5, 589.8, 46), array('installation_modifiee' => 'oui', 'micro_onduleur_conserve' => 'oui')),
				'sous_ens_ajoute_nombre' => array('ConsuelBatteryUnitsAdded', 'countmark', array(array(1, 255.7, 618.4, 30), array(1, 163.2, 612.5)), array('installation_modifiee' => 'oui'), false),
				'sous_ens_conserve_nombre' => array('ConsuelBatteryUnitsRetained', 'countmark', array(array(1, 390.7, 618.4, 30), array(1, 288.6, 612.5)), array('installation_modifiee' => 'oui'), false),
				'sous_ens_remplace_nombre' => array('ConsuelBatteryUnitsReplaced', 'countmark', array(array(1, 527.9, 618.4, 32), array(1, 423.7, 612.5)), array('installation_modifiee' => 'oui'), false),
			),
			'ConsuelGeneratorSection' => array(
				'iscmax' => array('ConsuelIscMax', 'decimal', array(1, 224, 668.4, 76)),
				'uocmax' => array('ConsuelUocMax', 'decimal', array(1, 377, 668.4, 66)),
				'section_cable' => array('ConsuelDcCableSection', 'decimal', array(1, 188, 685.8, 59)),
				'tension_cable' => array('ConsuelDcCableVoltage', 'decimal', array(1, 328, 685.8, 72)),
				'temperature' => array('ConsuelCableTemperature', 'select', array('90' => array(1, 198, 697.4), '120' => array(1, 252, 697.4))),
				'nb_onduleurs' => array('ConsuelMicroinverterCount', 'integer', array(1, 296, 720.4, 43)),
				'onduleur_type' => array('ConsuelMicroinverterPhase', 'select', array('mono' => array(1, 350, 714.9), 'tri' => array(1, 466, 714.9))),
				'marque_modele' => array('ConsuelMicroinverterModel', 'text', array(1, 114, 737.3, 440)),
				'decouplage' => array('ConsuelDecoupling', 'select', array('integre' => array(1, 116.5, 779.8), 'externe' => array(1, 511, 779.8))),
			),
			'ConsuelAcSection' => array(
				'branchement_type' => array('ConsuelSupplyType', 'select', array('limitee' => array(2, 134.3, 78.9), 'surveillee' => array(2, 234.1, 78.9)), array('raccordement' => '!autonome')),
				'tableau_type' => array('ConsuelSwitchboard', 'select', array('principal' => array(2, 271.2, 127.4), 'divisionnaire' => array(2, 325.1, 127.4)), array('raccordement' => 'autoconso')),
				'cas_raccordement' => array('ConsuelConnectionCase', 'select', array('cas1' => array(2, 37.9, 155.2), 'cas2' => array(2, 37.9, 180.2), 'cas3' => array(2, 37.9, 205.3), 'cas4' => array(2, 37.9, 255.6)), array('raccordement' => 'autoconso')),
			),
			'ConsuelStorageSection' => array(
				'onduleur_batterie_type' => array('ConsuelBatteryInverterPhase', 'select', array('mono' => array(2, 211.4, 302.9), 'tri' => array(2, 342.4, 302.9)), array('batterie' => 'oui')),
				'reference_ensemble_batterie' => array('ConsuelBatterySystemRef', 'text', array(2, 271, 322.8, 282), array('batterie' => 'oui')),
				'decouplage_batterie' => array('ConsuelDecoupling', 'select', array('integre' => array(2, 117.6, 344.9), 'externe' => array(2, 488.3, 344.9)), array('batterie' => 'oui')),
				'protection_dc' => array('ConsuelBatteryIsolation', 'select', array('avec_isolation' => array(2, 37.9, 379.2), 'sans_isolation' => array(2, 40, 473.6)), array('batterie' => 'oui')),
				'schema_it_type' => array('ConsuelIsolationMonitoring', 'select', array('disposition_integree' => array(2, 118.1, 440.6), 'cpi_externe' => array(2, 118.1, 456.8)), array('batterie' => 'oui', 'protection_dc' => 'avec_isolation')),
				'tension_dc_batterie' => array('ConsuelBatteryVoltage', 'decimal', array(2, 187.6, 527.9, 49), array('batterie' => 'oui')),
				'batterie_famille' => array('ConsuelBatteryFamily', 'select', array('lithium' => array(), 'autre' => array()), array('batterie' => 'oui')),
				'lithium_local' => array('ConsuelBatteryRoom', 'select', array('local' => array(2, 37.9, 597.3), 'hors_local' => array(2, 37.9, 610.6)), array('batterie' => 'oui', 'batterie_famille' => 'lithium')),
				'nb_sous_ensembles' => array('ConsuelBatteryUnitCount', 'integer', array(2, 209.3, 589.8, 58), array('batterie' => 'oui', 'batterie_famille' => 'lithium')),
				'energie_unitaire' => array('ConsuelUnitStorageEnergy', 'decimal', array(2, 449, 589.8, 53), array('batterie' => 'oui', 'batterie_famille' => 'lithium')),
				'capacite_totale' => array('ConsuelTotalStorageEnergy', 'select', array('le15' => array(2, 326.4, 624.4), 'gt15' => array(2, 408.8, 624.4)), array('batterie' => 'oui', 'batterie_famille' => 'lithium', 'lithium_local' => 'hors_local')),
				'autre_type_batterie' => array('ConsuelOtherBatteryType', 'text', array(2, 145.7, 648.8, 105), array('batterie' => 'oui', 'batterie_famille' => 'autre')),
				'batterie_declaration' => array('ConsuelOtherBatteryDeclaration', 'confirmation', array(2, 38, 654.8), array('batterie' => 'oui', 'batterie_famille' => 'autre')),
			),
			'ConsuelBackupSection' => array(
				'schema_terre_autonome' => array('ConsuelBackupEarthing', 'select', array('tns' => array(3, 206.9, 93.2), 'tt' => array(3, 278.7, 93.2)), array('mode_autonome' => 'oui')),
				'autre_source_ac_un' => array('ConsuelOtherAcVoltage', 'decimal', array(3, 219.5, 196.4, 46), array('autres_sources_ac' => 'oui')),
				'autre_source_ac_in' => array('ConsuelOtherAcCurrent', 'decimal', array(3, 357.6, 196.4, 43), array('autres_sources_ac' => 'oui')),
				'telephone_technique' => array('ConsuelTechnicalPhone', 'text', array(3, 46.6, 255.7, 230)),
				'date_signature' => array('ConsuelSignatureDate', 'date', array(3, 312.8, 330.7, 86), array(), false),
			),
		);
	}

	/** @param array<string,string> $values @param array<string,string> $conditions */
	public static function applies(array $values, array $conditions): bool
	{
		foreach ($conditions as $key => $expected) {
			$value = $values[$key] ?? '';
			if ($expected[0] === '!' ? ($value === '' || $value === substr($expected, 1)) : $value !== $expected) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array<string,string> $values
	 * @return array<string,string> Error translation keys by field
	 */
	public static function validate(array $values, bool $complete): array
	{
		$errors = array();
		foreach (self::sections() as $section) {
			foreach ($section as $key => $field) {
				$value = $values[$key] ?? '';
				$applicable = self::applies($values, $field[3] ?? array());
				if ($value === '' || ($field[1] === 'confirmation' && $value === '0')) {
					if ($complete && $applicable && ($field[4] ?? true)) {
						$errors[$key] = 'ConsuelRequiredField';
					}
					continue;
				}

				$type = $field[1];
				$valid = match ($type) {
					'select' => isset($field[2][$value]),
					'confirmation' => $value === '1',
					'decimal' => preg_match('/^\d{1,6}(?:[.,]\d{1,4})?$/D', $value) === 1,
					'integer', 'countmark' => preg_match('/^[1-9]\d{0,4}$/D', $value) === 1,
					'year' => preg_match('/^[12]\d{3}$/D', $value) === 1,
					'zip' => preg_match('/^\d{5}$/D', $value) === 1,
					'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false && dol_strlen($value) <= 160,
					'date' => self::validDate($value),
					default => dol_strlen($value) <= 160 && preg_match('/[\x00-\x1F\x7F]/u', $value) === 0,
				};
				if (!$valid) {
					$errors[$key] = 'ConsuelInvalidField';
				}
			}
		}

		if ($complete && ($values['mode_autonome'] ?? '') === 'oui'
			&& ($values['schema_terre_autonome'] ?? '') === 'tt' && ($values['raccordement'] ?? '') !== 'autonome') {
			$errors['schema_terre_autonome'] = 'ConsuelTtRequiresOffGrid';
		}

		return $errors;
	}

	private static function validDate(string $value): bool
	{
		return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) === 1
			&& checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
	}
}
