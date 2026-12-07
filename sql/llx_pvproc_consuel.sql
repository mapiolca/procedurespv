-- One saved SC 144C2-2 per generator. Answers freeze the data submitted by the installer.
CREATE TABLE llx_pvproc_consuel
(
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	entity integer DEFAULT 1 NOT NULL,
	fk_raccordement integer NOT NULL,
	draft_key char(32) NOT NULL,
	revision integer DEFAULT 1 NOT NULL,
	answers mediumtext NOT NULL,
	datec datetime NOT NULL,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat integer NOT NULL,
	fk_user_modif integer NOT NULL,
	UNIQUE KEY uk_pvproc_consuel_draft (entity, fk_raccordement, draft_key)
) ENGINE=innodb;
