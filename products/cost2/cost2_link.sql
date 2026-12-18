-- Себес ▸ Бірдей тағамдар (2026-12-18): «Цезарь жареный» граммовкасы «Цезарь»-дан алынады. АЛДЫМЕН БЭКАП. Қайта іске қосуға болады.
ALTER TABLE `product` ADD COLUMN IF NOT EXISTS `gram_of` int(11) NULL DEFAULT NULL COMMENT 'граммовкасы алынатын тағам (products/cost2/link.php)';
