<? ob_start(); // жергілікті PHP ескертулері JSON-ды бұзбасын
	include "../config/core.php";
	include "../opiu/lib.php";
	include_once "lib.php";

	// ЗП кестесінің бір ұяшығын сақтау (2026-12-20): POST n = аты, p = лауазымы, d = күн, v = сома.
	// v бос — жазба өшеді (сұр ұсыныс қайта шығады), 0 — «жұмыс істемеді», сан — сол күнгі жалақы (ОПиУ-ға түседі).
	header('Content-Type: application/json; charset=utf-8');
	function zp_out($a) { while (ob_get_level()) ob_end_clean(); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); }

	if (!$user_id) zp_out(['ok' => 0, 'err' => 'Рұқсат жоқ']);
	$cmp = (int)$company;
	if (!$cmp) zp_out(['ok' => 0, 'err' => 'Компания таңдалмаған']);
	if ($_SERVER['REQUEST_METHOD'] != 'POST' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) zp_out(['ok' => 0, 'err' => 'Бетті жаңартып, қайта көріңіз']);
	mysqli_report(MYSQLI_REPORT_OFF);
	rnp_table(); zpay::table();

	$today_bd = date('Y-m-d', time() - 6 * 3600);
	$nm = zpay::clean_name(@$_POST['n']); $ps = (string)@$_POST['p']; $d = (string)@$_POST['d'];
	$has_b = rnp_col_ok('company_pnl', 'branch_id');

	// Смена: on = 1 жұмыста, 0 жоқ. Күндік жалақылыға: on — ставкасы (сол күні сома бар болса тимейді), off — 0
	if (@$_POST['a'] == 'shift') {
		zpay::tpl_table(); zpay::shift_table();
		if ($nm === '' || !isset(zpay::w_pos()[$ps])) zp_out(['ok' => 0, 'err' => 'Жұмысшы қате']);
		$can = zpay::shift_can($cmp, $user_id, @$user_right['positions_id']);
		if ($can !== true && !in_array($ps, (array)$can, true)) zp_out(['ok' => 0, 'err' => 'Бұл адамның сменасын белгілеуге рұқсатыңыз жоқ']);
		if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) || !strtotime($d) || $d > $today_bd) zp_out(['ok' => 0, 'err' => 'Күн қате']);
		$on = !empty($_POST['on']); $n = mysqli_real_escape_string(db::$connect, $nm);
		if ($on) db::query("insert ignore into company_staff_shift (company_id, day, name, pos, upd_by, ins_dt) values ('$cmp', '$d', '$n', '$ps', '".(int)$user_id."', '".date('Y-m-d H:i:s')."')");
		else db::query("delete from company_staff_shift where company_id = '$cmp' and day = '$d' and name = '$n'");
		$t = mysqli_fetch_assoc(db::query("select * from company_staff_pay_tpl where company_id = '$cmp' and name = '$n' and arh = 0 limit 1"));
		if (zpay::pos_rk($ps) !== '' && (!$t || ((@$t['fmt'] ?: 'd') == 'd' && (int)$t['zp']))) {
			$ex = mysqli_fetch_assoc(db::query("select amount from company_staff_pay where company_id = '$cmp' and name = '$n' and fmt = 'd' and d_from = '$d' limit 1"));
			if ($on && (!$ex || (int)$ex['amount'] <= 0)) {
				$a = $t ? (int)$t['amount'] : 0;
				if ($a <= 0) $a = (int)@mysqli_fetch_assoc(db::query("select amount from company_staff_pay where company_id = '$cmp' and name = '$n' and fmt = 'd' and amount > 0 and d_from < '$d' order by d_from desc limit 1"))['amount'];
				if ($a > 0) zpay::put($cmp, $has_b, 0, $nm, $ps, 'd', $d, $d, $a, (int)$user_id, true);
				elseif ($ex) zpay::put($cmp, $has_b, 0, $nm, $ps, 'd', $d, $d, -1, (int)$user_id, true);
			} elseif (!$on) zpay::put($cmp, $has_b, 0, $nm, $ps, 'd', $d, $d, 0, (int)$user_id, true);
		}
		zp_out(['ok' => 1]);
	}

	// Сағат (user 2026-12-20): смена 14 сағ болса, неше сағат жұмыс істеді — сома ставка × сағат / смена
	if (@$_POST['a'] == 'hours') {
		zpay::tpl_table(); zpay::shift_table();
		if ($nm === '' || !isset(zpay::w_pos()[$ps])) zp_out(['ok' => 0, 'err' => 'Жұмысшы қате']);
		$can = zpay::shift_can($cmp, $user_id, @$user_right['positions_id']);
		if ($can !== true && !in_array($ps, (array)$can, true)) zp_out(['ok' => 0, 'err' => 'Бұл адамның сменасын белгілеуге рұқсатыңыз жоқ']);
		if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) || !strtotime($d) || $d > $today_bd) zp_out(['ok' => 0, 'err' => 'Күн қате']);
		$sh = zpay::shift_h($cmp);
		$hv = str_replace(',', '.', trim((string)@$_POST['h']));
		$h = ($hv === '' || !is_numeric($hv)) ? null : round(max(0, min(24, (float)$hv)), 1);
		if ($h !== null && $h >= $sh) $h = null; // толық смена
		$n = mysqli_real_escape_string(db::$connect, $nm); $hs = $h === null ? 'NULL' : "'$h'";
		db::query("insert into company_staff_shift (company_id, day, name, pos, hours, upd_by, ins_dt) values ('$cmp', '$d', '$n', '$ps', $hs, '".(int)$user_id."', '".date('Y-m-d H:i:s')."')
			on duplicate key update hours = $hs, upd_by = '".(int)$user_id."'");
		$a = null;
		$t = mysqli_fetch_assoc(db::query("select * from company_staff_pay_tpl where company_id = '$cmp' and name = '$n' and arh = 0 limit 1"));
		if (zpay::pos_rk($ps) !== '' && (!$t || ((@$t['fmt'] ?: 'd') == 'd' && (int)$t['zp']))) {
			$r = $t ? (int)$t['amount'] : 0;
			if ($r > 0) { $a = zpay::by_hours($r, $h, $sh); zpay::put($cmp, $has_b, 0, $nm, $ps, 'd', $d, $d, $a, (int)$user_id, true); }
		}
		zp_out(['ok' => 1, 'h' => $h, 'a' => $a]);
	}
	// Смена ұзақтығы (сағат) — тек Бастық
	if (@$_POST['a'] == 'shift_h') {
		zpay::shift_table();
		if (zpay::shift_can($cmp, $user_id, @$user_right['positions_id']) !== true) zp_out(['ok' => 0, 'err' => 'Рұқсат жоқ']);
		$v = (float)str_replace(',', '.', (string)@$_POST['h']);
		if ($v < 1 || $v > 24) zp_out(['ok' => 0, 'err' => 'Сағат 1–24 болуы керек']);
		$v = round($v, 1);
		db::query("insert into company_staff_cfg (company_id, shift_h, upd_dt) values ('$cmp', '$v', '".date('Y-m-d H:i:s')."') on duplicate key update shift_h = '$v', upd_dt = values(upd_dt)");
		zp_out(['ok' => 1, 'h' => $v]);
	}

	if (zpay::shift_can($cmp, $user_id, @$user_right['positions_id']) !== true) zp_out(['ok' => 0, 'err' => 'Рұқсат жоқ']); // ЗП ұяшығы — тек Бастық
	if ($nm === '' || zpay::pos_rk($ps) === '') zp_out(['ok' => 0, 'err' => 'Жұмысшы қате']);
	if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) || !strtotime($d)) zp_out(['ok' => 0, 'err' => 'Күн қате']);
	if ($d > $today_bd) zp_out(['ok' => 0, 'err' => 'Болашақ күнге жазуға болмайды']);
	$v = preg_replace('/[^\d]/', '', (string)@$_POST['v']);
	$a = $v === '' ? -1 : (int)$v;
	if ($a > 10000000) zp_out(['ok' => 0, 'err' => 'Сома тым үлкен']);
	zpay::put($cmp, $has_b, 0, $nm, $ps, 'd', $d, $d, $a, (int)$user_id, true);
	zp_out(['ok' => 1, 'v' => $a < 0 ? null : $a]);
