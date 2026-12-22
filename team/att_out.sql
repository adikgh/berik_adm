-- Смена ішінде неге шықты: темекі, дүкен, тамақ, жұмыспен, басқа (berik_adm). Қайта салуға болады, дерек өшпейді.
ALTER TABLE `company_staff_att_ev` ADD COLUMN IF NOT EXISTS `why` varchar(10) DEFAULT NULL COMMENT 'неге шықты: smoke, shop, food, work, other';
