<? include "../config/core.php";
	include_once "lib.php";

	// Жұмысшылар — бір толық тізім (2026-12-20, user: «Команда» мен «Жұмысшылар» біріктіріп, поп-ап арқылы өзгерту).
	// Әр жол — жұмысшы: аты, лауазымы, ставкасы, «ЗП беріледі» (company_staff_pay_tpl). Жүйеге кіретін болса — телефоны, рөлі,
	// точкасы, PIN/құпиясөз (company_staff + user, tpl.user_id арқылы байланысады). Жүйеге кіру бөлігін тек басшылық (1, 2) өзгертеді.
	if (!$user_id) { header('location: /'); exit(); }
	$can_edit = in_array(@$user_right['positions_id'], [1, 2]);
	$can_zp = @$user_right['positions_id'] != 3;
	$cmp = (int)$company;
	mysqli_report(MYSQLI_REPORT_OFF);
	if ($cmp) { zpay::table(); zpay::tpl_table(); }
	// Жұмысшылар тізімі мен ставкалар — тек Бастыққа; Админ / Шеф / Раздача тек Сменаны көреді (user 2026-12-20)
	if ($cmp && zpay::shift_can($cmp, $user_id, @$user_right['positions_id']) !== true) { header('location: /team/zp.php'); exit(); }
	if ($cmp) zpay::role_fill($cmp);
	$wpos = zpay::w_pos();
	$pos_ord = array_flip(array_keys($wpos));
	// мамандар тізімінен (компанияның шаблоны, user 2026-12-21)
	$roles = $cmp ? zpay::roles($cmp) : zpay::roles(0);
	$pos_icon = []; $pos_short = []; foreach ($roles as $rk0 => $rv) { $pos_icon[$rk0] = $rv['icon']; $pos_short[$rk0] = $rv['name']; }
	$wpos_on = zpay::w_pos_on($cmp);

	// жүйедегі рөлдер (құрушы шықпайды), рет шкала бойынша
	$db_kz = [2 => 'Директор', 3 => 'Басқарушы', 7 => 'Маркетолог', 4 => 'Менеджер', 5 => 'Кассир', 8 => 'Раздача', 9 => 'Аспазшы', 6 => 'Курьер', 10 => 'Поставщик'];
	$have = []; $pq = db::query("select id from company_staff_positions where id != 1");
	while ($pq && $p = mysqli_fetch_assoc($pq)) $have[(int)$p['id']] = 1;
	foreach ($db_kz as $pid => $n) if (!isset($have[$pid])) unset($db_kz[$pid]);

	$branches = [];
	$bq = db::query("select * from company_branch where company_id = '$cmp' order by number asc");
	while ($bq && $b = mysqli_fetch_assoc($bq)) $branches[$b['id']] = $b;

	qa_chef_col(); // «Шеф-повар» белгісі (config/qa.php)
	// жүйеге кіретіндер
	$staff = [];
	$sq = db::query("select s.id staff_id, s.positions_id, s.branch_id, ".(sch::col('company_staff', 'chef') ? 's.chef' : '0 chef').", u.id uid, u.name, u.surname, u.phone,
		(select count(*) from company_staff s2 where s2.user_id = s.user_id and s2.company_id is not null and s2.company_id != s.company_id and s2.archive = 0) other_cnt,
		(select count(*) from company_staff s3 where s3.user_id = s.user_id and s3.company_id is not null and s3.company_id != s.company_id and s3.archive = 0 and s3.positions_id != 1) role_fix
		from company_staff s inner join user u on u.id = s.user_id
		where s.company_id = '$cmp' and s.positions_id != 1 and IFNULL(s.archive, 0) = 0 order by u.name asc");
	while ($sq && $r = mysqli_fetch_assoc($sq)) $staff[(int)$r['uid']] = $r;
	// аты-жөні, нөмірі, құпиясөзі өзгертілмейтін адам: басқа компанияда да жұмыс істейді, не Директор (оны тек Создатель өзгертеді). team/get.php-да да тексеріледі
	$lock = function ($r) use ($user_right, $user_id) { return !empty($r['other_cnt']) || ($r['positions_id'] == 2 && @$user_right['positions_id'] != 1 && $r['uid'] != $user_id); };

	// жалақы тізімі; байланбаған жүйе адамы аты бойынша бір рет өзі байланады
	$tpl = $cmp ? zpay::tpl_get($cmp, true) : [];
	$linked = []; foreach ($tpl as $t) if (!empty($t['user_id']) && empty($t['arh'])) $linked[(int)$t['user_id']] = 1;
	$first = function ($n) { return mb_strtolower(explode(' ', zpay::clean_name($n))[0]); };
	$fcnt = []; foreach ($staff as $s) $fcnt[$first($s['name'])] = ($fcnt[$first($s['name'])] ?? 0) + 1;
	foreach ($staff as $uid => $s) {
		if (isset($linked[$uid])) continue;
		$cand = [mb_strtolower(trim($s['name'])), mb_strtolower(trim($s['name'].' '.$s['surname']))];
		if ($fcnt[$first($s['name'])] == 1) $cand[] = $first($s['name']); // «Қасым» ↔ «Қасым Секербеков»: аты бір ғана адамда болса
		$hit = [];
		foreach ($tpl as $i => $t) if (empty($t['user_id']) && empty($t['arh']) && in_array(mb_strtolower($t['name']), $cand, true)) $hit[] = $i;
		if (count($hit) == 1) { $tpl[$hit[0]]['user_id'] = $uid; $linked[$uid] = 1; db::query("update company_staff_pay_tpl set user_id = '$uid' where id = '".(int)$tpl[$hit[0]]['id']."'"); }
	}

	$rows = []; $arh = [];
	foreach ($tpl as $t) {
		if (!empty($t['arh'])) { $arh[] = $t; continue; }
		$s = !empty($t['user_id']) ? ($staff[(int)$t['user_id']] ?? null) : null;
		$rows[] = ['tid' => (int)$t['id'], 'name' => $t['name'], 'k' => $t['pos'], 'fmt' => @$t['fmt'] ?: 'd', 'amount' => (int)$t['amount'],
			'zp' => (!isset($t['zp']) || (int)$t['zp']) && zpay::pos_rk($t['pos']) !== '', 'srt' => (int)$t['sort'], 's' => $s];
	}
	foreach ($staff as $uid => $s) if (!isset($linked[$uid]))
		$rows[] = ['tid' => 0, 'name' => trim($s['name'].' '.$s['surname']), 'k' => zpay::db_pos($s['positions_id']), 'fmt' => 'd', 'amount' => 0, 'zp' => false, 'srt' => 100000, 's' => $s];
	usort($rows, function ($a, $b) use ($pos_ord) { return [$pos_ord[$a['k']] ?? 99, $a['srt'], mb_strtolower($a['name'])] <=> [$pos_ord[$b['k']] ?? 99, $b['srt'], mb_strtolower($b['name'])]; });
	$by_k = []; $n_zp = 0; $day_sum = 0;
	foreach ($rows as $r) { $by_k[$r['k']] = ($by_k[$r['k']] ?? 0) + 1; if ($r['zp']) { $n_zp++; if ($r['fmt'] == 'd') $day_sum += $r['amount']; } }

	// осы айда есептелгені (аты бойынша)
	$m_start = date('Y-m-01', time() - 6 * 3600); $m_end = date('Y-m-d', strtotime("$m_start +1 month"));
	$acc = [];
	$q = $cmp ? db::query("select name, d_from, d_to, amount from company_staff_pay where company_id = '$cmp' and name is not null and amount > 0 and d_from < '$m_end' and d_to >= '$m_start'") : false;
	while ($q && $r = mysqli_fetch_assoc($q)) {
		$p = 0; foreach (zpay::split($r['d_from'], $r['d_to'], $r['amount']) as $d => $v) if ($d >= $m_start && $d < $m_end) $p += $v;
		$acc[mb_strtolower($r['name'])] = ($acc[mb_strtolower($r['name'])] ?? 0) + $p;
	}
	$sp = function ($v) { return number_format((int)$v, 0, '', ' ').' ₸'; };
	$ph = function ($p) { $p = preg_replace('/\D/', '', (string)$p); return strlen($p) == 10 ? '8 ('.substr($p, 0, 3).') '.substr($p, 3, 3).'-'.substr($p, 6, 2).'-'.substr($p, 8, 2) : $p; };

	// site setting
	$menu_name = 'team';
	$page_name = 'Жұмысшылар';
	$page_key = 'Staff';
	$css = ['opiu', 'zp', 'team'];
	$js = ['team'];
?>
<? include "../block/header.php"; ?>

	<div class="bl_c">
		<div class="tm_c">
			<? if (!$cmp): ?>
				<div class="ds_nr"><i class="fal fa-users"></i><p>Алдымен жоғарыдан компанияны таңдаңыз</p></div>
			<? else: $zp_tab = 'team'; $zp_cnt = count($rows); include "tabs.php"; ?>

			<div class="tm_top">
				<div class="tm_top_t">
					<h2>Жұмысшылар · <?=count($rows)?></h2>
					<div class="tm_top_s"><?=$n_zp?> адамға ЗП беріледі · бір күнге <?=$sp($day_sum)?> · <a href="/team/zp.php?t=zp">ЗП жазу <i class="fal fa-arrow-right"></i></a></div>
				</div>
				<div class="tm_top_b">
					<? if ($can_edit): ?><div class="btn btn_cl tm_rl_pop"><i class="fal fa-id-badge"></i><span>Мамандар</span></div><? endif ?>
					<? if ($can_zp): ?><div class="btn btn_cl tm_add_pop"><i class="fal fa-user-plus"></i><span>Жұмысшы қосу</span></div><? endif ?>
				</div>
			</div>

			<? if (!$rows): ?>
				<div class="ds_nr"><i class="fal fa-users"></i><p>Жұмысшы әлі жоқ</p></div>
			<? else: ?>
			<div class="tm_bar">
				<div class="tm_f">
					<div class="tm_f_i tm_f_act" data-k="">Барлығы <b><?=count($rows)?></b></div>
					<? foreach ($wpos as $k => $pv): if (empty($by_k[$k])) continue; ?><div class="tm_f_i" data-k="<?=$k?>"><?=$pos_short[$k]?> <b><?=$by_k[$k]?></b></div><? endforeach ?>
				</div>
				<label class="tm_q"><i class="fal fa-search"></i><input type="search" class="tm_q_in" placeholder="Аты не телефоны"></label>
			</div>

			<div class="tm_box">
				<table class="tm_tb">
					<thead><tr><th class="tm_n">№</th><th>Аты</th><th>Лауазымы</th><th>Телефон</th><th>Жүйеге кіру</th><th class="tm_r">Ставка</th><th class="tm_cz">ЗП</th><th class="tm_r">Осы айда</th><th></th></tr></thead>
					<tbody>
					<? foreach ($rows as $i => $r): $s = $r['s'];
						$d = ['tid' => $r['tid'], 'sid' => $s ? (int)$s['staff_id'] : 0, 'name' => $s ? $s['name'] : $r['name'], 'surname' => $s ? (string)$s['surname'] : '',
							'k' => $r['k'], 'fmt' => $r['fmt'], 'amount' => $r['amount'], 'zp' => $r['zp'] ? 1 : 0, 'acc' => $s ? 1 : 0, 'phone' => $s ? (string)$s['phone'] : '',
							'dbpos' => $s ? (int)$s['positions_id'] : 0, 'chef' => $s ? (int)$s['chef'] : 0, 'branch' => $s ? (int)$s['branch_id'] : 0, 'lock' => $s && $lock($s) ? 1 : 0, 'fix' => $s && $s['role_fix'] ? 1 : 0, 'new' => $r['tid'] ? 0 : 1]; ?>
						<tr class="tm_row" data-k="<?=$r['k']?>" data-q="<?=htmlspecialchars(mb_strtolower($r['name'].' '.($s ? $s['phone'] : '')))?>" data-w="<?=htmlspecialchars(json_encode($d, JSON_UNESCAPED_UNICODE))?>">
							<td class="tm_n"><?=$i + 1?></td>
							<td><div class="tm_nm"><span class="tm_av"><?=mb_strtoupper(mb_substr($r['name'], 0, 1))?></span><b><?=htmlspecialchars($r['name'])?></b></div></td>
							<td><span class="tm_pos"><i class="fal <?=($pos_icon[$r['k']] ?? 'fa-user')?>"></i> <?=$pos_short[$r['k']] ?? $r['k']?></span><? if ($s && qa_chef($s)): ?><span class="tm_chef"><i class="fal fa-hat-chef"></i> Шеф</span><? endif ?></td>
							<td class="tm_mut"><?=($s && $s['phone'] ? $ph($s['phone']) : '—')?></td>
							<td><?=($s ? '<span class="tm_acc"><i class="fal fa-check-circle"></i> '.($db_kz[(int)$s['positions_id']] ?? 'иә').(($s['branch_id'] && isset($branches[$s['branch_id']])) ? ' · '.htmlspecialchars($branches[$s['branch_id']]['name']) : '').'</span>'.(isset($wpos_on[$r['k']]) && zpay::pos_db($r['k']) != (int)$s['positions_id'] ? '<span class="tm_dif" title="Жүйедегі рөлі лауазымынан өзгеше">лауазымы: '.htmlspecialchars($pos_short[$r['k']]).'</span>' : '') : '<span class="tm_mut">жоқ</span>')?></td>
							<td class="tm_r"><?=(zpay::pos_rk($r['k']) === '' ? '<span class="tm_mut">'.($r['k'] == 'courier' ? 'факт' : '—').'</span>' : ($r['amount'] ? $sp($r['amount']).'<span class="tm_sub">'.mb_strtolower(zpay::$fmts[$r['fmt']]).'</span>' : '<span class="tm_mut">—</span>'))?></td>
							<td class="tm_cz"><?=($r['zp'] ? '<i class="fal fa-check tm_yes" title="ЗП беріледі"></i>' : '<span class="tm_mut">—</span>')?></td>
							<td class="tm_r"><?=(!empty($acc[mb_strtolower($r['name'])]) ? $sp($acc[mb_strtolower($r['name'])]) : '<span class="tm_mut">—</span>')?></td>
							<td class="tm_r"><? if ($can_zp): ?><div class="ctg_b tm_edit" title="Өзгерту"><i class="fal fa-pen"></i></div><? endif ?></td>
						</tr>
					<? endforeach ?>
					</tbody>
				</table>
				<div class="tm_empty_q">Ешкім табылмады</div>
			</div>
			<div class="tm_note">Жолды басса — өзгерту терезесі ашылады. «ЗП» белгісі барлар «ЗП жазу» кестесі мен сменада шығады. Курьерге жалақы фактімен есептеледі, поставщикке жазылмайды. «Жүйеге кіру» — админге, кассаға не курьер қосымшасына логинмен кіретіндер.</div>
			<? endif ?>

			<? if ($arh && $can_zp): ?>
			<details class="tm_arh">
				<summary><i class="fal fa-archive"></i> Архив · <?=count($arh)?></summary>
				<? foreach ($arh as $t): ?>
					<div class="tm_arh_i" data-tid="<?=(int)$t['id']?>"><b><?=htmlspecialchars($t['name'])?></b><span class="tm_mut"><?=$pos_short[$t['pos']] ?? ''?></span><div class="btn btn_dd tm_back_arh"><i class="fal fa-undo"></i> Қайтару</div></div>
				<? endforeach ?>
			</details>
			<? endif ?>

			<? endif ?>
		</div>
	</div>

	<? if ($cmp && $can_zp): ?>
	<!-- қосу / өзгерту -->
	<div class="pop_bl pop_bl2 tm_block">
		<div class="pop_bl_a tm_back"></div>
		<div class="pop_bl_c">
			<div class="head_c">
				<h4 class="tm_title">Жұмысшы қосу</h4>
				<div class="btn btn_dd tm_back"><i class="fal fa-times"></i></div>
			</div>
			<div class="pop_bl_cl">
				<div class="form_c">
					<div class="tm_2">
						<div class="form_im tm_nm_box">
							<div class="form_span">Аты:</div>
							<input type="text" class="form_txt tm_in_name" placeholder="Мысалы: Қасым">
							<i class="fal fa-user form_icon"></i>
						</div>
						<div class="form_im tm_nm_box">
							<div class="form_span">Тегі:</div>
							<input type="text" class="form_txt tm_in_surname" placeholder="Міндетті емес">
							<i class="fal fa-user form_icon"></i>
						</div>
					</div>
					<div class="form_im">
						<div class="form_span">Лауазымы:</div>
						<div class="tm_chips tm_in_k">
							<? foreach ($wpos_on as $k => $pv): ?><div class="tm_chip" data-val="<?=$k?>" data-pay="<?=(zpay::pos_rk($k) !== '' ? 1 : 0)?>" data-db="<?=zpay::pos_db($k)?>"><i class="fal <?=$pos_icon[$k]?>"></i> <?=$pos_short[$k]?></div><? endforeach ?>
						</div>
						<? $sys_map = []; foreach (zpay::$sys_names as $si => $sn) $sys_map[$si] = zpay::sys_site($si) + ['r' => $sn]; ?>
						<div class="tm_sysl" data-sys="<?=htmlspecialchars(json_encode($sys_map, JSON_UNESCAPED_UNICODE))?>"><i class="fal fa-sign-in"></i> Жүйеге кірсе: <a class="tm_sysl_a" href="#" target="_blank" rel="noopener"></a><span class="tm_mut tm_sysl_r"></span></div>
						<div class="tm_sysd" hidden><span></span> <a href="#" class="tm_sysd_a"></a></div>
					</div>

					<div class="tm_sec tm_pay_sec">
						<div class="tm_sec_h"><i class="fal fa-wallet"></i> Жалақы</div>
						<div class="tm_2">
							<div class="form_im">
								<div class="form_span">Төлем түрі:</div>
								<div class="tm_chips tm_in_fmt"><? foreach (zpay::$fmts as $fk => $fn): ?><div class="tm_chip tm_chip_s" data-val="<?=$fk?>"><?=$fn?></div><? endforeach ?></div>
							</div>
							<div class="form_im">
								<div class="form_span">Ставка (₸):</div>
								<input type="number" min="0" step="1" class="form_txt tm_in_amount" placeholder="13000">
								<i class="fal fa-tenge form_icon"></i>
							</div>
						</div>
						<label class="tm_tg"><span class="zp_sw"><input type="checkbox" class="tm_in_zp"><i></i></span><span><b>ЗП беріледі (учет)</b><br>Қосулы болса, «ЗП жазу» кестесі мен сменада шығады</span></label>
					</div>
					<div class="tm_sec tm_fact_note">Курьерге жалақы тапсырыстардан фактімен есептеледі, поставщикке жалақы жазылмайды.</div>

					<? if ($can_edit): ?>
					<div class="tm_sec">
						<label class="tm_tg"><span class="zp_sw"><input type="checkbox" class="tm_in_acc"><i></i></span><span><b>Жүйеге кіреді</b><br>Админге, кассаға не курьер қосымшасына логинмен кіреді</span></label>
						<div class="tm_acc_box">
							<div class="form_im">
								<div class="form_span">Телефон:</div>
								<input type="tel" class="form_txt fr_phone tm_in_phone" data-lenght="11" placeholder="8 (700) 000-00-00">
								<i class="fal fa-phone form_icon"></i>
							</div>
							<div class="tm_hint"></div>
							<!-- жүйедегі рөлі бөлек таңдалмайды (user 2026-12-21 «біріктір»): жоғарыдағы Лауазымынан қойылады -->
							<? if ($branches): ?>
								<div class="form_im">
									<div class="form_span">Точка:</div>
									<div class="tm_chips tm_in_branch">
										<div class="tm_chip tm_chip_s" data-val="0">Барлық точка</div>
										<? foreach ($branches as $bid => $b): ?><div class="tm_chip tm_chip_s" data-val="<?=$bid?>"><?=htmlspecialchars($b['name'])?></div><? endforeach ?>
									</div>
								</div>
							<? endif ?>
							<div class="form_im tm_code_box">
								<div class="form_span">Кассаға кіру PIN (4 сан):</div>
								<input type="tel" class="form_txt fr_code tm_in_code" maxlength="4" placeholder="Өзгертпесеңіз бос қалдырыңыз">
								<i class="fal fa-key form_icon"></i>
							</div>
							<label class="tm_tg tm_chef_box"><span class="zp_sw"><input type="checkbox" class="tm_in_chef"><i></i></span><span><b>Шеф-повар</b><br>Накладнойды фотомен қосады, келген тауарды түгелдейді. Басқа поварларға ол шықпайды</span></label>
							<div class="form_im tm_pass_box">
								<div class="form_span">Жүйеге кіру құпиясөзі:</div>
								<input type="text" class="form_txt tm_in_pass" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" placeholder="Өзгертпесеңіз бос қалдырыңыз">
								<i class="fal fa-lock form_icon"></i>
							</div>
						</div>
						<div class="tm_acc_off">Жүйеге кіру алынады: логинмен кіре алмайды (жалақы тарихы сақталады).</div>
					</div>
					<? endif ?>
				</div>
				<div class="form_c tm_foot">
					<div class="btn btn_dd tm_arh_btn"><i class="fal fa-archive"></i><span>Архивке</span></div>
					<div class="btn tm_save ctg_save"><i class="far fa-check"></i><span>Сақтау</span></div>
				</div>
			</div>
		</div>
	</div>
	<? endif ?>

	<? if ($cmp && $can_edit): $rl_cnt = []; foreach ($tpl as $t) if (empty($t['arh'])) $rl_cnt[$t['pos']] = ($rl_cnt[$t['pos']] ?? 0) + 1; ?>
	<!-- Мамандар: жүйенің стандарт тізімі компанияға көшірілген, өз маманын қосады (user 2026-12-21) -->
	<div class="pop_bl pop_bl2 tm_rl_block">
		<div class="pop_bl_a tm_rl_back"></div>
		<div class="pop_bl_c">
			<div class="head_c">
				<h4><i class="fal fa-id-badge"></i> Мамандар</h4>
				<div class="btn btn_dd tm_rl_back"><i class="fal fa-times"></i></div>
			</div>
			<div class="pop_bl_cl">
				<div class="tm_rl_note">Бұл жүйенің стандарт тізімі. Керек болса өз маманыңызды қосыңыз. «ОПиУ түрі» — жалақысы ОПиУ-дың қай жолына түседі. «Жүйеге кіреді» — бұл маман логинмен қай жерге кіреді (админ, касса, курьер, раздача, кухня); жұмысшыға бөлек рөл таңдалмайды, маманнан өзі қойылады. «Смена» белгісі барлар Смена бетінде өз тобы болып шығады.</div>
				<div class="tm_rl_l">
					<div class="tm_rl_h"><span></span><span>Аты</span><span>ОПиУ түрі</span><span>Жүйеге кіреді</span><span>Смена</span><span></span></div>
					<? $rl_on = array_filter($roles, function ($r) { return !(int)$r['arh']; }); $rl_off = array_filter($roles, function ($r) { return (int)$r['arh']; }); ?>
					<? foreach ($rl_on as $r): ?>
						<div class="tm_rl_r" data-id="<?=(int)$r['id']?>">
							<span class="tm_rl_mv"><i class="fal fa-chevron-up" data-d="-1"></i><i class="fal fa-chevron-down" data-d="1"></i></span>
							<label class="tm_rl_n"><i class="fal <?=$r['icon']?>"></i><input type="text" class="tm_rl_in" maxlength="60" value="<?=htmlspecialchars($r['name'])?>"><em><?=($rl_cnt[$r['k']] ?? 0)?> адам</em></label>
							<select class="tm_rl_rk"><? foreach (zpay::$rk_types as $tk => $tn): ?><option value="<?=$tk?>"<?=($tk === (string)$r['rk'] ? ' selected' : '')?>><?=$tn?></option><? endforeach ?></select>
							<span class="tm_rl_sys"><select class="tm_rl_sy"><? foreach (zpay::$sys_names as $sid0 => $sn0): $ss0 = zpay::sys_site($sid0); ?><option value="<?=$sid0?>" data-url="<?=$ss0['url']?>"<?=((int)$r['sys'] == $sid0 ? ' selected' : '')?>><?=$sn0?> · <?=$ss0['n']?></option><? endforeach ?></select><a class="tm_rl_go" href="<?=zpay::sys_site($r['sys'])['url']?>" target="_blank" rel="noopener" title="Кіру бетін ашу"><i class="fal fa-external-link"></i></a></span>
							<label class="tm_rl_sh"><span class="zp_sw"><input type="checkbox" class="tm_rl_shi"<?=((int)$r['shift'] ? ' checked' : '')?>><i></i></span></label>
							<span class="tm_rl_a" title="Архивке"><i class="fal fa-archive"></i></span>
						</div>
					<? endforeach ?>
				</div>
				<div class="tm_rl_add">
					<input type="text" class="tm_rl_add_n" maxlength="60" placeholder="Жаңа маман, мысалы: Бармен">
					<select class="tm_rl_add_rk"><? foreach (zpay::$rk_types as $tk => $tn): ?><option value="<?=$tk?>"<?=($tk === 'st_kitchen' ? ' selected' : '')?>><?=$tn?></option><? endforeach ?></select>
					<label class="tm_rl_sh" title="Сменада"><span class="zp_sw"><input type="checkbox" class="tm_rl_add_sh" checked><i></i></span></label>
					<div class="btn btn_cl tm_rl_add_b"><i class="fal fa-plus"></i><span>Қосу</span></div>
				</div>
				<? if ($rl_off): ?>
				<details class="tm_arh tm_rl_arh"><summary><i class="fal fa-archive"></i> Архивтегі мамандар · <?=count($rl_off)?></summary>
					<? foreach ($rl_off as $r): ?><div class="tm_arh_i" data-id="<?=(int)$r['id']?>"><b><?=htmlspecialchars($r['name'])?></b><span class="tm_mut"><?=zpay::$rk_types[(string)$r['rk']] ?? ''?></span><div class="btn btn_dd tm_rl_back_arh"><i class="fal fa-undo"></i> Қайтару</div></div><? endforeach ?>
				</details>
				<? endif ?>
			</div>
		</div>
	</div>
	<? endif ?>

<? include "../block/footer.php"; ?>
