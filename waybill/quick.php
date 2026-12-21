<? include "../config/core.php";
	include "lib.php";

	// Шапкадағы «+ Қосу» ▸ Накладной поп-апы (block/qa_pop.php), user 2026-12-21: жеткізушілер мен шикізат тізімі.
	// Сақтау — waybill/get.php?save (накладной бетіндегідей).
	header('Content-Type: application/json; charset=utf-8');
	if (!$user_id || @$user_right['positions_id'] == 3) exit(json_encode(['ok' => false, 'msg' => 'Кіру рұқсаты жоқ']));
	wb::install();
	$cmp = (int)$company;
	$sup = [];
	$q = db::query("select id, name from supplier where company_id = '$cmp' and archive = 0 order by name");
	while ($q && $r = mysqli_fetch_assoc($q)) $sup[] = ['id' => (int)$r['id'], 'n' => $r['name']];
	$raw = [];
	$q = db::query("select id, name_kz, name_ru, ".(fun::has_col('product_raw', 'unit') ? 'unit' : "'' unit").", price from product_raw where company_id = '$cmp' order by name_kz");
	while ($q && $r = mysqli_fetch_assoc($q)) {
		$n = trim((string)($r['name_kz'] ?: $r['name_ru'])); if ($n === '') continue;
		$raw[] = ['id' => (int)$r['id'], 'n' => $n, 'u' => fun::unit_norm((string)$r['unit']) ?: 'кг', 'p' => (float)$r['price']];
	}
	echo json_encode(['ok' => true, 'today' => date('Y-m-d'), 'sup' => $sup, 'raw' => $raw], JSON_UNESCAPED_UNICODE);
