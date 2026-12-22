-- Күндік есеп ▸ сақталған күндер (2026-12-22). АЛДЫМЕН БЭКАП. Қайта іске қосуға болады.
-- Кесте жоқ болса, бірінші «Сақтау» өзі де жасайды.
CREATE TABLE IF NOT EXISTS `company_daily_report` (
	`id` int(11) NOT NULL AUTO_INCREMENT,
	`company_id` int(11) NOT NULL,
	`day` date NOT NULL COMMENT 'жұмыс күні (06:00-ден)',
	`total` bigint(20) NOT NULL DEFAULT 0 COMMENT 'Жалпы',
	`rest` bigint(20) NOT NULL DEFAULT 0 COMMENT 'Қалды',
	`data` mediumtext NOT NULL COMMENT 'есептің барлық саны, JSON',
	`user_id` int(11) NOT NULL DEFAULT 0,
	`upd_dt` datetime NOT NULL,
	PRIMARY KEY (`id`),
	UNIQUE KEY `company_day` (`company_id`, `day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Күндік есеп: сақталған күндер';
