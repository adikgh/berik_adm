<? include "../config/core.php";
	include "lib.php";

	// Расход: әр шығын жеке жазба (санат, сома, не үшін, төлем, күн) — шапкадағы «+ Қосу» ▸ Расход (block/exp_pop.php), user 2026-12-21.
	// Жазба company_expense-ке түседі және сол күннің ОПиУ жолына (company_pnl, branch_id 0) қосылады; өшірсе — алынады.
	// Жазып, айтып не чегін түсіріп қосу — opiu/exp_ai.php.
	include "exp_lib.php";

	// қолмен толтырылған өрістер: [санат, сома, не үшін, төлем]
	$form = function () use ($open, $pays) {
		$k = (string)@$_POST['k'];
		$v = intval(round(floatval(str_replace([' ', ','], ['', '.'], (string)@$_POST['v']))));
		$note = mb_substr(trim(strip_tags((string)@$_POST['note'])), 0, 255);
		$pay = isset($pays[(string)@$_POST['pay']]) ? (string)$_POST['pay'] : 'cash';
		if (!isset($open[$k])) ex_out(['ok' => 0, 'err' => 'Санатты таңдаңыз']);
		if ($v <= 0) ex_out(['ok' => 0, 'err' => 'Соманы жазыңыз']);
		return [$k, $v, $note, $pay];
	};
	// жазба: бастық кез келгенін, Админ тек өзінікін түзетеді
	$row = function () use ($company, $mine) {
		$r = mysqli_fetch_assoc(db::query("select e.* from company_expense e where e.id = '".intval(@$_POST['id'])."' and e.company_id = '$company'$mine limit 1"));
		if (!$r) ex_out(['ok' => 0, 'err' => 'Табылмады']);
		return $r;
	};

	if (isset($_GET['add'])) {
		$d = (string)@$_POST['d'];
		if (!$day_ok($d)) ex_out(['ok' => 0, 'err' => 'Күн қате (болашақ болмайды)']);
		list($k, $v, $note, $pay) = $form();
		$id = $ins($d, $k, $v, $note, $pay, array_slice(array_filter(array_map('intval', explode(',', (string)@$_POST['files']))), 0, 10));
		if (!$id) ex_out(['ok' => 0, 'err' => 'Сақталмады']);
		ex_out(['ok' => 1, 'id' => $id] + $list($d, [$id]));
	}

	// Түзету: ескі сомасы ОПиУ-дан алынып, жаңасы қосылады
	if (isset($_GET['edit'])) {
		$r = $row(); list($k, $v, $note, $pay) = $form();
		$e = function ($s) { return mysqli_real_escape_string(db::$connect, $s); };
		// екі рет басылса, ескі сома бір-ақ рет алынады
		if (!db::query("update company_expense set row_key = '".$e($k)."', amount = '$v', note = '".$e($note)."', pay = '$pay' where id = '".(int)$r['id']."' and row_key = '".$e($r['row_key'])."' and amount = '".(int)$r['amount']."'")) ex_out(['ok' => 0, 'err' => 'Сақталмады']);
		if (mysqli_affected_rows(db::$connect) > 0 && ($k !== $r['row_key'] || $v !== (int)$r['amount'])) { $pnl_add($r['day'], $r['row_key'], -intval($r['amount'])); $pnl_add($r['day'], $k, $v); }
		ex_out(['ok' => 1, 'id' => (int)$r['id']] + $list($r['day'], [(int)$r['id']]));
	}

	if (isset($_GET['del'])) {
		$r = $row();
		db::query("delete from company_expense where id = '".(int)$r['id']."'");
		if (mysqli_affected_rows(db::$connect) > 0) $pnl_add($r['day'], $r['row_key'], -intval($r['amount']));
		ex_out(['ok' => 1] + $list($r['day']));
	}

	// санаттар + сол күннің тізімі. ai — жазғанды ЖИ түсінеді, voice — дауысты сервер мәтінге айналдырады (config/speech.php)
	include_once "../config/claude.php"; include_once "../config/speech.php";
	$d = (string)@$_GET['d']; if (!$day_ok($d)) $d = $today_bd;
	ex_out(['ok' => 1, 'cats' => $cats, 'today' => $today_bd, 'd' => $d, 'ai' => claude::ready() ? 1 : 0, 'voice' => speech::ready() ? 1 : 0] + $list($d));
