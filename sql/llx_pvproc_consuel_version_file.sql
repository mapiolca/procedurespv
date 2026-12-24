CREATE TABLE IF NOT EXISTS llx_pvproc_consuel_version_file (
	entity integer NOT NULL,
	fk_consuel integer NOT NULL,
	version_no integer NOT NULL,
	kind varchar(10) NOT NULL,
	part_no integer NOT NULL,
	content mediumtext NOT NULL,
	PRIMARY KEY (entity, fk_consuel, version_no, kind, part_no)
) ENGINE=InnoDB;
