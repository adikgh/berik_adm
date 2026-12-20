<? include "../config/core.php";
	include "../clients/lib.php";
	include "../opiu/lib.php";
	include "lib.php";

	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }

	// Қызметкерлер ЗП (2026-12-20): Повар, Оператор, Админ, Маркетолог жалақысы осы бетте жазылады.
	// Дерек ОПиУ-мен ортақ: company_pnl (plan = 0), row_key = rnp_staff_keys() — ОПиУ «Қызметкерлердің жалақысы» жолдары.
	// Курьер жалақысы жазылмайды — фактімен (courier_day_report, сақталмаған күні тапсырыстардан), ОПиУ-дағыдай.
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	mysqli_report(MYSQLI_REPORT_OFF);
	if ($cmp) { rnp_table(); zpay::table(); }

	$roles = ['st_kitchen' => 'Повар', 'st_oper' => 'Оператор', 'st_admin' => 'Админ', 'st_agency' => 'Маркетолог'];
	$roles_old = ['st_hall' => 'Зал (ескі)', 'st_other' => 'Басқада (ескі)'];
	$all_roles = $roles + $roles_old;
	$keys_sql = "'".implode("', '", array_keys($all_roles))."'";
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

	// ---------- Сақтау ----------
	$msg = '';
	if ($cmp && $_SERVER['REQUEST_METHOD'] == 'POST') {
		if (!hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) $msg = 'Бетті жаңартып, қайта көріңіз';
		else {
			$now = date('Y-m-d H:i:s'); $uid = (int)$user_id;
			$amt = (int)round((float)str_replace([' ', ','], ['', '.'], (string)@$_POST['amount']));
			$id = (int)@$_POST['id'];
			$own = $id ? mysqli_fetch_assoc(db::query("select * from company_staff_pay where id = '$id' and company_id = '$cmp'")) : null;
			$back = '/zp/'.($q_m ? $q_m.'&' : '?');
			if (isset($_POST['del']) && $own) {
				zpay::apply($cmp, $has_b, $own['branch_id'], $own['row_key'], $own['d_from'], $own['d_to'], $own['amount'], -1, $uid);
				db::query("delete from company_staff_pay where id = '$id'");
				header('location: '.$back.'saved=del'); exit;
			} elseif (isset($_POST['set']) && $own) {
				if ($amt <= 0) $msg = 'Соманы жазыңыз';
				else {
					zpay::apply($cmp, $has_b, $own['branch_id'], $own['row_key'], $own['d_from'], $own['d_to'], $own['amount'], -1, $uid);
					zpay::apply($cmp, $has_b, $own['branch_id'], $own['row_key'], $own['d_from'], $own['d_to'], $amt, 1, $uid);
					db::query("update company_staff_pay set amount = '$amt', upd_by = '$uid', upd_dt = '$now' where id = '$id'");
					header('location: '.$back.'saved=1'); exit;
				}
			} elseif (isset($_POST['add'])) {
				$d = (string)@$_POST['day']; $k = (string)@$_POST['k'];
				$fmt = isset(zpay::$fmts[(string)@$_POST['fmt']]) ? (string)$_POST['fmt'] : 'd';
				$b = (int)@$_POST['branch_id']; if (!isset($branches[$b])) $b = 0;
				if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) || !strtotime($d)) $msg = 'Күнді таңдаңыз';
				elseif ($d > $today_bd) $msg = 'Болашақ күнді таңдауға болмайды';
				elseif (!isset($roles[$k])) $msg = 'Қызметкерді таңдаңыз';
				elseif ($amt <= 0) $msg = 'Соманы жазыңыз';
				else {
					// Апталық — таңдалған күннің аптасы (Дс–Жс), Айлық — айы; сома сол күндерге бөлініп ОПиУ-ға түседі
					[$from, $to] = zpay::range($fmt, $d);
					db::query("insert into company_staff_pay (company_id, branch_id, row_key, fmt, d_from, d_to, amount, upd_by, upd_dt, ins_dt)
						values ('$cmp', '".($has_b ? $b : 0)."', '$k', '$fmt', '$from', '$to', '$amt', '$uid', '$now', '$now')");
					zpay::apply($cmp, $has_b, $has_b ? $b : 0, $k, $from, $to, $amt, 1, $uid);
					$dm = substr($from, 0, 7);
					header('location: /zp/'.($dm == substr($today_bd, 0, 7) ? '?' : '?m='.$dm.'&').'saved=new'); exit;
				}
			}
		}
	}
	$saved = (string)@$_GET['saved'];
	if ($saved == 'new') $msg = 'Жалақы жазылды. ОПиУ-да да көрінеді.';
	elseif ($saved == 'del') $msg = 'Жазба өшірілді';
	elseif ($saved) $msg = 'Сақталды';

	// ---------- Айдың сомалары (company_pnl: осы бет + ОПиУ-да тікелей жазылғандар) және жазбалар (осы айға тиетін) ----------
	$list = []; $by_role = []; $staff_sum = 0;
	foreach ($all_roles as $k => $n) $by_role[$k] = 0;
	if ($cmp) {
		$q = db::query("select row_key, SUM(amount) a from company_pnl
			where company_id = '$cmp' and `plan` = 0 and row_key in ($keys_sql) and `day` >= '$m_start' and `day` < '$m_end' group by row_key");
		while ($q && $r = mysqli_fetch_assoc($q)) { $by_role[$r['row_key']] += (int)$r['a']; $staff_sum += (int)$r['a']; }
		$q = db::query("select p.*, u.name as u_name from company_staff_pay p left join user u on u.id = p.upd_by
			where p.company_id = '$cmp' and p.d_from < '$m_end' and p.d_to >= '$m_start'
			order by p.d_to desc, p.id desc");
		while ($q && $r = mysqli_fetch_assoc($q)) $list[] = $r;
	}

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

	// site setting
	$menu_name = 'zp';
	$page_name = 'Қызметкерлер ЗП';
	$css = ['stats', 'clients', 'loyalty', 'promo', 'zp'];
	$js = [];
?>
<? include "../block/header.php"; ?>

<div class="bl_c cl_page pm_page zp_page">

	<? if (!$cmp): ?>
		<div class="cl_box"><div class="cl_empty">Алдымен жоғарыдан компанияны таңдаңыз</div></div>
	<? else: ?>

	<div class="zp_nav" data-ajx-nav=".zp_page">
		<a class="st_nav_b" href="?m=<?=$prev_m?>" aria-label="Алдыңғы ай"><i class="far fa-chevron-left"></i></a>
		<div class="zp_nav_t"><?=$title?></div>
		<? if ($next_m): ?><a class="st_nav_b" href="?m=<?=$next_m?>" aria-label="Келесі ай"><i class="far fa-chevron-right"></i></a><? else: ?><span class="st_nav_b zp_nav_off"><i class="far fa-chevron-right"></i></span><? endif ?>
	</div>

	<? if ($msg): ?><div class="lc_msg pm_msg"><?=htmlspecialchars($msg)?></div><? endif ?>

	<div class="cl_cards cl_cards_3">
		<div class="cl_card"><div class="cl_card_h">Барлық жалақы</div><div class="cl_card_v cl_v_sm"><?=clients::sum($staff_sum + $cour_sum)?></div><div class="cl_card_s">қызметкерлер + курьер</div></div>
		<div class="cl_card"><div class="cl_card_h">Қызметкерлер</div><div class="cl_card_v cl_v_sm"><?=clients::sum($staff_sum)?></div><div class="cl_card_s">повар, оператор, админ, маркетолог</div></div>
		<div class="cl_card"><div class="cl_card_h">Курьер (факт)</div><div class="cl_card_v cl_v_sm"><?=clients::sum($cour_sum)?></div><div class="cl_card_s">тапсырыстардан өзі есептеледі</div></div>
	</div>

	<form class="cl_box pm_new" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
		<div class="cl_box_h"><div><i class="fal fa-wallet"></i> Жалақы жазу</div></div>
		<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
		<div class="pm_row zp_row<?=($branches ? ' zp_row_b' : '')?>">
			<div class="zp_fmt"><span>Төлем түрі</span><div class="zp_seg"><? foreach (zpay::$fmts as $f => $fn): ?><label><input type="radio" name="fmt" value="<?=$f?>"<?=($f == 'd' ? ' checked' : '')?>><i><?=$fn?></i></label><? endforeach ?></div></div>
			<label><span class="zp_dl" data-d="Күні" data-w="Аптаның кез келген күні" data-m="Айдың кез келген күні">Күні</span><input type="date" name="day" class="cl_inp" value="<?=$today_bd?>" max="<?=$today_bd?>" required></label>
			<label><span>Қызметкер</span><select name="k" class="cl_inp" required><? foreach ($roles as $k => $n): ?><option value="<?=$k?>"><?=$n?></option><? endforeach ?></select></label>
			<label><span>Сома</span><div class="lc_inp_w"><input type="number" name="amount" class="cl_inp" min="1" step="1" placeholder="15000" required><span>₸</span></div></label>
			<? if ($branches): ?>
				<label><span>Точка</span><select name="branch_id" class="cl_inp"><option value="0">Ортақ (бүкіл компания)</option><? foreach ($branches as $bid => $bn): ?><option value="<?=$bid?>"><?=htmlspecialchars($bn)?></option><? endforeach ?></select></label>
			<? endif ?>
			<button type="submit" name="add" value="1" class="cl_btn cl_btn_green"><i class="fal fa-plus"></i> Қосу</button>
		</div>
		<div class="cl_small"><b>Күндік</b> — бір күнге. <b>Апталық</b> — таңдалған күннің аптасына (Дс–Жс), сома 7 күнге тең бөлінеді. <b>Айлық</b> — сол айға, сома айдың күндеріне бөлінеді. ОПиУ ▸ «Қызметкерлердің жалақысы» жолдарында сол күндерде көрінеді. Курьер жалақысы мұнда жазылмайды, ол фактімен өзі есептеледі.</div>
	</form>

	<div class="zp_cols">
		<div class="cl_box">
			<div class="cl_box_h"><div>Қызметкер бойынша</div></div>
			<table class="zp_tb">
				<? foreach ($all_roles as $k => $n): if (isset($roles_old[$k]) && !$by_role[$k]) continue; ?>
					<tr><td><?=$n?></td><td class="zp_num"><?=clients::sum($by_role[$k])?></td></tr>
				<? endforeach ?>
				<tr class="zp_tot"><td>Барлығы</td><td class="zp_num"><?=clients::sum($staff_sum)?></td></tr>
			</table>
		</div>
		<div class="cl_box">
			<div class="cl_box_h"><div>Курьерлер (факт)</div></div>
			<? if (!$couriers): ?><div class="cl_empty">Бұл айда жеткізу жоқ</div><? else: ?>
			<table class="zp_tb">
				<tr class="zp_th"><td>Курьер</td><td class="zp_num">Күн</td><td class="zp_num">Тапсырыс</td><td class="zp_num">Жалақы</td></tr>
				<? foreach ($couriers as $u => $c): ?>
					<tr><td><?=htmlspecialchars(@$c['name'] ?: '#'.$u)?></td><td class="zp_num"><?=count($c['days'])?></td><td class="zp_num"><?=$c['n']?></td><td class="zp_num"><?=clients::sum($c['sum'])?></td></tr>
				<? endforeach ?>
				<tr class="zp_tot"><td>Барлығы</td><td></td><td></td><td class="zp_num"><?=clients::sum($cour_sum)?></td></tr>
			</table>
			<div class="cl_small zp_note">Сақталған күндік курьер есебінен, ал сақталмаған күндері тапсырыстардан (жеткізу ақысы + компанияның жеткізу бағасы). <a href="/kassa/couriers.php?m=<?=$month?>">Курьер есептері</a></div>
			<? endif ?>
		</div>
	</div>

	<div class="cl_box zp_list">
		<div class="cl_box_h"><div>Жазбалар · <?=$title?></div></div>
		<? if (!$list): ?><div class="cl_empty">Бұл айда осы беттен жалақы жазылмаған</div><? endif ?>
		<? foreach ($list as $r): ?>
			<form class="zp_item" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
				<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
				<input type="hidden" name="id" value="<?=(int)$r['id']?>">
				<div class="zp_d"><?=zpay::period($r)?><span class="zp_ft zp_ft_<?=$r['fmt']?>"><?=zpay::$fmts[$r['fmt']] ?? ''?></span></div>
				<div class="zp_r"><?=$all_roles[$r['row_key']] ?? $r['row_key']?><? if ($branches): ?><span><?=(int)$r['branch_id'] && isset($branches[(int)$r['branch_id']]) ? htmlspecialchars($branches[(int)$r['branch_id']]) : 'Ортақ'?></span><? endif ?></div>
				<div class="lc_inp_w zp_a"><input type="number" name="amount" class="cl_inp" min="1" step="1" value="<?=(int)$r['amount']?>" required><span>₸</span></div>
				<button type="submit" name="set" value="1" class="cl_btn cl_btn_light" title="Сақтау"><i class="fal fa-check"></i><span class="zp_bt"> Сақтау</span></button>
				<button type="submit" name="del" value="1" class="pm_lnk pm_del" formnovalidate data-ask-danger data-ask="<?=zpay::period($r)?> · <?=$all_roles[$r['row_key']] ?? ''?> жазбасын өшіреміз бе?"><i class="fal fa-trash-alt"></i></button>
				<div class="zp_by"><?=htmlspecialchars((string)$r['u_name'])?><? if ($r['upd_dt']): ?> · <?=date('d.m H:i', strtotime($r['upd_dt']))?><? endif ?></div>
			</form>
		<? endforeach ?>
	</div>

	<? endif ?>
</div>

<script>
	// Төлем түрі ауысқанда күн өрісінің атауы өзгереді
	$(document).on('change', '.zp_seg input', function () { var l = $(this).closest('form').find('.zp_dl'); l.text(l.data(this.value)) })
</script>

<? include "../block/footer.php"; ?>
