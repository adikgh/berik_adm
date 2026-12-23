<? include "../config/core.php";
	include_once "lib.php";
	include_once "att_lib.php";
	include_once "tabel_lib.php";

	// Келу-кету (user 2026-12-22): жұмысшылар Berik POS программасында бетімен және локациясымен белгілейді, мұнда толық есебі шығады.
	// Күн — кім қашан келді/кетті, неше рет сыртқа шықты (жолды басса — уақыт бойынша журналы). Апта, Ай — әр адамның қосындысы.
	// Орындарды картадан белгілеу, бетті растау, баптау — тек Бастық; Админ / Шеф өз мамандарының есебін көреді.
	if (!$user_id) { header('location: /'); exit; }
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	mysqli_report(MYSQLI_REPORT_OFF);
	if ($cmp) { zpay::table(); zpay::tpl_table(); zpay::shift_table(); zpay::roles($cmp); att::tables(); tabel::tables(); }
	$can = $cmp ? zpay::shift_can($cmp, $user_id, @$user_right['positions_id']) : true;
	$boss = $can === true;
	if (!$boss && !$can) { header('location: /'); exit; }
	$see = function ($p) use ($can) { return $can === true || in_array($p, $can, true); };

	$roles = $cmp ? zpay::roles($cmp, true) : [];
	$today = att::bday();
	$m_names = ['', 'Қаңтар', 'Ақпан', 'Наурыз', 'Сәуір', 'Мамыр', 'Маусым', 'Шілде', 'Тамыз', 'Қыркүйек', 'Қазан', 'Қараша', 'Желтоқсан'];
	$wd = ['', 'Дс', 'Сс', 'Ср', 'Бс', 'Жм', 'Сб', 'Жс'];
	$gm = in_array(@$_GET['gm'], ['d', 'w', 'm'], true) ? $_GET['gm'] : 'd';
	$gd = (preg_match('/^20\d{2}-\d{2}-\d{2}$/', (string)@$_GET['gd']) && strtotime($_GET['gd']) && $_GET['gd'] <= $today) ? $_GET['gd'] : $today;
	[$from, $to] = zpay::range($gm, $gd);
	$title = $gm == 'd' ? date('d.m', strtotime($gd)).' '.$wd[(int)date('N', strtotime($gd))].($gd == $today ? ' · бүгін' : '') : zpay::period(['fmt' => $gm, 'd_from' => $from, 'd_to' => $to]);
	$prev = date('Y-m-d', strtotime("$from -1 day")); $next = $to < $today ? date('Y-m-d', strtotime("$to +1 day")) : '';
	$hm = function ($dt) { return $dt ? date('H:i', strtotime($dt)) : '—'; };

	$people = $cmp ? att::people($cmp) : [];
	$rows = []; $ids = [];
	$q = $cmp ? db::query("select * from company_staff_att where company_id = '$cmp' and day >= '$from' and day <= '$to' order by in_dt asc") : false;
	while ($q && $r = mysqli_fetch_assoc($q)) { if ($boss || $see($r['pos'])) { $rows[] = $r; $ids[] = (int)$r['id']; } }
	$evs = att::evs($ids);
	foreach ($rows as $i => $r) $rows[$i] += ['w' => att::away($r, $evs[(int)$r['id']] ?? []), 'late' => 0, 'm' => att::mins($r), 'miss' => att::miss($r)];
	// кешігу тек күннің бірінші келуіне есептеледі
	$seen = []; foreach ($rows as $i => $r) { $k = $r['user_id'].'|'.$r['day']; if (!isset($seen[$k])) { $seen[$k] = 1; $rows[$i]['late'] = att::late($cmp, $r); } }
	$places = $cmp ? att::places($cmp) : [];
	// қосынды: адам бойынша
	$sum = [];
	foreach ($rows as $r) {
		$u = (int)$r['user_id']; if (!isset($sum[$u])) $sum[$u] = ['name' => $r['name'], 'pos' => $r['pos'], 'days' => [], 'm' => 0, 'late_n' => 0, 'late' => 0, 'away' => 0, 'away_n' => 0, 'miss' => 0, 'why' => []];
		$s = &$sum[$u]; $s['days'][$r['day']] = 1; $s['m'] += $r['m']; $s['away'] += $r['w']['min']; $s['away_n'] += $r['w']['n'];
		foreach ($r['w']['why'] as $k => $x) { $s['why'][$k][0] = ($s['why'][$k][0] ?? 0) + $x[0]; $s['why'][$k][1] = ($s['why'][$k][1] ?? 0) + $x[1]; }
		if ($r['late']) { $s['late_n']++; $s['late'] += $r['late']; } if ($r['miss']) $s['miss']++; unset($s);
	}
	uasort($sum, function ($a, $b) { return $b['m'] <=> $a['m']; });

	$st = ['on' => 0, 'away' => 0, 'late' => 0, 'out' => 0];
	foreach ($rows as $r) { if ($r['late']) $st['late']++; if ($r['out_dt']) $st['out']++; elseif (!$r['miss']) { $st['on']++; if ($r['w']['now']) $st['away']++; } }
	$here = []; foreach ($rows as $r) $here[(int)$r['user_id']] = 1;
	$none = []; foreach ($people as $uid => $p) if (!isset($here[$uid]) && $see($p['pos'])) $none[$uid] = $p;

	$faces = []; $wait = [];
	$q = ($cmp && $boss) ? db::query("select user_id, st, photo, upd_dt from company_staff_face where company_id = '$cmp'") : false;
	while ($q && $r = mysqli_fetch_assoc($q)) { $faces[(int)$r['user_id']] = (int)$r['st']; if (!(int)$r['st'] && isset($people[(int)$r['user_id']])) $wait[] = $r; }
	$cfg = $cmp ? mysqli_fetch_assoc(db::query("select * from company_staff_cfg where company_id = '$cmp'")) : null;
	// Компания денсаулығы (Апта, Ай) мен жауап күткен өтініштер: программадағыдай (api/tabel.php)
	$hl = $cmp && $gm != 'd' ? tabel::health($cmp, array_filter($people, function ($p) use ($see) { return $see($p['pos']); }), $gm, $gd) : null;
	$reqs = $cmp && $boss ? tabel::req_list($cmp, 'st = 0') : [];
	$rq_n = ['off' => ['Демалыс күні', 'fa-calendar-day'], 'vac' => ['Отпуск', 'fa-sun'], 'sick' => ['Ауырып қалды', 'fa-heartbeat'], 'leave' => ['Сұранып жатыр', 'fa-walking'], 'fix' => ['Белгілеуді ұмытқан', 'fa-user-clock'], 'other' => ['Өтініш', 'fa-inbox']];

	$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES); };
	$whys = function ($w) use ($h) { $t = att::why_txt($w); return $t === '' ? '' : '<span class="tm_sub">'.$h($t).'</span>'; };
	$ev_n = ['in' => ['Келді', 'fa-sign-in', 'ok'], 'out' => ['Кетті', 'fa-sign-out', 'ok'],
		'geo_off' => ['Локация рұқсатын өшірді', 'fa-location-slash', 'bad'], 'geo_on' => ['Локация рұқсатын қосты', 'fa-location-arrow', 'ok'], 'fix' => ['Уақыты қолмен түзетілді', 'fa-pen', 'warn'],
		'bad_face' => ['Беті сәйкес келмеді', 'fa-user-times', 'bad'], 'bad_place' => ['Аймақтан тыс белгілемек болды', 'fa-map-marker-times', 'bad'], 'bad_gps' => ['Жалған локация анықталды', 'fa-exclamation-triangle', 'bad']];
	// сменаға кірмеген сәтсіз әрекеттер (күн көрінісінде)
	$bad = [];
	if ($cmp && $gm == 'd') {
		$q = db::query("select * from company_staff_att_ev where company_id = '$cmp' and kind in ('bad_face', 'bad_place', 'bad_gps') and dt >= '$gd 06:00:00' and dt < '".date('Y-m-d', strtotime("$gd +1 day"))." 06:00:00' order by dt desc limit 100");
		while ($q && $r = mysqli_fetch_assoc($q)) if (isset($people[(int)$r['user_id']]) && $see($people[(int)$r['user_id']]['pos'])) $bad[] = $r;
	}
	$tm = function ($c, $v, $ph, $at = '') { return att::tm($c, $v, $ph, $at); };

	// site setting
	$menu_name = 'zp';
	$page_name = 'Жалақы';
	$css = ['stats', 'opiu', 'clients', 'zp', 'team', 'att'];
	$js = ['st_pick', 'att', 'tabel'];
?>
<? include "../block/header.php"; ?>
<link rel="stylesheet" href="/assets/pl/leaflet/leaflet.css">

<div class="bl_c att_page" data-csrf="<?=$_SESSION['csrf']?>">
	<? if (!$cmp): ?>
		<div class="cl_box"><div class="cl_empty">Алдымен жоғарыдан компанияны таңдаңыз</div></div>
	<? else: $zp_tab = 'att'; $zp_full = $boss; include "tabs.php"; ?>

	<? if (!$places): ?>
		<div class="cl_box att_first">
			<i class="fal fa-map-marked-alt"></i>
			<div><b>Алдымен жұмыс орнын белгілеңіз</b><span>Жұмысшы программада «Келдім» батырмасын тек осы орынның ішінде баса алады.</span></div>
			<? if ($boss): ?><button type="button" class="cl_btn cl_btn_green att_pl_open"><i class="fal fa-plus"></i> Орын қосу</button><? endif ?>
		</div>
	<? endif ?>

	<? if ($wait): ?>
		<div class="cl_box att_wait">
			<div class="cl_box_h"><div><i class="fal fa-user-check"></i> Бетін растау · <?=count($wait)?><span class="zp_hsub">Суреттегі адам шынымен осы жұмысшы ма? Растаған соң сурет өшеді, тек салыстыруға арналған сандық үлгі қалады.</span></div></div>
			<div class="att_wait_l">
				<? foreach ($wait as $f): $p = $people[(int)$f['user_id']]; ?>
					<div class="att_wait_i" data-u="<?=(int)$f['user_id']?>">
						<? if ($f['photo']): ?><img src="data:image/jpeg;base64,<?=base64_encode($f['photo'])?>" alt=""><? endif ?>
						<div class="att_wait_t"><b><?=$h($p['name'])?></b><span class="tm_mut"><?=$h($roles[$p['pos']]['name'] ?? '')?></span></div>
						<div class="att_wait_b"><button type="button" class="cl_btn cl_btn_green att_face" data-a="face_ok">Растау</button><button type="button" class="cl_btn cl_btn_light att_face" data-a="face_del">Бұл ол емес</button></div>
					</div>
				<? endforeach ?>
			</div>
		</div>
	<? endif ?>

	<? if ($reqs): ?>
		<div class="cl_box att_rq">
			<div class="cl_box_h"><div><i class="fal fa-inbox"></i> Өтініштер · <?=count($reqs)?><span class="zp_hsub">Рұқсат берсеңіз, күндері кестеге өзі түседі, ұмытқан уақыты жазылады.</span></div></div>
			<? foreach ($reqs as $r): $p = $people[$r['u']] ?? null; if (!$p) continue; $dd = date('d.m', strtotime($r['day'])).($r['till'] > $r['day'] ? ' – '.date('d.m', strtotime($r['till'])) : ''); ?>
				<div class="att_rq_i" data-id="<?=$r['id']?>">
					<i class="fal <?=$rq_n[$r['kind']][1]?>"></i>
					<div class="att_rq_t"><b><?=$h($p['name'])?></b><span><?=$rq_n[$r['kind']][0]?> · <?=$dd?><?=($r['in'] !== '' ? ', '.$r['in'].'–'.$r['out'] : ($r['out'] !== '' ? ', '.$r['out'].'-ден' : ''))?></span><?=($r['note'] !== '' ? '<em>'.$h($r['note']).'</em>' : '')?></div>
					<div class="att_rq_b"><button type="button" class="cl_btn cl_btn_light att_rq_go" data-yes="">Жоқ</button><button type="button" class="cl_btn cl_btn_green att_rq_go" data-yes="1">Рұқсат</button></div>
				</div>
			<? endforeach ?>
		</div>
	<? endif ?>

	<div class="st_bar zp_bar" data-ajx-nav=".att_page">
		<div class="rnp_seg"><? foreach (['d' => 'Күн', 'w' => 'Апта', 'm' => 'Ай'] as $mk => $mn): ?><a class="rnp_seg_i<?=($gm == $mk ? ' rnp_seg_act' : '')?>" href="?gm=<?=$mk?>&gd=<?=$gd?>"><?=$mn?></a><? endforeach ?></div>
		<div class="st_nav">
			<a class="st_nav_b" href="?gm=<?=$gm?>&gd=<?=$prev?>" aria-label="Алдыңғы"><i class="far fa-chevron-left"></i></a>
			<div class="st_nav_t" data-pick="1" data-mode="<?=$gm?>" data-d="<?=$gd?>" data-today="<?=$today?>" data-url="?gm=<?=$gm?>&gd={d}"><?=$title?></div>
			<? if ($next): ?><a class="st_nav_b" href="?gm=<?=$gm?>&gd=<?=$next?>" aria-label="Келесі"><i class="far fa-chevron-right"></i></a><? else: ?><span class="st_nav_b zp_nav_off"><i class="far fa-chevron-right"></i></span><? endif ?>
		</div>
		<? if ($boss): ?><div class="att_btns">
			<button type="button" class="cl_btn cl_btn_light att_pl_open"><i class="fal fa-map-marker-alt"></i> Орындар<?=($places ? ' · '.count($places) : '')?></button>
			<button type="button" class="cl_btn cl_btn_light att_cf_open"><i class="fal fa-cog"></i> Баптау</button>
		</div><? endif ?>
	</div>

	<? if ($gm == 'd'): ?>
	<div class="att_st">
		<? if ($gd == $today): ?><div><b><?=$st['on']?></b><span>жұмыста</span></div>
		<div<?=($st['away'] ? ' class="att_st_w"' : '')?>><b><?=$st['away']?></b><span>қазір сыртта</span></div><? endif ?>
		<div><b><?=$st['out']?></b><span>кетті</span></div>
		<div<?=($st['late'] ? ' class="att_st_r"' : '')?>><b><?=$st['late']?></b><span>кешікті</span></div>
		<div><b><?=count($none)?></b><span>белгілемеді</span></div>
	</div>

	<div class="tm_box">
		<table class="tm_tb att_tb">
			<thead><tr><th>Аты</th><th>Маман</th><th>Келді</th><th>Кетті</th><th class="tm_r">Жұмыс уақыты</th><th class="tm_r">Сыртта болды</th><th>Күйі</th></tr></thead>
			<tbody>
			<? if (!$rows): ?><tr><td colspan="7" class="att_no">Бұл күні ешкім белгілемеген</td></tr><? endif ?>
			<? foreach ($rows as $r): $w = $r['w']; $el = $evs[(int)$r['id']] ?? []; ?>
				<tr class="tm_row att_row" data-id="<?=(int)$r['id']?>">
					<td><div class="tm_nm"><span class="tm_av"><?=$h(mb_strtoupper(mb_substr($r['name'], 0, 1)))?></span><b><?=$h($r['name'])?></b></div></td>
					<td><span class="tm_pos"><i class="fal <?=$h($roles[$r['pos']]['icon'] ?? 'fa-user')?>"></i> <?=$h($roles[$r['pos']]['name'] ?? '')?></span></td>
					<td data-l="Келді"><b><?=$hm($r['in_dt'])?></b><?=($r['late'] ? '<span class="att_red tm_sub">'.att::dur($r['late']).' кешікті</span>' : '')?></td>
					<td data-l="Кетті"><b><?=$hm($r['out_dt'])?></b><?=($r['out_dt'] && !$r['out_place'] && !$r['fix_by'] ? '<span class="att_red tm_sub">сыртта белгіледі</span>' : '')?></td>
					<td class="tm_r" data-l="Жұмыс уақыты"><?=($r['miss'] ? '—' : att::dur($r['m']))?></td>
					<td class="tm_r" data-l="Сыртта болды"><?=($w['n'] ? att::dur($w['min']).'<span class="tm_sub">'.$w['n'].' рет</span>'.$whys($w['why']) : '<span class="tm_mut">—</span>')?></td>
					<td><? if ($r['miss']): ?><span class="att_tg att_tg_r">Кетуін белгілемеген</span><? elseif ($r['out_dt']): ?><span class="att_tg">Кетті</span><? elseif ($w['now']): ?><span class="att_tg att_tg_w">Сыртта, <?=$hm($w['left'])?>-ден</span><? else: ?><span class="att_tg att_tg_g">Жұмыста</span><? endif ?><?=($w['off'] ? ' <span class="att_tg att_tg_r">Локациясы өшік</span>' : '')?></td>
				</tr>
				<tr class="att_det" data-for="<?=(int)$r['id']?>"><td colspan="7">
					<div class="att_log">
						<? $ol = array_column($w['outs'], null, 'id'); foreach ($el as $e): $n = $ev_n[$e['kind']] ?? [$e['kind'], 'fa-circle', '']; ?>
							<? // шығу мен қайту бір жолда: қашаннан қашанға дейін және қанша уақыт
							if (in_array($e['kind'], ['exit', 'brk', 'enter', 'brk_end'], true)): $o = $ol[(int)$e['id']] ?? null; if (!$o) continue; ?>
								<div class="att_log_i att_l_warn"><span><?=date('H:i', $o['from'])?></span><i class="fal fa-walking"></i><b><?=($o['to'] ? 'Шықты, '.date('H:i', $o['to']).' қайтты' : 'Шықты, әлі сыртта')?> · <?=att::dur(intdiv(($o['to'] ?: time()) - $o['from'], 60))?></b><em><?=(isset(att::WHY[$o['why']]) ? att::WHY[$o['why']] : '')?></em></div>
							<? continue; endif ?>
							<div class="att_log_i att_l_<?=$n[2]?>"><span><?=$hm($e['dt'])?></span><i class="fal <?=$n[1]?>"></i><b><?=$n[0]?></b><em><?=$h($places[(int)$e['place_id']]['name'] ?? '')?><?=($e['kind'] == 'out' && !$e['place_id'] ? 'орыннан '.(int)$e['dist'].' м қашықта' : '')?></em></div>
						<? endforeach ?>
					</div>
					<button type="button" class="cl_btn cl_btn_light tb_open" data-u="<?=(int)$r['user_id']?>" data-m="<?=substr($gd, 0, 7)?>"><i class="fal fa-calendar-alt"></i> Айлық табелі</button>
					<? if ($boss): ?><div class="att_fix" data-id="<?=(int)$r['id']?>">
						<div>Келді <?=$tm('att_fx_in', date('H:i', strtotime($r['in_dt'])), 'Қою')?></div>
						<div>Кетті <?=$tm('att_fx_out', $r['out_dt'] ? date('H:i', strtotime($r['out_dt'])) : '', 'Қою')?></div>
						<button type="button" class="cl_btn cl_btn_light att_fx_go">Уақытын түзету</button>
					</div><? endif ?>
				</td></tr>
			<? endforeach ?>
			</tbody>
		</table>
	</div>

	<? if ($bad): ?>
	<div class="cl_box att_bad">
		<div class="cl_box_h"><div><i class="fal fa-shield-alt"></i> Өтпеген әрекеттер · <?=count($bad)?></div></div>
		<div class="att_log"><? foreach ($bad as $e): $n = $ev_n[$e['kind']]; ?>
			<div class="att_log_i att_l_bad"><span><?=$hm($e['dt'])?></span><i class="fal <?=$n[1]?>"></i><b><?=$h($people[(int)$e['user_id']]['name'])?></b><em><?=$n[0]?><?=($e['kind'] == 'bad_place' ? ', '.(int)$e['dist'].' м қашықта' : '')?></em></div>
		<? endforeach ?></div>
	</div>
	<? endif ?>

	<? if ($none): ?>
	<div class="cl_box att_none">
		<div class="cl_box_h"><div><i class="fal fa-user-clock"></i> Белгілемегендер · <?=count($none)?></div></div>
		<div class="att_none_l"><? foreach ($none as $uid => $p): ?><span class="tb_open" data-u="<?=(int)$uid?>" data-m="<?=substr($gd, 0, 7)?>"><?=$h($p['name'])?><em><?=$h($roles[$p['pos']]['name'] ?? '')?><?=($boss ? (!isset($faces[$uid]) ? ' · беті тіркелмеген' : (!$faces[$uid] ? ' · беті расталмаған' : '')) : '')?></em></span><? endforeach ?></div>
	</div>
	<? endif ?>

	<? else: ?>
	<? if ($hl && $hl['score'] !== null): $hs = $hl['sum']; $hp = $hl['prev']['score']; $hd = $hp === null ? null : $hl['score'] - $hp; $hk = function ($p) { return $p >= 90 ? 'ok' : ($p >= 75 ? 'warn' : 'bad'); }; ?>
	<div class="cl_box att_hl">
		<div class="att_hl_a att_hl_<?=$hk($hl['score'])?>"><b><?=$hl['score']?>%</b><span>Компания денсаулығы</span><? if ($hd !== null): ?><em class="<?=($hd > 0 ? 'att_up' : ($hd < 0 ? 'att_dn' : ''))?>"><?=($hd > 0 ? '+' : ($hd < 0 ? '−' : '')).abs($hd)?>% алдыңғы <?=($gm == 'w' ? 'аптадан' : 'айдан')?></em><? endif ?></div>
		<div class="att_hl_s"><div><b><?=$hs['ok']?></b><span>уақытында</span></div><div class="att_st_w"><b><?=$hs['late']?></b><span>кешікті</span></div><div class="att_st_r"><b><?=$hs['miss']?></b><span>келмеді</span></div></div>
		<? if (count($hl['groups']) > 1): ?><div class="att_hl_g"><? foreach ($hl['groups'] as $g): ?><div><span><?=$h(zpay::pos_name($g['pos']))?><em><?=$g['people']?> адам</em></span><i><u class="att_hl_<?=$hk($g['p'])?>" style="width:<?=$g['p']?>%"></u></i><b><?=$g['p']?>%</b></div><? endforeach ?></div><? endif ?>
		<? if ($hl['no_start']): ?><div class="att_map_h">Смена басталу уақыты қойылмаған мамандарда кешігу саналмайды: <?=$h(implode(', ', $hl['no_start']))?>.</div><? endif ?>
	</div>
	<? $sc = array_column($hl['people'], null, 'id'); else: $sc = []; endif ?>
	<div class="tm_box">
		<table class="tm_tb att_tb">
			<thead><tr><th>Аты</th><th>Маман</th><th class="tm_r">Пайызы</th><th class="tm_r">Күн</th><th class="tm_r">Жұмыс уақыты</th><th class="tm_r">Орташа күніне</th><th class="tm_r">Кешікті</th><th class="tm_r">Сыртта болды</th><th class="tm_r">Кетуін белгілемеген</th></tr></thead>
			<tbody>
			<? if (!$sum): ?><tr><td colspan="9" class="att_no">Бұл кезеңде ешкім белгілемеген</td></tr><? endif ?>
			<? foreach ($sum as $su => $s): $nd = count($s['days']); $sp_ = $sc[$su] ?? null; ?>
				<tr class="tm_row tb_open" data-u="<?=(int)$su?>" data-m="<?=substr($from, 0, 7)?>">
					<td><div class="tm_nm"><span class="tm_av"><?=$h(mb_strtoupper(mb_substr($s['name'], 0, 1)))?></span><b><?=$h($s['name'])?></b></div></td>
					<td><span class="tm_pos"><i class="fal <?=$h($roles[$s['pos']]['icon'] ?? 'fa-user')?>"></i> <?=$h($roles[$s['pos']]['name'] ?? '')?></span></td>
					<td class="tm_r" data-l="Пайызы"><?=($sp_ ? '<b class="att_p_'.$hk($sp_['p']).'">'.$sp_['p'].'%</b>'.($sp_['miss'] ? '<span class="tm_sub">'.$sp_['miss'].' күн келмеді</span>' : '') : '<span class="tm_mut">—</span>')?></td>
					<td class="tm_r" data-l="Күн"><b><?=$nd?></b></td>
					<td class="tm_r" data-l="Жұмыс уақыты"><b><?=att::dur($s['m'])?></b></td>
					<td class="tm_r" data-l="Орташа күніне"><?=att::dur(intdiv($s['m'], max(1, $nd)))?></td>
					<td class="tm_r" data-l="Кешікті"><?=($s['late_n'] ? '<span class="att_red">'.$s['late_n'].' рет</span><span class="tm_sub">'.att::dur($s['late']).'</span>' : '<span class="tm_mut">—</span>')?></td>
					<td class="tm_r" data-l="Сыртта болды"><?=($s['away_n'] ? att::dur($s['away']).'<span class="tm_sub">'.$s['away_n'].' рет</span>'.$whys($s['why']) : '<span class="tm_mut">—</span>')?></td>
					<td class="tm_r" data-l="Кетуін белгілемеген"><?=($s['miss'] ? '<span class="att_red">'.$s['miss'].' рет</span>' : '<span class="tm_mut">—</span>')?></td>
				</tr>
			<? endforeach ?>
			</tbody>
		</table>
	</div>
	<? endif ?>
	<div class="tm_note">Орны тек смена ашық кезде бақыланады: «Келдім» мен «Кеттім» аралығы. Телефон орыннан шамамен 50 метр және одан алыс шыққанды локация мен қозғалыс датчигі арқылы өзі жазады, жұмысшы ештеңе баспайды, 1–3 минутқа дейін кешігуі мүмкін. Не үшін шыққанын (темекі, дүкен) телефон ажырата алмайды, есік алдына ғана шыққанды да байқамайды. Телефоны орнында қалса, шыққаны жазылмайды. Жұмысшы программаны мүлде жауып тастаса не интернеті болмаса, оқиғалар программаны қайта ашқанда түседі.</div>
	<? endif ?>
</div>

<? if ($cmp): ?>
	<!-- Адамның айлық табелі: assets/js/tabel.js -->
	<div class="pop_bl pop_bl2 att_pop tb_pop">
		<div class="pop_bl_a att_close"></div>
		<div class="pop_bl_c">
			<div class="head_c"><h4 class="tb_name"></h4><div class="btn btn_dd att_close"><i class="fal fa-times"></i></div></div>
			<div class="pop_bl_cl tb_c"></div>
		</div>
	</div>
<? endif ?>
<? if ($cmp && $boss): ?>
	<!-- Жұмыс орындары -->
	<div class="pop_bl pop_bl2 att_pop att_pl_pop">
		<div class="pop_bl_a att_close"></div>
		<div class="pop_bl_c">
			<div class="head_c"><h4>Жұмыс орындары</h4><div class="btn btn_dd att_close"><i class="fal fa-times"></i></div></div>
			<div class="pop_bl_cl">
				<div class="att_pl_l"><? if ($places): foreach ($places as $p): ?><div class="att_pl_i" data-p="<?=$h(json_encode($p, JSON_UNESCAPED_UNICODE))?>"><b><?=$h($p['name'])?></b><span><?=(int)$p['radius']?> м</span></div><? endforeach ?><div class="att_pl_i att_pl_new"><i class="far fa-plus"></i><b>Жаңа орын</b></div><? endif ?></div>
				<div class="att_lb">Картадан іздеу
					<div class="att_sr"><i class="far fa-search"></i><input type="text" class="att_sr_q" placeholder="Мекенжай, ғимарат не 2GIS сілтемесі" autocomplete="off"><button type="button" class="att_sr_go">Іздеу</button></div>
					<div class="att_sr_l"></div>
				</div>
				<div class="att_mapw"><div class="att_map"></div><button type="button" class="att_pl_me"><i class="fal fa-location-arrow"></i> Мен тұрған жер</button></div>
				<div class="att_map_h">Есік тұрған жерді картадан басыңыз не белгіні сүйреңіз.</div>
				<label class="att_lb">Орынның атауы<input type="text" class="form_txt att_pl_name" maxlength="80" placeholder="Мысалы: Негізгі точка"></label>
				<div class="att_lb att_rw"><span>Аймақ радиусы</span><b class="att_r_t"><?=att::R_MIN?> м</b></div>
				<input type="range" class="att_r" min="<?=att::R_MIN?>" max="500" step="10" value="<?=att::R_MIN?>" aria-label="Аймақ радиусы">
				<div class="att_r_l"><span><?=att::R_MIN?> м</span><span>500 м</span></div>
				<div class="att_map_h">Үй ішінде телефон орнын бірнеше ондаған метрге қате көрсетуі мүмкін, сондықтан «Келдім» тексергенде 50 метрге дейін жеңілдік беріледі. Сыртқа шыққанын iPhone шамамен 50 метр алыстағанда біледі.</div>
			</div>
			<div class="att_ft"><button type="button" class="cl_btn cl_btn_light att_pl_del">Архивке</button><button type="button" class="cl_btn cl_btn_green att_pl_save">Сақтау</button></div>
		</div>
	</div>
	<!-- Баптау -->
	<div class="pop_bl pop_bl2 att_pop att_cf_pop">
		<div class="pop_bl_a att_close"></div>
		<div class="pop_bl_c">
			<div class="head_c"><h4>Келу-кету баптауы</h4><div class="btn btn_dd att_close"><i class="fal fa-times"></i></div></div>
			<div class="pop_bl_cl">
				<label class="att_cf_sw"><span><b>Келгенін Сменаға өзі белгілеу</b>«Келдім» басқан адам Смена бетінде белгіленіп, күндік ставкасы жалақыға өзі жазылады</span><span class="zp_sw"><input type="checkbox" class="att_cf_shift"<?=($cfg && (int)$cfg['att_shift'] ? ' checked' : '')?>><i></i></span></label>
				<div class="att_h">Смена басталуы</div>
				<div class="att_map_h">Осы уақыттан <?=att::LATE_MIN?> минуттан артық кейін келсе, «кешікті» деп шығады. Уақыты қойылмаса, кешігу саналмайды.</div>
				<div class="att_cf_r att_cf_all"><i class="fal fa-users"></i><span>Бәріне бірдей</span><?=$tm('att_cf_a', '', 'Қою')?></div>
				<? foreach ($roles as $k => $r): if ((int)$r['arh']) continue; ?><div class="att_cf_r"><i class="fal <?=$h($r['icon'])?>"></i><span><?=$h($r['name'])?></span><?=$tm('att_cf_t', att::hm(@$r['start_t']), 'Қою', 'data-id="'.(int)$r['id'].'"')?></div><? endforeach ?>
				<div class="att_h">Сағаттық жалақы</div>
				<div class="att_map_h">Жалақысы «Сағаттық» адамға «Келдім» мен «Кеттім» аралығы сағатқа шағылып, күн сайын өзі жазылады.</div>
				<div class="att_cf_r"><i class="fal fa-stopwatch"></i><span>Артық сағат ×1.5<em>Күніне осынша сағаттан асса. 0 болса, өшік</em></span><input type="text" class="form_txt att_cf_ot" inputmode="decimal" maxlength="4" value="<?=rtrim(rtrim((string)($cfg['h_ot'] ?? '0'), '0'), '.') ?: '0'?>"></div>
				<? foreach (['h_night' => ['fa-moon', 'Түнгі сағат ×1.5', '22:00 – 06:00 аралығы'], 'h_away' => ['fa-walking', 'Сыртта жүрген уақытты шегеру', 'Жұмыс орнынан шығып кеткені төленбейді'], 'h_early' => ['fa-history', 'Сменадан ерте келгенін санамау', 'Уақыт смена басталғаннан есептеледі']] as $k => $x): ?>
				<label class="att_cf_r"><i class="fal <?=$x[0]?>"></i><span><?=$x[1]?><em><?=$x[2]?></em></span><span class="zp_sw"><input type="checkbox" class="att_cf_h" data-k="<?=$k?>"<?=($cfg && (int)@$cfg[$k] ? ' checked' : '')?>><i></i></span></label>
				<? endforeach ?>
				<div class="att_h">Тіркелген беттер</div>
				<? $nf = 0; foreach ($people as $uid => $p) if (isset($faces[$uid])): $nf++; ?><div class="att_cf_r"><i class="fal fa-user"></i><span><?=$h($p['name'])?><em><?=($faces[$uid] ? 'расталған' : 'растауды күтіп тұр')?></em></span><button type="button" class="att_tm_b att_face" data-a="face_del" data-u="<?=$uid?>">Өшіру</button></div><? endif ?>
				<? if (!$nf): ?><div class="att_map_h">Әзірге жоқ. Жұмысшы программаға бірінші рет кіргенде бетін өзі тіркейді.</div><? endif ?>
			</div>
			<div class="att_ft"><button type="button" class="cl_btn cl_btn_green att_cf_save">Сақтау</button></div>
		</div>
	</div>
	<script src="/assets/pl/leaflet/leaflet.js"></script>
<? endif ?>

<? include "../block/footer.php"; ?>
