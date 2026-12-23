<?
	// Расходтың ортақ бөлігі: opiu/exp.php (тізім, қолмен қосу, түзету, өшіру) және opiu/exp_ai.php (жазу, дауыс, чек фотосы).
	// Алдында config/core.php мен opiu/lib.php қосылады.
	require_once __DIR__."/../config/qa.php";
	header('Content-Type: application/json; charset=utf-8');
	function ex_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); }

	if (!$user_id || !qa_can($user_right, 'exp')) ex_out(['ok' => 0, 'err' => 'Рұқсат жоқ']);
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

	// Рөлге жабық санаттар шықпайды (config/qa.php). Санаттар: ОПиУ-дағы қолмен жазылатын шығын жолдары (сатылым мен жалақы емес — жалақы «Зарплата» арқылы)
	$cats = []; $names = []; $open = []; $grp = '';
	foreach (rnp_rows(rnp_types($company)) as $r) {
		if (in_array(@$r['st'], ['grp', 'hd_d', 'hd_g', 'hd_o'], true)) $grp = $r['n'];
		if (@$r['t'] !== 'in' || @$r['fmt'] !== 'm' || !empty($r['old'])) continue;
		if (in_array($r['k'], ['s_agg'], true) || strpos($r['k'], 'st_') === 0) continue;
		$names[$r['k']] = ($r['n'] === 'Басқада' ? ($r['st'] === 'hd_g' ? 'Басқа' : $grp).' · ' : '').$r['n'];
		if (!qa_exp_ok($user_right, $r['k'])) continue;
		$g = $r['st'] === 'hd_g' ? 'Басқа' : $grp;
		$cats[] = ['k' => $r['k'], 'n' => $r['n'], 'g' => $g];
		$open[$r['k']] = 1;
	}

	$pnl_add = function ($d, $k, $v) use ($company, $has_b, $user_id) {
		$v = intval($v); $now = date('Y-m-d H:i:s'); $uid = intval($user_id);
		db::query("INSERT INTO company_pnl (company_id, ".($has_b ? "branch_id, " : "")."`day`, `plan`, row_key, amount, upd_by, upd_dt)
			VALUES ('$company', ".($has_b ? "0, " : "")."'$d', 0, '$k', GREATEST($v, 0), '$uid', '$now')
			ON DUPLICATE KEY UPDATE amount = GREATEST(amount + ($v), 0), upd_by = VALUES(upd_by), upd_dt = VALUES(upd_dt)");
	};
	// Админ тек өзі жазғанын көреді, бастық бәрін. $day-дің тізімі; $new — енді ғана қосылғандар (терезеде белгіленеді)
	$mine = qa_boss(@$user_right['positions_id']) ? '' : " and e.user_id = '".(int)$user_id."'";
	$list = function ($d, $new = []) use ($company, $names, $pays, $mine) {
		$a = []; $sum = 0; $ids = [];
		$q = db::query("select e.*, u.name uname from company_expense e left join `user` u on u.id = e.user_id where e.company_id = '$company' and e.day = '$d'$mine order by e.id desc");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$sum += $r['amount']; $ids[] = (int)$r['id'];
			$a[] = ['id' => (int)$r['id'], 'k' => $r['row_key'], 'cat' => $names[$r['row_key']] ?? $r['row_key'], 'amount' => (int)$r['amount'], 'note' => (string)$r['note'],
				'p' => (string)$r['pay'], 'pay' => $pays[$r['pay']] ?? '', 'time' => substr((string)$r['ins_dt'], 11, 5), 'who' => (string)$r['uname'], 'new' => in_array((int)$r['id'], $new, true) ? 1 : 0, 'files' => []];
		}
		// чек фотолары
		if ($ids && fun::has_col('company_file', 'ref_id')) {
			$f = []; $q = db::query("select id, ref_id, mime from company_file where company_id = '$company' and kind = 'expense' and ref_id in (".implode(',', $ids).") order by id");
			while ($q && $r = mysqli_fetch_assoc($q)) $f[(int)$r['ref_id']][] = ['url' => '/files/?id='.(int)$r['id'], 'img' => strpos((string)$r['mime'], 'image/') === 0 ? 1 : 0];
			foreach ($a as &$x) $x['files'] = $f[$x['id']] ?? []; unset($x);
		}
		return ['items' => $a, 'sum' => $sum];
	};
	// Жазу: id қайтарады, сақталмаса 0. $files — cfile id-лері (чек фотосы)
	$ins = function ($d, $k, $v, $note, $pay, $files = []) use ($company, $user_id, $pnl_add) {
		$st = mysqli_prepare(db::$connect, "INSERT INTO company_expense (company_id, `day`, row_key, amount, note, pay, user_id, ins_dt) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
		$uid = intval($user_id); $now = date('Y-m-d H:i:s');
		mysqli_stmt_bind_param($st, 'ississis', $company, $d, $k, $v, $note, $pay, $uid, $now);
		if (!mysqli_stmt_execute($st)) return 0;
		$id = (int)mysqli_insert_id(db::$connect);
		$pnl_add($d, $k, $v);
		if ($files) { require_once __DIR__.'/../config/cfile.php'; cfile::link($files, 'expense', $id, $company); }
		return $id;
	};
	$day_ok = function ($d) use ($today_bd) { return preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) && strtotime($d) && $d <= $today_bd; };
