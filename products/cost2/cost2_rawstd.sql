-- Себес ▸ Шикізат СТАНДАРТЫ (2026-12-18): «Ун» бір жол, брендтері ішінде; баға — 2 апта накладной орташасы не қолмен. АЛДЫМЕН БЭКАП.
-- Қайта іске қосуға болады (MariaDB 10.6: ADD COLUMN IF NOT EXISTS). cost2_rawtype.sql бұрын іске қосылмаса, ол да осы жерде.
CREATE TABLE IF NOT EXISTS `company_raw_type` (
	`id` int(11) NOT NULL AUTO_INCREMENT,
	`company_id` int(11) NOT NULL,
	`name` varchar(120) NOT NULL,
	`unit` varchar(20) DEFAULT NULL,
	`area` varchar(40) DEFAULT NULL COMMENT 'қолдану аймағы: Тесто, Соус, Гарнир, Сусын …',
	`price_mode` varchar(5) NOT NULL DEFAULT 'auto' COMMENT 'auto — 2 апта накладной орташасы | hand — қолмен',
	`arh` tinyint(1) NOT NULL DEFAULT 0,
	`ins_dt` datetime NOT NULL DEFAULT current_timestamp(),
	PRIMARY KEY (`id`),
	KEY `company_id` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Себес: шикізат стандарты (брендтер тобы)';

ALTER TABLE `company_raw_type` ADD COLUMN IF NOT EXISTS `price_hand` decimal(12,2) NULL DEFAULT NULL COMMENT 'қолмен баға (1 кг / л / шт)';
ALTER TABLE `product_raw` ADD COLUMN IF NOT EXISTS `type_id` int(11) NULL DEFAULT NULL;
ALTER TABLE `product_raw` ADD INDEX IF NOT EXISTS `type_id` (`type_id`);
ALTER TABLE `product_raw` ADD COLUMN IF NOT EXISTS `type_k` decimal(12,4) NULL DEFAULT NULL COMMENT 'брендтің 1 өлшемі = неше стандарт өлшем (1 қап = 25 кг)';
-- ескі режимдер (last / avg) енді auto
UPDATE `company_raw_type` SET `price_mode` = 'auto' WHERE `price_mode` IN ('last', 'avg');
-- стандарт өлшемі тек кг / л / шт
UPDATE `company_raw_type` SET `unit` = 'кг' WHERE `unit` IN ('г', 'гр', 'kg') OR `unit` IS NULL OR `unit` = '';
UPDATE `company_raw_type` SET `unit` = 'л' WHERE `unit` IN ('мл', 'l');
UPDATE `company_raw_type` SET `unit` = 'кг' WHERE `unit` NOT IN ('кг', 'л', 'шт');

-- Аудармалар (kz, ru, en). Бар жолдарды өзгертпейді.
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std btn', 'kz', 'Ұқсас шикізатты {n} стандартқа жинау'), ('c2 Std btn', 'ru', 'Собрать похожее сырьё в {n} стандартов'), ('c2 Std btn', 'en', 'Group similar raw into {n} standards');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std k unknown', 'kz', 'Брендтің өлшемі стандартқа аударылмаған: 1 қап = неше кг екенін жазыңыз'), ('c2 Std k unknown', 'ru', 'Единица бренда не переведена в стандарт: укажите, сколько кг в 1 мешке'), ('c2 Std k unknown', 'en', 'Brand unit is not converted: enter how many kg are in 1 bag');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std brands', 'kz', '{n} бренд'), ('c2 Std brands', 'ru', '{n} бренд.'), ('c2 Std brands', 'en', '{n} brands');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std hand', 'kz', 'қолмен'), ('c2 Std hand', 'ru', 'вручную'), ('c2 Std hand', 'en', 'manual');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std 2w', 'kz', '2 апта орташа'), ('c2 Std 2w', 'ru', 'среднее за 2 недели'), ('c2 Std 2w', 'en', '2-week average');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std unused', 'kz', 'Қолданылмайтын {n}'), ('c2 Std unused', 'ru', 'Не используется: {n}'), ('c2 Std unused', 'en', 'Unused: {n}');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std unit', 'kz', 'Өлшемі'), ('c2 Std unit', 'ru', 'Единица'), ('c2 Std unit', 'en', 'Unit');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std price', 'kz', 'Бағасы'), ('c2 Std price', 'ru', 'Цена'), ('c2 Std price', 'en', 'Price');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std auto', 'kz', 'Соңғы 2 апта накладнойының орташасы'), ('c2 Std auto', 'ru', 'Среднее по накладным за последние 2 недели'), ('c2 Std auto', 'en', 'Average of the last 2 weeks of invoices');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std auto none', 'kz', 'накладной жоқ: брендтер бағасының орташасы'), ('c2 Std auto none', 'ru', 'накладных нет: среднее цен брендов'), ('c2 Std auto none', 'en', 'no invoices: average of brand prices');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std auto period', 'kz', '{f}–{t}, {n} жол'), ('c2 Std auto period', 'ru', '{f}–{t}, строк: {n}'), ('c2 Std auto period', 'en', '{f}–{t}, {n} lines');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std manual', 'kz', 'Қолмен'), ('c2 Std manual', 'ru', 'Вручную'), ('c2 Std manual', 'en', 'Manual');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std brands title', 'kz', 'Брендтер'), ('c2 Std brands title', 'ru', 'Бренды'), ('c2 Std brands title', 'en', 'Brands');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std brand', 'kz', 'Бренд / накладнойдағы атауы'), ('c2 Std brand', 'ru', 'Бренд / название в накладной'), ('c2 Std brand', 'en', 'Brand / invoice name');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std k', 'kz', '1 өлш. ='), ('c2 Std k', 'ru', '1 ед. ='), ('c2 Std k', 'en', '1 unit =');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std last', 'kz', 'Соңғы закуп'), ('c2 Std last', 'ru', 'Последняя закупка'), ('c2 Std last', 'en', 'Last purchase');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std split', 'kz', 'Бөлу'), ('c2 Std split', 'ru', 'Отделить'), ('c2 Std split', 'en', 'Split');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std split hint', 'kz', 'Бұл брендті бөлек стандарт ету'), ('c2 Std split hint', 'ru', 'Сделать этот бренд отдельным стандартом'), ('c2 Std split hint', 'en', 'Make this brand a separate standard');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std merge', 'kz', 'Басқа стандартты осыған қосу'), ('c2 Std merge', 'ru', 'Присоединить другой стандарт'), ('c2 Std merge', 'en', 'Merge another standard here');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std merge btn', 'kz', 'Қосу'), ('c2 Std merge btn', 'ru', 'Добавить'), ('c2 Std merge btn', 'en', 'Add');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std not used', 'kz', 'рецептте жоқ'), ('c2 Std not used', 'ru', 'нет в рецептах'), ('c2 Std not used', 'en', 'not in recipes');
INSERT IGNORE INTO `site_word` (`name`, `lang`, `txt`) VALUES ('c2 Std hint', 'kz', 'Дайындамада тек стандарт таңдалады. Кез келген бренд сатып алынса, бағасы стандарт өлшемге (кг / л / шт) аударылып, ортақ бағаға кіреді.'), ('c2 Std hint', 'ru', 'В заготовках выбирается только стандарт. Любой купленный бренд пересчитывается в единицу стандарта (кг / л / шт) и входит в общую цену.'), ('c2 Std hint', 'en', 'Semi-finished items use only the standard. Any purchased brand is converted to the standard unit (kg / l / pcs) and counted in the shared price.');
