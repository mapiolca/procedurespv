CREATE TABLE IF NOT EXISTS llx_pvproc_form_product (
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	entity integer NOT NULL DEFAULT 1,
	fk_form integer NOT NULL,
	fk_product integer NOT NULL,
	family varchar(24) NOT NULL,
	UNIQUE KEY uk_pvproc_role (entity, fk_form, fk_product),
	KEY idx_pvproc_plantprod (fk_product),
	KEY idx_pvproc_role_form (fk_form)
) ENGINE=InnoDB;
