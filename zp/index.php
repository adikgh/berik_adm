<? include "../config/core.php";
	include "../clients/lib.php";
	include "../opiu/lib.php";
	include "lib.php";

	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }

	// Қызметкерлер ЗП (2026-12-20). Бет 3 бөлік: 1) Жалақы жазу — күн таңдалады, «ЗП беріледі» белгісі бар жұмысшылар
	// ставкасымен дайын тұрады, бір «Сақтау» (қайта сақтаса — ауыстырады); 2) Жинақ — әр адам: айда есептелді, берілді, қалдық;
	// 3) Курьерлер (факт). Жұмысшылар тізімі — workers.php.
	// Дерек ОПиУ-мен ортақ: company_pnl (plan = 0), row_key = rnp_staff_keys() — ОПиУ «Қызметкерлердің жалақысы» жолдары.
	// Курьер жалақысы жазылмайды — фактімен (courier_day_report, сақталмаған күні тапсырыстардан), ОПиУ-дағыдай.
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	mysqli_report(MYSQLI_REPORT_OFF);
	if ($cmp) { rnp_table(); zpay::table(); zpay::tpl_table(); zpay::payout_table(); }

	$roles = ['st_kitchen' => 'Повар', 'st_oper' => 'Оператор', 'st_admin' => 'Админ', 'st_agency' => 'Маркетолог'];
	$roles_old = ['st_hall' => 'Зал (ескі)', 'st_other' => 'Басқада (ескі)'];
	$all_roles = $roles + $roles_old;
	$keys_sql = "'".implode("', '", array_keys($all_roles))."'";
	// Жұмысшы лауазымдары (Директор … Поставщик) → ОПиУ жолы; жалақы бетінде тек ОПиУ жолы барлары жазылады
	$wpos = zpay::w_pos();
	$pos_pay = []; foreach ($wpos as $pk => $pv) if (isset($roles[$pv[1]])) $pos_pay[$pk] = $pv[0];
	$today_bd = date('Y-m-d', time() - 6 * 3600); // жұмыс күні 06:00-ден
	$has_b = $cmp && rnp_col_ok('company_pnl', 'branch_id');
	$branches = $cmp ? rnp_branches($cmp) : [];
	if (count($branches) < 2 || !$has_b) $branches = [];

	// Ай: ?m=YYYY-MM, болашақ ай жоқ
	$month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', (string)@$_GET['m']) ? $_GET['m'] : substr($today_bd, 0, 7);
	if ($month > substr($today_bd, 0, 7)) $month = substr($today_bd, 0, 7);
	$m_start = "$month-01";
	$m_end = date('Y-m-d', strtotime("$m_start +1 month"));
	$m_names = ['', 'Қаңтар', 'Ақпан', 'Наурыз', 'Сәуір', 'Мамыр', 'Маусым', 'Шілде', 'Тамыз', 'Қыркүйек', 'Қазан', 'Қараша', 'Желтоқсан'];
	$title = $m_names[(int)substr($month, 5)].' '.substr($month, 0, 4);
	$prev_m = date('Y-m', strtotime("$m_start -1 month"));
	$next_m = $month < substr($today_bd, 0, 7) ? substr($m_end, 0, 7) : '';
	$q_m = $month == substr($today_bd, 0, 7) ? '' : '?m='.$month;

	// Жалақы жазу парағы: ?day=YYYY-MM-DD&fmt=d|w|m
	$fmt = isset(zpay::$fmts[(string)@$_GET['fmt']]) ? (string)$_GET['fmt'] : 'd';
	$day = (preg_match('/^20\d{2}-\d{2}-\d{2}$/', (string)@$_GET['day']) && strtotime($_GET['day']) && $_GET['day'] <= $today_bd) ? $_GET['day'] : $today_bd;
	[$s_from, $s_to] = zpay::range($fmt, $day);
	$q_sheet = 'day='.$day.'&fmt='.$fmt;

	// ---------- Сақтау ----------
	$msg = ''; $bulk = null;
	if ($cmp && $_SERVER['REQUEST_METHOD'] == 'POST') {
		if (!hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) $msg = 'Бетті жаңартып, қайта көріңіз';
		else {
			$now = date('Y-m-d H:i:s'); $uid = (int)$user_id;
			$num = function ($v) { return (int)round((float)str_replace([' ', ','], ['', '.'], (string)$v)); };
			$back = '/zp/?'.$q_sheet.($q_m ? '&m='.$month : '').'&saved=';
			$b = (int)@$_POST['branch_id']; if (!isset($branches[$b]) || !$has_b) $b = 0;
			if (isset($_POST['sheet'])) {
				// 1) Жалақы жазу: әр адам сол кезеңге (күн/апта/ай) — бар болса ауыстырылады, 0 болса өшеді
				$n_ok = 0;
				foreach ((array)@$_POST['rows'] as $r) {
					$nm = zpay::clean_name(@$r['n']); $ps = (string)@$r['p'];
					if ($nm === '' || !isset($pos_pay[$ps])) continue;
					zpay::put($cmp, $has_b, $b, $nm, $ps, $fmt, $s_from, $s_to, $num(@$r['a']), $uid);
					if ($num(@$r['a']) > 0) $n_ok++;
				}
				header('location: '.$back.'sheet'.$n_ok); exit;
			} elseif (isset($_POST['parse'])) {
				// WhatsApp тізімін қою: алдын ала тексеру
				$bulk = ['txt' => (string)@$_POST['txt'], 'rows' => zpay::parse((string)@$_POST['txt'])];
				if (!$bulk['rows']) $msg = 'Тізімнен «Аты сома» жолын таба алмадым. Мысалы: Қасым 16000';
			} elseif (isset($_POST['bulk'])) {
				$n_ok = 0; $reg = [];
				foreach ((array)@$_POST['rows'] as $r) {
					$nm = zpay::clean_name(@$r['n']); $ps = (string)@$r['k']; $a = $num(@$r['a']);
					if ($nm === '' || !isset($wpos[$ps])) continue;
					$reg[] = [$nm, $ps, $a, $fmt];
					if (isset($pos_pay[$ps]) && $a > 0) { zpay::put($cmp, $has_b, $b, $nm, $ps, $fmt, $s_from, $s_to, $a, $uid); $n_ok++; }
				}
				if (!empty($_POST['tpl_save'])) zpay::tpl_upsert($cmp, $reg);
				header('location: '.$back.'sheet'.$n_ok.(!empty($_POST['tpl_save']) ? 't' : '')); exit;
			} elseif (isset($_POST['payout'])) {
				// 2) Жинақ: жалақы берілді
				$nm = zpay::clean_name(@$_POST['name']); $a = $num(@$_POST['amount']);
				$pd = (string)@$_POST['pday']; if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $pd) || $pd > $today_bd) $pd = $today_bd;
				if ($nm === '' || $a <= 0) $msg = 'Берілген соманы жазыңыз';
				else {
					db::query("insert into company_staff_payout (company_id, name, day, amount, upd_by, ins_dt) values ('$cmp', '".mysqli_real_escape_string(db::$connect, $nm)."', '$pd', '$a', '$uid', '$now')");
					header('location: '.$back.'paid'); exit;
				}
			} elseif (isset($_POST['payout_del'])) {
				db::query("delete from company_staff_payout where id = '".(int)$_POST['payout_del']."' and company_id = '$cmp'");
				header('location: '.$back.'del'); exit;
			} elseif (isset($_POST['del'])) {
				$own = mysqli_fetch_assoc(db::query("select * from company_staff_pay where id = '".(int)$_POST['del']."' and company_id = '$cmp'"));
				if ($own) {
					zpay::apply($cmp, $has_b, $own['branch_id'], $own['row_key'], $own['d_from'], $own['d_to'], $own['amount'], -1, $uid);
					db::query("delete from company_staff_pay where id = '".(int)$own['id']."'");
				}
				header('location: '.$back.'del'); exit;
			}
		}
	}
	$saved = (string)@$_GET['saved'];
	if (strpos($saved, 'sheet') === 0) $msg = (int)substr($saved, 5).' адамның жалақысы сақталды, ОПиУ-ға түсті.'.(substr($saved, -1) == 't' ? ' Жұмысшылар тізімі жаңарды.' : '');
	elseif ($saved == 'paid') $msg = 'Берілгені жазылды';
	elseif ($saved == 'del') $msg = 'Өшірілді';

	// ---------- 1) Жалақы жазу парағы ----------
	$workers = $cmp ? zpay::tpl_get($cmp) : [];
	$sheet = []; $sheet_saved = 0;
	$ex = [];
	if ($cmp) {
		$q = db::query("select * from company_staff_pay where company_id = '$cmp' and fmt = '$fmt' and d_from = '$s_from' and name is not null");
		while ($q && $r = mysqli_fetch_assoc($q)) $ex[mb_strtolower($r['name'])] = $r;
	}
	foreach ($workers as $w) {
		if (!isset($pos_pay[$w['pos']]) || (isset($w['zp']) && !(int)$w['zp']) || (@$w['fmt'] ?: 'd') != $fmt) continue;
		$e = $ex[mb_strtolower($w['name'])] ?? null;
		$sheet[] = ['n' => $w['name'], 'p' => $w['pos'], 'a' => $e ? (int)$e['amount'] : (int)$w['amount'], 'ok' => (bool)$e];
		if ($e) { $sheet_saved++; unset($ex[mb_strtolower($w['name'])]); }
	}
	// тізімде жоқ, бірақ осы кезеңге жазылғандар (мысалы, архивке кеткен) — соңында
	foreach ($ex as $e) if (isset($pos_pay[$e['pos']])) { $sheet[] = ['n' => $e['name'], 'p' => $e['pos'], 'a' => (int)$e['amount'], 'ok' => true]; $sheet_saved++; }
	$people = $cmp ? zpay::people($cmp) : [];

	// ---------- 2) Айдың жинағы ----------
	$staff_sum = 0; $by_role = []; foreach ($all_roles as $k => $n) $by_role[$k] = 0;
	$list = []; $payouts = [];
	if ($cmp) {
		$q = db::query("select row_key, SUM(amount) a from company_pnl
			where company_id = '$cmp' and `plan` = 0 and row_key in ($keys_sql) and `day` >= '$m_start' and `day` < '$m_end' group by row_key");
		while ($q && $r = mysqli_fetch_assoc($q)) { $by_role[$r['row_key']] += (int)$r['a']; $staff_sum += (int)$r['a']; }
		$q = db::query("select p.*, u.name as u_name from company_staff_pay p left join user u on u.id = p.upd_by
			where p.company_id = '$cmp' and p.d_from < '$m_end' and p.d_to >= '$m_start' order by p.d_to desc, p.id desc");
		while ($q && $r = mysqli_fetch_assoc($q)) $list[] = $r;
		$q = db::query("select * from company_staff_payout where company_id = '$cmp' and day >= '$m_start' and day < '$m_end' order by day desc, id desc");
		while ($q && $r = mysqli_fetch_assoc($q)) $payouts[] = $r;
	}
	$bal = $cmp ? zpay::balances($cmp, $m_start, $m_end, $today_bd) : [];
	// Жинақ жолдары: «ЗП беріледі» жұмысшылар + осы айда жазбасы не қалдығы барлар
	$sum_rows = [];
	foreach ($workers as $w) if (isset($pos_pay[$w['pos']]) && (!isset($w['zp']) || (int)$w['zp'])) $sum_rows[mb_strtolower($w['name'])] = ['n' => $w['name'], 'p' => $w['pos']];
	foreach ($list as $r) if ((string)@$r['name'] !== '' && !isset($sum_rows[mb_strtolower($r['name'])])) $sum_rows[mb_strtolower($r['name'])] = ['n' => $r['name'], 'p' => (string)@$r['pos']];
	foreach ($bal as $k => $v) if ($v['bal'] != 0 && !isset($sum_rows[$k])) $sum_rows[$k] = ['n' => $k, 'p' => ''];
	$tot = ['acc' => 0, 'paid' => 0, 'bal' => 0];
	foreach ($sum_rows as $k => $x) { $b0 = $bal[$k] ?? ['acc' => 0, 'paid' => 0, 'bal' => 0]; $sum_rows[$k] += $b0; foreach ($tot as $t => $v) $tot[$t] += $b0[$t]; }

	// ---------- Курьер (факт): ОПиУ-дағы есеппен бірдей ----------
	$couriers = []; $cour_sum = 0;
	if ($cmp) {
		$saved_d = [];
		if (mysqli_num_rows(sch::q("SHOW TABLES LIKE 'courier_day_report'"))) {
			$q = db::query("select `day`, courier_id, salary from courier_day_report where company_id = '$cmp' and `day` >= '$m_start' and `day` < '$m_end'");
			while ($q && $r = mysqli_fetch_assoc($q)) {
				$u = (int)$r['courier_id']; $saved_d[$r['day'].'|'.$u] = 1;
				if (!isset($couriers[$u])) $couriers[$u] = ['n' => 0, 'sum' => 0, 'days' => []];
				$couriers[$u]['sum'] += (int)$r['salary']; $couriers[$u]['days'][$r['day']] = 1;
			}
		}
		$dprice = (int)@mysqli_fetch_assoc(db::query("select delivery_price from company where id = '$cmp'"))['delivery_price'];
		$bd = "DATE(DATE_SUB(ins_dt, INTERVAL 6 HOUR))";
		$p_to = min(date('Y-m-d H:i:s'), "$m_end 06:00:00");
		$q = db::query("select $bd as dd, `сourier_id` as u, COUNT(*) as n, SUM(pay_delivery) as pd from retail_orders
			where company_id = '$cmp' and number is not null and `сourier_id` > 0 and order_status in (1, 8, 2, 11, 3, 4)
				and ins_dt >= '$m_start 06:00:00' and ins_dt < '$p_to' group by dd, u");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$u = (int)$r['u'];
			if (!isset($couriers[$u])) $couriers[$u] = ['n' => 0, 'sum' => 0, 'days' => []];
			$couriers[$u]['n'] += (int)$r['n']; $couriers[$u]['days'][$r['dd']] = 1;
			if (!isset($saved_d[$r['dd'].'|'.$u])) $couriers[$u]['sum'] += (int)$r['pd'] + (int)$r['n'] * $dprice;
		}
		if ($couriers) {
			$q = db::query("select id, name from user where id in (".implode(',', array_keys($couriers)).")");
			while ($q && $r = mysqli_fetch_assoc($q)) $couriers[(int)$r['id']]['name'] = $r['name'];
		}
		foreach ($couriers as $u => $c) $cour_sum += $c['sum'];
		uasort($couriers, function ($a, $b) { return $b['sum'] - $a['sum']; });
	}


	$dview = function ($d) { return date('d.m', strtotime($d)); };
	$fmt_t = ['d' => 'Күні', 'w' => 'Аптасы', 'm' => 'Айы'];

	// site setting
	$menu_name = 'zp';
	$page_name = 'Қызметкерлер ЗП';
	$css = ['stats', 'opiu', 'clients', 'loyalty', 'promo', 'zp'];
	$js = [];
?>
<? include "../block/header.php"; ?>

<div class="bl_c cl_page pm_page zp_page">

	<? if (!$cmp): ?>
		<div class="cl_box"><div class="cl_empty">Алдымен жоғарыдан компанияны таңдаңыз</div></div>
	<? else: ?>

	<div class="rnp_seg zp_tabs"><a class="rnp_seg_i rnp_seg_act" href="/zp/">Жалақы</a><a class="rnp_seg_i" href="/zp/workers.php">Жұмысшылар · <?=count($workers)?></a></div>

	<? if ($msg): ?><div class="lc_msg pm_msg"><?=htmlspecialchars($msg)?></div><? endif ?>

	<!-- 1) Жалақы жазу -->
	<div class="cl_box zp_sheet">
		<div class="cl_box_h"><div><span class="zp_step">1</span> Жалақы жазу</div></div>
		<form class="zp_sh_top" method="get" action="/zp/" data-ajx=".zp_page">
			<div class="zp_seg"><? foreach (zpay::$fmts as $f => $fn): ?><label><input type="radio" name="fmt" value="<?=$f?>"<?=($f == $fmt ? ' checked' : '')?> onchange="this.form.requestSubmit()"><i><?=$fn?></i></label><? endforeach ?></div>
			<label class="zp_sh_d"><span><?=$fmt_t[$fmt]?></span><input type="date" name="day" class="cl_inp" value="<?=$day?>" max="<?=$today_bd?>" onchange="this.form.requestSubmit()"></label>
			<b class="zp_sh_p"><?=zpay::period(['fmt' => $fmt, 'd_from' => $s_from, 'd_to' => $s_to])?><?=($fmt == 'd' && $day == $today_bd ? ' · бүгін' : '')?></b>
			<? if ($q_m): ?><input type="hidden" name="m" value="<?=$month?>"><? endif ?>
		</form>

		<? if (!$bulk): ?>
			<? if ($sheet): $t0 = 0; ?>
			<form method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
				<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
				<? if ($branches): ?><label class="zp_sh_br"><span>Точка</span><select name="branch_id" class="cl_inp"><option value="0">Ортақ (бүкіл компания)</option><? foreach ($branches as $bid => $bn): ?><option value="<?=$bid?>"><?=htmlspecialchars($bn)?></option><? endforeach ?></select></label><? endif ?>
				<table class="zp_tb zp_sh_tb">
					<? foreach ($sheet as $i => $r): $t0 += $r['a']; ?>
						<tr class="<?=($r['ok'] ? 'zp_ok' : '')?>">
							<td><b><?=htmlspecialchars($r['n'])?></b><span class="zp_sub"><?=zpay::pos_name($r['p'])?></span>
								<input type="hidden" name="rows[<?=$i?>][n]" value="<?=htmlspecialchars($r['n'])?>"><input type="hidden" name="rows[<?=$i?>][p]" value="<?=$r['p']?>"></td>
							<td class="zp_st"><?=($r['ok'] ? '<i class="fal fa-check"></i> сақталған' : '')?></td>
							<td class="zp_num"><div class="lc_inp_w zp_a"><input type="number" name="rows[<?=$i?>][a]" class="cl_inp zp_sum_i" min="0" step="1" value="<?=$r['a'] ?: ''?>" placeholder="0"><span>₸</span></div></td>
						</tr>
					<? endforeach ?>
					<tr class="zp_tot"><td>Барлығы</td><td></td><td class="zp_num zp_sum_t"><?=clients::sum($t0)?></td></tr>
				</table>
				<div class="zp_bulk_f">
					<span class="cl_small"><?=($sheet_saved ? 'Бұл '.mb_strtolower($fmt_t[$fmt]).' бұрын сақталған: қайта сақтасаңыз, сомалар ауысады (екі есе болмайды).' : 'Сомалар ставкадан алынды. Бүгін өзгерсе (мысалы +500), түзетіңіз. 0 қалса — жазылмайды.')?></span>
					<button type="submit" name="sheet" value="1" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> Сақтау</button>
				</div>
			</form>
			<? else: ?>
				<div class="cl_empty zp_empty"><?=($workers ? '«'.zpay::$fmts[$fmt].'» төлемді, «ЗП беріледі» белгісі бар жұмысшы жоқ.' : 'Әзірге жұмысшылар тіркелмеген.')?> <a href="/zp/workers.php">Жұмысшыларды тіркеу</a> не төмендегі «WhatsApp тізімін қою» арқылы бірден тіркеңіз.</div>
			<? endif ?>

			<details class="zp_paste"<?=(!$sheet ? ' open' : '')?>>
				<summary><i class="fal fa-paste"></i> WhatsApp тізімін қою</summary>
				<form method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
					<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
					<textarea name="txt" class="cl_inp zp_txt" rows="6" placeholder="Әр жолға бір адам, мысалы:&#10;Қасым 16000&#10;Нұрәділ 2790 + 500 = 3290&#10;Маркетинг = 9900" required></textarea>
					<div class="zp_bulk_f"><span class="cl_small">«Барлығы» жолы есепке алынбайды. Келесі қадамда әр адамның лауазымын таңдайсыз.</span><button type="submit" name="parse" value="1" class="cl_btn cl_btn_light"><i class="fal fa-search"></i> Тексеру</button></div>
				</form>
			</details>
		<? else: $t0 = 0; ?>
			<form method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
				<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
				<? if ($branches): ?><label class="zp_sh_br"><span>Точка</span><select name="branch_id" class="cl_inp"><option value="0">Ортақ (бүкіл компания)</option><? foreach ($branches as $bid => $bn): ?><option value="<?=$bid?>"><?=htmlspecialchars($bn)?></option><? endforeach ?></select></label><? endif ?>
				<table class="zp_tb zp_pv">
					<tr class="zp_th"><td>Аты</td><td>Лауазымы</td><td class="zp_num">Сома</td></tr>
					<? foreach ($bulk['rows'] as $i => $br): $nm = $br[0]; $a = $br[1]; $t0 += $a; $pk = $people[$nm] ?? zpay::guess_role($nm); ?>
						<tr>
							<td><input type="text" name="rows[<?=$i?>][n]" class="cl_inp" maxlength="80" value="<?=htmlspecialchars($nm)?>"></td>
							<td><select name="rows[<?=$i?>][k]" class="cl_inp zp_pk<?=($pk ? '' : ' zp_pk_no')?>">
								<option value="">— таңдаңыз —</option>
								<? foreach ($wpos as $k => $pv): ?><option value="<?=$k?>"<?=($pk == $k ? ' selected' : '')?>><?=$pv[0]?><?=(isset($pos_pay[$k]) ? '' : ' — жалақыға жазылмайды')?></option><? endforeach ?>
							</select></td>
							<td class="zp_num"><div class="lc_inp_w zp_a"><input type="number" name="rows[<?=$i?>][a]" class="cl_inp zp_sum_i" min="0" step="1" value="<?=(int)$a?>"><span>₸</span></div></td>
						</tr>
					<? endforeach ?>
					<tr class="zp_tot"><td>Барлығы</td><td><?=count($bulk['rows'])?> адам</td><td class="zp_num zp_sum_t"><?=clients::sum($t0)?></td></tr>
				</table>
				<div class="zp_bulk_f">
					<label class="zp_tplchk"><input type="checkbox" name="tpl_save" value="1" checked> Жұмысшылар тізіміне тіркеу (лауазымы мен ставкасы есте қалады)</label>
					<a class="cl_btn cl_btn_light" href="/zp/?<?=$q_sheet?>" data-ajx=".zp_page">Болдырмау</a>
					<button type="submit" name="bulk" value="1" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> Сақтау</button>
				</div>
			</form>
		<? endif ?>
	</div>

	<!-- 2) Жинақ -->
	<div class="cl_box zp_sumbox">
		<div class="cl_box_h zp_sum_h">
			<div><span class="zp_step">2</span> Жинақ</div>
			<div class="zp_nav" data-ajx-nav=".zp_page">
				<a class="st_nav_b" href="?m=<?=$prev_m?>&<?=$q_sheet?>" aria-label="Алдыңғы ай"><i class="far fa-chevron-left"></i></a>
				<div class="zp_nav_t"><?=$title?></div>
				<? if ($next_m): ?><a class="st_nav_b" href="?m=<?=$next_m?>&<?=$q_sheet?>" aria-label="Келесі ай"><i class="far fa-chevron-right"></i></a><? else: ?><span class="st_nav_b zp_nav_off"><i class="far fa-chevron-right"></i></span><? endif ?>
			</div>
		</div>
		<? if (!$sum_rows): ?><div class="cl_empty">Бұл айда жалақы жазылмаған</div><? else: ?>
		<table class="zp_tb zp_sum_tb">
			<tr class="zp_th"><td>Аты</td><td class="zp_num">Есептелді</td><td class="zp_num">Берілді</td><td class="zp_num">Қалдық</td><td></td></tr>
			<? foreach ($sum_rows as $k => $x): ?>
				<tr>
					<td><b><?=htmlspecialchars($x['n'])?></b><span class="zp_sub"><?=zpay::pos_name($x['p'])?></span></td>
					<td class="zp_num"><?=clients::sum($x['acc'])?></td>
					<td class="zp_num"><?=clients::sum($x['paid'])?></td>
					<td class="zp_num <?=($x['bal'] > 0 ? 'zp_owe' : ($x['bal'] < 0 ? 'zp_over' : ''))?>"><?=clients::sum($x['bal'])?></td>
					<td class="zp_num">
						<form class="zp_pay" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
							<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>"><input type="hidden" name="name" value="<?=htmlspecialchars($x['n'])?>">
							<input type="number" name="amount" class="cl_inp" min="1" step="1" value="<?=($x['bal'] > 0 ? (int)$x['bal'] : '')?>" placeholder="Сома">
							<button type="submit" name="payout" value="1" class="cl_btn cl_btn_light" title="Берілді деп жазу"><i class="fal fa-hand-holding-usd"></i><span class="zp_bt"> Берілді</span></button>
						</form>
					</td>
				</tr>
			<? endforeach ?>
			<tr class="zp_tot"><td>Барлығы</td><td class="zp_num"><?=clients::sum($tot['acc'])?></td><td class="zp_num"><?=clients::sum($tot['paid'])?></td><td class="zp_num"><?=clients::sum($tot['bal'])?></td><td></td></tr>
		</table>
		<div class="cl_small zp_note">Есептелді мен Берілді — осы айда. Қалдық — бүгінге дейінгі барлық есептелгеннен барлық берілгенді алғанда: қанша қарызбыз. «Берілді» басқанда бүгінгі күнмен жазылады.</div>
		<? endif ?>
	</div>

	<!-- 3) Курьер (факт) -->
	<div class="cl_box">
		<div class="cl_box_h"><div><span class="zp_step">3</span> Курьерлер (факт) · <?=$title?></div></div>
		<? if (!$couriers): ?><div class="cl_empty">Бұл айда жеткізу жоқ</div><? else: ?>
		<table class="zp_tb">
			<tr class="zp_th"><td>Курьер</td><td class="zp_num">Күн</td><td class="zp_num">Тапсырыс</td><td class="zp_num">Жалақы</td></tr>
			<? foreach ($couriers as $u => $c): ?>
				<tr><td><?=htmlspecialchars(@$c['name'] ?: '#'.$u)?></td><td class="zp_num"><?=count($c['days'])?></td><td class="zp_num"><?=$c['n']?></td><td class="zp_num"><?=clients::sum($c['sum'])?></td></tr>
			<? endforeach ?>
			<tr class="zp_tot"><td>Барлығы</td><td></td><td></td><td class="zp_num"><?=clients::sum($cour_sum)?></td></tr>
		</table>
		<div class="cl_small zp_note">Курьер жалақысы мұнда жазылмайды: сақталған күндік есептен, болмаса тапсырыстардан өзі есептеледі. <a href="/kassa/couriers.php?m=<?=$month?>">Курьер есептері</a></div>
		<? endif ?>
	</div>

	<!-- Толығырақ: ОПиУ жолдары, барлық жазбалар, берілгендер -->
	<details class="cl_box zp_tplbox">
		<summary class="cl_box_h"><div><i class="fal fa-list"></i> Толығырақ · <?=$title?>: ОПиУ-ға түскені <?=clients::sum($staff_sum)?> + курьер <?=clients::sum($cour_sum)?></div></summary>
		<table class="zp_tb">
			<? foreach ($all_roles as $k => $n): if (isset($roles_old[$k]) && !$by_role[$k]) continue; ?>
				<tr><td>ОПиУ ▸ <?=$n?></td><td class="zp_num"><?=clients::sum($by_role[$k])?></td></tr>
			<? endforeach ?>
		</table>
		<div class="zp_list">
			<div class="zp_sec">Жазбалар</div>
			<? if (!$list): ?><div class="cl_empty">Жазба жоқ</div><? endif ?>
			<? foreach ($list as $r): ?>
				<form class="zp_item zp_item_s" method="post" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
					<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
					<div class="zp_d"><?=zpay::period($r)?><span class="zp_ft zp_ft_<?=$r['fmt']?>"><?=zpay::$fmts[$r['fmt']] ?? ''?></span></div>
					<div class="zp_r"><?=htmlspecialchars(@$r['name'] ?: ($all_roles[$r['row_key']] ?? ''))?><span><?=zpay::pos_name((string)@$r['pos']) ?: ($all_roles[$r['row_key']] ?? '')?></span></div>
					<div class="zp_num"><b><?=clients::sum($r['amount'])?></b></div>
					<button type="submit" name="del" value="<?=(int)$r['id']?>" class="pm_lnk pm_del" data-ask-danger data-ask="<?=zpay::period($r)?> · <?=htmlspecialchars(@$r['name'] ?: '')?> жазбасын өшіреміз бе?"><i class="fal fa-trash-alt"></i></button>
				</form>
			<? endforeach ?>
			<? if ($payouts): ?>
				<div class="zp_sec">Берілгендер</div>
				<? foreach ($payouts as $r): ?>
					<form class="zp_item zp_item_s" method="post" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
						<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
						<div class="zp_d"><?=$dview($r['day'])?></div>
						<div class="zp_r"><?=htmlspecialchars($r['name'])?></div>
						<div class="zp_num"><b><?=clients::sum($r['amount'])?></b></div>
						<button type="submit" name="payout_del" value="<?=(int)$r['id']?>" class="pm_lnk pm_del" data-ask-danger data-ask="<?=htmlspecialchars($r['name'])?> · <?=$dview($r['day'])?> берілгенін өшіреміз бе?"><i class="fal fa-trash-alt"></i></button>
					</form>
				<? endforeach ?>
			<? endif ?>
		</div>
	</details>

	<? endif ?>
</div>

<script>
	// Сомалар өзгергенде «Барлығы» қайта есептеледі; лауазым таңдалмаса — сары
	$(document).on('input', '.zp_sum_i', function () {
		var t = $(this).closest('table'), s = 0
		t.find('.zp_sum_i').each(function () { s += Number(this.value) || 0 })
		t.find('.zp_sum_t').text(s.toLocaleString('ru-RU').replace(/,/g, ' ') + ' ₸')
	})
	$(document).on('change', '.zp_pk', function () { $(this).toggleClass('zp_pk_no', !this.value) })
</script>

<? include "../block/footer.php"; ?>
