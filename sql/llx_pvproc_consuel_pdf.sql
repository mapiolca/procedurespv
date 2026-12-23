CREATE TABLE IF NOT EXISTS llx_pvproc_consuel_pdf (
	fk_consuel integer PRIMARY KEY,
	entity integer NOT NULL,
	revision integer NOT NULL,
	date_generation datetime NOT NULL,
	sources text NOT NULL,
	technical mediumtext NOT NULL,
	diagram mediumtext NOT NULL
) ENGINE=InnoDB;
