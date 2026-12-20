<? include "../config/core.php";
	include "../clients/lib.php";
	include "../opiu/lib.php";
	include "lib.php";

	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }

	// Жұмысшылар тізімі (2026-12-20): тек қарау — лауазым ретімен кесте. Қосу/өзгерту бөлек бетте (worker.php).
	// Командадағы (company_staff, кіру құқығы бар) адамдардан бөлек: мұнда логинсіз кез келген жұмысшы тіркеледі.
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	mysqli_report(MYSQLI_REPORT_OFF);
	if ($cmp) { zpay::table(); zpay::tpl_table(); }
	$wpos = zpay::w_pos();
	$pos_ord = array_flip(array_keys($wpos));

	$msg = '';
	if ($cmp && $_SERVER['REQUEST_METHOD'] == 'POST') {
		if (!hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) $msg = 'Бетті жаңартып, қайта көріңіз';
		elseif (isset($_POST['arh'])) {
			$own = mysqli_fetch_assoc(db::query("select * from company_staff_pay_tpl where id = '".(int)$_POST['arh']."' and company_id = '$cmp'"));
			if ($own) db::query("update company_staff_pay_tpl set arh = 1 - arh, upd_dt = '".date('Y-m-d H:i:s')."' where id = '".(int)$own['id']."'");
			header('location: /zp/workers.php?saved='.($own && $own['arh'] ? 'back' : 'arh')); exit;
		}
	}
	$saved = (string)@$_GET['saved'];
	if ($saved == 'arh') $msg = 'Архивке жіберілді (жалақы тарихы сақталады)';
	elseif ($saved == 'back') $msg = 'Тізімге қайтарылды';
	elseif ($saved) $msg = 'Сақталды';

	$all = $cmp ? zpay::tpl_get($cmp, true) : [];
	usort($all, function ($a, $b) use ($pos_ord) { return [$pos_ord[$a['pos']] ?? 99, (int)$a['sort'], (int)$a['id']] <=> [$pos_ord[$b['pos']] ?? 99, (int)$b['sort'], (int)$b['id']]; });
	$act = []; $arh = []; $day_sum = 0; $n_zp = 0;
	foreach ($all as $w) {
		if (!empty($w['arh'])) { $arh[] = $w; continue; }
		$act[] = $w;
		$on = zpay::pos_rk($w['pos']) !== '' && (!isset($w['zp']) || (int)$w['zp']);
		if ($on) { $n_zp++; if ((@$w['fmt'] ?: 'd') == 'd') $day_sum += (int)$w['amount']; }
	}
	// Осы айда әр жұмысшыға есептелген жалақы (аты бойынша)
	$m_start = date('Y-m-01', time() - 6 * 3600); $m_end = date('Y-m-d', strtotime("$m_start +1 month"));
	$acc = [];
	if ($cmp) {
		$q = db::query("select name, d_from, d_to, amount from company_staff_pay where company_id = '$cmp' and name is not null and amount > 0 and d_from < '$m_end' and d_to >= '$m_start'");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$p = 0; foreach (zpay::split($r['d_from'], $r['d_to'], $r['amount']) as $d => $v) if ($d >= $m_start && $d < $m_end) $p += $v;
			$acc[mb_strtolower($r['name'])] = ($acc[mb_strtolower($r['name'])] ?? 0) + $p;
		}
	}
	$zp_cnt = count($act);

	// site setting
	$menu_name = 'zp';
	$page_name = 'Жұмысшылар';
	$css = ['stats', 'opiu', 'clients', 'loyalty', 'promo', 'zp'];
	$js = [];
?>
<? include "../block/header.php"; ?>

<div class="bl_c cl_page pm_page zp_page">

	<? if (!$cmp): ?>
		<div class="cl_box"><div class="cl_empty">Алдымен жоғарыдан компанияны таңдаңыз</div></div>
	<? else: $zp_tab = 'list'; include "tabs.php"; ?>

	<? if ($msg): ?><div class="lc_msg pm_msg"><?=htmlspecialchars($msg)?></div><? endif ?>

	<div class="cl_box zp_wlist">
		<div class="cl_box_h zp_sum_h">
			<div>Жұмысшылар · <?=count($act)?><span class="zp_hsub"><?=$n_zp?> адамға ЗП беріледі · бір күнге <?=clients::sum($day_sum)?></span></div>
			<a class="cl_btn cl_btn_green" href="/zp/worker.php"><i class="fal fa-user-plus"></i> Жұмысшы қосу</a>
		</div>
		<? if (!$act): ?><div class="cl_empty zp_empty">Әзірге жұмысшы жоқ. «Жұмысшы қосу» батырмасын басыңыз, не «ЗП жазу» бетіндегі «WhatsApp тізімін қою» арқылы бірден тіркеңіз.</div><? else: ?>
		<table class="zp_tb zp_wtb">
			<tr class="zp_th"><td>№</td><td>Аты</td><td>Лауазымы</td><td class="zp_num">Ставка</td><td class="zp_c_zp">ЗП</td><td class="zp_num">Осы айда</td><td></td></tr>
			<? foreach ($act as $i => $w): $on = zpay::pos_rk($w['pos']) !== '' && (!isset($w['zp']) || (int)$w['zp']); $pay = zpay::pos_rk($w['pos']) !== ''; ?>
				<tr>
					<td class="zp_mut"><?=$i + 1?></td>
					<td><a href="/zp/worker.php?id=<?=(int)$w['id']?>"><b><?=htmlspecialchars($w['name'])?></b></a></td>
					<td class="zp_mut"><?=zpay::pos_name($w['pos'])?></td>
					<td class="zp_num"><?=($pay && (int)$w['amount'] ? clients::sum($w['amount']).'<span class="zp_sub">'.mb_strtolower(zpay::$fmts[@$w['fmt'] ?: 'd']).'</span>' : '<span class="zp_mut">—</span>')?></td>
					<td class="zp_c_zp"><?=($on ? '<i class="fal fa-check zp_yes" title="ЗП беріледі"></i>' : '<span class="zp_mut" title="'.($pay ? 'ЗП кестесінде шықпайды' : 'Жалақысы фактімен / жазылмайды').'">—</span>')?></td>
					<td class="zp_num"><?=!empty($acc[mb_strtolower($w['name'])]) ? clients::sum($acc[mb_strtolower($w['name'])]) : '<span class="zp_mut">—</span>'?></td>
					<td class="zp_num"><a class="pm_lnk" href="/zp/worker.php?id=<?=(int)$w['id']?>"><i class="fal fa-pen"></i><span class="zp_bt"> Өзгерту</span></a></td>
				</tr>
			<? endforeach ?>
		</table>
		<div class="cl_small zp_note">«ЗП» белгісі барлар «ЗП жазу» кестесінде ставкасымен шығады. Курьерге жалақы фактімен есептеледі, поставщикке жазылмайды.</div>
		<? endif ?>
	</div>

	<? if ($arh): ?>
	<details class="cl_box zp_tplbox">
		<summary class="cl_box_h"><div><i class="fal fa-archive"></i> Архив · <?=count($arh)?></div></summary>
		<table class="zp_tb">
			<? foreach ($arh as $w): ?>
				<tr><td><?=htmlspecialchars($w['name'])?></td><td class="zp_mut"><?=zpay::pos_name($w['pos'])?></td>
					<td class="zp_num"><form method="post" data-ajx=".zp_page" data-ajx-msg=".pm_msg"><input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>"><button type="submit" name="arh" value="<?=(int)$w['id']?>" class="pm_lnk"><i class="fal fa-undo"></i> Қайтару</button></form></td></tr>
			<? endforeach ?>
		</table>
	</details>
	<? endif ?>

	<? endif ?>
</div>

<? include "../block/footer.php"; ?>
