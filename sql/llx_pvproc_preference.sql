CREATE TABLE IF NOT EXISTS llx_pvproc_preference (
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	entity integer NOT NULL DEFAULT 1,
	fk_product integer NOT NULL,
	file_key char(64) NOT NULL,
	fk_user_modif integer NOT NULL,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	UNIQUE KEY uk_pvproc_pref (entity, fk_product, file_key),
	KEY idx_pvproc_product (fk_product)
) ENGINE=InnoDB;
