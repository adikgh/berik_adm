<?
	// Күндік есептің есебі мен сақталуы (kassa/daily.php бетінен бөлінді, 2026-12-22): бетті ешкім ашпаса да сақтала алады.
	// Автомат сақтау (user 2026-12-22 «автомат сақтала берсін күндегісін күнде»): жұмыс күні 06:00-де жабылғанда
	// ksnap::auto() (config/core.php, kassa/cron.php) → dday::auto(). Автомат жазбаның user_id-і 0.
	include_once __DIR__.'/../opiu/lib.php';
	include_once __DIR__.'/../team/lib.php';
	include_once __DIR__.'/ksnap_lib.php';

	class dday {
		const T = 'company_daily_report';
		// сақталатын сандар (kassa/daily.php осы аттармен көрсетеді)
		public static $keys = ['sales', 'red', 'halyk', 'bank', 'nal', 'minus', 'exp', 's_exp', 'cour', 's_cour', 'rows', 'orders', 'mkt_rate', 'mkt_row', 's_mkt', 's_acc', 's_all', 's_owe', 'give_l', 'give_r', 's_give', 'left', 's_av', 's_avw'];

		// Курьердің авансы company_pnl-де: dr_av_<user id>, жүйеде жоқ адам — аты бойынша (user 2026-12-23)
		public static function av_ok($k) { return (bool)preg_match('/^dr_av_(\d{1,10}|n[0-9a-f]{8})$/', (string)$k); }
		// Жұмысшының авансы — company_staff_payout, adv = 1 (user 2026-12-23): Жалақы бетіндегі қалдықтан да өзі шегеріледі.
		// $k — жолдың кілті (dr_aw_…), аты сол күннің кестесінен табылады
		public static function aw_key($n) { return 'dr_aw_'.hash('crc32b', mb_strtolower(trim((string)$n))); }
		public static function aw_ok($k) { return (bool)preg_match('/^dr_aw_[0-9a-f]{8}$/', (string)$k); }
		public static function aw_put($cmp, $d, $vals, $uid) {
			if (!$vals || !sch::col('company_staff_payout', 'adv')) return;
			foreach (self::calc($cmp, $d)['rows'] as $x) {
				if (!isset($vals[$x['k']])) continue;
				$a = min(1000000000, (int)preg_replace('/\D/', '', (string)$vals[$x['k']]));
				if ($a === (int)$x['av']) continue;
				$n = mysqli_real_escape_string(db::$connect, $x['n']);
				db::query("delete from company_staff_payout where company_id = '".(int)$cmp."' and day = '$d' and adv = 1 and name = '$n'");
				if ($a && $a > (int)$x['av']) { require_once __DIR__.'/../config/push.php'; push::pay($cmp, 'a', $x['n'], $a - (int)$x['av']); }
				if ($a) db::query("insert into company_staff_payout (company_id, name, day, amount, adv, upd_by, ins_dt) values ('".(int)$cmp."', '$n', '$d', '$a', 1, '".(int)$uid."', '".date('Y-m-d H:i:s')."')");
			}
		}
		public static function net($x) { return $x['a'] + $x['plus'] - $x['minus']; }
		public static function tables() { rnp_table(); zpay::table(); zpay::tpl_table(); zpay::payout_table(); zpay::adj_table(); }

		// Күннің қазіргі сандары
		public static function calc($cmp, $d) {
			$cmp = (int)$cmp; $next = date('Y-m-d', strtotime("$d +1 day"));
			$lc = function ($v) { return mb_strtolower(trim((string)$v)); };

			// ---------- Касса: жалпы, RED, тапсырыс саны, курьерлер ----------
			$day = ksnap::agg($cmp, 0, $d, $next);
			$day = $day['all'] ?? ksnap::empty_day();
			$sales = (int)$day['f']['all']['total'];
			$orders = (int)$day['f']['all']['number'];
			$red = (int)$day['f']['all']['pay_red'];

			// ---------- Жұмысшылар тізімі ----------
			$tpl = zpay::tpl_get($cmp, true);
			$w_by = []; $w_uid = [];
			foreach ($tpl as $i => $t) { $w_by[$lc($t['name'])] = $t + ['ord' => $i]; if (!empty($t['user_id'])) $w_uid[(int)$t['user_id']] = $t['name']; }

			// курьерлер: сақталған күндік есеп болса — содан, болмаса тапсырыстардан (ОПиУ-дағы ереже)
			$cour = [];
			$saved = cday::day_map($cmp, $d);
			$c_names = ksnap::names(array_merge(array_keys($day['c']), array_keys($saved)));
			foreach ($day['c'] + $saved as $uid => $x) {
				$a = isset($saved[$uid]) ? (int)$saved[$uid]['salary'] : (int)$x['pay_delivery'];
				if ($a > 0) $cour[] = ['n' => (string)($w_uid[(int)$uid] ?? ($c_names[$uid] ?? '#'.$uid)), 'a' => $a, 'plus' => 0, 'minus' => 0, 'k' => 'dr_av_'.(int)$uid];
			}

			// есептелген жалақы: күндік / апталық / айлық жазбаның осы күнге тиесілі бөлігі
			$staff = [];
			$add = function ($n, $rk, $f, $v) use (&$staff, $lc) {
				$k = $lc($n).'|'.$rk;
				if (!isset($staff[$k])) $staff[$k] = ['n' => $n, 'rk' => $rk, 'a' => 0, 'plus' => 0, 'minus' => 0];
				$staff[$k][$f] += $v;
			};
			$rk_n = ['st_kitchen' => 'Повар', 'st_oper' => 'Оператор', 'st_admin' => 'Админ', 'st_agency' => 'Маркетолог', 'st_tech' => 'Тех персонал', 'st_hall' => 'Зал', 'st_other' => 'Басқада'];
			$q = db::query("select * from company_staff_pay where company_id = '$cmp' and d_from <= '$d' and d_to >= '$d' order by id asc");
			while ($q && $r = mysqli_fetch_assoc($q)) {
				$v = (int)(zpay::split($r['d_from'], $r['d_to'], $r['amount'])[$d] ?? 0);
				if (!$v) continue;
				$add((string)$r['name'] !== '' ? $r['name'] : ($rk_n[$r['row_key']] ?? $r['row_key']), $r['row_key'], 'a', $v);
			}
			$q = db::query("select * from company_staff_adj where company_id = '$cmp' and day = '$d' order by id asc");
			while ($q && $r = mysqli_fetch_assoc($q)) {
				$v = (int)$r['amount']; $f = $r['kind'] == 'f' ? 'minus' : 'plus'; $rk = (string)$r['row_key'];
				if ($rk === '') { // ОПиУ жолы жоқ — курьер
					foreach ($cour as $i => $c) if ($lc($c['n']) === $lc($r['name'])) { $cour[$i][$f] += $v; continue 2; }
					$cour[] = ['n' => $r['name'], 'a' => 0, 'plus' => $f == 'plus' ? $v : 0, 'minus' => $f == 'minus' ? $v : 0, 'k' => 'dr_av_n'.hash('crc32b', $lc($r['name']))];
					continue;
				}
				$add($r['name'], $rk, $f, $v);
			}

			// ---------- company_pnl: қолмен жазылғандар ----------
			$pnl = [];
			$q = db::query("select row_key, SUM(amount) as a from company_pnl where company_id = '$cmp' and `plan` = 0 and `day` = '$d' group by row_key");
			while ($q && $r = mysqli_fetch_assoc($q)) $pnl[$r['row_key']] = (int)$r['a'];
			$s_av = 0; foreach ($cour as $i => $c) $s_av += $cour[$i]['av'] = $pnl[$c['k']] ?? 0;
			uasort($staff, function ($a, $b) use ($w_by, $lc) { return [$w_by[$lc($a['n'])]['ord'] ?? 9999, $a['n']] <=> [$w_by[$lc($b['n'])]['ord'] ?? 9999, $b['n']]; });

			// ---------- Расход: әр жазба жеке, сосын ОПиУ-ға тікелей жазылған шығын ----------
			$exp_n = [];
			foreach (rnp_rows(rnp_types($cmp)) as $r) if (@$r['t'] == 'in' && @$r['fmt'] == 'm' && strpos($r['k'], 'st_') !== 0 && !in_array($r['k'], ['s_agg', 'invest'], true)) $exp_n[$r['k']] = $r['n'];
			$exp = []; $exp_k = [];
			if (sch::tb('company_expense')) {
				$q = db::query("select * from company_expense where company_id = '$cmp' and `day` = '$d' order by id asc");
				while ($q && $r = mysqli_fetch_assoc($q)) {
					$exp[] = ['n' => (string)$r['note'] !== '' ? $r['note'] : ($exp_n[$r['row_key']] ?? 'Расход'), 'a' => (int)$r['amount']];
					$exp_k[$r['row_key']] = ($exp_k[$r['row_key']] ?? 0) + (int)$r['amount'];
				}
			}
			foreach ($exp_n as $k => $n) {
				$v = ($pnl[$k] ?? 0) - ($exp_k[$k] ?? 0);
				if ($v > 0) $exp[] = ['n' => $n.' (ОПиУ)', 'a' => $v];
			}

			// ---------- Маркетинг: тапсырыс саны × баға. Баға жазылмаса — маркетологқа сол күні берілгені ----------
			$r = mysqli_fetch_assoc(db::query("select amount from company_pnl where company_id = '$cmp' and `plan` = 0 and row_key = 'dr_mkt' and `day` <= '$d' order by `day` desc limit 1"));
			$mkt_rate = $r ? (int)$r['amount'] : 0;

			$net = [__CLASS__, 'net'];
			$sum = function ($l) use ($net) { $s = 0; foreach ($l as $x) $s += $net($x); return $s; };

			// ---------- Жұмысшылар кестесі: есептелді, сол күні берілді, берілмеді ----------
			$rows = []; $s_paid = $mkt_paid = $s_avw = 0; $adv = sch::col('company_staff_payout', 'adv') ? 'SUM(IF(adv = 1, amount, 0))' : '0'; $has = []; $is_c = []; $c_paid = [];
			foreach ($staff as $x) if (!isset($has[$lc($x['n'])]) || $x['rk'] != 'st_agency') $has[$lc($x['n'])] = $x['rk'];
			foreach ($cour as $x) $is_c[$lc($x['n'])] = 1;
			$row = function ($n, $rk) use (&$rows, $w_by, $lc, $rk_n) {
				$k = $lc($n);
				if (!isset($rows[$k])) $rows[$k] = ['n' => $n, 's' => (isset($w_by[$k]) && $w_by[$k]['pos'] != 'courier' ? zpay::pos_name($w_by[$k]['pos']) : '') ?: ($rk_n[$rk] ?? ''), 'a' => 0, 'p' => 0, 'av' => 0, 'k' => self::aw_key($n), 'mk' => $rk == 'st_agency', 'ord' => $w_by[$k]['ord'] ?? 9999];
				return $k;
			};
			foreach ($staff as $x) { $k = $row($x['n'], $x['rk']); $rows[$k]['a'] += $net($x); }
			$q = db::query("select name, SUM(amount) as a, $adv as av from company_staff_payout where company_id = '$cmp' and day = '$d' group by name order by MIN(id)");
			while ($q && $r = mysqli_fetch_assoc($q)) {
				$k = $lc($r['name']); $a = (int)$r['a']; if (!$a) continue;
				$pos = $w_by[$k]['pos'] ?? '';
				// тек курьер болса — жалақысы «Курьерлер» жолында фактімен тұр, екінші рет алынбайды
				if (!isset($has[$k]) && ($pos == 'courier' || isset($is_c[$k]))) { $c_paid[$k] = $a; continue; }
				$rk = $has[$k] ?? zpay::pos_rk($pos);
				$k = $row($r['name'], $rk);
				$v = (int)$r['av']; $rows[$k]['p'] += $a - $v; $rows[$k]['av'] += $v; $s_avw += $v; $s_paid += $a; // аванс та берілген ақша
				if ($rows[$k]['mk']) $mkt_paid += $a;
			}
			uasort($rows, function ($a, $b) { return [$a['ord'], $a['n']] <=> [$b['ord'], $b['n']]; });
			// Маркетинг: маркетологқа нақты берілгені жазылса — сол, жазылмаса саны × баға (бұл кезде маркетолог жеке жол болмайды)
			$mkt_row = !$mkt_paid; $s_mkt = $mkt_row ? $orders * $mkt_rate : 0;
			if ($s_mkt) $rows = array_filter($rows, function ($x) { return !$x['mk']; });

			$halyk = $pnl['dr_halyk'] ?? 0; $bank = $pnl['dr_bank'] ?? 0; $nal = $pnl['dr_nal'] ?? 0; $minus = $pnl['dr_minus'] ?? 0;
			$s_exp = array_sum(array_column($exp, 'a')); $s_cour = $sum($cour);
			$s_acc = array_sum(array_column($rows, 'a')) + $s_mkt;
			$s_all = $s_paid + $s_mkt; // шегерілетіні: берілгені, аванс ішінде
			$s_owe = 0; foreach ($rows as $k => $x) $s_owe += $rows[$k]['r'] = max(0, $x['a'] - $x['p'] - $x['av']); // артық берілгені — ескі қарыз
			// Қолға беріледі: сол жақта жұмысшылар мен маркетинг, оң жақта курьерлер
			$give_l = $give_r = [];
			foreach ($rows as $x) if ($x['a'] > 0) $give_l[] = ['n' => $x['n'], 'p' => $x['p'], 'av' => $x['av'], 'r' => $x['r']];
			if ($s_mkt) $give_l[] = ['n' => t::w('Marketing', 'Маркетинг'), 'p' => 0, 'r' => $s_mkt];
			// Аванс — осы күнгі жалақының алдын ала берілген бөлігі: тек қолға берілетіннен шегеріледі, Қалдыда курьер жалақысы онсыз да толық тұр
			foreach ($cour as $x) { // реті $cour-мен бірдей
				$p = $c_paid[$lc($x['n'])] ?? 0; $r = max(0, $net($x) - $p - $x['av']);
				$give_r[] = ['n' => $x['n'], 'p' => $p, 'av' => $x['av'], 'r' => $r]; // r — «Остаток» (user 2026-12-23): аванс алса, алатын ақшасынан азаяды
			}
			$s_give = array_sum(array_column($give_l, 'r')) + array_sum(array_column($give_r, 'r'));
			$left = $sales - $red - $halyk - $bank - $s_exp - $s_cour - $s_all - $nal;

			$cur = []; foreach (self::$keys as $k) $cur[$k] = $$k;
			return $cur;
		}

		public static function save($cmp, $d, $cur, $uid) {
			db::query("CREATE TABLE IF NOT EXISTS `company_daily_report` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`day` date NOT NULL COMMENT 'жұмыс күні (06:00-ден)',
				`total` bigint(20) NOT NULL DEFAULT 0 COMMENT 'Жалпы',
				`rest` bigint(20) NOT NULL DEFAULT 0 COMMENT 'Қалды',
				`data` mediumtext NOT NULL COMMENT 'есептің барлық саны, JSON',
				`user_id` int(11) NOT NULL DEFAULT 0,
				`upd_dt` datetime NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `company_day` (`company_id`, `day`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Күндік есеп: сақталған күндер'");
			$js_d = mysqli_real_escape_string(db::$connect, json_encode($cur, JSON_UNESCAPED_UNICODE));
			return db::query("INSERT INTO company_daily_report (company_id, `day`, `total`, `rest`, `data`, user_id, upd_dt)
				VALUES ('".(int)$cmp."', '$d', '".(int)$cur['sales']."', '".(int)$cur['left']."', '$js_d', '".(int)$uid."', '".date('Y-m-d H:i:s')."')
				ON DUPLICATE KEY UPDATE `total` = VALUES(`total`), `rest` = VALUES(`rest`), `data` = VALUES(`data`), user_id = VALUES(user_id), upd_dt = VALUES(upd_dt)");
		}

		// Жабылған күндер: тапсырысы болған әр компанияның есебі сақталады.
		// Адам өзі сақтаған есепке тимейді; тек күн бітпей сақталып, содан кейін тағы тапсырыс түссе, толық күнмен ауысады.
		public static function auto($days) {
			global $company; $old = $company;
			self::tables();
			foreach ($days as $d) {
				$ids = [];
				$q = db::query("select distinct company_id from `".ksnap::T."` where day = '$d' and kind = 'f' and row_key = 'all' and branch_id = 0 and company_id > 0 and number > 0");
				while ($q && $r = mysqli_fetch_assoc($q)) $ids[] = (int)$r['company_id'];
				foreach ($ids as $cmp) {
					try {
						$company = $cmp; // zpay мамандарды ағымдағы компаниядан оқиды
						$cur = self::calc($cmp, $d); $has = null;
						if (sch::tb(self::T)) $has = mysqli_fetch_assoc(db::query("select `total`, upd_dt from company_daily_report where company_id = '$cmp' and `day` = '$d' limit 1"));
						if ($has && ($has['upd_dt'] >= date('Y-m-d', strtotime("$d +1 day")).' 06:00:00' || (int)$has['total'] === (int)$cur['sales'])) continue;
						self::save($cmp, $d, $cur, 0);
					} catch (Throwable $e) { error_log('dday: '.$e->getMessage()); }
				}
			}
			$company = $old;
		}
	}
