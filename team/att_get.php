<? ob_start(); // жергілікті PHP ескертулері JSON-ды бұзбасын
	include "../config/core.php";
	include_once "lib.php";
	include_once "att_lib.php";
	include_once "tabel_lib.php";

	// Келу-кету мен Тапсырма беттерінің сақтауы (2026-12-22). Орындар, беттер, баптау, уақыт түзету — тек Бастық; тапсырма — өз мамандарына.
	header('Content-Type: application/json; charset=utf-8');
	function att_out($a) { while (ob_get_level()) ob_end_clean(); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); }
	function att_err($m) { att_out(['ok' => 0, 'err' => $m]); }

	$cmp = (int)$company;
	if (!$user_id) att_err('Рұқсат жоқ');
	if (!$cmp) att_err('Компания таңдалмаған');
	if ($_SERVER['REQUEST_METHOD'] != 'POST' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) att_err('Бетті жаңартып, қайта көріңіз');
	mysqli_report(MYSQLI_REPORT_OFF);
	zpay::tpl_table(); zpay::shift_table(); zpay::roles($cmp); att::tables(); tabel::tables();
	$can = zpay::shift_can($cmp, $user_id, @$user_right['positions_id']); $boss = $can === true;
	if (!$boss && !$can) att_err('Рұқсат жоқ');
	$a = (string)@$_POST['a']; $id = (int)@$_POST['id']; $uid = (int)$user_id; $now = date('Y-m-d H:i:s');

	// ---------- тапсырма ----------
	if ($a == 'task_add') { $e = att::task_add($cmp, $uid, $can, $_POST); $e === '' ? att_out(['ok' => 1]) : att_err($e); }
	if ($a == 'task_del') { $e = att::task_del($cmp, $uid, $can, $id); $e === '' ? att_out(['ok' => 1]) : att_err($e); }

	// ---------- табель-календарь: көру — өз мамандарын, өзгерту — Бастық ----------
	if (in_array($a, ['tabel', 'tabel_set'], true)) {
		$u = (int)@$_POST['u']; $p = att::people($cmp)[$u] ?? null;
		if (!$p || (!$boss && !in_array($p['pos'], $can, true)) || ($a == 'tabel_set' && !$boss)) att_err('Рұқсат жоқ');
		if ($a == 'tabel_set') {
			$e = isset($_POST['rule']) ? tabel::set_rule($cmp, $uid, $u, (string)$_POST['rule']) : tabel::set_days($cmp, $uid, $u, (string)@$_POST['day'], (string)@$_POST['till'], (string)@$_POST['v']);
			if ($e !== '') att_err($e);
		}
		$m = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', (string)@$_POST['m']) ? $_POST['m'] : substr(att::bday(), 0, 7);
		$r = tabel::month($cmp, [$u => $p], $m)[$u];
		// уақыт сервердің белдеуімен шығады
		foreach ($r['days'] as $i => $x) foreach ($x['l'] as $k => $s) { $r['days'][$i]['l'][$k]['in'] = date('H:i', $s['in']); $r['days'][$i]['l'][$k]['out'] = $s['out'] ? date('H:i', $s['out']) : ''; }
		att_out(['ok' => 1, 'm' => $m, 'today' => att::bday(), 'boss' => $boss, 'name' => $p['name'], 'role' => zpay::pos_name($p['pos'])] + $r);
	}

	if (!$boss) att_err('Рұқсат жоқ');

	// ---------- орындар ----------
	if ($a == 'geo') {
		$q = mb_substr(trim(strip_tags((string)@$_POST['q'])), 0, 150); $c = null;
		if (is_numeric(@$_POST['lat']) && is_numeric(@$_POST['lon'])) $c = [(float)$_POST['lat'], (float)$_POST['lon']];
		if (!$c) $c = att::city(@mysqli_fetch_row(db::query("select city from company where id = '$cmp'"))[0]);
		if ($q === '') att_out(['ok' => 1, 'city' => $c]); // терезе ашылғанда картаны қалаға жылжыту
		$l = att::geo($q, $c);
		$l ? att_out(['ok' => 1, 'list' => $l]) : att_err('Табылмады. Басқаша жазып көріңіз не картадан белгілеңіз');
	}
	if ($a == 'place_save') {
		$nm = mb_substr(trim(strip_tags((string)@$_POST['name'])), 0, 80); $la = @$_POST['lat']; $lo = @$_POST['lon'];
		if ($nm === '') att_err('Орынның атауын жазыңыз');
		if (!is_numeric($la) || !is_numeric($lo) || abs($la) > 90 || abs($lo) > 180 || (!(float)$la && !(float)$lo)) att_err('Картадан орнын белгілеңіз');
		$r = max(att::R_MIN, min(500, (int)@$_POST['radius'])); $la = round((float)$la, 7); $lo = round((float)$lo, 7); $n = att::esc($nm);
		if ($id) db::query("update company_staff_att_place set name = '$n', lat = '$la', lon = '$lo', radius = '$r', upd_by = '$uid', upd_dt = '$now' where id = '$id' and company_id = '$cmp'");
		else {
			if (count(att::places($cmp)) >= 15) att_err('15 орыннан артық қоса алмайсыз');
			db::query("insert into company_staff_att_place (company_id, name, lat, lon, radius, upd_by, upd_dt) values ('$cmp', '$n', '$la', '$lo', '$r', '$uid', '$now')");
		}
		att_out(['ok' => 1]);
	}
	if ($a == 'place_del') { db::query("update company_staff_att_place set arh = 1, upd_by = '$uid', upd_dt = '$now' where id = '$id' and company_id = '$cmp'"); att_out(['ok' => 1]); }

	// ---------- беттер ----------
	if ($a == 'face_ok') { db::query("update company_staff_face set st = 1, photo = NULL, ok_by = '$uid', upd_dt = '$now' where company_id = '$cmp' and user_id = '".(int)@$_POST['u']."'"); att_out(['ok' => 1]); }
	if ($a == 'face_del') { db::query("delete from company_staff_face where company_id = '$cmp' and user_id = '".(int)@$_POST['u']."'"); att_out(['ok' => 1]); }

	// ---------- өтінішке жауап ----------
	if ($a == 'req_set') { $e = tabel::req_set($cmp, $uid, $id, !empty($_POST['yes']), (string)@$_POST['note']); $e === '' ? att_out(['ok' => 1]) : att_err($e); }

	// ---------- уақытын түзету ----------
	if ($a == 'fix') {
		$e = tabel::fix($cmp, $uid, $id, (int)@$_POST['u'], (string)@$_POST['day'], @$_POST['in'], @$_POST['out']);
		$e === '' ? att_out(['ok' => 1]) : att_err($e);
	}

	// ---------- баптау ----------
	if ($a == 'cfg') {
		$s = !empty($_POST['shift']) ? 1 : 0;
		db::query("insert into company_staff_cfg (company_id, att_shift, upd_dt) values ('$cmp', '$s', '$now') on duplicate key update att_shift = '$s', upd_dt = '$now'");
		if (isset($_POST['h_ot'])) {
			$ot = round(max(0, min(23, (float)str_replace(',', '.', (string)$_POST['h_ot']))), 1); $b = function ($k) { return !empty($_POST[$k]) ? 1 : 0; };
			db::query("update company_staff_cfg set h_ot = '$ot', h_night = '".$b('h_night')."', h_away = '".$b('h_away')."', h_early = '".$b('h_early')."' where company_id = '$cmp'");
		}
		foreach ((array)@$_POST['t'] as $rid => $t) db::query("update company_staff_role set start_t = '".att::hm($t)."' where id = '".(int)$rid."' and company_id = '$cmp'");
		att_out(['ok' => 1]);
	}
	att_err('Белгісіз әрекет');
