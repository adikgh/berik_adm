<? include "../config/core.php";
	include "../opiu/lib.php";
	include_once "../team/lib.php";
	include_once "ksnap_lib.php";

	// Күндік есеп (user 2026-12-22): дәптерге қолмен жазылатын күн есебінің дәл өзі.
	//   Жалпы − RED − Халық − Басқа банк − Расход − Курьерлер − Жұмысшылар − Нал = Қалды.
	// Жұмысшылар (user 2026-12-22): повар, оператор, тех, маркетинг бәрі бір кестеде: Есептелді | Берілді | Берілмеді. Курьерлер — бөлек бөлім.
	// Төменде «Қолға беріледі» (user 2026-12-22, дәптердің төменгі бөлігі): барлық адам бірге, есептелгені − сол күні берілгені, соңында Шегерім.
	// Жалақы (user 2026-12-22): есептелген емес, сол күні нақты «Берілді» деп жазылған сома (company_staff_payout) шегеріледі.
	//   Курьер — фактімен (тапсырыстардан), Маркетинг — маркетологқа берілгені, жазылмаса саны × баға. Бұл екеуі толық берілген болып саналады.
	// Бәрі базадан: Касса (ksnap), Расход (company_expense), Жалақы (company_staff_pay / _adj / _payout), курьер — фактімен.
	// Расход осы беттен де жазылады: «+ Қосу» шапкадағы Расход терезесін ашық тұрған күнге ашады (user 2026-12-22).
	// Қолмен тек 5 сан жазылады, company_pnl-де dr_ кілтімен сақталады (ОПиУ қосындыларына кірмейді):
	//   dr_nal — Нал (user 2026-12-22: Қалдының үстінде, Қалды ең соңында),
	//   dr_bank — Басқа банк (Халықтан бөлек, user 2026-12-22),
	//   dr_halyk — Халық (банк), dr_minus — соңындағы шегерім, dr_mkt — бір тапсырысқа маркетинг бағасы (келесі күндерге өзі өтеді).
	// Сақтау (user 2026-12-22): сол сәттегі барлық сан company_daily_report-қа жазылады (бір күнге бір есеп, қайта сақтаса ауысады).
	//   Сақталған күн ашылғанда сол бекітілген сандар тұрады (тек қарау), ?live=1 — қазіргі дерек, өзгертуге болады. Астында «Тарих».
	if (!$user_id) { header('location: /'); exit(); }
	$cmp = (int)$company;
	// жалақы көрінеді, сондықтан тек Бастық (Жалақы бетіндегі ереже)
	if (!$cmp || zpay::shift_can($cmp, $user_id, @$user_right['positions_id']) !== true) { header('location: /kassa/'); exit(); }
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

	rnp_table(); zpay::table(); zpay::tpl_table(); zpay::payout_table(); zpay::adj_table();
	$has_b = rnp_col_ok('company_pnl', 'branch_id');
	$today = date('Y-m-d', time() - 6 * 3600); // жұмыс күні 06:00-ден
	$d = (string)@$_GET['d'];
	if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) || date('Y-m-d', strtotime($d)) !== $d || $d > $today) $d = $today;
	$next = date('Y-m-d', strtotime("$d +1 day"));

	// ---------- Сақтау ----------
	$self = '/kassa/daily.php?d='.$d; $do_save = false;
	if ($_SERVER['REQUEST_METHOD'] == 'POST') {
		$k = (string)@$_POST['k']; $keys = ['dr_halyk', 'dr_bank', 'dr_nal', 'dr_minus', 'dr_mkt'];
		$put = function ($k, $v) use ($cmp, $d, $has_b, $user_id) {
			$v = min(1000000000, (int)preg_replace('/\D/', '', (string)$v));
			db::query("INSERT INTO company_pnl (company_id, ".($has_b ? "branch_id, " : "")."`day`, `plan`, row_key, amount, upd_by, upd_dt)
				VALUES ('$cmp', ".($has_b ? "0, " : "")."'$d', 0, '$k', '$v', '".(int)$user_id."', '".date('Y-m-d H:i:s')."')
				ON DUPLICATE KEY UPDATE amount = VALUES(amount), upd_by = VALUES(upd_by), upd_dt = VALUES(upd_dt)");
		};
		$ok = hash_equals($_SESSION['csrf'], (string)@$_POST['csrf']);
		if ($ok && $k === 'save') { // өрісте жазылып, әлі жіберілмеген сан да кіреді
			foreach ($keys as $x) if (isset($_POST[$x]) && $_POST[$x] !== '-') $put($x, $_POST[$x]);
			$do_save = true; // сандар төменде есептелген соң сақталады
		} elseif ($ok && $k === 'del') {
			if (sch::tb('company_daily_report')) db::query("delete from company_daily_report where company_id = '$cmp' and id = '".(int)@$_POST['id']."'");
			header('location: '.$self); exit();
		} else {
			if ($ok && in_array($k, $keys, true)) $put($k, @$_POST['v']);
			header('location: '.$self.(isset($_GET['live']) ? '&live=1' : '')); exit();
		}
	}

	$sp = function ($v) { return number_format((int)$v, 0, '', ' '); };
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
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
		if ($a > 0) $cour[] = ['n' => (string)($w_uid[(int)$uid] ?? ($c_names[$uid] ?? '#'.$uid)), 'a' => $a, 'plus' => 0, 'minus' => 0];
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
			$cour[] = ['n' => $r['name'], 'a' => 0, 'plus' => $f == 'plus' ? $v : 0, 'minus' => $f == 'minus' ? $v : 0];
			continue;
		}
		$add($r['name'], $rk, $f, $v);
	}

	// ---------- company_pnl: қолмен жазылғандар ----------
	$pnl = [];
	$q = db::query("select row_key, SUM(amount) as a from company_pnl where company_id = '$cmp' and `plan` = 0 and `day` = '$d' group by row_key");
	while ($q && $r = mysqli_fetch_assoc($q)) $pnl[$r['row_key']] = (int)$r['a'];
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

	$net = function ($x) { return $x['a'] + $x['plus'] - $x['minus']; };
	$sum = function ($l) use ($net) { $s = 0; foreach ($l as $x) $s += $net($x); return $s; };

	// ---------- Жұмысшылар кестесі: есептелді, сол күні берілді, берілмеді ----------
	$rows = []; $s_paid = $mkt_paid = 0; $has = []; $is_c = []; $c_paid = [];
	foreach ($staff as $x) if (!isset($has[$lc($x['n'])]) || $x['rk'] != 'st_agency') $has[$lc($x['n'])] = $x['rk'];
	foreach ($cour as $x) $is_c[$lc($x['n'])] = 1;
	$row = function ($n, $rk) use (&$rows, $w_by, $lc, $rk_n) {
		$k = $lc($n);
		if (!isset($rows[$k])) $rows[$k] = ['n' => $n, 's' => (isset($w_by[$k]) && $w_by[$k]['pos'] != 'courier' ? zpay::pos_name($w_by[$k]['pos']) : '') ?: ($rk_n[$rk] ?? ''), 'a' => 0, 'p' => 0, 'mk' => $rk == 'st_agency', 'ord' => $w_by[$k]['ord'] ?? 9999];
		return $k;
	};
	foreach ($staff as $x) { $k = $row($x['n'], $x['rk']); $rows[$k]['a'] += $net($x); }
	$q = db::query("select name, SUM(amount) as a from company_staff_payout where company_id = '$cmp' and day = '$d' group by name order by MIN(id)");
	while ($q && $r = mysqli_fetch_assoc($q)) {
		$k = $lc($r['name']); $a = (int)$r['a']; if (!$a) continue;
		$pos = $w_by[$k]['pos'] ?? '';
		// тек курьер болса — жалақысы «Курьерлер» жолында фактімен тұр, екінші рет алынбайды
		if (!isset($has[$k]) && ($pos == 'courier' || isset($is_c[$k]))) { $c_paid[$k] = $a; continue; }
		$rk = $has[$k] ?? zpay::pos_rk($pos);
		$k = $row($r['name'], $rk);
		$rows[$k]['p'] += $a; $s_paid += $a;
		if ($rows[$k]['mk']) $mkt_paid += $a;
	}
	uasort($rows, function ($a, $b) { return [$a['ord'], $a['n']] <=> [$b['ord'], $b['n']]; });
	// Маркетинг: маркетологқа нақты берілгені жазылса — сол, жазылмаса саны × баға (бұл кезде маркетолог жеке жол болмайды)
	$mkt_row = !$mkt_paid; $s_mkt = $mkt_row ? $orders * $mkt_rate : 0;
	if ($s_mkt) $rows = array_filter($rows, function ($x) { return !$x['mk']; });

	$halyk = $pnl['dr_halyk'] ?? 0; $bank = $pnl['dr_bank'] ?? 0; $nal = $pnl['dr_nal'] ?? 0; $minus = $pnl['dr_minus'] ?? 0;
	$s_exp = array_sum(array_column($exp, 'a')); $s_cour = $sum($cour);
	$s_acc = array_sum(array_column($rows, 'a')) + $s_mkt;
	$s_all = $s_paid + $s_mkt; // шегерілетіні: берілгені
	$s_owe = 0; foreach ($rows as $k => $x) $s_owe += $rows[$k]['r'] = max(0, $x['a'] - $x['p']); // артық берілгені — ескі қарыз
	// Қолға беріледі: сол жақта жұмысшылар мен маркетинг, оң жақта курьерлер
	$give_l = $give_r = [];
	foreach ($rows as $x) if ($x['a'] > 0) $give_l[] = ['n' => $x['n'], 'p' => $x['p'], 'r' => $x['r']];
	if ($s_mkt) $give_l[] = ['n' => t::w('Marketing', 'Маркетинг'), 'p' => 0, 'r' => $s_mkt];
	foreach ($cour as $x) { $p = $c_paid[$lc($x['n'])] ?? 0; $give_r[] = ['n' => $x['n'], 'p' => $p, 'r' => max(0, $net($x) - $p)]; }
	$s_give = array_sum(array_column($give_l, 'r')) + array_sum(array_column($give_r, 'r'));
	$left = $sales - $red - $halyk - $bank - $s_exp - $s_cour - $s_all - $nal;

	// ---------- Сақталған есеп ----------
	$cur = [];
	foreach (['sales', 'red', 'halyk', 'bank', 'nal', 'minus', 'exp', 's_exp', 'cour', 's_cour', 'rows', 'orders', 'mkt_rate', 'mkt_row', 's_mkt', 's_acc', 's_all', 's_owe', 'give_l', 'give_r', 's_give', 'left'] as $k) $cur[$k] = $$k;
	if ($do_save) {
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
		db::query("INSERT INTO company_daily_report (company_id, `day`, `total`, `rest`, `data`, user_id, upd_dt)
			VALUES ('$cmp', '$d', '".(int)$sales."', '".(int)$left."', '$js_d', '".(int)$user_id."', '".date('Y-m-d H:i:s')."')
			ON DUPLICATE KEY UPDATE `total` = VALUES(`total`), `rest` = VALUES(`rest`), `data` = VALUES(`data`), user_id = VALUES(user_id), upd_dt = VALUES(upd_dt)");
		header('location: '.$self); exit();
	}
	$hist = []; $snap = null; $changed = false;
	if (sch::tb('company_daily_report')) {
		$q = db::query("select r.id, r.`day`, r.`total`, r.`rest`, r.upd_dt, u.name uname from company_daily_report r left join `user` u on u.id = r.user_id where r.company_id = '$cmp' order by r.`day` desc limit 60");
		while ($q && $r = mysqli_fetch_assoc($q)) $hist[] = $r;
		$q = db::query("select r.*, u.name uname from company_daily_report r left join `user` u on u.id = r.user_id where r.company_id = '$cmp' and r.`day` = '$d' limit 1");
		$snap = $q ? mysqli_fetch_assoc($q) : null;
	}
	$is_snap = false;
	if ($snap && is_array($x = json_decode($snap['data'], true))) {
		foreach (['sales', 'red', 'halyk', 'bank', 'nal', 'minus', 's_exp', 's_cour', 's_all', 's_give', 'left'] as $k) if ((int)@$x[$k] !== (int)$cur[$k]) $changed = true;
		if (!isset($_GET['live'])) { $is_snap = true; foreach ($cur as $k => $v) if (isset($x[$k])) $$k = $x[$k]; }
	} else $snap = null;

	$m_low = ['', 'қаңтар', 'ақпан', 'наурыз', 'сәуір', 'мамыр', 'маусым', 'шілде', 'тамыз', 'қыркүйек', 'қазан', 'қараша', 'желтоқсан'];
	$title = (int)date('j', strtotime($d)).' '.$m_low[(int)date('n', strtotime($d))].' '.substr($d, 0, 4).($d == $today ? ' · '.t::w('today', 'бүгін') : '');

	// қолмен жазылатын сан: өзгерте салысымен сақталады
	$inp = function ($k, $v, $label) use ($sp, $h, $self, $snap, $is_snap) {
		if ($is_snap) return '<b>'.$sp($v).'</b>'; // сақталған есеп — тек қарау
		return '<form class="dr_f" method="post" action="'.$self.($snap ? '&live=1' : '').'" data-ajx=".dr_page"><input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'"><input type="hidden" name="k" value="'.$k.'">'
			.'<input class="dr_inp" type="text" inputmode="numeric" autocomplete="off" name="v" aria-label="'.$h($label).'" placeholder="0" value="'.($v ? $sp($v) : '').'" onchange="this.form.requestSubmit()"></form>';
	};
	// Жұмысшылар кестесінің жолы. $n — дайын HTML
	$tr = function ($n, $a, $p, $r, $cls = '') use ($sp) {
		return '<tr'.($cls ? ' class="'.$cls.'"' : '').'><td>'.$n.'</td><td>'.$sp($a).'</td><td>'.$sp($p).'</td><td>'.$sp($r).'</td></tr>';
	};

	$when = function ($dt) use ($m_low) { $t = strtotime($dt); return (int)date('j', $t).' '.$m_low[(int)date('n', $t)].' '.date('H:i', $t); };
	$give = function ($l) use ($sp, $h) {
		$o = ''; foreach ($l as $x) $o .= '<div class="dr_r"><span>'.$h($x['n']).($x['p'] ? ' <em>'.t::w('paid', 'берілді').' '.$sp($x['p']).'</em>' : '').'</span><b>'.$sp($x['r']).'</b></div>';
		return $o;
	};

	// site setting
	$menu_name = 'daily';
	$page_name = 'Күндік есеп';
	$page_key = 'Daily report';
	$css = ['stats', 'daily'];
	$js = ['st_pick'];
	$qa_on = 1; // Расход терезесі (qa_pop) шапкада «+ Қосу» жоқ кезде де керек
?>
<? include "../block/header.php"; ?>

	<div class="bl_c st_page dr_page" data-ajx-nav=".dr_page" data-qa-live>

		<div class="st_bar">
			<div class="st_nav">
				<a class="st_nav_b" href="?d=<?=date('Y-m-d', strtotime("$d -1 day"))?>" aria-label="Алдыңғы күн"><i class="far fa-chevron-left"></i></a>
				<div class="st_nav_t" data-pick="1" data-mode="d" data-d="<?=$d?>" data-today="<?=$today?>" data-url="?d={d}"><?=$title?></div>
				<? if ($next <= $today): ?><a class="st_nav_b" href="?d=<?=$next?>" aria-label="Келесі күн"><i class="far fa-chevron-right"></i></a><? else: ?><span class="st_nav_b dr_off"><i class="far fa-chevron-right"></i></span><? endif ?>
			</div>
			<? if ($snap): ?><div class="st_seg">
				<a class="st_seg_i<?=$is_snap ? ' st_seg_act' : ''?>" href="?d=<?=$d?>"><?=t::w('Saved', 'Сақталған')?></a>
				<a class="st_seg_i<?=$is_snap ? '' : ' st_seg_act'?>" href="?d=<?=$d?>&live=1">Live</a>
			</div><? endif ?>
			<? if (!$is_snap): ?><form class="dr_save" method="post" action="<?=$self?>" data-ajx=".dr_page">
				<input type="hidden" name="csrf" value="<?=$h($_SESSION['csrf'])?>"><input type="hidden" name="k" value="save">
				<? foreach (['dr_halyk', 'dr_bank', 'dr_nal', 'dr_minus', 'dr_mkt'] as $k): ?><input type="hidden" name="<?=$k?>" value="-"><? endforeach ?>
				<button type="submit" class="dr_go" onclick="var f = this.form; $('.dr_f').each(function () { var v = this.elements.v; if (v.value !== v.defaultValue) f.elements[this.elements.k.value].value = v.value || '0' })"><i class="far fa-check"></i> <?=$snap ? t::w('Save again', 'Қайта сақтау') : t::w('Save', 'Сақтау')?></button>
			</form><? endif ?>
			<? if ($hist): ?><a class="dr_hl" href="#dr_hist"><i class="far fa-history"></i> <?=t::w('History', 'Тарих')?></a><? endif ?>
		</div>
		<? if ($snap): ?><div class="dr_note"><?=t::w('Saved', 'Сақталған')?>: <?=$when($snap['upd_dt'])?><?=(string)$snap['uname'] !== '' ? ', '.$h($snap['uname']) : ''?>.
			<? if ($changed): ?><b><?=t::w('Changed after saving', 'Содан кейін деректер өзгерді')?>: <?=t::w('Left', 'Қалды')?> <?=$is_snap ? t::w('now', 'қазір').' '.$sp($cur['left']) : t::w('in saved', 'сақталғанда').' '.$sp($snap['rest'])?>.</b><? endif ?></div><? endif ?>

		<div class="dr_grid">
			<div class="st_card">
				<div class="st_card_h"><?=t::w('Day total', 'Күн қорытындысы')?></div>
				<div class="dr_r dr_top"><span><?=t::w('Total', 'Жалпы')?></span><b><?=$sp($sales)?></b></div>
				<div class="dr_r"><span>RED</span><b><?=$sp($red)?></b></div>
				<div class="dr_r"><span>Халық</span><?=$inp('dr_halyk', $halyk, 'Халық')?></div>
				<div class="dr_r"><span>Басқа банк</span><?=$inp('dr_bank', $bank, 'Басқа банк')?></div>
				<div class="dr_r"><span><?=t::w('Expense', 'Расход')?> <? if (!$is_snap): ?><button type="button" class="dr_btn" data-qa-exp="<?=$d?>"><i class="far fa-plus"></i> <?=t::w('Add', 'Қосу')?></button><? endif ?></span><b><?=$sp($s_exp)?></b></div>
				<? if ($exp): ?><div class="dr_exp"><? foreach ($exp as $x): ?><div><span><?=$h($x['n'])?></span><span><?=$sp($x['a'])?></span></div><? endforeach ?></div><? endif ?>
				<div class="dr_r"><span><?=t::w('Couriers', 'Курьерлер')?></span><b><?=$sp($s_cour)?></b></div>
				<div class="dr_r"><span><?=t::w('Staff', 'Жұмысшылар')?> <em><?=t::w('paid', 'берілді')?></em></span><b><?=$sp($s_all)?></b></div>
				<div class="dr_r"><span>Нал</span><?=$inp('dr_nal', $nal, 'Нал')?></div>
				<div class="dr_r dr_res"><span><?=t::w('Left', 'Қалды')?></span><b class="<?=$left < 0 ? 'dr_neg' : ''?>"><?=$sp($left)?></b></div>
			</div>

			<div class="st_card">
				<div class="st_card_h"><?=t::w('Couriers', 'Курьерлер')?></div>
				<table class="dr_tb">
					<tbody><? foreach ($cour as $x): ?><tr><td><?=$h($x['n'])?></td><td><?=$sp($net($x))?></td></tr><? endforeach ?></tbody>
					<tfoot><tr><td><?=t::w('All', 'Барлығы')?></td><td><?=$sp($s_cour)?></td></tr></tfoot>
				</table>
			</div>

			<div class="st_card">
				<div class="st_card_h"><?=t::w('Staff', 'Жұмысшылар')?></div>
				<table class="dr_tb">
					<thead><tr><th></th><th><?=t::w('Accrued', 'Есептелді')?></th><th><?=t::w('Paid out', 'Берілді')?></th><th><?=t::w('Not paid', 'Берілмеді')?></th></tr></thead>
					<tbody>
						<? foreach ($rows as $x) echo $tr($h($x['n']).($x['s'] !== '' ? ' <em>'.$h($x['s']).'</em>' : ''), $x['a'], $x['p'], $x['r']); ?>
						<? if ($mkt_row) echo $tr('<div class="dr_mk">'.t::w('Marketing', 'Маркетинг').' <em>'.$orders.' ×</em> '.$inp('dr_mkt', $mkt_rate, 'Бір тапсырысқа маркетинг бағасы').'</div>', $s_mkt, $s_mkt, 0); ?>
					</tbody>
					<tfoot><?=$tr(t::w('All', 'Барлығы'), $s_acc, $s_all, $s_owe)?></tfoot>
				</table>
			</div>
		</div>

		<div class="st_card">
			<div class="st_card_h"><?=t::w('To pay out', 'Қолға беріледі')?> <span class="st_card_hs"><?=t::w('Accrued minus paid that day', 'Есептелгені − сол күні берілгені')?></span></div>
			<? if ($give_l || $give_r): ?><div class="dr_two"><div><?=$give($give_l)?></div><div><?=$give($give_r)?></div></div><? else: ?><div class="dr_no"><?=t::w('No records for this day', 'Бұл күнге жазба жоқ')?></div><? endif ?>
			<div class="dr_end">
				<div class="dr_r"><span><?=t::w('All', 'Барлығы')?></span><b><?=$sp($s_give)?></b></div>
				<div class="dr_r"><span><?=t::w('Deduction', 'Шегерім')?></span><?=$inp('dr_minus', $minus, 'Шегерім')?></div>
				<div class="dr_r dr_res"><span><?=t::w('Payout left', 'Берілетін қалдық')?></span><b class="<?=$s_give < $minus ? 'dr_neg' : ''?>"><?=$sp($s_give - $minus)?></b></div>
			</div>
		</div>

		<? if ($hist): ?><div class="st_card dr_hist" id="dr_hist">
			<div class="st_card_h"><?=t::w('History', 'Тарих')?> <span class="st_card_hs"><?=t::w('Saved reports', 'Сақталған есептер')?></span></div>
			<table class="dr_tb">
				<thead><tr><th></th><th><?=t::w('Total', 'Жалпы')?></th><th><?=t::w('Left', 'Қалды')?></th><th></th></tr></thead>
				<tbody><? foreach ($hist as $x): $t = strtotime($x['day']); ?>
					<tr<?=$x['day'] == $d ? ' class="dr_on"' : ''?>><td><a href="?d=<?=$x['day']?>"><?=(int)date('j', $t).' '.$m_low[(int)date('n', $t)].' '.date('Y', $t)?></a> <em><?=$when($x['upd_dt'])?><?=(string)$x['uname'] !== '' ? ', '.$h($x['uname']) : ''?></em></td>
						<td><?=$sp($x['total'])?></td><td><?=$sp($x['rest'])?></td>
						<td><form method="post" action="<?=$self?>" data-ajx=".dr_page"><input type="hidden" name="csrf" value="<?=$h($_SESSION['csrf'])?>"><input type="hidden" name="k" value="del"><input type="hidden" name="id" value="<?=(int)$x['id']?>"><button type="submit" class="dr_del" data-ask="Сақталған есепті өшіресіз бе? Күннің өз деректері қалады." data-ask-danger aria-label="Өшіру"><i class="fal fa-trash-alt"></i></button></form></td></tr>
				<? endforeach ?></tbody>
			</table>
		</div><? endif ?>

	</div>

<? include "../block/footer.php"; ?>
