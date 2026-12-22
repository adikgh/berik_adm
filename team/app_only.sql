-- «Тек программа арқылы» қосқышы мен курьер кезегі (berik_adm). Қайта салуға болады, дерек өшпейді.
ALTER TABLE `company` ADD COLUMN IF NOT EXISTS `app_only` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = жұмысшылар тек Berik POS программасымен істейді';
ALTER TABLE `company_staff_att` ADD COLUMN IF NOT EXISTS `q_dt` datetime DEFAULT NULL COMMENT 'курьер кезекке тұрған уақыты, NULL = кезекте емес';
