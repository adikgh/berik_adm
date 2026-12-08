<? include "../config/core.php";
	include "lib.php";

	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }

	@set_time_limit(120);
	clients::install();
	clients::sync($company);
	require_once "../config/loyalty.php";
	loyalty::sync($company); // кэшбэк: аяқталған/отказ тапсырыстарды реттеу

	$cmp = (int)$company;
	$OK = clients::OK;
	$per = clients::period();
	$ps = $per['start']; $pe = $per['end'];

	// точка сүзгісі
	$f_branch = intval(@$_GET['branch']);
	$BR = $f_branch ? " and ro.branch_id = '$f_branch'" : "";
	// точка таңдалса: тек осы точкада тапсырыс берген клиенттер
	$BRC = $f_branch ? " and exists (select 1 from retail_orders ro where ro.client_id = c.id and ro.company_id = '$cmp' and ro.branch_id = '$f_branch')" : "";
	$o_branches = [];
	$obq = db::query("select id, name from company_branch where company_id = '$cmp' order by number asc");
	while ($ob = mysqli_fetch_assoc($obq)) $o_branches[] = $ob;

	// ---- Кезең карточкалары ----
	$st = mysqli_fetch_assoc(db::query("select COUNT(DISTINCT ro.client_id) act, COUNT(*) cnt, IFNULL(SUM(ro.total), 0) s,
			COUNT(DISTINCT CASE WHEN c.first_dt >= '$ps' THEN ro.client_id END) nw
		from retail_orders ro join company_client c on c.id = ro.client_id
		where ro.company_id = '$cmp' and ro.client_id > 0 and $OK and ro.ins_dt >= '$ps' and ro.ins_dt < '$pe'$BR"));
	$all_cnt = (int)mysqli_fetch_assoc(db::query("select COUNT(*) n from retail_orders ro where ro.company_id = '$cmp' and $OK and ro.ins_dt >= '$ps' and ro.ins_dt < '$pe'$BR"))['n'];
	$base = mysqli_fetch_assoc(db::query("select COUNT(*) total,
			SUM(orders_cnt >= 2 and last_dt < NOW() - INTERVAL 30 DAY) sleep
		from company_client c where c.company_id = '$cmp' and c.archive = 0 and c.orders_cnt > 0$BRC"));
	$back = (int)$st['act'] - (int)$st['nw'];
	$avg = $st['cnt'] ? round($st['s'] / $st['cnt']) : 0;
	$share = $all_cnt ? round($st['cnt'] * 100 / $all_cnt) : 0;

	// ---- 12 айлық график ----
	$m_start = date('Y-m-01 06:00:00', strtotime(date('Y-m-01').' -11 month'));
	$months = [];
	for ($i = 11; $i >= 0; $i--) $months[date('Y-m', strtotime(date('Y-m-01')." -$i month"))] = ['act' => 0, 'nw' => 0, 's' => 0];
	$mq = db::query("select DATE_FORMAT(ro.ins_dt - INTERVAL 6 HOUR, '%Y-%m') m, COUNT(DISTINCT ro.client_id) act,
			COUNT(DISTINCT CASE WHEN DATE_FORMAT(c.first_dt - INTERVAL 6 HOUR, '%Y-%m') = DATE_FORMAT(ro.ins_dt - INTERVAL 6 HOUR, '%Y-%m') THEN ro.client_id END) nw,
			SUM(ro.total) s
		from retail_orders ro join company_client c on c.id = ro.client_id
		where ro.company_id = '$cmp' and ro.client_id > 0 and $OK and ro.ins_dt >= '$m_start'$BR
		group by m");
	while ($mq && $r = mysqli_fetch_assoc($mq)) if (isset($months[$r['m']])) $months[$r['m']] = $r;
	$m_max = 1; foreach ($months as $m) $m_max = max($m_max, (int)$m['act']);

	// ---- Тізім ----
	$seg = @$_GET['seg'];
	$sort = @$_GET['sort'] ?: 'sum';
	$q = trim((string)@$_GET['q']);
	// Тізім айналдырған сайын 30-дан жүктеледі (2026-12-09): алдымен ?n (әдепкі 30), кейін ?part=K — K-дан бастап 30 жол.
	$cl_step = 30;
	$cl_part = isset($_GET['part']) ? max(0, (int)$_GET['part']) : -1;
	$off = $cl_part >= 0 ? $cl_part : 0;
	$lim = $cl_part >= 0 ? $cl_step : min(600, max($cl_step, (int)@$_GET['n']));

	$where = "c.company_id = '$cmp'".$BRC;
	$where .= $seg == 'archive' ? " and c.archive = 1" : " and c.archive = 0";
	if ($seg == 'new') $where .= " and c.orders_cnt = 1";
	if ($seg == 'back') $where .= " and c.orders_cnt between 2 and 4 and c.last_dt >= NOW() - INTERVAL 30 DAY";
	if ($seg == 'loyal') $where .= " and c.orders_cnt >= 5 and c.last_dt >= NOW() - INTERVAL 30 DAY";
	if ($seg == 'sleep') $where .= " and c.orders_cnt >= 2 and c.last_dt < NOW() - INTERVAL 30 DAY";
	if ($q !== '') {
		$qd = preg_replace('/\D+/', '', $q);
		if (strlen($qd) == 11) $qd = substr($qd, 1);
		$qs = mysqli_real_escape_string(db::$connect, $q);
		$where .= " and (c.name LIKE '%$qs%' or c.address LIKE '%$qs%'".($qd !== '' ? " or c.phone LIKE '%$qd%'" : '').")";
	}

	// кезеңдегі тапсырыстар (p=all болса барлығы)
	$join = "left join (select ro.client_id, COUNT(*) pc, SUM(ro.total) psum, MAX(ro.ins_dt) pl from retail_orders ro
		where ro.company_id = '$cmp' and ro.client_id > 0 and $OK and ro.ins_dt >= '$ps' and ro.ins_dt < '$pe'$BR group by ro.client_id) p on p.client_id = c.id";
	$in_period = ($per['p'] != 'all' && !$q && !$seg);
	if ($in_period) $where .= " and p.pc > 0";
	else $where .= " and (c.orders_cnt > 0 or c.name is not null or c.archive = 1)";

	$orders = ['sum' => 'IFNULL(p.psum,0) desc, c.total_sum desc', 'cnt' => 'IFNULL(p.pc,0) desc, c.orders_cnt desc', 'last' => 'c.last_dt desc', 'new' => 'c.first_dt desc'];
	if ($per['p'] == 'all' || !$in_period) $orders = ['sum' => 'c.total_sum desc', 'cnt' => 'c.orders_cnt desc', 'last' => 'c.last_dt desc', 'new' => 'c.first_dt desc'];
	if (!isset($orders[$sort])) $sort = 'sum';

	$found = (int)mysqli_fetch_assoc(db::query("select COUNT(*) n from company_client c $join where $where"))['n'];
	$list = db::query("select c.*, IFNULL(p.pc,0) pc, IFNULL(p.psum,0) psum from company_client c $join where $where order by {$orders[$sort]} limit $off, $lim");
	$pages = max(1, ceil($found / $lim));

	// URL көмекшісі
	function cl_url($set = []) {
		$g = array_merge($_GET, $set);
		foreach ($g as $k => $v) if ($v === null || $v === '') unset($g[$k]);
		return '/clients/'.($g ? '?'.http_build_query($g) : '');
	}

	$p_names = ['d' => 'Күндік', 'w' => 'Апталық', 'm' => 'Айлық', 'y' => 'Жылдық'];
	$seg_names = ['' => 'Барлығы', 'new' => 'Жаңа', 'back' => 'Қайта келген', 'loyal' => 'Тұрақты', 'sleep' => 'Ұйықтап қалған', 'archive' => 'Архив'];

	// site setting
	$menu_name = 'clients';
	$page_name = 'Клиенттер';
	$css = ['clients'];
	$js = ['clients'];
?>
<? if ($cl_part >= 0) ob_start(); else include "../block/header.php"; ?>

<div class="bl_c cl_page" data-ajx-nav=".cl_page">

	<!-- Кезең -->
	<div class="cl_bar">
		<div class="cl_bar_l" style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
		<div class="cl_tabs">
			<? foreach ($p_names as $k => $v): ?>
				<a class="cl_tab <?=($per['p'] == $k ? 'cl_tab_act' : '')?>" href="<?=cl_url(['p' => $k, 'd' => null, 'page' => null, 'n' => null])?>"><?=$v?></a>
			<? endforeach ?>
		</div>
		<div class="cl_nav">
			<a class="cl_nav_b" href="<?=cl_url(['p' => $per['p'], 'd' => $per['prev'], 'page' => null, 'n' => null])?>" title="Алдыңғы"><i class="far fa-chevron-left"></i></a>
			<div class="cl_nav_t"><?=$per['title']?></div>
			<? if ($per['is_next']): ?>
				<a class="cl_nav_b" href="<?=cl_url(['p' => $per['p'], 'd' => $per['next'], 'page' => null, 'n' => null])?>" title="Келесі"><i class="far fa-chevron-right"></i></a>
			<? else: ?>
				<span class="cl_nav_b cl_nav_off"><i class="far fa-chevron-right"></i></span>
			<? endif ?>
		</div>
			<? if (count($o_branches) >= 2): ?>
				<div class="k_br">
					<a class="k_br_i <?=(!$f_branch?'k_br_act':'')?>" href="<?=cl_url(['branch' => null, 'page' => null, 'n' => null])?>"><i class="fal fa-store"></i><span><?=t::w('Branch: all', 'Барлық точка')?></span></a>
					<? foreach ($o_branches as $ob): ?>
						<a class="k_br_i <?=($f_branch == $ob['id']?'k_br_act':'')?>" href="<?=cl_url(['branch' => $ob['id'], 'page' => null, 'n' => null])?>"><span><?=htmlspecialchars($ob['name'])?></span></a>
					<? endforeach ?>
				</div>
			<? endif ?>
		</div>
		<? if (loyalty::on()): ?>
			<div class="cl_gos">
				<a class="cl_go" href="/clients/cashback.php"><i class="fal fa-coins"></i><span>Кэшбэк</span><i class="far fa-chevron-right cl_go_ar"></i></a>
				<a class="cl_go" href="/clients/gift.php"><i class="fal fa-gift"></i><span>Сыйлық</span><i class="far fa-chevron-right cl_go_ar"></i></a>
			</div>
		<? endif ?>
	</div>

	<!-- Карточкалар -->
	<div class="cl_cards">
		<div class="cl_card">
			<div class="cl_card_h">Белсенді клиенттер</div>
			<div class="cl_card_v"><?=number_format((int)$st['act'], 0, '', ' ')?></div>
			<div class="cl_card_s">базада барлығы <?=number_format((int)$base['total'], 0, '', ' ')?></div>
		</div>
		<div class="cl_card">
			<div class="cl_card_h">Жаңа клиенттер</div>
			<div class="cl_card_v cl_c_green"><?=number_format((int)$st['nw'], 0, '', ' ')?></div>
			<div class="cl_card_s">алғаш рет тапсырыс берді</div>
		</div>
		<div class="cl_card">
			<div class="cl_card_h">Қайта келгендер</div>
			<div class="cl_card_v cl_c_blue"><?=number_format($back, 0, '', ' ')?></div>
			<div class="cl_card_s"><?=($st['act'] ? round($back * 100 / $st['act']) : 0)?>% белсенділердің ішінде</div>
		</div>
		<div class="cl_card">
			<div class="cl_card_h">Орташа чек</div>
			<div class="cl_card_v"><?=clients::sum($avg)?></div>
			<div class="cl_card_s"><?=number_format((int)$st['cnt'], 0, '', ' ')?> тапсырыс, <?=clients::sum($st['s'])?></div>
		</div>
		<div class="cl_card">
			<div class="cl_card_h">Телефонмен тапсырыс</div>
			<div class="cl_card_v"><?=$share?>%</div>
			<div class="cl_card_s">барлық <?=number_format($all_cnt, 0, '', ' ')?> тапсырыстың ішінде</div>
		</div>
		<a class="cl_card cl_card_link" href="<?=cl_url(['seg' => 'sleep', 'page' => null, 'n' => null])?>">
			<div class="cl_card_h">Ұйықтап қалған</div>
			<div class="cl_card_v cl_c_red"><?=number_format((int)$base['sleep'], 0, '', ' ')?></div>
			<div class="cl_card_s">30 күннен көп келмеген</div>
		</a>
	</div>

	<!-- 12 ай -->
	<div class="cl_box">
		<div class="cl_box_h">
			<div>Соңғы 12 ай</div>
			<div class="cl_legend"><span class="cl_lg cl_lg_new"></span>Жаңа <span class="cl_lg cl_lg_back"></span>Қайта келген</div>
		</div>
		<div class="cl_chart">
			<? foreach ($months as $ym => $m): ?>
				<? $nw = (int)$m['nw']; $bk = (int)$m['act'] - $nw; ?>
				<div class="cl_col" title="<?=clients::month($ym).' '.substr($ym, 0, 4)?>: жаңа <?=$nw?>, қайта келген <?=$bk?>, <?=clients::sum($m['s'])?>">
					<div class="cl_col_v"><?=((int)$m['act'] ?: '')?></div>
					<div class="cl_col_bar">
						<div class="cl_col_back" style="height: <?=round($bk * 100 / $m_max, 1)?>%"></div>
						<div class="cl_col_new" style="height: <?=round($nw * 100 / $m_max, 1)?>%"></div>
					</div>
					<div class="cl_col_m"><?=clients::month($ym)?></div>
				</div>
			<? endforeach ?>
		</div>
	</div>

	<!-- Сүзгі -->
	<div class="cl_bar">
		<div class="cl_tabs">
			<? foreach ($seg_names as $k => $v): ?>
				<a class="cl_tab <?=((string)$seg === (string)$k ? 'cl_tab_act' : '')?>" href="<?=cl_url(['seg' => $k, 'page' => null, 'n' => null])?>"><?=$v?></a>
			<? endforeach ?>
		</div>
		<form class="cl_range" method="get" action="/clients/" data-ajx=".cl_page">
			<? foreach (['p', 'd', 'seg', 'sort', 'branch'] as $k): if (@$_GET[$k]): ?><input type="hidden" name="<?=$k?>" value="<?=htmlspecialchars($_GET[$k])?>"><? endif; endforeach ?>
			<input type="text" name="q" value="<?=htmlspecialchars($q)?>" class="cl_inp cl_search" placeholder="Телефон, аты немесе мекенжай">
			<select class="cl_inp" onchange="ajxGo(this.value, '.cl_page')" data-icon="fa-sort-amount-down" title="Сұрыптау">
				<? foreach (['sum' => 'Сома бойынша', 'cnt' => 'Тапсырыс саны', 'last' => 'Соңғы келгені', 'new' => 'Жаңалары'] as $k => $v): ?>
					<option value="<?=cl_url(['sort' => $k, 'page' => null, 'n' => null])?>" <?=($sort == $k ? 'selected' : '')?>><?=$v?></option>
				<? endforeach ?>
			</select>
		</form>
	</div>

	<!-- Тізім -->
	<div class="cl_box cl_table">
		<div class="cl_tr cl_th">
			<div class="cl_td cl_td_n">#</div>
			<div class="cl_td cl_td_name">Клиент</div>
			<? if ($in_period): ?>
				<div class="cl_td">Кезеңде</div>
			<? endif ?>
			<div class="cl_td">Тапсырыс</div>
			<div class="cl_td">Жалпы сома</div>
			<div class="cl_td">Орташа чек</div>
			<div class="cl_td">Соңғы тапсырыс</div>
			<div class="cl_td cl_td_seg">Сегмент</div>
		</div>
		<? if ($cl_part >= 0) ob_end_clean(); ?>
		<? $n = $off; ?>
		<? while ($c = mysqli_fetch_assoc($list)): $n++; ?>
			<? $sg = clients::segment($c); ?>
			<a class="cl_tr" href="/clients/item.php?id=<?=$c['id']?>">
				<div class="cl_td cl_td_n"><?=$n?></div>
				<div class="cl_td cl_td_name">
					<div class="cl_name"><?=($c['name'] ? htmlspecialchars($c['name']) : clients::phone_view($c['phone']))?></div>
					<div class="cl_small"><?=($c['name'] ? clients::phone_view($c['phone']) : '')?><?=($c['address'] ? ($c['name'] ? ' · ' : '').htmlspecialchars(mb_strimwidth($c['address'], 0, 40, '…')) : '')?></div>
				</div>
				<? if ($in_period): ?>
					<div class="cl_td" data-h="Кезеңде"><b><?=$c['pc']?></b> · <?=clients::sum($c['psum'])?></div>
				<? endif ?>
				<div class="cl_td" data-h="Тапсырыс"><?=$c['orders_cnt']?></div>
				<div class="cl_td" data-h="Жалпы сома"><b><?=clients::sum($c['total_sum'])?></b></div>
				<div class="cl_td" data-h="Орташа чек"><?=clients::sum($c['orders_cnt'] ? $c['total_sum'] / $c['orders_cnt'] : 0)?></div>
				<div class="cl_td" data-h="Соңғы"><?=clients::dt($c['last_dt'], false)?><div class="cl_small"><?=clients::ago($c['last_dt'])?></div></div>
				<div class="cl_td cl_td_seg"><span class="cl_seg cl_seg_<?=$sg[0]?>"><?=$sg[1]?></span></div>
			</a>
		<? endwhile ?>
		<? if ($cl_part >= 0) exit(); ?>
		<? if ($off + $lim < $found): ?><div class="cl_lazy" data-next="<?=$off + $lim?>" data-step="<?=$cl_step?>"><i class="fal fa-spinner-third fa-spin"></i></div><? endif ?>
		<? if (!$found): ?>
			<div class="cl_empty">Клиент табылмады</div>
		<? endif ?>
	</div>

	<? if ($found): ?><div class="cl_pages"><span class="cl_small">барлығы <?=$found?></span></div><? endif ?>

</div>

<? include "../block/footer.php"; ?>
