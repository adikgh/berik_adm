<?php
	// Табель-календарь мен сағаттық жалақы (user 2026-12-23: «календарь мен демалыс кестесі», «сағаттық ставка»).
	// Күннің күйі сақталмайды, әр жолы келу-кетуден (company_staff_att) және демалыс кестесінен есептеледі.
	//   company_staff_dayoff, kind = rule — кесте: v = 'w:<маска>' (апта күндері, 1 = Дс … 64 = Жс) | 'c:<жұмыс>/<демалыс>:<алғашқы жұмыс күні>' | '' (кесте жоқ).
	//     day — қай күннен бастап күшінде. Алғашқы кесте бұрынғы күндерге де жүреді, кейінгісі тек бүгіннен: өткен күндер қайта боялмайды.
	//   kind = day — бір күннің ерекшелігі: off демалыс, work жұмыс күні, vac демалысқа шыққан (отпуск), sick ауырған, leave сұранған.
	// Сағаттық (company_staff_pay_tpl.fmt = h): «Кеттім» дегенде не уақыты түзетілгенде сол күнгі сома өзі жазылады, әрі қарай күндік жазба сияқты.
	// Программа: api/tabel.php, админ: team/att_get.php. SQL: team/tabel.sql (өзі де құрылады). att_lib.php мен lib.php алдын ала қосылуы керек.
	class tabel {
		const DAY = ['off', 'work', 'vac', 'sick', 'leave'];
		const NIGHT = [22, 6]; // түнгі уақыт, ҚР Еңбек кодексі

		public static function tables() {
			static $ok = false; if ($ok) return; $ok = true;
			db::query("CREATE TABLE IF NOT EXISTS `company_staff_dayoff` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`user_id` int(11) NOT NULL,
				`kind` varchar(4) NOT NULL COMMENT 'rule кесте, day бір күн',
				`day` date NOT NULL COMMENT 'rule: осы күннен бастап',
				`v` varchar(24) NOT NULL DEFAULT '',
				`upd_by` int(11) DEFAULT NULL,
				`upd_dt` datetime DEFAULT NULL,
				PRIMARY KEY (`id`), UNIQUE KEY `once` (`company_id`, `user_id`, `kind`, `day`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Демалыс кестесі мен отпуск, ауырған, сұранған күндер'");
			db::query("CREATE TABLE IF NOT EXISTS `company_staff_req` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`user_id` int(11) NOT NULL,
				`kind` varchar(5) NOT NULL COMMENT 'off, vac, sick, leave, fix (белгілеуді ұмытқан), other',
				`day` date NOT NULL,
				`till` date NOT NULL,
				`t_in` varchar(5) NOT NULL DEFAULT '',
				`t_out` varchar(5) NOT NULL DEFAULT '',
				`note` varchar(500) NOT NULL DEFAULT '',
				`st` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0 күтіп тұр, 1 рұқсат, 2 бас тартылды',
				`by_id` int(11) DEFAULT NULL,
				`by_dt` datetime DEFAULT NULL,
				`by_note` varchar(300) NOT NULL DEFAULT '',
				`ins_dt` datetime NOT NULL,
				PRIMARY KEY (`id`), KEY `cmp` (`company_id`, `st`), KEY `usr` (`user_id`, `ins_dt`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жұмысшының өтініші: демалыс, отпуск, ауырды, сұрану'");
			if (!sch::tb('company_staff_cfg')) return;
			foreach (self::cfg_sql() as $c => $s) if (!sch::col('company_staff_cfg', $c)) @db::query("ALTER TABLE `company_staff_cfg` ADD COLUMN `$c` $s");
		}
		private static function cfg_sql() {
			return [
				'h_ot' => "decimal(4,1) NOT NULL DEFAULT 0 COMMENT 'күніне осынша сағаттан асса ×1.5, 0 = өшік'",
				'h_night' => "tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = түнгі 22:00–06:00 сағат ×1.5'",
				'h_away' => "tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = сыртта болған уақыт шегеріледі'",
				'h_early' => "tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = смена басталғанға дейінгі уақыт саналмайды'",
			];
		}
		public static function cfg($cmp) {
			$r = mysqli_fetch_assoc(db::query("select * from company_staff_cfg where company_id = '".(int)$cmp."'")) ?: [];
			return ['h_ot' => (float)@$r['h_ot'], 'h_night' => (int)@$r['h_night'], 'h_away' => (int)@$r['h_away'], 'h_early' => (int)@$r['h_early']];
		}

		// ---------- демалыс кестесі ----------
		private static function rule_ok($v) {
			if ($v === '') return true;
			if (preg_match('/^w:(\d{1,3})$/', $v, $m)) return (int)$m[1] > 0 && (int)$m[1] < 127;
			return preg_match('~^c:([1-9]|1\d|2\d)/([1-9]|1\d|2\d):(20\d{2}-\d{2}-\d{2})$~', $v, $m) && date('Y-m-d', strtotime($m[3])) === $m[3];
		}
		// Кесте бойынша демалыс па
		public static function rule_off($v, $d) {
			if (strncmp($v, 'w:', 2) === 0) return (bool)((int)substr($v, 2) & (1 << ((int)date('N', strtotime($d)) - 1)));
			if (preg_match('~^c:(\d+)/(\d+):(.+)$~', $v, $m)) {
				$n = (int)$m[1] + (int)$m[2]; $i = (int)round((strtotime("$d 12:00") - strtotime("$m[3] 12:00")) / 86400);
				return (($i % $n) + $n) % $n >= (int)$m[1];
			}
			return false;
		}
		// Адамдардың кестесі мен ерекше күндері: [uid => ['rule' => [күн => v] (өсу ретімен), 'day' => [күн => v]]]
		private static function plan($cmp, $uids, $from, $to) {
			$o = []; foreach ($uids as $u) $o[(int)$u] = ['rule' => [], 'day' => []];
			if (!$o) return $o;
			$q = db::query("select user_id, kind, day, v from company_staff_dayoff where company_id = '".(int)$cmp."' and user_id in (".implode(',', array_keys($o)).")
				and day <= '$to' and (kind = 'rule' or day >= '$from') order by day");
			while ($q && $r = mysqli_fetch_assoc($q)) $o[(int)$r['user_id']][$r['kind'] == 'rule' ? 'rule' : 'day'][$r['day']] = $r['v'];
			return $o;
		}
		private static function rule_at($p, $d) { $v = ''; foreach ($p['rule'] as $f => $x) if ($f <= $d) $v = $x; return $v; }
		// '' жұмыс күні, не off, vac, sick, leave
		private static function off_at($p, $d) {
			if (isset($p['day'][$d])) return $p['day'][$d] == 'work' ? '' : $p['day'][$d];
			return self::rule_off(self::rule_at($p, $d), $d) ? 'off' : '';
		}
		// Күнді қою: $v = '' — кестедегі қалпына қайтару
		public static function set_day($cmp, $by, $uid, $d, $v) {
			$cmp = (int)$cmp; $uid = (int)$uid;
			if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) || date('Y-m-d', strtotime($d)) !== $d) return 'Күнін тексеріңіз';
			if ($d > date('Y-m-d', strtotime('+1 year'))) return 'Бір жылдан әрі қоюға болмайды';
			if ($v === '') { db::query("delete from company_staff_dayoff where company_id = '$cmp' and user_id = '$uid' and kind = 'day' and day = '$d'"); return ''; }
			if (!in_array($v, self::DAY, true)) return 'Күннің түрі қате';
			return self::put($cmp, $by, $uid, 'day', $d, $v);
		}
		// Бірнеше күнге бірден (отпуск): екі шеті де кіреді
		public static function set_days($cmp, $by, $uid, $d, $till, $v) {
			if ($till === '' || $till === $d) return self::set_day($cmp, $by, $uid, $d, $v);
			if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $till) || date('Y-m-d', strtotime($till)) !== $till || $till < $d) return 'Күнін тексеріңіз';
			if ((strtotime($till) - strtotime($d)) / 86400 > 62) return 'Бір жолы 62 күннен артық қоюға болмайды';
			for ($x = $d; $x <= $till; $x = date('Y-m-d', strtotime("$x +1 day"))) if (($e = self::set_day($cmp, $by, $uid, $x, $v)) !== '') return $e;
			return '';
		}
		public static function set_rule($cmp, $by, $uid, $v) {
			$cmp = (int)$cmp; $uid = (int)$uid;
			if (!self::rule_ok($v)) return 'Кестені тексеріңіз';
			$has = mysqli_num_rows(db::query("select id from company_staff_dayoff where company_id = '$cmp' and user_id = '$uid' and kind = 'rule' limit 1"));
			return self::put($cmp, $by, $uid, 'rule', $has ? att::bday() : '2000-01-01', $v);
		}
		private static function put($cmp, $by, $uid, $kind, $d, $v) {
			$ok = db::query("insert into company_staff_dayoff (company_id, user_id, kind, day, v, upd_by, upd_dt) values ('$cmp', '$uid', '$kind', '$d', '$v', '".(int)$by."', '".date('Y-m-d H:i:s')."')
				on duplicate key update v = values(v), upd_by = values(upd_by), upd_dt = values(upd_dt)");
			return $ok ? '' : 'Сақталмады';
		}

		// ---------- айдың календары ----------
		// $people = [uid => ['name' => , 'pos' => ]]. Қайтарады: [uid => ['days' => [...], 'sum' => [...], 'rule' => бүгінгі кесте]]
		// Күннің күйі (st): ok уақытылы, late кешікті, shift сменада белгіленген (программада белгісі жоқ), miss келмеді, off / vac / sick / leave,
		// now бүгін әлі келмеді, next алда, '' белгілеу басталғанға дейін
		public static function month($cmp, $people, $m) { return self::range($cmp, $people, "$m-01", date('Y-m-t', strtotime("$m-01"))); }
		public static function range($cmp, $people, $from, $to) {
			$cmp = (int)$cmp; $today = att::bday(); $o = [];
			if (!$people) return $o;
			$in = implode(',', array_map('intval', array_keys($people)));
			$plan = self::plan($cmp, array_keys($people), $from, max($to, $today)); $rows = []; $ids = []; $first = []; $man = [];
			$q = db::query("select * from company_staff_att where company_id = '$cmp' and user_id in ($in) and day >= '$from' and day <= '$to' order by in_dt");
			while ($q && $r = mysqli_fetch_assoc($q)) { $rows[(int)$r['user_id']][$r['day']][] = $r; $ids[] = (int)$r['id']; }
			$evs = att::evs($ids);
			$q = db::query("select user_id, min(day) d from company_staff_att where company_id = '$cmp' and user_id in ($in) group by user_id");
			while ($q && $r = mysqli_fetch_assoc($q)) $first[(int)$r['user_id']] = $r['d'];
			$q = db::query("select name, day from company_staff_shift where company_id = '$cmp' and day >= '$from' and day <= '$to'");
			while ($q && $r = mysqli_fetch_assoc($q)) $man[mb_strtolower($r['name'])][$r['day']] = 1;
			foreach ($people as $uid => $p) {
				$s = ['work' => 0, 'late' => 0, 'miss' => 0, 'off' => 0, 'vac' => 0, 'sick' => 0, 'leave' => 0, 'min' => 0, 'late_min' => 0, 'plan' => 0, 'extra' => 0, 'noout' => 0]; $days = [];
				for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime("$d +1 day"))) {
					$off = self::off_at($plan[$uid], $d); $l = $rows[$uid][$d] ?? [];
					$x = ['d' => $d, 'st' => '', 'set' => $plan[$uid]['day'][$d] ?? '', 'late' => 0, 'min' => 0, 'l' => []];
					if ($l) {
						if ($off === '') $x['late'] = att::late($cmp, $l[0]); else $x['extra'] = $off; // демалысында шықса, кешігу саналмайды
						foreach ($l as $r) {
							$w = att::away($r, $evs[(int)$r['id']] ?? []); $ms = att::miss($r);
							$x['min'] += att::mins($r); if ($ms) $s['noout']++;
							$x['l'][] = ['id' => (int)$r['id'], 'in' => strtotime($r['in_dt']), 'out' => $r['out_dt'] ? strtotime($r['out_dt']) : 0, 'miss' => $ms, 'away' => $w['min'], 'away_n' => $w['n'], 'fix' => (bool)$r['fix_by'],
								'outs' => array_map(function ($y) { return ['from' => $y['from'], 'to' => $y['to']]; }, $w['outs'])];
						}
						$x['st'] = $x['late'] ? 'late' : 'ok';
						$s['work']++; $s['min'] += $x['min']; $s['late_min'] += $x['late']; if ($x['late']) $s['late']++; if ($off !== '') $s['extra']++;
					} elseif (isset($man[mb_strtolower($p['name'])][$d])) { $x['st'] = 'shift'; $s['work']++; if ($off !== '') $s['extra']++; }
					elseif ($off !== '') { $x['st'] = $off; $s[$off]++; }
					elseif ($d > $today) $x['st'] = 'next';
					elseif ($d == $today) $x['st'] = 'now';
					elseif (isset($first[$uid]) && $d >= $first[$uid]) { $x['st'] = 'miss'; $s['miss']++; }
					if ($off === '') $s['plan']++;
					$days[] = $x;
				}
				$o[$uid] = ['days' => $days, 'sum' => $s, 'rule' => self::rule_at($plan[$uid], $today)];
			}
			return $o;
		}

		// ---------- компания денсаулығы (user 2026-12-23, Propolis-тегідей) ----------
		// Уақытында келген күн = 1, кешіккен = 0.5, келмеген = 0; демалыс, отпуск, ауырған, сұранған күндер және бүгін әлі келмегендер саналмайды.
		public static function health($cmp, $people, $gm, $d) {
			$today = att::bday(); list($from, $to) = zpay::range($gm, $d); $cut = min($to, $today); $cur = $to >= $today;
			$days = (int)round((strtotime($cut) - strtotime($from)) / 86400);
			$pf = $gm == 'm' ? date('Y-m-01', strtotime("$from -1 day")) : date('Y-m-d', strtotime($gm == 'w' ? "$from -7 day" : "$from -1 day"));
			// ағымдағы кезең біткен жоқ: алдыңғысының да сонша күні алынады
			$pt = $cur ? min(date('Y-m-d', strtotime("$pf +$days day")), date('Y-m-d', strtotime("$from -1 day"))) : date('Y-m-d', strtotime("$from -1 day"));
			$sum = function ($r) {
				$s = ['ok' => 0, 'late' => 0, 'miss' => 0, 'late_min' => 0]; $dd = []; $pp = [];
				foreach ($r as $uid => $p) foreach ($p['days'] as $x) {
					$k = ['ok' => 'ok', 'shift' => 'ok', 'late' => 'late', 'miss' => 'miss'][$x['st']] ?? ''; if ($k === '') continue;
					$s[$k]++; $s['late_min'] += $x['late'];
					if (!isset($dd[$x['d']])) $dd[$x['d']] = ['ok' => 0, 'late' => 0, 'miss' => 0]; $dd[$x['d']][$k]++;
					if (!isset($pp[$uid])) $pp[$uid] = ['ok' => 0, 'late' => 0, 'miss' => 0, 'late_min' => 0]; $pp[$uid][$k]++; $pp[$uid]['late_min'] += $x['late'];
				}
				return [$s, $dd, $pp];
			};
			list($s, $dd, $pp) = $sum(self::range($cmp, $people, $from, $cut)); list($ps) = $sum(self::range($cmp, $people, $pf, $pt));
			$dl = []; for ($x = $from; $x <= $cut; $x = date('Y-m-d', strtotime("$x +1 day"))) $dl[] = ['d' => $x, 'p' => self::score($dd[$x] ?? [])] + ($dd[$x] ?? ['ok' => 0, 'late' => 0, 'miss' => 0]);
			// ТОП: пайызы, сосын уақытында келген күні көбі, аз кешіккені алда
			$pl = []; $by = [];
			foreach ($pp as $uid => $x) {
				$ps_ = $people[$uid]['pos']; $pl[] = ['id' => $uid, 'name' => $people[$uid]['name'], 'pos' => $ps_, 'p' => self::score($x)] + $x;
				if (!isset($by[$ps_])) $by[$ps_] = ['pos' => $ps_, 'people' => 0, 'ok' => 0, 'late' => 0, 'miss' => 0, 'late_min' => 0]; $by[$ps_]['people']++;
				foreach (['ok', 'late', 'miss', 'late_min'] as $k) $by[$ps_][$k] += $x[$k];
			}
			usort($pl, function ($a, $b) { return [$b['p'], $b['ok'], $a['late_min'], $a['name']] <=> [$a['p'], $a['ok'], $b['late_min'], $b['name']]; });
			foreach ($by as $k => $x) $by[$k]['p'] = self::score($x);
			usort($by, function ($a, $b) { return [$b['p'], $b['ok']] <=> [$a['p'], $a['ok']]; });
			$rl = zpay::roles($cmp); $no = []; // кешігу саналмайтын мамандар: смена басталуы қойылмаған
			foreach ($people as $p) if (isset($rl[$p['pos']]) && att::hm(@$rl[$p['pos']]['start_t']) === '') $no[$p['pos']] = $rl[$p['pos']]['name'];
			return ['from' => $from, 'to' => $to, 'cur' => $cur, 'pfrom' => $pf, 'pto' => $pt, 'score' => self::score($s), 'sum' => $s, 'prev' => ['score' => self::score($ps), 'sum' => $ps], 'days' => $dl, 'people' => $pl, 'groups' => $by, 'no_start' => array_values($no)];
		}
		public static function score($x) { $n = (@$x['ok'] ?: 0) + (@$x['late'] ?: 0) + (@$x['miss'] ?: 0); return $n ? (int)round(($x['ok'] + $x['late'] / 2) / $n * 100) : null; }

		// ---------- өтініштер (user 2026-12-23): жұмысшы жібереді, Бастық рұқсат береді ----------
		const REQ = ['off', 'vac', 'sick', 'leave', 'fix', 'other'];
		public static function req_add($cmp, $uid, $in) {
			$cmp = (int)$cmp; $uid = (int)$uid; $k = (string)@$in['kind']; if (!in_array($k, self::REQ, true)) return 'Түрін таңдаңыз';
			$ok = function ($d) { return preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) && date('Y-m-d', strtotime($d)) === $d; };
			$d = (string)@$in['day']; $t = (string)@$in['till']; if ($t === '' || in_array($k, ['fix', 'leave', 'other'], true)) $t = $d; $today = att::bday();
			if (!$ok($d) || !$ok($t) || $t < $d || $d < date('Y-m-d', strtotime("$today -31 day")) || $t > date('Y-m-d', strtotime("$today +1 year"))) return 'Күнін тексеріңіз';
			if ((strtotime($t) - strtotime($d)) / 86400 > 62) return 'Бір жолы 62 күннен артық сұрауға болмайды';
			$i = att::hm(@$in['in']); $o = att::hm(@$in['out']); $n = mb_substr(trim(strip_tags((string)@$in['note'])), 0, 500);
			if ($k == 'fix') { if ($d > $today) return 'Күнін тексеріңіз'; if ($i === '' || $o === '') return 'Келген және кеткен уақытын жазыңыз'; }
			if ($k == 'other' && $n === '') return 'Өтінішіңізді жазыңыз';
			if ((int)mysqli_fetch_row(db::query("select count(*) from company_staff_req where company_id = '$cmp' and user_id = '$uid' and st = 0"))[0] >= 10) return 'Алдыңғы өтініштердің жауабын күтіңіз';
			if (mysqli_num_rows(db::query("select id from company_staff_req where company_id = '$cmp' and user_id = '$uid' and st = 0 and kind = '$k' and day = '$d' and kind != 'other' limit 1"))) return 'Бұл күнге өтініш жіберілген';
			$q = db::query("insert into company_staff_req (company_id, user_id, kind, day, till, t_in, t_out, note, ins_dt) values ('$cmp', '$uid', '$k', '$d', '$t', '".($k == 'fix' ? $i : '')."', '".(in_array($k, ['fix', 'leave'], true) ? $o : '')."', '".att::esc($n)."', '".date('Y-m-d H:i:s')."')");
			if (!$q) return 'Сақталмады';
			$id = (int)mysqli_insert_id(db::$connect); require_once __DIR__.'/../config/push.php'; push::req_new($cmp, $id, att::worker($cmp, $uid)['name']);
			return '';
		}
		// Рұқсат берілсе, күндері кестеге өзі түседі, ұмытқан белгісі жазылады
		public static function req_set($cmp, $by, $id, $yes, $note) {
			$cmp = (int)$cmp; $id = (int)$id; $by = (int)$by;
			$r = mysqli_fetch_assoc(db::query("select * from company_staff_req where id = '$id' and company_id = '$cmp'")); if (!$r) return 'Өтініш табылмады';
			$n = att::esc(mb_substr(trim(strip_tags((string)$note)), 0, 300));
			db::query("update company_staff_req set st = '".($yes ? 1 : 2)."', by_id = '$by', by_dt = '".date('Y-m-d H:i:s')."', by_note = '$n' where id = '$id' and st = 0");
			if (mysqli_affected_rows(db::$connect) < 1) return 'Бұл өтінішке жауап берілген';
			require_once __DIR__.'/../config/push.php';
			if (!$yes) { push::req_ans($cmp, $id); return ''; }
			$e = '';
			if ($r['kind'] == 'fix') {
				// сол күні кетуі ғана белгіленбеген болса, сол жазба толықтырылады
				$q = mysqli_fetch_assoc(db::query("select id from company_staff_att where company_id = '$cmp' and user_id = '".(int)$r['user_id']."' and day = '{$r['day']}' and out_dt is null order by in_dt desc limit 1"));
				$e = self::fix($cmp, $by, $q ? $q['id'] : 0, $r['user_id'], $r['day'], $r['t_in'], $r['t_out']);
			} elseif (in_array($r['kind'], ['off', 'vac', 'sick'], true)) $e = self::set_days($cmp, $by, $r['user_id'], $r['day'], $r['till'], $r['kind']);
			elseif ($r['kind'] == 'leave' && $r['t_out'] === '') $e = self::set_day($cmp, $by, $r['user_id'], $r['day'], 'leave'); // уақыты жазылса, сол күні жұмысқа келеді
			if ($e !== '') db::query("update company_staff_req set st = 0, by_id = NULL, by_dt = NULL, by_note = '' where id = '$id'");
			else push::req_ans($cmp, $id);
			return $e;
		}
		public static function req_list($cmp, $w, $lim = 60) {
			$o = []; $q = db::query("select * from company_staff_req where company_id = '".(int)$cmp."' and $w order by (st = 0) desc, id desc limit $lim");
			while ($q && $r = mysqli_fetch_assoc($q)) $o[] = ['id' => (int)$r['id'], 'u' => (int)$r['user_id'], 'kind' => $r['kind'], 'day' => $r['day'], 'till' => $r['till'], 'in' => $r['t_in'], 'out' => $r['t_out'], 'note' => $r['note'],
				'st' => (int)$r['st'], 'by' => (int)$r['by_id'], 'by_note' => $r['by_note'], 'at' => strtotime($r['ins_dt'])];
			return $o;
		}
		public static function req_n($cmp) {
			if (!sch::tb('company_staff_req')) return 0;
			$q = db::query("select count(*) from company_staff_req where company_id = '".(int)$cmp."' and st = 0"); return $q ? (int)mysqli_fetch_row($q)[0] : 0;
		}

		// ---------- уақытын түзету, белгілемей қалған күнді қосу (тек Бастық) ----------
		// $id = 0 — $uid адамның $day күніне жаңа жазба. 06:00-ге дейінгі уақыт — жұмыс күнінің түні. Қайтарады: '' не қатенің мәтіні
		public static function fix($cmp, $by, $id, $uid, $day, $in, $ou) {
			$cmp = (int)$cmp; $by = (int)$by; $id = (int)$id; $uid = (int)$uid; $now = date('Y-m-d H:i:s'); $r = null;
			if ($id) { $r = mysqli_fetch_assoc(db::query("select * from company_staff_att where id = '$id' and company_id = '$cmp'")); if (!$r) return 'Жазба табылмады'; $day = $r['day']; }
			elseif (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $day) || date('Y-m-d', strtotime($day)) !== $day || $day > att::bday()) return 'Күнін тексеріңіз';
			$in = att::hm($in); $ou = att::hm($ou);
			if ($in === '') return 'Келген уақытын жазыңыз';
			if ($ou === '' && (!$r || $r['out_dt'])) return 'Кеткен уақытын жазыңыз';
			$mk = function ($t) use ($day) { return date('Y-m-d H:i:s', strtotime("$day $t:00") + ($t < '06:00' ? 86400 : 0)); };
			$i = $r && $in === date('H:i', strtotime($r['in_dt'])) ? $r['in_dt'] : $mk($in);
			$o = $ou === '' ? '' : ($r && $r['out_dt'] && $ou === date('H:i', strtotime($r['out_dt'])) ? $r['out_dt'] : $mk($ou));
			if ($o !== '' && $o <= $i) $o = date('Y-m-d H:i:s', strtotime($o) + 86400);
			if ($i > $now || ($o !== '' && $o > $now)) return 'Болашақ уақыт жазуға болмайды';
			if ($o !== '' && strtotime($o) - strtotime($i) > 24 * 3600) return 'Уақытын тексеріңіз';
			if ($r && $i === $r['in_dt'] && $o === (string)$r['out_dt']) return '';
			$u = $r ? (int)$r['user_id'] : $uid; $end = $o === '' ? $now : $o;
			// бір уақыт екі рет саналмасын
			if (mysqli_num_rows(db::query("select id from company_staff_att where company_id = '$cmp' and user_id = '$u' and id != '$id' and in_dt < '$end' and IFNULL(out_dt, if(in_dt > '".date('Y-m-d H:i:s', time() - att::OPEN_H * 3600)."', '$now', in_dt)) > '$i' limit 1"))) return 'Бұл уақыт басқа жазбамен қабаттасады';
			if ($r) db::query("update company_staff_att set in_dt = '$i', out_dt = ".($o === '' ? 'NULL' : "'$o'").", fix_by = '$by', fix_dt = '$now' where id = '$id'");
			else {
				$p = att::people($cmp)[$uid] ?? null; if (!$p) return 'Жұмысшы табылмады';
				db::query("insert into company_staff_att (company_id, user_id, name, pos, day, in_dt, out_dt, fix_by, fix_dt) values ('$cmp', '$uid', '".att::esc($p['name'])."', '".att::esc($p['pos'])."', '$day', '$i', '$o', '$by', '$now')");
				$id = (int)mysqli_insert_id(db::$connect); if (!$id) return 'Сақталмады';
			}
			att::ev($cmp, $u, 'fix', ['att' => $id]);
			self::hourly($cmp, $u, $day, $by);
			return '';
		}

		// ---------- сағаттық жалақы ----------
		// Бір адамның бір күнгі төленетін уақыты: [минут, ставкаға қосылатын минут (түнгі, артық)]. Ашық смена саналмайды
		public static function paid_min($cmp, $rows, $cfg) {
			$t = 0; $n = 0; $evs = $cfg['h_away'] ? att::evs(array_column($rows, 'id')) : [];
			foreach ($rows as $i => $r) {
				if (!$r['out_dt']) continue;
				$a = strtotime($r['in_dt']); $b = strtotime($r['out_dt']);
				if ($cfg['h_early'] && !$i) {
					$rl = zpay::roles($cmp)[$r['pos']] ?? null; $s = $rl ? att::hm(@$rl['start_t']) : '';
					if ($s !== '') $a = min($b, max($a, strtotime($r['day'].' '.$s.':00') + ($s < '06:00' ? 86400 : 0)));
				}
				$w = max(0, intdiv($b - $a, 60)); if ($cfg['h_away']) $w = max(0, $w - att::away($r, $evs[(int)$r['id']] ?? [])['min']);
				$t += $w;
				if ($cfg['h_night']) { // 22:00–06:00-мен қиылысуы
					$k = 0;
					for ($d = strtotime(date('Y-m-d', $a).' 00:00') - 86400; $d < $b; $d += 86400) $k += max(0, min($b, $d + (24 + self::NIGHT[1]) * 3600) - max($a, $d + self::NIGHT[0] * 3600));
					$n += min($w, intdiv($k, 60));
				}
			}
			$ot = $cfg['h_ot'] > 0 ? max(0, $t - (int)round($cfg['h_ot'] * 60)) : 0;
			return [$t, intdiv($n + $ot, 2)];
		}
		// Жұмысшының жалақы тізіміндегі жолы, тек сағаттық болса
		public static function hourly_tpl($cmp, $uid) {
			$t = mysqli_fetch_assoc(db::query("select * from company_staff_pay_tpl where company_id = '".(int)$cmp."' and user_id = '".(int)$uid."' and arh = 0 limit 1"));
			return $t && @$t['fmt'] == 'h' && (int)$t['zp'] && (int)$t['amount'] > 0 && zpay::pos_rk($t['pos']) !== '' ? $t : null;
		}
		// Сол күнгі сағатын есептеп, Сменаға және жалақыға жазу. Жабылған сменасы жоқ болса, ештеңе жазылмайды
		public static function hourly($cmp, $uid, $day, $by) {
			$cmp = (int)$cmp; $t = self::hourly_tpl($cmp, $uid); if (!$t) return;
			self::tables();
			$rows = []; $q = db::query("select * from company_staff_att where company_id = '$cmp' and user_id = '".(int)$uid."' and day = '$day' order by in_dt");
			while ($q && $r = mysqli_fetch_assoc($q)) $rows[] = $r;
			if (!array_filter(array_column($rows, 'out_dt'))) return;
			list($m, $x) = self::paid_min($cmp, $rows, self::cfg($cmp));
			$n = att::esc($t['name']); $h = round($m / 60, 1); $a = (int)round((int)$t['amount'] * ($m + $x) / 60);
			require_once __DIR__.'/../opiu/lib.php';
			rnp_table(); zpay::table();
			db::query("insert into company_staff_shift (company_id, day, name, pos, hours, upd_by, ins_dt) values ('$cmp', '$day', '$n', '".att::esc($t['pos'])."', '$h', '".(int)$by."', '".date('Y-m-d H:i:s')."')
				on duplicate key update hours = values(hours), upd_by = values(upd_by)");
			zpay::put($cmp, rnp_col_ok('company_pnl', 'branch_id'), 0, $t['name'], $t['pos'], 'd', $day, $day, $a, (int)$by, true);
		}
	}
