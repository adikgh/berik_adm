<?
	// Кухня тізімі: сұрау, белгі (kt_sig) және карточкалар (kt_cards). Бет (index.php) пен автожаңарту (get.php?queue) осыны бірге қолданады,
	// сондықтан бетті жаңартпай келген тапсырыс та дәл сондай болып шығады.
	if (!class_exists('core', false)) exit();

	// Кезекте: Жаңа (1) + Дайындалуда (8). Дайын: бүгін дайын болғандар (2 және одан әрі).
	$sort = @$_GET['sort'] == 'ready' ? 'ready' : 'queue';
	$cid = (int)$company;
	$types = "1, 2, 4"; // Жеткізу, Өзімен, Кафе (Сервис кухняға келмейді)
	if ($sort == 'queue') {
		$orders = db::query("select * from retail_orders where ins_dt BETWEEN '$start_cdate' and '$end_cdate' and `paid` = 1 and company_id = '$cid' and `order_type` in ($types) and `order_status` in (1, 8) order by ins_dt asc, number asc");
	} else {
		$orders = db::query("select o.* from retail_orders o
			join (select order_id, max(ins_dt) dt from retail_orders_log where field = 'status' and new_value = '2' group by order_id) l on l.order_id = o.id
			where o.ins_dt BETWEEN '$start_cdate' and '$end_cdate' and o.`paid` = 1 and o.company_id = '$cid' and o.`order_type` in ($types) and o.`order_status` not in (1, 8, 5, 6, 10)
			order by l.dt desc limit 60");
	}

	// Дайын болған уақыт (Дайын табы үшін)
	$ready_dt = [];
	if ($sort == 'ready') {
		$rq = db::query("select l.order_id, max(l.ins_dt) dt from retail_orders_log l join retail_orders o on o.id = l.order_id where o.company_id = '$cid' and o.ins_dt BETWEEN '$start_cdate' and '$end_cdate' and l.field = 'status' and l.new_value = '2' group by l.order_id");
		while ($r = mysqli_fetch_assoc($rq)) $ready_dt[(int)$r['order_id']] = $r['dt'];
	}
	$o_cnt = $orders ? mysqli_num_rows($orders) : 0;
	$tp_nm = [1 => t::w('Delivery', 'Жеткізу'), 2 => t::w('Pickup', 'Өзімен'), 4 => t::w('Cafe', 'Кафе')];
	$tp_ic = [1 => 'fa-car', 2 => 'fa-walking', 4 => 'fa-utensils'];
	$st_nm = [1 => t::st(1), 8 => t::st(8), 2 => t::st(2), 11 => t::st(11), 3 => t::st(3), 9 => t::st(9), 4 => t::st(4)];

	// Белгі: экранда не тұрғаны. Тапсырыстың өзі (нөмірі, статусы, түрі, өзгерген уақыты, ескертуі) мен тағамдарының саны.
	// Бұрын «саны + ең соңғы upd_dt» еді: бір тапсырыстың уақыты алда тұрса, одан кейінгілері байқалмай қалатын (2026-12-28).
	$kt_rows = []; $kt_ids = [];
	while ($orders && $r = mysqli_fetch_assoc($orders)) { $kt_rows[] = $r; $kt_ids[] = (int)$r['id']; }
	$kt_sig = [$sort, $start_cdate];
	foreach ($kt_rows as $r) $kt_sig[] = [$r['id'], $r['number'], $r['branch_id'], $r['order_status'], $r['order_type'], $r['upd_dt'], $r['ubd'], $r['preorder_dt'], $r['additional'], $r['comment'], @$r['table_name']];
	if ($kt_ids) {
		$q = db::query("select order_id, count(*) c, sum(quantity) s, max(id) m from retail_orders_products where order_id in (".implode(',', $kt_ids).") group by order_id order by order_id");
		while ($q && $r = mysqli_fetch_row($q)) $kt_sig[] = $r;
	}
	// Кезектегі id-лер (екі табта да): жаңа тапсырыстың дыбысы осыдан білінеді
	$kt_queue = $kt_ids;
	if ($sort == 'ready') {
		$kt_queue = [];
		$q = db::query("select id from retail_orders where ins_dt BETWEEN '$start_cdate' and '$end_cdate' and `paid` = 1 and company_id = '$cid' and `order_type` in ($types) and `order_status` in (1, 8) order by id asc");
		while ($q && $r = mysqli_fetch_row($q)) $kt_queue[] = (int)$r[0];
	}
	$kt_sig = md5(json_encode($kt_sig, JSON_PARTIAL_OUTPUT_ON_ERROR));

	function kt_cards() {
		extract($GLOBALS, EXTR_SKIP);
?>
				<? if ($o_cnt): ?>
					<? foreach ($kt_rows as $o): ?>
						<? $branch_d = $o['branch_id'] ? fun::branch($o['branch_id']) : 0;
							$ot = (int)$o['order_type']; $st = (int)$o['order_status'];
							$nm = (string)@$branch_d['code'].$o['number'];
							$pre = trim((string)$o['preorder_dt']);
							$note = trim(strip_tags((string)$o['additional'])); $cmt = trim(strip_tags((string)$o['comment'])); ?>
						<div class="uc_ui kt_card kt_st<?=$st?>" data-id="<?=(int)$o['id']?>">
							<div class="uc_uil2">
								<div class="kt_top">
									<div class="kt_nmb"><?=htmlspecialchars($nm)?></div>
									<div class="kt_info">
										<div class="kt_tags">
											<span class="kt_tp kt_tp<?=$ot?>"><i class="far <?=@$tp_ic[$ot]?>"></i> <?=@$tp_nm[$ot]?></span><? if (trim((string)@$o['table_name']) !== ''): ?> <span class="or_tbl" style="display:inline-block;margin-left:6px;padding:1px 8px;border-radius:8px;background:#eef6f1;color:#1f7a4d;font-size:12px;font-weight:600;vertical-align:middle"><i class="fal fa-chair"></i> <?=htmlspecialchars($o['table_name'])?></span><? endif ?>
											<? if (isset($st_nm[$st])): ?><span class="bp_st bp_st<?=$st?>"><?=$st_nm[$st]?></span><? endif ?>
										</div>
										<div class="bp_tm">
											<b class="bp_time"><?=date("H:i", strtotime($o['ins_dt']))?></b>
											<? if ($sort == 'queue'): ?><span class="kt_wait" data-t="<?=strtotime($o['ins_dt'])?>"></span><? endif ?>
											<? if ($sort == 'ready' && isset($ready_dt[(int)$o['id']])): ?><span class="kt_done"><i class="far fa-check"></i> <?=date("H:i", strtotime($ready_dt[(int)$o['id']]))?> · <?=max(0, (int)round((strtotime($ready_dt[(int)$o['id']]) - strtotime($o['ins_dt'])) / 60))?> <?=t::w('min', 'мин')?></span><? endif ?>
											<i class="far fa-history bp_hist_ic on_hist" data-id="<?=(int)$o['id']?>" data-nm="<?=htmlspecialchars($nm)?>" title="<?=t::h('Status history', 'Статус тарихы')?>"></i>
										</div>
									</div>
								</div>
								<? if ($pre !== ''): ?><div class="kt_pre"><i class="far fa-bell"></i> <?=t::w('Preorder', 'Предзаказ')?>: <b><?=htmlspecialchars($pre)?></b></div><? endif ?>

								<div class="kt_items">
									<? $ps = db::query("select * from retail_orders_products where order_id = '".(int)$o['id']."' order by ins_dt asc"); ?>
									<? while ($p = mysqli_fetch_assoc($ps)): $pd = product::product($p['product_id']); ?>
										<div class="kt_it">
											<b class="kt_q"><?=(float)$p['quantity'] + 0?></b>
											<span class="kt_n"><?=fun::name_html(@$pd['name_ru'])?></span>
										</div>
									<? endwhile ?>
								</div>

								<? if ($note !== '' || $cmt !== ''): ?>
									<div class="kt_note"><i class="far fa-comment-alt-lines"></i> <span><?=htmlspecialchars(trim($note.($note !== '' && $cmt !== '' ? ' · ' : '').$cmt))?></span></div>
								<? endif ?>

								<div class="kt_act">
									<? if ($st == 1): ?>
										<div class="btn kt_btn kt_btn_go on_kst" data-id="<?=(int)$o['id']?>" data-st="8"><i class="far fa-fire"></i> <?=t::w('Cook', 'Дайындау')?></div>
									<? endif ?>
									<? if ($st == 1 || $st == 8): ?>
										<div class="btn kt_btn kt_btn_ok on_kst" data-id="<?=(int)$o['id']?>" data-st="2"><i class="far fa-check"></i> <?=t::w('Ready', 'Дайын')?></div>
									<? elseif ($st == 2): ?>
										<div class="btn kt_btn kt_btn_back on_kst" data-id="<?=(int)$o['id']?>" data-st="8" data-ask="<?=t::h('Return the order to cooking?', 'Тапсырысты қайта «Дайындалуда» күйіне қайтару керек пе?')?>"><i class="far fa-undo"></i> <?=t::w('Return', 'Қайтару')?></div>
									<? endif ?>
								</div>
							</div>
						</div>
					<? endforeach ?>
				<? else: ?>
					<div class="ds_nr"><i class="fal fa-inbox"></i><p><?=($sort == 'queue' ? t::w('Queue is empty', 'Кезекте тапсырыс жоқ') : t::w('No orders', 'Тапсырыс жоқ'))?></p></div>
				<? endif ?>
<?
	}
