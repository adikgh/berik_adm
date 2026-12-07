<? include "../config/core.php";
	require_once "../config/receipt.php";

	header('Content-Type: application/json; charset=utf-8');
	function out($ok, $msg = '') { exit(json_encode(['ok' => $ok, 'msg' => $msg], JSON_UNESCAPED_UNICODE)); }

	if (!$user_id || @$user_right['positions_id'] == 3) out(false, 'Рұқсат жоқ');
	if ($_SERVER['REQUEST_METHOD'] != 'POST' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) out(false, 'Бетті жаңартып, қайта көріңіз');
	$cmp = (int)$company;
	if (!$cmp) out(false, 'Компания таңдалмаған');

	// Кесте бірінші сақтағанда өзі жасалады (бар деректерге тимейді)
	receipt::create();
	mysqli_report(MYSQLI_REPORT_OFF);

	// Чек баптауын сақтау
	// 2026-12-07: точканың чегі (2+ точка): компанияның чегінен өзгешесі ғана company_branch.receipt_cfg-ке
	$rb = (int)@$_POST['bid'];
	if ($rb && !mysqli_num_rows(db::query("select id from company_branch where id = '$rb' and company_id = '$cmp'"))) out(false, 'Точка табылмады');
	if ($rb && isset($_GET['save'])) {
		$ok = receipt::save_own($cmp, $rb, receipt::clean($_POST));
		if ($ok && isset($_POST['has_print']) && class_exists('bt')) bt::bs_save($cmp, $rb, ['print' => isset($_POST['auto_print']) ? 1 : 0]);
		out($ok, 'Сақталды');
	}
	if ($rb && isset($_GET['reset'])) out((bool)db::query("update company_branch set receipt_cfg = NULL where id = '$rb' and company_id = '$cmp'"), 'Сақталды');

	if (isset($_GET['save'])) {
		$cfg = json_encode(receipt::clean($_POST), JSON_UNESCAPED_UNICODE);
		$logo = (string)@$_POST['logo'];
		if ($logo !== '' && !receipt::logo_ok($logo)) out(false, 'Логотип тек PNG не JPG, 400 КБ-тан аспасын');
		$st = mysqli_prepare(db::$connect, "insert into company_receipt (company_id, cfg, logo, upd_dt) values (?, ?, ?, now())
			on duplicate key update cfg = values(cfg), logo = values(logo), upd_dt = now()");
		mysqli_stmt_bind_param($st, 'iss', $cmp, $cfg, $logo);
		$ok = mysqli_stmt_execute($st);
		// Автомат чек (company.print)
		if ($ok && isset($_POST['has_print'])) db::query("update company set `print` = '".(isset($_POST['auto_print']) ? 1 : 0)."' where id = '$cmp'");
		out($ok, 'Сақталды');
	}

	// Әдепкі чекке қайтару
	if (isset($_GET['reset'])) {
		out((bool)db::query("delete from company_receipt where company_id = '$cmp'"), 'Сақталды: әдепкі чек');
	}

	out(false, 'Қате сұраныс');
