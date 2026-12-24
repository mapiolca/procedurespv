<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */
abstract class CommonDocGenerator
{
	public $db, $name, $description, $page_largeur, $page_hauteur, $format, $update_main_doc_field;
	public function __construct($db) { $this->db = $db; }
}
