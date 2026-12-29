<?
	// Қызметкерлер ЗП (2026-12-20): әр жазба company_staff_pay-де өз түрімен сақталады:
	//   d — Күндік (бір күн), w — Апталық (Дс–Жс, 7 күн), m — Айлық (айдың барлық күні).
	// Сома күндерге тең бөлініп (қалдығы соңғы күнге) company_pnl-ге қосылады — ОПиУ «Қызметкерлердің жалақысы» сол күндерде көрсетеді.
	// Өзгерткенде/өшіргенде ескі бөліктер company_pnl-ден дәл сол бөлумен алынады.
	class zpay {
		public static $fmts = ['h' => 'Сағаттық', 'd' => 'Күндік', 'w' => 'Апталық', 'm' => 'Айлық']; // h — ₸/сағат, жазбасы күндік болып түседі (team/tabel_lib.php)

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

		// ---------- Мамандар (лауазымдар) — шаблон (user 2026-12-21) ----------
		// Жүйе стандарт тізімді ұсынады (role_tpl), әр компания алғаш ашқанда өзіне көшіреді (company_staff_role),
		// сосын өз маманын қосады, атын өзгертеді, архивке жібереді. rk — ОПиУ жолы ('' = жалақы жазылмайды),
		// sys — жүйедегі рөл (company_staff_positions.id), shift — Сменада өз тобы болып шығады.
		public static $rk_types = ['st_admin' => 'Админ', 'st_oper' => 'Оператор', 'st_kitchen' => 'Повар (кухня)', 'st_tech' => 'Тех персонал', 'st_agency' => 'Маркетинг', '' => 'Жалақысыз / факт'];
		public static function role_tpl() {
			return [
				'admin'    => ['Админ', 'st_admin', 3, 1, 'fa-user-cog'],
				'cashier'  => ['Оператор', 'st_oper', 5, 1, 'fa-cash-register'],
				'sushi'    => ['Суши повар', 'st_kitchen', 9, 1, 'fa-fish'],
				'pizza'    => ['Пицца повар', 'st_kitchen', 9, 1, 'fa-pizza-slice'],
				'prep'     => ['Заготовка', 'st_kitchen', 9, 1, 'fa-blender'],
				'tech'     => ['Тех персонал', 'st_tech', 5, 1, 'fa-broom'],
				'director' => ['Директор', 'st_admin', 2, 0, 'fa-user-tie'],
				'marketer' => ['Маркетолог', 'st_agency', 7, 0, 'fa-bullhorn'],
				'courier'  => ['Курьер (факт)', '', 6, 0, 'fa-car'],
				'supplier' => ['Поставщик', '', 10, 0, 'fa-truck'],
			];
		}
		// Ескі лауазымдар: компанияда адамы болса ғана тізімге қосылады (кейін архивке жіберуге болады)
		public static function role_old() {
			return [
				'manager' => ['Менеджер', 'st_oper', 4, 1, 'fa-user-chart'],
				'dist'    => ['Раздача', 'st_oper', 8, 1, 'fa-concierge-bell'],
				'chef'    => ['Шеф-повар', 'st_kitchen', 9, 1, 'fa-hat-chef'],
				'cook'    => ['Повар', 'st_kitchen', 9, 1, 'fa-hat-chef'],
			];
		}
		public static function role_table() {
			db::query("CREATE TABLE IF NOT EXISTS `company_staff_role` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`k` varchar(20) NOT NULL COMMENT 'кілт: company_staff_pay_tpl.pos',
				`name` varchar(60) NOT NULL,
				`rk` varchar(20) NOT NULL DEFAULT '' COMMENT 'ОПиУ жолы, бос = жалақы жазылмайды',
				`sys` int(11) NOT NULL DEFAULT 6 COMMENT 'company_staff_positions.id',
				`shift` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = Сменада өз тобы',
				`icon` varchar(30) NOT NULL DEFAULT 'fa-user',
				`sort` int(11) NOT NULL DEFAULT 0,
				`arh` tinyint(1) NOT NULL DEFAULT 0,
				`upd_dt` datetime DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `cmp_k` (`company_id`, `k`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		}
		private static $roles_c = [];
		public static function cmp_cur() { global $company; return intval($company); }
		// [k => row] — архивтегілер де бар (ескі жазбалардың аты үшін); тізімге шығарғанда arh-ты сүзіңіз
		public static function roles($cmp = null, $fresh = false) {
			$cmp = intval($cmp === null ? self::cmp_cur() : $cmp);
			if (!$fresh && isset(self::$roles_c[$cmp])) return self::$roles_c[$cmp];
			$out = [];
			if ($cmp) {
				self::role_table();
				$q = db::query("select * from company_staff_role where company_id = '$cmp' order by arh asc, sort asc, id asc");
				while ($q && $r = mysqli_fetch_assoc($q)) $out[$r['k']] = $r;
				if (!$out) { self::role_seed($cmp); $q = db::query("select * from company_staff_role where company_id = '$cmp' order by arh asc, sort asc, id asc"); while ($q && $r = mysqli_fetch_assoc($q)) $out[$r['k']] = $r; }
			}
			if (!$out) { $i = 0; foreach (self::role_tpl() + self::role_old() as $k => $v) $out[$k] = ['id' => 0, 'k' => $k, 'name' => $v[0], 'rk' => $v[1], 'sys' => $v[2], 'shift' => $v[3], 'icon' => $v[4], 'sort' => $i++, 'arh' => isset(self::role_old()[$k]) ? 1 : 0]; }
			return self::$roles_c[$cmp] = $out;
		}
		// Шаблоннан көшіру: стандарт тізім + компанияда адамы бар ескі лауазымдар
		public static function role_seed($cmp) {
			$cmp = intval($cmp); $now = date('Y-m-d H:i:s'); $used = [];
			if (sch::tb('company_staff_pay_tpl')) { $q = db::query("select distinct pos from company_staff_pay_tpl where company_id = '$cmp' and pos is not null"); while ($q && $r = mysqli_fetch_row($q)) $used[$r[0]] = 1; }
			$i = 0; $rows = self::role_tpl();
			foreach (self::role_old() as $k => $v) if (isset($used[$k])) $rows[$k] = $v;
			foreach ($rows as $k => $v)
				db::query("insert ignore into company_staff_role (company_id, k, name, rk, sys, shift, icon, sort, upd_dt) values ('$cmp', '$k', '".mysqli_real_escape_string(db::$connect, $v[0])."', '{$v[1]}', '{$v[2]}', '{$v[3]}', '{$v[4]}', '".($i++)."', '$now')");
		}

		// Жүйеге Менеджер не Раздача болып кіретін адам бар, ал тізімде ондай маман жоқ болса — қосылады
		// (user 2026-12-22: рөл бөлек таңдалмайды, сондықтан лауазымдар тізімінде болуы керек). Сменаға шықпайды.
		public static function role_fill($cmp) {
			$cmp = intval($cmp); if (!$cmp) return; $rs = self::roles($cmp); $old = self::role_old(); $now = date('Y-m-d H:i:s'); $add = 0;
			$q = db::query("select distinct positions_id from company_staff where company_id = '$cmp' and positions_id in (4, 8) and IFNULL(archive, 0) = 0");
			while ($q && $r = mysqli_fetch_row($q)) {
				$k = (int)$r[0] == 4 ? 'manager' : 'dist'; if (isset($rs[$k])) continue;
				foreach ($rs as $x) if ((int)$x['sys'] == (int)$r[0] && !(int)$x['arh']) continue 2;
				$v = $old[$k]; $add = 1;
				db::query("insert ignore into company_staff_role (company_id, k, name, rk, sys, shift, icon, sort, upd_dt) values ('$cmp', '$k', '{$v[0]}', '{$v[1]}', '{$v[2]}', 0, '{$v[4]}', '".count($rs)."', '$now')");
			}
			if ($add) self::roles($cmp, true);
		}

		// Жүйедегі рөл → қай сайтқа кіреді (user 2026-12-21: «кім жүйеге кіретінін атауымен, сілтемесімен»)
		public static $sys_names = [2 => 'Директор', 3 => 'Басқарушы', 4 => 'Менеджер', 7 => 'Маркетолог', 5 => 'Кассир', 8 => 'Раздача', 9 => 'Аспазшы', 6 => 'Курьер', 10 => 'Поставщик'];
		public static function sys_site($sys) {
			$live = preg_match('~gprog\.kz$~i', (string)@$_SERVER['HTTP_HOST']);
			$m = [5 => ['Касса', 'pos'], 6 => ['Курьер', 'dlv'], 8 => ['Раздача', 'dst'], 9 => ['Кухня', 'ktc']];
			$x = $m[(int)$sys] ?? ['Админ', 'adm'];
			$host = $live ? ['adm' => 'admb', 'pos' => 'posb', 'dlv' => 'dlvb', 'dst' => 'dstb', 'ktc' => 'ktcb'][$x[1]].'.gprog.kz' : $x[1].'.berik.c';
			return ['n' => $x[0], 'host' => $host, 'url' => ($live ? 'https://' : 'http://').$host.'/'];
		}

		// Жұмысшы лауазымдары → [k => [аты, ОПиУ жолы]] (компанияның мамандар тізімінен, архивтегілер де бар)
		public static function w_pos($cmp = null) { $o = []; foreach (self::roles($cmp) as $k => $r) $o[$k] = [$r['name'], $r['rk']]; return $o; }
		// таңдауға: тек архивте жоқтары
		public static function w_pos_on($cmp = null) { $o = []; foreach (self::roles($cmp) as $k => $r) if (!(int)$r['arh']) $o[$k] = [$r['name'], $r['rk']]; return $o; }
		public static function pos_icon($pos) { $r = self::roles()[$pos] ?? null; return $r ? $r['icon'] : 'fa-user'; }
		// Лауазым ↔ жүйедегі рөл (company_staff_positions.id)
		public static function pos_db($pos) { $r = self::roles()[$pos] ?? null; return $r ? (int)$r['sys'] : 6; }
		public static function db_pos($id) {
			$k = [2 => 'director', 3 => 'admin', 7 => 'marketer', 4 => 'manager', 5 => 'cashier', 8 => 'dist', 9 => 'cook', 6 => 'courier', 10 => 'supplier'][(int)$id] ?? 'courier';
			$rs = self::roles(); if (isset($rs[$k]) && !(int)$rs[$k]['arh']) return $k;
			foreach ($rs as $rk => $r) if ((int)$r['sys'] == (int)$id && !(int)$r['arh']) return $rk;
			return $k;
		}
		public static function pos_rk($pos) { $p = self::roles(); return isset($p[$pos]) ? (string)$p[$pos]['rk'] : ''; }
		public static function pos_name($pos) { $p = self::roles(); return isset($p[$pos]) ? $p[$pos]['name'] : ''; }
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
				$k = self::pos_rk($ps) ?: $ps; $a = intval($r[2]); $f = in_array(@$r[3], ['h', 'd', 'w', 'm'], true) ? $r[3] : 'd';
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
			$rs = self::roles($cmp); $ws = isset($rs[$w]) ? (int)$rs[$w]['sys'] : 0;
			if ($w == 'director' || $ws == 2) return true;
			// мамандар тізімінен: Админ — оператор, повар, тех түрлері + курьер; Шеф — повар түрлері; Раздача — курьер
			$of = function ($types) use ($rs) { $o = []; foreach ($rs as $k => $r) if (in_array($r['rk'], $types, true) && (int)$r['sys'] != 3 && (int)$r['sys'] != 2) $o[] = $k; return $o; };
			if ($w == 'admin' || $ws == 3 || $sys == 3) return array_merge($of(['st_oper', 'st_kitchen', 'st_tech']), ['courier']);
			// Шеф-повар: лауазымы «Шеф-повар» не Жұмысшылардағы «Шеф-повар» белгісі (company_staff.chef, 2026-12-23), лауазымы Суши/Пицца болса да
			$chef = $w == 'chef';
			if (!$chef && $sys == 9 && $uid && sch::col('company_staff', 'chef')) $chef = (bool)mysqli_fetch_row(db::query("select 1 from company_staff where company_id = '$cmp' and user_id = '$uid' and positions_id = 9 and chef = 1 and IFNULL(archive, 0) = 0 limit 1"));
			if ($chef) return $of(['st_kitchen']);
			if ($w == 'dist' || $ws == 8 || $sys == 8) return ['courier'];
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
		// Сменаға қосу / алу; күндік жалақылыға сол күнгі сомасы да жазылады (Смена беті мен программадағы «Келдім» ортақ қолданады)
		public static function shift_set($cmp, $has_b, $nm, $ps, $d, $on, $user_id) {
			$cmp = intval($cmp); $on = (bool)$on; $n = mysqli_real_escape_string(db::$connect, $nm);
			if ($on) db::query("insert ignore into company_staff_shift (company_id, day, name, pos, upd_by, ins_dt) values ('$cmp', '$d', '$n', '$ps', '".(int)$user_id."', '".date('Y-m-d H:i:s')."')");
			else db::query("delete from company_staff_shift where company_id = '$cmp' and day = '$d' and name = '$n'");
			$t = mysqli_fetch_assoc(db::query("select * from company_staff_pay_tpl where company_id = '$cmp' and name = '$n' and arh = 0 limit 1"));
			if ($on && $t && @$t['fmt'] == 'h') { // сағаттық: келу-кетуі болса — сағаты бойынша («Кеттім» дегенде), болмаса толық смена
				if (!(int)$t['zp'] || self::pos_rk($ps) === '') return;
				$u = (int)@$t['user_id'];
				if ($u && sch::tb('company_staff_att') && mysqli_num_rows(db::query("select id from company_staff_att where company_id = '$cmp' and user_id = '$u' and day = '$d' limit 1"))) {
					require_once __DIR__.'/att_lib.php'; require_once __DIR__.'/tabel_lib.php';
					tabel::hourly($cmp, $u, $d, $user_id);
				} else {
					$ex = mysqli_fetch_assoc(db::query("select amount from company_staff_pay where company_id = '$cmp' and name = '$n' and fmt = 'd' and d_from = '$d' limit 1"));
					if ((!$ex || (int)$ex['amount'] <= 0) && (int)$t['amount'] > 0) self::put($cmp, $has_b, 0, $nm, $ps, 'd', $d, $d, (int)round((int)$t['amount'] * self::shift_h($cmp)), (int)$user_id, true);
				}
				return;
			}
			if (self::pos_rk($ps) !== '' && (!$t || (in_array(@$t['fmt'] ?: 'd', ['d', 'h'], true) && (int)$t['zp']))) {
				$ex = mysqli_fetch_assoc(db::query("select amount from company_staff_pay where company_id = '$cmp' and name = '$n' and fmt = 'd' and d_from = '$d' limit 1"));
				if ($on && (!$ex || (int)$ex['amount'] <= 0)) {
					$a = $t ? (int)$t['amount'] : 0;
					if ($a <= 0) $a = (int)@mysqli_fetch_assoc(db::query("select amount from company_staff_pay where company_id = '$cmp' and name = '$n' and fmt = 'd' and amount > 0 and d_from < '$d' order by d_from desc limit 1"))['amount'];
					if ($a > 0) self::put($cmp, $has_b, 0, $nm, $ps, 'd', $d, $d, $a, (int)$user_id, true);
					elseif ($ex) self::put($cmp, $has_b, 0, $nm, $ps, 'd', $d, $d, -1, (int)$user_id, true);
				} elseif (!$on) self::put($cmp, $has_b, 0, $nm, $ps, 'd', $d, $d, 0, (int)$user_id, true);
			}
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
		// Смена топтары (user 2026-12-21): мамандар тізіміндегі «Сменада» белгісі бар әр маман — өз тобы, тізімдегі ретпен
		public static function shift_groups($cmp = null) {
			$o = [];
			foreach (self::roles($cmp) as $k => $r) if ((int)$r['shift'] && !(int)$r['arh']) $o[$k] = [$r['name'], $r['icon'], [$k]];
			return $o;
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
			// Аванс (user 2026-12-23, Күндік есептен жазылады): ол да берілген ақша, сондықтан қалдықтан өзі шегеріледі. SQL: team/zp_payout_adv.sql
			if (!sch::col('company_staff_payout', 'adv')) try { @db::query("ALTER TABLE `company_staff_payout` ADD COLUMN `adv` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 — аванс (Күндік есептен)' AFTER `amount`"); } catch (Throwable $e) { error_log('payout adv: '.$e->getMessage()); } // қосылмаса да беттер ашылады, тек жұмысшы авансы сақталмайды
		}

		// Жалақыдан берілгені ($adv — аванс) мен бонус, штрафты жазу және өшіру: Жалақы беті, «+ Қосу» және программа ортақ
		public static function payout_add($cmp, $nm, $d, $a, $adv, $uid) {
			$cmp = intval($cmp); $c = $adv && sch::col('company_staff_payout', 'adv');
			$ok = (bool)db::query("insert into company_staff_payout (company_id, name, day, amount, upd_by, ins_dt".($c ? ', adv' : '').") values ('$cmp', '".mysqli_real_escape_string(db::$connect, $nm)."', '$d', '".intval($a)."', '".intval($uid)."', '".date('Y-m-d H:i:s')."'".($c ? ', 1' : '').")");
			if ($ok) { require_once __DIR__.'/../config/push.php'; push::pay($cmp, $adv ? 'a' : 'p', $nm, $a); }
			return $ok;
		}
		public static function payout_del($cmp, $id) { db::query("delete from company_staff_payout where id = '".intval($id)."' and company_id = '".intval($cmp)."'"); }
		public static function adj_add($cmp, $has_b, $kind, $nm, $d, $a, $why, $uid) {
			$cmp = intval($cmp); $a = intval($a); $kind = $kind == 'b' ? 'b' : 'f'; $n = mysqli_real_escape_string(db::$connect, $nm);
			// ОПиУ жолы жұмысшының лауазымынан, болмаса соңғы жалақы жазбасынан
			$t = mysqli_fetch_assoc(db::query("select pos from company_staff_pay_tpl where company_id = '$cmp' and name = '$n' order by arh asc, id desc limit 1"));
			$rk = $t ? self::pos_rk($t['pos']) : '';
			if ($rk === '') { $l = mysqli_fetch_assoc(db::query("select row_key from company_staff_pay where company_id = '$cmp' and name = '$n' order by d_from desc limit 1")); $rk = $l ? (string)$l['row_key'] : ''; }
			$rk = preg_replace('/[^a-z_]/', '', $rk);
			$ok = db::query("insert into company_staff_adj (company_id, kind, name, day, amount, reason, row_key, upd_by, ins_dt) values ('$cmp', '$kind', '$n', '$d', '$a', '".mysqli_real_escape_string(db::$connect, $why)."', '$rk', '".intval($uid)."', '".date('Y-m-d H:i:s')."')");
			if ($ok) self::pnl_add($cmp, $has_b, $rk, $d, $kind == 'b' ? $a : -$a, $uid); // ОПиУ: бонус қосылады, штраф азайтады
			if ($ok) { require_once __DIR__.'/../config/push.php'; push::pay($cmp, $kind, $nm, $a, $why); }
			return (bool)$ok;
		}
		public static function adj_del($cmp, $has_b, $id, $uid) {
			$f = mysqli_fetch_assoc(db::query("select * from company_staff_adj where id = '".intval($id)."' and company_id = '".intval($cmp)."'")); if (!$f) return;
			db::query("delete from company_staff_adj where id = '".(int)$f['id']."'");
			if (mysqli_affected_rows(db::$connect) > 0) self::pnl_add($cmp, $has_b, $f['row_key'], $f['day'], $f['kind'] == 'b' ? -(int)$f['amount'] : (int)$f['amount'], $uid);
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

		// Курьерлердің ақысы, факт: сақталған күндік есеп (courier_day_report), болмаса тапсырыстардан, ОПиУ-дағы формула.
		// $uid = 0 — бәрі. Қайтарады: [uid => [күн => [сома, тапсырыс саны]]], $end кірмейді
		public static function courier_fact($cmp, $dp, $uid, $from, $end) {
			$cmp = intval($cmp); $uid = intval($uid); $dp = intval($dp); $o = []; $bd = 'DATE(DATE_SUB(ins_dt, INTERVAL 6 HOUR))';
			$q = db::query("select `сourier_id` as uid, $bd as dd, count(*) as n, sum(pay_delivery) as pd from retail_orders where company_id = '$cmp' and number is not null and ".($uid ? "`сourier_id` = '$uid'" : "`сourier_id` > 0")."
				and order_status in (1, 8, 2, 11, 3, 4) and ins_dt >= '$from 06:00:00' and ins_dt < '$end 06:00:00' group by uid, dd");
			while ($q && $r = mysqli_fetch_assoc($q)) $o[(int)$r['uid']][$r['dd']] = [(int)$r['pd'] + (int)$r['n'] * $dp, (int)$r['n']];
			if (sch::tb('courier_day_report')) {
				$q = db::query("select courier_id, `day`, salary, orders from courier_day_report where company_id = '$cmp'".($uid ? " and courier_id = '$uid'" : '')." and `day` >= '$from' and `day` < '$end'");
				while ($q && $r = mysqli_fetch_assoc($q)) $o[(int)$r['courier_id']][$r['day']] = [(int)$r['salary'], (int)$r['orders']];
			}
			return $o;
		}

		// Күннің сменасы (user 2026-12-22): [аты(кіші әріп) => [күн => [смена сомасы, беретіні]]]
		// беретіні = сол күнгі смена + бонус − штраф − сол күні берілгені (теріс болса 0). Тек сменасы жазылған күндер.
		public static function day_due($cmp, $from, $to) {
			$cmp = intval($cmp); $acc = []; $dif = []; $out = [];
			$q = db::query("select name, d_from, amount from company_staff_pay where company_id = '$cmp' and fmt = 'd' and name is not null and name != '' and d_from >= '$from' and d_from <= '$to'");
			while ($q && $r = mysqli_fetch_assoc($q)) { $n = mb_strtolower($r['name']); $acc[$n][$r['d_from']] = ($acc[$n][$r['d_from']] ?? 0) + (int)$r['amount']; }
			$q = db::query("select name, day, -amount as a from company_staff_payout where company_id = '$cmp' and day >= '$from' and day <= '$to'
				union all select name, day, if(kind = 'f', -amount, amount) as a from company_staff_adj where company_id = '$cmp' and day >= '$from' and day <= '$to'");
			while ($q && $r = mysqli_fetch_assoc($q)) { $n = mb_strtolower($r['name']); $dif[$n][$r['day']] = ($dif[$n][$r['day']] ?? 0) + (int)$r['a']; }
			foreach ($acc as $n => $ds) foreach ($ds as $d => $v) if ($v > 0) $out[$n][$d] = [$v, max(0, $v + ($dif[$n][$d] ?? 0))];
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
