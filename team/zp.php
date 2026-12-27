<? include "../config/core.php";
	include "../clients/lib.php";
	include "../opiu/lib.php";
	include_once "lib.php";

	if (!$user_id) { header('location: /'); exit; }

	// ЗП жазу (2026-12-20, user: курьерлер кестесіндей, ретімен): бір кесте — жолдарда «ЗП беріледі» жұмысшылар (лауазым ретімен),
	// бағандарда айдың күндері, оң жақта айда есептелді / берілді / қалдық. Ұяшықты басып өзгертеді (get.php, бірден сақталады).
	// Сұр сан — ставкасы (ставка жоқ болса алдыңғы күнгісі) бойынша дайын тұрған ұсыныс: бүгін және біреуі жазылған күндерде шығады,
	// күн астындағы ✓ (не «Бүгінді толтыру») басқанда жазылады. 0 = жұмыс істемеді. Апталық/айлық төлемділер — кесте астында.
	// Дерек ОПиУ-мен ортақ: company_pnl (plan = 0), row_key = st_kitchen/st_oper/st_admin/st_agency. Курьер — фактімен (кесте астында).
	// Жұмысшылар тізімі — workers.php, қосу/өзгерту — worker.php.
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	mysqli_report(MYSQLI_REPORT_OFF);
	if ($cmp) { rnp_table(); zpay::table(); zpay::tpl_table(); zpay::payout_table(); zpay::shift_table(); zpay::adj_table(); }

	$roles = ['st_kitchen' => 'Повар', 'st_oper' => 'Оператор', 'st_admin' => 'Админ', 'st_agency' => 'Маркетолог'];
	$roles_old = ['st_hall' => 'Зал (ескі)', 'st_other' => 'Басқада (ескі)'];
	$all_roles = $roles + $roles_old;
	$keys_sql = "'".implode("', '", array_keys($all_roles))."'";
	$wpos = zpay::w_pos();
	$pos_pay = []; foreach ($wpos as $pk => $pv) if (isset($roles[$pv[1]])) $pos_pay[$pk] = $pv[0];
	$pos_ord = array_flip(array_keys($wpos));
	$today_bd = date('Y-m-d', time() - 6 * 3600); // жұмыс күні 06:00-ден
	$has_b = $cmp && rnp_col_ok('company_pnl', 'branch_id');

	// Кезең (user 2026-12-20): Апта (стандарт) | Ай | Жыл — ?gm=w|m|y&gd=YYYY-MM-DD, бір кезең ‹ ›, болашақ жоқ.
	// Апта мен Айда бағандар — күндер (ұяшық өзгереді), Жылда — айлар (тек қосынды). $m_start/$m_end — кезеңнің басы мен соңы (соңы кірмейді).
	$gm = in_array(@$_GET['gm'], ['w', 'm', 'y'], true) ? $_GET['gm'] : (preg_match('/^20\d{2}-\d{2}$/', (string)@$_GET['m']) ? 'm' : 'w');
	$gd = (preg_match('/^20\d{2}-\d{2}-\d{2}$/', (string)@$_GET['gd']) && strtotime($_GET['gd'])) ? $_GET['gd'] : (preg_match('/^20\d{2}-\d{2}$/', (string)@$_GET['m']) ? $_GET['m'].'-01' : $today_bd);
	if ($gd > $today_bd) $gd = $today_bd;
	$m_names = ['', 'Қаңтар', 'Ақпан', 'Наурыз', 'Сәуір', 'Мамыр', 'Маусым', 'Шілде', 'Тамыз', 'Қыркүйек', 'Қазан', 'Қараша', 'Желтоқсан'];
	if ($gm == 'w') {
		[$m_start, $we] = zpay::range('w', $gd); $m_end = date('Y-m-d', strtotime("$we +1 day"));
		$title = zpay::period(['fmt' => 'w', 'd_from' => $m_start, 'd_to' => $we]);
		$prev_d = date('Y-m-d', strtotime("$m_start -7 day")); $step = '+7 day';
	} elseif ($gm == 'y') {
		$m_start = substr($gd, 0, 4).'-01-01'; $m_end = (substr($gd, 0, 4) + 1).'-01-01';
		$title = substr($gd, 0, 4).' жыл';
		$prev_d = (substr($gd, 0, 4) - 1).'-12-31'; $step = '+1 year';
	} else {
		$m_start = substr($gd, 0, 7).'-01'; $m_end = date('Y-m-d', strtotime("$m_start +1 month"));
		$title = $m_names[(int)substr($gd, 5, 2)].' '.substr($gd, 0, 4);
		$prev_d = date('Y-m-d', strtotime("$m_start -1 day")); $step = '+1 month';
	}
	$next_d = $m_end <= $today_bd ? $m_end : '';
	$m_last = min(date('Y-m-d', strtotime("$m_end -1 day")), $today_bd);
	$month = substr($m_start, 0, 7); // курьер есебі сілтемесі т.б. үшін
	// Бет табтары (user 2026-12-20): Смена (/team/zp.php) | ЗП (/team/zp.php?t=zp) | Жұмысшылар (/team/)
	// доступ (user 2026-12-20): Бастық — бәрі; Админ / Шеф / Раздача — тек Смена, өз топтарын белгілейді
	$can = $cmp ? zpay::shift_can($cmp, $user_id, @$user_right['positions_id']) : true;
	$boss = $can === true;
	if (!$boss && !$can) { header('location: /'); exit; }
	$can_p = function ($p) use ($can) { return $can === true || in_array($p, $can, true); };
	$view = ($boss && @$_GET['t'] == 'zp') ? 'zp' : 'shift';
	$pq = function ($d, $m = null) use ($gm) { return 't=zp&gm='.($m ?: $gm).'&gd='.$d; };
	$is_now = $m_start <= $today_bd && $today_bd < $m_end;
	$q_m = '?'.$pq($gd);
	$acc_lbl = ['w' => 'Аптада', 'm' => 'Айда', 'y' => 'Жылда'][$gm];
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
			$grid[mb_strtolower($w['name'])] = ['n' => $w['name'], 'p' => $w['pos'], 'fmt' => @$w['fmt'] ?: 'd', 'rate' => (int)$w['amount'], 'srt' => (int)$w['sort'], 'id' => (int)$w['id'], 'c' => [], 'part' => [], 's' => []];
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
		// рет Сменадағыдай (user 2026-12-20): Админ тобы, Курьер, Повар, әр топ ішінде Жұмысшылар тізіміндегі рет; қалғаны (маркетолог т.б.) соңында
		$g_ord = []; $gi = 0; foreach (zpay::shift_groups() as $gv) { foreach ($gv[2] as $pk) $g_ord[$pk] = $gi; $gi++; }
		uasort($grid, function ($a, $b) use ($pos_ord, $g_ord) { return [$g_ord[$a['p']] ?? 10, $a['srt'], $a['id'] ?? 999999] <=> [$g_ord[$b['p']] ?? 10, $b['srt'], $b['id'] ?? 999999]; });
		return $grid;
	};

	// ---------- Сақтау ----------
	$msg = ''; $bulk = null;
	if ($cmp && $_SERVER['REQUEST_METHOD'] == 'POST') {
		if (!hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) $msg = 'Бетті жаңартып, қайта көріңіз';
		else {
			$now = date('Y-m-d H:i:s'); $uid = (int)$user_id;
			$bq = $_GET; unset($bq['saved']); $back = '/team/zp.php?'.($bq ? http_build_query($bq).'&' : '').'saved='; // сол таб пен кезеңге қайтады
			$pd = (string)@$_POST['pday']; if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $pd) || !strtotime($pd) || $pd > $today_bd) $pd = $today_bd;
			if (!$boss && !isset($_POST['wadd'])) { header('location: '.$back.'deny'); exit; }
			if (isset($_POST['today'])) {
				// «Бүгінді жазу» терезесі (user 2026-12-20): әр адамның бүгінгі сомасы бір батырмамен. Бос — тимейді, 0 — жұмыс істемеді
				$n_ok = 0;
				foreach ((array)@$_POST['rows'] as $r) {
					$nm = zpay::clean_name(@$r['n']); $ps = (string)@$r['p']; $raw = trim((string)@$r['a']);
					if ($nm === '' || !isset($pos_pay[$ps]) || $raw === '') continue;
					zpay::put($cmp, $has_b, 0, $nm, $ps, 'd', $pd, $pd, max(0, $num($raw)), $uid, true); $n_ok++;
				}
				header('location: '.$back.'today'.$n_ok); exit;
			} else			if (isset($_POST['fill'])) {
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
				$bq = '?'.$pq($pd).'&';
				header('location: /team/zp.php'.$bq.'saved=sheet'.$n_ok.(!empty($_POST['tpl_save']) ? 't' : '')); exit;
			} elseif (isset($_POST['wadd'])) {
				// Сменадағы «+»: жұмысшыны тез тіркеу (аты, лауазымы, ставкасы), қаласа — сол күнгі сменаға бірден
				$nm = zpay::clean_name(@$_POST['name']); $ps = (string)@$_POST['k']; $a = max(0, $num(@$_POST['amount']));
				$e = function ($v) { return mysqli_real_escape_string(db::$connect, $v); };
				if ($nm === '') $msg = 'Атын жазыңыз';
				elseif (!isset($wpos[$ps]) || !$can_p($ps)) $msg = 'Лауазымын таңдаңыз';
				elseif (mysqli_num_rows(db::query("select id from company_staff_pay_tpl where company_id = '$cmp' and name = '".$e($nm)."'"))) $msg = '«'.$nm.'» тізімде бар';
				else {
					$rk = zpay::pos_rk($ps); $zp = $rk !== '' ? 1 : 0;
					$srt = (int)@mysqli_fetch_row(db::query("select IFNULL(MAX(sort), -1) + 1 from company_staff_pay_tpl where company_id = '$cmp'"))[0];
					db::query("insert into company_staff_pay_tpl (company_id, name, pos, row_key, fmt, amount, zp, sort, upd_dt) values ('$cmp', '".$e($nm)."', '$ps', '".($rk ?: $ps)."', 'd', '$a', '$zp', '$srt', '$now')");
					if (!empty($_POST['on'])) {
						db::query("insert ignore into company_staff_shift (company_id, day, name, pos, upd_by, ins_dt) values ('$cmp', '$pd', '".$e($nm)."', '$ps', '$uid', '$now')");
						if ($zp && $a > 0) zpay::put($cmp, $has_b, 0, $nm, $ps, 'd', $pd, $pd, $a, $uid, true);
					}
					header('location: '.$back.'wadd'); exit;
				}
			} elseif (isset($_POST['payout'])) {
				$nm = zpay::clean_name(@$_POST['name']); $a = $num(@$_POST['amount']);
				if ($nm === '' || $a <= 0) $msg = 'Кімге және қанша берілгенін жазыңыз';
				else {
					$adv = !empty($_POST['adv']); // аванс (user 2026-12-27): алдын ала берілген ақша, қалдықтан өзі ұсталады
					zpay::payout_add($cmp, $nm, $pd, $a, $adv, $uid);
					header('location: '.$back.($adv ? 'adv' : 'paid')); exit;
				}
			} elseif (isset($_POST['adj'])) {
				$kd = @$_POST['kind'] == 'b' ? 'b' : 'f'; $kw = $kd == 'b' ? 'бонус' : 'штраф';
				$nm = zpay::clean_name(@$_POST['name']); $a = $num(@$_POST['amount']);
				$why = mb_substr(trim(strip_tags((string)@$_POST['reason'])), 0, 200);
				if ($nm === '' || $a <= 0) $msg = 'Кімге және қанша '.$kw.' екенін жазыңыз';
				else {
					zpay::adj_add($cmp, $has_b, $kd, $nm, $pd, $a, $why, $uid);
					header('location: '.$back.'adj'.$kd); exit;
				}
			} elseif (isset($_POST['adj_del'])) {
				zpay::adj_del($cmp, $has_b, $_POST['adj_del'], $uid);
				header('location: '.$back.'del'); exit;
			} elseif (isset($_POST['payout_del'])) {
				zpay::payout_del($cmp, $_POST['payout_del']);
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
	elseif (strpos($saved, 'today') === 0) $msg = 'Бүгін '.(int)substr($saved, 5).' адамға жазылды, ОПиУ-ға түсті.';
	elseif ($saved == 'paid') $msg = 'Берілгені жазылды';
	elseif ($saved == 'adv') $msg = 'Аванс жазылды, қалдықтан ұсталды';
	elseif ($saved == 'adjf') $msg = 'Штраф жазылды';
	elseif ($saved == 'adjb') $msg = 'Бонус жазылды';
	elseif ($saved == 'wadd') $msg = 'Жұмысшы қосылды';
	elseif ($saved == 'deny') $msg = 'Бұған рұқсатыңыз жоқ';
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
	$sq_m = '';
	$shift = []; // [топ => [[n, p, on, a, r, h], ...]]
	$sh_len_t = '14';
	if ($cmp) {
		$sgr = zpay::shift_groups(); $g_of = []; foreach ($sgr as $gk => $gv) { $shift[$gk] = []; foreach ($gv[2] as $pk) $g_of[$pk] = $gk; }
		$on = []; $hrs = []; $q = db::query("select name, hours from company_staff_shift where company_id = '$cmp' and day = '$sd'");
		while ($q && $r = mysqli_fetch_row($q)) { $on[mb_strtolower($r[0])] = 1; if ($r[1] !== null) $hrs[mb_strtolower($r[0])] = (float)$r[1]; }
		$sh_len = zpay::shift_h($cmp);
		$sh_len_t = rtrim(rtrim(number_format($sh_len, 1, '.', ''), '0'), '.');
		$amt = []; $q = db::query("select name, amount from company_staff_pay where company_id = '$cmp' and fmt = 'd' and d_from = '$sd' and name is not null");
		while ($q && $r = mysqli_fetch_row($q)) $amt[mb_strtolower($r[0])] = (int)$r[1];
		$seen = []; $lnk = [];
		foreach (zpay::tpl_get($cmp) as $w) {
			if (!empty($w['user_id'])) $lnk[(int)$w['user_id']] = 1;
			if (!isset($g_of[$w['pos']])) continue;
			$pay = zpay::pos_rk($w['pos']) !== '';
			if ($pay && isset($w['zp']) && !(int)$w['zp']) continue;
			$k = mb_strtolower($w['name']); $seen[$k] = 1;
			$shift[$g_of[$w['pos']]][] = ['n' => $w['name'], 'p' => $w['pos'], 'on' => isset($on[$k]) || ($amt[$k] ?? 0) > 0, 'a' => $amt[$k] ?? null, 'r' => (int)round((int)$w['amount'] * (@$w['fmt'] == 'h' ? $sh_len : 1)), 'h' => $hrs[$k] ?? null, 'hr' => @$w['fmt'] == 'h'];
		}
		// жүйедегі курьерлер (жалақы тізімінде жоқ болса да) — тек Курьер тобы Сменада болса
		$q = !isset($sgr['courier']) ? false : db::query("select u.id, u.name, u.surname from company_staff s inner join user u on u.id = s.user_id where s.company_id = '$cmp' and s.positions_id = 6 and IFNULL(s.archive, 0) = 0 order by u.name");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$nm = zpay::clean_name($r['name'].' '.$r['surname']); $k = mb_strtolower($nm);
			if ($nm === '' || isset($lnk[(int)$r['id']]) || isset($seen[$k])) continue;
			$seen[$k] = 1; $shift['courier'][] = ['n' => $nm, 'p' => 'courier', 'on' => isset($on[$k]), 'a' => null, 'r' => 0, 'h' => $hrs[$k] ?? null];
		}
	}

	// ---------- Кесте ----------
	$grid = $cmp ? $build() : [];
	$ids = []; foreach ($cmp ? zpay::tpl_get($cmp, true) : [] as $w) $ids[mb_strtolower($w['name'])] = (int)$w['id'];
	$bal = $cmp ? zpay::balances($cmp, $m_start, $m_end, $today_bd) : [];
	$bal_od = []; // ашық күнгі қалдық (сол күнге дейінгі)
	if ($cmp && $gm != 'y') { $od0 = (string)@$_GET['od']; if (in_array($od0, $days, true) && $od0 != $today_bd) foreach (zpay::balances($cmp, $m_start, $m_end, $od0) as $bk => $bv) $bal_od[$bk] = $bv['bal']; }
	foreach ($bal as $k => $v) if (!isset($grid[$k]) && ($v['bal'] != 0 || $v['paid'] != 0 || $v['fine'] != 0 || $v['bonus'] != 0)) $grid[$k] = ['n' => $k, 'p' => '', 'fmt' => 'x', 'rate' => 0, 'c' => [], 'part' => [], 's' => [], 'old' => 1];
	$day_tot = array_fill_keys($days, 0); $sug_n = array_fill_keys($days, 0); $sug_s = array_fill_keys($days, 0);
	$tot = ['acc' => 0, 'bonus' => 0, 'fine' => 0, 'paid' => 0, 'bal' => 0]; $wm = [];
	foreach ($grid as $k => $g) {
		$b0 = $bal[$k] ?? ['acc' => 0, 'bonus' => 0, 'fine' => 0, 'paid' => 0, 'bal' => 0];
		$grid[$k] += $b0; foreach ($tot as $t => $v) $tot[$t] += $b0[$t];
		foreach ($g['c'] as $d => $v) if (isset($day_tot[$d])) $day_tot[$d] += $v;
		foreach ($g['part'] as $d => $v) if (isset($day_tot[$d])) $day_tot[$d] += $v;
		foreach ($g['s'] as $d => $v) { $sug_n[$d]++; $sug_s[$d] += $v; }
		if (in_array($g['fmt'], ['w', 'm'], true) && $g['p'] !== '') $wm[$k] = $g;
	}
	// Жыл: бағандар — айлар (тек қосынды)
	$ycols = []; $ytot = [];
	if ($gm == 'y') {
		for ($t = strtotime($m_start); date('Y-m', $t) <= substr($m_last, 0, 7); $t = strtotime('+1 month', $t)) $ycols[date('Y-m', $t)] = mb_substr($m_names[(int)date('n', $t)], 0, 3);
		foreach ($grid as $k => $g) { $grid[$k]['ym'] = [];
			foreach ([$g['c'], $g['part']] as $src) foreach ($src as $d => $v) { $ym = substr($d, 0, 7); $grid[$k]['ym'][$ym] = ($grid[$k]['ym'][$ym] ?? 0) + $v; $ytot[$ym] = ($ytot[$ym] ?? 0) + $v; } }
	}
	// «Жалақы берілді» терезесі: таңдалған күннің сменасы (user 2026-12-22), соңғы 62 күн
	$due = $cmp ? zpay::day_due($cmp, min($m_start, date('Y-m-d', strtotime("$today_bd -62 day"))), $today_bd) : [];
	$n_people = 0; foreach ($grid as $g) if (empty($g['old'])) $n_people++;
	// Апталық/айлық төлем: осы кезеңдегі жазбасы
	foreach ($wm as $k => $g) {
		[$fr, $to] = zpay::range($g['fmt'], $today_bd);
		$e = mysqli_fetch_assoc(db::query("select amount from company_staff_pay where company_id = '$cmp' and name = '".mysqli_real_escape_string(db::$connect, $g['n'])."' and fmt = '".$g['fmt']."' and d_from = '$fr' limit 1"));
		$wm[$k]['per'] = zpay::period(['fmt' => $g['fmt'], 'd_from' => $fr, 'd_to' => $to]);
		$wm[$k]['cur'] = $e ? (int)$e['amount'] : null;
	}
	$people = ($cmp && $bulk) ? zpay::people($cmp) : [];

	// ---------- Кезеңде берілгендер (Жалақы берілді поп-апында, өшіруге болады) ----------
	$payouts = [];
	$q = $cmp ? db::query("select * from company_staff_payout where company_id = '$cmp' and day >= '$m_start' and day < '$m_end' order by day desc, id desc") : false;
	while ($q && $r = mysqli_fetch_assoc($q)) $payouts[] = $r;
	// Ашық күн (user 2026-12-21): бүгін — әрдайым ашық; өткен күн — тақырыбын басқанда ашылады (Бонус | Штраф | Берілді | Қалдық)
	$od = (string)@$_GET['od'];
	if ($gm == 'y' || !in_array($od, $days, true)) $od = ($gm != 'y' && $od !== '-' && in_array($today_bd, $days, true)) ? $today_bd : '';
	$paid_l = []; $adv_l = []; foreach ($payouts as $r) if ($r['day'] == $od) { $pk = mb_strtolower($r['name']); if (!empty($r['adv'])) $adv_l[$pk] = ($adv_l[$pk] ?? 0) + (int)$r['amount']; else $paid_l[$pk] = ($paid_l[$pk] ?? 0) + (int)$r['amount']; } // соңғы (бүгінгі) күні берілгені
	$adjs = [];
	$q = $cmp ? db::query("select * from company_staff_adj where company_id = '$cmp' and day >= '$m_start' and day < '$m_end' order by day desc, id desc") : false;
	while ($q && $r = mysqli_fetch_assoc($q)) $adjs[] = $r;
	$adj_l = []; foreach ($adjs as $r) if ($r['day'] == $od) { $pk = mb_strtolower($r['name']); $adj_l[$pk]['b'] = ($adj_l[$pk]['b'] ?? 0) + ($r['kind'] == 'b' ? (int)$r['amount'] : 0); $adj_l[$pk]['f'] = ($adj_l[$pk]['f'] ?? 0) + ($r['kind'] == 'f' ? (int)$r['amount'] : 0); } // соңғы күнгі бонус/штраф

	$dview = function ($d) { return date('d.m', strtotime($d)); };
	$zp_cnt = $cmp ? zpay::team_cnt($cmp) : 0;
	// «Бүгінді жазу» терезесінің тізімі: күндік жалақылы адамдар, Сменадағы ретпен; мәні — бүгін жазылғаны, жоқ болса ставкасы
	$td_rows = [];
	if ($cmp) {
		$td_got = []; $q = db::query("select name, amount from company_staff_pay where company_id = '$cmp' and fmt = 'd' and d_from = '$today_bd' and name is not null");
		while ($q && $r = mysqli_fetch_row($q)) $td_got[mb_strtolower($r[0])] = (int)$r[1];
		// тек бүгін сменада барлар (user 2026-12-20): Сменада белгіленген не бүгін сомасы жазылған
		$td_sh = []; $q = db::query("select name from company_staff_shift where company_id = '$cmp' and day = '$today_bd'");
		while ($q && $r = mysqli_fetch_row($q)) $td_sh[mb_strtolower($r[0])] = 1;
		$g_ord = []; $gi = 0; foreach (zpay::shift_groups() as $gv) { foreach ($gv[2] as $pk) $g_ord[$pk] = $gi; $gi++; }
		foreach (zpay::tpl_get($cmp) as $w) {
			if (!isset($pos_pay[$w['pos']]) || (isset($w['zp']) && !(int)$w['zp']) || (@$w['fmt'] ?: 'd') != 'd') continue;
			$k = mb_strtolower($w['name']);
			if (!isset($td_sh[$k]) && ($td_got[$k] ?? 0) <= 0) continue;
			$td_rows[] = ['n' => $w['name'], 'p' => $w['pos'], 'got' => isset($td_got[$k]), 'v' => $td_got[$k] ?? ((int)$w['amount'] > 0 ? (int)$w['amount'] : null), 'r' => (int)$w['amount'], 'o' => [$g_ord[$w['pos']] ?? 10, (int)$w['sort'], (int)$w['id']]];
		}
		usort($td_rows, function ($a, $b) { return $a['o'] <=> $b['o']; });
	}
	$td_n = 0; foreach ($td_rows as $x) if ($x['got']) $td_n++;

	// site setting
	$menu_name = 'zp';
	$page_name = 'Жалақы';
	$css = ['stats', 'opiu', 'clients', 'loyalty', 'promo', 'zp'];
	$js = ['st_pick'];
?>
<? include "../block/header.php"; ?>

<div class="bl_c cl_page pm_page zp_page">

	<? if (!$cmp): ?>
		<div class="cl_box"><div class="cl_empty">Алдымен жоғарыдан компанияны таңдаңыз</div></div>
	<? else: $zp_tab = $view; $zp_btns = $boss; $zp_full = $boss; include "tabs.php"; ?>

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
						<? foreach (zpay::w_pos_on($cmp) as $k => $pv): ?><option value="<?=$k?>"<?=($pk == $k ? ' selected' : '')?>><?=$pv[0]?><?=(isset($pos_pay[$k]) ? '' : ' — жалақыға жазылмайды')?></option><? endforeach ?>
					</select></td>
					<td class="zp_num"><div class="lc_inp_w zp_a"><input type="number" name="rows[<?=$i?>][a]" class="cl_inp zp_sum_i" min="0" step="1" value="<?=(int)$a?>"><span>₸</span></div></td>
				</tr>
			<? endforeach ?>
			<tr class="zp_tot"><td>Барлығы</td><td><?=count($bulk['rows'])?> адам</td><td class="zp_num zp_sum_t"><?=clients::sum($t0)?></td></tr>
		</table>
		<div class="zp_bulk_f">
			<label class="zp_tplchk"><input type="checkbox" name="tpl_save" value="1" checked> Жұмысшылар тізіміне тіркеу (лауазымы мен ставкасы есте қалады)</label>
			<a class="cl_btn cl_btn_light" href="/team/zp.php<?=$q_m?>" data-ajx=".zp_page">Болдырмау</a>
			<button type="submit" name="bulk" value="1" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> Кестеге жазу</button>
		</div>
	</form>
	<? endif ?>

	<? if ($view == 'shift'): ?>
	<!-- Күндік смена -->
	<!-- кезең: ОПиУ бетіндегідей (st_bar: rnp_seg + st_nav) -->
	<div class="st_bar zp_bar" data-ajx-nav=".zp_page">
			<div class="st_nav">
				<a class="st_nav_b" href="?sd=<?=$sd_prev.$sq_m?>" aria-label="Алдыңғы күн"><i class="far fa-chevron-left"></i></a>
				<div class="st_nav_t" data-pick="1" data-mode="d" data-d="<?=$sd?>" data-today="<?=$today_bd?>" data-url="?sd={d}"><?=$dview($sd)?><?=($sd == $today_bd ? ' · бүгін' : '')?></div>
				<? if ($sd_next): ?><a class="st_nav_b" href="?sd=<?=$sd_next.$sq_m?>" aria-label="Келесі күн"><i class="far fa-chevron-right"></i></a><? else: ?><span class="st_nav_b zp_nav_off"><i class="far fa-chevron-right"></i></span><? endif ?>
			</div>
	</div>
	<div class="cl_box zp_shbox">
		<div class="cl_box_h zp_sum_h">
			<div>Смена<span class="zp_hsub">Кім жұмыста болды — басып белгілеңіз. Жалақысы ставкасымен өзі жазылады, белгісіз адамға 0. Аз не көп істесе, қасына сағатын жазыңыз (24-ке дейін): сома = ставка × сағат / <?=$sh_len_t?>. Маркетологқа күн сайын өзі жазылады.</span></div>
			<label class="zp_shlen" title="Бір смена неше сағат (ставка осыған)">Смена<input type="text" inputmode="decimal" class="zp_shlen_i" value="<?=$sh_len_t?>" data-v="<?=$sh_len_t?>"<?=($boss ? '' : ' disabled')?>>сағ</label>
		</div>
		<div class="zp_shg">
			<? foreach (zpay::shift_groups() as $gk => $gv): $slist = $shift[$gk] ?? []; if (!empty($gv[3]) && !$slist) continue; $n_on = 0; foreach ($slist as $x) if ($x['on']) $n_on++; ?>
				<div class="zp_shc zp_shc_c<?=(($sh_ci = ($sh_ci ?? -1) + 1) % 7)?>">
					<div class="zp_shc_h"><i class="fal <?=$gv[1]?>"></i> <?=$gv[0]?><b><?=$n_on?> / <?=count($slist)?></b>
						</div>
					<? if (!$slist): ?><div class="zp_mut zp_shc_e">Ешкім жоқ</div><? endif ?>
					<? foreach ($slist as $x): ?>
						<? $hv = $x['h'] !== null ? rtrim(rtrim(number_format($x['h'], 1, '.', ''), '0'), '.') : ''; ?>
						<div class="zp_shr<?=($x['on'] ? ' zp_shr_on' : '')?>">
						<button type="button" class="zp_shi<?=($x['on'] ? ' zp_shi_on' : '')?><?=($can_p($x['p']) ? '' : ' zp_shi_ro')?>"<?=($can_p($x['p']) ? '' : ' disabled title="Белгілеуге рұқсат жоқ"')?> data-n="<?=htmlspecialchars($x['n'])?>" data-p="<?=$x['p']?>" data-d="<?=$sd?>">
							<i class="fal fa-<?=($x['on'] ? 'check-square' : 'square')?>"></i><span><?=htmlspecialchars($x['n'])?></span>
							<em><?=($x['p'] == 'courier' ? 'факт' : ($x['a'] !== null ? ($x['a'] ? $sp($x['a']) : '0') : ($x['r'] ? $sp($x['r']) : '')))?></em>
						</button>
						<? if ($x['on']): ?><label class="zp_shh" title="Неше сағат жұмыс істеді (бос = толық смена <?=$sh_len_t?> сағ)"><input type="text" inputmode="decimal" class="zp_shh_i" value="<?=$hv?>" placeholder="<?=$sh_len_t?>"<?=($can_p($x['p']) ? '' : ' disabled')?> data-n="<?=htmlspecialchars($x['n'])?>" data-p="<?=$x['p']?>" data-d="<?=$sd?>" data-v="<?=$hv?>"><span>сағ</span></label><? endif ?>
						</div>
					<? endforeach ?>
					<? $g_ok = empty($gv[3]) ? array_values(array_filter($gv[2], $can_p)) : []; if ($g_ok): ?><button type="button" class="zp_shadd" data-g="<?=$gk?>" data-pos="<?=$g_ok[count($g_ok) - 1]?>"><i class="fal fa-plus"></i> Қосу</button><? endif ?>
				</div>
			<? endforeach ?>
		</div>
	</div>

	<? endif ?>

	<? if ($view == 'zp'): ?>
	<!-- ЗП кестесі -->
	<div class="st_bar zp_bar" data-ajx-nav=".zp_page">
				<div class="rnp_seg"><? foreach (['w' => 'Апта', 'm' => 'Ай', 'y' => 'Жыл'] as $mk => $mn): ?><a class="rnp_seg_i<?=($gm == $mk ? ' rnp_seg_act' : '')?>" href="?<?=$pq($today_bd, $mk)?>"><?=$mn?></a><? endforeach ?></div>
			<div class="st_nav">
				<a class="st_nav_b" href="?<?=$pq($prev_d)?>" aria-label="Алдыңғы"><i class="far fa-chevron-left"></i></a>
				<div class="st_nav_t" data-pick="1" data-mode="<?=$gm?>" data-d="<?=$gd?>" data-today="<?=$today_bd?>" data-url="?t=zp&amp;gm=<?=$gm?>&amp;gd={d}"><?=$title?></div>
				<? if ($next_d): ?><a class="st_nav_b" href="?<?=$pq($next_d)?>" aria-label="Келесі"><i class="far fa-chevron-right"></i></a><? else: ?><span class="st_nav_b zp_nav_off"><i class="far fa-chevron-right"></i></span><? endif ?>
			</div>
			<? if ($cmp): ?><button type="button" class="zp_tdb zp_md_open<?=($td_n ? ' zp_tdb_ok' : '')?>" data-md="zp_md_today"><i class="fal fa-<?=($td_n ? 'check-circle' : 'pen')?>"></i><span>Бүгінді жазу<em><?=$dview($today_bd)?> · <?=(!$td_rows ? 'сменада ешкім жоқ' : ($td_n ? $td_n.'/'.count($td_rows).' жазылды' : count($td_rows).' адам сменада'))?></em></span></button><? endif ?>
	</div>
	<div class="cl_box zp_gbox">
		<div class="cl_box_h zp_sum_h">
			<div>ЗП кестесі</div>
		</div>

		<? if (!$grid): ?>
			<div class="cl_empty zp_empty">Кестеде әзірге ешкім жоқ. <a href="/team/?add=1">Жұмысшы қосыңыз</a> («ЗП беріледі» қосулы болсын) не <a href="#" class="zp_md_open" data-md="zp_md_wa">WhatsApp тізімін қойып</a> бірден тіркеңіз.</div>
		<? else: ?>
		<form class="zp_gform" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
			<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
			<div class="zp_gtop">
				<? if ($gm == 'y'): ?>
					<span class="zp_mut">Жыл бойынша айлардың қосындысы. Өзгерту үшін Апта не Ай таңдаңыз.</span>
				<? endif ?>
				<div class="zp_leg"><span><i class="zp_lg zp_lg_s"></i> жазылды</span><span><i class="zp_lg zp_lg_p"></i> сұр — ставкамен дайын, әлі жазылмаған</span><span><b>0</b> — жұмыс істемеді</span></div>
			</div>
			<div class="zp_gw">
				<table class="zp_g zp_g2">
					<? $odq = '?'.$pq($gd).'&od='; $od_tot = ['b' => 0, 'f' => 0, 'p' => array_sum($paid_l), 'a' => array_sum($adv_l), 'bal' => 0]; foreach ($adj_l as $x) { $od_tot['b'] += $x['b'] ?? 0; $od_tot['f'] += $x['f'] ?? 0; } ?>
					<thead><tr>
						<th class="zp_gn"<?=($od ? ' rowspan="2"' : '')?>>Жұмысшы</th>
						<th class="zp_gt zp_s0"<?=($od ? ' rowspan="2"' : '')?>>Стандарт</th><th class="zp_gt zp_s1"<?=($od ? ' rowspan="2"' : '')?> title="<?=$acc_lbl?> есептелгені">Жалпы</th>
						<? if ($gm == 'y'): foreach ($ycols as $ym => $yn): ?><th class="zp_gd<?=($ym == substr($today_bd, 0, 7) ? ' zp_today' : '')?>"><b><?=$yn?></b><span><?=substr($ym, 0, 4)?></span></th><? endforeach; else: ?>
						<? foreach ($days as $d): $dn = (int)date('j', strtotime($d)); $fb = ($d < $today_bd) ? '<a class="zp_dexp" href="'.$odq.$d.'" title="'.$dn.'-күнді ашу: бонус, штраф, берілді, қалдық"><i class="fal fa-chevron-down"></i> ашу</a>' : ''; ?>
							<? if ($d == $od): ?>
							<th class="zp_gd zp_lgrp<?=($d == $today_bd ? ' zp_today' : '')?>" colspan="5"><? if ($d != $today_bd): ?><a class="zp_dlnk" href="<?=$odq?>-" title="Жабу"><? endif ?><b><?=$dn?></b><span><?=$wd[date('N', strtotime($d))]?><?=($d == $today_bd ? ' · бүгін' : '')?></span><? if ($d != $today_bd): ?></a><a class="zp_dexp zp_dexp_on" href="<?=$odq?>-" title="Жабу"><i class="fal fa-chevron-up"></i> жабу</a><? endif ?></th>
							<? else: ?>
							<th<?=($od ? ' rowspan="2"' : '')?> class="zp_gd<?=(date('N', strtotime($d)) >= 6 ? ' zp_we' : '')?>"><a class="zp_dlnk" href="<?=$odq.$d?>" title="<?=$dn?>-күнді ашу: бонус, штраф, берілді, қалдық"><b><?=$dn?></b><span><?=$wd[date('N', strtotime($d))]?></span></a><?=$fb?></th>
							<? endif ?>
						<? endforeach; endif ?>
					</tr><? if ($od): ?><tr class="zp_lsub">
						<th class="zp_gt zp_sx zp_lday">Бонус</th><th class="zp_gt zp_sx zp_lday">Штраф</th><th class="zp_gt zp_sx zp_lday" title="Алдын ала берілген ақша, қалдықтан ұсталады">Аванс</th><th class="zp_gt zp_s2 zp_lday">Берілді</th><th class="zp_gt zp_s3 zp_lday" title="<?=$dview($od)?> күнге дейінгі: есептелгені + бонус − штраф − аванс − берілгені">Қалдық</th>
					</tr><? endif ?></thead>
					<tbody>
					<? foreach ($grid as $k => $g): $ed = in_array($g['fmt'], ['d', 'h'], true) && $g['p'] !== ''; $gb = ($od && $od != $today_bd) ? ($bal_od[$k] ?? 0) : $g['bal']; $od_tot['bal'] += $gb; ?>
						<tr data-n="<?=htmlspecialchars($g['n'])?>" data-p="<?=$g['p']?>"<?=(!empty($g['old']) ? ' class="zp_gold"' : '')?>>
							<td class="zp_gn"><? if (isset($ids[$k])): ?><a href="/team/?w=<?=$ids[$k]?>"><?=htmlspecialchars($g['n'])?></a><? else: ?><b><?=htmlspecialchars($g['n'])?></b><? endif ?>
								<span><?=($g['p'] ? zpay::pos_name($g['p']) : 'тізімде жоқ')?><?=($g['fmt'] != 'd' && $g['fmt'] != 'x' ? ' · '.mb_strtolower(zpay::$fmts[$g['fmt']]) : '')?></span></td>
							<td class="zp_gt zp_s0 zp_mut"><?=($g['rate'] ? $sp($g['rate']).($g['fmt'] == 'h' ? '<span class="zp_sub">сағатына</span>' : ($g['fmt'] == 'w' ? '<span class="zp_sub">аптасына</span>' : ($g['fmt'] == 'm' ? '<span class="zp_sub">айына</span>' : ''))) : '—')?></td>
							<td class="zp_gt zp_s1"><b class="zp_acc" data-x="<?=$g['acc']?>"><?=$sp($g['acc'])?></b></td>
							<? if ($gm == 'y'): foreach ($ycols as $ym => $yn): ?><td class="zp_gc zp_gy<?=($ym == substr($today_bd, 0, 7) ? ' zp_today' : '')?>"><?=(!empty($g['ym'][$ym]) ? $sp($g['ym'][$ym]) : '')?></td><? endforeach; else: ?>
							<? foreach ($days as $d): if ($d == $od): $ab = $adj_l[$k]['b'] ?? 0; $af = $adj_l[$k]['f'] ?? 0; ?>
								<td class="zp_gt zp_sx zp_lday"><button type="button" class="zp_payb zp_adjb zp_bonb" data-k="b" data-d="<?=$od?>" title="Бонус жазу"><?=($ab ? '+'.$sp($ab) : '')?><i class="zp_pmi">+</i></button></td>
								<td class="zp_gt zp_sx zp_lday"><button type="button" class="zp_payb zp_adjb zp_fineb" data-k="f" data-d="<?=$od?>" title="Штраф жазу"><?=($af ? '−'.$sp($af) : '')?><i class="zp_pmi">−</i></button></td>
								<td class="zp_gt zp_sx zp_lday"><button type="button" class="zp_payb zp_advb" data-adv="1" data-d="<?=$od?>" title="Аванс жазу"><?=(!empty($adv_l[$k]) ? $sp($adv_l[$k]) : '')?><i class="zp_pmi">+</i></button></td>
								<td class="zp_gt zp_s2 zp_lday"><button type="button" class="zp_payb" data-d="<?=$od?>" data-bal="<?=max(0, (int)$g['bal'])?>" title="Жалақы берілді деп жазу"><?=(!empty($paid_l[$k]) ? $sp($paid_l[$k]) : '')?><i class="fal fa-plus-circle"></i></button></td>
								<td class="zp_gt zp_s3 zp_lday<?=($od == $today_bd ? ' zp_bal' : '')?><?=($gb > 0 ? ' zp_owe' : ($gb < 0 ? ' zp_over' : ''))?>" data-x="<?=$gb?>"><?=$sp($gb)?></td>
							<? else: ?>
								<td class="zp_gc<?=($d == $today_bd ? ' zp_today' : '')?>"><? if ($ed): $v = $g['c'][$d] ?? null; ?><input class="zp_c<?=($v === 0 ? ' zp_c0' : '')?>" inputmode="numeric" data-d="<?=$d?>" data-v="<?=($v === null ? '' : $v)?>" value="<?=($v === null ? '' : $sp($v))?>"<?=(isset($g['s'][$d]) ? ' placeholder="'.$sp($g['s'][$d]).'"' : '')?> aria-label="<?=htmlspecialchars($g['n'])?>, <?=$dview($d)?>"><? elseif (!empty($g['part'][$d])): ?><span class="zp_cp"><?=$sp($g['part'][$d])?></span><? endif ?></td>
							<? endif; endforeach; endif ?>
						</tr>
					<? endforeach ?>
					</tbody>
					<tfoot><tr>
						<td class="zp_gn">Барлығы</td>
						<td class="zp_gt zp_s0"></td><td class="zp_gt zp_s1"><b class="zp_tacc" data-x="<?=$tot['acc']?>"><?=$sp($tot['acc'])?></b></td>
						<? if ($gm == 'y'): foreach ($ycols as $ym => $yn): ?><td class="zp_gc zp_gy"><?=(!empty($ytot[$ym]) ? $sp($ytot[$ym]) : '')?></td><? endforeach; else: ?>
						<? foreach ($days as $d): if ($d == $od): ?><td class="zp_gt zp_sx zp_lday zp_pm_b"><?=($od_tot['b'] ? '+'.$sp($od_tot['b']) : '')?></td><td class="zp_gt zp_sx zp_lday zp_pm_f"><?=($od_tot['f'] ? '−'.$sp($od_tot['f']) : '')?></td><td class="zp_gt zp_sx zp_lday zp_pm_a"><?=($od_tot['a'] ? $sp($od_tot['a']) : '')?></td><td class="zp_gt zp_s2 zp_lday"><?=($od_tot['p'] ? $sp($od_tot['p']) : '')?></td><td class="zp_gt zp_s3 zp_lday<?=($od == $today_bd ? ' zp_tbal' : '')?>" data-x="<?=$od_tot['bal']?>"><?=$sp($od_tot['bal'])?></td>
						<? else: ?><td class="zp_gc zp_dt<?=($d == $today_bd ? ' zp_today' : '')?>" data-d="<?=$d?>" data-x="<?=$day_tot[$d]?>"><?=($day_tot[$d] ? $sp($day_tot[$d]) : '')?></td><? endif; endforeach; endif ?>
					</tr></tfoot>
				</table>
			</div>
		</form>
		<div class="cl_small zp_note">Жалақы бергенде «Берілді» бағанындағы <i class="fal fa-plus-circle"></i> басыңыз, алдын ала берсеңіз — «Аванс» бағанынан: ол қалдықтан өзі ұсталады. Ұяшықты басып сома жазыңыз, Enter не басқа жерді басқанда өзі сақталады және ОПиУ-ға түседі. Бос ұяшық — сұр ұсыныс қайта шығады. Күн астындағы «ашу» сол күннің бонус, штраф, берілді, қалдығын ашады. «Жалпы» — таңдалған кезеңде (<?=mb_strtolower($acc_lbl)?>) есептелгені, «Бонус» <i class="fal fa-plus-circle"></i> мен «Штраф» <i class="fal fa-minus-circle"></i> — себебімен жазылады: бонус Қалдыққа және ОПиУ-дағы жалақыға қосылады, штраф азайтады. «Қалдық» — бүгінге дейінгі есептелгені + бонус − штраф − берілгені, қанша қарызбыз.</div>
		<? endif ?>
	</div>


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


	<? endif ?>

	<!-- Смена «+»: жұмысшы қосу -->
	<div class="zp_md" id="zp_md_add" hidden>
		<div class="zp_md_bg zp_md_x"></div>
		<form class="zp_md_c" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
			<div class="zp_md_h"><b><i class="fal fa-user-plus"></i> Жұмысшы қосу</b><span class="zp_md_x" role="button" aria-label="Жабу"><i class="fal fa-times"></i></span></div>
			<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>"><input type="hidden" name="pday" value="<?=$sd ?? $today_bd?>">
			<label><span>Аты</span><input type="text" name="name" class="cl_inp" maxlength="80" placeholder="Мысалы: Опер-3" required></label>
			<label><span>Лауазымы</span><select name="k" class="cl_inp" id="zp_add_k">
				<? foreach (zpay::shift_groups() as $gk => $gv): if (!empty($gv[3])) continue; ?><optgroup label="<?=$gv[0]?>" data-g="<?=$gk?>"><? foreach ($gv[2] as $pk): if (!$can_p($pk)) continue; ?><option value="<?=$pk?>" data-pay="<?=(zpay::pos_rk($pk) !== '' ? 1 : 0)?>"><?=zpay::pos_name($pk)?></option><? endforeach ?></optgroup><? endforeach ?>
			</select></label>
			<label class="zp_add_r"><span>Күндік ставка</span><div class="lc_inp_w"><input type="number" name="amount" class="cl_inp" min="0" step="1" placeholder="13000"><span>₸</span></div></label>
			<label class="zp_tplchk"><input type="checkbox" name="on" value="1" checked> <?=$dview($sd ?? $today_bd)?> сменасында болды</label>
			<button type="submit" name="wadd" value="1" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> Қосу</button>
		</form>
	</div>

	<!-- Поп-аптар: Жалақы берілді, WhatsApp тізімі -->
	<div class="zp_md" id="zp_md_pay" hidden>
		<div class="zp_md_bg zp_md_x"></div>
		<form class="zp_md_c" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
			<div class="zp_md_h"><b><i class="fal fa-hand-holding-usd"></i> <span id="zp_pay_t">Жалақы берілді</span></b><span class="zp_md_x" role="button" aria-label="Жабу"><i class="fal fa-times"></i></span></div>
			<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
			<div class="zp_adj_k zp_pay_k"><label><input type="radio" name="adv" value="0" checked><span><i class="fal fa-check"></i> Берілді</span></label><label><input type="radio" name="adv" value="1"><span><i class="fal fa-hand-holding-usd"></i> Аванс</span></label></div>
			<label><span>Кімге</span><select name="name" class="cl_inp" id="zp_pay_n" required><option value="">— таңдаңыз —</option><? foreach ($grid as $k => $g): ?><option value="<?=htmlspecialchars($g['n'])?>" data-bal="<?=max(0, (int)$g['bal'])?>" data-raw="<?=(int)$g['bal']?>" data-due="<?=htmlspecialchars(json_encode($due[$k] ?? new stdClass()))?>"><?=htmlspecialchars($g['n'])?><?=($g['bal'] > 0 ? ' · қалдық '.$sp($g['bal']) : '')?></option><? endforeach ?></select></label>
			<label><span>Сома</span><div class="lc_inp_w"><input type="number" name="amount" id="zp_pay_a" class="cl_inp" min="1" step="1" placeholder="0" required><span>₸</span></div></label>
			<div class="zp_pay_q" id="zp_pay_q" hidden></div>
			<div class="zp_pay_n" id="zp_pay_h" hidden></div>
			<label><span>Күні</span><input type="date" name="pday" class="cl_inp" value="<?=$today_bd?>" max="<?=$today_bd?>"></label>
			<button type="submit" name="payout" value="1" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> <span id="zp_pay_b">Берілді</span></button>
			<? if ($payouts): ?>
				<div class="zp_sec">Берілгендер · <?=$title?></div>
				<? foreach ($payouts as $r): ?>
					<div class="zp_pay_i"><span class="zp_mut"><?=$dview($r['day'])?></span><b><?=htmlspecialchars($r['name'])?><?=!empty($r['adv']) ? ' <span class="zp_mut">аванс</span>' : ''?></b><span><?=clients::sum($r['amount'])?></span>
						<button type="submit" name="payout_del" value="<?=(int)$r['id']?>" formnovalidate class="pm_lnk pm_del" data-ask-danger data-ask="<?=htmlspecialchars($r['name'])?> · <?=$dview($r['day'])?> берілгенін өшіреміз бе?" title="Өшіру"><i class="fal fa-trash-alt"></i></button></div>
				<? endforeach ?>
			<? endif ?>
		</form>
	</div>
	<div class="zp_md" id="zp_md_adj" hidden>
		<div class="zp_md_bg zp_md_x"></div>
		<form class="zp_md_c" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
			<div class="zp_md_h"><b><i class="fal fa-balance-scale"></i> Бонус / Штраф</b><span class="zp_md_x" role="button" aria-label="Жабу"><i class="fal fa-times"></i></span></div>
			<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
			<div class="zp_adj_k"><label><input type="radio" name="kind" value="b"><span><i class="fal fa-plus-circle"></i> Бонус</span></label><label><input type="radio" name="kind" value="f" checked><span><i class="fal fa-minus-circle"></i> Штраф</span></label></div>
			<label><span>Кімге</span><select name="name" class="cl_inp" id="zp_adj_n" required><option value="">— таңдаңыз —</option><? foreach ($grid as $g): ?><option value="<?=htmlspecialchars($g['n'])?>"><?=htmlspecialchars($g['n'])?></option><? endforeach ?></select></label>
			<label><span>Сома</span><div class="lc_inp_w"><input type="number" name="amount" id="zp_adj_a" class="cl_inp" min="1" step="1" placeholder="0" required><span>₸</span></div></label>
			<label><span>Себебі</span><input type="text" name="reason" class="cl_inp" maxlength="200" id="zp_adj_r" placeholder="мысалы: кешікті, ыдыс сынды"></label>
			<label><span>Күні</span><input type="date" name="pday" class="cl_inp" value="<?=$today_bd?>" max="<?=$today_bd?>"></label>
			<button type="submit" name="adj" value="1" class="cl_btn zp_adj_btn"><i class="fal fa-check"></i> <span>Жазу</span></button>
			<? if ($adjs): ?>
				<div class="zp_sec">Бонус пен штрафтар · <?=$title?></div>
				<? foreach ($adjs as $r): $rb = $r['kind'] == 'b'; ?>
					<div class="zp_pay_i zp_adj_i <?=($rb ? 'zp_adj_ib' : 'zp_adj_if')?>"><span class="zp_mut"><?=$dview($r['day'])?></span><b><?=htmlspecialchars($r['name'])?><? if ($r['reason'] !== null && $r['reason'] !== ''): ?><em><?=htmlspecialchars($r['reason'])?></em><? endif ?></b><span><?=($rb ? '+' : '−').clients::sum($r['amount'])?></span>
						<button type="submit" name="adj_del" value="<?=(int)$r['id']?>" formnovalidate class="pm_lnk pm_del" data-ask-danger data-ask="<?=htmlspecialchars($r['name'])?> · <?=$dview($r['day'])?> <?=($rb ? 'бонусын' : 'штрафын')?> өшіреміз бе?" title="Өшіру"><i class="fal fa-trash-alt"></i></button></div>
				<? endforeach ?>
			<? endif ?>
		</form>
	</div>
	<? if ($cmp): $wdn = ['Жексенбі', 'Дүйсенбі', 'Сейсенбі', 'Сәрсенбі', 'Бейсенбі', 'Жұма', 'Сенбі'][(int)date('w', strtotime($today_bd))]; ?>
	<div class="zp_md" id="zp_md_today" hidden>
		<div class="zp_md_bg zp_md_x"></div>
		<form class="zp_md_c zp_md_td" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
			<div class="zp_md_h"><b><i class="fal fa-calendar-day"></i> Бүгін · <?=$dview($today_bd)?>, <?=$wdn?></b><span class="zp_md_x" role="button" aria-label="Жабу"><i class="fal fa-times"></i></span></div>
			<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
			<input type="hidden" name="pday" value="<?=$today_bd?>">
			<? if (!$td_rows): ?>
				<div class="cl_empty zp_td_e">Бүгін сменада ешкім белгіленбеген.<br><a href="/team/zp.php" class="cl_btn cl_btn_light"><i class="fal fa-calendar-check"></i> Сменаны белгілеу</a></div>
			<? else: ?>
			<div class="zp_td_l">
				<? foreach ($td_rows as $i => $x): ?>
					<label class="zp_td_r<?=($x['got'] ? ' zp_td_got' : '')?>">
						<span class="zp_td_n"><b><?=htmlspecialchars($x['n'])?></b><small><?=htmlspecialchars($wpos[$x['p']][0] ?? '')?><?=($x['got'] ? ' · жазылған' : '')?></small></span>
						<input type="hidden" name="rows[<?=$i?>][n]" value="<?=htmlspecialchars($x['n'])?>"><input type="hidden" name="rows[<?=$i?>][p]" value="<?=$x['p']?>">
						<span class="zp_td_a"><input type="text" inputmode="numeric" name="rows[<?=$i?>][a]" class="zp_td_i" value="<?=($x['v'] === null ? '' : $x['v'])?>" placeholder="—" data-r="<?=$x['r']?>"><i>₸</i>
							<button type="button" class="zp_td_0" title="Жұмыс істемеді (0)">0</button></span>
					</label>
				<? endforeach ?>
			</div>
			<div class="zp_td_f"><span>Барлығы<b class="zp_td_t"><?php $tds = 0; foreach ($td_rows as $x) $tds += (int)$x['v']; echo $sp($tds); ?> ₸</b></span>
				<button type="submit" name="today" value="1" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> Бүгінді жазу</button></div>
			<div class="cl_small zp_mut">Тізімде бүгін сменада барлар. Бос қалса — жазылмайды, 0 — жұмыс істемеді. Сома ОПиУ-ға бірден түседі.</div>
			<? endif ?>
		</form>
	</div>
	<? endif ?>
	<div class="zp_md" id="zp_md_wa" hidden>
		<div class="zp_md_bg zp_md_x"></div>
		<form class="zp_md_c zp_md_w" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
			<div class="zp_md_h"><b><i class="fal fa-paste"></i> WhatsApp тізімі</b><span class="zp_md_x" role="button" aria-label="Жабу"><i class="fal fa-times"></i></span></div>
			<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
			<label><span>Қай күнгі</span><input type="date" name="pday" class="cl_inp" value="<?=$today_bd?>" max="<?=$today_bd?>"></label>
			<label><span>Тізім</span><textarea name="txt" class="cl_inp zp_txt" rows="7" placeholder="Әр жолға бір адам, мысалы:&#10;Қасым 16000&#10;Нұрәділ 2790 + 500 = 3290&#10;Маркетинг = 9900" required></textarea></label>
			<div class="cl_small zp_mut">«Барлығы» жолы есепке алынбайды. Келесі қадамда әр адамның лауазымын таңдайсыз, сосын кестеге жазылады.</div>
			<button type="submit" name="parse" value="1" class="cl_btn cl_btn_green"><i class="fal fa-search"></i> Тексеру</button>
		</form>
	</div>


	<? endif ?>
</div>

<script>
	(function () {
		var csrf = <?=json_encode((string)@$_SESSION['csrf'])?>;
		var fmt = function (n) { return (Number(n) || 0).toLocaleString('ru-RU').replace(/[\s,\u00a0]/g, ' ') }
		var say = function (t) { var $m = $('.zp_page .pm_msg'); if (!$m.length) $m = $('<div class="lc_msg pm_msg"></div>').insertAfter('.zp_page .zp_top'); $m.text(t) }
		// сервер JSON емес жауап берсе, себебін көрсетеміз (бос «Байланыс жоқ» емес)
		var ferr = function (x) { var t = x && x.responseText ? String(x.responseText).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim() : ''; try { var j = JSON.parse(t.substr(t.indexOf('{'))); if (j && j.err) return j.err; if (j && j.ok) return 'Сақталды, бетті жаңартыңыз' } catch (e) {} return t ? 'Қате: ' + t.substr(0, 200) : 'Байланыс жоқ, қайта көріңіз' }
		var bump = function ($el, dv) { var x = (Number($el.attr('data-x')) || 0) + dv; $el.attr('data-x', x).text(fmt(x)); return x }
		// кестені бүгінгі күнге (оң жаққа) айналдыру
		var toEnd = function () { $('.zp_gw').each(function () { var g = $(this).find('.zp_lgrp')[0]; this.scrollLeft = g ? Math.max(0, g.offsetLeft + g.offsetWidth - this.clientWidth + 40) : this.scrollWidth }) }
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
			$.post('/team/zp_get.php', { csrf: csrf, n: $tr.attr('data-n'), p: $tr.attr('data-p'), d: d, v: raw }, null, 'json').done(function (r) {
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
			}).fail(function (x) { $i.removeClass('zp_c_wait'); inp.value = old === '' ? '' : fmt(old); say(ferr(x)) })
		})
		// Смена: басқанда белгі ауысады, сақталады, кесте жаңарады
		$(document).on('click', '.zp_shi', function () {
			var $b = $(this), on = !$b.hasClass('zp_shi_on')
			$b.toggleClass('zp_shi_on', on).find('i').attr('class', 'fal fa-' + (on ? 'check-square' : 'square'))
			$.post('/team/zp_get.php', { csrf: csrf, a: 'shift', n: $b.attr('data-n'), p: $b.attr('data-p'), d: $b.attr('data-d'), on: on ? 1 : 0 }, null, 'json').done(function (r) {
				if (!r || !r.ok) { $b.toggleClass('zp_shi_on', !on).find('i').attr('class', 'fal fa-' + (!on ? 'check-square' : 'square')); say(r && r.err ? r.err : 'Сақталмады'); return }
				if (typeof ajx == 'function') ajx('.zp_page')
			}).fail(function (x) { $b.toggleClass('zp_shi_on', !on).find('i').attr('class', 'fal fa-' + (!on ? 'check-square' : 'square')); say(ferr(x)) })
		})
		// Сағат: Enter не фокус кетсе сақталады, сома қайта есептеледі
		var hSave = function (inp, a, extra) {
			var v = $.trim(inp.value).replace(',', '.'); if (v === String(inp.getAttribute('data-v'))) return
			var d = $.extend({ csrf: csrf, a: a, h: v }, extra || {})
			$.post('/team/zp_get.php', d, null, 'json').done(function (r) {
				if (!r || !r.ok) { inp.value = inp.getAttribute('data-v'); say(r && r.err ? r.err : 'Сақталмады'); return }
				if (typeof ajx == 'function') ajx('.zp_page')
			}).fail(function (x) { inp.value = inp.getAttribute('data-v'); say(ferr(x)) })
		}
		$(document).on('change', '.zp_shh_i', function () { var $i = $(this); hSave(this, 'hours', { n: $i.attr('data-n'), p: $i.attr('data-p'), d: $i.attr('data-d') }) })
		$(document).on('change', '.zp_shlen_i', function () { hSave(this, 'shift_h') })
		$(document).on('keydown', '.zp_shh_i, .zp_shlen_i', function (e) { if (e.key == 'Enter') { e.preventDefault(); this.blur() } })
		// Поп-аптар: батырма data-md бойынша ашады; «Берілді» ұяшығы адамды таңдап, қалдығын сома етіп ашады
		var mdOpen = function (id) { $('.zp_md').prop('hidden', true); $('#' + id).prop('hidden', false); $('#html').addClass('ovr_h') }
		var mdClose = function () { $('.zp_md').prop('hidden', true); $('#html').removeClass('ovr_h') }
		$(document).on('click', '.zp_md_open', function (e) { e.preventDefault(); mdOpen($(this).attr('data-md')) })
		$(document).on('click', '.zp_md_x', mdClose)
		$(document).on('keydown', function (e) { if (e.key == 'Escape') mdClose() })
		$(document).on('ajx:done', mdClose)
		// Бонус / штраф: түрі таңдалып ашылады
		var adjKind = function () {
			var b = $('#zp_md_adj input[name=kind]:checked').val() == 'b'
			$('#zp_md_adj').toggleClass('zp_adj_on_b', b)
			$('.zp_adj_btn span').text(b ? 'Бонус жазу' : 'Штраф жазу')
			$('#zp_adj_r').attr('placeholder', b ? 'мысалы: жоспар орындалды, қосымша смена' : 'мысалы: кешікті, ыдыс сынды')
		}
		$(document).on('change', '#zp_md_adj input[name=kind]', adjKind)
		$(document).on('click', '.zp_adjb', function (e) {
			e.stopImmediatePropagation()
			var n = $(this).closest('tr').attr('data-n'), k = $(this).attr('data-k')
			$('#zp_adj_n option').filter(function () { return this.value == n }).prop('selected', true)
			$('#zp_md_adj input[name=kind][value=' + k + ']').prop('checked', true); adjKind()
			if ($(this).attr('data-d')) $('#zp_md_adj input[name=pday]').val($(this).attr('data-d'))
			$('#zp_adj_a').val('')
			mdOpen('zp_md_adj'); setTimeout(function () { $('#zp_adj_a').focus() }, 0)
		})
		$(document).on('click', '.zp_payb:not(.zp_adjb)', function () {
			var n = $(this).closest('tr').attr('data-n')
			$('#zp_pay_n option').filter(function () { return this.value == n }).prop('selected', true)
			if ($(this).attr('data-d')) $('#zp_md_pay input[name=pday]').val($(this).attr('data-d'))
			$('#zp_md_pay input[name=adv][value=' + ($(this).attr('data-adv') == '1' ? 1 : 0) + ']').prop('checked', true)
			payFill(true)
			mdOpen('zp_md_pay'); setTimeout(function () { $('#zp_pay_a').focus().select() }, 0)
		})
		// Смена «+»: сол топтың лауазымы таңдалып ашылады; курьерге ставка жоқ (факт)
		var addPay = function () { $('.zp_add_r').toggle($('#zp_add_k option:selected').attr('data-pay') == '1') }
		$(document).on('click', '.zp_shadd', function () {
			$('#zp_add_k').val($(this).attr('data-pos')); addPay()
			mdOpen('zp_md_add'); setTimeout(function () { $('#zp_md_add input[name=name]').val('').focus() }, 0)
		})
		$(document).on('change', '#zp_add_k', addPay)
		// Сома: таңдалған күннің сменасы; сменасы жоқ күнге — жалпы қалдық. Екеуі де астында батырма болып тұрады
		// Аванс — сомасы қолмен жазылады, қалдықтан ұсталады; алдын ала алғаны бар адамға смена сомасынан артығы ұсынылмайды
		var payAuto = ''
		function payAdv() { return $('#zp_md_pay input[name=adv]:checked').val() == '1' }
		function payHint() {
			var $o = $('#zp_pay_n').find(':selected'), a = Number($('#zp_pay_a').val()) || 0, raw = Number($o.attr('data-raw')) || 0, l = raw - a, f = function (n) { return (n < 0 ? '−' : '') + String(Math.abs(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0') }
			var on = payAdv() && !!$o.val()
			$('#zp_pay_h').prop('hidden', !on).text(!on ? '' : 'Қазіргі қалдығы ' + f(raw) + (a ? ', аванстан кейін ' + f(l) + (l < 0 ? '. Келесі жалақысынан ұсталады' : '') : ''))
		}
		function payFill(force) {
			var $o = $('#zp_pay_n').find(':selected'), d = $('#zp_md_pay input[name=pday]').val(), bal = Number($o.attr('data-bal')) || 0, due = {}, h = ''
			try { due = JSON.parse($o.attr('data-due') || '{}') } catch (e) {}
			var x = due[d], v = x ? Math.min(x[1], bal) : bal, $a = $('#zp_pay_a'), f = function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0') }
			var adv = payAdv(); $('#zp_pay_t').text(adv ? 'Аванс беру' : 'Жалақы берілді'); $('#zp_pay_b').text(adv ? 'Аванс берілді' : 'Берілді')
			if (adv) { $('#zp_pay_q').html('').prop('hidden', true); if (force || $a.val() === payAuto) { payAuto = ''; $a.val('') } payHint(); return }
			if (x) h += '<button type="button" data-v="' + v + '"><span>Смена ' + d.slice(8) + '.' + d.slice(5, 7) + '</span><b>' + f(x[0]) + '</b>' + (v != x[0] ? '<em>' + (v < x[1] ? 'алдын ала алған, беретіні ' + f(v) : (v ? 'беретіні ' + f(v) : 'берілген')) + '</em>' : '') + '</button>'
			if (bal > 0) h += '<button type="button" data-v="' + bal + '"><span>Жалпы қалдық</span><b>' + f(bal) + '</b></button>'
			$('#zp_pay_q').html(h).prop('hidden', !h)
			if (force || $a.val() === '' || $a.val() === payAuto) { payAuto = v > 0 ? String(v) : ''; $a.val(payAuto) }
			payHint()
		}
		$(document).on('change', '#zp_pay_n', function () { payFill(!payAdv()); payHint() })
		$(document).on('change', '#zp_md_pay input[name=adv]', function () { payFill(true); $('#zp_pay_a').focus() })
		$(document).on('input', '#zp_pay_a', payHint)
		$(document).on('change', '#zp_md_pay input[name=pday]', function () { payFill(false) })
		$(document).on('click', '#zp_pay_q button', function () { var v = Number($(this).attr('data-v')); if (v > 0) { payAuto = String(v); $('#zp_pay_a').val(payAuto).focus() } })
		$(document).on('input', '.zp_sum_i', function () {
			var t = $(this).closest('table'), s = 0
			t.find('.zp_sum_i').each(function () { s += Number(this.value) || 0 })
			t.find('.zp_sum_t').text(fmt(s) + ' ₸')
		})
		// «Бүгінді жазу»: сомасы жиналады, 0 батырмасы — жұмыс істемеді
		var tdSum = function () { var s = 0; $('.zp_td_i').each(function () { s += Number(this.value.replace(/[^\d]/g, '')) || 0; $(this).closest('.zp_td_r').toggleClass('zp_td_off', this.value.trim() === '0') }); $('.zp_td_t').text(fmt(s) + ' ₸') }
		$(document).on('input', '.zp_td_i', tdSum)
		$(document).on('click', '.zp_td_0', function (e) { e.preventDefault(); var i = $(this).siblings('.zp_td_i')[0]; i.value = i.value.trim() === '0' ? (i.getAttribute('data-r') > 0 ? i.getAttribute('data-r') : '') : '0'; tdSum() })
		$(document).on('click', '.zp_md_open[data-md="zp_md_today"]', function () { tdSum(); setTimeout(function () { $('.zp_td_i').first().focus().select() }, 0) })
		// шапкадағы «+ Қосу» ▸ Зарплата: ?add=1 — «Бүгінді жазу» терезесі бірден ашылады
		if (/[?&]add=1\b/.test(location.search)) { if (history.replaceState) history.replaceState(null, '', location.pathname + location.search.replace(/([?&])add=1&?/, '$1').replace(/[?&]$/, '')); setTimeout(function () { $('.zp_md_open[data-md="zp_md_today"]').first().trigger('click') }, 0) }
		$(document).on('keydown', '.zp_td_i', function (e) { if (e.key != 'Enter') return; e.preventDefault(); var $n = $(this).closest('.zp_td_r').next().find('.zp_td_i'); if ($n.length) $n.focus().select(); else $(this.form).find('[name=today]').click() })
		$(document).on('change', '.zp_pk', function () { $(this).toggleClass('zp_pk_no', !this.value) })
	})()
</script>

<? include "../block/footer.php"; ?>
