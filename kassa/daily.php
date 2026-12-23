<? include "../config/core.php";
	include_once "daily_lib.php";

	// Күндік есеп (user 2026-12-22): дәптерге қолмен жазылатын күн есебінің дәл өзі.
	//   Жалпы − RED − Халық − Басқа банк − Расход − Курьерлер − Жұмысшылар − Нал = Қалды.
	// Жұмысшылар (user 2026-12-22): повар, оператор, тех, маркетинг бәрі бір кестеде: Есептелді | Берілді | Берілмеді. Курьерлер — бөлек бөлім.
	// Төменде «Қолға беріледі» (user 2026-12-22, дәптердің төменгі бөлігі): барлық адам бірге, есептелгені − сол күні берілгені, соңында Шегерім.
	// Жалақы (user 2026-12-22): есептелген емес, сол күні нақты «Берілді» деп жазылған сома (company_staff_payout) шегеріледі.
	//   Курьер — фактімен (тапсырыстардан), Маркетинг — маркетологқа берілгені, жазылмаса саны × баға. Бұл екеуі толық берілген болып саналады.
	// Бәрі базадан: Касса (ksnap), Расход (company_expense), Жалақы (company_staff_pay / _adj / _payout), курьер — фактімен.
	// Расход осы беттен де жазылады: «+ Қосу» шапкадағы Расход терезесін ашық тұрған күнге ашады (user 2026-12-22).
	// Қолмен тек 5 сан жазылады, company_pnl-де dr_ кілтімен сақталады (ОПиУ қосындыларына кірмейді):
	//   dr_nal — Нал (user 2026-12-22: Қалдының үстінде, Қалды ең соңында),
	//   dr_bank — Басқа банк (Халықтан бөлек, user 2026-12-22),
	//   dr_halyk — Халық (банк), dr_minus — соңындағы шегерім, dr_mkt — бір тапсырысқа маркетинг бағасы (келесі күндерге өзі өтеді).
	// Курьерлер картасында әр адамға Аванс жазылады (user 2026-12-23), кілті dr_av_…: Қолға берілетіннен шегеріледі, Қалдыға әсер етпейді.
	// Жұмысшылар картасында да Аванс (user 2026-12-23): company_staff_payout adv = 1. Берілген ақша болған соң Қалдыдан да, қолға берілетіннен де шегеріледі.
	// Сақтау (user 2026-12-22): сол сәттегі барлық сан company_daily_report-қа жазылады (бір күнге бір есеп, қайта сақтаса ауысады).
	//   Сақталған күн ашылғанда сол бекітілген сандар тұрады (тек қарау), ?live=1 — қазіргі дерек, өзгертуге болады. Астында «Тарих».
	//   Өзі де сақталады: күн 06:00-де жабылғанда (daily_lib.php, dday::auto).
	if (!$user_id) { header('location: /'); exit(); }
	$cmp = (int)$company;
	// жалақы көрінеді, сондықтан тек Бастық (Жалақы бетіндегі ереже)
	if (!$cmp || zpay::shift_can($cmp, $user_id, @$user_right['positions_id']) !== true) { header('location: /kassa/'); exit(); }
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

	dday::tables();
	$has_b = rnp_col_ok('company_pnl', 'branch_id');
	$today = date('Y-m-d', time() - 6 * 3600); // жұмыс күні 06:00-ден
	$d = (string)@$_GET['d'];
	if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) || date('Y-m-d', strtotime($d)) !== $d || $d > $today) $d = $today;
	$next = date('Y-m-d', strtotime("$d +1 day"));

	// ---------- Сақтау ----------
	$self = '/kassa/daily.php?d='.$d; $do_save = false;
	if ($_SERVER['REQUEST_METHOD'] == 'POST') {
		$k = (string)@$_POST['k']; $keys = ['dr_halyk', 'dr_bank', 'dr_nal', 'dr_minus', 'dr_mkt'];
		$put = function ($k, $v) use ($cmp, $d, $has_b, $user_id) {
			$v = min(1000000000, (int)preg_replace('/\D/', '', (string)$v));
			db::query("INSERT INTO company_pnl (company_id, ".($has_b ? "branch_id, " : "")."`day`, `plan`, row_key, amount, upd_by, upd_dt)
				VALUES ('$cmp', ".($has_b ? "0, " : "")."'$d', 0, '$k', '$v', '".(int)$user_id."', '".date('Y-m-d H:i:s')."')
				ON DUPLICATE KEY UPDATE amount = VALUES(amount), upd_by = VALUES(upd_by), upd_dt = VALUES(upd_dt)");
		};
		$ok = hash_equals($_SESSION['csrf'], (string)@$_POST['csrf']);
		if ($ok && $k === 'save') { // өрісте жазылып, әлі жіберілмеген сан да кіреді
			foreach ($_POST as $x => $v) if ((in_array($x, $keys, true) || dday::av_ok($x)) && $v !== '-') $put($x, $v);
			dday::aw_put($cmp, $d, array_filter($_POST, function ($v, $x) { return dday::aw_ok($x) && $v !== '-'; }, ARRAY_FILTER_USE_BOTH), $user_id);
			$do_save = true; // сандар төменде есептелген соң сақталады
		} elseif ($ok && $k === 'del') {
			if (sch::tb('company_daily_report')) db::query("delete from company_daily_report where company_id = '$cmp' and id = '".(int)@$_POST['id']."'");
			header('location: '.$self); exit();
		} else {
			if ($ok && (in_array($k, $keys, true) || dday::av_ok($k))) $put($k, @$_POST['v']);
			elseif ($ok && dday::aw_ok($k)) dday::aw_put($cmp, $d, [$k => (string)@$_POST['v']], $user_id);
			header('location: '.$self.(isset($_GET['live']) ? '&live=1' : '')); exit();
		}
	}

	$sp = function ($v) { return number_format((int)$v, 0, '', ' '); };
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
	// ---------- Сандар: kassa/daily_lib.php ----------
	$cur = dday::calc($cmp, $d); extract($cur);
	$net = ['dday', 'net'];

	// ---------- Сақталған есеп ----------
	if ($do_save) { dday::save($cmp, $d, $cur, $user_id); header('location: '.$self); exit(); }
	$hist = []; $snap = null; $changed = false;
	if (sch::tb('company_daily_report')) {
		$q = db::query("select r.id, r.`day`, r.`total`, r.`rest`, r.upd_dt, r.user_id, u.name uname from company_daily_report r left join `user` u on u.id = r.user_id where r.company_id = '$cmp' order by r.`day` desc limit 60");
		while ($q && $r = mysqli_fetch_assoc($q)) $hist[] = $r;
		$q = db::query("select r.*, u.name uname from company_daily_report r left join `user` u on u.id = r.user_id where r.company_id = '$cmp' and r.`day` = '$d' limit 1");
		$snap = $q ? mysqli_fetch_assoc($q) : null;
	}
	$is_snap = false;
	if ($snap && is_array($x = json_decode($snap['data'], true))) {
		foreach (['sales', 'red', 'halyk', 'bank', 'nal', 'minus', 's_exp', 's_cour', 's_all', 's_give', 'left', 's_av', 's_avw'] as $k) if ((int)@$x[$k] !== (int)$cur[$k]) $changed = true;
		if (!isset($_GET['live'])) { $is_snap = true; foreach ($cur as $k => $v) $$k = $x[$k] ?? (is_array($v) ? [] : 0); }
	} else $snap = null;

	$m_low = ['', 'қаңтар', 'ақпан', 'наурыз', 'сәуір', 'мамыр', 'маусым', 'шілде', 'тамыз', 'қыркүйек', 'қазан', 'қараша', 'желтоқсан'];
	$title = (int)date('j', strtotime($d)).' '.$m_low[(int)date('n', strtotime($d))].' '.substr($d, 0, 4).($d == $today ? ' · '.t::w('today', 'бүгін') : '');

	// қолмен жазылатын сан: өзгерте салысымен сақталады
	$inp = function ($k, $v, $label) use ($sp, $h, $self, $snap, $is_snap) {
		if ($is_snap) return '<b>'.$sp($v).'</b>'; // сақталған есеп — тек қарау
		return '<form class="dr_f" method="post" action="'.$self.($snap ? '&live=1' : '').'" data-ajx=".dr_page"><input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'"><input type="hidden" name="k" value="'.$k.'">'
			.'<input class="dr_inp" type="text" inputmode="numeric" autocomplete="off" name="v" aria-label="'.$h($label).'" placeholder="0" value="'.($v ? $sp($v) : '').'" onchange="this.form.requestSubmit()"></form>';
	};
	// Жұмысшылар кестесінің жолы. $n — дайын HTML
	$tr = function ($n, $a, $p, $av, $r) use ($sp) { // $av — сан не дайын өріс
		return '<tr><td>'.$n.'</td><td>'.$sp($a).'</td><td>'.$sp($p).'</td><td>'.(is_int($av) ? $sp($av) : $av).'</td><td>'.$sp($r).'</td></tr>';
	};

	$when = function ($dt) use ($m_low) { $t = strtotime($dt); return (int)date('j', $t).' '.$m_low[(int)date('n', $t)].' '.date('H:i', $t); };
	$who = function ($r) use ($h) { return !(int)$r['user_id'] ? ', '.t::w('auto', 'авто') : ((string)$r['uname'] !== '' ? ', '.$h($r['uname']) : ''); };
	$give = function ($l) use ($sp, $h) {
		$o = ''; foreach ($l as $x) $o .= '<div class="dr_r"><span>'.$h($x['n']).($x['p'] ? ' <em>'.t::w('paid', 'берілді').' '.$sp($x['p']).'</em>' : '').(!empty($x['av']) ? ' <em>'.t::w('advance', 'аванс').' '.$sp($x['av']).'</em>' : '').'</span><b>'.$sp($x['r']).'</b></div>';
		return $o;
	};

	// site setting
	$menu_name = 'daily';
	$page_name = 'Күндік есеп';
	$page_key = 'Daily report';
	$css = ['stats', 'daily'];
	$js = ['st_pick', 'daily'];
	$qa_on = 1; // Расход терезесі (qa_pop) шапкада «+ Қосу» жоқ кезде де керек
?>
<? include "../block/header.php"; ?>

	<div class="bl_c st_page dr_page" data-ajx-nav=".dr_page" data-qa-live>

		<div class="st_bar">
			<div class="st_nav">
				<a class="st_nav_b" href="?d=<?=date('Y-m-d', strtotime("$d -1 day"))?>" aria-label="Алдыңғы күн"><i class="far fa-chevron-left"></i></a>
				<div class="st_nav_t" data-pick="1" data-mode="d" data-d="<?=$d?>" data-today="<?=$today?>" data-url="?d={d}"><?=$title?></div>
				<? if ($next <= $today): ?><a class="st_nav_b" href="?d=<?=$next?>" aria-label="Келесі күн"><i class="far fa-chevron-right"></i></a><? else: ?><span class="st_nav_b dr_off"><i class="far fa-chevron-right"></i></span><? endif ?>
			</div>
			<? if ($snap): ?><div class="st_seg">
				<a class="st_seg_i<?=$is_snap ? ' st_seg_act' : ''?>" href="?d=<?=$d?>"><?=t::w('Saved', 'Сақталған')?></a>
				<a class="st_seg_i<?=$is_snap ? '' : ' st_seg_act'?>" href="?d=<?=$d?>&live=1">Live</a>
			</div><? endif ?>
			<? if ($hist): ?><a class="dr_hl" href="#dr_hist"><i class="far fa-history"></i> <?=t::w('History', 'Тарих')?></a><? endif ?>
		</div>
		<? if ($snap): ?><div class="dr_note"><?=t::w('Saved', 'Сақталған')?>: <?=$when($snap['upd_dt'])?><?=$who($snap)?>.
			<? if ($changed): ?><b><?=t::w('Changed after saving', 'Содан кейін деректер өзгерді')?>: <?=t::w('Left', 'Қалды')?> <?=$is_snap ? t::w('now', 'қазір').' '.$sp($cur['left']) : t::w('in saved', 'сақталғанда').' '.$sp($snap['rest'])?>.</b><? endif ?></div><? endif ?>

		<div class="dr_grid">
			<div class="st_card">
				<div class="st_card_h"><?=t::w('Day total', 'Күн қорытындысы')?></div>
				<div class="dr_r dr_top"><span><?=t::w('Total', 'Жалпы')?></span><b><?=$sp($sales)?></b></div>
				<div class="dr_r"><span>RED</span><b><?=$sp($red)?></b></div>
				<div class="dr_r"><span>Халық</span><?=$inp('dr_halyk', $halyk, 'Халық')?></div>
				<div class="dr_r"><span>Басқа банк</span><?=$inp('dr_bank', $bank, 'Басқа банк')?></div>
				<div class="dr_r"><span><?=t::w('Expense', 'Расход')?> <? if (!$is_snap): ?><button type="button" class="dr_btn" data-qa-exp="<?=$d?>"><i class="far fa-plus"></i> <?=t::w('Add', 'Қосу')?></button><? endif ?></span><b><?=$sp($s_exp)?></b></div>
				<? if ($exp): ?><div class="dr_exp"><? foreach ($exp as $x): ?><div><span><?=$h($x['n'])?></span><span><?=$sp($x['a'])?></span></div><? endforeach ?></div><? endif ?>
				<div class="dr_r"><span><?=t::w('Couriers', 'Курьерлер')?></span><b><?=$sp($s_cour)?></b></div>
				<div class="dr_r"><span><?=t::w('Staff', 'Жұмысшылар')?> <em><?=t::w('paid', 'берілді')?><?=$s_avw ? ' + '.t::w('advance', 'аванс') : ''?></em></span><b><?=$sp($s_all)?></b></div>
				<div class="dr_r"><span>Нал</span><?=$inp('dr_nal', $nal, 'Нал')?></div>
				<div class="dr_r dr_res"><span><?=t::w('Left', 'Қалды')?></span><b class="<?=$left < 0 ? 'dr_neg' : ''?>"><?=$sp($left)?></b></div>
			</div>

			<div class="st_card">
				<div class="st_card_h"><?=t::w('Couriers', 'Курьерлер')?></div>
				<table class="dr_tb dr_cr">
					<? if ($cour): ?><thead><tr><th></th><th><?=t::w('Accrued', 'Есептелді')?></th><th><?=t::w('Advance', 'Аванс')?></th><th><?=t::w('Remainder', 'Остаток')?></th></tr></thead><? endif ?>
					<tbody><? foreach ($cour as $i => $x): $g = $give_r[$i] ?? ['p' => 0, 'r' => $net($x)]; ?><tr><td><?=$h($x['n'])?><?=$g['p'] ? ' <em>'.t::w('paid', 'берілді').' '.$sp($g['p']).'</em>' : ''?></td><td><?=$sp($net($x))?></td><td><?=isset($x['k']) ? $inp($x['k'], $x['av'], 'Аванс: '.$x['n']) : $sp(0)?></td><td><?=$sp($g['r'])?></td></tr><? endforeach ?></tbody>
					<tfoot><tr><td><?=t::w('All', 'Барлығы')?></td><td><?=$sp($s_cour)?></td><td><?=$sp($s_av)?></td><td><?=$sp(array_sum(array_column($give_r, 'r')))?></td></tr></tfoot>
				</table>
			</div>

			<div class="st_card">
				<div class="st_card_h"><?=t::w('Staff', 'Жұмысшылар')?></div>
				<table class="dr_tb dr_cr dr_st">
					<thead><tr><th></th><th><?=t::w('Accrued', 'Есептелді')?></th><th><?=t::w('Paid out', 'Берілді')?></th><th><?=t::w('Advance', 'Аванс')?></th><th><?=t::w('Remainder', 'Остаток')?></th></tr></thead>
					<tbody>
						<? foreach ($rows as $x) echo $tr($h($x['n']).($x['s'] !== '' ? ' <em>'.$h($x['s']).'</em>' : ''), $x['a'], $x['p'], isset($x['k']) ? $inp($x['k'], $x['av'], 'Аванс: '.$x['n']) : 0, $x['r']); ?>
						<? if ($mkt_row) echo $tr('<div class="dr_mk">'.t::w('Marketing', 'Маркетинг').' <em>'.$orders.' ×</em> '.$inp('dr_mkt', $mkt_rate, 'Бір тапсырысқа маркетинг бағасы').'</div>', $s_mkt, $s_mkt, '', 0); ?>
					</tbody>
					<tfoot><?=$tr(t::w('All', 'Барлығы'), $s_acc, $s_all - $s_avw, (int)$s_avw, $s_owe)?></tfoot>
				</table>
			</div>
		</div>

		<div class="st_card">
			<div class="st_card_h"><?=t::w('To pay out', 'Қолға беріледі')?> <span class="st_card_hs"><?=t::w('Accrued minus paid that day', 'Есептелгені − берілгені − аванс')?></span></div>
			<? if ($give_l || $give_r): ?><div class="dr_two"><div><?=$give($give_l)?></div><div><?=$give($give_r)?></div></div><? else: ?><div class="dr_no"><?=t::w('No records for this day', 'Бұл күнге жазба жоқ')?></div><? endif ?>
			<div class="dr_end">
				<div class="dr_r"><span><?=t::w('All', 'Барлығы')?></span><b><?=$sp($s_give)?></b></div>
				<div class="dr_r"><span><?=t::w('Deduction', 'Шегерім')?></span><?=$inp('dr_minus', $minus, 'Шегерім')?></div>
				<div class="dr_r dr_res"><span><?=t::w('Payout left', 'Берілетін қалдық')?></span><b class="<?=$s_give < $minus ? 'dr_neg' : ''?>"><?=$sp($s_give - $minus)?></b></div>
			</div>
		</div>

		<? if (!$is_snap): ?><form class="dr_save" method="post" action="<?=$self?>" data-ajx=".dr_page">
			<input type="hidden" name="csrf" value="<?=$h($_SESSION['csrf'])?>"><input type="hidden" name="k" value="save">
			<? foreach (['dr_halyk', 'dr_bank', 'dr_nal', 'dr_minus', 'dr_mkt', ...array_column($cour, 'k'), ...array_column($rows, 'k')] as $k): ?><input type="hidden" name="<?=$k?>" value="-"><? endforeach ?>
			<button type="submit" class="dr_go" onclick="var f = this.form; $('.dr_f').each(function () { var v = this.elements.v; if (v.value !== v.defaultValue) f.elements[this.elements.k.value].value = v.value || '0' })"><i class="far fa-check"></i> <?=$snap ? t::w('Save again', 'Қайта сақтау') : t::w('Save', 'Сақтау')?></button>
		</form><? endif ?>

		<? if ($hist): ?><div class="st_card dr_hist" id="dr_hist">
			<div class="st_card_h"><?=t::w('History', 'Тарих')?> <span class="st_card_hs"><?=t::w('Saved reports', 'Сақталған есептер')?></span></div>
			<table class="dr_tb">
				<thead><tr><th></th><th><?=t::w('Total', 'Жалпы')?></th><th><?=t::w('Left', 'Қалды')?></th><th></th></tr></thead>
				<tbody><? foreach ($hist as $x): $t = strtotime($x['day']); ?>
					<tr<?=$x['day'] == $d ? ' class="dr_on"' : ''?>><td><a href="?d=<?=$x['day']?>"><?=(int)date('j', $t).' '.$m_low[(int)date('n', $t)].' '.date('Y', $t)?></a> <em><?=$when($x['upd_dt'])?><?=$who($x)?></em></td>
						<td><?=$sp($x['total'])?></td><td><?=$sp($x['rest'])?></td>
						<td><form method="post" action="<?=$self?>" data-ajx=".dr_page"><input type="hidden" name="csrf" value="<?=$h($_SESSION['csrf'])?>"><input type="hidden" name="k" value="del"><input type="hidden" name="id" value="<?=(int)$x['id']?>"><button type="submit" class="dr_del" data-ask="Сақталған есепті өшіресіз бе? Күннің өз деректері қалады." data-ask-danger aria-label="Өшіру"><i class="fal fa-trash-alt"></i></button></form></td></tr>
				<? endforeach ?></tbody>
			</table>
		</div><? endif ?>

	</div>

<? include "../block/footer.php"; ?>
