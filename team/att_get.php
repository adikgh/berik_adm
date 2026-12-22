<? ob_start(); // жергілікті PHP ескертулері JSON-ды бұзбасын
	include "../config/core.php";
	include_once "lib.php";
	include_once "att_lib.php";

	// Келу-кету мен Тапсырма беттерінің сақтауы (2026-12-22). Орындар, беттер, баптау, уақыт түзету — тек Бастық; тапсырма — өз мамандарына.
	header('Content-Type: application/json; charset=utf-8');
	function att_out($a) { while (ob_get_level()) ob_end_clean(); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); }
	function att_err($m) { att_out(['ok' => 0, 'err' => $m]); }

	$cmp = (int)$company;
	if (!$user_id) att_err('Рұқсат жоқ');
	if (!$cmp) att_err('Компания таңдалмаған');
	if ($_SERVER['REQUEST_METHOD'] != 'POST' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) att_err('Бетті жаңартып, қайта көріңіз');
	mysqli_report(MYSQLI_REPORT_OFF);
	zpay::tpl_table(); zpay::shift_table(); zpay::roles($cmp); att::tables();
	$can = zpay::shift_can($cmp, $user_id, @$user_right['positions_id']); $boss = $can === true;
	if (!$boss && !$can) att_err('Рұқсат жоқ');
	$a = (string)@$_POST['a']; $id = (int)@$_POST['id']; $uid = (int)$user_id; $now = date('Y-m-d H:i:s');

	// ---------- тапсырма ----------
	if ($a == 'task_add') {
		$ti = mb_substr(trim(strip_tags((string)@$_POST['title'])), 0, 200); $nt = mb_substr(trim(strip_tags((string)@$_POST['note'])), 0, 1000);
		if ($ti === '') att_err('Не істеу керегін жазыңыз');
		$w = (string)@$_POST['who']; $u = 'NULL'; $p = 'NULL'; $pk = '';
		if (preg_match('/^u:(\d+)$/', $w, $m)) { $pl = att::people($cmp); if (!isset($pl[(int)$m[1]])) att_err('Жұмысшы табылмады'); $u = "'".(int)$m[1]."'"; $pk = $pl[(int)$m[1]]['pos']; }
		elseif (preg_match('/^p:([a-z_]+)$/', $w, $m)) { if (!isset(zpay::w_pos_on($cmp)[$m[1]])) att_err('Маман табылмады'); $p = "'".$m[1]."'"; $pk = $m[1]; }
		if (!$boss && !in_array($pk, $can, true)) att_err('Бұл адамға тапсырма беруге рұқсатыңыз жоқ');
		$rp = in_array(@$_POST['rep'], ['d', 'w'], true) ? $_POST['rep'] : '';
		$d = (string)@$_POST['day']; if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) || !strtotime($d) || $d < att::bday()) att_err('Күнін тексеріңіз');
		$ok = db::query("insert into company_staff_task (company_id, title, note, user_id, pos, rep, day, till, ins_by, ins_dt)
			values ('$cmp', '".att::esc($ti)."', '".att::esc($nt)."', $u, $p, '$rp', '$d', '".att::hm(@$_POST['till'])."', '$uid', '$now')");
		$ok ? att_out(['ok' => 1]) : att_err('Сақталмады');
	}
	if ($a == 'task_del') {
		$t = mysqli_fetch_assoc(db::query("select * from company_staff_task where id = '$id' and company_id = '$cmp'"));
		if (!$t) att_err('Тапсырма табылмады');
		$pk = $t['user_id'] ? (att::people($cmp)[(int)$t['user_id']]['pos'] ?? '') : (string)$t['pos'];
		if (!$boss && !in_array($pk, $can, true) && (int)$t['ins_by'] != $uid) att_err('Рұқсат жоқ');
		db::query("update company_staff_task set arh = 1 where id = '$id'");
		att_out(['ok' => 1]);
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

	// ---------- уақытын түзету ----------
	if ($a == 'fix') {
		$r = mysqli_fetch_assoc(db::query("select * from company_staff_att where id = '$id' and company_id = '$cmp'"));
		if (!$r) att_err('Жазба табылмады');
		$in = att::hm(@$_POST['in']); $ou = att::hm(@$_POST['out']);
		if ($in === '') att_err('Келген уақытын жазыңыз');
		if ($ou === '' && $r['out_dt']) att_err('Кеткен уақытын жазыңыз');
		// 06:00-ге дейінгі уақыт — жұмыс күнінің түні
		$mk = function ($t) use ($r) { return date('Y-m-d H:i:s', strtotime($r['day'].' '.$t.':00') + ($t < '06:00' ? 86400 : 0)); };
		$i = $in === date('H:i', strtotime($r['in_dt'])) ? $r['in_dt'] : $mk($in);
		$o = $ou === '' ? '' : ($r['out_dt'] && $ou === date('H:i', strtotime($r['out_dt'])) ? $r['out_dt'] : $mk($ou));
		if ($o !== '' && $o <= $i) $o = date('Y-m-d H:i:s', strtotime($o) + 86400);
		if ($i > $now || ($o !== '' && $o > $now)) att_err('Болашақ уақыт жазуға болмайды');
		if ($o !== '' && strtotime($o) - strtotime($i) > 24 * 3600) att_err('Уақытын тексеріңіз');
		if ($i === $r['in_dt'] && $o === (string)$r['out_dt']) att_out(['ok' => 1]);
		db::query("update company_staff_att set in_dt = '$i', out_dt = ".($o === '' ? 'NULL' : "'$o'").", fix_by = '$uid', fix_dt = '$now' where id = '$id'");
		att::ev($cmp, $r['user_id'], 'fix', ['att' => $id]);
		att_out(['ok' => 1]);
	}

	// ---------- баптау ----------
	if ($a == 'cfg') {
		$s = !empty($_POST['shift']) ? 1 : 0;
		db::query("insert into company_staff_cfg (company_id, att_shift, upd_dt) values ('$cmp', '$s', '$now') on duplicate key update att_shift = '$s', upd_dt = '$now'");
		foreach ((array)@$_POST['t'] as $rid => $t) db::query("update company_staff_role set start_t = '".att::hm($t)."' where id = '".(int)$rid."' and company_id = '$cmp'");
		att_out(['ok' => 1]);
	}
	att_err('Белгісіз әрекет');
