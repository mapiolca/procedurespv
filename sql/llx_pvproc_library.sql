CREATE TABLE IF NOT EXISTS llx_pvproc_library (
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	entity integer NOT NULL,
	fk_user integer NOT NULL,
	item_key char(64) NOT NULL,
	kind varchar(16) NOT NULL,
	payload text NOT NULL,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	UNIQUE KEY uk_pvproc_library (entity, fk_user, item_key)
) ENGINE=InnoDB;
