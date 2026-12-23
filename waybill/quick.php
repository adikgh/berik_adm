<? include "../config/core.php";
	include "lib.php";

	// Шапкадағы «+ Қосу» ▸ Накладной поп-апы (block/qa_pop.php), user 2026-12-21: жеткізушілер мен шикізат тізімі.
	// Сақтау — waybill/get.php?save (накладной бетіндегідей).
	header('Content-Type: application/json; charset=utf-8');
	require_once "../config/qa.php";
	if (!$user_id || !qa_can($user_right, 'wb')) exit(json_encode(['ok' => false, 'msg' => 'Кіру рұқсаты жоқ']));
	wb::install();
	$cmp = (int)$company;
	$chef = qa_chef($user_right); // повар бағаны көрмейді, тауарды түгелдейді
	// Жобалар: осы терезеден бірден ашуға (соңғы 30 күн)
	$dr = [];
	$q = db::query("select w.id, w.number, w.ins_dt, w.total, w.chk_dt, s.name sup,
			(select COUNT(*) from waybill_item i where i.waybill_id = w.id) n,
			(select COUNT(*) from waybill_item i where i.waybill_id = w.id and i.qty_doc is not null and (i.qty_fact <> i.qty_doc or i.qty_bad > 0)) dif
		from waybill w left join supplier s on s.id = w.supplier_id
		where w.company_id = '$cmp' and w.status = 0 and w.ins_dt > '".date('Y-m-d H:i:s', time() - 30 * 86400)."' order by w.id desc limit 20");
	while ($q && $r = mysqli_fetch_assoc($q)) $dr[] = ['id' => (int)$r['id'], 'no' => (int)$r['number'], 'dt' => wb::dt($r['ins_dt']), 'sup' => (string)$r['sup'], 'n' => (int)$r['n'], 'chk' => $r['chk_dt'] ? 1 : 0, 'dif' => (int)$r['dif']] + ($chef ? [] : ['sum' => (float)$r['total']]);
	$sup = [];
	$q = db::query("select id, name from supplier where company_id = '$cmp' and archive = 0 order by name");
	while ($q && $r = mysqli_fetch_assoc($q)) $sup[] = ['id' => (int)$r['id'], 'n' => $r['name']];
	$raw = [];
	$q = db::query("select id, name_kz, name_ru, ".(fun::has_col('product_raw', 'unit') ? 'unit' : "'' unit").", price from product_raw where company_id = '$cmp' order by name_kz");
	while ($q && $r = mysqli_fetch_assoc($q)) {
		$n = trim((string)($r['name_kz'] ?: $r['name_ru'])); if ($n === '') continue;
		$raw[] = ['id' => (int)$r['id'], 'n' => $n, 'u' => fun::unit_norm((string)$r['unit']) ?: 'кг', 'p' => $chef ? 0 : (float)$r['price']];
	}
	echo json_encode(['ok' => true, 'today' => date('Y-m-d'), 'chef' => $chef ? 1 : 0, 'post' => empty($ktc) && !$chef ? 1 : 0, 'drafts' => $dr, 'sup' => $sup, 'raw' => $raw], JSON_UNESCAPED_UNICODE);
