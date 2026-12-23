<? include "../../config/core.php";

	// Тағамдар ▸ Шикізат (тауар). 2026-12-18: стандарт бойынша толық бет — «Ун» бір жол, брендтері ішінде (products/cost2/rawtype.php, c2type).
	// Әр стандарт: өлшемі, бағасы (2 апта накладной орташасы | қолмен), қалдығы, соңғы закупы, рецептте неше жерде; сүзгі, іздеу, сұрыптау, CSV.
	// Терезеде: атауы, өлшемі, баға режимі, брендтер (1 өлш. = k, баға, жылжыту, бөлу, жою, тарихы), бренд қосу, басқа стандартты қосу, стандартты жою.
	// Сервер: products/raw/get.php. Стандарт кестесі жоқ базада (cost2_rawstd.sql іске қосылмаса) — бұрынғы жай тізім (cr_list.php).
	if (!$user_id) { header('location: /'); exit(); }
	require_once __DIR__.'/../cost2/rawtype.php';
	if (!c2type::v2()) {
		$cr = ['kind' => 'raw', 'table' => 'product_raw', 'add_key' => 'Add raw material', 'add_kz' => 'Шикізат қосу', 'empty_key' => 'No raw materials yet', 'empty_kz' => 'Әзірге шикізат жоқ'];
		include "../cr_list.php";
		exit();
	}

	$cmp = (int)$company;
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
	$tb = function ($t) { $q = sch::q("show tables like '$t'"); return $q && mysqli_num_rows($q) > 0; };
	c2type::auto($cmp); // стандарты жоқ жаңа шикізат аттас стандартқа өзі жиналады
	$types = c2type::all($cmp);

	// рецептте қолданылуы: тағам / сет құрамына тікелей (product_comp.raw_id) және дайындама құрамында (product_comp_part.raw_id)
	$use = [];
	$q = db::query("select raw_id, count(*) n from product_comp where company_id = '$cmp' and raw_id > 0 group by raw_id");
	while ($q && $r = mysqli_fetch_row($q)) $use[(int)$r[0]] = (int)$r[1];
	if ($tb('product_comp_part')) {
		$q = db::query("select p.raw_id, count(*) n from product_comp_part p join product_comp c on c.id = p.comp_id where c.company_id = '$cmp' and p.raw_id > 0 group by p.raw_id");
		while ($q && $r = mysqli_fetch_row($q)) $use[(int)$r[0]] = ($use[(int)$r[0]] ?? 0) + (int)$r[1];
	}
	// қалдық (точка тобының қоймасы, waybill/lib.php)
	$stock = []; $has_stock = $tb('product_raw_stock');
	if ($has_stock) {
		if (!class_exists('wb')) @include_once __DIR__.'/../../waybill/lib.php';
		if (class_exists('wb')) {
			$br = wb::branch($cmp, $branch);
			$q = db::query("select raw_id, quantity from ".wb::stock_sql($cmp, $br)." s");
			while ($q && $r = mysqli_fetch_row($q)) $stock[(int)$r[0]] = (float)$r[1];
		} else $has_stock = false;
	}

	// JS-ке: стандарттар және брендтері
	$D = []; $n_br = 0; $n_used = 0; $n_np = 0; $n_warn = 0;
	foreach ($types as $t) {
		$vs = []; $u = 0; $st = 0; $last = null; $sup = ''; $wid = 0; $warn = 0;
		foreach ($t['vars'] as $v) {
			$c = c2type::conv($v['unit'], $t['unit']); $k = $v['k'];
			if ($k === null) $warn = 1;
			$sq = isset($stock[$v['id']]) ? $stock[$v['id']] * ($c ?: ($k ?: 1)) : 0; $st += $sq;
			$u += $use[$v['id']] ?? 0;
			if ($v['last_d'] && (!$last || $v['last_d'] > $last)) { $last = $v['last_d']; $sup = $v['sup']; $wid = $v['wid']; }
			$vs[] = ['id' => $v['id'], 'n' => $v['name'], 'u' => $v['unit'] ?: 'шт', 'k' => $k, 'ks' => $v['kset'] ? 1 : 0, 'pr' => round($v['price'], 2), 'p' => round($v['pstd'], 2),
				'd' => $v['last_d'] ? date('d.m.y', strtotime($v['last_d'])) : '', 's' => $v['sup'], 'w' => (int)$v['wid'], 'us' => $use[$v['id']] ?? 0, 'st' => isset($stock[$v['id']]) ? round($stock[$v['id']], 3) : null];
		}
		$n_br += count($vs); if ($u) $n_used++; if (!($t['price'] > 0)) $n_np++; if ($warn) $n_warn++;
		$D[] = ['id' => $t['id'], 'n' => $t['name'], 'u' => $t['unit'], 'm' => $t['mode'], 'h' => $t['hand'] + 0, 'a' => $t['auto'] + 0, 'p' => $t['price'] + 0,
			'f' => $t['from'] ? date('d.m', strtotime($t['from'])) : '', 't' => $t['to'] ? date('d.m', strtotime($t['to'])) : '', 'nw' => $t['nw'],
			'us' => $u, 'st' => round($st, 3), 'ld' => $last ? date('d.m.y', strtotime($last)) : '', 'lk' => $last ?: '', 'ls' => $sup, 'lw' => $wid, 'wr' => $warn, 'v' => $vs];
	}
	$n_tc = count(c2type::candidates($cmp)); // «Ұқсас шикізатты стандартқа жинау» (Себес бетінде)

	$TX = [
		'add' => t::w('Add raw material', 'Шикізат қосу'), 'edit' => t::w('rw Edit standard', 'Шикізатты өзгерту'), 'brand' => t::w('rw Brand', 'Бренд'),
		'name' => t::w('Name', 'Атауы'), 'unit' => t::w('rw Unit', 'Өлшемі'), 'price' => t::w('rw Price', 'Бағасы'), 'save' => t::w('Save', 'Сақтау'), 'add_b' => t::w('Add', 'Қосу'),
		'auto' => t::w('c2 Std 2w avg', '2 апта накладной орташасы'), 'hand' => t::w('c2 Std manual', 'Қолмен'),
		'auto_n' => t::w('c2 Std auto none', 'накладной жоқ: брендтер бағасының орташасы'), 'auto_w' => t::w('c2 Std auto period', '{f}–{t}, {n} жол'),
		'brands' => t::w('c2 Std brands title', 'Брендтер'), 'bname' => t::w('c2 Std brand', 'Бренд / накладнойдағы атауы'), 'k' => t::w('c2 Std k', '1 өлш. ='),
		'last' => t::w('c2 Std last', 'Соңғы закуп'), 'stock' => t::w('rw Stock', 'Қалдық'), 'used' => t::w('rw Used n', '{n} жерде'), 'unused' => t::w('c2 Std not used', 'рецептте жоқ'),
		'split' => t::w('c2 Std split hint', 'Бұл брендті бөлек стандарт ету'), 'merge' => t::w('c2 Std merge', 'Басқа стандартты осыған қосу'),
		'del' => t::w('c2 Std del', 'Жою'), 'del_ok' => t::w('c2 Std del confirm', 'Иә, жою'), 'del_used' => t::w('c2 Std del used', 'Рецептте қолданылады: алдымен тағам / дайындамадан алып тастаңыз'),
		'del_hist' => t::w('rw Del history', 'Накладной / қалдық тарихы бар: жоюға болмайды, басқа стандартқа жылжытыңыз'),
		'move' => t::w('rw Move to', 'Басқа стандартқа жылжыту'), 'hist' => t::w('rw Price history', 'Баға тарихы мен қалдық'), 'new_brand' => t::w('rw New brand', 'Бренд қосу'),
		'std' => t::w('rw Standard', 'Стандарт'), 'std_new' => t::w('rw New standard', 'Жаңа стандарт (аты бойынша)'), 'per' => t::w('rw per', 'үшін'),
		'k_h' => t::w('rw k hint', 'Бренд басқа өлшеммен келсе: 1 қап = 25 кг, 1 бума = 100 шт'),
		'hint' => t::w('c2 Std hint', 'Дайындамада тек стандарт таңдалады. Кез келген бренд сатып алынса, бағасы стандарт өлшемге (кг / л / шт) аударылып, ортақ бағаға кіреді.'),
		'brands_n' => t::w('c2 Std brands', '{n} бренд'), 'nop' => t::w('No price', 'Бағасы жоқ'), 'warn' => t::w('c2 Std k unknown', 'Брендтің өлшемі стандартқа аударылмаған: 1 қап = неше кг екенін жазыңыз'),
		'saved' => t::w('Saved', 'Сақталды'), 'added' => t::w('Added', 'Қосылды'), 'deleted' => t::w('Deleted', 'Жойылды'), 'err' => t::w('Error, try again', 'Қате, қайта көріңіз'),
		'exists' => t::w('Already exists', 'Мұндай атау бар'), 'enter' => t::w('Enter name', 'Атауын жазыңыз'), 'pick' => t::w('rw Pick from list', 'Тізімнен таңдаңыз'),
		'empty' => t::w('rw Nothing found', 'Ештеңе табылмады'), 'more' => t::w('rw Show more', 'Тағы көрсету'), 'open' => t::w('rw Brands open', 'Брендтерін ашу'),
	];

	// site setting
	$menu_name = 'products';
	$pod_menu_name = 'raw';
	$page_name = 'Шикізат (тауар)';
	$page_key = 'Raw and goods';
	$css = ['products/main', 'products/catalog', 'products/raw'];
	$js = ['products/main', 'products/raw'];
?>
<? include "../../block/header.php"; ?>

	<div class="bl_c rw_page">

		<div class="ucours_t">
			<div class="ucours_tl">
				<div class="ucours_tm">
					<div class="btn btn_cl rw_add"><i class="fal fa-plus"></i><span><?=$h($TX['add'])?></span></div>
				</div>
			</div>
		</div>

		<? include "../aheader.php"; ?>

		<div class="rw_stats">
			<button type="button" class="rw_sc rw_f_act" data-f="all"><b><?=count($D)?></b><span><?=t::w('rw Stat all', 'Шикізат')?></span><small><?=$h(str_replace('{n}', $n_br, $TX['brands_n']))?></small></button>
			<button type="button" class="rw_sc" data-f="used"><b><?=$n_used?></b><span><?=t::w('rw Stat used', 'Рецептте бар')?></span></button>
			<button type="button" class="rw_sc" data-f="unused"><b><?=count($D) - $n_used?></b><span><?=t::w('rw Stat unused', 'Қолданылмайды')?></span></button>
			<button type="button" class="rw_sc<?=$n_np ? ' rw_sc_r' : ''?>" data-f="noprice"><b><?=$n_np?></b><span><?=t::w('rw Stat no price', 'Бағасы жоқ')?></span></button>
			<button type="button" class="rw_sc<?=$n_warn ? ' rw_sc_w' : ''?>" data-f="warn"><b><?=$n_warn?></b><span><?=t::w('rw Stat warn', 'Өлшемі белгісіз')?></span></button>
		</div>

		<div class="rw_bar">
			<div class="form_im rw_srch">
				<input type="text" placeholder="<?=t::h('rw Search', 'Шикізат не бренд іздеу')?>" class="form_txt rw_q">
				<i class="fal fa-search form_icon"></i>
			</div>
			<select class="rw_sort" aria-label="<?=t::h('rw Sort', 'Сұрыптау')?>">
				<option value="n"><?=t::w('rw Sort name', 'Аты бойынша')?></option>
				<option value="p"><?=t::w('rw Sort price', 'Бағасы бойынша')?></option>
				<option value="us"><?=t::w('rw Sort used', 'Көп қолданылатын')?></option>
				<option value="lk"><?=t::w('rw Sort last', 'Соңғы закуп')?></option>
				<? if ($has_stock): ?><option value="st"><?=t::w('rw Sort stock', 'Қалдығы')?></option><? endif ?>
			</select>
			<a class="rw_tb" href="/waybill/prices.php"><i class="fal fa-chart-line"></i> <span><?=t::w('rw Prices page', 'Бағалар')?></span></a>
			<? if ($n_tc): ?><a class="rw_tb" href="/products/cost2/"><i class="fal fa-folder-tree"></i> <span><?=$h(str_replace('{n}', $n_tc, t::w('c2 Std btn', 'Ұқсас шикізатты {n} стандартқа жинау')))?></span></a><? endif ?>
			<button type="button" class="rw_tb rw_csv"><i class="fal fa-file-csv"></i> <span>CSV</span></button>
		</div>

		<div class="rw_head<?=$has_stock ? ' rw_hs' : ''?>">
			<span class="rw_c_n"><?=t::w('Name', 'Атауы')?></span>
			<span class="rw_c_p"><?=$h($TX['price'])?></span>
			<? if ($has_stock): ?><span class="rw_c_s"><?=$h($TX['stock'])?></span><? endif ?>
			<span class="rw_c_l"><?=$h($TX['last'])?></span>
			<span class="rw_c_b"></span>
		</div>
		<div class="rw_list<?=$has_stock ? ' rw_hs' : ''?>"></div>
		<div class="ds_nr rw_none" hidden><i class="fal fa-ghost"></i><p><?=$h(count($D) ? $TX['empty'] : t::w('No raw materials yet', 'Әзірге шикізат жоқ'))?></p></div>
		<button type="button" class="rw_more" hidden><?=$h($TX['more'])?></button>

		<div class="rw_data" hidden data-o="<?=$h(json_encode(['d' => $D, 't' => $TX, 'stock' => $has_stock ? 1 : 0, 'units' => c2type::$units, 'bunits' => fun::$units], JSON_UNESCAPED_UNICODE))?>"></div>
	</div>

	<!-- raw.js футерде жүктеледі, сондықтан терезе футерден бұрын тұрады. Оң жақтан шығатын терезе: стандарт / бренд / жаңа шикізат (мазмұнын products/raw.js салады) -->
	<div class="pop_bl pop_bl2 rw_pop">
		<div class="pop_bl_a rw_back"></div>
		<div class="pop_bl_c">
			<div class="head_c">
				<h4 class="rw_pt"></h4>
				<div class="btn btn_dd rw_back"><i class="fal fa-times"></i></div>
			</div>
			<div class="pop_bl_cl rw_pb"></div>
		</div>
	</div>

<? include "../../block/footer.php"; ?>
