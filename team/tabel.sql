-- Табель-календарь, өтініштер, сағаттық жалақы, хабарламалар (2026-12-23). Қайта іске қосса зиян жоқ (MariaDB). Бет ашылғанда өзі де құрылады.
CREATE TABLE IF NOT EXISTS `company_staff_dayoff` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `kind` varchar(4) NOT NULL COMMENT 'rule кесте, day бір күн',
  `day` date NOT NULL COMMENT 'rule: осы күннен бастап',
  `v` varchar(24) NOT NULL DEFAULT '',
  `upd_by` int(11) DEFAULT NULL,
  `upd_dt` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `once` (`company_id`, `user_id`, `kind`, `day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Демалыс кестесі мен отпуск, ауырған, сұранған күндер';
CREATE TABLE IF NOT EXISTS `company_staff_req` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `kind` varchar(5) NOT NULL COMMENT 'off, vac, sick, leave, fix (белгілеуді ұмытқан), other',
  `day` date NOT NULL,
  `till` date NOT NULL,
  `t_in` varchar(5) NOT NULL DEFAULT '',
  `t_out` varchar(5) NOT NULL DEFAULT '',
  `note` varchar(500) NOT NULL DEFAULT '',
  `st` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0 күтіп тұр, 1 рұқсат, 2 бас тартылды',
  `by_id` int(11) DEFAULT NULL,
  `by_dt` datetime DEFAULT NULL,
  `by_note` varchar(300) NOT NULL DEFAULT '',
  `ins_dt` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `cmp` (`company_id`, `st`), KEY `usr` (`user_id`, `ins_dt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жұмысшының өтініші: демалыс, отпуск, ауырды, сұрану';
ALTER TABLE `company_staff_cfg`
  ADD COLUMN IF NOT EXISTS `h_ot` decimal(4,1) NOT NULL DEFAULT 0 COMMENT 'күніне осынша сағаттан асса ×1.5, 0 = өшік',
  ADD COLUMN IF NOT EXISTS `h_night` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = түнгі 22:00–06:00 сағат ×1.5',
  ADD COLUMN IF NOT EXISTS `h_away` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = сыртта болған уақыт шегеріледі',
  ADD COLUMN IF NOT EXISTS `h_early` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = смена басталғанға дейінгі уақыт саналмайды';
CREATE TABLE IF NOT EXISTS `company_staff_push` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `kind` varchar(10) NOT NULL,
  `title` varchar(200) NOT NULL,
  `body` varchar(500) NOT NULL DEFAULT '',
  `go` varchar(40) NOT NULL DEFAULT '' COMMENT 'басқанда ашылатын бет',
  `seen` tinyint(1) NOT NULL DEFAULT 0,
  `ins_dt` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `usr` (`user_id`, `company_id`, `id`), KEY `dt` (`ins_dt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Программадағы хабарламалар тізімі';
CREATE TABLE IF NOT EXISTS `company_staff_push_dev` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token` varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `os` varchar(8) NOT NULL DEFAULT '',
  `lang` varchar(2) NOT NULL DEFAULT 'kz',
  `mute` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = дыбыссыз',
  `upd_dt` datetime NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `token` (`token`), KEY `usr` (`user_id`), KEY `cmp` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Программа орнатылған телефондар, Firebase белгісі';
CREATE TABLE IF NOT EXISTS `company_staff_push_set` (
  `company_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `off` varchar(120) NOT NULL DEFAULT '' COMMENT 'өшірілген түрлері, үтірмен',
  `lang` varchar(2) NOT NULL DEFAULT 'kz',
  `upd_dt` datetime NOT NULL,
  PRIMARY KEY (`company_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жұмысшы қай хабарламаны алады';
CREATE TABLE IF NOT EXISTS `company_push_once` (
  `k` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `dt` datetime NOT NULL,
  PRIMARY KEY (`k`), KEY `dt` (`dt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Бір оқиға екі рет жіберілмеуі үшін';
