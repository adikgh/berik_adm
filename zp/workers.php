<? include "../config/core.php";
	include "../clients/lib.php";
	include "../opiu/lib.php";
	include "lib.php";

	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }

	// Жұмысшылар (2026-12-20): жалақы алатын адамдардың толық тізімі — аты (телефон міндетті емес), рөлі, төлем түрі, ставкасы.
	// Командадағы (company_staff, кіру құқығы бар) адамдардан бөлек: мұнда логинсіз кез келген жұмысшы тіркеледі.
	// Жалақы бетінде «Жұмысшылардан толтыру» осы тізімнен тізімді дайын ашады. Курьер тіркеледі, бірақ жалақысы фактімен.
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	mysqli_report(MYSQLI_REPORT_OFF);
	if ($cmp) { zpay::table(); zpay::tpl_table(); }
	$wpos = zpay::w_pos();

	$msg = '';
	if ($cmp && $_SERVER['REQUEST_METHOD'] == 'POST') {
		if (!hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) $msg = 'Бетті жаңартып, қайта көріңіз';
		else {
			$now = date('Y-m-d H:i:s');
			$id = (int)@$_POST['id'];
			$own = $id ? mysqli_fetch_assoc(db::query("select * from company_staff_pay_tpl where id = '$id' and company_id = '$cmp'")) : null;
			$nm = zpay::clean_name(@$_POST['name']);
			$ph = mb_substr(preg_replace('/[^\d+]/', '', (string)@$_POST['phone']), 0, 20);
			$ps = (string)@$_POST['k']; $f = (string)@$_POST['fmt']; $zp = !empty($_POST['zp']) ? 1 : 0;
			$a = (int)round((float)str_replace([' ', ','], ['', '.'], (string)@$_POST['amount']));
			$e = function ($v) { return mysqli_real_escape_string(db::$connect, $v); };
			$dup = function ($nm, $id) use ($cmp, $e) { return mysqli_num_rows(db::query("select id from company_staff_pay_tpl where company_id = '$cmp' and name = '".$e($nm)."' and id != '".(int)$id."'")) > 0; };
			if (isset($_POST['arh']) && $own) {
				db::query("update company_staff_pay_tpl set arh = 1 - arh, upd_dt = '$now' where id = '$id'");
				header('location: /zp/workers.php?saved='.($own['arh'] ? 'back' : 'arh')); exit;
			} elseif (isset($_POST['save'])) {
				if ($nm === '') $msg = 'Атын жазыңыз';
				elseif (!isset($wpos[$ps])) $msg = 'Лауазымын таңдаңыз';
				elseif ($dup($nm, $id)) $msg = '«'.$nm.'» тізімде бар';
				else {
					if (!isset(zpay::$fmts[$f])) $f = 'd';
					$k = zpay::pos_rk($ps) ?: $ps; // ОПиУ жолы (курьер/поставщик — жоқ)
					if (zpay::pos_rk($ps) === '') $zp = 0;
					$phs = $ph === '' ? 'NULL' : "'".$e($ph)."'";
					if ($own) {
						db::query("update company_staff_pay_tpl set name = '".$e($nm)."', pos = '$ps', row_key = '$k', fmt = '$f', amount = '$a', zp = '$zp', upd_dt = '$now' where id = '$id'");
						// аты өзгерсе — жалақы мен берілгендер тарихы да жаңа атқа көшеді (жинақ аты бойынша)
						if ($own['name'] !== $nm) {
							db::query("update company_staff_pay set name = '".$e($nm)."' where company_id = '$cmp' and name = '".$e($own['name'])."'");
							if (sch::tb('company_staff_payout')) db::query("update company_staff_payout set name = '".$e($nm)."' where company_id = '$cmp' and name = '".$e($own['name'])."'");
						}
					} elseif (!$id) {
						$srt = (int)@mysqli_fetch_row(db::query("select IFNULL(MAX(sort), -1) + 1 from company_staff_pay_tpl where company_id = '$cmp'"))[0];
						db::query("insert into company_staff_pay_tpl (company_id, name, phone, pos, row_key, fmt, amount, zp, sort, upd_dt) values ('$cmp', '".$e($nm)."', $phs, '$ps', '$k', '$f', '$a', '$zp', '$srt', '$now')");
					}
					header('location: /zp/workers.php?saved='.($id ? 1 : 'new')); exit;
				}
			}
		}
	}
	$saved = (string)@$_GET['saved'];
	if ($saved == 'new') $msg = 'Жұмысшы тіркелді';
	elseif ($saved == 'arh') $msg = 'Архивке жіберілді (жалақы тарихы сақталады)';
	elseif ($saved == 'back') $msg = 'Тізімге қайтарылды';
	elseif ($saved) $msg = 'Сақталды';

	$all = $cmp ? zpay::tpl_get($cmp, true) : [];
	$act = []; $arh = []; $by_k = []; $day_sum = 0;
	foreach ($all as $w) {
		if (!empty($w['arh'])) { $arh[] = $w; continue; }
		$act[] = $w;
		$by_k[$w['pos']] = ($by_k[$w['pos']] ?? 0) + 1;
		if (zpay::pos_rk($w['pos']) !== '' && (!isset($w['zp']) || (int)$w['zp']) && (@$w['fmt'] ?: 'd') == 'd') $day_sum += (int)$w['amount'];
	}
	// Осы айда әр жұмысшыға жазылған жалақы (аты бойынша)
	$m_start = date('Y-m-01', time() - 6 * 3600); $m_end = date('Y-m-d', strtotime("$m_start +1 month"));
	$paid = [];
	if ($cmp && sch::col('company_staff_pay', 'name')) {
		$q = db::query("select name, d_from, d_to, amount from company_staff_pay where company_id = '$cmp' and name is not null and d_from < '$m_end' and d_to >= '$m_start'");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$p = 0; foreach (zpay::split($r['d_from'], $r['d_to'], $r['amount']) as $d => $v) if ($d >= $m_start && $d < $m_end) $p += $v;
			$paid[mb_strtolower($r['name'])] = ($paid[mb_strtolower($r['name'])] ?? 0) + $p;
		}
	}

	$row = function ($w) use ($wpos) {
		$id = (int)@$w['id']; $k = @$w['pos'] ?: 'cook'; $f = @$w['fmt'] ?: 'd'; $zp = $id ? (!isset($w['zp']) || (int)$w['zp']) : true;
		$h = '<input type="hidden" name="csrf" value="'.$_SESSION['csrf'].'"><input type="hidden" name="id" value="'.$id.'">';
		$h .= '<label><span>Аты</span><input type="text" name="name" class="cl_inp" maxlength="80" value="'.htmlspecialchars((string)@$w['name']).'" placeholder="Қасым" required></label>';
		$h .= '<label><span>Лауазымы</span><select name="k" class="cl_inp zp_wk">';
		foreach ($wpos as $rk => $rv) $h .= '<option value="'.$rk.'"'.($rk == $k ? ' selected' : '').'>'.$rv[0].'</option>';
		$h .= '</select></label>';
		$h .= '<label><span>Төлем түрі</span><select name="fmt" class="cl_inp">';
		foreach (zpay::$fmts as $fk => $fn) $h .= '<option value="'.$fk.'"'.($fk == $f ? ' selected' : '').'>'.$fn.'</option>';
		$h .= '</select></label>';
		$h .= '<label class="zp_wamt"><span>Ставка</span><div class="lc_inp_w"><input type="number" name="amount" class="cl_inp" min="0" step="1" value="'.($id ? (int)$w['amount'] : '').'" placeholder="13000"><span>₸</span></div></label>';
		$h .= '<label class="zp_wzp"><span>ЗП беріледі (учет)</span><span class="zp_sw"><input type="checkbox" name="zp" value="1"'.($zp ? ' checked' : '').'><i></i></span></label>';
		return $h;
	};

	// site setting
	$menu_name = 'zp';
	$page_name = 'Жұмысшылар';
	$css = ['stats', 'opiu', 'clients', 'loyalty', 'promo', 'zp'];
	$js = [];
?>
<? include "../block/header.php"; ?>

<div class="bl_c cl_page pm_page zp_page zp_wpage">

	<? if (!$cmp): ?>
		<div class="cl_box"><div class="cl_empty">Алдымен жоғарыдан компанияны таңдаңыз</div></div>
	<? else: ?>

	<div class="rnp_seg zp_tabs"><a class="rnp_seg_i" href="/zp/">Жалақы</a><a class="rnp_seg_i rnp_seg_act" href="/zp/workers.php">Жұмысшылар · <?=count($act)?></a></div>

	<? if ($msg): ?><div class="lc_msg pm_msg"><?=htmlspecialchars($msg)?></div><? endif ?>

	<div class="cl_cards cl_cards_3">
		<div class="cl_card"><div class="cl_card_h">Жұмысшылар</div><div class="cl_card_v"><?=count($act)?></div><div class="cl_card_s"><? $pp = []; foreach ($wpos as $rk => $rv) if (!empty($by_k[$rk])) $pp[] = mb_strtolower(explode(' ', $rv[0])[0]).' '.$by_k[$rk]; ?><?=$pp ? implode(' · ', $pp) : 'әлі ешкім жоқ'?></div></div>
		<div class="cl_card"><div class="cl_card_h">Бір күнгі жалақы</div><div class="cl_card_v cl_v_sm"><?=clients::sum($day_sum)?></div><div class="cl_card_s">«ЗП беріледі» белгісі барлардың күндік ставкасы</div></div>
		<div class="cl_card"><div class="cl_card_h">Осы айда төленді</div><div class="cl_card_v cl_v_sm"><?=clients::sum(array_sum($paid))?></div><div class="cl_card_s">жалақы бетінде аты жазылғандар</div></div>
	</div>

	<form class="cl_box pm_new" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
		<div class="cl_box_h"><div><i class="fal fa-user-plus"></i> Жұмысшы қосу</div></div>
		<div class="pm_row zp_wrow"><?=$row([])?><button type="submit" name="save" value="1" class="cl_btn cl_btn_green"><i class="fal fa-plus"></i> Қосу</button></div>
		<div class="cl_small">Тек аты жеткілікті, телефон керек емес. «ЗП беріледі» белгісі барлар Жалақы бетінде ставкасымен дайын шығады. Ставка — бір күнге (апталық/айлық болса — сол кезеңге) сома. Курьер мен поставщикке жалақы жазылмайды: курьерге фактімен есептеледі.</div>
	</form>

	<div class="cl_box zp_wlist">
		<div class="cl_box_h"><div>Тізім</div></div>
		<? if (!$act): ?><div class="cl_empty">Әзірге жұмысшы жоқ. Жоғарыдан қосыңыз, не жалақы бетіндегі «Тізіммен жазу» арқылы бірден тіркеңіз.</div><? endif ?>
		<? foreach ($act as $w): $pd = $paid[mb_strtolower($w['name'])] ?? 0; ?>
			<form class="zp_witem" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
				<div class="pm_row zp_wrow"><?=$row($w)?>
					<button type="submit" name="save" value="1" class="cl_btn cl_btn_light" title="Сақтау"><i class="fal fa-check"></i><span class="zp_bt"> Сақтау</span></button>
				</div>
				<div class="pm_foot">
					<span class="pm_use"><?=$pd ? 'Осы айда '.clients::sum($pd) : 'Осы айда жалақы жазылмаған'?></span>
					<button type="submit" name="arh" value="1" class="pm_lnk pm_del" formnovalidate data-ask="<?=htmlspecialchars($w['name'])?> архивке жіберілсін бе? Жалақы тарихы сақталады."><i class="fal fa-archive"></i> Архивке</button>
				</div>
			</form>
		<? endforeach ?>
	</div>

	<? if ($arh): ?>
	<details class="cl_box zp_tplbox">
		<summary class="cl_box_h"><div><i class="fal fa-archive"></i> Архив · <?=count($arh)?></div></summary>
		<table class="zp_tb">
			<? foreach ($arh as $w): ?>
				<tr><td><?=htmlspecialchars($w['name'])?></td><td class="zp_mut"><?=zpay::pos_name($w['pos'])?></td>
					<td class="zp_num"><form method="post" data-ajx=".zp_page" data-ajx-msg=".pm_msg"><input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>"><input type="hidden" name="id" value="<?=(int)$w['id']?>"><button type="submit" name="arh" value="1" class="pm_lnk"><i class="fal fa-undo"></i> Қайтару</button></form></td></tr>
			<? endforeach ?>
		</table>
	</details>
	<? endif ?>

	<? endif ?>
</div>

<? include "../block/footer.php"; ?>
