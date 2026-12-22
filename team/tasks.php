<? include "../config/core.php";
	include_once "lib.php";
	include_once "att_lib.php";

	// Тапсырма (user 2026-12-22): жұмысшы программадан көріп, «Орындалды» деп белгілейді. Бір адамға, маманға не бәріне; бір рет, күн сайын не апта сайын.
	if (!$user_id) { header('location: /'); exit; }
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	mysqli_report(MYSQLI_REPORT_OFF);
	if ($cmp) { zpay::table(); zpay::tpl_table(); zpay::shift_table(); zpay::roles($cmp); att::tables(); }
	$can = $cmp ? zpay::shift_can($cmp, $user_id, @$user_right['positions_id']) : true;
	$boss = $can === true;
	if (!$boss && !$can) { header('location: /'); exit; }
	$see = function ($p) use ($can) { return $can === true || in_array($p, $can, true); };

	$roles = $cmp ? zpay::roles($cmp) : []; $people = $cmp ? att::people($cmp) : [];
	$today = att::bday(); $wd = ['', 'Дс', 'Сс', 'Ср', 'Бс', 'Жм', 'Сб', 'Жс']; $wdf = ['', 'дүйсенбі', 'сейсенбі', 'сәрсенбі', 'бейсенбі', 'жұма', 'сенбі', 'жексенбі'];
	$gd = (preg_match('/^20\d{2}-\d{2}-\d{2}$/', (string)@$_GET['gd']) && strtotime($_GET['gd']) && $_GET['gd'] <= $today) ? $_GET['gd'] : $today;
	$prev = date('Y-m-d', strtotime("$gd -1 day")); $next = $gd < $today ? date('Y-m-d', strtotime("$gd +1 day")) : '';
	$list = [];
	foreach ($cmp ? att::tasks($cmp, $gd) : [] as $t) {
		$p = $t['user_id'] ? ($people[(int)$t['user_id']]['pos'] ?? '') : (string)$t['pos'];
		if ($boss || $see($p) || (int)$t['ins_by'] == (int)$user_id) $list[] = $t;
	}
	$dn = 0; foreach ($list as $t) if ($t['d_uid']) $dn++;
	// алдағы бір реттік тапсырмалар
	$soon = [];
	$q = $cmp ? db::query("select * from company_staff_task where company_id = '$cmp' and arh = 0 and day > '$today' order by day, id limit 100") : false;
	while ($q && $t = mysqli_fetch_assoc($q)) { $p = $t['user_id'] ? ($people[(int)$t['user_id']]['pos'] ?? '') : (string)$t['pos']; if ($boss || $see($p) || (int)$t['ins_by'] == (int)$user_id) $soon[] = $t; }
	$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES); };
	$who = function ($t) use ($people, $roles) { return $t['user_id'] ? ($people[(int)$t['user_id']]['name'] ?? 'Жұмысшы') : ($t['pos'] ? ($roles[$t['pos']]['name'] ?? $t['pos']) : 'Бәріне'); };
	$rep = function ($t) use ($wdf) { return $t['rep'] == 'd' ? 'күн сайын' : ($t['rep'] == 'w' ? 'әр '.$wdf[(int)date('N', strtotime($t['day']))] : ''); };
	$nm = function ($uid) use ($people) { if (isset($people[(int)$uid])) return $people[(int)$uid]['name']; $u = fun::user((int)$uid); return $u ? trim((string)$u['name']) : ''; };

	$menu_name = 'zp';
	$page_name = 'Жалақы';
	$css = ['stats', 'opiu', 'clients', 'zp', 'team', 'att'];
	$js = ['st_pick', 'att'];
?>
<? include "../block/header.php"; ?>

<div class="bl_c att_page" data-csrf="<?=$_SESSION['csrf']?>">
	<? if (!$cmp): ?>
		<div class="cl_box"><div class="cl_empty">Алдымен жоғарыдан компанияны таңдаңыз</div></div>
	<? else: $zp_tab = 'tasks'; $zp_full = $boss; include "tabs.php"; ?>
	<div class="st_bar zp_bar" data-ajx-nav=".att_page">
		<div class="st_nav">
			<a class="st_nav_b" href="?gd=<?=$prev?>" aria-label="Алдыңғы күн"><i class="far fa-chevron-left"></i></a>
			<div class="st_nav_t" data-pick="1" data-mode="d" data-d="<?=$gd?>" data-today="<?=$today?>" data-url="?gd={d}"><?=date('d.m', strtotime($gd)).' '.$wd[(int)date('N', strtotime($gd))].($gd == $today ? ' · бүгін' : '')?></div>
			<? if ($next): ?><a class="st_nav_b" href="?gd=<?=$next?>" aria-label="Келесі күн"><i class="far fa-chevron-right"></i></a><? else: ?><span class="st_nav_b zp_nav_off"><i class="far fa-chevron-right"></i></span><? endif ?>
		</div>
		<div class="att_btns"><button type="button" class="cl_btn cl_btn_green att_tk_open"><i class="far fa-plus"></i> Тапсырма беру</button></div>
	</div>

	<div class="cl_box">
		<div class="cl_box_h"><div><i class="fal fa-tasks"></i> Орындалды <?=$dn?> / <?=count($list)?></div></div>
		<? if (!$list): ?><div class="cl_empty">Бұл күнге тапсырма жоқ</div><? endif ?>
		<? foreach ($list as $t): $lt = att::task_late($t, $gd); ?>
			<div class="att_tk<?=($t['d_uid'] ? ' att_tk_dn' : '')?>">
				<i class="<?=($t['d_uid'] ? 'fas fa-check-circle' : 'fal fa-circle')?>"></i>
				<div class="att_tk_t"><b><?=$h($t['title'])?></b><? if ($t['note'] !== ''): ?><span><?=nl2br($h($t['note']))?></span><? endif ?>
					<em><?=$h($who($t))?><?=($rep($t) ? ' · '.$rep($t) : '')?><?=($t['till'] !== '' ? ' · '.$h($t['till']).'-ге дейін' : '')?><?=($t['rep'] === '' && $t['day'] < $gd ? ' · '.date('d.m', strtotime($t['day'])).' берілген' : '')?></em>
					<? if ($t['d_note'] !== null && $t['d_note'] !== ''): ?><span class="att_tk_n">«<?=$h($t['d_note'])?>»</span><? endif ?></div>
				<div class="att_tk_s"><? if ($t['d_uid']): ?><span class="att_tg att_tg_g"><?=$h($nm($t['d_uid']))?>, <?=date('H:i', strtotime($t['d_dt']))?></span><? elseif ($lt): ?><span class="att_tg att_tg_r">Мерзімі өтті</span><? else: ?><span class="att_tg">Күтілуде</span><? endif ?></div>
				<button type="button" class="att_tk_x" data-id="<?=(int)$t['id']?>" data-rep="<?=$h($t['rep'])?>" title="Алып тастау"><i class="fal fa-archive"></i></button>
			</div>
		<? endforeach ?>
	</div>
	<? if ($soon && $gd == $today): ?>
	<div class="cl_box">
		<div class="cl_box_h"><div><i class="fal fa-calendar"></i> Алдағы тапсырмалар · <?=count($soon)?></div></div>
		<? foreach ($soon as $t): ?><div class="att_tk"><i class="fal fa-clock"></i><div class="att_tk_t"><b><?=$h($t['title'])?></b><em><?=date('d.m', strtotime($t['day']))?> · <?=$h($who($t))?><?=($rep($t) ? ' · '.$rep($t) : '')?></em></div><button type="button" class="att_tk_x" data-id="<?=(int)$t['id']?>" data-rep="<?=$h($t['rep'])?>" title="Алып тастау"><i class="fal fa-archive"></i></button></div><? endforeach ?>
	</div>
	<? endif ?>
	<? endif ?>
</div>

<? if ($cmp): ?>
	<div class="pop_bl pop_bl2 att_pop att_tk_pop">
		<div class="pop_bl_a att_close"></div>
		<div class="pop_bl_c">
			<div class="head_c"><h4>Тапсырма беру</h4><div class="btn btn_dd att_close"><i class="fal fa-times"></i></div></div>
			<div class="pop_bl_cl">
				<label class="att_lb">Не істеу керек<input type="text" class="form_txt att_tk_title" maxlength="200" placeholder="Мысалы: Витринаны сүрту"></label>
				<label class="att_lb">Толығырақ (міндетті емес)<textarea class="form_txt att_tk_note" maxlength="1000" rows="3"></textarea></label>
				<label class="att_lb">Кімге<select class="form_txt att_tk_who">
					<? if ($boss): ?><option value="">Бәріне (біреуі орындаса жеткілікті)</option><? endif ?>
					<optgroup label="Маман (біреуі орындаса жеткілікті)"><? foreach ($roles as $k => $r): if ((int)$r['arh'] || !$see($k)) continue; ?><option value="p:<?=$h($k)?>"><?=$h($r['name'])?></option><? endforeach ?></optgroup>
					<optgroup label="Бір адам"><? foreach ($people as $uid => $p): if (!$see($p['pos'])) continue; ?><option value="u:<?=$uid?>"><?=$h($p['name'])?><?=(isset($roles[$p['pos']]) ? ' · '.$h($roles[$p['pos']]['name']) : '')?></option><? endforeach ?></optgroup>
				</select></label>
				<div class="att_f2 att_f3">
					<label class="att_lb">Қайталау<select class="form_txt att_tk_rep"><option value="">Бір рет</option><option value="d">Күн сайын</option><option value="w">Апта сайын</option></select></label>
					<div class="att_lb">Күні<span class="att_tm att_dt"><input type="hidden" class="att_tk_day" value="<?=$today?>" data-min="<?=$today?>"><button type="button" class="att_tm_b att_tm_on"><?=date('d.m.Y', strtotime($today))?></button></span></div>
					<div class="att_lb">Нешеге дейін<?=att::tm('att_tk_till', '', 'Уақытсыз')?></div>
				</div>
			</div>
			<div class="att_ft"><button type="button" class="cl_btn cl_btn_green att_tk_save">Тапсырма беру</button></div>
		</div>
	</div>
<? endif ?>

<? include "../block/footer.php"; ?>
