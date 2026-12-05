<? include "../config/core.php";

	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }

	// Үстелдер (company_table): қосу (1..20 не атауымен), атауы / аймақ / орын / реті, архив. Кассада «Залда» + үстел нөмірімен режимде шығады.
	require_once __DIR__.'/../config/tables.php';
	require_once __DIR__.'/../config/biz_types.php';
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	mysqli_report(MYSQLI_REPORT_OFF);
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
	$w = function ($k) { return tbl::w($k); };

	$branches = [];
	$bq = db::query("select id, name from company_branch where company_id = '$cmp' order by number is null, number, id");
	while ($bq && $b = mysqli_fetch_assoc($bq)) $branches[(int)$b['id']] = $b['name'];
	$f_branch = (int)@$_GET['branch'];
	if (!isset($branches[$f_branch])) $f_branch = 0;

	// Бір точкада бірдей атаулы белсенді үстел болмауы керек (точкасы бос үстел — барлық точкада)
	$taken = function ($name, $br, $skip = 0) use ($cmp) {
		$st = mysqli_prepare(db::$connect, "select id from company_table where company_id = ? and arh = 0 and name = ? and id != ? and (? = 0 or branch_id is null or branch_id = ?) limit 1");
		mysqli_stmt_bind_param($st, 'isiii', $cmp, $name, $skip, $br, $br);
		mysqli_stmt_execute($st);
		$r = mysqli_stmt_get_result($st);
		return $r && mysqli_num_rows($r) > 0;
	};
	$clean = function ($v, $max) { return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$v))), 0, $max); };
	$seats_v = function ($v) { $v = (int)$v; return $v > 0 ? min(255, $v) : null; };

	$msg = ''; $err = '';
	if ($cmp && tbl::ok() && $_SERVER['REQUEST_METHOD'] == 'POST') {
		if (!hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) $err = t::w('cs:Reload', 'Бетті жаңартып, қайта көріңіз.');
		else {
			$sec = (string)@$_POST['sec'];
			$br = (int)@$_POST['branch_id']; if (!isset($branches[$br])) $br = 0;
			$brv = $br ?: null;
			$zone = $clean(@$_POST['zone'], 50); $zone = $zone === '' ? null : $zone;
			$seats = $seats_v(@$_POST['seats']);
			$ins = mysqli_prepare(db::$connect, "insert into company_table (company_id, branch_id, name, zone, seats, sort, arh, ins_dt) values (?, ?, ?, ?, ?, ?, 0, now())");
			if ($sec == 'range') {
				$a = (int)@$_POST['from']; $b = (int)@$_POST['to'];
				if ($a < 1 || $b < $a || $b > 500 || $b - $a >= 200) $err = $w('tb:Bad range');
				else {
					$n = 0;
					for ($i = $a; $i <= $b; $i++) {
						$nm = (string)$i;
						if ($taken($nm, $br)) continue;
						mysqli_stmt_bind_param($ins, 'iissii', $cmp, $brv, $nm, $zone, $seats, $i);
						if (mysqli_stmt_execute($ins)) $n++;
					}
					$msg = str_replace('{n}', $n, $w('tb:Added'));
				}
			} elseif ($sec == 'one') {
				$nm = $clean(@$_POST['name'], 30);
				if ($nm === '') $err = $w('tb:Name');
				elseif ($taken($nm, $br)) $err = $w('tb:Exists');
				else {
					$so = (int)@mysqli_fetch_assoc(db::query("select max(sort) m from company_table where company_id = '$cmp'"))['m'] + 1;
					mysqli_stmt_bind_param($ins, 'iissii', $cmp, $brv, $nm, $zone, $seats, $so);
					mysqli_stmt_execute($ins);
					$msg = str_replace('{n}', 1, $w('tb:Added'));
				}
			} elseif ($sec == 'save') {
				$up = mysqli_prepare(db::$connect, "update company_table set name = ?, zone = ?, seats = ?, sort = ?, branch_id = ? where id = ? and company_id = ?");
				foreach ((array)@$_POST['t'] as $id => $r) {
					$id = (int)$id; $r = (array)$r;
					$own = tbl::get($cmp, $id); if (!$own) continue;
					$nm = $clean(@$r['name'], 30); if ($nm === '') $nm = $own['name'];
					$rb = (int)@$r['branch_id']; if (!isset($branches[$rb])) $rb = 0;
					if (!(int)$own['arh'] && $taken($nm, $rb, $id)) { $err = $w('tb:Exists').': '.$nm; continue; }
					$z = $clean(@$r['zone'], 50); $z = $z === '' ? null : $z;
					$s = $seats_v(@$r['seats']); $so = (int)@$r['sort']; $rbv = $rb ?: null;
					mysqli_stmt_bind_param($up, 'ssiiiii', $nm, $z, $s, $so, $rbv, $id, $cmp);
					mysqli_stmt_execute($up);
				}
				if (isset($_POST['arh'])) db::query("update company_table set arh = 1 where id = '".(int)$_POST['arh']."' and company_id = '$cmp'");
				if (!$err) $msg = $w('tb:Saved');
			} elseif ($sec == 'restore') {
				$own = tbl::get($cmp, (int)@$_POST['id']);
				if ($own && $taken($own['name'], (int)$own['branch_id'], (int)$own['id'])) $err = $w('tb:Exists');
				elseif ($own) db::query("update company_table set arh = 0 where id = '".(int)$own['id']."' and company_id = '$cmp'");
			}
			if (!$err) { $_SESSION['tb_msg'] = $msg ?: $w('tb:Saved'); header('location: /tables/'.($f_branch ? '?branch='.$f_branch : '')); exit; }
		}
	}
	if (!empty($_SESSION['tb_msg'])) { $msg = $_SESSION['tb_msg']; unset($_SESSION['tb_msg']); }
	if ($err) $msg = $err;

	$c = $cmp ? mysqli_fetch_assoc(db::query("select * from company where id = '$cmp'")) : null;
	$list = $cmp ? tbl::all($cmp, $f_branch, true) : [];
	$act = array_filter($list, function ($t) { return !(int)$t['arh']; });
	$old = array_filter($list, function ($t) { return (int)$t['arh']; });
	$qr_ok = bt_has('qr');

	$form = function ($sec) use ($h) { return '<input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'"><input type="hidden" name="sec" value="'.$sec.'">'; };
	$br_sel = function ($name, $cur) use ($branches, $w, $h) {
		if (count($branches) < 2) return '';
		$s = '<select name="'.$name.'" class="cl_inp tb_inp"><option value="0">'.$w('tb:All branches').'</option>';
		foreach ($branches as $id => $n) $s .= '<option value="'.$id.'"'.((int)$cur == $id ? ' selected' : '').'>'.$h($n).'</option>';
		return $s.'</select>';
	};

	// site setting
	$menu_name = 'company';
	$page_name = tbl::w('tb:Tables');
	$css = ['clients', 'loyalty', 'company'];
?>
<? include "../block/header.php"; ?>
<style>
.tb_add{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:16px}
.tb_f{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
.tb_f label{display:flex;flex-direction:column;gap:6px;font-size:12px;font-weight:600;color:var(--mut)}
.tb_inp{height:44px;box-sizing:border-box;min-width:0}
.tb_f .tb_n{width:96px}.tb_f .tb_z{width:170px}.tb_f .tb_s{width:84px}
.tb_zone{margin:18px 0 8px;font-size:14px;font-weight:700;color:#545a56}
.tb_row{display:grid;grid-template-columns:minmax(90px,1fr) minmax(120px,1.4fr) 84px 84px auto auto;gap:8px;align-items:center;padding:8px 0;border-bottom:1px solid var(--line)}
.tb_row.tb_rb{grid-template-columns:minmax(90px,1fr) minmax(120px,1.4fr) 84px 84px minmax(120px,1fr) auto}
.tb_row:last-child{border-bottom:0}
.tb_hd{font-size:12px;font-weight:600;color:var(--mut);border-bottom:0;padding-bottom:0}
.tb_x{height:40px;padding:0 12px}
.tb_warn{display:flex;gap:10px;padding:12px 14px;margin-bottom:12px;border-radius:12px;background:#fff8e6;color:#6b5310;font-size:14px;line-height:1.4}
.tb_old summary{cursor:pointer;font-weight:600;color:#545a56;margin:16px 0 8px}
.tb_old form{display:inline-flex;margin:0 6px 6px 0}
@media (max-width:1000px){.tb_add{grid-template-columns:1fr}}
@media (max-width:700px){.tb_row,.tb_row.tb_rb{grid-template-columns:1fr 1fr}.tb_hd{display:none}}
</style>
<div class="bl_c cl_page lc_page tb_page">
	<? if (!$c || !tbl::ok()): ?>
		<div class="cl_box"><div class="cl_empty"><?=t::w('cs:No company', 'Компания табылмады')?></div></div>
	<? else: ?>

	<? if ($msg): ?><div class="lc_msg<?=($err ? ' cmp_msg_err' : '')?>"><?=$h($msg)?></div><? endif ?>
	<? if (!tbl::type_ok()): ?><div class="tb_warn"><i class="fal fa-info-circle"></i><span><?=$h($w('tb:Off for type'))?></span></div>
	<? elseif (!(int)$c['coffee'] || !(int)@$c['table_mode']): ?><div class="tb_warn"><i class="fal fa-info-circle"></i><span><?=$h($w('tb:Hall off'))?> <a href="/company/#c_main"><?=$h(t::w('cs:Order types', 'Тапсырыс түрлері'))?> ›</a></span></div><? endif ?>

	<div class="cl_bar">
		<? if (count($branches) >= 2): ?>
		<div class="cl_tabs">
			<a class="cl_tab <?=(!$f_branch ? 'cl_tab_act' : '')?>" href="/tables/"><?=$h($w('tb:All branches'))?></a>
			<? foreach ($branches as $bid => $bn): ?><a class="cl_tab <?=($f_branch == $bid ? 'cl_tab_act' : '')?>" href="/tables/?branch=<?=$bid?>"><?=$h($bn)?></a><? endforeach ?>
		</div>
		<? else: ?><div></div><? endif ?>
		<a class="cl_btn cl_btn_light" href="/company/#c_main"><i class="fal fa-arrow-left"></i> <?=$h(t::w('Company settings', 'Компания баптаулары'))?></a>
	</div>

	<div class="tb_add">
		<form class="cl_box lc_set" method="post" autocomplete="off"><?=$form('range')?>
			<div class="cl_box_h"><div><i class="fal fa-layer-plus"></i> <?=$h($w('tb:Add tables'))?></div></div>
			<div class="lc_body">
				<div class="cl_small"><?=$h($w('tb:range_note'))?></div>
				<div class="tb_f">
					<label><?=$h($w('tb:From'))?><input type="number" name="from" class="cl_inp tb_inp tb_n" min="1" max="500" value="<?=($act ? '' : 1)?>" required></label>
					<label><?=$h($w('tb:To'))?><input type="number" name="to" class="cl_inp tb_inp tb_n" min="1" max="500" value="<?=($act ? '' : 10)?>" required></label>
					<label><?=$h($w('tb:Zone'))?><input type="text" name="zone" class="cl_inp tb_inp tb_z" maxlength="50" placeholder="<?=$h($w('tb:Zone ph'))?>"></label>
					<label><?=$h($w('tb:Seats'))?><input type="number" name="seats" class="cl_inp tb_inp tb_s" min="0" max="255"></label>
					<? if (count($branches) >= 2): ?><label><?=$h($w('tb:Branch'))?><?=$br_sel('branch_id', $f_branch)?></label><? endif ?>
					<button type="submit" class="cl_btn cl_btn_green tb_inp"><i class="fal fa-plus"></i> <?=$h($w('tb:Add'))?></button>
				</div>
			</div>
		</form>
		<form class="cl_box lc_set" method="post" autocomplete="off"><?=$form('one')?>
			<div class="cl_box_h"><div><i class="fal fa-plus"></i> <?=$h($w('tb:Add one'))?></div></div>
			<div class="lc_body">
				<div class="tb_f">
					<label><?=$h($w('tb:Name'))?><input type="text" name="name" class="cl_inp tb_inp tb_z" maxlength="30" placeholder="<?=$h($w('tb:Name ph'))?>" required></label>
					<label><?=$h($w('tb:Zone'))?><input type="text" name="zone" class="cl_inp tb_inp tb_z" maxlength="50" placeholder="<?=$h($w('tb:Zone ph'))?>"></label>
					<label><?=$h($w('tb:Seats'))?><input type="number" name="seats" class="cl_inp tb_inp tb_s" min="0" max="255"></label>
					<? if (count($branches) >= 2): ?><label><?=$h($w('tb:Branch'))?><?=$br_sel('branch_id', $f_branch)?></label><? endif ?>
					<button type="submit" class="cl_btn cl_btn_green tb_inp"><i class="fal fa-plus"></i> <?=$h($w('tb:Add'))?></button>
				</div>
			</div>
		</form>
	</div>

	<form class="cl_box lc_set" method="post" autocomplete="off"><?=$form('save')?>
		<div class="cl_box_h"><div><i class="fal fa-chair"></i> <?=$h($w('tb:Tables'))?> · <?=$h(str_replace('{n}', count($act), $w('tb:Count')))?></div>
			<? if ($qr_ok && $act): ?><a class="cmp_lnk" href="/qr/#tables"><?=$h($w('tb:Print QR'))?> <i class="far fa-angle-right"></i></a><? endif ?></div>
		<div class="lc_body" style="gap:0">
			<div class="cl_small" style="margin-bottom:6px"><?=$h($w('tb:note'))?><?=($qr_ok ? ' '.$h($w('tb:qr_note')) : '')?></div>
			<? if (!$act): ?><div class="cl_empty"><?=$h($w('tb:Empty'))?></div><? else: $rb = count($branches) >= 2; ?>
			<div class="tb_row tb_hd<?=($rb ? ' tb_rb' : '')?>"><span><?=$h($w('tb:Name'))?></span><span><?=$h($w('tb:Zone'))?></span><span><?=$h($w('tb:Seats'))?></span><span><?=$h($w('tb:Sort'))?></span><? if ($rb): ?><span><?=$h($w('tb:Branch'))?></span><? endif ?><span></span></div>
			<? foreach (tbl::zones($act) as $zn => $zl): ?>
				<? if ($zn !== ''): ?><div class="tb_zone"><?=$h($zn)?></div><? endif ?>
				<? foreach ($zl as $t): $id = (int)$t['id']; ?>
				<div class="tb_row<?=($rb ? ' tb_rb' : '')?>">
					<input type="text" name="t[<?=$id?>][name]" class="cl_inp tb_inp" maxlength="30" value="<?=$h($t['name'])?>" aria-label="<?=$h($w('tb:Name'))?>">
					<input type="text" name="t[<?=$id?>][zone]" class="cl_inp tb_inp" maxlength="50" value="<?=$h($t['zone'])?>" aria-label="<?=$h($w('tb:Zone'))?>">
					<input type="number" name="t[<?=$id?>][seats]" class="cl_inp tb_inp" min="0" max="255" value="<?=$h($t['seats'])?>" aria-label="<?=$h($w('tb:Seats'))?>">
					<input type="number" name="t[<?=$id?>][sort]" class="cl_inp tb_inp" value="<?=(int)$t['sort']?>" aria-label="<?=$h($w('tb:Sort'))?>">
					<? if ($rb): ?><?=str_replace('class="cl_inp tb_inp"', 'class="cl_inp tb_inp" aria-label="'.$h($w('tb:Branch')).'"', $br_sel('t['.$id.'][branch_id]', $t['branch_id']))?><? else: ?><input type="hidden" name="t[<?=$id?>][branch_id]" value="<?=(int)$t['branch_id']?>"><? endif ?>
					<button type="submit" name="arh" value="<?=$id?>" class="cl_btn cl_btn_light tb_x" title="<?=$h($w('tb:Archive'))?>"><i class="fal fa-archive"></i></button>
				</div>
				<? endforeach ?>
			<? endforeach ?>
			<? endif ?>
		</div>
		<? if ($act): ?><div class="lc_save"><button type="submit" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> <?=$h($w('tb:Save'))?></button></div><? endif ?>
	</form>

	<? if ($old): ?>
	<details class="tb_old">
		<summary><?=$h($w('tb:Archived'))?> (<?=count($old)?>)</summary>
		<? foreach ($old as $t): ?>
		<form method="post"><?=$form('restore')?><input type="hidden" name="id" value="<?=(int)$t['id']?>"><button type="submit" class="cl_btn cl_btn_light"><i class="fal fa-undo"></i> <?=$h($t['name'])?> · <?=$h($w('tb:Restore'))?></button></form>
		<? endforeach ?>
	</details>
	<? endif ?>

	<? endif ?>
</div>
<? include "../block/footer.php"; ?>
