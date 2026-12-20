<? include "../config/core.php";
	include "../clients/lib.php";
	include "../opiu/lib.php";
	include "lib.php";

	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }

	// ЗП жазу (2026-12-20, user: курьерлер кестесіндей, ретімен): бір кесте — жолдарда «ЗП беріледі» жұмысшылар (лауазым ретімен),
	// бағандарда айдың күндері, оң жақта айда есептелді / берілді / қалдық. Ұяшықты басып өзгертеді (get.php, бірден сақталады).
	// Сұр сан — ставкасы (ставка жоқ болса алдыңғы күнгісі) бойынша дайын тұрған ұсыныс: бүгін және біреуі жазылған күндерде шығады,
	// күн астындағы ✓ (не «Бүгінді толтыру») басқанда жазылады. 0 = жұмыс істемеді. Апталық/айлық төлемділер — кесте астында.
	// Дерек ОПиУ-мен ортақ: company_pnl (plan = 0), row_key = st_kitchen/st_oper/st_admin/st_agency. Курьер — фактімен (кесте астында).
	// Жұмысшылар тізімі — workers.php, қосу/өзгерту — worker.php.
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	mysqli_report(MYSQLI_REPORT_OFF);
	if ($cmp) { rnp_table(); zpay::table(); zpay::tpl_table(); zpay::payout_table(); zpay::shift_table(); }

	$roles = ['st_kitchen' => 'Повар', 'st_oper' => 'Оператор', 'st_admin' => 'Админ', 'st_agency' => 'Маркетолог'];
	$roles_old = ['st_hall' => 'Зал (ескі)', 'st_other' => 'Басқада (ескі)'];
	$all_roles = $roles + $roles_old;
	$keys_sql = "'".implode("', '", array_keys($all_roles))."'";
	$wpos = zpay::w_pos();
	$pos_pay = []; foreach ($wpos as $pk => $pv) if (isset($roles[$pv[1]])) $pos_pay[$pk] = $pv[0];
	$pos_ord = array_flip(array_keys($wpos));
	$today_bd = date('Y-m-d', time() - 6 * 3600); // жұмыс күні 06:00-ден
	$has_b = $cmp && rnp_col_ok('company_pnl', 'branch_id');

	// Ай: ?m=YYYY-MM, болашақ ай жоқ
	$month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', (string)@$_GET['m']) ? $_GET['m'] : substr($today_bd, 0, 7);
	if ($month > substr($today_bd, 0, 7)) $month = substr($today_bd, 0, 7);
	$m_start = "$month-01";
	$m_end = date('Y-m-d', strtotime("$m_start +1 month"));
	$m_last = min(date('Y-m-d', strtotime("$m_end -1 day")), $today_bd);
	$m_names = ['', 'Қаңтар', 'Ақпан', 'Наурыз', 'Сәуір', 'Мамыр', 'Маусым', 'Шілде', 'Тамыз', 'Қыркүйек', 'Қазан', 'Қараша', 'Желтоқсан'];
	$title = $m_names[(int)substr($month, 5)].' '.substr($month, 0, 4);
	$prev_m = date('Y-m', strtotime("$m_start -1 month"));
	$next_m = $month < substr($today_bd, 0, 7) ? substr($m_end, 0, 7) : '';
	$q_m = $month == substr($today_bd, 0, 7) ? '' : '?m='.$month;
	$days = []; for ($t = strtotime($m_start); date('Y-m-d', $t) <= $m_last; $t = strtotime('+1 day', $t)) $days[] = date('Y-m-d', $t);
	$wd = ['', 'Дс', 'Сс', 'Ср', 'Бс', 'Жм', 'Сб', 'Жс'];
	$num = function ($v) { return (int)round((float)str_replace([' ', ','], ['', '.'], (string)$v)); };
	$sp = function ($v) { return number_format((int)$v, 0, '', ' '); };

	// ---------- Кесте деректері ----------
	// $grid[аты кіші әріппен] = [n, p, fmt, rate, c => [күн => сома (күндік жазба)], part => [күн => бөлік (апталық/айлық)], s => [күн => ұсыныс]]
	$build = function () use ($cmp, $pos_pay, $pos_ord, $m_start, $m_end, $days, $today_bd) {
		$grid = [];
		foreach (zpay::tpl_get($cmp) as $w) {
			if (!isset($pos_pay[$w['pos']]) || (isset($w['zp']) && !(int)$w['zp'])) continue;
			$grid[mb_strtolower($w['name'])] = ['n' => $w['name'], 'p' => $w['pos'], 'fmt' => @$w['fmt'] ?: 'd', 'rate' => (int)$w['amount'], 'srt' => (int)$w['sort'], 'c' => [], 'part' => [], 's' => []];
		}
		$q = db::query("select * from company_staff_pay where company_id = '$cmp' and name is not null and name != '' and d_from < '$m_end' and d_to >= '$m_start' order by d_from asc, id asc");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$k = mb_strtolower($r['name']);
			if (!isset($grid[$k])) {
				$ps = (string)@$r['pos'] ?: zpay::rk_pos($r['row_key']);
				if (!isset($pos_pay[$ps])) continue;
				$grid[$k] = ['n' => $r['name'], 'p' => $ps, 'fmt' => 'd', 'rate' => 0, 'srt' => 100000, 'c' => [], 'part' => [], 's' => [], 'old' => 1];
			}
			if ($r['fmt'] == 'd') $grid[$k]['c'][$r['d_from']] = (int)$r['amount'];
			else foreach (zpay::split($r['d_from'], $r['d_to'], $r['amount']) as $d => $v) if ($d >= $m_start && $d < $m_end) $grid[$k]['part'][$d] = ($grid[$k]['part'][$d] ?? 0) + $v;
		}
		// ставкасы жоқтарға: айдан бұрынғы соңғы күндік сомасы
		$last = [];
		$q = db::query("select name, amount from company_staff_pay where company_id = '$cmp' and fmt = 'd' and amount > 0 and name is not null and d_from < '$m_start' and d_from >= '".date('Y-m-d', strtotime("$m_start -90 day"))."' order by d_from desc limit 3000");
		while ($q && $r = mysqli_fetch_assoc($q)) { $k = mb_strtolower($r['name']); if (!isset($last[$k])) $last[$k] = (int)$r['amount']; }
		// ұсыныс: бүгін және кемінде біреуі жазылған күндерде
		$filled = [];
		foreach ($grid as $g) foreach ($g['c'] as $d => $v) if ($v > 0) $filled[$d] = 1;
		foreach ($grid as $k => $g) {
			if ($g['fmt'] != 'd') continue;
			$prev = $last[$k] ?? 0;
			foreach ($days as $d) {
				if (isset($g['c'][$d])) { if ($g['c'][$d] > 0) $prev = $g['c'][$d]; continue; }
				$s = $g['rate'] > 0 ? $g['rate'] : $prev;
				if ($s > 0 && ($d == $today_bd || isset($filled[$d]))) $grid[$k]['s'][$d] = $s;
			}
		}
		uasort($grid, function ($a, $b) use ($pos_ord) { return [$pos_ord[$a['p']] ?? 99, $a['srt']] <=> [$pos_ord[$b['p']] ?? 99, $b['srt']]; });
		return $grid;
	};

	// ---------- Сақтау ----------
	$msg = ''; $bulk = null;
	if ($cmp && $_SERVER['REQUEST_METHOD'] == 'POST') {
		if (!hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) $msg = 'Бетті жаңартып, қайта көріңіз';
		else {
			$now = date('Y-m-d H:i:s'); $uid = (int)$user_id;
			$back = '/zp/'.($q_m ? $q_m.'&' : '?').'saved=';
			$pd = (string)@$_POST['pday']; if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $pd) || !strtotime($pd) || $pd > $today_bd) $pd = $today_bd;
			if (isset($_POST['fill'])) {
				// Бір күнді ұсыныстармен толтыру (бос ұяшықтар ғана; қолмен жазылғанына тимейді)
				$fd = (string)$_POST['fill']; $n_ok = 0;
				if (in_array($fd, $days, true)) foreach ($build() as $g) if (isset($g['s'][$fd])) { zpay::put($cmp, $has_b, 0, $g['n'], $g['p'], 'd', $fd, $fd, $g['s'][$fd], $uid, true); $n_ok++; }
				header('location: '.$back.'fill'.$n_ok); exit;
			} elseif (isset($_POST['period'])) {
				// Апталық / айлық төлем: әр адамға өз кезеңі
				$n_ok = 0;
				foreach ((array)@$_POST['rows'] as $r) {
					$nm = zpay::clean_name(@$r['n']); $ps = (string)@$r['p']; $f = (string)@$r['f'];
					if ($nm === '' || !isset($pos_pay[$ps]) || !in_array($f, ['w', 'm'], true)) continue;
					[$fr, $to] = zpay::range($f, $pd);
					zpay::put($cmp, $has_b, 0, $nm, $ps, $f, $fr, $to, $num(@$r['a']), $uid);
					if ($num(@$r['a']) > 0) $n_ok++;
				}
				header('location: '.$back.'sheet'.$n_ok); exit;
			} elseif (isset($_POST['parse'])) {
				// WhatsApp тізімін қою: алдын ала тексеру
				$bulk = ['txt' => (string)@$_POST['txt'], 'rows' => zpay::parse((string)@$_POST['txt']), 'day' => $pd];
				if (!$bulk['rows']) { $msg = 'Тізімнен «Аты сома» жолын таба алмадым. Мысалы: Қасым 16000'; $bulk = null; }
			} elseif (isset($_POST['bulk'])) {
				$n_ok = 0; $reg = [];
				foreach ((array)@$_POST['rows'] as $r) {
					$nm = zpay::clean_name(@$r['n']); $ps = (string)@$r['k']; $a = $num(@$r['a']);
					if ($nm === '' || !isset($wpos[$ps])) continue;
					$reg[] = [$nm, $ps, $a, 'd'];
					if (isset($pos_pay[$ps]) && $a > 0) { zpay::put($cmp, $has_b, 0, $nm, $ps, 'd', $pd, $pd, $a, $uid, true); $n_ok++; }
				}
				if (!empty($_POST['tpl_save'])) zpay::tpl_upsert($cmp, $reg);
				$bm = substr($pd, 0, 7); $bq = $bm == substr($today_bd, 0, 7) ? '?' : '?m='.$bm.'&';
				header('location: /zp/'.$bq.'saved=sheet'.$n_ok.(!empty($_POST['tpl_save']) ? 't' : '')); exit;
			} elseif (isset($_POST['payout'])) {
				$nm = zpay::clean_name(@$_POST['name']); $a = $num(@$_POST['amount']);
				if ($nm === '' || $a <= 0) $msg = 'Кімге және қанша берілгенін жазыңыз';
				else {
					db::query("insert into company_staff_payout (company_id, name, day, amount, upd_by, ins_dt) values ('$cmp', '".mysqli_real_escape_string(db::$connect, $nm)."', '$pd', '$a', '$uid', '$now')");
					header('location: '.$back.'paid'); exit;
				}
			} elseif (isset($_POST['payout_del'])) {
				db::query("delete from company_staff_payout where id = '".(int)$_POST['payout_del']."' and company_id = '$cmp'");
				header('location: '.$back.'del'); exit;
			} elseif (isset($_POST['del'])) {
				$own = mysqli_fetch_assoc(db::query("select * from company_staff_pay where id = '".(int)$_POST['del']."' and company_id = '$cmp'"));
				if ($own) {
					zpay::apply($cmp, $has_b, $own['branch_id'], $own['row_key'], $own['d_from'], $own['d_to'], $own['amount'], -1, $uid);
					db::query("delete from company_staff_pay where id = '".(int)$own['id']."'");
				}
				header('location: '.$back.'del'); exit;
			}
		}
	}
	$saved = (string)@$_GET['saved'];
	if (strpos($saved, 'sheet') === 0) $msg = (int)substr($saved, 5).' адамның жалақысы сақталды, ОПиУ-ға түсті.'.(substr($saved, -1) == 't' ? ' Жұмысшылар тізімі жаңарды.' : '');
	elseif (strpos($saved, 'fill') === 0) $msg = (int)substr($saved, 4).' адамға ставкасы бойынша жазылды. Өзгергенін ұяшықты басып түзетіңіз.';
	elseif ($saved == 'paid') $msg = 'Берілгені жазылды';
	elseif ($saved == 'del') $msg = 'Өшірілді';

	// ---------- Маркетинг — автомат (user 2026-12-20): күндік ставкасы бар маркетологқа күн сайын өзі жазылады ----------
	// бірінші жазбасы болған күннен (жоқ болса бүгіннен) бүгінге дейін, бос күндерге; қолмен жазылғанына тимейді
	if ($cmp && $_SERVER['REQUEST_METHOD'] == 'GET') {
		foreach (zpay::tpl_get($cmp) as $w) {
			if ($w['pos'] != 'marketer' || (@$w['fmt'] ?: 'd') != 'd' || (isset($w['zp']) && !(int)$w['zp']) || (int)$w['amount'] <= 0) continue;
			$n = mysqli_real_escape_string(db::$connect, $w['name']);
			$first = (string)@mysqli_fetch_row(db::query("select MIN(d_from) from company_staff_pay where company_id = '$cmp' and name = '$n' and fmt = 'd'"))[0];
			$from = max($first ?: $today_bd, date('Y-m-d', strtotime("$today_bd -62 day")));
			$got = []; $q = db::query("select d_from from company_staff_pay where company_id = '$cmp' and name = '$n' and fmt = 'd' and d_from >= '$from'");
			while ($q && $r = mysqli_fetch_row($q)) $got[$r[0]] = 1;
			for ($t = strtotime($from); date('Y-m-d', $t) <= $today_bd; $t = strtotime('+1 day', $t))
				if (!isset($got[date('Y-m-d', $t)])) zpay::put($cmp, $has_b, 0, $w['name'], 'marketer', 'd', date('Y-m-d', $t), date('Y-m-d', $t), (int)$w['amount'], (int)$user_id);
		}
	}

	// ---------- Күндік смена: ?sd=YYYY-MM-DD (бүгін) ----------
	$sd = (preg_match('/^20\d{2}-\d{2}-\d{2}$/', (string)@$_GET['sd']) && strtotime($_GET['sd']) && $_GET['sd'] <= $today_bd) ? $_GET['sd'] : $today_bd;
	$sd_prev = date('Y-m-d', strtotime("$sd -1 day")); $sd_next = $sd < $today_bd ? date('Y-m-d', strtotime("$sd +1 day")) : '';
	$sq_m = $q_m ? '&m='.$month : '';
	$shift = []; // [топ => [[n, p, on, a], ...]]
	if ($cmp) {
		$sgr = zpay::shift_groups(); $g_of = []; foreach ($sgr as $gk => $gv) { $shift[$gk] = []; foreach ($gv[2] as $pk) $g_of[$pk] = $gk; }
		$on = []; $q = db::query("select name from company_staff_shift where company_id = '$cmp' and day = '$sd'");
		while ($q && $r = mysqli_fetch_row($q)) $on[mb_strtolower($r[0])] = 1;
		$amt = []; $q = db::query("select name, amount from company_staff_pay where company_id = '$cmp' and fmt = 'd' and d_from = '$sd' and name is not null");
		while ($q && $r = mysqli_fetch_row($q)) $amt[mb_strtolower($r[0])] = (int)$r[1];
		$seen = []; $lnk = [];
		foreach (zpay::tpl_get($cmp) as $w) {
			if (!empty($w['user_id'])) $lnk[(int)$w['user_id']] = 1;
			if (!isset($g_of[$w['pos']])) continue;
			$pay = zpay::pos_rk($w['pos']) !== '';
			if ($pay && isset($w['zp']) && !(int)$w['zp']) continue;
			$k = mb_strtolower($w['name']); $seen[$k] = 1;
			$shift[$g_of[$w['pos']]][] = ['n' => $w['name'], 'p' => $w['pos'], 'on' => isset($on[$k]) || ($amt[$k] ?? 0) > 0, 'a' => $amt[$k] ?? null, 'r' => (int)$w['amount']];
		}
		// жүйедегі курьерлер (жалақы тізімінде жоқ болса да)
		$q = db::query("select u.id, u.name, u.surname from company_staff s inner join user u on u.id = s.user_id where s.company_id = '$cmp' and s.positions_id = 6 and IFNULL(s.archive, 0) = 0 order by u.name");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$nm = zpay::clean_name($r['name'].' '.$r['surname']); $k = mb_strtolower($nm);
			if ($nm === '' || isset($lnk[(int)$r['id']]) || isset($seen[$k])) continue;
			$seen[$k] = 1; $shift['courier'][] = ['n' => $nm, 'p' => 'courier', 'on' => isset($on[$k]), 'a' => null, 'r' => 0];
		}
	}

	// ---------- Кесте ----------
	$grid = $cmp ? $build() : [];
	$ids = []; foreach ($cmp ? zpay::tpl_get($cmp, true) : [] as $w) $ids[mb_strtolower($w['name'])] = (int)$w['id'];
	$bal = $cmp ? zpay::balances($cmp, $m_start, $m_end, $today_bd) : [];
	foreach ($bal as $k => $v) if (!isset($grid[$k]) && ($v['bal'] != 0 || $v['paid'] != 0)) $grid[$k] = ['n' => $k, 'p' => '', 'fmt' => 'x', 'rate' => 0, 'c' => [], 'part' => [], 's' => [], 'old' => 1];
	$day_tot = array_fill_keys($days, 0); $sug_n = array_fill_keys($days, 0); $sug_s = array_fill_keys($days, 0);
	$tot = ['acc' => 0, 'paid' => 0, 'bal' => 0]; $wm = [];
	foreach ($grid as $k => $g) {
		$b0 = $bal[$k] ?? ['acc' => 0, 'paid' => 0, 'bal' => 0];
		$grid[$k] += $b0; foreach ($tot as $t => $v) $tot[$t] += $b0[$t];
		foreach ($g['c'] as $d => $v) if (isset($day_tot[$d])) $day_tot[$d] += $v;
		foreach ($g['part'] as $d => $v) if (isset($day_tot[$d])) $day_tot[$d] += $v;
		foreach ($g['s'] as $d => $v) { $sug_n[$d]++; $sug_s[$d] += $v; }
		if (in_array($g['fmt'], ['w', 'm'], true) && $g['p'] !== '') $wm[$k] = $g;
	}
	$n_people = 0; foreach ($grid as $g) if (empty($g['old'])) $n_people++;
	// Апталық/айлық төлем: осы кезеңдегі жазбасы
	foreach ($wm as $k => $g) {
		[$fr, $to] = zpay::range($g['fmt'], $today_bd);
		$e = mysqli_fetch_assoc(db::query("select amount from company_staff_pay where company_id = '$cmp' and name = '".mysqli_real_escape_string(db::$connect, $g['n'])."' and fmt = '".$g['fmt']."' and d_from = '$fr' limit 1"));
		$wm[$k]['per'] = zpay::period(['fmt' => $g['fmt'], 'd_from' => $fr, 'd_to' => $to]);
		$wm[$k]['cur'] = $e ? (int)$e['amount'] : null;
	}
	$people = ($cmp && $bulk) ? zpay::people($cmp) : [];

	// ---------- Толығырақ: ОПиУ жолдары, жазбалар, берілгендер ----------
	$staff_sum = 0; $by_role = []; foreach ($all_roles as $k => $n) $by_role[$k] = 0;
	$list = []; $payouts = [];
	if ($cmp) {
		$q = db::query("select row_key, SUM(amount) a from company_pnl
			where company_id = '$cmp' and `plan` = 0 and row_key in ($keys_sql) and `day` >= '$m_start' and `day` < '$m_end' group by row_key");
		while ($q && $r = mysqli_fetch_assoc($q)) { $by_role[$r['row_key']] += (int)$r['a']; $staff_sum += (int)$r['a']; }
		$q = db::query("select * from company_staff_pay where company_id = '$cmp' and amount != 0 and d_from < '$m_end' and d_to >= '$m_start' order by d_to desc, id desc limit 300");
		while ($q && $r = mysqli_fetch_assoc($q)) $list[] = $r;
		$q = db::query("select * from company_staff_payout where company_id = '$cmp' and day >= '$m_start' and day < '$m_end' order by day desc, id desc");
		while ($q && $r = mysqli_fetch_assoc($q)) $payouts[] = $r;
	}

	// ---------- Курьер (факт): ОПиУ-дағы есеппен бірдей ----------
	$couriers = []; $cour_sum = 0;
	if ($cmp) {
		$saved_d = [];
		if (mysqli_num_rows(sch::q("SHOW TABLES LIKE 'courier_day_report'"))) {
			$q = db::query("select `day`, courier_id, salary from courier_day_report where company_id = '$cmp' and `day` >= '$m_start' and `day` < '$m_end'");
			while ($q && $r = mysqli_fetch_assoc($q)) {
				$u = (int)$r['courier_id']; $saved_d[$r['day'].'|'.$u] = 1;
				if (!isset($couriers[$u])) $couriers[$u] = ['n' => 0, 'sum' => 0, 'days' => []];
				$couriers[$u]['sum'] += (int)$r['salary']; $couriers[$u]['days'][$r['day']] = 1;
			}
		}
		$dprice = (int)@mysqli_fetch_assoc(db::query("select delivery_price from company where id = '$cmp'"))['delivery_price'];
		$bd = "DATE(DATE_SUB(ins_dt, INTERVAL 6 HOUR))";
		$p_to = min(date('Y-m-d H:i:s'), "$m_end 06:00:00");
		$q = db::query("select $bd as dd, `сourier_id` as u, COUNT(*) as n, SUM(pay_delivery) as pd from retail_orders
			where company_id = '$cmp' and number is not null and `сourier_id` > 0 and order_status in (1, 8, 2, 11, 3, 4)
				and ins_dt >= '$m_start 06:00:00' and ins_dt < '$p_to' group by dd, u");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$u = (int)$r['u'];
			if (!isset($couriers[$u])) $couriers[$u] = ['n' => 0, 'sum' => 0, 'days' => []];
			$couriers[$u]['n'] += (int)$r['n']; $couriers[$u]['days'][$r['dd']] = 1;
			if (!isset($saved_d[$r['dd'].'|'.$u])) $couriers[$u]['sum'] += (int)$r['pd'] + (int)$r['n'] * $dprice;
		}
		if ($couriers) {
			$q = db::query("select id, name from user where id in (".implode(',', array_keys($couriers)).")");
			while ($q && $r = mysqli_fetch_assoc($q)) $couriers[(int)$r['id']]['name'] = $r['name'];
		}
		foreach ($couriers as $u => $c) $cour_sum += $c['sum'];
		uasort($couriers, function ($a, $b) { return $b['sum'] - $a['sum']; });
	}

	$dview = function ($d) { return date('d.m', strtotime($d)); };
	$zp_cnt = $cmp ? count(zpay::tpl_get($cmp)) : 0;

	// site setting
	$menu_name = 'zp';
	$page_name = 'Қызметкерлер ЗП';
	$css = ['stats', 'opiu', 'clients', 'loyalty', 'promo', 'zp'];
	$js = [];
?>
<? include "../block/header.php"; ?>

<div class="bl_c cl_page pm_page zp_page">

	<? if (!$cmp): ?>
		<div class="cl_box"><div class="cl_empty">Алдымен жоғарыдан компанияны таңдаңыз</div></div>
	<? else: $zp_tab = 'zp'; include "tabs.php"; ?>

	<? if ($msg): ?><div class="lc_msg pm_msg"><?=htmlspecialchars($msg)?></div><? endif ?>

	<? if ($bulk): $t0 = 0; ?>
	<!-- WhatsApp тізімін тексеру -->
	<form class="cl_box zp_sheet" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
		<div class="cl_box_h"><div><i class="fal fa-paste"></i> Тізімді тексеріңіз · <?=$dview($bulk['day'])?></div></div>
		<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>"><input type="hidden" name="pday" value="<?=$bulk['day']?>">
		<table class="zp_tb zp_pv">
			<tr class="zp_th"><td>Аты</td><td>Лауазымы</td><td class="zp_num">Сома</td></tr>
			<? foreach ($bulk['rows'] as $i => $br): $nm = $br[0]; $a = $br[1]; $t0 += $a; $pk = $people[$nm] ?? zpay::guess_role($nm); ?>
				<tr>
					<td><input type="text" name="rows[<?=$i?>][n]" class="cl_inp" maxlength="80" value="<?=htmlspecialchars($nm)?>"></td>
					<td><select name="rows[<?=$i?>][k]" class="cl_inp zp_pk<?=($pk ? '' : ' zp_pk_no')?>">
						<option value="">— таңдаңыз —</option>
						<? foreach ($wpos as $k => $pv): ?><option value="<?=$k?>"<?=($pk == $k ? ' selected' : '')?>><?=$pv[0]?><?=(isset($pos_pay[$k]) ? '' : ' — жалақыға жазылмайды')?></option><? endforeach ?>
					</select></td>
					<td class="zp_num"><div class="lc_inp_w zp_a"><input type="number" name="rows[<?=$i?>][a]" class="cl_inp zp_sum_i" min="0" step="1" value="<?=(int)$a?>"><span>₸</span></div></td>
				</tr>
			<? endforeach ?>
			<tr class="zp_tot"><td>Барлығы</td><td><?=count($bulk['rows'])?> адам</td><td class="zp_num zp_sum_t"><?=clients::sum($t0)?></td></tr>
		</table>
		<div class="zp_bulk_f">
			<label class="zp_tplchk"><input type="checkbox" name="tpl_save" value="1" checked> Жұмысшылар тізіміне тіркеу (лауазымы мен ставкасы есте қалады)</label>
			<a class="cl_btn cl_btn_light" href="/zp/<?=$q_m?>" data-ajx=".zp_page">Болдырмау</a>
			<button type="submit" name="bulk" value="1" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> Кестеге жазу</button>
		</div>
	</form>
	<? endif ?>

	<!-- Күндік смена -->
	<div class="cl_box zp_shbox">
		<div class="cl_box_h zp_sum_h">
			<div>Смена<span class="zp_hsub">Кім жұмыста болды — басып белгілеңіз. Жалақысы ставкасымен өзі жазылады, белгісіз адамға 0. Маркетологқа күн сайын өзі жазылады.</span></div>
			<div class="zp_nav" data-ajx-nav=".zp_page">
				<a class="st_nav_b" href="?sd=<?=$sd_prev.$sq_m?>" aria-label="Алдыңғы күн"><i class="far fa-chevron-left"></i></a>
				<div class="zp_nav_t"><?=$dview($sd)?><?=($sd == $today_bd ? ' · бүгін' : '')?></div>
				<? if ($sd_next): ?><a class="st_nav_b" href="?sd=<?=$sd_next.$sq_m?>" aria-label="Келесі күн"><i class="far fa-chevron-right"></i></a><? else: ?><span class="st_nav_b zp_nav_off"><i class="far fa-chevron-right"></i></span><? endif ?>
			</div>
		</div>
		<div class="zp_shg">
			<? foreach (zpay::shift_groups() as $gk => $gv): $slist = $shift[$gk] ?? []; $n_on = 0; foreach ($slist as $x) if ($x['on']) $n_on++; ?>
				<div class="zp_shc">
					<div class="zp_shc_h"><i class="fal <?=$gv[1]?>"></i> <?=$gv[0]?><b><?=$n_on?> / <?=count($slist)?></b></div>
					<? if (!$slist): ?><div class="zp_mut zp_shc_e">Ешкім жоқ · <a href="/team/?add=1">қосу</a></div><? endif ?>
					<? foreach ($slist as $x): ?>
						<button type="button" class="zp_shi<?=($x['on'] ? ' zp_shi_on' : '')?>" data-n="<?=htmlspecialchars($x['n'])?>" data-p="<?=$x['p']?>" data-d="<?=$sd?>">
							<i class="fal fa-<?=($x['on'] ? 'check-square' : 'square')?>"></i><span><?=htmlspecialchars($x['n'])?></span>
							<em><?=($x['p'] == 'courier' ? 'факт' : ($x['a'] !== null ? ($x['a'] ? $sp($x['a']) : '0') : ($x['r'] ? $sp($x['r']) : '')))?></em>
						</button>
					<? endforeach ?>
				</div>
			<? endforeach ?>
		</div>
	</div>

	<!-- ЗП кестесі -->
	<div class="cl_box zp_gbox">
		<div class="cl_box_h zp_sum_h">
			<div>ЗП кестесі</div>
			<div class="zp_nav" data-ajx-nav=".zp_page">
				<a class="st_nav_b" href="?m=<?=$prev_m?>" aria-label="Алдыңғы ай"><i class="far fa-chevron-left"></i></a>
				<div class="zp_nav_t"><?=$title?></div>
				<? if ($next_m): ?><a class="st_nav_b" href="?m=<?=$next_m?>" aria-label="Келесі ай"><i class="far fa-chevron-right"></i></a><? else: ?><span class="st_nav_b zp_nav_off"><i class="far fa-chevron-right"></i></span><? endif ?>
			</div>
		</div>

		<? if (!$grid): ?>
			<div class="cl_empty zp_empty">Кестеде әзірге ешкім жоқ. <a href="/team/?add=1">Жұмысшы қосыңыз</a> («ЗП беріледі» қосулы болсын) не төмендегі «WhatsApp тізімін қою» арқылы бірден тіркеңіз.</div>
		<? else: ?>
		<form class="zp_gform" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
			<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
			<div class="zp_gtop">
				<? if (!empty($sug_n[$today_bd])): ?>
					<button type="submit" name="fill" value="<?=$today_bd?>" class="cl_btn cl_btn_green"><i class="fal fa-check-double"></i> Бүгінді толтыру · <?=$sug_n[$today_bd]?> адам · <?=clients::sum($sug_s[$today_bd])?></button>
				<? elseif (in_array($today_bd, $days, true)): ?>
					<span class="zp_gdone"><i class="fal fa-check"></i> Бүгін жазылды · <?=clients::sum($day_tot[$today_bd])?></span>
				<? endif ?>
				<div class="zp_leg"><span><i class="zp_lg zp_lg_s"></i> жазылды</span><span><i class="zp_lg zp_lg_p"></i> сұр — ставкамен дайын, әлі жазылмаған</span><span><b>0</b> — жұмыс істемеді</span></div>
			</div>
			<div class="zp_gw">
				<table class="zp_g">
					<thead><tr>
						<th class="zp_gn">Жұмысшы</th>
						<? foreach ($days as $d): $dn = (int)date('j', strtotime($d)); ?>
							<th class="zp_gd<?=($d == $today_bd ? ' zp_today' : '').(date('N', strtotime($d)) >= 6 ? ' zp_we' : '')?>"><b><?=$dn?></b><span><?=$wd[date('N', strtotime($d))]?></span>
								<? if ($sug_n[$d]): ?><button type="submit" name="fill" value="<?=$d?>" class="zp_gfill" title="<?=$dn?>-күнді ставкамен толтыру: <?=$sug_n[$d]?> адам"><i class="fal fa-check"></i></button><? endif ?></th>
						<? endforeach ?>
						<th class="zp_gt">Айда</th><th class="zp_gt">Берілді</th><th class="zp_gt">Қалдық</th>
					</tr></thead>
					<tbody>
					<? foreach ($grid as $k => $g): $ed = $g['fmt'] == 'd' && $g['p'] !== ''; ?>
						<tr data-n="<?=htmlspecialchars($g['n'])?>" data-p="<?=$g['p']?>"<?=(!empty($g['old']) ? ' class="zp_gold"' : '')?>>
							<td class="zp_gn"><? if (isset($ids[$k])): ?><a href="/team/?w=<?=$ids[$k]?>"><?=htmlspecialchars($g['n'])?></a><? else: ?><b><?=htmlspecialchars($g['n'])?></b><? endif ?>
								<span><?=($g['p'] ? zpay::pos_name($g['p']) : 'тізімде жоқ')?><?=($g['fmt'] != 'd' && $g['fmt'] != 'x' ? ' · '.mb_strtolower(zpay::$fmts[$g['fmt']]) : '')?><?=($g['rate'] ? ' · '.$sp($g['rate']) : '')?></span></td>
							<? foreach ($days as $d): ?>
								<td class="zp_gc<?=($d == $today_bd ? ' zp_today' : '')?>"><? if ($ed): $v = $g['c'][$d] ?? null; ?><input class="zp_c<?=($v === 0 ? ' zp_c0' : '')?>" inputmode="numeric" data-d="<?=$d?>" data-v="<?=($v === null ? '' : $v)?>" value="<?=($v === null ? '' : $sp($v))?>"<?=(isset($g['s'][$d]) ? ' placeholder="'.$sp($g['s'][$d]).'"' : '')?> aria-label="<?=htmlspecialchars($g['n'])?>, <?=$dview($d)?>"><? elseif (!empty($g['part'][$d])): ?><span class="zp_cp"><?=$sp($g['part'][$d])?></span><? endif ?></td>
							<? endforeach ?>
							<td class="zp_gt zp_acc" data-x="<?=$g['acc']?>"><?=$sp($g['acc'])?></td>
							<td class="zp_gt"><?=$sp($g['paid'])?></td>
							<td class="zp_gt zp_bal<?=($g['bal'] > 0 ? ' zp_owe' : ($g['bal'] < 0 ? ' zp_over' : ''))?>" data-x="<?=$g['bal']?>"><?=$sp($g['bal'])?></td>
						</tr>
					<? endforeach ?>
					</tbody>
					<tfoot><tr>
						<td class="zp_gn">Барлығы</td>
						<? foreach ($days as $d): ?><td class="zp_gc zp_dt<?=($d == $today_bd ? ' zp_today' : '')?>" data-d="<?=$d?>" data-x="<?=$day_tot[$d]?>"><?=($day_tot[$d] ? $sp($day_tot[$d]) : '')?></td><? endforeach ?>
						<td class="zp_gt zp_tacc" data-x="<?=$tot['acc']?>"><?=$sp($tot['acc'])?></td><td class="zp_gt"><?=$sp($tot['paid'])?></td><td class="zp_gt zp_tbal" data-x="<?=$tot['bal']?>"><?=$sp($tot['bal'])?></td>
					</tr></tfoot>
				</table>
			</div>
		</form>
		<div class="cl_small zp_note">Ұяшықты басып сома жазыңыз, Enter не басқа жерді басқанда өзі сақталады және ОПиУ-ға түседі. Бос ұяшық — сұр ұсыныс қайта шығады. Күн астындағы <i class="fal fa-check"></i> сол күнді ставкамен толтырады. «Айда» — осы айда есептелгені, «Қалдық» — бүгінге дейінгі барлық есептелгеннен берілгенді алғанда, қанша қарызбыз.</div>
		<? endif ?>
	</div>

	<? if ($grid): ?>
	<!-- Жалақы беру -->
	<form class="cl_box zp_paybox" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
		<div class="cl_box_h"><div><i class="fal fa-hand-holding-usd"></i> Жалақы берілді</div></div>
		<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
		<div class="zp_payrow">
			<label><span>Кімге</span><select name="name" class="cl_inp" id="zp_pay_n" required><option value="">— таңдаңыз —</option><? foreach ($grid as $g): ?><option value="<?=htmlspecialchars($g['n'])?>" data-bal="<?=max(0, (int)$g['bal'])?>"><?=htmlspecialchars($g['n'])?><?=($g['bal'] > 0 ? ' · қалдық '.$sp($g['bal']) : '')?></option><? endforeach ?></select></label>
			<label><span>Сома</span><div class="lc_inp_w"><input type="number" name="amount" id="zp_pay_a" class="cl_inp" min="1" step="1" placeholder="0" required><span>₸</span></div></label>
			<label><span>Күні</span><input type="date" name="pday" class="cl_inp" value="<?=$today_bd?>" max="<?=$today_bd?>"></label>
			<button type="submit" name="payout" value="1" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> Берілді</button>
		</div>
	</form>
	<? endif ?>

	<? if ($wm): ?>
	<!-- Апталық / айлық төлемділер -->
	<form class="cl_box" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
		<div class="cl_box_h"><div><i class="fal fa-calendar-week"></i> Апталық / айлық жалақы</div></div>
		<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>"><input type="hidden" name="pday" value="<?=$today_bd?>">
		<table class="zp_tb zp_sh_tb">
			<? $i = 0; foreach ($wm as $g): ?>
				<tr><td><b><?=htmlspecialchars($g['n'])?></b><span class="zp_sub"><?=zpay::pos_name($g['p'])?> · <?=mb_strtolower(zpay::$fmts[$g['fmt']])?></span>
						<input type="hidden" name="rows[<?=$i?>][n]" value="<?=htmlspecialchars($g['n'])?>"><input type="hidden" name="rows[<?=$i?>][p]" value="<?=$g['p']?>"><input type="hidden" name="rows[<?=$i?>][f]" value="<?=$g['fmt']?>"></td>
					<td class="zp_mut"><?=$g['per']?><?=($g['cur'] !== null ? ' · <span class="zp_st"><i class="fal fa-check"></i> жазылған</span>' : '')?></td>
					<td class="zp_num"><div class="lc_inp_w zp_a"><input type="number" name="rows[<?=$i?>][a]" class="cl_inp" min="0" step="1" value="<?=($g['cur'] !== null ? $g['cur'] : ($g['rate'] ?: ''))?>" placeholder="0"><span>₸</span></div></td></tr>
			<? $i++; endforeach ?>
		</table>
		<div class="zp_bulk_f zp_pad"><span class="cl_small">Сома кезеңнің күндеріне тең бөлініп ОПиУ-ға түседі. Қайта сақтасаңыз — ауысады, екі есе болмайды.</span><button type="submit" name="period" value="1" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> Сақтау</button></div>
	</form>
	<? endif ?>

	<details class="cl_box zp_paste"<?=(!$grid ? ' open' : '')?>>
		<summary class="cl_box_h"><div><i class="fal fa-paste"></i> WhatsApp тізімін қою</div></summary>
		<form method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
			<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
			<label class="zp_sh_d zp_pad"><span>Қай күнгі</span><input type="date" name="pday" class="cl_inp" value="<?=$today_bd?>" max="<?=$today_bd?>"></label>
			<textarea name="txt" class="cl_inp zp_txt" rows="6" placeholder="Әр жолға бір адам, мысалы:&#10;Қасым 16000&#10;Нұрәділ 2790 + 500 = 3290&#10;Маркетинг = 9900" required></textarea>
			<div class="zp_bulk_f zp_pad"><span class="cl_small">«Барлығы» жолы есепке алынбайды. Келесі қадамда әр адамның лауазымын таңдайсыз, сосын кестеге жазылады.</span><button type="submit" name="parse" value="1" class="cl_btn cl_btn_light"><i class="fal fa-search"></i> Тексеру</button></div>
		</form>
	</details>

	<!-- Курьер (факт) -->
	<div class="cl_box">
		<div class="cl_box_h"><div><i class="fal fa-moped"></i> Курьерлер (факт) · <?=$title?></div></div>
		<? if (!$couriers): ?><div class="cl_empty zp_empty">Бұл айда жеткізу жоқ</div><? else: ?>
		<table class="zp_tb">
			<tr class="zp_th"><td>Курьер</td><td class="zp_num">Күн</td><td class="zp_num">Тапсырыс</td><td class="zp_num">Жалақы</td></tr>
			<? foreach ($couriers as $u => $c): ?>
				<tr><td><?=htmlspecialchars(@$c['name'] ?: '#'.$u)?></td><td class="zp_num"><?=count($c['days'])?></td><td class="zp_num"><?=$c['n']?></td><td class="zp_num"><?=clients::sum($c['sum'])?></td></tr>
			<? endforeach ?>
			<tr class="zp_tot"><td>Барлығы</td><td></td><td></td><td class="zp_num"><?=clients::sum($cour_sum)?></td></tr>
		</table>
		<div class="cl_small zp_note">Курьер жалақысы мұнда жазылмайды: сақталған күндік есептен, болмаса тапсырыстардан өзі есептеледі.</div>
		<? endif ?>
	</div>

	<!-- Толығырақ -->
	<details class="cl_box zp_tplbox">
		<summary class="cl_box_h"><div><i class="fal fa-list"></i> Толығырақ · ОПиУ-ға түскені <?=clients::sum($staff_sum)?> + курьер <?=clients::sum($cour_sum)?></div></summary>
		<table class="zp_tb">
			<? foreach ($all_roles as $k => $n): if (isset($roles_old[$k]) && !$by_role[$k]) continue; ?>
				<tr><td>ОПиУ ▸ <?=$n?></td><td class="zp_num"><?=clients::sum($by_role[$k])?></td></tr>
			<? endforeach ?>
		</table>
		<div class="zp_list">
			<? if ($payouts): ?>
				<div class="zp_sec">Берілгендер</div>
				<? foreach ($payouts as $r): ?>
					<form class="zp_item zp_item_s" method="post" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
						<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
						<div class="zp_d"><?=$dview($r['day'])?></div>
						<div class="zp_r"><?=htmlspecialchars($r['name'])?></div>
						<div class="zp_num"><b><?=clients::sum($r['amount'])?></b></div>
						<button type="submit" name="payout_del" value="<?=(int)$r['id']?>" class="pm_lnk pm_del" data-ask-danger data-ask="<?=htmlspecialchars($r['name'])?> · <?=$dview($r['day'])?> берілгенін өшіреміз бе?"><i class="fal fa-trash-alt"></i></button>
					</form>
				<? endforeach ?>
			<? endif ?>
			<div class="zp_sec">Жазбалар</div>
			<? if (!$list): ?><div class="cl_empty zp_empty">Жазба жоқ</div><? endif ?>
			<? foreach ($list as $r): ?>
				<form class="zp_item zp_item_s" method="post" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
					<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
					<div class="zp_d"><?=zpay::period($r)?><span class="zp_ft zp_ft_<?=$r['fmt']?>"><?=zpay::$fmts[$r['fmt']] ?? ''?></span></div>
					<div class="zp_r"><?=htmlspecialchars(@$r['name'] ?: ($all_roles[$r['row_key']] ?? ''))?><span><?=zpay::pos_name((string)@$r['pos']) ?: ($all_roles[$r['row_key']] ?? '')?></span></div>
					<div class="zp_num"><b><?=clients::sum($r['amount'])?></b></div>
					<button type="submit" name="del" value="<?=(int)$r['id']?>" class="pm_lnk pm_del" data-ask-danger data-ask="<?=zpay::period($r)?> · <?=htmlspecialchars(@$r['name'] ?: '')?> жазбасын өшіреміз бе?"><i class="fal fa-trash-alt"></i></button>
				</form>
			<? endforeach ?>
		</div>
	</details>

	<? endif ?>
</div>

<script>
	(function () {
		var csrf = <?=json_encode((string)@$_SESSION['csrf'])?>
		var fmt = function (n) { return (Number(n) || 0).toLocaleString('ru-RU').replace(/[\s,\u00a0]/g, ' ') }
		var say = function (t) { var $m = $('.zp_page .pm_msg'); if (!$m.length) $m = $('<div class="lc_msg pm_msg"></div>').insertAfter('.zp_page .zp_tabs'); $m.text(t) }
		var bump = function ($el, dv) { var x = (Number($el.attr('data-x')) || 0) + dv; $el.attr('data-x', x).text(fmt(x)); return x }
		// кестені бүгінгі күнге (оң жаққа) айналдыру
		var toEnd = function () { $('.zp_gw').each(function () { this.scrollLeft = this.scrollWidth }) }
		$(toEnd); $(document).on('ajx:done', toEnd)

		$(document).on('focus', '.zp_c', function () { var t = this; this.value = this.value.replace(/\s/g, ''); setTimeout(function () { t.select() }, 0) })
		$(document).on('keydown', '.zp_c', function (e) {
			if (e.key == 'Escape') { var v = this.getAttribute('data-v'); this.value = v === '' ? '' : v; this.blur(); return }
			if (e.key != 'Enter') return
			e.preventDefault()
			var $td = $(this).closest('td'), i = $td.index(), $n = $td.closest('tr').nextAll().find('td:eq(' + i + ') .zp_c').first()
			if ($n.length) $n.focus(); else this.blur()
		})
		$(document).on('blur', '.zp_c', function () {
			var inp = this, $i = $(this), raw = this.value.replace(/[^\d]/g, ''), old = this.getAttribute('data-v')
			if (raw === old) { this.value = raw === '' ? '' : fmt(raw); return }
			var $tr = $i.closest('tr'), d = $i.attr('data-d')
			$i.addClass('zp_c_wait')
			$.post('/zp/get.php', { csrf: csrf, n: $tr.attr('data-n'), p: $tr.attr('data-p'), d: d, v: raw }, null, 'json').done(function (r) {
				$i.removeClass('zp_c_wait')
				if (!r || !r.ok) { inp.value = old === '' ? '' : fmt(old); $i.addClass('zp_c_err'); setTimeout(function () { $i.removeClass('zp_c_err') }, 1500); say(r && r.err ? r.err : 'Сақталмады, қайта көріңіз'); return }
				var nv = r.v === null ? '' : String(r.v), dv = (Number(nv) || 0) - (Number(old) || 0)
				inp.setAttribute('data-v', nv); inp.value = nv === '' ? '' : fmt(nv)
				$i.toggleClass('zp_c0', nv === '0').addClass('zp_c_ok'); setTimeout(function () { $i.removeClass('zp_c_ok') }, 900)
				if (dv) {
					bump($tr.find('.zp_acc'), dv)
					var b = bump($tr.find('.zp_bal'), dv); $tr.find('.zp_bal').toggleClass('zp_owe', b > 0).toggleClass('zp_over', b < 0)
					bump($('.zp_dt[data-d="' + d + '"]'), dv); bump($('.zp_tacc'), dv); bump($('.zp_tbal'), dv)
				}
			}).fail(function () { $i.removeClass('zp_c_wait'); inp.value = old === '' ? '' : fmt(old); say('Байланыс жоқ, қайта көріңіз') })
		})
		// Смена: басқанда белгі ауысады, сақталады, кесте жаңарады
		$(document).on('click', '.zp_shi', function () {
			var $b = $(this), on = !$b.hasClass('zp_shi_on')
			$b.toggleClass('zp_shi_on', on).find('i').attr('class', 'fal fa-' + (on ? 'check-square' : 'square'))
			$.post('/zp/get.php', { csrf: csrf, a: 'shift', n: $b.attr('data-n'), p: $b.attr('data-p'), d: $b.attr('data-d'), on: on ? 1 : 0 }, null, 'json').done(function (r) {
				if (!r || !r.ok) { $b.toggleClass('zp_shi_on', !on); say(r && r.err ? r.err : 'Сақталмады'); return }
				if (typeof ajx == 'function') ajx('.zp_page')
			}).fail(function () { $b.toggleClass('zp_shi_on', !on); say('Байланыс жоқ, қайта көріңіз') })
		})
		// Жалақы беру: адамды таңдаса — қалдығы сома болып тұрады
		$(document).on('change', '#zp_pay_n', function () { var b = $(this).find(':selected').attr('data-bal'); if (Number(b) > 0) $('#zp_pay_a').val(b) })
		$(document).on('input', '.zp_sum_i', function () {
			var t = $(this).closest('table'), s = 0
			t.find('.zp_sum_i').each(function () { s += Number(this.value) || 0 })
			t.find('.zp_sum_t').text(fmt(s) + ' ₸')
		})
		$(document).on('change', '.zp_pk', function () { $(this).toggleClass('zp_pk_no', !this.value) })
	})()
</script>

<? include "../block/footer.php"; ?>
