CREATE TABLE IF NOT EXISTS llx_pvproc_consuel (
	rowid integer PRIMARY KEY,
	entity integer NOT NULL,
	ref varchar(32) NOT NULL,
	model_pdf varchar(255) DEFAULT NULL,
	status integer NOT NULL DEFAULT 0,
	date_creation datetime NOT NULL,
	fk_user_creat integer NOT NULL,
	fk_user_modif integer NOT NULL,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	UNIQUE KEY uk_pvproc_consuel_ref (entity, ref),
	KEY idx_pvproc_consuel_status (entity, status)
) ENGINE=InnoDB;
