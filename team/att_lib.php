<?php
	// Келу-кету (user 2026-12-22): жұмысшы Berik POS программасында (iOS) бетімен және жұмыс орнының локациясымен
	// «Келдім» / «Кеттім» деп белгілейді, смена ашық кезде аймақтан шыққан-кіргені жазылады, тапсырмаларын көреді.
	//   company_staff_att_place — жұмыс орындары (админкада картадан белгіленеді)
	//   company_staff_face      — бет үлгісі: 128 сан (суреттен қайта қалпына келмейді); сурет тек Бастық растағанша тұрады
	//   company_staff_att       — бір келу-кету (смена), company_staff_att_ev — оқиғалар журналы
	//   company_staff_task, company_staff_task_done — тапсырмалар
	// Координат сақталмайды: тек орны мен неше метр екені. Сменадан тыс уақытта ешқандай қозғалыс жазылмайды.
	// API: api/att.php (программа), админ: team/att.php, team/tasks.php, team/att_get.php. SQL: team/att.sql (бет ашылғанда өзі де құрылады).
	class att {
		const COS = 0.363;     // SFace: осыдан жоғары болса — сол адам (OpenCV Zoo ұсынған шек)
		const COS_MIN = 0.30;  // растауға жақын, бірақ жетпеген: қайта түсіруді сұраймыз
		const OPEN_H = 20;     // осынша сағаттан ескі ашық смена — «кетуін белгілемеген»
		const R_MIN = 30;      // аймақтың ең аз радиусы, метр (user 2026-12-22); «Келдім» тексергенде GPS қатесіне 50 метрге дейін қосылады (near)
		const LATE_MIN = 5;    // осынша минутқа дейін кешігу саналмайды

		const Q_DT = "ALTER TABLE `company_staff_att` ADD COLUMN IF NOT EXISTS `q_dt` datetime DEFAULT NULL COMMENT 'курьер кезекке тұрған уақыты, NULL = кезекте емес'";

		// Смена ішінде неге шықты (user 2026-12-23: темекіге, дүкенге неше рет). Программаның 1.3.1 нұсқасынан бастап себеп сұралмайды: тек шыққан, қайтқан уақыты жазылады; бұл тізім ескі жазбалар мен 1.3.0 үшін
		const WHY = ['smoke' => 'Темекі', 'shop' => 'Дүкен', 'food' => 'Тамақ', 'work' => 'Жұмыспен', 'other' => 'Басқа'];
		const EV_WHY = "ALTER TABLE `company_staff_att_ev` ADD COLUMN IF NOT EXISTS `why` varchar(10) DEFAULT NULL COMMENT 'неге шықты: smoke, shop, food, work, other'";
		const OUT_MIN = 60;    // телефон өзі байқаған, себебі жазылмаған шығу осынша секундтан қысқа болса — GPS секіруі, саналмайды

		public static function tables() {
			static $ok = false; if ($ok) return; $ok = true;
			foreach (self::sql() as $s) db::query($s);
			if (!sch::col('company_staff_att', 'q_dt')) @db::query(self::Q_DT);
			if (!sch::col('company_staff_att_ev', 'why')) @db::query(self::EV_WHY);
			if (sch::tb('company_staff_role') && !sch::col('company_staff_role', 'start_t')) @db::query("ALTER TABLE `company_staff_role` ADD COLUMN `start_t` varchar(5) NOT NULL DEFAULT '' COMMENT 'смена басталуы HH:MM, бос = кешігу саналмайды'");
			if (sch::tb('company_staff_cfg') && !sch::col('company_staff_cfg', 'att_shift')) @db::query("ALTER TABLE `company_staff_cfg` ADD COLUMN `att_shift` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = программада келді десе, Сменада өзі белгіленеді'");
		}
		public static function sql() {
			$e = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
			return [
				"CREATE TABLE IF NOT EXISTS `company_staff_att_place` (
					`id` int(11) NOT NULL AUTO_INCREMENT,
					`company_id` int(11) NOT NULL,
					`name` varchar(80) NOT NULL,
					`lat` decimal(10,7) NOT NULL,
					`lon` decimal(10,7) NOT NULL,
					`radius` int(11) NOT NULL DEFAULT 100 COMMENT 'метр',
					`arh` tinyint(1) NOT NULL DEFAULT 0,
					`upd_by` int(11) DEFAULT NULL,
					`upd_dt` datetime DEFAULT NULL,
					PRIMARY KEY (`id`), KEY `cmp` (`company_id`, `arh`)
				) $e COMMENT='Жұмыс орындары (келу-кету геоаймағы)'",
				"CREATE TABLE IF NOT EXISTS `company_staff_face` (
					`id` int(11) NOT NULL AUTO_INCREMENT,
					`company_id` int(11) NOT NULL,
					`user_id` int(11) NOT NULL,
					`vec` text NOT NULL COMMENT 'бет үлгісі: 128 сан, JSON',
					`photo` mediumblob DEFAULT NULL COMMENT 'тек Бастық растағанша, сосын өшеді',
					`st` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0 растауды күтеді, 1 расталған',
					`ok_by` int(11) DEFAULT NULL,
					`ins_dt` datetime DEFAULT NULL,
					`upd_dt` datetime DEFAULT NULL,
					PRIMARY KEY (`id`), UNIQUE KEY `cmp_user` (`company_id`, `user_id`)
				) $e COMMENT='Жұмысшының бет үлгісі'",
				"CREATE TABLE IF NOT EXISTS `company_staff_att` (
					`id` int(11) NOT NULL AUTO_INCREMENT,
					`company_id` int(11) NOT NULL,
					`user_id` int(11) NOT NULL,
					`name` varchar(80) NOT NULL DEFAULT '' COMMENT 'company_staff_pay_tpl.name (сол кездегі)',
					`pos` varchar(20) NOT NULL DEFAULT '' COMMENT 'company_staff_role.k',
					`day` date NOT NULL COMMENT 'жұмыс күні (06:00-ден)',
					`in_dt` datetime NOT NULL,
					`in_place` int(11) DEFAULT NULL,
					`in_dist` int(11) DEFAULT NULL COMMENT 'метр',
					`in_cos` decimal(4,3) DEFAULT NULL COMMENT 'бет ұқсастығы',
					`out_dt` datetime DEFAULT NULL,
					`out_place` int(11) DEFAULT NULL COMMENT 'NULL = аймақтан тыс белгіледі',
					`out_dist` int(11) DEFAULT NULL,
					`out_cos` decimal(4,3) DEFAULT NULL,
					`fix_by` int(11) DEFAULT NULL COMMENT 'уақытын қолмен түзеткен',
					`fix_dt` datetime DEFAULT NULL,
					PRIMARY KEY (`id`), KEY `cmp_day` (`company_id`, `day`), KEY `user_in` (`user_id`, `in_dt`)
				) $e COMMENT='Келу-кету: бір жол = бір келу мен кету'",
				"CREATE TABLE IF NOT EXISTS `company_staff_att_ev` (
					`id` int(11) NOT NULL AUTO_INCREMENT,
					`company_id` int(11) NOT NULL,
					`user_id` int(11) NOT NULL,
					`att_id` int(11) DEFAULT NULL,
					`kind` varchar(10) NOT NULL COMMENT 'in, out, enter, exit, geo_off, geo_on, bad_face, bad_place, bad_gps, fix, brk (өзі белгілеп шықты), brk_end (қайтты)',
					`place_id` int(11) DEFAULT NULL,
					`dist` int(11) DEFAULT NULL COMMENT 'метр',
					`cos` decimal(4,3) DEFAULT NULL,
					`dt` datetime NOT NULL COMMENT 'оқиға уақыты',
					`ins_dt` datetime NOT NULL COMMENT 'серверге түскен уақыты',
					PRIMARY KEY (`id`), UNIQUE KEY `once` (`user_id`, `kind`, `dt`), KEY `att` (`att_id`, `dt`), KEY `cmp_dt` (`company_id`, `dt`)
				) $e COMMENT='Келу-кету оқиғалары'",
				"CREATE TABLE IF NOT EXISTS `company_staff_task` (
					`id` int(11) NOT NULL AUTO_INCREMENT,
					`company_id` int(11) NOT NULL,
					`title` varchar(200) NOT NULL,
					`note` varchar(1000) NOT NULL DEFAULT '',
					`user_id` int(11) DEFAULT NULL COMMENT 'бір адамға',
					`pos` varchar(20) DEFAULT NULL COMMENT 'маманға (company_staff_role.k); екеуі де бос = бәріне',
					`rep` char(1) NOT NULL DEFAULT '' COMMENT 'бос бір рет, d күн сайын, w апта сайын (day-дің апта күні)',
					`day` date NOT NULL COMMENT 'бір реттік — күні, қайталанатын — басталуы',
					`till` varchar(5) NOT NULL DEFAULT '' COMMENT 'неше сағатқа дейін HH:MM',
					`arh` tinyint(1) NOT NULL DEFAULT 0,
					`ins_by` int(11) DEFAULT NULL,
					`ins_dt` datetime DEFAULT NULL,
					PRIMARY KEY (`id`), KEY `cmp` (`company_id`, `arh`, `day`)
				) $e COMMENT='Жұмысшыларға тапсырма'",
				"CREATE TABLE IF NOT EXISTS `company_staff_task_done` (
					`id` int(11) NOT NULL AUTO_INCREMENT,
					`task_id` int(11) NOT NULL,
					`day` date NOT NULL,
					`user_id` int(11) NOT NULL,
					`note` varchar(300) NOT NULL DEFAULT '',
					`dt` datetime NOT NULL,
					PRIMARY KEY (`id`), UNIQUE KEY `once` (`task_id`, `day`)
				) $e COMMENT='Тапсырма орындалды: күніне бір рет, кім істегені'",
			];
		}

		public static function esc($s) { return mysqli_real_escape_string(db::$connect, (string)$s); }
		private static function row($sql) { $q = db::query($sql); return $q ? mysqli_fetch_assoc($q) : null; }
		private static function rows($sql) { $o = []; $q = db::query($sql); while ($q && $r = mysqli_fetch_assoc($q)) $o[] = $r; return $o; }
		// жұмыс күні 06:00-ден
		public static function bday($t = null) { return date('Y-m-d', ($t === null ? time() : $t) - 6 * 3600); }
		public static function hm($s) { return preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim((string)$s), $m) ? sprintf('%02d:%s', $m[1], $m[2]) : ''; }
		// Сағат өрісі: өз таңдағышымыз ашылады (assets/js/att.js), мәні жасырын input-та
		public static function tm($cls, $v, $ph, $attr = '') {
			return '<span class="att_tm"><input type="hidden" class="'.$cls.'" value="'.$v.'" '.$attr.'><button type="button" class="att_tm_b'.($v !== '' ? ' att_tm_on' : '').'" data-ph="'.$ph.'">'.($v !== '' ? $v : $ph).'</button></span>';
		}
		// минут → «8 сағ 05 мин»
		public static function dur($min) { $min = max(0, (int)$min); return $min < 60 ? $min.' мин' : intdiv($min, 60).' сағ'.($min % 60 ? ' '.sprintf('%02d', $min % 60).' мин' : ''); }

		// ---------- орындар ----------
		public static function places($cmp) {
			$o = [];
			foreach (self::rows("select * from company_staff_att_place where company_id = '".(int)$cmp."' and arh = 0 order by id") as $r)
				$o[(int)$r['id']] = ['id' => (int)$r['id'], 'name' => $r['name'], 'lat' => (float)$r['lat'], 'lon' => (float)$r['lon'], 'radius' => (int)$r['radius']];
			return $o;
		}
		public static function dist($la1, $lo1, $la2, $lo2) {
			$r = 6371000; $a = deg2rad($la2 - $la1); $b = deg2rad($lo2 - $lo1);
			$h = sin($a / 2) ** 2 + cos(deg2rad($la1)) * cos(deg2rad($la2)) * sin($b / 2) ** 2;
			return (int)round(2 * $r * asin(min(1, sqrt($h))));
		}
		// Ең жақын орын: [орын, метр, ішінде ме]. GPS қатесіне 50 метрге дейін жол береміз
		public static function near($places, $lat, $lon, $acc) {
			$best = null;
			foreach ($places as $p) {
				$d = self::dist($lat, $lon, $p['lat'], $p['lon']);
				$in = $d <= $p['radius'] + min(50, max(0, (int)$acc));
				if (!$best || ($in && !$best[2]) || ($in == $best[2] && $d < $best[1])) $best = [$p, $d, $in];
			}
			return $best;
		}

		// ---------- картадан іздеу ----------
		private static function http($url) {
			if (!function_exists('curl_init')) return null;
			$ch = curl_init($url);
			curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_USERAGENT => 'berik-pos-admin/1.0', CURLOPT_HTTPHEADER => ['Accept-Language: ru']]);
			$b = curl_exec($ch); curl_close($ch);
			$j = is_string($b) ? json_decode($b, true) : null;
			return is_array($j) ? $j : null;
		}
		public static function geo_2gis($j) {
			$o = [];
			foreach ((array)@$j['result']['items'] as $r) if (isset($r['point']['lat'], $r['point']['lon']))
				$o[] = ['name' => (string)(@$r['name'] ?: @$r['full_name']), 'addr' => (string)(@$r['address_name'] ?: @$r['full_name']), 'lat' => (float)$r['point']['lat'], 'lon' => (float)$r['point']['lon']];
			return $o;
		}
		public static function geo_osm($j) {
			$o = [];
			foreach ((array)$j as $r) if (isset($r['lat'], $r['lon'])) {
				$a = array_map('trim', explode(',', (string)@$r['display_name']));
				$o[] = ['name' => (string)(@$r['name'] ?: $a[0]), 'addr' => implode(', ', array_slice($a, 0, 4)), 'lat' => (float)$r['lat'], 'lon' => (float)$r['lon']];
			}
			return $o;
		}
		private static function osm($q, $c = null) {
			$p = ['q' => $q, 'format' => 'jsonv2', 'limit' => 6, 'countrycodes' => 'kz'];
			if ($c) $p += ['viewbox' => ($c[1] - .3).','.($c[0] + .2).','.($c[1] + .3).','.($c[0] - .2), 'bounded' => 1];
			return self::geo_osm(self::http('https://nominatim.openstreetmap.org/search?'.http_build_query($p)));
		}
		// Компания қаласының ортасы [lat, lon] (сессияда сақталады)
		public static function city($city) {
			$city = trim((string)$city); if ($city === '') return null;
			$k = 'geo_city_'.md5(mb_strtolower($city));
			if (!isset($_SESSION[$k])) { $r = self::osm($city); if (!$r) return null; $_SESSION[$k] = [$r[0]['lat'], $r[0]['lon']]; }
			return $_SESSION[$k];
		}
		// Орын не мекенжай іздеу: 2GIS (кілті dev ▸ Кілттер, sys_setting.map_2gis_key), таппаса OpenStreetMap. $c — айналасынан іздейтін нүкте
		public static function geo($q, $c) {
			$key = sys_set('map_2gis_key');
			if ($key !== '' && $c) {
				$r = self::geo_2gis(self::http('https://catalog.api.2gis.com/3.0/items?'.http_build_query(['q' => $q, 'lon' => $c[1], 'lat' => $c[0], 'radius' => 40000, 'page_size' => 8, 'fields' => 'items.point', 'key' => $key])));
				if ($r) return $r;
			}
			return self::osm($q, $c) ?: [];
		}

		// ---------- бет ----------
		// Программадан келген үлгі: 128 сан, ұзындығы 1-ге келтіріледі. Қате болса null
		public static function vec($v) {
			if (!is_array($v) || count($v) != 128) return null;
			$s = 0; $o = [];
			foreach ($v as $x) { if (!is_int($x) && !is_float($x)) return null; $x = (float)$x; if (!is_finite($x)) return null; $o[] = $x; $s += $x * $x; }
			if ($s < 1e-6) return null;
			$s = sqrt($s);
			foreach ($o as $i => $x) $o[$i] = round($x / $s, 6);
			return $o;
		}
		public static function cos($a, $b) { $s = 0; for ($i = 0; $i < 128; $i++) $s += $a[$i] * $b[$i]; return max(-1, min(1, $s)); }
		public static function face($cmp, $uid) { return self::row("select id, vec, st, ins_dt from company_staff_face where company_id = '".(int)$cmp."' and user_id = '".(int)$uid."'"); }

		// ---------- жұмысшы ----------
		// Жұмысшылар тізіміндегі аты мен маманы; байланбаған болса — жүйедегі аты мен рөлі
		public static function worker($cmp, $uid, $sys = 0) {
			$cmp = (int)$cmp; $uid = (int)$uid;
			$t = self::row("select name, pos from company_staff_pay_tpl where company_id = '$cmp' and user_id = '$uid' and arh = 0 limit 1");
			if ($t) return ['name' => $t['name'], 'pos' => (string)$t['pos']];
			$u = self::row("select name, surname from user where id = '$uid'");
			return ['name' => zpay::clean_name(@$u['name'].' '.@$u['surname']), 'pos' => $sys ? zpay::db_pos($sys) : ''];
		}
		// Создатель мен Директордан келу-кету сұралмайды (user 2026-12-22), сондықтан олар мұнда жоқ
		// Жүйеге кіретін барлық жұмысшы: [user_id => [sys, name, pos]]
		public static function people($cmp) {
			$cmp = (int)$cmp; $o = []; $tpl = [];
			foreach (self::rows("select user_id, name, pos from company_staff_pay_tpl where company_id = '$cmp' and user_id is not null and arh = 0") as $t) $tpl[(int)$t['user_id']] = $t;
			foreach (self::rows("select u.id, u.name, u.surname, min(s.positions_id) sys from company_staff s inner join user u on u.id = s.user_id
				where s.company_id = '$cmp' and IFNULL(s.archive, 0) = 0 group by u.id, u.name, u.surname having sys not in (1, 2)") as $r) {
				$t = $tpl[(int)$r['id']] ?? null;
				$o[(int)$r['id']] = ['sys' => (int)$r['sys'], 'name' => $t ? $t['name'] : zpay::clean_name($r['name'].' '.$r['surname']), 'pos' => $t && $t['pos'] ? $t['pos'] : zpay::db_pos($r['sys'])];
			}
			$ord = array_flip(array_keys(zpay::roles($cmp)));
			uasort($o, function ($a, $b) use ($ord) { return [$ord[$a['pos']] ?? 99, mb_strtolower($a['name'])] <=> [$ord[$b['pos']] ?? 99, mb_strtolower($b['name'])]; });
			return $o;
		}

		// ---------- смена ----------
		public static function open($cmp, $uid) {
			return self::row("select * from company_staff_att where company_id = '".(int)$cmp."' and user_id = '".(int)$uid."' and out_dt is null and in_dt > '".date('Y-m-d H:i:s', time() - self::OPEN_H * 3600)."' order by in_dt desc limit 1");
		}
		// Оқиға қосу; сол уақыттағы дәл сондай оқиға бар болса — қайталанбайды
		public static function ev($cmp, $uid, $kind, $x = []) {
			$v = function ($k) use ($x) { return isset($x[$k]) ? "'".self::esc($x[$k])."'" : 'NULL'; };
			$now = date('Y-m-d H:i:s');
			db::query("insert ignore into company_staff_att_ev (company_id, user_id, att_id, kind, place_id, dist, cos, dt, ins_dt".(isset($x['why']) ? ', why' : '').")
				values ('".(int)$cmp."', '".(int)$uid."', ".$v('att').", '".self::esc($kind)."', ".$v('place').", ".$v('dist').", ".$v('cos').", '".self::esc($x['dt'] ?? $now)."', '$now'".(isset($x['why']) ? ", '".self::esc($x['why'])."'" : '').")");
		}
		// Сменадағы шығулар: [id (ашқан оқиға), from, to (0 = әлі сыртта), why, auto (телефон өзі байқады)].
		// Өзі «Темекі» деп белгілеп, сосын аймақтан да шықса — бір шығу; аймаққа кірсе не «Қайттым» десе жабылады
		public static function outs($a, $evs) {
			$end = $a['out_dt'] ? strtotime($a['out_dt']) : min(time(), strtotime($a['in_dt']) + self::OPEN_H * 3600);
			$o = []; $c = null;
			$put = function ($to) use (&$o, &$c) { $c['to'] = $to; if ($c['why'] !== '' || !$c['auto'] || !$to || $to - $c['from'] >= self::OUT_MIN) $o[] = $c; $c = null; };
			foreach ($evs as $e) {
				$t = strtotime($e['dt']); if ($t > $end) break;
				$k = $e['kind'];
				if ($k == 'exit' || $k == 'brk') {
					if (!$c) $c = ['id' => (int)$e['id'], 'from' => $t, 'to' => 0, 'why' => (string)@$e['why'], 'auto' => false];
					elseif ($c['why'] === '') $c['why'] = (string)@$e['why'];
					if ($k == 'exit') $c['auto'] = true;
				} elseif (($k == 'enter' || $k == 'brk_end') && $c) $put($t);
			}
			if ($c) $put($a['out_dt'] ? $end : 0);
			return $o;
		}
		// Шығулардың қосындысы: сыртта болған минут, неше рет, қазір сыртта ма, себебі бойынша [why => [рет, минут]], локациясы өшік пе
		public static function away($a, $evs) {
			$sec = 0; $w = []; $now = 0; $off = false;
			$end = $a['out_dt'] ? strtotime($a['out_dt']) : min(time(), strtotime($a['in_dt']) + self::OPEN_H * 3600);
			$l = self::outs($a, $evs);
			foreach ($l as $x) {
				$s = max(0, ($x['to'] ?: $end) - $x['from']); $sec += $s; if (!$x['to']) $now = $x['from'];
				if (!isset($w[$x['why']])) $w[$x['why']] = [0, 0];
				$w[$x['why']][0]++; $w[$x['why']][1] += $s;
			}
			foreach ($w as $k => $x) $w[$k][1] = intdiv($x[1], 60);
			foreach ($evs as $e) if (strtotime($e['dt']) <= $end) { if ($e['kind'] == 'geo_off') $off = true; elseif ($e['kind'] == 'geo_on') $off = false; }
			return ['min' => intdiv($sec, 60), 'n' => count($l), 'now' => $now > 0, 'off' => $off, 'left' => $now ? date('Y-m-d H:i:s', $now) : '', 'why' => $w, 'outs' => $l];
		}
		// «Темекі 3 · Дүкен 1»: себебі бойынша неше рет. Себепсізі — «себебі белгісіз»
		public static function why_txt($w) {
			$o = [];
			foreach (self::WHY as $k => $n) if (!empty($w[$k])) $o[] = $n.' '.$w[$k][0];
			if ($o && !empty($w[''])) $o[] = 'себебі белгісіз '.$w[''][0];
			return implode(' · ', $o);
		}
		public static function evs($ids) {
			$o = []; if (!$ids) return $o;
			foreach (self::rows("select * from company_staff_att_ev where att_id in (".implode(',', array_map('intval', $ids)).") order by dt, id") as $e) $o[(int)$e['att_id']][] = $e;
			return $o;
		}
		// Кешігу (минут): маманның смена басталуы қойылған болса; түнгі уақыт (06:00-ге дейін) келесі күнге жатады
		public static function late($cmp, $a) {
			$r = zpay::roles($cmp)[$a['pos']] ?? null; $s = $r ? self::hm(@$r['start_t']) : '';
			if ($s === '') return 0;
			$t = strtotime($a['day'].' '.$s.':00'); if ($s < '06:00') $t += 86400;
			$m = intdiv(strtotime($a['in_dt']) - $t, 60);
			return $m > self::LATE_MIN ? $m : 0;
		}
		public static function miss($a) { return !$a['out_dt'] && strtotime($a['in_dt']) <= time() - self::OPEN_H * 3600; }
		public static function mins($a) { return $a['out_dt'] ? max(0, intdiv(strtotime($a['out_dt']) - strtotime($a['in_dt']), 60)) : (self::miss($a) ? 0 : max(0, intdiv(time() - strtotime($a['in_dt']), 60))); }

		// ---------- тапсырмалар ----------
		// Күнге түсетін тапсырмалар (бір реттік орындалмаса — келесі күндерге де көшеді). $uid берілсе — тек соған тиістісі
		public static function tasks($cmp, $day, $uid = 0, $pos = '') {
			$cmp = (int)$cmp; $uid = (int)$uid; $day = self::esc($day); $today = self::bday();
			$w = $uid ? " and (t.user_id = '$uid' or (t.user_id is null and (IFNULL(t.pos, '') = '' or t.pos = '".self::esc($pos)."')))" : '';
			// бір реттік: орындалу жолы әрдайым t.day-мен жазылады
			$q = self::rows("select t.*, d.user_id d_uid, d.note d_note, d.dt d_dt from company_staff_task t
				left join company_staff_task_done d on d.task_id = t.id and d.day = if(t.rep = '', t.day, '$day')
				where t.company_id = '$cmp' and t.arh = 0 and t.day <= '$day'
				and (t.rep = 'd' or (t.rep = 'w' and weekday(t.day) = weekday('$day'))
					or (t.rep = '' and (t.day = '$day' or ('$day' = '$today' and (d.id is null or date(d.dt - interval 6 hour) = '$day')))))$w
				order by (d.id is not null), (t.till = ''), t.till, t.id");
			return $q;
		}
		// Тапсырма беру (админ беті мен программа ортақ). $can — zpay::shift_can: true не өз мамандары. Қайтарады: '' не қатенің мәтіні
		public static function task_add($cmp, $uid, $can, $in) {
			$cmp = (int)$cmp; $uid = (int)$uid;
			$ti = mb_substr(trim(strip_tags((string)@$in['title'])), 0, 200); $nt = mb_substr(trim(strip_tags((string)@$in['note'])), 0, 1000);
			if ($ti === '') return 'Не істеу керегін жазыңыз';
			$w = (string)@$in['who']; $u = 'NULL'; $p = 'NULL'; $pk = '';
			if (preg_match('/^u:(\d+)$/', $w, $m)) { $pl = self::people($cmp); if (!isset($pl[(int)$m[1]])) return 'Жұмысшы табылмады'; $u = "'".(int)$m[1]."'"; $pk = $pl[(int)$m[1]]['pos']; }
			elseif (preg_match('/^p:([a-z_]+)$/', $w, $m)) { if (!isset(zpay::w_pos_on($cmp)[$m[1]])) return 'Маман табылмады'; $p = "'".$m[1]."'"; $pk = $m[1]; }
			if ($can !== true && !in_array($pk, $can, true)) return 'Бұл адамға тапсырма беруге рұқсатыңыз жоқ';
			$rp = in_array(@$in['rep'], ['d', 'w'], true) ? $in['rep'] : '';
			$d = (string)@$in['day']; if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) || !strtotime($d) || $d < self::bday()) return 'Күнін тексеріңіз';
			$ok = db::query("insert into company_staff_task (company_id, title, note, user_id, pos, rep, day, till, ins_by, ins_dt)
				values ('$cmp', '".self::esc($ti)."', '".self::esc($nt)."', $u, $p, '$rp', '$d', '".self::hm(@$in['till'])."', '$uid', '".date('Y-m-d H:i:s')."')");
			if ($ok) { $id = (int)mysqli_insert_id(db::$connect); require_once __DIR__.'/../config/push.php'; push::task_new($cmp, $uid, $id); }
			return $ok ? '' : 'Сақталмады';
		}
		public static function task_del($cmp, $uid, $can, $id) {
			$cmp = (int)$cmp; $id = (int)$id;
			$t = self::row("select * from company_staff_task where id = '$id' and company_id = '$cmp'");
			if (!$t) return 'Тапсырма табылмады';
			$pk = $t['user_id'] ? (self::people($cmp)[(int)$t['user_id']]['pos'] ?? '') : (string)$t['pos'];
			if ($can !== true && !in_array($pk, $can, true) && (int)$t['ins_by'] != (int)$uid) return 'Рұқсат жоқ';
			db::query("update company_staff_task set arh = 1 where id = '$id'");
			return '';
		}
		public static function task_late($t, $day) {
			if ($t['d_uid']) return false;
			if ($t['rep'] === '' && $t['day'] < $day) return true;
			if ($t['till'] === '') return $day < self::bday();
			$x = strtotime($day.' '.$t['till'].':00'); if ($t['till'] < '06:00') $x += 86400;
			return time() > $x;
		}
	}
