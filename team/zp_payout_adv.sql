-- Жұмысшыларға аванс (Күндік есеп, 2026-12-23). Қайта іске қосса зиян жоқ (MariaDB).
ALTER TABLE `company_staff_payout` ADD COLUMN IF NOT EXISTS `adv` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 — аванс (Күндік есептен)' AFTER `amount`;
