CREATE TABLE IF NOT EXISTS llx_pvproc_consuel_event (
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	entity integer NOT NULL,
	fk_consuel integer NOT NULL,
	fk_user integer NOT NULL,
	date_event datetime NOT NULL,
	status integer NOT NULL,
	revision integer NOT NULL,
	note varchar(500),
	UNIQUE KEY uk_pvproc_consuel_event (entity, fk_consuel, revision)
) ENGINE=InnoDB;
