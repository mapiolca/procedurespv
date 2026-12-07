<?php
/* Copyright (C) 2026 Pierre Ardoin <developpeur@lesmetiersdubatiment.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__.'/../../../../class/consuelsc144c22.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';

/**
 * Fill the official SC 144C2-2 background using the native Dolibarr PDF engine.
 */
final class pdf_raccordement_consuel
{
	/**
	 * @param array<string,string> $values Validated draft answers
	 * @return string PDF bytes
	 */
	public function render(array $values, bool $preview): string
	{
		$pdf = pdf_getInstance(array(595.32, 841.92), 'pt');
		if (!method_exists($pdf, 'setSourceFile') || !method_exists($pdf, 'importPage') || !method_exists($pdf, 'useTemplate')) {
			throw new RuntimeException('TCPDI is unavailable');
		}
		$pdf->setPrintHeader(false);
		$pdf->setPrintFooter(false);
		$pdf->SetAutoPageBreak(false);
		$pdf->SetMargins(0, 0, 0);
		$pdf->setCellPaddings(0, 0, 0, 0);
		$pdf->SetTitle('CONSUEL SC 144C2-2');
		$pdf->SetCreator('Dolibarr');

		if ($pdf->setSourceFile(ConsuelSc144c22::TEMPLATE) !== 3) {
			throw new RuntimeException('Unexpected SC 144C2-2 page count');
		}
		for ($page = 1; $page <= 3; $page++) {
			$template = $pdf->importPage($page);
			$pdf->AddPage();
			$pdf->useTemplate($template, 0, 0);
			$this->writeAnswers($pdf, $page, $values);
			if ($preview) {
				$pdf->SetFont('dejavusans', 'B', 10);
				$pdf->SetTextColor(130, 45, 30);
				$pdf->Text(34, 809, 'APERÇU / PREVIEW');
				$pdf->SetTextColor(0, 0, 0);
			}
		}

		$bytes = $pdf->Output('', 'S');
		if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-')) {
			throw new RuntimeException('Invalid SC 144C2-2 rendering');
		}

		return $bytes;
	}

	/**
	 * @param TCPDF $pdf
	 * @param array<string,string> $values
	 */
	private function writeAnswers($pdf, int $page, array $values): void
	{
		foreach (ConsuelSc144c22::sections() as $section) {
			foreach ($section as $key => $field) {
				$value = $values[$key] ?? '';
				if ($value === '' || !ConsuelSc144c22::applies($values, $field[3] ?? array())) {
					continue;
				}

				$type = $field[1];
				$position = $field[2];
				if ($type === 'select') {
					$this->mark($pdf, $page, $position[$value] ?? array());
					continue;
				}
				if ($type === 'confirmation') {
					if ($value === '1') {
						$this->mark($pdf, $page, $position);
					}
					continue;
				}
				if ($type === 'countmark') {
					$this->mark($pdf, $page, $position[1]);
					$position = $position[0];
				}
				if ($type === 'date') {
					$value = substr($value, 8, 2).'/'.substr($value, 5, 2).'/'.substr($value, 0, 4);
				}
				if ($type === 'decimal') {
					$value = str_replace('.', ',', $value);
				}
				$placements = is_array($position[0]) ? $position : array($position);
				foreach ($placements as $box) {
					if ($box[0] !== $page) {
						continue;
					}
					$pdf->SetFont('dejavusans', '', 9);
					$width = $pdf->GetStringWidth($value);
					$fontSize = $width > $box[3] ? 9 * $box[3] / $width : 9;
					if ($fontSize < 6) {
						throw new LengthException($key);
					}
					$pdf->SetFontSize($fontSize);
					$pdf->Text($box[1], $box[2] - $fontSize, $value);
				}
			}
		}
	}

	/** @param TCPDF $pdf @param list<float|int> $position */
	private function mark($pdf, int $page, array $position): void
	{
		if (($position[0] ?? 0) === $page) {
			$pdf->SetFont('dejavusans', 'B', 8);
			$pdf->Text($position[1] + 0.3, $position[2] - 1, 'X');
		}
	}
}
