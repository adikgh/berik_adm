<? include "../config/core.php";

	//
	if (!$user_id) { header('location: /'); exit(); }
	if ($user_right['positions_id'] == 3) { header('location: /kassa/'); exit(); }

	$company = intval($company);


	include 'calc.php';


	// site setting
	$menu_name = 'stats';
	$page_name = 'Статистика';
	$css = ['stats'];
	$js = ['st_pick'];
?>
<? include "../block/header.php"; ?>

	<div class="bl_c st_page" data-ajx-nav=".st_page">

		<!-- сүзгілер -->
		<div class="st_bar">
			<div class="st_seg">
				<a class="st_seg_i <?=$mode=='d'?'st_seg_act':''?>" href="?mode=d<?=$q_branch?>">Күн</a>
				<a class="st_seg_i <?=$mode=='w'?'st_seg_act':''?>" href="?mode=w<?=$q_branch?>">Апта</a>
				<a class="st_seg_i <?=$mode=='m'?'st_seg_act':''?>" href="?mode=m<?=$q_branch?>">Ай</a>
				<a class="st_seg_i <?=$mode=='y'?'st_seg_act':''?>" href="?mode=y<?=$q_branch?>">Жыл</a>
			</div>
			<div class="st_nav">
				<a class="st_nav_b" href="<?=$prev_link.$q_branch?>"><i class="far fa-chevron-left"></i></a>
				<div class="st_nav_t" data-pick="1" data-kind="stats" data-mode="<?=$mode?>" data-d="<?=$p_start_d?>" data-today="<?=$today_bd?>" data-q="<?=$q_branch?>"><?=$title?></div>
				<a class="st_nav_b" href="<?=$next_link.$q_branch?>"><i class="far fa-chevron-right"></i></a>
			</div>
			<? if (count($branches) > 1): ?>
				<div class="st_seg">
					<a class="st_seg_i <?=!$f_branch?'st_seg_act':''?>" href="?<?=$q_period?>">Барлығы</a>
					<? foreach ($branches as $id => $name): ?>
						<a class="st_seg_i <?=$f_branch==$id?'st_seg_act':''?>" href="?<?=$q_period?>&branch=<?=$id?>"><?=$name?></a>
					<? endforeach ?>
				</div>
			<? endif ?>
		</div>

		<? if ($is_future): ?>
			<div class="st_card st_empty">Бұл кезең әлі басталған жоқ.</div>
		<? else: ?>

		<!-- негізгі сандар -->
		<div class="st_kpis" id="st_kpis">
			<div class="st_kpi" data-m="cnt">
				<div class="st_kpi_h"><i class="fal fa-receipt"></i>Сатылым саны</div>
				<div class="st_kpi_v"><?=st_num($cnt)?> <?=st_delta($cnt, @$prv['cnt'])?></div>
				<div class="st_kpi_s"><?=$prev_name?>: <?=st_num(@$prv['cnt'])?></div>
			</div>
			<div class="st_kpi st_kpi_main st_kpi_act" data-m="total">
				<div class="st_kpi_h"><i class="fal fa-wallet"></i>Жалпы сумма</div>
				<div class="st_kpi_v"><?=st_money($total)?> <?=st_delta($total, @$prv['total'])?></div>
				<div class="st_kpi_s"><? if ($mode == 'd'): ?><?=$prev_name?>: <?=st_money(@$prv['total'])?><? else: ?>күніне орташа: <?=st_money($per_day)?><? endif ?></div>
			</div>
			<div class="st_kpi" data-m="avg">
				<div class="st_kpi_h"><i class="fal fa-shopping-basket"></i>Орташа чек</div>
				<div class="st_kpi_v"><?=st_money($avg)?> <?=st_delta($avg, $prv_avg)?></div>
				<div class="st_kpi_s"><?=$prev_name?>: <?=st_money($prv_avg)?></div>
			</div>
			<div class="st_kpi" data-m="otk">
				<div class="st_kpi_h"><i class="fal fa-ban"></i>Отказ</div>
				<div class="st_kpi_v"><?=st_num(@$otk['cnt'])?> <span class="st_kpi_vs"><?=st_money(@$otk['total'])?><?=(@$otk['kept'] ? ' · бізде қалды '.st_money($otk['kept']) : '')?></span></div>
				<div class="st_kpi_s"><?=$prev_name?>: <?=st_num(@$otk_prv['cnt'])?></div>
			</div>
		</div>

		<? if ($pnl): ?>
		<!-- айналым мен таза пайда (ОПиУ-мен бірдей есеп) -->
		<div class="st_kpis st_kpis3">
			<a class="st_kpi" href="<?=$opiu_link?>">
				<div class="st_kpi_h"><i class="fal fa-sync-alt"></i>Айналым</div>
				<div class="st_kpi_v"><?=st_money($pnl['sales'])?> <?=$st_delta_p($pnl['sales'], $pnl_prv['sales'])?></div>
				<div class="st_kpi_s"><?=$prev_name?>: <?=st_money($pnl_prv['sales'])?></div>
			</a>
			<a class="st_kpi" href="<?=$opiu_link?>">
				<div class="st_kpi_h"><i class="fal fa-coins"></i>Шығын</div>
				<div class="st_kpi_v"><?=st_money($pnl['cost'])?></div>
				<div class="st_kpi_s">себес <?=st_money(@$pnl['cost_p'])?><?=$pnl['filled'] ? '' : ' · басқа шығын ОПиУ-да жазылмаған'?></div>
			</a>
			<a class="st_kpi st_kpi_net <?=$pnl['net'] < 0 ? 'st_kpi_neg' : ''?>" href="<?=$opiu_link?>">
				<div class="st_kpi_h"><i class="fal fa-chart-line"></i>Таза пайда</div>
				<div class="st_kpi_v"><?=($pnl['net'] < 0 ? '−' : '').st_money(abs($pnl['net']))?> <?=$st_delta_p($pnl['net'], $pnl_prv['net'])?></div>
				<div class="st_kpi_s">маржа <?=$pnl['net_p']?>% · <?=$prev_name?>: <?=($pnl_prv['net'] < 0 ? '−' : '').st_money(abs($pnl_prv['net']))?></div>
			</a>
		</div>
		<? endif ?>

		<? if (@$future['cnt']): ?>
			<div class="st_note"><i class="fal fa-clock"></i>Алдағы предзаказдар: <b><?=st_num($future['cnt'])?></b> заказ, <b><?=st_money($future['total'])?></b>. Олар уақыты келгенде есепке қосылады.</div>
		<? endif ?>
		<? if ($is_current): ?>
			<div class="st_note st_note_l">Салыстыру: <?=$prev_name?>дың осы уақытқа дейінгі бөлігімен.</div>
		<? endif ?>

		<!-- график -->
		<div class="st_card">
			<div class="st_card_h">
				<div><?=$mode=='d'?'Сағат бойынша':($mode=='m'||$mode=='w'?'Күндер бойынша':'Айлар бойынша')?> <span id="st_g_m" class="st_g_m"></span></div>
				<div class="st_card_hr">
					<? if ($trend): ?><div class="st_card_hs st_trend_lg"><span></span>Тренд: <?=$trend['pct'] > 0 ? 'өсу +'.$trend['pct'].'%' : ($trend['pct'] < 0 ? 'төмендеу '.$trend['pct'].'%' : 'тұрақты')?></div><? endif ?>
					<? if ($best !== null && $g_max): ?><div class="st_card_hs" id="st_g_best">Ең жақсы: <?=$series[$best]['name']?>, <?=st_money($g_max)?></div><? endif ?>
				</div>
			</div>
			<div class="st_chart st_chart_<?=$mode?>" id="st_chart">
			<div class="st_chart_in" style="min-width:<?=$g_n * $g_minw?>px">
				<? if ($trend): ?>
					<svg class="st_trend" viewBox="0 0 1000 100" preserveAspectRatio="none"><line x1="<?=round($trend['x1'], 2)?>" y1="<?=round($trend['y1'], 2)?>" x2="<?=round($trend['x2'], 2)?>" y2="<?=round($trend['y2'], 2)?>" vector-effect="non-scaling-stroke" /></svg>
				<? endif ?>
				<? foreach ($series as $k => $s): ?>
					<a class="st_col <?=$s['today']?'st_col_today':''?> <?=$s['wk']?'st_col_wk':''?>" href="<?=$s['link']?>" data-n="<?=htmlspecialchars($s['name'])?>" data-cnt="<?=$s['cnt']?>" data-total="<?=$s['total']?>" data-avg="<?=$s['cnt'] ? intval($s['total'] / $s['cnt']) : 0?>" data-otk="<?=intval(@$s['otk'])?>">
						<div class="st_col_bar">
							<div class="st_col_f" style="height:<?=$g_max ? max($s['total'] ? 2 : 0, round($s['total'] / $g_max * 100)) : 0?>%"></div>
						</div>
						<div class="st_col_l"><?=$s['label']?></div>
						<div class="st_tip"><b><?=$s['name']?></b><span><?=st_money($s['total'])?></span><span><?=st_num($s['cnt'])?> заказ</span><span>орташа: <?=st_money($s['cnt'] ? $s['total'] / $s['cnt'] : 0)?></span><span>отказ: <?=st_num(@$s['otk'])?></span></div>
					</a>
				<? endforeach ?>
			</div>
			</div>
		</div>

		<div class="st_grid">

			<!-- төлем түрлері -->
			<div class="st_card">
				<div class="st_card_h"><div>Төлем түрлері</div></div>
				<? if ($pay_sum): ?>
					<div class="st_stack">
						<? foreach ($pays as $p): if (!$p['val']) continue; ?>
							<div style="width:<?=round($p['val'] / $pay_sum * 100, 2)?>%;background:<?=$p['clr']?>"></div>
						<? endforeach ?>
					</div>
				<? endif ?>
				<div class="st_list">
					<? foreach ($pays as $p): ?>
						<div class="st_li">
							<div class="st_li_n"><span class="st_dot" style="background:<?=$p['clr']?>"></span><?=$p['name']?></div>
							<div class="st_li_p"><?=$pay_sum ? round($p['val'] / $pay_sum * 100) : 0?>%</div>
							<div class="st_li_v"><?=st_money($p['val'])?></div>
						</div>
					<? endforeach ?>
					<div class="st_li st_li_sub">
						<div class="st_li_n"><i class="fal fa-truck"></i>Жеткізу ақысы</div>
						<div class="st_li_p"></div>
						<div class="st_li_v"><?=st_money(@$cur['pay_delivery'])?></div>
					</div>
				</div>
			</div>

			<!-- заказ түрлері -->
			<div class="st_card">
				<div class="st_card_h"><div>Заказ түрлері</div></div>
				<div class="st_list">
					<? foreach ($types as $t): ?>
						<div class="st_li st_li_bar">
							<div class="st_li_n"><i class="fal <?=$t['icon']?>"></i><?=$t['name']?></div>
							<div class="st_li_p"><?=st_num($t['cnt'])?> шт</div>
							<div class="st_li_v"><?=st_money($t['total'])?></div>
							<div class="st_li_line"><div style="width:<?=$total ? round($t['total'] / $total * 100, 1) : 0?>%"></div></div>
						</div>
					<? endforeach ?>
				</div>
			</div>

			<? if ($by_branch): ?>
				<!-- точкалар -->
				<div class="st_card">
					<div class="st_card_h"><div>Точкалар</div></div>
					<div class="st_list">
						<? foreach ($by_branch as $id => $b): ?>
							<a class="st_li st_li_bar" href="?<?=$q_period?>&branch=<?=$id?>">
								<div class="st_li_n"><i class="fal fa-store"></i><?=$b['name']?></div>
								<div class="st_li_p"><?=st_num($b['cnt'])?> шт</div>
								<div class="st_li_v"><?=st_money($b['total'])?></div>
								<div class="st_li_line"><div style="width:<?=$total ? round($b['total'] / $total * 100, 1) : 0?>%"></div></div>
							</a>
						<? endforeach ?>
					</div>
				</div>
			<? endif ?>

			<? if ($mode != 'd'): ?>
			<!-- апта күндері -->
			<div class="st_card">
				<div class="st_card_h"><div>Апта күндері</div><div class="st_card_hs">күніне орташа сумма</div></div>
				<div class="st_list">
					<? foreach ($wdays as $w): ?>
						<div class="st_li st_li_bar">
							<div class="st_li_n"><?=$w['name']?></div>
							<div class="st_li_p"></div>
							<div class="st_li_v"><?=st_money($w['avg'])?></div>
							<div class="st_li_line st_li_line_b"><div style="width:<?=$w_max ? round($w['avg'] / $w_max * 100, 1) : 0?>%"></div></div>
						</div>
					<? endforeach ?>
				</div>
			</div>
			<? endif ?>

		</div>

		<!-- тағамдар -->
		<div class="st_card">
			<div class="st_card_h"><div>Ең көп сатылған 10 тағам</div></div>
			<? if ($top): ?>
				<div class="st_list">
					<? foreach ($top as $i => $tp): ?>
						<div class="st_li st_li_bar">
							<div class="st_li_n"><span class="st_rank"><?=$i + 1?></span><?=htmlspecialchars(trim(strip_tags(html_entity_decode($tp['name_kz'] ?: ($tp['name_ru'] ?: '#'.$tp['product_id'])))))?><?=htmlspecialchars(pbr::lbl('', @$tp['br'], $f_branch))?></div>
							<div class="st_li_p"><?=st_num($tp['qty'])?> шт</div>
							<div class="st_li_v"><?=st_money($tp['total'])?></div>
							<div class="st_li_line"><div style="width:<?=round($tp['total'] / $top_max * 100, 1)?>%"></div></div>
						</div>
					<? endforeach ?>
				</div>
			<? else: ?>
				<div class="st_empty">Бұл кезеңде сатылым жоқ.</div>
			<? endif ?>
		</div>

		<? endif ?>

		<br><br>
	</div>

	<style>
		.st_kpis .st_kpi { cursor: pointer; transition: box-shadow .15s, border-color .15s; }
		.st_kpis .st_kpi:hover { box-shadow: 0 2px 10px rgba(0,0,0,.08); }
		.st_kpis .st_kpi_act { box-shadow: 0 0 0 2px #0c8f59 inset; }
		.st_g_m { font-weight: 400; opacity: .6; }
		.st_kpis3 { grid-template-columns: repeat(3, 1fr); }
		.st_kpis3 .st_kpi:hover { box-shadow: 0 2px 10px rgba(0,0,0,.08); }
		.st_kpi_net .st_kpi_v { color: var(--st-green); }
		.st_kpi_neg .st_kpi_v { color: #dc2626; }
		@media (max-width: 1000px) { .st_kpis3 { grid-template-columns: 1fr 1fr; } .st_kpis3 .st_kpi_net { grid-column: 1 / -1; } }
		@media (max-width: 480px) { .st_kpis3 { grid-template-columns: 1fr; } }
		.st_chart_otk .st_col_f { background: #e5484d; }
	</style>
	<script>
	// AJAX-пен кезең ауысқанда (fun.js ajx) қайта іске қосылады
	function stKpi() {
		var box = document.getElementById('st_kpis'), chart = document.getElementById('st_chart');
		if (!box || !chart) return;
		var names = {cnt: 'сатылым саны', total: '', avg: 'орташа чек', otk: 'отказ'};
		var money = {total: 1, avg: 1};
		var best = document.getElementById('st_g_best'), bestHtml = best ? best.innerHTML : '';
		var trend = chart.querySelector('.st_trend'), trendLg = document.querySelector('.st_trend_lg');
		function fmt(n, m) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + (money[m] ? ' ₸' : ''); }
		function show(m) {
			var cols = chart.querySelectorAll('.st_col'), max = 0, bi = null;
			cols.forEach(function (c) { var v = +c.dataset[m]; if (v > max) { max = v; bi = c; } });
			cols.forEach(function (c) {
				var v = +c.dataset[m];
				c.querySelector('.st_col_f').style.height = (max ? Math.max(v ? 2 : 0, Math.round(v / max * 100)) : 0) + '%';
			});
			chart.classList.toggle('st_chart_otk', m == 'otk');
			if (trend) trend.style.display = m == 'total' ? '' : 'none';
			if (trendLg) trendLg.style.display = m == 'total' ? '' : 'none';
			if (best) {
				best.innerHTML = m == 'total' ? bestHtml : (bi ? (m == 'otk' ? 'Ең көп: ' : 'Ең жоғары: ') + bi.dataset.n + ', ' + fmt(max, m) : '');
				best.style.display = best.innerHTML ? '' : 'none';
			}
			document.getElementById('st_g_m').textContent = names[m] ? '· ' + names[m] : '';
			box.querySelectorAll('.st_kpi').forEach(function (k) { k.classList.toggle('st_kpi_act', k.dataset.m == m); });
		}
		box.addEventListener('click', function (e) { var k = e.target.closest('.st_kpi'); if (k && k.dataset.m) show(k.dataset.m); });
	}
	stKpi();
	$(document).on('ajx:done', stKpi);
	</script>

<? include "../block/footer.php"; ?>
