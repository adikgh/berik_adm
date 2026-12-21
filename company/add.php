<? include "../config/core.php";

	// Компаниясыз адам не Директор жаңа компания ашады (шапкадағы «+ Қосу», block/comp_add.php), 2026-12-21.
	// Сайттағы тіркеумен бірдей (berik.c config/reg.php): компания + 1-точка + Директор + Менеджер (PIN) + 14 күн сынақ.
	header('Content-Type: application/json; charset=utf-8');
	function ca_out($ok, $msg, $x = []) { exit(json_encode(['ok' => $ok, 'msg' => $msg] + $x, JSON_UNESCAPED_UNICODE)); }
	function ca_e($s) { return mysqli_real_escape_string(db::$connect, trim((string)$s)); }
	function ca_row($sql) { $q = db::query($sql); return $q && $q !== true ? mysqli_fetch_assoc($q) : null; }

	if (!$user_id) ca_out(false, 'Қайта кіріңіз');
	if ($_SERVER['REQUEST_METHOD'] != 'POST' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) ca_out(false, 'Бетті жаңартып, қайта көріңіз');
	// компаниясыз адам не Директор ғана (жаңа компанияда да Директор болады)
	if (!empty($my_companies) && @$user_right['positions_id'] != 2) ca_out(false, 'Компанияны тек Директор аша алады');
	$uid = (int)$user_id;
	$rk = 'compadd|' . $uid;
	if (function_exists('rl_over') && rl_over($rk, 3, 3600)) ca_out(false, 'Тым көп әрекет. Кейінірек қайта көріңіз');

	$name = mb_substr(trim(strip_tags((string)@$_POST['name'])), 0, 100);
	$city = mb_substr(trim(strip_tags((string)@$_POST['city'])), 0, 50);
	if ($name === '') ca_out(false, 'Компания атауын жазыңыз');
	if ($city === '') ca_out(false, 'Қаланы жазыңыз');
	if (function_exists('rl_hit')) rl_hit($rk);

	$now = date('Y-m-d H:i:s');
	mysqli_begin_transaction(db::$connect);
	try {
		if (!db::query("insert into company (name, city, type_def, start_dt, ins_dt) values ('".ca_e($name)."', '".ca_e($city)."', '', '$now', '$now')"))
			throw new Exception('company: '.mysqli_error(db::$connect));
		$cid = (int)mysqli_insert_id(db::$connect);
		if (!$cid) throw new Exception('company id');
		$code = '#n'.$cid; $i = 1;
		while (ca_row("select id from company where code = '".ca_e($code)."' and id <> '$cid'")) $code = '#n'.$cid.'_'.$i++;
		db::query("update company set code = '".ca_e($code)."' where id = '$cid'");

		db::query("insert into company_branch (number, name, company_id) values (1, '".ca_e($name)."', '$cid')");
		$bid = (int)mysqli_insert_id(db::$connect);

		if (!db::query("insert into company_staff (user_id, positions_id, company_id) values ('$uid', 2, '$cid')")) throw new Exception('staff: '.mysqli_error(db::$connect));
		$pin = random_int(1000, 9999);
		db::query("insert into company_staff (user_id, positions_id, company_id, branch_id, code) values ('$uid', 4, '$cid', ".($bid ?: 'NULL').", '$pin')");
		db::query("update `user` set `right` = 1 where id = '$uid' and (`right` is null or `right` = 0)");

		// 14 күн тегін сынақ (сайттағыдай): Pro тарифі, болмаса біріншісі
		$until = date('Y-m-d', strtotime('+13 days'));
		if (sch::tb('company_sub')) {
			$t = sch::tb('company_tariff') ? (ca_row("select * from company_tariff where arh = 0 and lower(name) = 'pro' limit 1") ?: ca_row("select * from company_tariff where arh = 0 order by number, id limit 1")) : null;
			db::query("insert into company_sub (company_id, tariff_id, paid_until, note, upd_dt) values ('$cid', ".($t ? (int)$t['id'] : 'NULL').", '$until', 'Админнен ашылды', '$now')");
			if ($t && sch::tb('company_payment')) {
				$from = date('Y-m-d');
				db::query("insert into company_payment (company_id, tariff_id, price, months, bonus_months, amount, method, date_from, date_to, paid_dt, comment, user_id)
					values ('$cid', '".(int)$t['id']."', 0, 0, 0, 0, 'trial', '$from', '$until', '$from', 'Админнен ашылды', '$uid')");
			}
		}
		mysqli_commit(db::$connect);
	} catch (Throwable $e) {
		mysqli_rollback(db::$connect);
		error_log('berik company add: '.$e->getMessage());
		ca_out(false, 'Компания ашылмады. Қайта көріңіз');
	}
	$_SESSION['company'] = $cid;
	ca_out(true, 'Компания ашылды', ['go' => '/start/']);
