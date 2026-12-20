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
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Қызметкерлер жалақысы: күндік/апталық/айлық жазбалар'");
			// 2026-12-20: аты-жөні бағаны (алғашқы нұсқада жоқ еді)
			if (!sch::col('company_staff_pay', 'name')) @db::query("ALTER TABLE `company_staff_pay` ADD COLUMN `name` varchar(80) DEFAULT NULL COMMENT 'қызметкердің аты (бос = тек рөл)' AFTER `row_key`");
		}

		// Шаблон (2026-12-20): компанияның тұрақты тізімі — аты, рөлі, күндік сомасы. «Шаблоннан толтыру» тізімді дайын ашады.
		public static function tpl_table() {
			db::query("CREATE TABLE IF NOT EXISTS `company_staff_pay_tpl` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`name` varchar(80) NOT NULL,
				`row_key` varchar(40) NOT NULL,
				`amount` bigint(20) NOT NULL DEFAULT 0,
				`sort` int(11) NOT NULL DEFAULT 0,
				`upd_dt` datetime DEFAULT NULL,
				PRIMARY KEY (`id`),
				KEY `company_sort` (`company_id`, `sort`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Қызметкерлер ЗП шаблоны: аты, рөлі, күндік сомасы'");
			// Жұмысшылар тіркеуі (2026-12-20): төлем түрі, телефон (міндетті емес), архив
			if (!sch::col('company_staff_pay_tpl', 'fmt')) @db::query("ALTER TABLE `company_staff_pay_tpl` ADD COLUMN `fmt` char(1) NOT NULL DEFAULT 'd' COMMENT 'd күндік, w апталық, m айлық' AFTER `row_key`");
			if (!sch::col('company_staff_pay_tpl', 'phone')) @db::query("ALTER TABLE `company_staff_pay_tpl` ADD COLUMN `phone` varchar(20) DEFAULT NULL AFTER `name`");
			if (!sch::col('company_staff_pay_tpl', 'arh')) @db::query("ALTER TABLE `company_staff_pay_tpl` ADD COLUMN `arh` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = жұмыстан кеткен' AFTER `sort`");
		}

		// Жұмысшы рөлдері: ОПиУ жолдары + Курьер (курьер жалақысы фактімен, жалақы бетінде жазылмайды)
		public static function w_roles() {
			return ['st_kitchen' => 'Повар', 'st_oper' => 'Оператор', 'st_admin' => 'Админ', 'st_agency' => 'Маркетолог', 'courier' => 'Курьер (факт)'];
		}

		// Тізімнен жұмысшыларды жаңарту: аты бар болса — рөлі мен ставкасы жаңарады, жоқ болса — қосылады. $rows = [[name, row_key, amount, fmt], ...]
		public static function tpl_upsert($cmp, $rows) {
			$cmp = intval($cmp); $now = date('Y-m-d H:i:s');
			$have = [];
			foreach (self::tpl_get($cmp, true) as $t) $have[mb_strtolower($t['name'])] = (int)$t['id'];
			$sort = count($have);
			foreach ($rows as $r) {
				$nm = self::clean_name($r[0]); if ($nm === '') continue;
				$n = mysqli_real_escape_string(db::$connect, $nm);
				$k = preg_replace('/[^a-z_]/', '', $r[1]); $a = intval($r[2]); $f = in_array(@$r[3], ['d', 'w', 'm'], true) ? $r[3] : 'd';
				if (isset($have[mb_strtolower($nm)])) db::query("update company_staff_pay_tpl set row_key = '$k', amount = '$a', fmt = '$f', arh = 0, upd_dt = '$now' where id = '".$have[mb_strtolower($nm)]."'");
				else { db::query("insert into company_staff_pay_tpl (company_id, name, row_key, fmt, amount, sort, upd_dt) values ('$cmp', '$n', '$k', '$f', '$a', '".($sort++)."', '$now')"); $have[mb_strtolower($nm)] = 1; }
			}
		}
		public static function tpl_get($cmp, $with_arh = false) {
			$out = []; $cmp = intval($cmp);
			$aw = (!$with_arh && sch::col('company_staff_pay_tpl', 'arh')) ? ' and arh = 0' : '';
			$q = db::query("select * from company_staff_pay_tpl where company_id = '$cmp'$aw order by sort asc, id asc");
			while ($q && $r = mysqli_fetch_assoc($q)) $out[] = $r;
			return $out;
		}
		// Шаблонды толық ауыстыру: $rows = [[name, row_key, amount], ...]
		public static function tpl_save($cmp, $rows) {
			$cmp = intval($cmp); $now = date('Y-m-d H:i:s');
			db::query("delete from company_staff_pay_tpl where company_id = '$cmp'");
			foreach (array_values($rows) as $i => $r) {
				$n = mysqli_real_escape_string(db::$connect, self::clean_name($r[0]));
				$k = preg_replace('/[^a-z_]/', '', $r[1]); $a = intval($r[2]);
				if ($n === '' || $k === '') continue;
				db::query("insert into company_staff_pay_tpl (company_id, name, row_key, amount, sort, upd_dt) values ('$cmp', '$n', '$k', '$a', '$i', '$now')");
			}
		}

		// Атты тазалау: артық бос орын, тыныс белгілері шетінен
		public static function clean_name($n) {
			$n = preg_replace('/^[\s*•·\-–—:;,.]+|[\s*•·\-–—:;,.]+$/u', '', preg_replace('/\s+/u', ' ', strip_tags((string)$n))); // trim() көп байтты таңбаны бұзады
			return mb_substr($n, 0, 80);
		}

		// Рөлді аттан не лауазымнан болжау (маркетинг → Маркетолог, т.б.)
		public static function guess_role($n) {
			$n = mb_strtolower((string)$n);
			if (preg_match('/марке|таргет|smm|реклам/u', $n)) return 'st_agency';
			if (preg_match('/повар|кухн|аспаз|сушист|пицц/u', $n)) return 'st_kitchen';
			if (preg_match('/админ|директ|управ|менедж/u', $n)) return 'st_admin';
			if (preg_match('/опер|кассир|касса/u', $n)) return 'st_oper';
			return '';
		}

		// Компанияның таныс адамдары: [аты => рөл] — осы беттегі соңғы жазбалардан, сосын Командадағы қызметкерлерден (лауазым атауы бойынша)
		public static function people($cmp) {
			$cmp = intval($cmp); $p = [];
			foreach (self::tpl_get($cmp) as $t) if ($t['row_key'] != 'courier') $p[$t['name']] = $t['row_key'];
			if (sch::col('company_staff_pay', 'name')) {
				$q = db::query("select name, row_key from company_staff_pay where company_id = '$cmp' and name is not null and name != '' order by id desc limit 500");
				while ($q && $r = mysqli_fetch_assoc($q)) if (!isset($p[$r['name']])) $p[$r['name']] = $r['row_key'];
			}
			$q = db::query("select u.name, u.surname, sp.name as pos from company_staff s inner join user u on u.id = s.user_id
				left join company_staff_positions sp on sp.id = s.positions_id
				where s.company_id = '$cmp' and s.positions_id != 1 and IFNULL(s.archive, 0) = 0");
			while ($q && $r = mysqli_fetch_assoc($q)) {
				$n = self::clean_name($r['name']);
				if ($n === '' || isset($p[$n])) continue;
				$p[$n] = self::guess_role($r['pos']);
			}
			return $p;
		}

		// «Тізіммен жазу» жолдарын түсіну: «* Нұрәділ 2790 + 500 = 3290», «Маркетинг = 9900», «Қасым 16000».
		// Қайтарады: [[name, amount], ...]; «Барлығы/Итого» жолы өткізіледі.
		public static function parse($txt) {
			$out = [];
			foreach (preg_split('/\r\n|\r|\n/u', (string)$txt) as $line) {
				$line = trim(preg_replace('/^[\s*•·\-–—\d]+[.)]\s+/u', '', trim($line)));
				$line = preg_replace('/^[\s*•·\-–—]+/u', '', $line);
				if ($line === '') continue;
				if (!preg_match('/^(.*?[^\d\s=+:\-][^\d=+]*?)\s*[:=\-–—]?\s*([\d\s+.,=]+)\s*(₸|тг|тенге)?\.?\s*$/u', $line, $m)) continue;
				$name = self::clean_name($m[1]);
				if ($name === '' || preg_match('/^(барлығы|барлыгы|итого|всего|жалпы|total)$/iu', $name)) continue;
				$expr = $m[2];
				if (strpos($expr, '=') !== false) { $parts = explode('=', $expr); $expr = end($parts); }
				$sum = 0;
				foreach (explode('+', $expr) as $x) $sum += intval(preg_replace('/[^\d]/', '', $x));
				if ($sum > 0) $out[] = [$name, $sum];
			}
			return $out;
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
