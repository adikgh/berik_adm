-- Келу-кету (бет пен локация) және тапсырмалар, 2026-12-22
-- Қайта іске қосса да зияны жоқ.

CREATE TABLE IF NOT EXISTS `company_staff_att_place` (
	`id` int(11) NOT NULL AUTO_INCREMENT,
	`company_id` int(11) NOT NULL,
	`name` varchar(80) NOT NULL,
	`lat` decimal(10,7) NOT NULL,
	`lon` decimal(10,7) NOT NULL,
	`radius` int(11) NOT NULL DEFAULT 100 COMMENT 'метр',
	`arh` tinyint(1) NOT NULL DEFAULT 0,
	`upd_by` int(11) DEFAULT NULL,
	`upd_dt` datetime DEFAULT NULL,
	PRIMARY KEY (`id`), KEY `cmp` (`company_id`, `arh`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жұмыс орындары (келу-кету геоаймағы)';

CREATE TABLE IF NOT EXISTS `company_staff_face` (
	`id` int(11) NOT NULL AUTO_INCREMENT,
	`company_id` int(11) NOT NULL,
	`user_id` int(11) NOT NULL,
	`vec` text NOT NULL COMMENT 'бет үлгісі: 128 сан, JSON',
	`photo` mediumblob DEFAULT NULL COMMENT 'тек Бастық растағанша, сосын өшеді',
	`st` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0 растауды күтеді, 1 расталған',
	`ok_by` int(11) DEFAULT NULL,
	`ins_dt` datetime DEFAULT NULL,
	`upd_dt` datetime DEFAULT NULL,
	PRIMARY KEY (`id`), UNIQUE KEY `cmp_user` (`company_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жұмысшының бет үлгісі';

CREATE TABLE IF NOT EXISTS `company_staff_att` (
	`id` int(11) NOT NULL AUTO_INCREMENT,
	`company_id` int(11) NOT NULL,
	`user_id` int(11) NOT NULL,
	`name` varchar(80) NOT NULL DEFAULT '' COMMENT 'company_staff_pay_tpl.name (сол кездегі)',
	`pos` varchar(20) NOT NULL DEFAULT '' COMMENT 'company_staff_role.k',
	`day` date NOT NULL COMMENT 'жұмыс күні (06:00-ден)',
	`in_dt` datetime NOT NULL,
	`in_place` int(11) DEFAULT NULL,
	`in_dist` int(11) DEFAULT NULL COMMENT 'метр',
	`in_cos` decimal(4,3) DEFAULT NULL COMMENT 'бет ұқсастығы',
	`out_dt` datetime DEFAULT NULL,
	`out_place` int(11) DEFAULT NULL COMMENT 'NULL = аймақтан тыс белгіледі',
	`out_dist` int(11) DEFAULT NULL,
	`out_cos` decimal(4,3) DEFAULT NULL,
	`fix_by` int(11) DEFAULT NULL COMMENT 'уақытын қолмен түзеткен',
	`fix_dt` datetime DEFAULT NULL,
	PRIMARY KEY (`id`), KEY `cmp_day` (`company_id`, `day`), KEY `user_in` (`user_id`, `in_dt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Келу-кету: бір жол = бір келу мен кету';

CREATE TABLE IF NOT EXISTS `company_staff_att_ev` (
	`id` int(11) NOT NULL AUTO_INCREMENT,
	`company_id` int(11) NOT NULL,
	`user_id` int(11) NOT NULL,
	`att_id` int(11) DEFAULT NULL,
	`kind` varchar(10) NOT NULL COMMENT 'in, out, enter, exit, geo_off, geo_on, bad_face, bad_place, bad_gps, fix',
	`place_id` int(11) DEFAULT NULL,
	`dist` int(11) DEFAULT NULL COMMENT 'метр',
	`cos` decimal(4,3) DEFAULT NULL,
	`dt` datetime NOT NULL COMMENT 'оқиға уақыты',
	`ins_dt` datetime NOT NULL COMMENT 'серверге түскен уақыты',
	PRIMARY KEY (`id`), UNIQUE KEY `once` (`user_id`, `kind`, `dt`), KEY `att` (`att_id`, `dt`), KEY `cmp_dt` (`company_id`, `dt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Келу-кету оқиғалары';

CREATE TABLE IF NOT EXISTS `company_staff_task` (
	`id` int(11) NOT NULL AUTO_INCREMENT,
	`company_id` int(11) NOT NULL,
	`title` varchar(200) NOT NULL,
	`note` varchar(1000) NOT NULL DEFAULT '',
	`user_id` int(11) DEFAULT NULL COMMENT 'бір адамға',
	`pos` varchar(20) DEFAULT NULL COMMENT 'маманға (company_staff_role.k); екеуі де бос = бәріне',
	`rep` char(1) NOT NULL DEFAULT '' COMMENT 'бос бір рет, d күн сайын, w апта сайын (day-дің апта күні)',
	`day` date NOT NULL COMMENT 'бір реттік — күні, қайталанатын — басталуы',
	`till` varchar(5) NOT NULL DEFAULT '' COMMENT 'неше сағатқа дейін HH:MM',
	`arh` tinyint(1) NOT NULL DEFAULT 0,
	`ins_by` int(11) DEFAULT NULL,
	`ins_dt` datetime DEFAULT NULL,
	PRIMARY KEY (`id`), KEY `cmp` (`company_id`, `arh`, `day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жұмысшыларға тапсырма';

CREATE TABLE IF NOT EXISTS `company_staff_task_done` (
	`id` int(11) NOT NULL AUTO_INCREMENT,
	`task_id` int(11) NOT NULL,
	`day` date NOT NULL,
	`user_id` int(11) NOT NULL,
	`note` varchar(300) NOT NULL DEFAULT '',
	`dt` datetime NOT NULL,
	PRIMARY KEY (`id`), UNIQUE KEY `once` (`task_id`, `day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Тапсырма орындалды: күніне бір рет, кім істегені';

ALTER TABLE `company_staff_role` ADD COLUMN IF NOT EXISTS `start_t` varchar(5) NOT NULL DEFAULT '' COMMENT 'смена басталуы HH:MM, бос = кешігу саналмайды';
ALTER TABLE `company_staff_cfg` ADD COLUMN IF NOT EXISTS `att_shift` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = программада келді десе, Сменада өзі белгіленеді';
