<?php
// Жарнама кабинеттерінен шығынды автомат алу (2026-12-21): Meta (Facebook/Instagram), TikTok Ads, Google Ads.
// Әр компанияның аккаунты мен токені базада company_ads (токен git-ке де, бетке де шықпайды).
// Күндік дерек company_ads_day-ге (платформа, валюта, курс, ₸), ал ОПиУ/РНП үшін company_pnl-ге (branch_id 0, plan 0):
//   ad_meta, ad_tiktok, ad_google — шығын ₸; ad_impr, ad_click — көрсетілім мен клик (барлық платформа қосындысы).
// Валюта ₸ болмаса — Ұлттық банк курсы (nationalbank.kz RSS, ads_fx_rate кэші), болмаса аккаунттағы қолмен курс.
// Синхрон: ads/sync.php (cron кілтімен — барлық компания; бетте — тек өз компаниясы, 2 сағатта бір рет). PHP 7.4 және 8.1.

if (!class_exists('ads')) {
	class ads {
		const META_VER = 'v25.0';   // sys_setting meta_api_ver арқылы ауыстыруға болады
		const GADS_VER = 'v26';     // sys_setting gads_api_ver
		const DUE_SEC = 7200;       // бетте автомат жаңарту аралығы
		const AUTO_DAYS = 3;        // әр синхронда соңғы N күн қайта алынады (кеше түзетілуі мүмкін)
		const FIRST_DAYS = 30;      // алғаш қосқанда

		public static function platforms() {
			return [
				'meta' => ['n' => 'Meta (Facebook / Instagram)', 'i' => 'fab fa-facebook', 'acc' => 'Жарнама аккаунтының ID (act_…)', 'tok' => 'System User токені'],
				'tiktok' => ['n' => 'TikTok Ads', 'i' => 'fab fa-tiktok', 'acc' => 'Advertiser ID', 'tok' => 'Access Token'],
				'google' => ['n' => 'Google Ads', 'i' => 'fab fa-google', 'acc' => 'Customer ID (123-456-7890)', 'tok' => 'Refresh token', 'extra' => 'MCC ID (міндетті емес)'],
			];
		}

		private static function e($s) { return mysqli_real_escape_string(db::$connect, (string)$s); }

		public static function table() {
			static $done = false;
			if ($done) return;
			$done = true;
			db::query("CREATE TABLE IF NOT EXISTS `company_ads` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`platform` varchar(10) NOT NULL COMMENT 'meta | tiktok | google',
				`account_id` varchar(64) NOT NULL DEFAULT '',
				`token` text DEFAULT NULL COMMENT 'API токені (бетке шықпайды)',
				`extra` varchar(64) DEFAULT NULL COMMENT 'Google: MCC (login-customer-id)',
				`is_on` tinyint(1) NOT NULL DEFAULT 1,
				`currency` varchar(3) DEFAULT NULL,
				`rate_manual` decimal(12,4) DEFAULT NULL COMMENT '1 валюта = ? ₸, курс табылмаса',
				`last_sync` datetime DEFAULT NULL,
				`last_ok` datetime DEFAULT NULL,
				`last_err` varchar(255) DEFAULT NULL,
				`upd_dt` datetime DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `company_platform` (`company_id`, `platform`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жарнама кабинеттері (API)'");
			db::query("CREATE TABLE IF NOT EXISTS `company_ads_day` (
				`company_id` int(11) NOT NULL,
				`platform` varchar(10) NOT NULL,
				`day` date NOT NULL,
				`spend` decimal(14,2) NOT NULL DEFAULT 0 COMMENT 'аккаунт валютасында',
				`currency` varchar(3) DEFAULT NULL,
				`rate` decimal(12,4) DEFAULT NULL,
				`spend_kzt` bigint(20) NOT NULL DEFAULT 0,
				`impr` bigint(20) NOT NULL DEFAULT 0,
				`clicks` bigint(20) NOT NULL DEFAULT 0,
				`upd_dt` datetime DEFAULT NULL,
				PRIMARY KEY (`company_id`, `platform`, `day`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Жарнама шығыны күн сайын (API)'");
			db::query("CREATE TABLE IF NOT EXISTS `ads_fx_rate` (
				`day` date NOT NULL,
				`cur` varchar(3) NOT NULL,
				`rate` decimal(12,4) NOT NULL COMMENT '1 бірлік = ? ₸ (Ұлттық банк)',
				PRIMARY KEY (`day`, `cur`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Валюта курсы (nationalbank.kz)'");
		}

		public static function accounts($cid, $only_on = false) {
			self::table();
			$out = [];
			$q = db::query("select * from company_ads where company_id = '".intval($cid)."'".($only_on ? " and is_on = 1 and account_id <> '' and token <> ''" : ""));
			while ($q && $r = mysqli_fetch_assoc($q)) $out[$r['platform']] = $r;
			return $out;
		}

		// Бетте автомат жаңарту керек пе (қосулы аккаунт бар және соңғы синхроннан 2 сағат өтті)
		public static function due($cid) {
			if (!intval($cid) || !sch::tb('company_ads')) return false; // кесте /ads/ беті алғаш ашылғанда жасалады
			foreach (self::accounts($cid, true) as $a) if (!$a['last_sync'] || strtotime($a['last_sync']) < time() - self::DUE_SEC) return true;
			return false;
		}

		public static function clean_acc($pl, $v) {
			$v = trim((string)$v);
			if ($pl == 'meta') { $v = preg_replace('/^act_/i', '', $v); return preg_replace('/\D/', '', $v); }
			if ($pl == 'google') return preg_replace('/\D/', '', $v);
			return preg_replace('/[^0-9A-Za-z_]/', '', $v);
		}

		public static function save($cid, $pl, $acc, $tok, $extra, $rate, $on) {
			self::table();
			$cid = intval($cid);
			if (!$cid || !isset(self::platforms()[$pl])) return false;
			$acc = substr(self::clean_acc($pl, $acc), 0, 64);
			$extra = substr(preg_replace('/\D/', '', (string)$extra), 0, 64);
			$rate = floatval(str_replace([' ', ','], ['', '.'], (string)$rate));
			$now = date('Y-m-d H:i:s');
			$tok = trim((string)$tok);
			$cur = mysqli_fetch_assoc(db::query("select id, account_id from company_ads where company_id = '$cid' and platform = '".self::e($pl)."'"));
			$set = "account_id = '".self::e($acc)."', extra = ".($extra !== '' ? "'".self::e($extra)."'" : "NULL").", rate_manual = ".($rate > 0 ? "'$rate'" : "NULL").", is_on = '".($on ? 1 : 0)."', upd_dt = '$now'";
			if ($tok !== '') $set .= ", token = '".self::e($tok)."'";
			// аккаунт ауысса — қайта 30 күн алынады
			if ($cur && $cur['account_id'] !== $acc) $set .= ", last_sync = NULL, last_ok = NULL, last_err = NULL, currency = NULL";
			if ($cur) db::query("update company_ads set $set where id = '".intval($cur['id'])."'");
			else db::query("insert into company_ads set company_id = '$cid', platform = '".self::e($pl)."', $set");
			return true;
		}

		// Аккаунтты ажырату: токен өшеді, бұрынғы күндік дерек ОПиУ/РНП-да қалады
		public static function remove($cid, $pl) {
			self::table();
			db::query("update company_ads set token = NULL, is_on = 0, last_err = NULL, upd_dt = '".date('Y-m-d H:i:s')."' where company_id = '".intval($cid)."' and platform = '".self::e($pl)."'");
		}

		// ---------- HTTP ----------
		private static function http($url, $headers = [], $post = null) {
			if (!function_exists('curl_init')) return [0, null, 'curl жоқ', null];
			$ch = curl_init($url);
			curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $headers]);
			if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $post); }
			$body = curl_exec($ch);
			$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
			$err = $body === false ? curl_error($ch) : '';
			curl_close($ch);
			return [$code, $body === false ? null : json_decode($body, true), $err, $body];
		}

		// Күндер аралығын N күндік бөліктерге бөледі (API шектеуі)
		private static function chunks($from, $to, $n = 30) {
			$out = [];
			for ($t = strtotime($from); $t <= strtotime($to); $t = strtotime('+'.$n.' day', $t)) {
				$e = min(strtotime('+'.($n - 1).' day', $t), strtotime($to));
				$out[] = [date('Y-m-d', $t), date('Y-m-d', $e)];
			}
			return $out;
		}

		// ---------- Meta Marketing API: act_{id}/insights, күн сайын ----------
		// Қайтарады: [rows => [day => [spend, impr, clicks]], cur => 'USD'] не ['err' => '...']
		private static function fetch_meta($a, $from, $to) {
			$ver = function_exists('sys_set') ? sys_set('meta_api_ver', self::META_VER) : self::META_VER;
			$rows = []; $cur = null;
			foreach (self::chunks($from, $to, 90) as $ch) {
				$url = 'https://graph.facebook.com/'.$ver.'/act_'.$a['account_id'].'/insights?'.http_build_query([
					'level' => 'account', 'fields' => 'spend,impressions,clicks,account_currency', 'time_increment' => 1, 'limit' => 100,
					'time_range' => json_encode(['since' => $ch[0], 'until' => $ch[1]]), 'access_token' => $a['token']]);
				for ($page = 0; $url && $page < 10; $page++) {
					list($code, $j, $err) = self::http($url);
					if (!is_array($j)) return ['err' => 'Meta жауап бермеді '.$err];
					if (isset($j['error'])) return ['err' => 'Meta: '.mb_substr((string)@$j['error']['message'], 0, 200)];
					foreach ((array)@$j['data'] as $r) {
						$d = (string)@$r['date_start'];
						if (!$d) continue;
						if (!empty($r['account_currency'])) $cur = $r['account_currency'];
						$rows[$d] = [floatval(@$r['spend']), intval(@$r['impressions']), intval(@$r['clicks'])];
					}
					$url = isset($j['paging']['next']) ? $j['paging']['next'] : null;
				}
			}
			if (!$cur) {
				list($code, $j) = self::http('https://graph.facebook.com/'.$ver.'/act_'.$a['account_id'].'?fields=currency&access_token='.urlencode($a['token']));
				if (isset($j['error'])) return ['err' => 'Meta: '.mb_substr((string)@$j['error']['message'], 0, 200)];
				$cur = @$j['currency'];
			}
			return ['rows' => $rows, 'cur' => $cur];
		}

		// ---------- TikTok Business API v1.3: report/integrated/get, advertiser деңгейі, күн сайын ----------
		private static function fetch_tiktok($a, $from, $to) {
			$base = 'https://business-api.tiktok.com/open_api/v1.3/';
			$h = ['Access-Token: '.$a['token']];
			list($code, $j, $err) = self::http($base.'advertiser/info/?'.http_build_query(['advertiser_ids' => json_encode([(string)$a['account_id']]), 'fields' => json_encode(['currency'])]), $h);
			if (!is_array($j)) return ['err' => 'TikTok жауап бермеді '.$err];
			if (intval(@$j['code']) !== 0) return ['err' => 'TikTok: '.mb_substr((string)@$j['message'], 0, 200)];
			$cur = @$j['data']['list'][0]['currency'];
			$rows = [];
			foreach (self::chunks($from, $to, 30) as $ch) {
				for ($p = 1; $p <= 5; $p++) {
					list($code, $j, $err) = self::http($base.'report/integrated/get/?'.http_build_query([
						'advertiser_id' => $a['account_id'], 'report_type' => 'BASIC', 'data_level' => 'AUCTION_ADVERTISER',
						'dimensions' => json_encode(['advertiser_id', 'stat_time_day']), 'metrics' => json_encode(['spend', 'impressions', 'clicks']),
						'start_date' => $ch[0], 'end_date' => $ch[1], 'page' => $p, 'page_size' => 100]), $h);
					if (!is_array($j)) return ['err' => 'TikTok жауап бермеді '.$err];
					if (intval(@$j['code']) !== 0) return ['err' => 'TikTok: '.mb_substr((string)@$j['message'], 0, 200)];
					foreach ((array)@$j['data']['list'] as $r) {
						$d = substr((string)@$r['dimensions']['stat_time_day'], 0, 10);
						if (!$d) continue;
						$m = (array)@$r['metrics'];
						$rows[$d] = [floatval(@$m['spend']), intval(@$m['impressions']), intval(@$m['clicks'])];
					}
					if ($p >= intval(@$j['data']['page_info']['total_page'])) break;
				}
			}
			return ['rows' => $rows, 'cur' => $cur];
		}

		// ---------- Google Ads API: googleAds:search (GAQL), customer деңгейі, күн сайын ----------
		// Ортақ кілттер sys_setting: gads_dev_token, gads_client_id, gads_client_secret. Компанияда: customer id + refresh token (+ MCC).
		private static function fetch_google($a, $from, $to) {
			$dev = sys_set('gads_dev_token'); $cl = sys_set('gads_client_id'); $sec = sys_set('gads_client_secret');
			if ($dev === '' || $cl === '' || $sec === '') return ['err' => 'Google: ортақ кілттер (developer token, OAuth client) жүйеде енгізілмеген'];
			list($code, $j, $err) = self::http('https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'],
				http_build_query(['grant_type' => 'refresh_token', 'refresh_token' => $a['token'], 'client_id' => $cl, 'client_secret' => $sec]));
			if (empty($j['access_token'])) return ['err' => 'Google токен: '.mb_substr((string)(@$j['error_description'] ?: @$j['error'] ?: $err), 0, 200)];
			$ver = sys_set('gads_api_ver', self::GADS_VER);
			$h = ['Authorization: Bearer '.$j['access_token'], 'developer-token: '.$dev, 'Content-Type: application/json'];
			if (!empty($a['extra'])) $h[] = 'login-customer-id: '.$a['extra'];
			$q = "SELECT segments.date, metrics.cost_micros, metrics.impressions, metrics.clicks, customer.currency_code FROM customer WHERE segments.date BETWEEN '$from' AND '$to'";
			$rows = []; $cur = null; $tok = null;
			for ($p = 0; $p < 10; $p++) {
				$body = ['query' => $q];
				if ($tok) $body['pageToken'] = $tok;
				list($code, $j, $err) = self::http('https://googleads.googleapis.com/'.$ver.'/customers/'.$a['account_id'].'/googleAds:search', $h, json_encode($body));
				if (!is_array($j)) return ['err' => 'Google жауап бермеді '.$err];
				if (isset($j['error'])) {
					$m = (string)@$j['error']['message'];
					$det = @$j['error']['details'][0]['errors'][0]['message'];
					return ['err' => 'Google: '.mb_substr($det ? $det : $m, 0, 200)];
				}
				foreach ((array)@$j['results'] as $r) {
					$d = (string)@$r['segments']['date'];
					if (!$d) continue;
					if (!empty($r['customer']['currencyCode'])) $cur = $r['customer']['currencyCode'];
					$m = (array)@$r['metrics'];
					$rows[$d] = [floatval(@$m['costMicros']) / 1000000, intval(@$m['impressions']), intval(@$m['clicks'])];
				}
				$tok = @$j['nextPageToken'];
				if (!$tok) break;
			}
			return ['rows' => $rows, 'cur' => $cur];
		}

		// ---------- Валюта курсы ----------
		// Ұлттық банк: https://nationalbank.kz/rss/get_rates.cfm?fdate=DD.MM.YYYY (1 бірлік = ? ₸, quant ескеріледі)
		public static function rate($cur, $day, $manual = null) {
			$cur = strtoupper((string)$cur);
			if ($cur === '' || $cur === 'KZT') return 1.0;
			self::table();
			$c = self::e($cur); $d = self::e($day);
			$r = mysqli_fetch_assoc(db::query("select rate from ads_fx_rate where `day` = '$d' and cur = '$c'"));
			if ($r) return floatval($r['rate']);
			static $tried = [];
			if (!isset($tried[$day]) && $day <= date('Y-m-d')) {
				$tried[$day] = 1;
				list($code, $j, $err, $raw) = self::http('https://nationalbank.kz/rss/get_rates.cfm?fdate='.date('d.m.Y', strtotime($day)));
				if ($raw && function_exists('simplexml_load_string')) {
					$x = @simplexml_load_string($raw);
					if ($x) foreach ($x->item as $it) {
						$k = strtoupper(trim((string)$it->title)); $v = floatval(str_replace(',', '.', (string)$it->description)); $qn = max(1, intval((string)$it->quant));
						if ($k && $v > 0) db::query("insert ignore into ads_fx_rate (`day`, cur, rate) values ('$d', '".self::e($k)."', '".round($v / $qn, 4)."')");
					}
					$r = mysqli_fetch_assoc(db::query("select rate from ads_fx_rate where `day` = '$d' and cur = '$c'"));
					if ($r) return floatval($r['rate']);
				}
			}
			if (floatval($manual) > 0) return floatval($manual);
			// соңғы белгілі курс
			$r = mysqli_fetch_assoc(db::query("select rate from ads_fx_rate where cur = '$c' and `day` <= '$d' order by `day` desc limit 1"));
			return $r ? floatval($r['rate']) : 0.0;
		}

		// ---------- Синхрон ----------
		// Бір компанияның бір аккаунты: $from..$to күндері қайта жазылады. Қайтарады ['ok' => 1, 'days' => N, 'sum' => ₸] не ['err' => ...]
		public static function sync_one($a, $from = null, $to = null) {
			self::table();
			$cid = intval($a['company_id']); $pl = $a['platform'];
			$to = $to ?: date('Y-m-d');
			$from = $from ?: date('Y-m-d', strtotime('-'.(($a['last_ok'] ? self::AUTO_DAYS : self::FIRST_DAYS) - 1).' day', strtotime($to)));
			$now = date('Y-m-d H:i:s');
			$id = intval($a['id']);
			if ($a['account_id'] === '' || (string)$a['token'] === '') return ['err' => 'Аккаунт не токен жоқ'];
			if ($pl == 'meta') $res = self::fetch_meta($a, $from, $to);
			elseif ($pl == 'tiktok') $res = self::fetch_tiktok($a, $from, $to);
			elseif ($pl == 'google') $res = self::fetch_google($a, $from, $to);
			else $res = ['err' => 'Белгісіз платформа'];
			if (isset($res['err'])) {
				db::query("update company_ads set last_sync = '$now', last_err = '".self::e(mb_substr($res['err'], 0, 250))."' where id = '$id'");
				return $res;
			}
			$cur = strtoupper((string)($res['cur'] ?: $a['currency'] ?: 'KZT'));
			$sum = 0; $miss = 0;
			$pc = self::e($pl); $cc = self::e($cur);
			for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) {
				$d = date('Y-m-d', $t);
				$x = isset($res['rows'][$d]) ? $res['rows'][$d] : [0, 0, 0];
				$rate = $x[0] > 0 ? self::rate($cur, $d, $a['rate_manual']) : 1.0;
				if ($x[0] > 0 && $rate <= 0) { $miss++; continue; } // курс жоқ: бұл күн жазылмайды
				$kzt = intval(round($x[0] * $rate));
				$sum += $kzt;
				db::query("insert into company_ads_day (company_id, platform, `day`, spend, currency, rate, spend_kzt, impr, clicks, upd_dt)
					values ('$cid', '$pc', '$d', '".round($x[0], 2)."', '$cc', '".round($rate, 4)."', '$kzt', '".intval($x[1])."', '".intval($x[2])."', '$now')
					on duplicate key update spend = values(spend), currency = values(currency), rate = values(rate), spend_kzt = values(spend_kzt), impr = values(impr), clicks = values(clicks), upd_dt = values(upd_dt)");
			}
			self::to_pnl($cid, $from, $to);
			$err = $miss ? "$cur курсы табылмады ($miss күн): аккаунтқа қолмен курс жазыңыз" : null;
			db::query("update company_ads set last_sync = '$now', last_ok = '$now', currency = '$cc', last_err = ".($err ? "'".self::e($err)."'" : "NULL")." where id = '$id'");
			return ['ok' => 1, 'sum' => $sum, 'cur' => $cur, 'from' => $from, 'to' => $to, 'warn' => $err];
		}

		// company_ads_day → company_pnl (ОПиУ/РНП): ad_meta/ad_tiktok/ad_google (₸), ad_impr, ad_click
		public static function to_pnl($cid, $from, $to) {
			$cid = intval($cid);
			if (function_exists('rnp_table')) rnp_table();
			$has_b = mysqli_num_rows(db::query("SHOW COLUMNS FROM `company_pnl` LIKE 'branch_id'")) > 0;
			$keys = "'ad_meta', 'ad_tiktok', 'ad_google', 'ad_impr', 'ad_click'";
			db::query("delete from company_pnl where company_id = '$cid' and `plan` = 0 and `day` >= '".self::e($from)."' and `day` <= '".self::e($to)."' and row_key in ($keys)".($has_b ? " and branch_id = 0" : ""));
			$now = date('Y-m-d H:i:s');
			$vals = [];
			$q = db::query("select `day`, platform, spend_kzt, impr, clicks from company_ads_day where company_id = '$cid' and `day` >= '".self::e($from)."' and `day` <= '".self::e($to)."'");
			$agg = [];
			while ($q && $r = mysqli_fetch_assoc($q)) {
				$d = $r['day'];
				if (intval($r['spend_kzt'])) $agg[$d]['ad_'.$r['platform']] = intval(@$agg[$d]['ad_'.$r['platform']]) + intval($r['spend_kzt']);
				$agg[$d]['ad_impr'] = intval(@$agg[$d]['ad_impr']) + intval($r['impr']);
				$agg[$d]['ad_click'] = intval(@$agg[$d]['ad_click']) + intval($r['clicks']);
			}
			foreach ($agg as $d => $x) foreach ($x as $k => $v) if ($v) $vals[] = "('$cid', '$d', 0, '$k', '$v', '$now')";
			foreach (array_chunk($vals, 200) as $ch) db::query("insert into company_pnl (company_id, `day`, `plan`, row_key, amount, upd_dt) values ".implode(', ', $ch)."
				on duplicate key update amount = values(amount), upd_dt = values(upd_dt)");
		}

		// Компанияның барлық қосулы аккаунты
		public static function sync_company($cid, $from = null, $to = null) {
			$out = [];
			foreach (self::accounts($cid, true) as $pl => $a) $out[$pl] = self::sync_one($a, $from, $to);
			return $out;
		}
	}
}
