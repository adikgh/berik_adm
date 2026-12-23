<? include "../config/core.php";
	include "../opiu/lib.php";
	include_once "lib.php";

	// Шапкадағы «+ Қосу» ▸ Зарплата поп-апы (block/qa_pop.php), user 2026-12-21: бет ауыспайды.
	// Жұмысшыны таңдап: Берілді (company_staff_payout) | Бонус | Штраф (company_staff_adj + ОПиУ), /team/zp.php-дегідей.
	header('Content-Type: application/json; charset=utf-8');
	function zq_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); }

	$cmp = (int)$company;
	if (!$user_id || !$cmp) zq_out(['ok' => 0, 'err' => 'Компания таңдалмаған']);
	if (zpay::shift_can($cmp, $user_id, @$user_right['positions_id']) !== true) zq_out(['ok' => 0, 'err' => 'Жалақыны тек басшы жазады']);
	rnp_table(); zpay::table(); zpay::tpl_table(); zpay::payout_table(); zpay::adj_table();
	$has_b = rnp_col_ok('company_pnl', 'branch_id');
	$today = date('Y-m-d', time() - 6 * 3600);
	$uid = (int)$user_id; $now = date('Y-m-d H:i:s');
	$e = function ($v) { return mysqli_real_escape_string(db::$connect, $v); };
	$num = function ($v) { return (int)round((float)str_replace([' ', ','], ['', '.'], (string)$v)); };

	// жұмысшылар + қалдығы (барлық уақыт)
	$people = function ($d) use ($cmp, $today) {
		$m0 = substr($today, 0, 7).'-01'; $m1 = date('Y-m-d', strtotime("$m0 +1 month"));
		$bal = zpay::balances($cmp, $m0, $m1, $today); $due = zpay::day_due($cmp, $d, $d); $out = [];
		foreach (zpay::tpl_get($cmp) as $t) {
			$b = $bal[mb_strtolower($t['name'])] ?? ['bal' => 0, 'paid' => 0];
			$s = $due[mb_strtolower($t['name'])][$d] ?? null; // сол күнгі смена: [сомасы, беретіні]
			$out[] = ['n' => $t['name'], 'pos' => zpay::pos_name($t['pos']), 'bal' => (int)$b['bal'], 'paid' => (int)$b['paid'], 'sh' => $s ? $s[0] : null, 'due' => $s ? $s[1] : null];
		}
		return $out;
	};
	// сол күнгі жазбалар
	$list = function ($d) use ($cmp) {
		$a = [];
		$q = db::query("select * from company_staff_payout where company_id = '$cmp' and day = '$d' order by id desc");
		while ($q && $r = mysqli_fetch_assoc($q)) $a[] = ['id' => 'p'.$r['id'], 'kind' => !empty($r['adv']) ? 'Аванс' : 'Берілді', 'n' => $r['name'], 'amount' => (int)$r['amount'], 'note' => '', 'time' => substr((string)$r['ins_dt'], 11, 5)];
		$q = db::query("select id, kind, name, amount, reason, ins_dt from company_staff_adj where company_id = '$cmp' and day = '$d' order by id desc");
		while ($q && $r = mysqli_fetch_assoc($q)) $a[] = ['id' => 'a'.$r['id'], 'kind' => $r['kind'] == 'b' ? 'Бонус' : 'Штраф', 'n' => $r['name'], 'amount' => (int)$r['amount'], 'note' => (string)$r['reason'], 'time' => substr((string)$r['ins_dt'], 11, 5)];
		usort($a, function ($x, $y) { return strcmp($y['time'], $x['time']); });
		return $a;
	};
	$d = (string)@$_REQUEST['d'];
	if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) || !strtotime($d) || $d > $today) $d = $today;

	// Смена поп-апы: сол күнгі топтар (Админ | Повар), әр адам жұмыста ма. Белгілеу — /team/zp_get.php a=shift (Смена бетіндегідей)
	if (isset($_GET['shift'])) {
		zpay::shift_table();
		$on = []; $q = db::query("select name from company_staff_shift where company_id = '$cmp' and day = '$d'");
		while ($q && $r = mysqli_fetch_row($q)) $on[mb_strtolower($r[0])] = 1;
		$amt = []; $q = db::query("select name, amount from company_staff_pay where company_id = '$cmp' and fmt = 'd' and d_from = '$d' and name is not null");
		while ($q && $r = mysqli_fetch_row($q)) $amt[mb_strtolower($r[0])] = (int)$r[1];
		$g_of = []; $groups = [];
		foreach (zpay::shift_groups() as $gk => $gv) { $groups[$gk] = ['n' => $gv[0], 'ic' => $gv[1], 'p' => [], 'opt' => !empty($gv[3])]; foreach ($gv[2] as $pk) $g_of[$pk] = $gk; }
		foreach (zpay::tpl_get($cmp) as $w) {
			if (!isset($g_of[$w['pos']])) continue;
			if (zpay::pos_rk($w['pos']) !== '' && isset($w['zp']) && !(int)$w['zp']) continue;
			$k = mb_strtolower($w['name']);
			$groups[$g_of[$w['pos']]]['p'][] = ['n' => $w['name'], 'p' => $w['pos'], 'pn' => zpay::pos_name($w['pos']), 'on' => isset($on[$k]) ? 1 : 0, 'a' => $amt[$k] ?? null, 'r' => (int)$w['amount']];
		}
		if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
		$groups = array_filter($groups, function ($g) { return !$g['opt'] || $g['p']; });
		zq_out(['ok' => 1, 'today' => $today, 'd' => $d, 'csrf' => $_SESSION['csrf'], 'groups' => array_values($groups)]);
	}

	if (isset($_GET['add'])) {
		$kind = (string)@$_POST['kind']; $nm = zpay::clean_name(@$_POST['name']); $a = $num(@$_POST['amount']);
		$why = mb_substr(trim(strip_tags((string)@$_POST['note'])), 0, 200);
		if (!in_array($kind, ['p', 'b', 'f'], true)) zq_out(['ok' => 0, 'err' => 'Түрін таңдаңыз']);
		if ($nm === '') zq_out(['ok' => 0, 'err' => 'Жұмысшыны таңдаңыз']);
		if ($a <= 0) zq_out(['ok' => 0, 'err' => 'Соманы жазыңыз']);
		$n = $e($nm);
		if ($kind == 'p') db::query("insert into company_staff_payout (company_id, name, day, amount, upd_by, ins_dt) values ('$cmp', '$n', '$d', '$a', '$uid', '$now')");
		else {
			// /team/zp.php adj-тегідей: ОПиУ жолы жұмысшының лауазымынан
			$t = mysqli_fetch_assoc(db::query("select pos from company_staff_pay_tpl where company_id = '$cmp' and name = '$n' order by arh asc, id desc limit 1"));
			$rk = $t ? zpay::pos_rk($t['pos']) : '';
			if ($rk === '') { $l = mysqli_fetch_assoc(db::query("select row_key from company_staff_pay where company_id = '$cmp' and name = '$n' order by d_from desc limit 1")); $rk = $l ? (string)$l['row_key'] : ''; }
			$rk = preg_replace('/[^a-z_]/', '', $rk);
			db::query("insert into company_staff_adj (company_id, kind, name, day, amount, reason, row_key, upd_by, ins_dt) values ('$cmp', '$kind', '$n', '$d', '$a', '".$e($why)."', '$rk', '$uid', '$now')");
			zpay::pnl_add($cmp, $has_b, $rk, $d, $kind == 'b' ? $a : -$a, $uid);
		}
		zq_out(['ok' => 1, 'people' => $people($d), 'items' => $list($d)]);
	}

	if (isset($_GET['del'])) {
		$id = (string)@$_POST['id']; $i = (int)substr($id, 1);
		if ($id[0] === 'p') db::query("delete from company_staff_payout where id = '$i' and company_id = '$cmp'");
		elseif ($id[0] === 'a') {
			$f = mysqli_fetch_assoc(db::query("select * from company_staff_adj where id = '$i' and company_id = '$cmp'"));
			if ($f) { zpay::pnl_add($cmp, $has_b, $f['row_key'], $f['day'], $f['kind'] == 'b' ? -(int)$f['amount'] : (int)$f['amount'], $uid); db::query("delete from company_staff_adj where id = '$i'"); }
		}
		zq_out(['ok' => 1, 'people' => $people($d), 'items' => $list($d)]);
	}

	zq_out(['ok' => 1, 'today' => $today, 'd' => $d, 'people' => $people($d), 'items' => $list($d)]);
