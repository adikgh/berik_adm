<? include "../config/core.php";
	include "../clients/lib.php";
	include "../opiu/lib.php";
	include "lib.php";

	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }

	// Жұмысшы қосу / өзгерту (2026-12-20): ?id= болса — өзгерту. Аты, лауазымы, төлем түрі, ставкасы, «ЗП беріледі (учет)».
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	mysqli_report(MYSQLI_REPORT_OFF);
	if ($cmp) { zpay::table(); zpay::tpl_table(); }
	$wpos = zpay::w_pos();
	$id = (int)@$_GET['id'];
	$w = ($cmp && $id) ? mysqli_fetch_assoc(db::query("select * from company_staff_pay_tpl where id = '$id' and company_id = '$cmp'")) : null;
	if ($w && empty($w['pos'])) $w['pos'] = zpay::rk_pos($w['row_key']);
	if ($id && !$w) $id = 0;

	$msg = '';
	if ($cmp && $_SERVER['REQUEST_METHOD'] == 'POST') {
		if (!hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) $msg = 'Бетті жаңартып, қайта көріңіз';
		else {
			$now = date('Y-m-d H:i:s');
			$e = function ($v) { return mysqli_real_escape_string(db::$connect, $v); };
			if (isset($_POST['arh']) && $w) {
				db::query("update company_staff_pay_tpl set arh = 1 - arh, upd_dt = '$now' where id = '$id'");
				header('location: /zp/workers.php?saved='.($w['arh'] ? 'back' : 'arh')); exit;
			}
			$nm = zpay::clean_name(@$_POST['name']);
			$ps = (string)@$_POST['k']; $f = (string)@$_POST['fmt']; $zp = !empty($_POST['zp']) ? 1 : 0;
			$a = (int)round((float)str_replace([' ', ','], ['', '.'], (string)@$_POST['amount']));
			if ($nm === '') $msg = 'Атын жазыңыз';
			elseif (!isset($wpos[$ps])) $msg = 'Лауазымын таңдаңыз';
			elseif (mysqli_num_rows(db::query("select id from company_staff_pay_tpl where company_id = '$cmp' and name = '".$e($nm)."' and id != '$id'"))) $msg = '«'.$nm.'» тізімде бар';
			else {
				if (!isset(zpay::$fmts[$f])) $f = 'd';
				$k = zpay::pos_rk($ps) ?: $ps;
				if (zpay::pos_rk($ps) === '') $zp = 0;
				if ($w) {
					db::query("update company_staff_pay_tpl set name = '".$e($nm)."', pos = '$ps', row_key = '$k', fmt = '$f', amount = '$a', zp = '$zp', upd_dt = '$now' where id = '$id'");
					if ($w['name'] !== $nm) { // тарих та жаңа атқа көшеді
						db::query("update company_staff_pay set name = '".$e($nm)."' where company_id = '$cmp' and name = '".$e($w['name'])."'");
						if (sch::tb('company_staff_payout')) db::query("update company_staff_payout set name = '".$e($nm)."' where company_id = '$cmp' and name = '".$e($w['name'])."'");
					}
					header('location: /zp/workers.php?saved=1'); exit;
				}
				$srt = (int)@mysqli_fetch_row(db::query("select IFNULL(MAX(sort), -1) + 1 from company_staff_pay_tpl where company_id = '$cmp'"))[0];
				db::query("insert into company_staff_pay_tpl (company_id, name, pos, row_key, fmt, amount, zp, sort, upd_dt) values ('$cmp', '".$e($nm)."', '$ps', '$k', '$f', '$a', '$zp', '$srt', '$now')");
				header('location: /zp/worker.php?saved='.urlencode($nm)); exit;
			}
		}
	}
	if (!$id && isset($_GET['saved'])) $msg = '«'.zpay::clean_name($_GET['saved']).'» тіркелді. Келесі жұмысшыны қоса беріңіз.';
	$v = $w ?: ['name' => (string)@$_POST['name'], 'pos' => (string)(@$_POST['k'] ?: 'cook'), 'fmt' => (string)(@$_POST['fmt'] ?: 'd'), 'amount' => (string)@$_POST['amount'], 'zp' => 1];
	$zp_cnt = $cmp ? count(zpay::tpl_get($cmp)) : 0;

	// site setting
	$menu_name = 'zp';
	$page_name = $w ? 'Жұмысшыны өзгерту' : 'Жұмысшы қосу';
	$css = ['stats', 'opiu', 'clients', 'loyalty', 'promo', 'zp'];
	$js = [];
?>
<? include "../block/header.php"; ?>

<div class="bl_c cl_page pm_page zp_page">
	<? if (!$cmp): ?>
		<div class="cl_box"><div class="cl_empty">Алдымен жоғарыдан компанияны таңдаңыз</div></div>
	<? else: $zp_tab = $w ? 'list' : 'add'; include "tabs.php"; ?>

	<? if ($msg): ?><div class="lc_msg pm_msg"><?=htmlspecialchars($msg)?></div><? endif ?>

	<form class="cl_box zp_wform" method="post" autocomplete="off" data-ajx=".zp_page" data-ajx-msg=".pm_msg">
		<div class="cl_box_h"><div><i class="fal fa-<?=($w ? 'user-edit' : 'user-plus')?>"></i> <?=($w ? htmlspecialchars($w['name']) : 'Жаңа жұмысшы')?></div></div>
		<input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>">
		<div class="zp_wf">
			<label><span>Аты</span><input type="text" name="name" class="cl_inp" maxlength="80" value="<?=htmlspecialchars((string)$v['name'])?>" placeholder="Мысалы: Қасым" required<?=($w ? '' : ' autofocus')?>></label>
			<label><span>Лауазымы</span><select name="k" class="cl_inp" id="zp_wk">
				<? foreach ($wpos as $rk => $rv): ?><option value="<?=$rk?>" data-pay="<?=(zpay::pos_rk($rk) !== '' ? 1 : 0)?>"<?=($rk == $v['pos'] ? ' selected' : '')?>><?=$rv[0]?></option><? endforeach ?>
			</select></label>
			<div class="zp_wf_pay">
				<label><span>Төлем түрі</span><select name="fmt" class="cl_inp"><? foreach (zpay::$fmts as $fk => $fn): ?><option value="<?=$fk?>"<?=($fk == $v['fmt'] ? ' selected' : '')?>><?=$fn?></option><? endforeach ?></select></label>
				<label><span>Ставка</span><div class="lc_inp_w"><input type="number" name="amount" class="cl_inp" min="0" step="1" value="<?=htmlspecialchars((string)$v['amount'])?>" placeholder="13000"><span>₸</span></div></label>
			</div>
			<label class="zp_wzp"><span class="zp_sw"><input type="checkbox" name="zp" value="1"<?=(!isset($v['zp']) || (int)$v['zp'] ? ' checked' : '')?>><i></i></span><span><b>ЗП беріледі (учет)</b><br>Қосулы болса, «ЗП жазу» кестесінде шығады</span></label>
			<div class="zp_wf_note cl_small" id="zp_wnote">Курьер мен поставщикке жалақы жазылмайды: курьердің жалақысы тапсырыстардан фактімен есептеледі.</div>
		</div>
		<div class="zp_bulk_f zp_wf_f">
			<? if ($w): ?><button type="submit" name="arh" value="1" class="pm_lnk pm_del" formnovalidate data-ask="<?=htmlspecialchars($w['name'])?> <?=($w['arh'] ? 'тізімге қайтарылсын ба?' : 'архивке жіберілсін бе? Жалақы тарихы сақталады.')?>"><i class="fal fa-<?=($w['arh'] ? 'undo' : 'archive')?>"></i> <?=($w['arh'] ? 'Архивтен қайтару' : 'Архивке')?></button><? endif ?>
			<a class="cl_btn cl_btn_light" href="/zp/workers.php">Тізімге</a>
			<button type="submit" name="save" value="1" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> <?=($w ? 'Сақтау' : 'Қосу')?></button>
		</div>
	</form>

	<script>
		// Курьер/поставщик: ставка мен «ЗП беріледі» қажет емес
		(function () { var s = document.getElementById('zp_wk'); if (!s) return;
			var f = function () { var pay = s.options[s.selectedIndex].getAttribute('data-pay') == '1', fm = s.form;
				fm.querySelector('.zp_wf_pay').style.display = pay ? '' : 'none'; fm.querySelector('.zp_wzp').style.display = pay ? '' : 'none';
				document.getElementById('zp_wnote').style.display = pay ? 'none' : '' }
			s.addEventListener('change', f); f() })()
	</script>
	<? endif ?>
</div>

<? include "../block/footer.php"; ?>
