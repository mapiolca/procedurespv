<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';

/** Internal working documents. No signature, certificate or submission is generated. */
final class pdf_pvconsuel
{
	/** @param array<string,string> $answers */
	public function technical(string $code, array $answers, Translate $langs, array $marks = array()): string
	{
		$answers = PvConsuelForm::validate($code, $answers);
		$map = PvConsuelForm::definition($code);
		$pdf = pdf_getInstance(array(595.32, 841.92), 'pt');
		$pdf->setPrintHeader(false);
		$pdf->setPrintFooter(false);
		$pdf->SetAutoPageBreak(false);
		$pdf->SetMargins(0, 0, 0);
		$pdf->setCellPaddings(0, 0, 0, 0);
		$pdf->SetTitle(PvConsuelForm::MODELS[$code]);
		$pdf->SetCreator('Dolibarr');
		if (!($pdf instanceof TCPDI) || $pdf->setSourceFile(PvConsuelForm::template($code)) !== $map['pages']) {
			throw new RuntimeException('PVTemplateError');
		}
		for ($n = 1; $n <= $map['pages']; $n++) {
			$tpl = $pdf->importPage($n);
			$pdf->AddPage();
			$pdf->useTemplate($tpl, 0, 0);
			$pdf->SetTextColor(10, 58, 103);
			foreach ($map['placements'] as [$page,$x,$y,$key,$conditions]) {
				if ($page !== $n || !PvConsuelForm::applies($answers, $conditions)) {
					continue;
				}
				$text = $key === '' ? 'X' : ($answers[$key] ?? '');
				if ($text === '') {
					continue;
				}
				$width = min(559 - $x, match ($key) {
					'client'=>261, 'installateur'=>$n === 1 ? 410 : 143, 'entreprise','adresse','marque_modele','marque_modele_5a'=>395,
					'email','commune','telephone_technique'=>140, 'reference_ensemble_batterie','reference_onduleur_chargeur'=>250,
					'telephone','date_ref'=>77, 'code_postal'=>45, 'source_dc','source_ac','autre_type_batterie'=>100,
					default=>34,
				});
				$pdf->SetFont('dejavusans', '', 8.5);
				$size = min(8.5, 8.5 * $width / max(1, $pdf->GetStringWidth($text)));
				if ($size < 5.7) {
					throw new LengthException($key);
				}
				$pdf->SetFont('dejavusans', '', $size);
				$pdf->Text($x, $key === '' ? $y - 1.8 : $y - $size * 1.14, $text);
			}
			// A user-selected image is placed only on their one-off export, never in the stored PDFs or ZIP.
			if ($marks && $n === $map['pages']) {
				[$sx, $sy, $cx, $cy, $ch, $dy] = match ($code) {
					'a5'=>array(288, 524, 417, 521, 136, 613),
					'c22'=>array(295, 235, 423, 235, 99, 325),
					'c5'=>array(298, 314, 422, 311, 135, 404),
				};
				foreach (array('signature'=>array($sx, $sy, 113, 70), 'cachet'=>array($cx, $cy, 151, $ch)) as $kind=>[$left,$top,$width,$height]) {
					if (isset($marks[$kind])) {
						[$data,$w,$h] = $marks[$kind];
						$ratio = min($width / $w, $height / $h);
						$pdf->Image('@'.$data, $left+($width-$w*$ratio)/2, $top+($height-$h*$ratio)/2, $w*$ratio, $h*$ratio, 'PNG');
					}
				}
				$pdf->SetFont('dejavusans', '', 8);
				$pdf->Text($sx+20, $dy-9, $marks['date']);
			}
			$pdf->SetFont('dejavusans', 'B', 7);
			$pdf->SetTextColor(130, 48, 20);
			$pdf->Text(194, 809, $langs->transnoentities($marks ? 'PVMarkNotice' : 'PVSignedNotice'));
		}
		return $pdf->Output('', 'S');
	}

	/**
	 * @param array<string,string> $a
	 * @param array<int,string> $families
	 */
	public function diagram(Project $project, PvConsuelSources $src, string $model, array $a, array $families, Translate $langs): string
	{
		$pdf = pdf_getInstance(array(210, 297));
		$pdf->setPrintHeader(false);
		$pdf->setPrintFooter(false);
		$pdf->SetMargins(15, 15, 15);
		$pdf->SetAutoPageBreak(true, 18);
		$pdf->AddPage();
		$pdf->SetTextColor(21, 54, 80);
		$pdf->SetFont('dejavusans', 'B', 15);
		$case = $a['exception_case'] ?? $a['cas_raccordement'] ?? '';
		$pdf->Cell(180, 9, $langs->transnoentities('PVDiagram').'   /   '.($case ? $langs->transnoentities('PVO'.$case) : PvConsuelForm::MODELS[$model]), 0, 1);
		$pdf->SetFont('dejavusans', '', 9);
		$pdf->MultiCell(180, 5, implode('   /   ', array_filter(array($project->ref, $src->plantRef, $a['client'])))."\n".$a['adresse'].'  '.$a['code_postal'].'  '.$a['commune']."\nPRM / PDL ".($src->prm ?: '—').($src->request ? '     •     '.$src->request : ''), 0, 'L');
		$pdf->SetTextColor(144, 55, 25);
		$pdf->MultiCell(180, 5, $langs->transnoentities('PVPrinciple'), 0, 'L');
		$top = $pdf->GetY() + 6;
		$pdf->SetDrawColor(31, 98, 102);
		$pdf->SetTextColor(12, 49, 74);
		$pdf->SetFillColor(232, 243, 244);
		$pdf->SetFont('dejavusans', '', 8.5);
		$box = static function (float $x, float $y, float $w, string $label) use ($pdf) {
			$pdf->SetXY($x, $y);
			$pdf->SetFillColor(232, 243, 244);
			$pdf->Cell($w, 12, $label, 1, 0, 'C', true, '', 1);
		};
		if (in_array($case, array('cas1','cas2'), true)) {
			$box(15, $top, 44, $langs->transnoentities('PVGrid'));
			$pdf->Line(59, $top+6, 105, $top+6);
			$pdf->Line(105, $top+6, 105, $top+28);
			$box(78, $top+28, 54, $langs->transnoentities('PVGeneration'));
			$box(78, $top+50, 54, $langs->transnoentities('PVArray'));
			$pdf->Line(105, $top+40, 105, $top+50);
			$pdf->Line(105, $top+6, 144, $top+6);
			$pdf->Circle(105, $top+6, 0.9, 0, 360, 'F', array(), array(31,98,102));
			$box(144, $top, 51, $langs->transnoentities('PVLoads'));
			$box(114, $top, 20, 'D1');
			$pdf->Rect($case === 'cas2' ? 111 : 141, $top-2, $case === 'cas2' ? 86 : 56, 16);
			if ($model === 'c22' && $a['batterie'] === 'oui') {
				$box(15, $top+28, 48, $langs->transnoentities('PVBatteryAC'));
				$pdf->Line(39, $top+28, 39, $top+19);
				$pdf->Line(39, $top+19, 105, $top+19);
			}
			if ($model === 'c5') {
				$box(15, $top+28, 48, $langs->transnoentities('PVBatteryCheck'));
			}
			if (($a['mode_autonome'] ?? '') === 'oui') {
				$box(145, $top+28, 49, $langs->transnoentities('PVBackupCheck'));
			}
			$pdf->SetXY(15, $top+68);
		}
		$pdf->MultiCell(180, 5, $langs->transnoentities('PVDetail'.($case ?: (($a['raccordement'] ?? '') === 'point_livraison' ? 'other' : 'pending'))), 0, 'L');
		$pdf->Ln(3);
		$pdf->SetFont('dejavusans', 'B', 11);
		$pdf->MultiCell(180, 7, $langs->transnoentities('PVInventory'), 0, 'L');
		$pdf->SetFont('dejavusans', '', 9);
		if (!$src->products) {
			$pdf->MultiCell(180, 6, $langs->transnoentities('PVInventoryEmpty'), 0, 'L');
		}
		if ($src->inventorySource) {
			$pdf->MultiCell(180, 6, $langs->transnoentities('PVSource').' • '.$src->inventorySource, 0, 'L');
		}
		foreach ($src->products as $id => $line) {
			$details = array();
			foreach (array('pmax'=>'Wp', 'phase_count'=>'ph', 'nominal_energy'=>'kWh') as $field=>$unit) {
				if (!empty($line['data']->$field)) {
					$details[] = ((float) $line['data']->$field).' '.$unit;
				}
			}
			$pdf->MultiCell(180, 6, $langs->transnoentities('PVF'.$families[$id]).'   /   '.$line['qty'].' × '.$line['name']
				.($details ? '   •   '.implode('   •   ', $details) : ''), 'B', 'L');
		}
		$pdf->Ln(5);
		$pdf->MultiCell(180, 5, $langs->transnoentities('PVReview'), 0, 'L');
		return $pdf->Output('', 'S');
	}

	/**
	 * @param array<string,string> $answers
	 * @param array<int,string> $families
	 * @param list<string> $selected
	 */
	public function archive(Project $project, PvConsuelSources $src, string $code, array $answers, array $families, array $selected, Translate $langs, array $files = array()): string
	{
		$answers = PvConsuelForm::validate($code, $answers);
		PvConsuelForm::checkComplete($answers);
		if (array_diff($selected, array_keys($src->files))) {
			throw new RuntimeException('PVRequired');
		}
		if (!empty($answers['cas_raccordement']) && !in_array($answers['cas_raccordement'], array('cas1', 'cas2'), true)) {
			throw new RuntimeException('PVInvalid');
		}
		$path = tempnam(PvConsuelForm::directory(), 'pv-');
		if (!$path || dirname((string) realpath($path)) !== realpath(PvConsuelForm::directory())) {
			throw new RuntimeException('PVDirectory');
		}
		$zip = new ZipArchive();
		$open = false;
		try {
			$open = $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true;
			if (!$open || !$zip->addFromString('01-'.str_replace(' ', '', PvConsuelForm::MODELS[$code]).'.pdf', $files['technical'] ?? $this->technical($code, $answers, $langs))
				|| !$zip->addFromString((empty($answers['cas_raccordement']) ? '02-Controle.pdf' : '02-Schema.pdf'), $files['diagram'] ?? $this->diagram($project, $src, $code, $answers, $families, $langs))) {
				throw new RuntimeException('PVZipError');
			}
			$total = 0;
			$seen = array();
			foreach ($selected as $key) {
				$item = $src->files[$key];
				if (isset($seen[$item['sha']])) {
					continue;
				}
				$file = $item['path'];
				if (!is_file($file) || is_link($file) || ($total += (int) filesize($file)) > 48 * 1024 * 1024) {
					throw new RuntimeException('PVSize');
				}
				$data = file_get_contents($file);
				$name = ($item['product'] > 0 ? '03-Produits/'.$item['product'].'-' : ($item['product'] < 0 ? '05-Projet/' : '04-Attestations/')).substr($key, 0, 10).'-'.dol_sanitizeFileName($item['name']);
				if (!$data || !hash_equals($item['sha'], hash('sha256', $data)) || !$zip->addFromString($name, $data)) {
					throw new RuntimeException('PVZipError');
				}
				$seen[$item['sha']] = true;
			}
			$closed = $zip->close();
			$open = false;
			if (!$closed || !($bytes = file_get_contents($path))) {
				throw new RuntimeException('PVZipError');
			}
			return $bytes;
		} finally {
			if ($open) {
				$zip->close();
			}
			if (is_file($path)) {
				unlink($path);
			}
		}
	}
}
