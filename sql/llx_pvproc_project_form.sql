CREATE TABLE IF NOT EXISTS llx_pvproc_project_form (
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	entity integer NOT NULL DEFAULT 1,
	fk_project integer NOT NULL,
	fk_plant integer NOT NULL DEFAULT 0,
	form_code varchar(8) NOT NULL,
	answers text NOT NULL,
	revision integer NOT NULL DEFAULT 1,
	fk_user_modif integer NOT NULL,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	UNIQUE KEY uk_pvproc_form (entity, fk_project, fk_plant, form_code),
	KEY idx_pvproc_project (fk_project),
	KEY idx_pvproc_plant (fk_plant)
) ENGINE=InnoDB;
