<? include "../../config/core.php";
	if (isset($_GET['queue'])) session_write_close(); // жиі сұрау: сессия құлпын бірден босатамыз, бір браузердің басқа сұраулары кезекте тұрмасын (хостинг процесс лимиті, 2026-12-10)
	// Кухня экранының әрекеттері (orders/kitchen/index.php, assets/js/kitchen.js). Тек өз компаниясының тапсырысы.
	if (!$user_id) exit('none');
	$cid = (int)$company;

	// Статус тарихы (кассадағыдай, тек оқу)
	if (isset($_GET['history'])) {
		require_once __DIR__.'/../dist/hist.php';
		$o = mysqli_fetch_assoc(db::query("select * from retail_orders where id = '".(int)@$_POST['id']."' and company_id = '$cid' limit 1"));
		if ($o) echo dist_hist_html($o);
		exit();
	}

	// Автожаңарту: экрандағы белгі (sig) өзгермесе қысқа жауап, өзгерсе — дайын карточкалар (бет қайта жүктелмейді)
	if (isset($_GET['queue'])) {
		require __DIR__.'/list.php';
		$out = ['ids' => $kt_queue, 'sig' => $kt_sig, 'cnt' => $o_cnt];
		if ((string)@$_GET['sig'] !== $kt_sig) { ob_start(); kt_cards(); $out['html'] = ob_get_clean(); }
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
		exit();
	}

	// Жаңа (1) → Дайындалуда (8) → Дайын (2). Қате басылса: Дайын (2) → Дайындалуда (8)
	if (isset($_GET['kitchen_status'])) {
		$id = (int)@$_POST['id']; $st = (int)@$_POST['st'];
		$o = mysqli_fetch_assoc(db::query("select order_status, order_type from retail_orders where id = '$id' and company_id = '$cid' limit 1"));
		$cur = $o ? (int)$o['order_status'] : 0;
		$ok = $o && in_array((int)$o['order_type'], [1, 2, 4]) && (($st == 8 && in_array($cur, [1, 2])) || ($st == 2 && in_array($cur, [1, 8])));
		if (!$ok) exit('none');
		db::query("UPDATE `retail_orders` SET order_status = '$st', upd_dt = '$datetime' WHERE id = '$id' and order_status = '$cur'");
		db::query("INSERT INTO `retail_orders_log` (order_id, field, old_value, new_value, user_id, ins_dt) VALUES ('$id', 'status', '$cur', '$st', '".(int)$user_id."', '$datetime')");
		exit('yes');
	}

	echo 'none';
