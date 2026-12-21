-- Накладной 3 статусы: Жоба (status 0) → Қабылданды (status 1) → Себеске қосылды (status 1, cost_on 1).
-- Шикізат бағасы (Себес, 2 апта орташасы) тек cost_on = 1 накладнойдан алынады.
ALTER TABLE `waybill` ADD COLUMN IF NOT EXISTS `cost_on` tinyint(1) NOT NULL DEFAULT 0 AFTER `status`;
-- Бұрын қабылданған накладнойлар себесте қала берсін (бағалар өзгермесін). Керек болмаса, бұл жолды алып тастаңыз.
UPDATE `waybill` SET `cost_on` = 1 WHERE `status` = 1;
