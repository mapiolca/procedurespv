CREATE TABLE IF NOT EXISTS llx_pvproc_consuel_version (
	entity integer NOT NULL,
	fk_consuel integer NOT NULL,
	version_no integer NOT NULL,
	revision integer NOT NULL,
	date_validation datetime NOT NULL,
	fk_user_valid integer NOT NULL,
	date_deposit datetime NULL,
	fk_user_deposit integer NULL,
	reason varchar(500) NOT NULL,
	proof_name varchar(180) NOT NULL,
	snapshot mediumtext NOT NULL,
	PRIMARY KEY (entity, fk_consuel, version_no),
	UNIQUE KEY uk_pvproc_version_revision (entity, fk_consuel, revision)
) ENGINE=InnoDB;
