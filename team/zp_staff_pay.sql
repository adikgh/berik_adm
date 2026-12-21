-- Қызметкерлер ЗП: күндік/апталық/айлық жалақы жазбалары (2026-12-20)
-- Бет /zp/ ашылғанда өзі де құрылады (CREATE TABLE IF NOT EXISTS); бұл файл — қолмен жүктеу үшін.
CREATE TABLE IF NOT EXISTS `company_staff_pay` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(11) NOT NULL,
  `branch_id` int(11) NOT NULL DEFAULT 0 COMMENT '0 = бүкіл компания (ортақ)',
  `row_key` varchar(40) NOT NULL COMMENT 'ОПиУ жолы: st_kitchen Повар, st_oper Оператор, st_admin Админ, st_agency Маркетолог',
  `name` varchar(80) DEFAULT NULL COMMENT 'қызметкердің аты (бос = тек рөл)',
  `fmt` char(1) NOT NULL DEFAULT 'd' COMMENT 'd күндік, w апталық, m айлық',
  `d_from` date NOT NULL,
  `d_to` date NOT NULL,
  `amount` bigint(20) NOT NULL DEFAULT 0,
  `upd_by` int(11) DEFAULT NULL,
  `upd_dt` datetime DEFAULT NULL,
  `ins_dt` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `company_period` (`company_id`, `d_from`, `d_to`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Қызметкерлер жалақысы: күндік/апталық/айлық жазбалар';

-- Кесте бұрын (name бағанынсыз) құрылған болса:
ALTER TABLE `company_staff_pay` ADD COLUMN IF NOT EXISTS `name` varchar(80) DEFAULT NULL COMMENT 'қызметкердің аты (бос = тек рөл)' AFTER `row_key`;

-- Шаблон (2026-12-20): тұрақты тізім — аты, рөлі, күндік сомасы (бет ашылғанда өзі де құрылады)
CREATE TABLE IF NOT EXISTS `company_staff_pay_tpl` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(11) NOT NULL,
  `name` varchar(80) NOT NULL,
  `row_key` varchar(40) NOT NULL,
  `amount` bigint(20) NOT NULL DEFAULT 0,
  `sort` int(11) NOT NULL DEFAULT 0,
  `upd_dt` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `company_sort` (`company_id`, `sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Қызметкерлер ЗП шаблоны: аты, рөлі, күндік сомасы';

-- Жұмысшылар тіркеуі (2026-12-20): төлем түрі, телефон, архив (бет ашылғанда өзі де қосылады)
ALTER TABLE `company_staff_pay_tpl` ADD COLUMN IF NOT EXISTS `fmt` char(1) NOT NULL DEFAULT 'd' COMMENT 'd күндік, w апталық, m айлық' AFTER `row_key`;
ALTER TABLE `company_staff_pay_tpl` ADD COLUMN IF NOT EXISTS `phone` varchar(20) DEFAULT NULL AFTER `name`;
ALTER TABLE `company_staff_pay_tpl` ADD COLUMN IF NOT EXISTS `arh` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = жұмыстан кеткен' AFTER `sort`;

-- Лауазымдар, «ЗП беріледі», жинақ (2026-12-20; бет ашылғанда өзі де қосылады)
ALTER TABLE `company_staff_pay_tpl` ADD COLUMN IF NOT EXISTS `pos` varchar(20) DEFAULT NULL COMMENT 'лауазым: director, admin, marketer, manager, cashier, dist, chef, cook, courier, supplier' AFTER `phone`;
ALTER TABLE `company_staff_pay_tpl` ADD COLUMN IF NOT EXISTS `zp` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = ЗП беріледі (учет): жалақы бетінде шығады' AFTER `amount`;
ALTER TABLE `company_staff_pay` ADD COLUMN IF NOT EXISTS `pos` varchar(20) DEFAULT NULL COMMENT 'жұмысшы лауазымы (zpay::w_pos)' AFTER `row_key`;
CREATE TABLE IF NOT EXISTS `company_staff_payout` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(11) NOT NULL,
  `name` varchar(80) NOT NULL COMMENT 'жұмысшының аты (company_staff_pay_tpl.name)',
  `day` date NOT NULL,
  `amount` bigint(20) NOT NULL DEFAULT 0,
  `upd_by` int(11) DEFAULT NULL,
  `ins_dt` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `company_name` (`company_id`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жұмысшыларға берілген жалақы (жинақ: есептелді − берілді = қалдық)';

-- 2026-12-20: Жұмысшылар бір тізім (Команда + ЗП) және күндік смена
ALTER TABLE `company_staff_pay_tpl` ADD COLUMN IF NOT EXISTS `user_id` int(11) DEFAULT NULL COMMENT 'жүйеге кіретін болса: user.id (company_staff)' AFTER `company_id`;
CREATE TABLE IF NOT EXISTS `company_staff_shift` (
	`id` int(11) NOT NULL AUTO_INCREMENT,
	`company_id` int(11) NOT NULL,
	`day` date NOT NULL,
	`name` varchar(80) NOT NULL,
	`pos` varchar(20) DEFAULT NULL COMMENT 'zpay::w_pos кілті',
	`upd_by` int(11) DEFAULT NULL,
	`ins_dt` datetime DEFAULT NULL,
	PRIMARY KEY (`id`),
	UNIQUE KEY `company_day_name` (`company_id`, `day`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Күндік смена: кім жұмыста болды';

-- 2026-12-20: смена сағаты (сома = ставка × сағат / смена ұзақтығы)
ALTER TABLE `company_staff_shift` ADD COLUMN IF NOT EXISTS `hours` decimal(4,1) DEFAULT NULL COMMENT 'жұмыс істеген сағат (NULL = толық смена)' AFTER `pos`;
CREATE TABLE IF NOT EXISTS `company_staff_cfg` (
  `company_id` int(11) NOT NULL,
  `shift_h` decimal(4,1) NOT NULL DEFAULT 14.0 COMMENT 'бір смена неше сағат (ставка осыған)',
  `upd_dt` datetime DEFAULT NULL,
  PRIMARY KEY (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Компанияның смена баптауы';

-- 2026-12-21: бонус / штраф (Қалдық = есептелді + бонус − штраф − берілді; ОПиУ жалақы жолы ±)
CREATE TABLE IF NOT EXISTS `company_staff_adj` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(11) NOT NULL,
  `kind` char(1) NOT NULL DEFAULT 'f' COMMENT 'b бонус, f штраф',
  `name` varchar(80) NOT NULL COMMENT 'жұмысшының аты (company_staff_pay_tpl.name)',
  `day` date NOT NULL,
  `amount` bigint(20) NOT NULL DEFAULT 0,
  `reason` varchar(200) DEFAULT NULL COMMENT 'себебі',
  `row_key` varchar(40) NOT NULL DEFAULT '' COMMENT 'ОПиУ жолы, бос = тимеген',
  `upd_by` int(11) DEFAULT NULL,
  `ins_dt` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `company_name` (`company_id`, `name`),
  KEY `company_day` (`company_id`, `day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жұмысшылар бонусы мен штрафы (Қалдық = есептелді + бонус − штраф − берілді)';

-- 2026-12-21 Мамандар шаблоны (berik_adm PR «Мамандар»): компанияның лауазымдар тізімі.
-- Компания алғаш ашқанда жүйенің стандарт тізімі өзі көшіріледі (zpay::role_seed), бұл жерде тек кесте.
CREATE TABLE IF NOT EXISTS `company_staff_role` (
	`id` int(11) NOT NULL AUTO_INCREMENT,
	`company_id` int(11) NOT NULL,
	`k` varchar(20) NOT NULL COMMENT 'кілт: company_staff_pay_tpl.pos',
	`name` varchar(60) NOT NULL,
	`rk` varchar(20) NOT NULL DEFAULT '' COMMENT 'ОПиУ жолы, бос = жалақы жазылмайды',
	`sys` int(11) NOT NULL DEFAULT 6 COMMENT 'company_staff_positions.id',
	`shift` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = Сменада өз тобы',
	`icon` varchar(30) NOT NULL DEFAULT 'fa-user',
	`sort` int(11) NOT NULL DEFAULT 0,
	`arh` tinyint(1) NOT NULL DEFAULT 0,
	`upd_dt` datetime DEFAULT NULL,
	PRIMARY KEY (`id`),
	UNIQUE KEY `cmp_k` (`company_id`, `k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
