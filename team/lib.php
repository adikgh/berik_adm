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
			if (!sch::col('company_staff_pay', 'pos')) @db::query("ALTER TABLE `company_staff_pay` ADD COLUMN `pos` varchar(20) DEFAULT NULL COMMENT 'жұмысшы лауазымы (zpay::w_pos)' AFTER `row_key`");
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
			if (!sch::col('company_staff_pay_tpl', 'pos')) @db::query("ALTER TABLE `company_staff_pay_tpl` ADD COLUMN `pos` varchar(20) DEFAULT NULL COMMENT 'лауазым: director, admin, marketer, manager, cashier, dist, chef, cook, courier, supplier' AFTER `phone`");
			if (!sch::col('company_staff_pay_tpl', 'zp')) @db::query("ALTER TABLE `company_staff_pay_tpl` ADD COLUMN `zp` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = ЗП беріледі (учет): жалақы бетінде шығады' AFTER `amount`");
			// 2026-12-20: «Команда» мен «Жұмысшылар» бір бет — жүйеге кіретін адаммен байланыс (company_staff.user_id)
			if (!sch::col('company_staff_pay_tpl', 'user_id')) @db::query("ALTER TABLE `company_staff_pay_tpl` ADD COLUMN `user_id` int(11) DEFAULT NULL COMMENT 'жүйеге кіретін болса: user.id (company_staff)' AFTER `company_id`");
			if (!sch::col('company_staff_pay_tpl', 'arh')) @db::query("ALTER TABLE `company_staff_pay_tpl` ADD COLUMN `arh` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = жұмыстан кеткен' AFTER `sort`");
		}

		// Жұмысшы лауазымдары (user 2026-12-20) → ОПиУ жолы. Бос жол = жалақы бетінде жазылмайды (курьер — фактімен, поставщик — жалақы емес)
		public static function w_pos() {
			return [
				'director' => ['Директор', 'st_admin'],
				'admin'    => ['Басқарушы (Админ)', 'st_admin'],
				'marketer' => ['Маркетолог (агенттік)', 'st_agency'],
				'manager'  => ['Менеджер', 'st_oper'],
				'cashier'  => ['Кассир (Оператор)', 'st_oper'],
				'dist'     => ['Раздача (бас курьер)', 'st_oper'],
				'chef'     => ['Шеф-повар', 'st_kitchen'],
				'sushi'    => ['Суши повар', 'st_kitchen'],
				'pizza'    => ['Пицца повар', 'st_kitchen'],
				'prep'     => ['Заготовка', 'st_kitchen'],
				'cook'     => ['Повар', 'st_kitchen'],
				'tech'     => ['Тех персонал', 'st_tech'],
				'courier'  => ['Курьер (факт)', ''],
				'supplier' => ['Поставщик', ''],
			];
		}
		// Лауазым ↔ жүйедегі рөл (company_staff_positions.id): Директор 2, Басқарушы 3, Маркетолог 7, Менеджер 4, Кассир 5, Раздача 8, Аспазшы 9, Курьер 6, Поставщик 10
		public static function pos_db($pos) { return ['director' => 2, 'admin' => 3, 'marketer' => 7, 'manager' => 4, 'cashier' => 5, 'dist' => 8, 'chef' => 9, 'sushi' => 9, 'pizza' => 9, 'prep' => 9, 'cook' => 9, 'tech' => 5, 'courier' => 6, 'supplier' => 10][$pos] ?? 6; }
		public static function db_pos($id) { return [2 => 'director', 3 => 'admin', 7 => 'marketer', 4 => 'manager', 5 => 'cashier', 8 => 'dist', 9 => 'cook', 6 => 'courier', 10 => 'supplier'][(int)$id] ?? 'courier'; }
		public static function pos_rk($pos) { $p = self::w_pos(); return isset($p[$pos]) ? $p[$pos][1] : ''; }
		public static function pos_name($pos) { $p = self::w_pos(); return isset($p[$pos]) ? $p[$pos][0] : ''; }
		// Ескі жазбаларда лауазым жоқ: ОПиУ жолынан
		public static function rk_pos($rk) { return ['st_kitchen' => 'cook', 'st_oper' => 'cashier', 'st_admin' => 'admin', 'st_agency' => 'marketer', 'st_tech' => 'tech', 'courier' => 'courier'][$rk] ?? ''; }

		// Тізімнен жұмысшыларды жаңарту: аты бар болса — лауазымы мен ставкасы жаңарады, жоқ болса — қосылады. $rows = [[name, pos, amount, fmt], ...]
		public static function tpl_upsert($cmp, $rows) {
			$cmp = intval($cmp); $now = date('Y-m-d H:i:s');
			$have = [];
			foreach (self::tpl_get($cmp, true) as $t) $have[mb_strtolower($t['name'])] = (int)$t['id'];
			$sort = count($have);
			foreach ($rows as $r) {
				$nm = self::clean_name($r[0]); if ($nm === '') continue;
				$n = mysqli_real_escape_string(db::$connect, $nm);
				$ps = preg_replace('/[^a-z_]/', '', $r[1]); if (!isset(self::w_pos()[$ps])) continue;
				$k = self::pos_rk($ps) ?: $ps; $a = intval($r[2]); $f = in_array(@$r[3], ['d', 'w', 'm'], true) ? $r[3] : 'd';
				if (isset($have[mb_strtolower($nm)])) db::query("update company_staff_pay_tpl set pos = '$ps', row_key = '$k', amount = '$a', fmt = '$f', arh = 0, zp = '".(self::pos_rk($ps) !== '' ? 1 : 0)."', upd_dt = '$now' where id = '".$have[mb_strtolower($nm)]."'");
				else { db::query("insert into company_staff_pay_tpl (company_id, name, pos, row_key, fmt, amount, zp, sort, upd_dt) values ('$cmp', '$n', '$ps', '$k', '$f', '$a', '".(self::pos_rk($ps) !== '' ? 1 : 0)."', '".($sort++)."', '$now')"); $have[mb_strtolower($nm)] = 1; }
			}
		}
		// «Жұмысшылар · N» саны — /team/ тізіміндегідей: жалақы тізімі (архивсіз) + оған байланбаған жүйе адамдары
		// Сменаны кім белгілейді (user 2026-12-20): Бастық (Создатель, Директор) — бәрін (true); Админ — оперлер, поварлар, курьерлер;
		// Шеф — поварлар; Раздача — курьерлер; қалғаны — ешкім ([]). Рөлі: Жұмысшылар тізіміндегі лауазымы, жоқ болса жүйедегі рөлі
		public static function shift_can($cmp, $uid, $sys) {
			$sys = (int)$sys; $cmp = intval($cmp); $uid = intval($uid);
			if ($sys == 1 || $sys == 2) return true;
			$t = $uid ? mysqli_fetch_assoc(db::query("select pos from company_staff_pay_tpl where company_id = '$cmp' and user_id = '$uid' and IFNULL(arh, 0) = 0 limit 1")) : null;
			$w = $t && $t['pos'] ? $t['pos'] : self::db_pos($sys);
			if ($w == 'director') return true;
			if ($w == 'admin' || $sys == 3) return ['manager', 'cashier', 'dist', 'chef', 'sushi', 'pizza', 'prep', 'cook', 'tech', 'courier'];
			if ($w == 'chef') return ['chef', 'sushi', 'pizza', 'prep', 'cook'];
			if ($w == 'dist' || $sys == 8) return ['courier'];
			return [];
		}
		public static function team_cnt($cmp) {
			$cmp = intval($cmp); $n = 0; $lnk = [];
			foreach (self::tpl_get($cmp) as $t) { $n++; if (!empty($t['user_id'])) $lnk[(int)$t['user_id']] = 1; }
			$q = db::query("select s.user_id from company_staff s inner join user u on u.id = s.user_id where s.company_id = '$cmp' and s.positions_id != 1 and IFNULL(s.archive, 0) = 0 group by s.user_id");
			while ($q && $r = mysqli_fetch_row($q)) if (!isset($lnk[(int)$r[0]])) $n++;
			return $n;
		}
		public static function tpl_get($cmp, $with_arh = false) {
			$out = []; $cmp = intval($cmp);
			$aw = (!$with_arh && sch::col('company_staff_pay_tpl', 'arh')) ? ' and arh = 0' : '';
			$q = db::query("select * from company_staff_pay_tpl where company_id = '$cmp'$aw order by sort asc, id asc");
			while ($q && $r = mysqli_fetch_assoc($q)) { if (empty($r['pos'])) $r['pos'] = self::rk_pos($r['row_key']); $out[] = $r; }
			return $out;
		}
		// Бір адамның бір кезеңдегі жазбасы (күндік — сол күн, апталық — апта, айлық — ай): бар болса ауыстырылады, 0 болса өшіріледі.
		// Сондықтан «Сақтау» қайта басылса, екі есе болмайды.
		// $keep0 = true (ЗП кестесі): 0 = «жұмыс істемеді» белгісі ретінде сақталады (ОПиУ-ға түспейді), теріс сан = жазбаны өшіру.
		public static function put($cmp, $has_b, $b, $name, $pos, $fmt, $from, $to, $amount, $uid, $keep0 = false) {
			$cmp = intval($cmp); $b = intval($b); $uid = intval($uid); $amount = intval($amount); $now = date('Y-m-d H:i:s');
			$k = self::pos_rk($pos); if ($k === '') return false;
			$n = mysqli_real_escape_string(db::$connect, $name);
			$old = mysqli_fetch_assoc(db::query("select * from company_staff_pay where company_id = '$cmp' and name = '$n' and fmt = '$fmt' and d_from = '$from' limit 1"));
			if ($old) {
				if ((int)$old['amount'] == $amount && $old['row_key'] == $k && (int)$old['branch_id'] == $b) return true;
				self::apply($cmp, $has_b, $old['branch_id'], $old['row_key'], $old['d_from'], $old['d_to'], $old['amount'], -1, $uid);
				db::query("delete from company_staff_pay where id = '".(int)$old['id']."'");
			}
			if ($amount < 0 || ($amount == 0 && !$keep0)) return true;
			db::query("insert into company_staff_pay (company_id, branch_id, row_key, pos, name, fmt, d_from, d_to, amount, upd_by, upd_dt, ins_dt)
				values ('$cmp', '$b', '$k', '".preg_replace('/[^a-z_]/', '', $pos)."', '$n', '$fmt', '$from', '$to', '$amount', '$uid', '$now', '$now')");
			if ($amount > 0) self::apply($cmp, $has_b, $b, $k, $from, $to, $amount, 1, $uid);
			return true;
		}

		// Күндік смена (2026-12-20, user: «күндік смен жазатын жер»): кім жұмыста болды — аты бойынша, курьерлер де.
		// Жалақы алатын күндік жұмысшыда смена = сол күнгі жалақы (ставкасы), сменада жоқ = 0 «жұмыс істемеді».
		public static function shift_table() {
			db::query("CREATE TABLE IF NOT EXISTS `company_staff_shift` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`day` date NOT NULL,
				`name` varchar(80) NOT NULL,
				`pos` varchar(20) DEFAULT NULL COMMENT 'zpay::w_pos кілті',
				`upd_by` int(11) DEFAULT NULL,
				`ins_dt` datetime DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `company_day_name` (`company_id`, `day`, `name`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Күндік смена: кім жұмыста болды'");
			// 2026-12-20 (user: «1 күнде 14 сағат смен болса неше сағат жасады соған қарай расчет»): NULL = толық смена
			if (!sch::col('company_staff_shift', 'hours')) @db::query("ALTER TABLE `company_staff_shift` ADD COLUMN `hours` decimal(4,1) DEFAULT NULL COMMENT 'жұмыс істеген сағат (NULL = толық смена)' AFTER `pos`");
			db::query("CREATE TABLE IF NOT EXISTS `company_staff_cfg` (
				`company_id` int(11) NOT NULL,
				`shift_h` decimal(4,1) NOT NULL DEFAULT 14.0 COMMENT 'бір смена неше сағат (ставка осыған)',
				`upd_dt` datetime DEFAULT NULL,
				PRIMARY KEY (`company_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Компанияның смена баптауы'");
		}
		// Бір смена ұзақтығы (сағат), әдепкі 14
		public static function shift_h($cmp) {
			$r = @mysqli_fetch_row(db::query("select shift_h from company_staff_cfg where company_id = '".intval($cmp)."' limit 1"));
			$h = $r ? (float)$r[0] : 0; return $h > 0 ? $h : 14.0;
		}
		// Сағат бойынша күндік сома: ставка × сағат / смена
		public static function by_hours($rate, $h, $sh) {
			if ($h === null || $sh <= 0) return (int)$rate;
			return (int)round($rate * min((float)$h, 24) / $sh);
		}
		// Смена топтары (user 2026-12-20): Поварлар бөлек, Курьерлер бөлек, Админ мен Опер бөлек; маркетинг — автомат
		public static function shift_groups() {
			// Статустар (user 2026-12-21): Админ | Оператор | Суши повар | Пицца повар | Заготовка | Тех персонал. Курьер жоқ (тек факт).
			// 4-элемент 1 = статусы белгісіз ескі поварлар тобы: адамы болса ғана шығады, жаңа адам оған қосылмайды
			return [
				'adm'   => ['Админ', 'fa-user-cog', ['director', 'admin', 'manager']],
				'oper'  => ['Оператор', 'fa-cash-register', ['cashier', 'dist']],
				'sushi' => ['Суши повар', 'fa-fish', ['sushi']],
				'pizza' => ['Пицца повар', 'fa-pizza-slice', ['pizza']],
				'prep'  => ['Заготовка', 'fa-blender', ['prep']],
				'tech'  => ['Тех персонал', 'fa-broom', ['tech']],
				'cook'  => ['Повар (статусы таңдалмаған)', 'fa-hat-chef', ['chef', 'cook'], 1],
			];
		}

		// Берілген жалақы (жинақ үшін): company_staff_payout
		public static function payout_table() {
			db::query("CREATE TABLE IF NOT EXISTS `company_staff_payout` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`name` varchar(80) NOT NULL COMMENT 'жұмысшының аты (company_staff_pay_tpl.name)',
				`day` date NOT NULL,
				`amount` bigint(20) NOT NULL DEFAULT 0,
				`upd_by` int(11) DEFAULT NULL,
				`ins_dt` datetime DEFAULT NULL,
				PRIMARY KEY (`id`),
				KEY `company_name` (`company_id`, `name`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жұмысшыларға берілген жалақы (жинақ: есептелді − берілді = қалдық)'");
		}

		// Бонус / штраф (user 2026-12-21): kind b = бонус (қосылады), f = штраф (ұсталады).
		// row_key — ОПиУ-да сол күні өзгерген жалақы жолы ('' = ОПиУ-ға тимеген, мысалы курьер)
		public static function adj_table() {
			db::query("CREATE TABLE IF NOT EXISTS `company_staff_adj` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`kind` char(1) NOT NULL DEFAULT 'f' COMMENT 'b бонус, f штраф',
				`name` varchar(80) NOT NULL COMMENT 'жұмысшының аты (company_staff_pay_tpl.name)',
				`day` date NOT NULL,
				`amount` bigint(20) NOT NULL DEFAULT 0,
				`reason` varchar(200) DEFAULT NULL COMMENT 'себебі',
				`row_key` varchar(40) NOT NULL DEFAULT '' COMMENT 'ОПиУ жолы, бос = тимеген',
				`upd_by` int(11) DEFAULT NULL,
				`ins_dt` datetime DEFAULT NULL,
				PRIMARY KEY (`id`),
				KEY `company_name` (`company_id`, `name`),
				KEY `company_day` (`company_id`, `day`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жұмысшылар бонусы мен штрафы (Қалдық = есептелді + бонус − штраф − берілді)'");
		}

		// Жинақ: [аты(кіші әріп) => ['acc' => осы айда есептелді, 'paid' => осы айда берілді, 'bal' => барлық уақыттағы қалдық]]
		public static function balances($cmp, $m_start, $m_end, $today) {
			$cmp = intval($cmp); $out = [];
			$z = function ($n) use (&$out) { $n = mb_strtolower($n); if (!isset($out[$n])) $out[$n] = ['acc' => 0, 'bonus' => 0, 'fine' => 0, 'paid' => 0, 'bal' => 0]; return $n; };
			$q = db::query("select name, d_from, d_to, amount from company_staff_pay where company_id = '$cmp' and name is not null and name != '' and d_from <= '$today'");
			while ($q && $r = mysqli_fetch_assoc($q)) {
				$n = $z($r['name']);
				foreach (self::split($r['d_from'], $r['d_to'], $r['amount']) as $d => $v) {
					if ($d <= $today) $out[$n]['bal'] += $v;
					if ($d >= $m_start && $d < $m_end) $out[$n]['acc'] += $v;
				}
			}
			$q = db::query("select name, day, amount from company_staff_payout where company_id = '$cmp' and day <= '$today'");
			while ($q && $r = mysqli_fetch_assoc($q)) {
				$n = $z($r['name']);
				$out[$n]['bal'] -= (int)$r['amount'];
				if ($r['day'] >= $m_start && $r['day'] < $m_end) $out[$n]['paid'] += (int)$r['amount'];
			}
			$q = db::query("select kind, name, day, amount from company_staff_adj where company_id = '$cmp' and day <= '$today'");
			while ($q && $r = mysqli_fetch_assoc($q)) {
				$n = $z($r['name']); $f = $r['kind'] == 'f'; $a = (int)$r['amount'];
				$out[$n]['bal'] += $f ? -$a : $a;
				if ($r['day'] >= $m_start && $r['day'] < $m_end) $out[$n][$f ? 'fine' : 'bonus'] += $a;
			}
			return $out;
		}

		// Атты тазалау: артық бос орын, тыныс белгілері шетінен
		public static function clean_name($n) {
			$n = preg_replace('/^[\s*•·\-–—:;,.]+|[\s*•·\-–—:;,.]+$/u', '', preg_replace('/\s+/u', ' ', strip_tags((string)$n))); // trim() көп байтты таңбаны бұзады
			return mb_substr($n, 0, 80);
		}

		// Лауазымды аттан не Командадағы лауазым атауынан болжау (маркетинг → marketer, т.б.); табылмаса ''
		public static function guess_role($n) {
			$n = mb_strtolower((string)$n);
			if (preg_match('/марке|таргет|smm|реклам|агентт/u', $n)) return 'marketer';
			if (preg_match('/уборщ|тазала|техн|тех перс|посуд|мойщ/u', $n)) return 'tech';
			if (preg_match('/шеф/u', $n)) return 'chef';
			if (preg_match('/суши|сушист|ролл/u', $n)) return 'sushi';
			if (preg_match('/пицц/u', $n)) return 'pizza';
			if (preg_match('/заготов|загатов/u', $n)) return 'prep';
			if (preg_match('/повар|повор|кухн|аспаз/u', $n)) return 'cook';
			if (preg_match('/директ/u', $n)) return 'director';
			if (preg_match('/админ|басқар|баскар|управ/u', $n)) return 'admin';
			if (preg_match('/менедж/u', $n)) return 'manager';
			if (preg_match('/опер|кассир/u', $n)) return 'cashier';
			if (preg_match('/раздач/u', $n)) return 'dist';
			if (preg_match('/курьер/u', $n)) return 'courier';
			if (preg_match('/постав/u', $n)) return 'supplier';
			return '';
		}

		// Компанияның таныс адамдары: [аты => лауазым (w_pos кілті)] — осы беттегі соңғы жазбалардан, сосын Командадағы қызметкерлерден (лауазым атауы бойынша)
		public static function people($cmp) {
			$cmp = intval($cmp); $p = [];
			foreach (self::tpl_get($cmp) as $t) $p[$t['name']] = $t['pos'];
			if (sch::col('company_staff_pay', 'name')) {
				$pc = sch::col('company_staff_pay', 'pos') ? 'pos' : "'' as pos";
				$q = db::query("select name, row_key, $pc from company_staff_pay where company_id = '$cmp' and name is not null and name != '' order by id desc limit 500");
				while ($q && $r = mysqli_fetch_assoc($q)) if (!isset($p[$r['name']])) $p[$r['name']] = $r['pos'] ?: self::rk_pos($r['row_key']);
			}
			$q = db::query("select u.name, u.surname, sp.name_kz as pos from company_staff s inner join user u on u.id = s.user_id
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

		// Бонус/штрафтың ОПиУ-дағы өзгерісі: бір күнге ± сома (жол 0-ден төмен түссе де өшірілмейді, кейін қайтару дәл болуы үшін)
		public static function pnl_add($cmp, $has_b, $k, $d, $v, $uid) {
			$cmp = intval($cmp); $v = intval($v); $uid = intval($uid); $now = date('Y-m-d H:i:s');
			$k = preg_replace('/[^a-z_]/', '', $k); if ($k === '' || !$v) return;
			$d = preg_replace('/[^0-9-]/', '', $d);
			db::query("insert into company_pnl (company_id, ".($has_b ? "branch_id, " : "")."`day`, `plan`, row_key, amount, upd_by, upd_dt)
				values ('$cmp', ".($has_b ? "'0', " : "")."'$d', 0, '$k', '$v', '$uid', '$now')
				on duplicate key update amount = amount + VALUES(amount), upd_by = VALUES(upd_by), upd_dt = VALUES(upd_dt)");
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
