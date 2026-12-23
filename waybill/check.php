<? include "../config/core.php";
	include "lib.php";
	include "../config/cfile.php";
	require_once "../config/qa.php";

	// Шеф-повар келген тауарды түгелдейді (user 2026-12-23 «Осы дұрыс»): әр тауарға «Келді», кем не артық келсе нақты саны, бүлінгені фотосымен.
	// «Дайын» басқанда накладной жоба болып қалады да, айырмасы директор мен админге қызылмен көрінеді. Бағаны повар көрмейді, склад пен төлемге тимейді.
	//   ?get  POST id              — тауарлар (бағасыз) мен фотолар
	//   ?bad  POST id, f[]         — бүлінген тауардың фотосы
	//   ?save POST id, items, add  — нақты сандар: items [{id, fact, bad, file}], add [{n, qty, u}] (құжатта жоқ, бірақ келген тауар)
	header('Content-Type: application/json; charset=utf-8');
	$out = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); };

	$cmp = (int)$company; $uid = (int)$user_id;
	if (!$uid || !$cmp || !qa_chef($user_right)) $out(['ok' => 0, 'msg' => 'Тауарды тек Шеф-повар түгелдейді']);
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') $out(['ok' => 0, 'msg' => 'Қате сұрау']);
	if (!$_POST && (int)@$_SERVER['CONTENT_LENGTH'] > 0) $out(['ok' => 0, 'err' => 'big', 'msg' => 'Файл тым үлкен']);
	wb::install();
	$id = (int)@$_POST['id']; $w = wb::get($id, $cmp);
	if (!$w) $out(['ok' => 0, 'msg' => 'Накладной табылмады']);

	if (isset($_GET['get'])) {
		$b = mysqli_fetch_row(db::query("select IS_USED_LOCK('wb_read_$id')"));
		$it = [];
		foreach (wb::items($id) as $i) $it[] = ['id' => (int)$i['id'], 'n' => $i['name'], 'u' => fun::unit_norm($i['unit']), 'doc' => (float)($i['qty_doc'] ?? $i['quantity']),
			'fact' => $i['qty_fact'] === null ? null : (float)$i['qty_fact'], 'bad' => (float)$i['qty_bad'], 'file' => (int)$i['bad_file']];
		$f = []; foreach (cfile::list('waybill', $id, $cmp) as $x) $f[] = ['url' => cfile::url($x), 'img' => strpos((string)$x['mime'], 'image/') === 0 ? 1 : 0];
		$out(['ok' => 1, 'id' => $id, 'number' => (int)$w['number'], 'sup' => (string)$w['supplier_name'], 'st' => (int)$w['status'], 'done' => $w['chk_dt'] ? 1 : 0, 'busy' => $b && $b[0] ? 1 : 0, 'items' => $it, 'files' => $f, 'units' => wb::$units]);
	}

	if ($w['status'] == 1) $out(['ok' => 0, 'msg' => 'Бұл накладной қабылданып қойған']);

	if (isset($_GET['bad'])) {
		$fs = cfile::uploaded('f', 1);
		if (!is_array($fs)) $out(['ok' => 0, 'err' => $fs === 'big' ? 'big' : 'file', 'msg' => $fs === 'big' ? 'Файл тым үлкен' : $fs]);
		$s = cfile::save($fs[0][0], $fs[0][2], $fs[0][1], 'waybill_bad', $cmp, $id, $uid);
		$out($s ? ['ok' => 1, 'file' => (int)$s['id'], 'url' => cfile::url($s)] : ['ok' => 0, 'msg' => 'Фото сақталмады: '.cfile::$err]);
	}

	if (isset($_GET['save'])) {
		$in = []; foreach ((array)json_decode((string)@$_POST['items'], true) as $r) if (is_array($r)) $in[(int)@$r['id']] = $r;
		$add = array_slice((array)json_decode((string)@$_POST['add'], true), 0, 100);
		mysqli_begin_transaction(db::$connect);
		$w = mysqli_fetch_assoc(db::query("select status from waybill where id = '$id' and company_id = '$cmp' for update"));
		$fail = function ($m) use ($out) { mysqli_rollback(db::$connect); $out(['ok' => 0, 'msg' => $m]); };
		if (!$w || $w['status'] == 1) $fail('Бұл накладной қабылданып қойған');
		$items = wb::items($id); $ok = true; $dif = 0;
		foreach ($items as $i) if (!isset($in[(int)$i['id']])) $fail('Тізім өзгеріп кеткен, терезені қайта ашыңыз');
		foreach ($items as $i) {
			$r = $in[(int)$i['id']];
			$fact = min(9999999, max(0, round(wb::num(@$r['fact']), 3))); $bad = min($fact, max(0, round(wb::num(@$r['bad']), 3)));
			$doc = (float)($i['qty_doc'] ?? $i['quantity']); $file = (int)@$r['file'];
			if ($file) { $f = cfile::get($file, $cmp); if (!$f || $f['kind'] !== 'waybill_bad' || (int)$f['ref_id'] !== $id) $file = 0; }
			$n = round($fact - $bad, 3); // складқа жарамдысы ғана түседі, құжаттағы саны qty_doc-та қалады
			if (abs($fact - $doc) > 0.0005 || $bad > 0) $dif++;
			$ok = $ok && db::query("update waybill_item set qty_doc = '$doc', qty_fact = '$fact', qty_bad = '$bad', bad_file = ".($file ?: 'NULL').", quantity = '$n', sum = '".round($n * $i['price'], 2)."' where id = '".(int)$i['id']."'");
		}
		foreach ($add as $r) {
			$nm = mb_substr(trim(strip_tags((string)@$r['n'])), 0, 255); $n = min(9999999, round(wb::num(@$r['qty']), 3)); if ($nm === '' || $n <= 0) continue;
			$u = mb_substr(fun::unit_norm(strip_tags((string)@$r['u'])) ?: 'шт', 0, 20); $e = wb::esc($nm); $dif++;
			$q = db::query("select id from product_raw where company_id = '$cmp' and (name_kz = '$e' or name_ru = '$e') limit 1"); $rid = $q && ($x = mysqli_fetch_row($q)) ? (int)$x[0] : 0;
			$ok = $ok && db::query("insert into waybill_item (waybill_id, raw_id, name, unit, quantity, price, sum, qty_doc, qty_fact) values ('$id', ".($rid ? "'$rid'" : 'NULL').", '$e', '".wb::esc($u)."', '$n', 0, 0, 0, '$n')");
		}
		$now = date('Y-m-d H:i:s');
		$ok = $ok && db::query("update waybill set total = (select IFNULL(SUM(sum), 0) from waybill_item where waybill_id = '$id'), chk_uid = '$uid', chk_dt = '$now', upd_dt = '$now' where id = '$id'");
		if (!$ok) $fail('Сақталмады, қайта көріңіз');
		mysqli_commit(db::$connect);

		// Директор мен Админге хабарлама: өздері растайды
		require_once "../config/push.php";
		$no = (int)wb::get($id, $cmp)['number']; $who = trim((string)@$user['name']);
		push::add($cmp, array_diff(push::who($cmp, 'ba'), [$uid]), 'task', function ($l) use ($no, $who, $dif) {
			return [push::L($l, "Тауар түгелденді: накладной №$no", "Товар проверен: накладная №$no", "Goods checked: waybill №$no", "Tovar tekshirildi: nakladnoy №$no", "Товар текшерилди: накладной №$no"),
				$who.'. '.($dif ? push::L($l, "$dif тауарда айырма бар", "Расхождений: $dif", "Differences: $dif", "$dif tovarda farq bor", "$dif товарда айырма бар") : push::L($l, 'Бәрі дұрыс келген', 'Всё совпало', 'Everything matches', 'Hammasi to‘g‘ri kelgan', 'Баары туура келген'))];
		});
		$out(['ok' => 1, 'dif' => $dif, 'msg' => $dif ? 'Жіберілді, айырмасы қызылмен белгіленді' : 'Жіберілді, бәрі дұрыс']);
	}

	$out(['ok' => 0, 'msg' => 'Белгісіз сұрау']);
