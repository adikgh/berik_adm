<?
	// Қызметкерлер ЗП (2026-12-20): әр жазба company_staff_pay-де өз түрімен сақталады:
	//   d — Күндік (бір күн), w — Апталық (Дс–Жс, 7 күн), m — Айлық (айдың барлық күні).
	// Сома күндерге тең бөлініп (қалдығы соңғы күнге) company_pnl-ге қосылады — ОПиУ «Қызметкерлердің жалақысы» сол күндерде көрсетеді.
	// Өзгерткенде/өшіргенде ескі бөліктер company_pnl-ден дәл сол бөлумен алынады.
	class zpay {
		public static $fmts = ['d' => 'Күндік', 'w' => 'Апталық', 'm' => 'Айлық'];

		public static function table() {
			db::query("CREATE TABLE IF NOT EXISTS `company_staff_pay` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`branch_id` int(11) NOT NULL DEFAULT 0 COMMENT '0 = бүкіл компания (ортақ)',
				`row_key` varchar(40) NOT NULL COMMENT 'ОПиУ жолы: st_kitchen Повар, st_oper Оператор, st_admin Админ, st_agency Маркетолог',
				`fmt` char(1) NOT NULL DEFAULT 'd' COMMENT 'd күндік, w апталық, m айлық',
				`d_from` date NOT NULL,
				`d_to` date NOT NULL,
				`amount` bigint(20) NOT NULL DEFAULT 0,
				`upd_by` int(11) DEFAULT NULL,
				`upd_dt` datetime DEFAULT NULL,
				`ins_dt` datetime DEFAULT NULL,
				PRIMARY KEY (`id`),
				KEY `company_period` (`company_id`, `d_from`, `d_to`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Қызметкерлер жалақысы: күндік/апталық/айлық жазбалар'");
		}

		// Түрі мен бір күн бойынша кезең: [from, to] (екеуі де қоса)
		public static function range($fmt, $d) {
			$t = strtotime($d);
			if ($fmt == 'w') { $s = strtotime('-'.(intval(date('N', $t)) - 1).' day', $t); return [date('Y-m-d', $s), date('Y-m-d', strtotime('+6 day', $s))]; }
			if ($fmt == 'm') return [date('Y-m-01', $t), date('Y-m-t', $t)];
			return [date('Y-m-d', $t), date('Y-m-d', $t)];
		}

		// Соманы күндерге бөлу: [күн => бөлік], қалдығы соңғы күнге
		public static function split($from, $to, $amount) {
			$days = [];
			for ($t = strtotime($from); $t <= strtotime($to); $t = strtotime('+1 day', $t)) $days[] = date('Y-m-d', $t);
			$n = max(1, count($days)); $amount = intval($amount);
			$base = intdiv($amount, $n); $out = [];
			foreach ($days as $i => $d) $out[$d] = $base + ($i == $n - 1 ? $amount - $base * $n : 0);
			return $out;
		}

		// Жазбаның бөліктерін company_pnl-ге қосу ($sign = 1) не алу ($sign = -1)
		public static function apply($cmp, $has_b, $b, $k, $from, $to, $amount, $sign, $uid) {
			$cmp = intval($cmp); $b = intval($b); $uid = intval($uid); $now = date('Y-m-d H:i:s');
			$k = preg_replace('/[^a-z_]/', '', $k);
			$bw = $has_b ? " and branch_id = '$b'" : '';
			foreach (self::split($from, $to, $amount) as $d => $p) {
				if (!$p) continue;
				$v = $sign * $p;
				db::query("insert into company_pnl (company_id, ".($has_b ? "branch_id, " : "")."`day`, `plan`, row_key, amount, upd_by, upd_dt)
					values ('$cmp', ".($has_b ? "'$b', " : "")."'$d', 0, '$k', '$v', '$uid', '$now')
					on duplicate key update amount = amount + VALUES(amount), upd_by = VALUES(upd_by), upd_dt = VALUES(upd_dt)");
			}
			if ($sign < 0) db::query("delete from company_pnl where company_id = '$cmp' and `plan` = 0 and row_key = '$k' and `day` >= '$from' and `day` <= '$to' and amount <= 0$bw");
		}

		// Кезең мәтіні: 20.12 · 14–20.12 · Желтоқсан 2026
		public static function period($r) {
			$m = ['', 'Қаңтар', 'Ақпан', 'Наурыз', 'Сәуір', 'Мамыр', 'Маусым', 'Шілде', 'Тамыз', 'Қыркүйек', 'Қазан', 'Қараша', 'Желтоқсан'];
			$f = strtotime($r['d_from']); $t = strtotime($r['d_to']);
			if ($r['fmt'] == 'm') return $m[intval(date('n', $f))].' '.date('Y', $f);
			if ($r['fmt'] == 'w') return date('d', $f).(date('m', $f) != date('m', $t) ? '.'.date('m', $f) : '').'–'.date('d.m', $t);
			return date('d.m', $f);
		}
	}
