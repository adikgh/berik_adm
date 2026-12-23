<?php
	// Berik POS программасына хабарлама (push) және программа ішіндегі «Хабарламалар» тізімі (user 2026-12-23: iOS, Android, «полный уведомление, максимально»).
	// Жіберу: Firebase Cloud Messaging HTTP v1, екі жүйеге де осы бір жол (iPhone-ға Firebase өзі APNs арқылы береді).
	// Кілттер config/ ішінде, git-ке кірмейді, браузерден ашылмайды (.htaccess):
	//   fcm.json — Firebase ▸ Service accounts кілті; fcm_android.json — google-services.json; fcm_ios.plist — GoogleService-Info.plist.
	// Кілт жоқ кезде де бәрі тізімге жазылады, программа ашық тұрса (poll) өзі көрсетеді.
	// Тапсырыстар кассада, QR-мәзірде, сайтта түседі, сондықтан олар базадан қаралады: push::tick() — программаның poll-ынан және минуттық cron-нан (api/?a=tick).

	class push {
		// түрі => кімге керек: b Директор, a Админ, o тапсырыс алатын, d Раздача, k ас үй, c курьер, w келу-кеті белгілейтін барлық жұмысшы
		const KINDS = ['order' => 'baodk', 'cancel' => 'baodkc', 'courier' => 'c', 'task' => 'baw', 'req' => 'bw', 'att' => 'baw', 'pay' => 'w', 'report' => 'b'];
		const OFF_DEF = ['b' => ['order']]; // Директорға әр тапсырыс келмейді, қаласа өзі қосады

		public static function tables() {
			static $ok = false; if ($ok) return; $ok = true;
			db::query("CREATE TABLE IF NOT EXISTS `company_staff_push` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`user_id` int(11) NOT NULL,
				`kind` varchar(10) NOT NULL,
				`title` varchar(200) NOT NULL,
				`body` varchar(500) NOT NULL DEFAULT '',
				`go` varchar(40) NOT NULL DEFAULT '' COMMENT 'басқанда ашылатын бет',
				`seen` tinyint(1) NOT NULL DEFAULT 0,
				`ins_dt` datetime NOT NULL,
				PRIMARY KEY (`id`), KEY `usr` (`user_id`, `company_id`, `id`), KEY `dt` (`ins_dt`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Программадағы хабарламалар тізімі'");
			db::query("CREATE TABLE IF NOT EXISTS `company_staff_push_dev` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`user_id` int(11) NOT NULL,
				`token` varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				`os` varchar(8) NOT NULL DEFAULT '',
				`lang` varchar(2) NOT NULL DEFAULT 'kz',
				`mute` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = дыбыссыз',
				`upd_dt` datetime NOT NULL,
				PRIMARY KEY (`id`), UNIQUE KEY `token` (`token`), KEY `usr` (`user_id`), KEY `cmp` (`company_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Программа орнатылған телефондар, Firebase белгісі'");
			db::query("CREATE TABLE IF NOT EXISTS `company_staff_push_set` (
				`company_id` int(11) NOT NULL,
				`user_id` int(11) NOT NULL,
				`off` varchar(120) NOT NULL DEFAULT '' COMMENT 'өшірілген түрлері, үтірмен',
				`lang` varchar(2) NOT NULL DEFAULT 'kz',
				`upd_dt` datetime NOT NULL,
				PRIMARY KEY (`company_id`, `user_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жұмысшы қай хабарламаны алады'");
			db::query("CREATE TABLE IF NOT EXISTS `company_push_once` (
				`k` varchar(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				`dt` datetime NOT NULL,
				PRIMARY KEY (`k`), KEY `dt` (`dt`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Бір оқиға екі рет жіберілмеуі үшін'");
		}
		private static function e($s) { return mysqli_real_escape_string(db::$connect, (string)$s); }
		private static function now($add = 0) { return date('Y-m-d H:i:s', time() + $add); }
		private static function rows($q) { $o = []; $q = db::query($q); while ($q && $r = mysqli_fetch_assoc($q)) $o[] = $r; return $o; }
		// true — осы оқиға бірінші рет
		public static function once($k) { db::query("insert ignore into company_push_once (k, dt) values ('".self::e(substr($k, 0, 60))."', '".self::now()."')"); return mysqli_affected_rows(db::$connect) > 0; }
		public static function L($l, $kz, $ru, $en, $uz, $ky) { return ['kz' => $kz, 'ru' => $ru, 'en' => $en, 'uz' => $uz, 'ky' => $ky][$l] ?? $kz; }
		public static function money($n) { return number_format((int)$n, 0, '.', ' ').' ₸'; }
		// «25 желтоқсан»
		public static function day($l, $d) {
			$m = ['kz' => ['қаңтар', 'ақпан', 'наурыз', 'сәуір', 'мамыр', 'маусым', 'шілде', 'тамыз', 'қыркүйек', 'қазан', 'қараша', 'желтоқсан'],
				'ru' => ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'],
				'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
				'uz' => ['yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr'],
				'ky' => ['январь', 'февраль', 'март', 'апрель', 'май', 'июнь', 'июль', 'август', 'сентябрь', 'октябрь', 'ноябрь', 'декабрь']];
			$t = strtotime($d); return (int)date('j', $t).' '.($m[$l] ?? $m['kz'])[(int)date('n', $t) - 1];
		}

		// ---------- кімге ----------
		// Адамның рөлдері: KINDS-тегі әріптер
		public static function roles($cmp) {
			static $c = []; $cmp = (int)$cmp; if (isset($c[$cmp])) return $c[$cmp]; $o = [];
			$mp = [1 => 'b', 2 => 'b', 3 => 'aodkw', 4 => 'odkw', 5 => 'ow', 6 => 'cw', 8 => 'dw', 9 => 'kw'];
			foreach (self::rows("select user_id, positions_id p from company_staff where company_id = '$cmp' and user_id > 0 and positions_id is not null and IFNULL(archive, 0) = 0") as $r) $o[(int)$r['user_id']] = ($o[(int)$r['user_id']] ?? '').($mp[(int)$r['p']] ?? 'w');
			// Тех персоналдың да рөлі Кассир (5), тапсырыстар оған керек емес
			foreach (self::rows("select t.user_id from company_staff_pay_tpl t inner join company_staff_role r on r.company_id = t.company_id and r.k = t.pos and r.rk = 'st_tech' where t.company_id = '$cmp' and t.user_id > 0 and t.arh = 0") as $r)
				if (isset($o[(int)$r['user_id']])) $o[(int)$r['user_id']] = str_replace('o', '', $o[(int)$r['user_id']]);
			foreach ($o as $u => $x) if (strpos($x, 'b') !== false) $o[$u] = 'b';
			return $c[$cmp] = $o;
		}
		public static function who($cmp, $letters) { $o = []; foreach (self::roles($cmp) as $u => $x) if (strpbrk($x, $letters) !== false) $o[] = $u; return $o; }
		public static function bosses($cmp) { return self::who($cmp, 'b'); }
		public static function kinds($cmp, $uid) { $x = self::roles($cmp)[(int)$uid] ?? ''; $o = []; foreach (self::KINDS as $k => $l) if ($x !== '' && strpbrk($x, $l) !== false) $o[] = $k; return $o; }
		public static function off($cmp, $uid) {
			$r = mysqli_fetch_row(db::query("select `off` from company_staff_push_set where company_id = '".(int)$cmp."' and user_id = '".(int)$uid."' and upd_dt > '2000-01-02'"));
			return $r ? array_values(array_filter(explode(',', $r[0]))) : (self::OFF_DEF[(self::roles($cmp)[(int)$uid] ?? '')] ?? []);
		}
		// Тапсырыс хабарламасы қазір сменада тұрғандарға ғана; ешкім белгіленбесе (келу-кету қолданылмаса) — бәріне. Директорға әрқашан
		private static function on_shift($cmp, $uids) {
			$in = []; foreach (self::rows("select distinct user_id from company_staff_att where company_id = '".(int)$cmp."' and out_dt is null and in_dt > '".self::now(-18 * 3600)."'") as $r) $in[(int)$r['user_id']] = 1;
			if (!$in) return $uids; $rl = self::roles($cmp);
			return array_values(array_filter($uids, function ($u) use ($in, $rl) { return isset($in[$u]) || ($rl[$u] ?? '') === 'b'; }));
		}

		// ---------- жазу мен жіберу ----------
		private static $out = [];
		// $t($тіл) => [тақырыбы, мәтіні]. $save = false — тізімде қалмайды (тапсырыстар: программаның өзі көрсетеді)
		public static function add($cmp, $uids, $kind, $t, $go = '', $save = true) {
			try {
				$cmp = (int)$cmp; $uids = array_values(array_unique(array_filter(array_map('intval', (array)$uids)))); if (!$uids) return;
				self::tables(); $rl = self::roles($cmp); $in = implode(',', $uids); $lang = []; $dev = [];
				foreach (self::rows("select user_id, lang from company_staff_push_set where company_id = '$cmp' and user_id in ($in)") as $r) $lang[(int)$r['user_id']] = $r['lang'];
				foreach (self::rows("select * from company_staff_push_dev where company_id = '$cmp' and user_id in ($in)") as $r) $dev[(int)$r['user_id']][] = $r;
				foreach ($uids as $u) {
					if (!isset($rl[$u]) || in_array($kind, self::off($cmp, $u), true)) continue;
					$n = 0;
					if ($save) {
						list($a, $b) = $t($lang[$u] ?? 'kz');
						db::query("insert into company_staff_push (company_id, user_id, kind, title, body, go, ins_dt) values ('$cmp', '$u', '".self::e($kind)."', '".self::e(mb_substr($a, 0, 200))."', '".self::e(mb_substr($b, 0, 500))."', '".self::e($go)."', '".self::now()."')");
						$n = self::unseen($cmp, $u);
					}
					foreach ($dev[$u] ?? [] as $d) { list($a, $b) = $t($d['lang']); self::$out[] = ['d' => $d, 't' => $a, 'b' => $b, 'k' => $kind, 'go' => $go, 'n' => $n]; }
				}
				if (self::$out) self::later();
			} catch (Throwable $e) { error_log('push: '.$e->getMessage()); } // хабарлама негізгі жұмысты тоқтатпайды
		}
		public static function unseen($cmp, $uid) { return (int)mysqli_fetch_row(db::query("select count(*) from company_staff_push where user_id = '".(int)$uid."' and company_id = '".(int)$cmp."' and seen = 0"))[0]; }
		// Firebase-ке жауап кеткен соң жіберіледі: адам күтпейді
		private static function later() {
			static $on = false; if ($on) return; $on = true;
			register_shutdown_function(function () {
				if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
				if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
				elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
				self::flush();
			});
		}
		public static function flush() {
			$l = self::$out; self::$out = []; if (!$l || !($c = self::conf()) || !($tk = self::access($c))) return;
			foreach (array_chunk($l, 20) as $part) {
				$mh = curl_multi_init(); $hs = [];
				foreach ($part as $x) {
					$h = curl_init(self::url('send', 'https://fcm.googleapis.com/v1/projects/'.$c['project_id'].'/messages:send'));
					curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10,
						CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$tk, 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(self::msg($x), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
					curl_multi_add_handle($mh, $h); $hs[] = [$h, $x];
				}
				do { $s = curl_multi_exec($mh, $act); if ($act) curl_multi_select($mh, 1); } while ($act && $s == CURLM_OK);
				foreach ($hs as list($h, $x)) {
					$code = (int)curl_getinfo($h, CURLINFO_HTTP_CODE); $r = (string)curl_multi_getcontent($h);
					// программа өшірілген телефон
					if ($code == 404 || strpos($r, 'UNREGISTERED') !== false || ($code == 400 && strpos($r, 'registration token') !== false)) db::query("delete from company_staff_push_dev where id = '".(int)$x['d']['id']."'");
					elseif ($code != 200) error_log("push $code: ".substr($r, 0, 300));
					curl_multi_remove_handle($mh, $h); curl_close($h);
				}
				curl_multi_close($mh);
			}
		}
		private static function msg($x) {
			$snd = !(int)$x['d']['mute']; $ord = in_array($x['k'], ['order', 'courier', 'cancel'], true);
			$aps = ['thread-id' => $x['k']]; if ($snd) $aps['sound'] = 'default'; if ($x['n']) $aps['badge'] = $x['n'];
			return ['message' => ['token' => $x['d']['token'], 'notification' => ['title' => $x['t'], 'body' => $x['b']], 'data' => ['kind' => $x['k'], 'go' => (string)$x['go']],
				'android' => ['priority' => 'HIGH', 'notification' => ['channel_id' => $ord ? ($snd ? 'new_orders' : 'new_orders_mute') : 'main', 'icon' => 'ic_push', 'color' => '#10a96a']],
				'apns' => ['headers' => ['apns-priority' => '10'], 'payload' => ['aps' => $aps]]]];
		}

		// ---------- Firebase кілті ----------
		private static function url($k, $u) { return defined('PUSH_TEST') ? PUSH_TEST."?$k" : $u; }
		public static function conf() {
			static $c = null; if ($c !== null) return $c; $c = false; $f = __DIR__.'/fcm.json';
			$j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
			if (is_array($j) && !empty($j['project_id']) && !empty($j['client_email']) && !empty($j['private_key'])) $c = $j;
			return $c;
		}
		// Firebase-ке кіру белгісі: 1 сағат жарайды, базада сақталады
		private static function access($c) {
			$o = explode('|', sys_set('fcm_token'), 3); if (count($o) == 3 && $o[0] === $c['client_email'] && (int)$o[1] > time() + 60) return $o[2];
			$b = function ($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }; $t = time();
			$j = $b('{"alg":"RS256","typ":"JWT"}').'.'.$b(json_encode(['iss' => $c['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging', 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $t, 'exp' => $t + 3600], JSON_UNESCAPED_SLASHES));
			if (!openssl_sign($j, $sg, $c['private_key'], 'sha256WithRSAEncryption')) { error_log('push: fcm.json кілті жарамсыз'); return ''; }
			$h = curl_init(self::url('token', 'https://oauth2.googleapis.com/token'));
			curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $j.'.'.$b($sg)])]);
			$r = (string)curl_exec($h); curl_close($h); $a = json_decode($r, true);
			if (empty($a['access_token'])) { error_log('push token: '.substr($r, 0, 300)); return ''; }
			sys_set_put('fcm_token', $c['client_email'].'|'.($t + (int)@$a['expires_in']).'|'.$a['access_token']);
			return $a['access_token'];
		}
		// Программаға берілетін Firebase баптауы (құпия емес): программаны қайта жинамай қосылады
		public static function app() {
			$c = self::conf(); if (!$c) return null; $o = [];
			$j = is_file($f = __DIR__.'/fcm_android.json') ? json_decode((string)file_get_contents($f), true) : null;
			foreach ((array)@$j['client'] as $x) if (@$x['client_info']['android_client_info']['package_name'] == 'kz.berikpos.berik_dst')
				$o['android'] = ['key' => (string)@$x['api_key'][0]['current_key'], 'app' => (string)$x['client_info']['mobilesdk_app_id'], 'sender' => (string)$j['project_info']['project_number'], 'project' => (string)$j['project_info']['project_id']];
			if (is_file($f = __DIR__.'/fcm_ios.plist')) {
				$s = (string)file_get_contents($f); $g = function ($k) use ($s) { return preg_match('~<key>'.$k.'</key>\s*<string>([^<]*)</string>~', $s, $m) ? $m[1] : ''; };
				if ($g('GOOGLE_APP_ID') !== '') $o['ios'] = ['key' => $g('API_KEY'), 'app' => $g('GOOGLE_APP_ID'), 'sender' => $g('GCM_SENDER_ID'), 'project' => $g('PROJECT_ID')];
			}
			return $o ?: null;
		}

		// ---------- уақытпен және тапсырыстармен шығатын хабарламалар ----------
		public static function tick($cmp, $now = false) { // $now — күтпей, осы сәтте (курьер тағайындалды)
			try {
				$cmp = (int)$cmp; self::tables();
				if (!(int)mysqli_fetch_row(db::query("select GET_LOCK('push_$cmp', 0)"))[0]) return;
				try {
					$s = mysqli_fetch_row(db::query("select dt from company_push_once where k = 'scan:$cmp'")); $ago = $s ? time() - strtotime($s[0]) : 999999;
					if ($ago < 10 && !$now) return;
					db::query("replace into company_push_once (k, dt) values ('scan:$cmp', '".self::now()."')");
					if (self::conf()) self::orders($cmp, $ago > 900); // кілтсіз кезде тапсырысты программаның өзі көрсетеді
					if (self::hold("min:$cmp", 60)) { self::people($cmp); if (self::hold('clean', 86400)) { db::query("delete from company_push_once where dt < '".self::now(-40 * 86400)."'"); db::query("delete from company_staff_push where ins_dt < '".self::now(-60 * 86400)."'"); } }
				} finally { db::query("select RELEASE_LOCK('push_$cmp')"); }
			} catch (Throwable $e) { error_log('push tick: '.$e->getMessage()); }
		}
		private static function hold($k, $sec) {
			$r = mysqli_fetch_row(db::query("select dt from company_push_once where k = '$k'")); if ($r && strtotime($r[0]) > time() - $sec) return false;
			db::query("replace into company_push_once (k, dt) values ('$k', '".self::now()."')"); return true;
		}
		// Соңғы қараудан бергі өзгерістер. $quiet — көптен қаралмаған: ескілері үнсіз белгіленеді
		private static function orders($cmp, $quiet) {
			$bd = date('Y-m-d', time() - 6 * 3600); $l = self::rows("select id, number, branch_id, order_type, order_status, `сourier_id` cid, user_id, total, address, ins_dt from retail_orders where company_id = '$cmp' and `paid` = 1 and number is not null and ins_dt >= '$bd 06:00:00' and ins_dt < '".date('Y-m-d', strtotime("$bd +1 day"))." 06:00:00'");
			if (!$l) return;
			$has = []; $ks = []; foreach ($l as $o) { $i = (int)$o['id']; array_push($ks, "'n:$i'", "'r:$i'", "'x:$i'"); if ($o['cid']) $ks[] = "'c:$i:".(int)$o['cid']."'"; }
			foreach (self::rows("select k from company_push_once where k in (".implode(',', $ks).")") as $r) $has[$r['k']] = 1;
			$cd = []; foreach (self::rows("select id, code from company_branch where company_id = '$cmp'") as $r) $cd[(int)$r['id']] = (string)$r['code'];
			$tp = function ($t, $l) { return [1 => self::L($l, 'Жеткізу', 'Доставка', 'Delivery', 'Yetkazish', 'Жеткирүү'), 2 => self::L($l, 'Өзімен', 'С собой', 'Pickup', 'Olib ketish', 'Өзү менен'), 3 => self::L($l, 'Сервис', 'Сервис', 'Service', 'Servis', 'Сервис'), 4 => self::L($l, 'Кафе', 'Кафе', 'Cafe', 'Kafe', 'Кафе')][(int)$t] ?? ''; };
			$say = function ($k, $f) use (&$has, $quiet) { if (isset($has[$k])) return; if (self::once($k) && !$quiet) $f(); };
			foreach ($l as $o) {
				$i = (int)$o['id']; $st = (int)$o['order_status']; $no = '№'.($cd[(int)$o['branch_id']] ?? '').$o['number']; $c = (int)$o['cid']; $sum = self::money($o['total']); $ad = trim((string)$o['address']); $ot = (int)$o['order_type'];
				$x = in_array($st, [5, 6, 10], true);
				$say("n:$i", function () use ($cmp, $o, $x, $no, $sum, $ad, $ot, $tp) {
					if ($x || (int)$o['order_status'] == 4) return; // дайын күйінде түскен
					self::add($cmp, self::on_shift($cmp, self::who($cmp, $ot == 3 ? 'bad' : 'baodk')), 'order', function ($l) use ($no, $sum, $ad, $ot, $tp) { return [self::L($l, 'Жаңа тапсырыс', 'Новый заказ', 'New order', 'Yangi buyurtma', 'Жаңы буйрутма').' '.$no, implode(', ', array_filter([$tp($ot, $l), $sum, $ot == 1 ? $ad : '']))]; }, 'order:'.(int)$o['id'], false);
				});
				if ($c && in_array($st, [1, 8, 2, 11], true)) $say("c:$i:$c", function () use ($cmp, $c, $no, $sum, $ad, $i) {
					self::add($cmp, [$c], 'courier', function ($l) use ($no, $sum, $ad) { return [self::L($l, "Сізге тапсырыс берілді $no", "Вам назначен заказ $no", "Order $no is yours", "Sizga buyurtma berildi $no", "Сизге буйрутма берилди $no"), trim("$ad, $sum", ', ')]; }, "courier:$i", false);
				});
				if ($st == 2 && $ot == 1 && !$c && isset($has["n:$i"])) $say("r:$i", function () use ($cmp, $no, $ad, $i) {
					self::add($cmp, self::on_shift($cmp, self::who($cmp, 'd')), 'order', function ($l) use ($no, $ad) { return [self::L($l, "Дайын болды $no", "Готов $no", "Ready $no", "Tayyor bo‘ldi $no", "Даяр болду $no"), $ad]; }, "order:$i", false);
				});
				if ($x) $say("x:$i", function () use ($cmp, $c, $no, $sum, $i, $ot) {
					self::add($cmp, array_merge($c ? [$c] : [], self::on_shift($cmp, self::who($cmp, 'baodk'))), 'cancel', function ($l) use ($no, $sum, $ot) { return [self::L($l, "Тапсырыс жабылды $no", "Заказ отменён $no", "Order cancelled $no", "Buyurtma bekor qilindi $no", "Буйрутма жокко чыгарылды $no"), $sum]; }, "order:$i");
				});
			}
		}
		// Келу-кету, тапсырма мерзімі, күннің қорытындысы: минутына бір рет
		private static function people($cmp) {
			require_once __DIR__.'/../team/lib.php'; require_once __DIR__.'/../team/att_lib.php'; require_once __DIR__.'/../team/tabel_lib.php';
			zpay::tpl_table(); zpay::shift_table(); att::tables(); tabel::tables();
			$d = att::bday(); $pl = att::people($cmp); $rl = zpay::roles($cmp); $now = time(); $bs = self::bosses($cmp);
			$used = (bool)self::rows("select 1 from company_staff_att where company_id = '$cmp' and day >= '".date('Y-m-d', strtotime("$d -7 day"))."' limit 1");
			if ($used) {
				$y = date('Y-m-d', strtotime("$d -1 day")); $r = tabel::range($cmp, $pl, $y, $d); $no = [];
				foreach ($r as $u => $p) {
					$n = $pl[$u]['name']; $s = att::hm(@$rl[$pl[$u]['pos']]['start_t']); $x = $p['days'][1]; $sum = $p['sum'];
					$at = $s === '' ? 0 : strtotime("$d $s:00") + ($s < '06:00' ? 86400 : 0); $ps = $sum['work'] || $x['l'];
					// смена басталды, белгі жоқ. Бұрын бір рет те белгілемеген адамға жазылмайды
					$ever = $at ? (bool)self::rows("select 1 from company_staff_att where company_id = '$cmp' and user_id = '$u' and day >= '".date('Y-m-d', strtotime("$d -14 day"))."' limit 1") : false;
					if ($ever && $x['st'] == 'now' && $now >= $at && $now < $at + 3 * 3600) {
						if (self::once("s:$u:$d")) self::add($cmp, [$u], 'att', function ($l) use ($s) { return [self::L($l, 'Сменаңыз басталды', 'Ваша смена началась', 'Your shift has started', 'Smenangiz boshlandi', 'Сменаңыз башталды'), self::L($l, "Басталуы $s. Келгеніңізді белгілеңіз", "Начало в $s. Отметьте приход", "It started at $s. Mark your arrival", "Boshlanishi $s. Kelganingizni belgilang", "Башталышы $s. Келгениңизди белгилеңиз")]; }, 'att');
						if ($now >= $at + 900 && self::once("m:$u:$d")) $no[] = "$n ($s)";
					}
					// кешігіп келді
					if ($x['late'] && $x['l'] && self::once('l:'.$x['l'][0]['id'])) { $lm = $x['late']; $ti = date('H:i', $x['l'][0]['in']);
						self::add($cmp, $bs, 'att', function ($l) use ($n, $lm, $ti) { return [self::L($l, "$n кешікті", "$n: опоздание", "$n was late", "$n kechikdi", "$n кечикти"), self::L($l, "Сағат $ti-де келді, $lm мин кеш", "Приход в $ti, на $lm мин позже", "Came at $ti, $lm min late", "Soat $ti da keldi, $lm daqiqa kech", "Саат $ti келди, $lm мүн кеч")]; }, "tabel:$u"); }
					// «Кеттім» ұмытылған
					foreach ([0, 1] as $i) foreach ($p['days'][$i]['l'] as $z) if ($z['miss'] && $now - $z['in'] < 2 * 86400 && self::once('o:'.$z['id'])) { $dd = $p['days'][$i]['d'];
						self::add($cmp, [$u], 'att', function ($l) use ($dd) { $t = self::day($l, $dd); return [self::L($l, 'Кеткеніңіз белгіленбеген', 'Уход не отмечен', 'You did not mark leaving', 'Ketganingiz belgilanmagan', 'Кеткениңиз белгиленген эмес'), self::L($l, "$t: өтініш жіберіп, уақытын жазыңыз", "$t: отправьте заявку с временем", "$t: send a request with the time", "$t: ariza yuborib, vaqtini yozing", "$t: арыз жөнөтүп, убактысын жазыңыз")]; }, 'reqs'); }
				}
				if ($no) self::add($cmp, $bs, 'att', function ($l) use ($no) { return [self::L($l, 'Әлі келген жоқ: ', 'Ещё не пришли: ', 'Not here yet: ', 'Hali kelmagan: ', 'Али келе элек: ').count($no), implode(', ', $no)]; }, 'health');
			}
			// мерзімі өткен тапсырма: орындаушысына бір рет
			foreach (att::tasks($cmp, $d) as $t) if (!$t['d_uid'] && $t['till'] !== '' && att::task_late($t, $d) && self::once('t:'.$t['id'].':'.($t['rep'] === '' ? $t['day'] : $d))) {
				$u = (int)$t['user_id'] ? [(int)$t['user_id']] : self::task_people($cmp, $t['pos'], $pl); $ti = $t['title']; $tl = $t['till'];
				self::add($cmp, $u, 'task', function ($l) use ($ti, $tl) { return [self::L($l, 'Тапсырманың уақыты өтті', 'Срок задачи прошёл', 'Task is overdue', 'Vazifa muddati o‘tdi', 'Тапшырманын мөөнөтү өттү'), "$ti, $tl"]; }, 'tasks');
			}
			// кешегі күннің қорытындысы: таңғы 09:00-ден кейін
			if ((int)date('G') >= 9 && $bs && self::once("d:$cmp:$d")) self::report($cmp, date('Y-m-d', strtotime("$d -1 day")), $pl, $bs);
		}
		public static function task_people($cmp, $pos, $pl = null) {
			$pl = $pl ?? att::people($cmp); $o = []; $rl = self::roles($cmp);
			foreach ($pl as $u => $p) if (((string)$pos === '' || $p['pos'] === $pos) && (int)$p['sys'] !== 6 && strpos($rl[$u] ?? 'b', 'b') === false) $o[] = $u; // курьерге тапсырма берілмейді
			return $o;
		}
		private static function report($cmp, $d, $pl, $bs) {
			// Статистика бетімен бір есеп (stats/calc.php)
			$r = mysqli_fetch_row(db::query("select sum(order_status in (1, 8, 2, 11, 3, 9, 4)), sum(if(order_status in (1, 8, 2, 11, 3, 9, 4), total, if(order_status in (6, 10), kept_sum, 0))) from retail_orders where company_id = '$cmp' and number is not null and ins_dt >= '$d 06:00:00' and ins_dt < '".date('Y-m-d', strtotime("$d +1 day"))." 06:00:00'"));
			$h = ['ok' => 0, 'late' => 0, 'miss' => 0]; foreach (tabel::range($cmp, $pl, $d, $d) as $p) { $s = $p['days'][0]['st']; $k = $s == 'shift' ? 'ok' : $s; if (isset($h[$k])) $h[$k]++; }
			$n = (int)$r[0]; $t = array_sum($h); if (!$n && !$t) return; $sum = self::money($r[1]);
			self::add($cmp, $bs, 'report', function ($l) use ($d, $n, $sum, $h, $t) {
				$b = self::L($l, "Сауда $sum, тапсырыс $n", "Продажи $sum, заказов $n", "Sales $sum, orders $n", "Savdo $sum, buyurtma $n", "Соода $sum, буйрутма $n");
				if ($t) $b .= '. '.self::L($l, "Уақытында {$h['ok']}, кешікті {$h['late']}, келмеді {$h['miss']}", "Вовремя {$h['ok']}, опоздали {$h['late']}, не пришли {$h['miss']}", "On time {$h['ok']}, late {$h['late']}, absent {$h['miss']}", "Vaqtida {$h['ok']}, kechikdi {$h['late']}, kelmadi {$h['miss']}", "Убагында {$h['ok']}, кечикти {$h['late']}, келген жок {$h['miss']}");
				return [self::L($l, self::day($l, $d).' қорытындысы', 'Итог за '.self::day($l, $d), 'Summary for '.self::day($l, $d), self::day($l, $d).' yakuni', self::day($l, $d).' жыйынтыгы'), $b];
			}, 'health');
		}

		// ---------- оқиға кезінде бірден ----------
		public static function task_new($cmp, $by, $id) {
			$t = mysqli_fetch_assoc(db::query("select * from company_staff_task where id = '".(int)$id."' and company_id = '".(int)$cmp."'")); if (!$t) return;
			$u = $t['user_id'] ? [(int)$t['user_id']] : self::task_people($cmp, $t['pos']); $ti = $t['title']; $d = $t['day']; $tl = $t['till'];
			self::add($cmp, array_diff($u, [(int)$by]), 'task', function ($l) use ($ti, $d, $tl) { return [self::L($l, 'Жаңа тапсырма', 'Новая задача', 'New task', 'Yangi vazifa', 'Жаңы тапшырма'), $ti.', '.self::day($l, $d).($tl !== '' ? ", $tl" : '')]; }, 'tasks');
		}
		public static function task_done($cmp, $uid, $name, $t, $note) {
			if (!(int)$t['ins_by'] || (int)$t['ins_by'] == (int)$uid) return; $ti = $t['title'];
			self::add($cmp, [(int)$t['ins_by']], 'task', function ($l) use ($name, $ti, $note) { return [self::L($l, 'Тапсырма орындалды', 'Задача выполнена', 'Task done', 'Vazifa bajarildi', 'Тапшырма аткарылды'), "$name: $ti".($note !== '' ? ". $note" : '')]; }, 'team');
		}
		public static function req_name($k, $l) {
			return ['off' => self::L($l, 'Демалыс күні', 'Выходной', 'Day off', 'Dam olish kuni', 'Дем алыш күнү'), 'vac' => self::L($l, 'Отпуск', 'Отпуск', 'Vacation', 'Ta’til', 'Өргүү'), 'sick' => self::L($l, 'Ауырып қалдым', 'Больничный', 'Sick leave', 'Kasallik', 'Ооруп калдым'),
				'leave' => self::L($l, 'Сұрану', 'Отпроситься', 'Leave early', 'Ruxsat so‘rash', 'Суранып кетүү'), 'fix' => self::L($l, 'Белгілеуді ұмыттым', 'Забыл отметиться', 'Forgot to mark', 'Belgilashni unutdim', 'Белгилөөнү унуттум'), 'other' => self::L($l, 'Өтініш', 'Заявление', 'Request', 'Ariza', 'Арыз')][$k] ?? '';
		}
		private static function req_when($r, $l) { return self::day($l, $r['day']).($r['till'] > $r['day'] ? ' – '.self::day($l, $r['till']) : '').($r['t_in'] !== '' ? ", {$r['t_in']}–{$r['t_out']}" : ($r['t_out'] !== '' ? ", {$r['t_out']}" : '')); }
		public static function req_new($cmp, $id, $name) {
			$r = mysqli_fetch_assoc(db::query("select * from company_staff_req where id = '".(int)$id."'")); if (!$r) return;
			self::add($cmp, self::bosses($cmp), 'req', function ($l) use ($r, $name) { return ["$name: ".self::req_name($r['kind'], $l), self::req_when($r, $l).($r['note'] !== '' ? '. '.$r['note'] : '')]; }, 'reqs');
		}
		public static function req_ans($cmp, $id) {
			$r = mysqli_fetch_assoc(db::query("select * from company_staff_req where id = '".(int)$id."'")); if (!$r || !(int)$r['st']) return; $y = (int)$r['st'] == 1;
			self::add($cmp, [(int)$r['user_id']], 'req', function ($l) use ($r, $y) { return [$y ? self::L($l, 'Өтінішіңізге рұқсат берілді', 'Заявка одобрена', 'Your request is approved', 'Arizangizga ruxsat berildi', 'Арызыңызга уруксат берилди') : self::L($l, 'Өтінішіңізге рұқсат берілмеді', 'Заявка отклонена', 'Your request is declined', 'Arizangiz rad etildi', 'Арызыңыз четке кагылды'), self::req_name($r['kind'], $l).', '.self::req_when($r, $l).($r['by_note'] !== '' ? '. '.$r['by_note'] : '')]; }, 'reqs');
		}
		// Жалақы тізіміндегі ат бойынша: берілді, аванс, бонус, штраф
		public static function pay($cmp, $kind, $name, $sum, $why = '') {
			$cmp = (int)$cmp; $n = self::e($name);
			$u = @mysqli_fetch_row(db::query("select user_id from company_staff_pay_tpl where company_id = '$cmp' and name = '$n' and arh = 0 and user_id > 0 limit 1")); if (!$u || (int)$sum <= 0) return; $s = self::money($sum);
			self::add($cmp, [(int)$u[0]], 'pay', function ($l) use ($kind, $s, $why) {
				$t = ['p' => self::L($l, 'Жалақы берілді', 'Выдана зарплата', 'Salary paid', 'Ish haqi berildi', 'Айлык берилди'), 'a' => self::L($l, 'Аванс берілді', 'Выдан аванс', 'Advance paid', 'Avans berildi', 'Аванс берилди'), 'b' => self::L($l, 'Бонус жазылды', 'Начислен бонус', 'Bonus added', 'Bonus yozildi', 'Бонус жазылды'), 'f' => self::L($l, 'Штраф жазылды', 'Записан штраф', 'Fine added', 'Jarima yozildi', 'Айып жазылды')][$kind];
				return [$t, $s.($why !== '' ? ", $why" : '')]; }, 'pay');
		}
	}
