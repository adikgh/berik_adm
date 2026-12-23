<? include "../config/core.php";
	include "lib.php";

	header('Content-Type: application/json; charset=utf-8');
	function out($ok, $data = []) { exit(json_encode(array_merge(['ok' => $ok], $data), JSON_UNESCAPED_UNICODE)); }

	if (!$user_id) out(false, ['msg' => 'Кіру рұқсаты жоқ']);
	// Админ (3): жобаны түзетеді, қабылдайды, төлемін жазады (user 2026-12-23). Қайтару, себес, жеткізушілер тізімі директорда
	if (@$user_right['positions_id'] == 3 && !array_intersect(['save', 'delete', 'pay'], array_keys($_GET))) out(false, ['msg' => 'Кіру рұқсаты жоқ']);
	wb::install();
	$cmp = (int)$company;
	$now = date('Y-m-d H:i:s');

	// Накладнойды сақтау (жаңа немесе жоба). post=1 болса бірден қабылдайды.
	if (isset($_GET['save'])) {
		$id = (int)@$_POST['id'];
		if ($id) {
			$w = wb::get($id, $cmp);
			if (!$w) out(false, ['msg' => 'Накладной табылмады']);
			if ($w['status'] == 1) out(false, ['msg' => 'Накладной қабылданған. Алдымен қабылдауды болдырмаңыз.']);
		}

		// жеткізуші
		$sup = @$_POST['supplier_id'];
		$sup_new = wb::esc(@$_POST['supplier_new']);
		if ($sup === 'new') {
			if ($sup_new === '') out(false, ['msg' => 'Жаңа жеткізушінің атын жазыңыз']);
			$ex = db::query("select id from supplier where company_id = '$cmp' and name = '$sup_new' limit 1");
			if ($ex && mysqli_num_rows($ex)) $sup = (int)mysqli_fetch_assoc($ex)['id'];
			else { db::query("insert into supplier (company_id, name) values ('$cmp', '$sup_new')"); $sup = (int)mysqli_insert_id(db::$connect); }
		} else {
			$sup = (int)$sup;
			if ($sup && !mysqli_num_rows(db::query("select id from supplier where id = '$sup' and company_id = '$cmp'"))) $sup = 0;
		}

		$date = @$_POST['doc_date'] && strtotime($_POST['doc_date']) ? date('Y-m-d', strtotime($_POST['doc_date'])) : date('Y-m-d');
		$doc_no = wb::esc(@$_POST['doc_no']);
		$comment = wb::esc(@$_POST['comment']);
		$paid = max(0, round(wb::num(@$_POST['paid']), 2));

		// түгелденген жолдар (waybill/check.php): құжаттағы, нақты және бүлінген саны сақталып қалады
		$old = []; if ($id) foreach (wb::items($id) as $o) $old[(int)$o['id']] = $o;
		// жолдар: сома серверде қайта есептеледі
		$rows = json_decode((string)@$_POST['items'], true);
		$items = []; $total = 0;
		if (is_array($rows)) foreach ($rows as $r) {
			$name = trim(strip_tags((string)@$r['name']));
			$qty = round(wb::num(@$r['qty']), 3);
			$price = round(wb::num(@$r['price']), 2);
			if ($name === '' && !$qty && !$price) continue;
			if ($name === '') out(false, ['msg' => 'Тауардың атауын жазыңыз']);
			$iid = (int)@$r['iid']; $chk = isset($old[$iid]['qty_doc']) ? $old[$iid] : null; if (!isset($old[$iid])) $iid = 0;
			if ($qty < 0 || (!$qty && !$chk)) out(false, ['msg' => '«'.$name.'» саны 0-ден көп болуы керек']);
			if ($price < 0) out(false, ['msg' => '«'.$name.'» бағасы дұрыс емес']);
			$unit = fun::unit_norm(strip_tags((string)@$r['unit'])) ?: 'кг';
			$sum = round($qty * $price, 2);
			$total += $sum;
			$items[] = ['raw_id' => (int)@$r['raw_id'], 'name' => mb_substr($name, 0, 255), 'unit' => mb_substr($unit, 0, 20), 'qty' => $qty, 'price' => $price, 'sum' => $sum, 'iid' => $iid, 'chk' => $chk];
			unset($old[$iid]);
		}
		if (!$items) out(false, ['msg' => 'Кемінде бір тауар қосыңыз']);
		$total = round($total, 2);

		// raw_id осы компанияныкі ме
		foreach ($items as &$i) {
			if ($i['raw_id'] && !mysqli_num_rows(db::query("select id from product_raw where id = '{$i['raw_id']}' and company_id = '$cmp'"))) $i['raw_id'] = 0;
		}
		unset($i);

		// factor (1 шт = 5 кг): формада жоқ, сондықтан ескі жолдан сақтаймыз (атауы, шикізаты, өлшемі сәйкес болса)
		$old_f = [];
		if ($id && fun::has_col('waybill_item', 'factor')) {
			foreach (wb::items($id) as $o) $old_f[(int)$o['raw_id'].'|'.$o['name'].'|'.fun::unit_norm($o['unit'])] = (float)$o['factor'];
		}
		foreach ($items as &$i) {
			$f = (float)@$old_f[$i['raw_id'].'|'.$i['name'].'|'.$i['unit']];
			$i['factor'] = $f > 0 ? round($f, 4) : 1;
		}
		unset($i);
		$has_f = fun::has_col('waybill_item', 'factor');

		mysqli_begin_transaction(db::$connect);
		$sup_sql = $sup ? "'$sup'" : 'NULL';
		if ($id) {
			$ok = db::query("update waybill set supplier_id = $sup_sql, doc_no = '$doc_no', doc_date = '$date', total = '$total', paid = '$paid',
				comment = '$comment', upd_dt = '$now' where id = '$id' and company_id = '$cmp' and status = 0");
			$ok = $ok && db::query("delete from waybill_item where waybill_id = '$id'");
		} else {
			$num = wb::next_number($cmp);
			$br = (int)$branch;
			$ok = db::query("insert into waybill (company_id, branch_id, number, supplier_id, doc_no, doc_date, total, paid, comment, user_id, ins_dt)
				values ('$cmp', '$br', '$num', $sup_sql, '$doc_no', '$date', '$total', '$paid', '$comment', '".(int)$user_id."', '$now')");
			$id = (int)mysqli_insert_id(db::$connect);
		}
		if ($ok && $id) {
			$vals = [];
			foreach ($items as $i) {
				$n = wb::esc($i['name']); $u = wb::esc($i['unit']);
				$c = $i['chk'];
				$vals[] = "(".($i['iid'] ?: 'NULL').", '$id', ".($i['raw_id'] ? "'{$i['raw_id']}'" : 'NULL').", '$n', '$u', '{$i['qty']}', '{$i['price']}', '{$i['sum']}'".($has_f ? ", '{$i['factor']}'" : '').($c ? ", '{$c['qty_doc']}', '{$c['qty_fact']}', '{$c['qty_bad']}', ".((int)$c['bad_file'] ?: 'NULL') : ', NULL, NULL, 0, NULL').")";
			}
			$ok = db::query("insert into waybill_item (id, waybill_id, raw_id, name, unit, quantity, price, sum".($has_f ? ', factor' : '').", qty_doc, qty_fact, qty_bad, bad_file) values ".implode(',', $vals));
		}
		if (!$ok || !$id) { mysqli_rollback(db::$connect); out(false, ['msg' => 'Сақтау кезінде қате шықты']); }
		mysqli_commit(db::$connect);

		if ((int)@$_POST['post'] == 1) {
			if (!wb::post($id, $cmp)) out(false, ['id' => $id, 'msg' => 'Жоба сақталды, бірақ қабылданбады. '.(wb::$err ?: 'Қабылдау кезінде қате шықты.')]);
			out(true, ['id' => $id, 'msg' => 'Қабылданды, қалдыққа қосылды']);
		}
		out(true, ['id' => $id, 'msg' => 'Сақталды']);
	}

	// Сатылымды шикізаттан азайту (граммовка бойынша). Кейін cron осы адресті шақыра алады.
	if (isset($_GET['sync_sales'])) {
		$r = wb::sales_sync($cmp);
		out(true, $r + ['missing_dishes' => count(wb::$sale_missing)]);
	}

	// Себеске қосу / алу (шикізат бағасы тек «Себеске қосылды» накладнойдан)
	if (isset($_GET['cost'])) {
		$id = (int)@$_POST['id']; $on = (int)@$_POST['on'] == 1;
		if (!wb::cost_ready()) out(false, ['msg' => 'Базаға waybill_cost_on.sql жүктелмеген']);
		if (!wb::cost_set($id, $cmp, $on)) out(false, ['msg' => 'Тек қабылданған накладнойды себеске қосуға болады']);
		out(true, ['msg' => $on ? 'Себеске қосылды: бағалар шикізат себесіне кірді' : 'Себестен алынды']);
	}

	// Қабылдауды болдырмау
	if (isset($_GET['unpost'])) {
		$id = (int)@$_POST['id'];
		if (!wb::unpost($id, $cmp)) out(false, ['msg' => 'Болдырмау мүмкін болмады']);
		out(true, ['msg' => 'Қабылдау болдырылмады, қалдық азайды']);
	}

	// Жобаны өшіру (қабылданғанын өшіруге болмайды)
	if (isset($_GET['delete'])) {
		$id = (int)@$_POST['id'];
		$w = wb::get($id, $cmp);
		if (!$w) out(false, ['msg' => 'Накладной табылмады']);
		if ($w['status'] == 1) out(false, ['msg' => 'Алдымен қабылдауды болдырмаңыз']);
		db::query("delete from waybill_item where waybill_id = '$id'");
		db::query("delete from waybill where id = '$id' and company_id = '$cmp' and status = 0");
		out(true, ['msg' => 'Өшірілді']);
	}

	// Төлемді жаңарту (қабылданған накладнойға да болады)
	if (isset($_GET['pay'])) {
		$id = (int)@$_POST['id'];
		$paid = max(0, round(wb::num(@$_POST['paid']), 2));
		if (!wb::get($id, $cmp)) out(false, ['msg' => 'Накладной табылмады']);
		$ok = db::query("update waybill set paid = '$paid', upd_dt = '$now' where id = '$id' and company_id = '$cmp'");
		out((bool)$ok, ['msg' => $ok ? 'Төлем сақталды' : 'Қате шықты']);
	}

	// Жеткізушіні сақтау
	if (isset($_GET['supplier_save'])) {
		$id = (int)@$_POST['id'];
		$name = wb::esc(@$_POST['name']);
		$phone = wb::esc(@$_POST['phone']);
		$note = wb::esc(@$_POST['note']);
		if ($name === '') out(false, ['msg' => 'Атын жазыңыз']);
		if ($id) $ok = db::query("update supplier set name = '$name', phone = '$phone', note = '$note', upd_dt = '$now' where id = '$id' and company_id = '$cmp'");
		else $ok = db::query("insert into supplier (company_id, name, phone, note) values ('$cmp', '$name', '$phone', '$note')");
		out((bool)$ok, ['msg' => $ok ? 'Сақталды' : 'Қате шықты']);
	}

	// Жеткізушіні архивке жіберу / қайтару
	if (isset($_GET['supplier_archive'])) {
		$id = (int)@$_POST['id'];
		$v = (int)@$_POST['v'] ? 1 : 0;
		$ok = db::query("update supplier set archive = '$v', upd_dt = '$now' where id = '$id' and company_id = '$cmp'");
		out((bool)$ok);
	}

	// Жеткізуші тауарын шикізатқа байлау: [{name, raw_id, factor}]
	if (isset($_GET['alias_save'])) {
		if (!fun::has_col('supplier_item', 'factor')) out(false, ['msg' => 'supplier_item кестесі әлі жоқ']);
		$rows = json_decode((string)@$_POST['items'], true); $n = 0;
		if (is_array($rows)) foreach (array_slice($rows, 0, 300) as $r) {
			$name = wb::esc(mb_substr(trim((string)@$r['name']), 0, 255));
			$raw = (int)@$r['raw_id'];
			$f = round(wb::num(@$r['factor']), 4);
			if ($name === '' || !$raw || $f <= 0) continue;
			$ok = db::query("select id from product_raw where id = '$raw' and company_id = '$cmp'");
			if (!$ok || !mysqli_num_rows($ok)) continue;
			if (db::query("insert into supplier_item (company_id, name, raw_id, factor) values ('$cmp', '$name', '$raw', '$f')
				on duplicate key update raw_id = values(raw_id), factor = values(factor), upd_dt = '$now'")) $n++;
		}
		out(true, ['n' => $n]);
	}

	out(false, ['msg' => 'Белгісіз сұрау']);
