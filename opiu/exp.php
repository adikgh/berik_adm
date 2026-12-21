<? include "../config/core.php";
	include "lib.php";

	// Расход: әр шығын жеке жазба (санат, сома, не үшін, төлем, күн) — шапкадағы «+ Қосу» ▸ Расход (block/exp_pop.php), user 2026-12-21.
	// Жазба company_expense-ке түседі және сол күннің ОПиУ жолына (company_pnl, branch_id 0) қосылады; өшірсе — алынады.
	header('Content-Type: application/json; charset=utf-8');
	function ex_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); }

	if (!$user_id || $user_right['positions_id'] == 3) ex_out(['ok' => 0, 'err' => 'Рұқсат жоқ']);
	$company = intval($company);
	if (!$company) ex_out(['ok' => 0, 'err' => 'Компания таңдалмаған']);
	rnp_table();
	db::query("CREATE TABLE IF NOT EXISTS `company_expense` (
		`id` int(11) NOT NULL AUTO_INCREMENT,
		`company_id` int(11) NOT NULL,
		`day` date NOT NULL COMMENT 'жұмыс күні (06:00-ден)',
		`row_key` varchar(40) NOT NULL COMMENT 'ОПиУ жолы (company_pnl.row_key)',
		`amount` bigint(20) NOT NULL DEFAULT 0,
		`note` varchar(255) DEFAULT NULL COMMENT 'не үшін',
		`pay` varchar(10) DEFAULT NULL COMMENT 'cash | kaspi | card | other',
		`user_id` int(11) DEFAULT NULL,
		`ins_dt` datetime DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `company_day` (`company_id`, `day`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Расход: әр шығын жеке жазба, сомасы ОПиУ-ға қосылады'");

	$today_bd = date('Y-m-d', time() - 6 * 3600);
	$has_b = rnp_col_ok('company_pnl', 'branch_id');
	$pays = ['cash' => 'Қолма-қол', 'kaspi' => 'Kaspi', 'card' => 'Карта', 'other' => 'Басқа'];

	// Санаттар: ОПиУ-дағы қолмен жазылатын шығын жолдары (сатылым мен жалақы емес — жалақы «Зарплата» арқылы)
	$cats = []; $names = []; $grp = '';
	foreach (rnp_rows(rnp_types($company)) as $r) {
		if (in_array(@$r['st'], ['grp', 'hd_d', 'hd_g', 'hd_o'], true)) $grp = $r['n'];
		if (@$r['t'] !== 'in' || @$r['fmt'] !== 'm' || !empty($r['old'])) continue;
		if (in_array($r['k'], ['s_agg'], true) || strpos($r['k'], 'st_') === 0) continue;
		$g = $r['st'] === 'hd_g' ? 'Басқа' : $grp;
		$cats[] = ['k' => $r['k'], 'n' => $r['n'], 'g' => $g];
		$names[$r['k']] = ($r['n'] === 'Басқада' ? $g.' · ' : '').$r['n'];
	}

	$pnl_add = function ($d, $k, $v) use ($company, $has_b, $user_id) {
		$v = intval($v); $now = date('Y-m-d H:i:s'); $uid = intval($user_id);
		db::query("INSERT INTO company_pnl (company_id, ".($has_b ? "branch_id, " : "")."`day`, `plan`, row_key, amount, upd_by, upd_dt)
			VALUES ('$company', ".($has_b ? "0, " : "")."'$d', 0, '$k', GREATEST($v, 0), '$uid', '$now')
			ON DUPLICATE KEY UPDATE amount = GREATEST(amount + ($v), 0), upd_by = VALUES(upd_by), upd_dt = VALUES(upd_dt)");
	};
	$list = function ($d) use ($company, $names, $pays) {
		$a = []; $sum = 0;
		$q = db::query("select e.*, u.name uname from company_expense e left join `user` u on u.id = e.user_id where e.company_id = '$company' and e.day = '$d' order by e.id desc");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$sum += $r['amount'];
			$a[] = ['id' => (int)$r['id'], 'cat' => $names[$r['row_key']] ?? $r['row_key'], 'amount' => (int)$r['amount'], 'note' => (string)$r['note'],
				'pay' => $pays[$r['pay']] ?? '', 'time' => substr((string)$r['ins_dt'], 11, 5), 'who' => (string)$r['uname']];
		}
		return ['items' => $a, 'sum' => $sum];
	};
	$day_ok = function ($d) use ($today_bd) { return preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) && strtotime($d) && $d <= $today_bd; };

	if (isset($_GET['add'])) {
		$d = (string)@$_POST['d']; $k = (string)@$_POST['k'];
		$v = intval(round(floatval(str_replace([' ', ','], ['', '.'], (string)@$_POST['v']))));
		$note = mb_substr(trim(strip_tags((string)@$_POST['note'])), 0, 255);
		$pay = isset($pays[(string)@$_POST['pay']]) ? (string)$_POST['pay'] : 'cash';
		if (!$day_ok($d)) ex_out(['ok' => 0, 'err' => 'Күн қате (болашақ болмайды)']);
		if (!isset($names[$k])) ex_out(['ok' => 0, 'err' => 'Санатты таңдаңыз']);
		if ($v <= 0) ex_out(['ok' => 0, 'err' => 'Соманы жазыңыз']);
		$st = mysqli_prepare(db::$connect, "INSERT INTO company_expense (company_id, `day`, row_key, amount, note, pay, user_id, ins_dt) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
		$uid = intval($user_id); $now = date('Y-m-d H:i:s');
		mysqli_stmt_bind_param($st, 'ississsis', $company, $d, $k, $v, $note, $pay, $uid, $now);
		if (!mysqli_stmt_execute($st)) ex_out(['ok' => 0, 'err' => 'Сақталмады']);
		$pnl_add($d, $k, $v);
		ex_out(['ok' => 1] + $list($d));
	}

	if (isset($_GET['del'])) {
		$id = intval(@$_POST['id']);
		$r = mysqli_fetch_assoc(db::query("select * from company_expense where id = '$id' and company_id = '$company' limit 1"));
		if (!$r) ex_out(['ok' => 0, 'err' => 'Табылмады']);
		db::query("delete from company_expense where id = '$id'");
		$pnl_add($r['day'], $r['row_key'], -intval($r['amount']));
		ex_out(['ok' => 1] + $list($r['day']));
	}

	// санаттар + сол күннің тізімі
	$d = (string)@$_GET['d']; if (!$day_ok($d)) $d = $today_bd;
	ex_out(['ok' => 1, 'cats' => $cats, 'today' => $today_bd, 'd' => $d] + $list($d));
