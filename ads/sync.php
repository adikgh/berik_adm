<? include "../config/core.php";
	include "../opiu/lib.php";
	require_once "../config/ads.php";

	// Жарнама шығынын API-ден алу (config/ads.php).
	//   ?cron=КІЛТ          — барлық компанияның қосулы аккаунттары (сервер cron-ы, күнде бірнеше рет). Кілт sys_setting ads_cron_key.
	//   ?auto=1 (кірген)    — ОПиУ/РНП ашылғанда, өз компаниясы, 2 сағатта бір рет; дерек өзгерсе бет қайта жүктеледі
	//   ?now=1&days=N (POST) — «Қазір жаңарту» батырмасы (/ads/), соңғы N күн (1..90)
	header('Content-Type: application/json; charset=utf-8');
	function ads_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); }
	@set_time_limit(300);
	ignore_user_abort(true);
	mysqli_report(MYSQLI_REPORT_OFF);
	ads::table();

	if (isset($_GET['cron'])) {
		$key = sys_set('ads_cron_key');
		if ($key === '' || !hash_equals($key, (string)$_GET['cron'])) { http_response_code(403); ads_out(['ok' => 0, 'err' => 'key']); }
		$res = [];
		$q = db::query("select distinct company_id from company_ads where is_on = 1 and account_id <> '' and token <> ''");
		while ($q && $r = mysqli_fetch_assoc($q)) $res[intval($r['company_id'])] = ads::sync_company($r['company_id']);
		ads_out(['ok' => 1, 'res' => $res]);
	}

	if (!$user_id || @$user_right['positions_id'] == 3) ads_out(['ok' => 0, 'err' => 'Рұқсат жоқ']);
	$cid = intval($company);
	if (!$cid) ads_out(['ok' => 0, 'err' => 'Компания таңдалмаған']);
	session_write_close(); // ұзақ сұрау кезінде басқа беттер күтпесін

	if (isset($_GET['auto'])) {
		if (!ads::due($cid)) ads_out(['ok' => 1, 'changed' => 0]);
		$changed = 0;
		foreach (ads::accounts($cid, true) as $a) {
			if ($a['last_sync'] && strtotime($a['last_sync']) >= time() - ads::DUE_SEC) continue;
			$r = ads::sync_one($a);
			if (!empty($r['ok'])) $changed = 1;
		}
		ads_out(['ok' => 1, 'changed' => $changed]);
	}

	if (isset($_GET['now']) && $_SERVER['REQUEST_METHOD'] == 'POST') {
		if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) ads_out(['ok' => 0, 'err' => 'Бетті жаңартып, қайта көріңіз']);
		$days = max(1, min(90, intval(@$_POST['days'] ?: 7)));
		$to = date('Y-m-d');
		$from = date('Y-m-d', strtotime('-'.($days - 1).' day'));
		$res = ads::sync_company($cid, $from, $to);
		if (!$res) ads_out(['ok' => 0, 'err' => 'Қосулы аккаунт жоқ']);
		ads_out(['ok' => 1, 'res' => $res]);
	}

	ads_out(['ok' => 0, 'err' => 'Белгісіз сұрау']);
