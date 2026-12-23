CREATE TABLE IF NOT EXISTS llx_pvproc_form_file (
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	entity integer NOT NULL DEFAULT 1,
	fk_form integer NOT NULL,
	file_key char(64) NOT NULL,
	UNIQUE KEY uk_pvproc_selected (entity, fk_form, file_key),
	KEY idx_pvproc_form (fk_form)
) ENGINE=InnoDB;
