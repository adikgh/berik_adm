<? include "../config/core.php";
	include "lib.php";

	if (!$user_id) { header('location: /'); exit; }

	wb::install();
	$cmp = (int)$company;

	$id = (int)@$_GET['id'];
	$w = $id ? wb::get($id, $cmp) : null;
	if ($id && !$w) { header('location: /waybill/'); exit; }
	$items = $w ? wb::items($id) : [];
	$posted = $w && $w['status'] == 1;
	if (!$w) $w = ['id' => 0, 'number' => wb::next_number($cmp), 'supplier_id' => 0, 'supplier_name' => '', 'doc_no' => '', 'doc_date' => date('Y-m-d'), 'total' => 0, 'paid' => 0, 'status' => 0, 'comment' => '', 'posted_dt' => null, 'ins_dt' => null, 'user_id' => 0];
	if (!$items && !$posted) $items = [['raw_id' => '', 'name' => '', 'unit' => 'кг', 'quantity' => '', 'price' => '', 'sum' => '']];

	// шикізат тізімі (атауды жазғанда ұсыну үшін)
	$raw = [];
	$rq = db::query("select id, name_kz, name_ru, ".(fun::has_col('product_raw', 'unit') ? 'unit' : "'' unit").", price from product_raw where company_id = '$cmp' order by name_kz");
	while ($rq && $r = mysqli_fetch_assoc($rq)) {
		$n = trim($r['name_kz'] ?: $r['name_ru']);
		$ru = trim((string)$r['name_ru']);
		$raw_n[(int)$r['id']] = $n;
		if ($n !== '') $raw[] = ['id' => (int)$r['id'], 'n' => $n, 'u' => fun::unit_norm($r['unit']), 'p' => (float)$r['price']] + ($ru !== '' && $ru !== $n ? ['r' => $ru] : []);
	}
	// жеткізуші тауары → шикізат (1 шт = factor), supplier_item кестесі болса
	$alias = [];
	if (fun::has_col('supplier_item', 'factor')) {
		$aq = db::query("select name, raw_id, factor from supplier_item where company_id = '$cmp'");
		while ($aq && $a = mysqli_fetch_assoc($aq)) $alias[] = ['n' => $a['name'], 'id' => (int)$a['raw_id'], 'f' => (float)$a['factor']];
	}
	$suppliers = db::query("select id, name from supplier where company_id = '$cmp' and (archive = 0 or id = '".(int)$w['supplier_id']."') order by name");
	if (@$_GET['s'] && !$w['id']) $w['supplier_id'] = (int)$_GET['s'];

	// Claude накладной оқу (кілт config/ai.php ішінде, браузерге берілмейді); Google Drive болса файл сонда сақталады
	include_once "../config/claude.php";
	$ai_on = claude::ready();
	$gd_on = false;
	if ($ai_on && defined('GDRIVE_CLIENT_ID') && GDRIVE_CLIENT_ID !== '') { include_once "../config/cfile.php"; $gd_on = cfile::drive_on(); }

	// накладнойға жүктелген файлдар (фото, PDF), Google Drive-та сақталған
	$wb_files = [];
	if ($w['id'] && fun::has_col('company_file', 'ref_id')) { include_once "../config/cfile.php"; $wb_files = cfile::list('waybill', $w['id'], $cmp); }

	// түгелдеу (waybill/check.php): кім, қашан, қанша тауарда айырма, құжаттан қанша теңгеге өзгеше
	$chk = !empty($w['chk_dt']) ? ['who' => fun::user($w['chk_uid']), 'n' => 0, 'sum' => 0] : null;
	if ($chk) foreach ($items as $i) if (wb::dif($i)) { $chk['n']++; $chk['sum'] += ((float)$i['qty_fact'] - (float)$i['qty_bad'] - (float)$i['qty_doc']) * (float)$i['price']; }
	$is_adm = @$user_right['positions_id'] == 3; // Админ: қабылдайды, бірақ себес пен кері қайтару директорда
	$dif_html = function ($i, $edit) {
		if (!wb::dif($i)) return '';
		$u = wb::h(fun::unit_norm($i['unit'])); $doc = (float)$i['qty_doc'];
		$t = [$doc > 0 ? 'Құжатта '.wb::qty($doc).' '.$u : 'Құжатта жоқ', (float)$i['qty_fact'] > 0 ? 'келгені '.wb::qty($i['qty_fact']).' '.$u : 'келмеді'];
		if ((float)$i['qty_bad'] > 0) $t[] = 'бүлінгені '.wb::qty($i['qty_bad']).' '.$u;
		return '<div class="wb_dif">'.implode(' · ', $t).((int)$i['bad_file'] ? ' <a class="wb_dif_ph" href="/files/?id='.(int)$i['bad_file'].'" target="_blank"><i class="fal fa-image"></i> фото</a>' : '')
			.($edit && $doc > 0 ? ' <span class="wb_dif_doc" data-q="'.wb::qty($doc).'">Құжаттағысын қою</span>' : '').'</div>';
	};

	$author = $w['user_id'] ? fun::user($w['user_id']) : null;
	$st = wb::status($w);

	// site setting
	$menu_name = 'waybill';
	$page_name = 'Накладной';
	$wb_tab = 'list';
	$css = ['waybill'];
	$js = ['waybill', 'waybill_import'];
?>
<? include "../block/header.php"; ?>

<div class="bl_c wb_page">

	<a class="wb_back" href="/waybill/"><i class="fal fa-arrow-left"></i> Накладнойлар</a>

	<div class="<?=($wb_files ? 'wb_two' : '')?>">
	<? if ($wb_files): // Накладнойдың түпнұсқа фотосы: компьютерде формамен қатар тұрады, басса үлкейеді ?>
	<div class="wb_side">
		<div class="wb_box">
			<div class="wb_box_h"><div>Түпнұсқасы<?=(count($wb_files) > 1 ? ' ('.count($wb_files).')' : '')?></div></div>
			<div class="wb_ph_big">
				<? $f = $wb_files[0]; if (strpos((string)$f['mime'], 'image/') === 0): ?><img src="<?=cfile::url($f)?>" alt=""><? else: ?><a href="<?=cfile::url($f)?>" target="_blank"><i class="fal fa-file-pdf"></i><span><?=wb::h($f['name'])?></span></a><? endif ?>
			</div>
			<? if (count($wb_files) > 1): ?>
			<div class="wb_files">
				<? foreach ($wb_files as $f): $img = strpos((string)$f['mime'], 'image/') === 0; ?>
					<a class="wb_file" href="<?=cfile::url($f)?>" target="_blank" data-img="<?=($img ? 1 : 0)?>" title="<?=wb::h($f['name'])?>">
						<? if ($img): ?><img src="<?=cfile::url($f)?>" loading="lazy" alt=""><? else: ?><i class="fal fa-file-pdf"></i><? endif ?>
					</a>
				<? endforeach ?>
			</div>
			<? endif ?>
			<? if (!$posted && $ai_on && $w['id'] && !wb::items($w['id']) && qa_can($user_right, 'wb')): ?><div class="wb_btn wb_btn_green wb_ai_fill"><i class="fal fa-magic"></i> ЖИ-мен толтыру</div><? endif ?>
		</div>
	</div>
	<? endif ?>

	<div class="wb_doc" data-id="<?=$w['id']?>" data-posted="<?=($posted ? 1 : 0)?>" data-cmp="<?=$cmp?>">

		<!-- Негізгі деректер -->
		<div class="wb_box">
			<div class="wb_box_h">
				<div>№ <?=$w['number']?> <span class="wb_st wb_st_<?=$st[0]?>"><?=$st[1]?></span></div>
				<? if ($w['id']): ?>
					<div class="wb_small">
						<?=($author ? wb::h(trim($author['name'].' '.$author['surname'])).' · ' : '')?>жасалды <?=wb::dt($w['ins_dt'], true)?>
						<?=($posted ? ' · қабылданды '.wb::dt($w['posted_dt'], true) : '')?>
					</div>
				<? endif ?>
			</div>
			<? if ($chk): ?>
				<div class="wb_chk <?=($chk['n'] ? 'wb_chk_bad' : '')?>"><i class="fal <?=($chk['n'] ? 'fa-exclamation-circle' : 'fa-check-circle')?>"></i><div><b><?=($chk['n'] ? $chk['n'].' тауарда айырма бар' : 'Бәрі құжаттағыдай келген')?></b>
					<span>Түгелдеді: <?=wb::h($chk['who'] ? trim($chk['who']['name'].' '.$chk['who']['surname']) : '')?>, <?=wb::dt($w['chk_dt'], true)?><?=(round($chk['sum']) ? '. Құжаттан '.wb::sum(abs($chk['sum'])).($chk['sum'] < 0 ? ' кем' : ' артық') : '')?></span></div></div>
			<? endif ?>

			<div class="wb_grid">
				<label class="wb_fld">
					<span class="wb_lbl">Жеткізуші</span>
					<select class="wb_inp wb_f_supplier" <?=($posted ? 'disabled' : '')?>>
						<option value="0">Таңдаңыз</option>
						<? while ($s = mysqli_fetch_assoc($suppliers)): ?>
							<option value="<?=$s['id']?>" <?=($w['supplier_id'] == $s['id'] ? 'selected' : '')?>><?=wb::h($s['name'])?></option>
						<? endwhile ?>
						<? if (!$posted): ?><option value="new">+ Жаңа жеткізуші</option><? endif ?>
					</select>
					<input type="text" class="wb_inp wb_f_supplier_new dsp_n" placeholder="Жаңа жеткізушінің аты">
				</label>
				<label class="wb_fld">
					<span class="wb_lbl">Күні</span>
					<input type="date" class="wb_inp wb_f_date" value="<?=wb::h($w['doc_date'])?>" <?=($posted ? 'disabled' : '')?>>
				</label>
				<label class="wb_fld">
					<span class="wb_lbl">Жеткізушінің накладной нөмірі</span>
					<input type="text" class="wb_inp wb_f_docno" value="<?=wb::h($w['doc_no'])?>" placeholder="Міндетті емес" <?=($posted ? 'disabled' : '')?>>
				</label>
				<label class="wb_fld">
					<span class="wb_lbl">Түсініктеме</span>
					<input type="text" class="wb_inp wb_f_comment" value="<?=wb::h($w['comment'])?>" placeholder="Міндетті емес" <?=($posted ? 'disabled' : '')?>>
				</label>
			</div>
		</div>

		<!-- Тауарлар -->
		<div class="wb_box wb_table">
			<div class="wb_box_h">
				<div>Тауарлар</div>
				<? if (!$posted): ?>
					<div class="wb_imp_bar">
						<div class="wb_small">Атауын жазыңыз, «Шикізат» тізімінен ұсынады</div>
						<div class="wb_btn wb_btn_light wb_imp_open"><i class="fal fa-file-import"></i> Файлдан жүктеу (Excel, PDF)</div>
					</div>
				<? endif ?>
			</div>
			<div class="wb_tr wb_th">
				<div class="wb_td wb_td_n">#</div>
				<div class="wb_td wb_td_name">Атауы</div>
				<div class="wb_td wb_td_unit">Өлшемі</div>
				<div class="wb_td">Саны</div>
				<div class="wb_td">Бағасы, ₸</div>
				<div class="wb_td">Сомасы, ₸</div>
				<? if (!$posted): ?><div class="wb_td wb_td_x"></div><? endif ?>
			</div>
			<div class="wb_rows">
				<? foreach ($items as $k => $i): ?>
					<? if ($posted): ?>
						<div class="wb_tr">
							<div class="wb_td wb_td_n"><?=$k + 1?></div>
							<div class="wb_td wb_td_name"><div class="wb_name"><?=wb::h($i['name'])?></div><?=$dif_html($i, false)?><? if (!$is_adm && (int)$i['raw_id'] && isset($raw_n[(int)$i['raw_id']])): ?><a class="wb_small wbr_lnk" href="/waybill/raw.php?id=<?=(int)$i['raw_id']?>"><i class="fal fa-chart-line"></i> <?=wb::h($raw_n[(int)$i['raw_id']])?></a><? endif ?></div>
							<div class="wb_td wb_td_unit" data-h="Өлшемі"><?=wb::h(fun::unit_norm($i['unit']))?></div>
							<div class="wb_td" data-h="Саны"><?=wb::qty($i['quantity'])?></div>
							<div class="wb_td" data-h="Бағасы"><?=wb::sum($i['price'])?></div>
							<div class="wb_td" data-h="Сомасы"><b><?=wb::sum($i['sum'])?></b></div>
						</div>
					<? else: ?>
						<div class="wb_tr wb_row <?=(wb::dif($i) ? 'wb_row_dif' : '')?>" data-iid="<?=(int)@$i['id']?>">
							<div class="wb_td wb_td_n wb_row_n"><?=$k + 1?></div>
							<div class="wb_td wb_td_name">
								<input type="text" class="wb_inp wb_r_name" list="wb_raw_list" value="<?=wb::h($i['name'])?>" data-raw="<?=(int)$i['raw_id']?>" placeholder="Мысалы: Күріш">
								<?=$dif_html($i, true)?>
								<? if (!$is_adm && (int)$i['raw_id'] && isset($raw_n[(int)$i['raw_id']])): ?><a class="wb_small wbr_lnk" href="/waybill/raw.php?id=<?=(int)$i['raw_id']?>"><i class="fal fa-chart-line"></i> <?=wb::h($raw_n[(int)$i['raw_id']])?><?=(wb::f($i) != 1 ? ' · 1 '.wb::h(fun::unit_norm($i['unit'])).' = '.wb::qty(wb::f($i)) : '')?></a><? endif ?>
							</div>
							<div class="wb_td wb_td_unit" data-h="Өлшемі">
								<select class="wb_inp wb_r_unit">
									<? $iu = fun::unit_norm($i['unit']); foreach (wb::$units as $u): ?><option <?=($iu == $u ? 'selected' : '')?>><?=$u?></option><? endforeach ?>
									<? if ($iu && !in_array($iu, wb::$units)): ?><option selected><?=wb::h($iu)?></option><? endif ?>
								</select>
							</div>
							<div class="wb_td" data-h="Саны"><input type="text" inputmode="decimal" class="wb_inp wb_r_qty" value="<?=($i['quantity'] !== '' ? wb::qty($i['quantity']) : '')?>" placeholder="0"></div>
							<div class="wb_td" data-h="Бағасы"><input type="text" inputmode="decimal" class="wb_inp wb_r_price" value="<?=($i['price'] !== '' ? (float)$i['price'] : '')?>" placeholder="0"></div>
							<div class="wb_td" data-h="Сомасы"><input type="text" inputmode="decimal" class="wb_inp wb_r_sum" value="<?=($i['sum'] !== '' ? (float)$i['sum'] : '')?>" placeholder="0"></div>
							<div class="wb_td wb_td_x"><div class="wb_x" title="Жолды өшіру"><i class="fal fa-times"></i></div></div>
						</div>
					<? endif ?>
				<? endforeach ?>
			</div>
			<div class="wb_foot">
				<? if (!$posted): ?>
					<div class="wb_btn wb_btn_light wb_add_row"><i class="fal fa-plus"></i> Жол қосу</div>
				<? else: ?><div></div><? endif ?>
				<div class="wb_total">Барлығы: <b class="wb_total_v"><?=wb::sum($w['total'])?></b></div>
			</div>
		</div>

		<!-- Төлем -->
		<div class="wb_box">
			<div class="wb_box_h"><div>Жеткізушіге төлем</div></div>
			<div class="wb_pay">
				<label class="wb_fld">
					<span class="wb_lbl">Төленді, ₸</span>
					<input type="text" inputmode="decimal" class="wb_inp wb_f_paid" value="<?=((float)$w['paid'] ?: '')?>" placeholder="0">
				</label>
				<div class="wb_btn wb_btn_light wb_pay_full">Толық төленді</div>
				<div class="wb_pay_debt">Қарыз: <b class="wb_debt_v wb_c_red"><?=wb::sum(wb::debt($w))?></b></div>
				<? if ($posted): ?><div class="wb_btn wb_pay_save"><i class="fal fa-check"></i> Төлемді сақтау</div><? endif ?>
			</div>
		</div>

		<!-- Батырмалар -->
		<div class="wb_actions">
			<? if (!$posted): ?>
				<? if (empty($ktc)): // Кухня хостында тек жоба: қабылдауды админ жасайды (config/alias.php) ?><div class="wb_btn wb_btn_green wb_save" data-post="1"><i class="fal fa-check-double"></i> Қабылдау (қалдыққа қосу)</div><? endif ?>
				<div class="wb_btn wb_save" data-post="0"><i class="fal fa-save"></i> Жоба ретінде сақтау</div>
				<? if ($w['id']): ?>
					<a class="wb_btn wb_btn_light" target="_blank" href="/waybill/print.php?id=<?=$w['id']?>"><i class="fal fa-print"></i> Басып шығару</a>
					<div class="wb_btn wb_btn_red wb_delete"><i class="fal fa-trash-alt"></i> Өшіру</div>
				<? endif ?>
			<? else: ?>
				<a class="wb_btn" target="_blank" href="/waybill/print.php?id=<?=$w['id']?>"><i class="fal fa-print"></i> Басып шығару</a>
				<? if (empty($ktc)): ?>
				<? if (!$is_adm && wb::cost_ready()): ?><? if (empty($w['cost_on'])): ?><div class="wb_btn wb_btn_green wb_cost" data-on="1"><i class="fal fa-calculator"></i> Себеске қосу</div><div class="wb_small">Шикізат бағасы (Себес) тек себеске қосылған накладнойдан алынады.</div><? else: ?><div class="wb_btn wb_btn_light wb_cost" data-on="0"><i class="fal fa-calculator"></i> Себестен алу</div><? endif ?><? endif ?>
				<? if (!$is_adm): ?><div class="wb_btn wb_btn_light wb_unpost"><i class="fal fa-undo"></i> Қабылдауды болдырмау</div>
				<div class="wb_small">Өзгерту үшін алдымен қабылдауды болдырмаңыз, қалдық қайта азаяды.</div><? endif ?>
				<? endif ?>
			<? endif ?>
		</div>
	</div>
	</div>

	<datalist id="wb_raw_list">
		<? foreach ($raw as $r): ?><option value="<?=wb::h($r['n'])?>"></option><? endforeach ?>
	</datalist>
	<script>window.wb_raw = <?=json_encode($raw, JSON_UNESCAPED_UNICODE)?>; window.wb_alias = <?=json_encode($alias, JSON_UNESCAPED_UNICODE)?>; window.wb_ai_on = <?=($ai_on ? 'true' : 'false')?>; window.wb_gd_on = <?=($gd_on ? 'true' : 'false')?>;</script>

</div>

<? include "../block/footer.php"; ?>
