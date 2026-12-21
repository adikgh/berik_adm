<? include "../config/core.php";
	include "lib.php";
	require_once "../config/ads.php";

	//
	if (!$user_id) { header('location: /'); exit(); }
	if ($user_right['positions_id'] == 3) { header('location: /kassa/'); exit(); }

	$company = intval($company);
	rnp_table();


	// ---------- Кезең: күндік / апталық / айлық ----------
	$now_dt = date('Y-m-d H:i:s');
	$today_bd = date('Y-m-d', time() - 6 * 3600); // бүгінгі жұмыс күні (06:00-ден)
	extract(rnp_period($today_bd, $now_dt));


	// ---------- Точка: ?branch=id (2+ точка болса). Ортақ шығын үлесі — lib.php rnp_shares ----------
	$branches = rnp_branches($company);
	$fb = rnp_fbranch($branches);
	$br_o = $fb ? " and branch_id = '$fb'" : "";
	$shares = rnp_shares($company, $fb, $branches, $cols, $b_ord, $p_start, $p_to);

	// ---------- Жолдар ----------
	$types = rnp_types($company);
	$rows = rnp_rows($types);

	// $val[баған][key] — мәндер (күн, апта не ай бойынша), $plan[key] — айлық жоспар (тек күндік көріністе)
	$val = [];
	foreach ($cols as $d) $val[$d] = [];
	$plan = [];


	// ---------- Базадан: сатылым (Статистика бетімен бірдей ереже) ----------
	$ok_st = "order_status in (1, 8, 2, 11, 3, 9, 4)";
	$q = db::query("select $b_ord as d, order_type as t,
			SUM(IF($ok_st, 1, 0)) as cnt,
			SUM(IF($ok_st, total, 0)) + SUM(IF(order_status in (6, 10), kept_sum, 0)) as sm
		from retail_orders
		where company_id = '$company' and number is not null and ins_dt >= '$p_start' and ins_dt < '$p_to'$br_o
		group by d, t");
	while ($q && $r = mysqli_fetch_assoc($q)) {
		$d = $r['d']; $t = intval($r['t']);
		if (!isset($val[$d]) || !in_array($t, $types)) continue;
		$val[$d]['s_t'.$t] = intval($r['sm']);
		$val[$d]['c_t'.$t] = intval($r['cnt']);
	}

	// курьер жалақысы: сақталған күндік есеп болса — содан, әлі сақталмаған күн/курьер — тапсырыстардан (Кассадағыдай: жеткізу ақысы + компанияның жеткізу бағасы)
	$cdr = mysqli_num_rows(sch::q("SHOW TABLES LIKE 'courier_day_report'")) > 0;
	$saved = []; // 'күн|курьер' => жалақы
	if ($cdr) {
		$q = db::query("select $b_pnl as d, `day` as dd, courier_id as u, salary from courier_day_report where company_id = '$company' and `day` >= '$r_start' and `day` < '$r_end'");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$saved[$r['dd'].'|'.$r['u']] = intval($r['salary']);
			if (!$fb && isset($val[$r['d']])) $val[$r['d']]['courier'] = intval(@$val[$r['d']]['courier']) + intval($r['salary']);
		}
	}
	$dprice = intval(@mysqli_fetch_assoc(db::query("select delivery_price from company where id = '$company'"))['delivery_price']);
	// точкада: курьердің сақталған күндік жалақысы сол күнгі тапсырыстарының точкадағы үлесімен бөлінеді
	$q = db::query("select $b_ord as d, $bd as dd, `сourier_id` as u, COUNT(*) as n, SUM(pay_delivery) as pd, SUM(IF(branch_id = '$fb', 1, 0)) as nb, SUM(IF(branch_id = '$fb', pay_delivery, 0)) as pdb
		from retail_orders
		where company_id = '$company' and number is not null and `сourier_id` > 0 and order_status in (1, 8, 2, 11, 3, 4)
			and ins_dt >= '$p_start' and ins_dt < '$p_to'
		group by d, dd, u");
	while ($q && $r = mysqli_fetch_assoc($q)) {
		if (!isset($val[$r['d']])) continue;
		$sk = $r['dd'].'|'.$r['u'];
		if ($fb) $add = isset($saved[$sk]) ? (intval($r['n']) ? round($saved[$sk] * intval($r['nb']) / intval($r['n'])) : 0) : intval($r['pdb']) + intval($r['nb']) * $dprice;
		elseif (isset($saved[$sk])) continue;
		else $add = intval($r['pd']) + intval($r['n']) * $dprice;
		$val[$r['d']]['courier'] = intval(@$val[$r['d']]['courier']) + $add;
	}

	// ---------- Қолмен енгізілгендер ----------
	// Барлығы: ортақ + барлық точканыкі; точкада: өзінікі + ортақтың үлесі
	// «Себес продукт» — сатылған тағамдардың себесінен автомат (lib.php rnp_cost_auto)
	foreach (rnp_cost_auto($company, $fb, $b_ord, $p_start, $p_to) as $d => $v) if (isset($val[$d])) $val[$d]['cost'] = $v;
	foreach (rnp_pnl_vals($company, $fb, $shares, $b_pnl, $r_start, $r_end) as $d => $x) if (isset($val[$d])) foreach ($x as $k => $v) {
		if ($k == 'cost' && !$v) continue; // бұрын қолмен жазылған себес (0 емес) — сол күні соны көрсетеді
		$val[$d][$k] = $v;
	}
	if (false) { // айлық жоспар енгізу алынды: тек күндік толтыру
		$q = db::query("select row_key, amount from company_pnl where company_id = '$company' and `plan` = 1 and `day` = '$r_start'");
		while ($q && $r = mysqli_fetch_assoc($q)) $plan[$r['row_key']] = intval($r['amount']);
	}

	$rows = rnp_rows_trim($rows, $val); // ескі жалақы жолдары (Зал, Басқада) және API жарнама жолдары — тек жазбасы болса
	$ads_due = ads::due($company);

	// «Запис қосу» терезесі үшін бүгінгі қолмен жазылған мәндер
	$today_vals = [];
	$pb_w = rnp_col_ok('company_pnl', 'branch_id') ? " and branch_id = '$fb'" : "";
	$q = db::query("select row_key, amount from company_pnl where company_id = '$company' and `plan` = 0 and `day` = '$today_bd'$pb_w");
	while ($q && $r = mysqli_fetch_assoc($q)) $today_vals[$r['row_key']] = intval($r['amount']);
	$can_pop = $user_right['positions_id'] != 3 && $company;

	// Тек «Күн» көрінісінде толтырылады; Апта, Ай, Жыл — тек қарау мен анализ үшін
	$can_edit = $user_right['positions_id'] != 3 && $company && $mode != 'y' && $by != 'w' && !$fb; // точкада ұяшықта ортақ үлес те бар: тек «Запис қосу» арқылы // Күн/Апта/Ай: сұр ұяшыққа тікелей жазылады (Жылда — тек қарау)


	// site setting
	$menu_name = 'opiu';
	$page_name = 'ОПиУ';
	$css = ['stats', 'opiu'];
	$js = ['opiu', 'st_pick'];
?>
<? include "../block/header.php"; ?>

	<div class="bl_c st_page rnp_page" data-ajx-nav=".st_page">

		<div class="st_bar">
			<?=$mode_seg?>
			<?=rnp_branch_seg($branches, $fb, $q_period)?>
			<div class="st_nav">
				<? if ($mode != 'f'): ?><a class="st_nav_b" href="<?=$prev_link?>"><i class="far fa-chevron-left"></i></a><? endif ?>
				<div class="st_nav_t"<? if ($mode != 'f'): ?> data-pick="1" data-mode="<?=$mode?>" data-d="<?=$r_start?>" data-today="<?=$today_bd?>" data-q="<?=htmlspecialchars(($by == 'w' ? '&by=w' : '').$q_br)?>"<? endif ?>><?=$title?></div>
				<? if ($mode != 'f'): ?><a class="st_nav_b" href="<?=$next_link?>"><i class="far fa-chevron-right"></i></a><? endif ?>
			</div>
			<div class="rnp_info">
				<button type="button" class="rnp_info_b" aria-label="Түсіндірме" title="Түсіндірме">i</button>
				<div class="rnp_info_p">
				<div class="rnp_info_t">Кестені қалай оқу керек</div>
				<span><i class="rnp_lg rnp_lg_auto"></i>базадан өзі толады</span>
				<span><i class="rnp_lg rnp_lg_auto"></i>«· API» жолдары жарнама кабинетінен өзі түседі: <a href="/ads/">Жарнама кабинеттері</a></span>
				<? if ($fb): ?>
					<span><?=htmlspecialchars($branches[$fb])?>: өз шығыны + ортақ шығынның үлесі (<?=['orders' => 'тапсырыс санына қарай', 'sales' => 'сатылымға қарай', 'fixed' => 'бекітілген %'][$shares['mode']]?>). Себес — точка сатқан тағамның граммовкасы бойынша. «Запис қосу» тек осы точкаға жазады</span>
				<? elseif ($mode != 'y'): ?>
					<span><i class="rnp_lg rnp_lg_in"></i>сұр ұяшыққа сол күннің шығынын тікелей жазасыз</span>
				<? else: ?>
					<span>Жылда тек қарау. Жазу үшін Күн, Апта не Ай</span>
				<? endif ?>
				</div>
			</div>
			<div class="rnp_save" id="rnp_save"></div>
		</div>

		<div class="rnp_wrap">
			<table class="rnp_tb" id="rnp_tb"></table>
		</div>

	</div>

	<script>
		window.rnp = <?=json_encode([
			'month' => $ym,
			'days' => $cols,
			'heads' => $heads,
			'today' => $cur,
			'noplan' => true,
			'fact_label' => 'Барлығы',
			'single' => $single,
			'fill' => '',
			'pop' => $can_pop && $mode != 'f',
			'mode' => $mode,
			'today_bd' => $today_bd,
			'today_vals' => (object)$today_vals,
			'title' => $title,
			'rows' => $rows,
			'val' => $val,
			'plan' => (object)$plan,
			'edit' => $can_edit,
			'bq' => $fb ? '&b='.$fb : '',
		], JSON_UNESCAPED_UNICODE)?>;
	</script>
	<? if ($ads_due): include "../block/ads_sync.php"; endif ?>

<? include "../block/footer.php"; ?>
