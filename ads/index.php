<? include "../config/core.php";
	include "../opiu/lib.php";
	require_once "../config/ads.php";

	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }

	// Жарнама кабинеттері (2026-12-21): Meta / TikTok / Google аккаунтын қосу, шығын ОПиУ мен РНП-ға өзі түседі (config/ads.php).
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	mysqli_report(MYSQLI_REPORT_OFF);
	ads::table();
	$pls = ads::platforms();
	$is_root = @$user_right['positions_id'] == 1; // Создатель: жүйенің ортақ кілттері мен cron
	$msg = '';

	if ($_SERVER['REQUEST_METHOD'] == 'POST') {
		if (!hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) $msg = 'Бетті жаңартып, қайта көріңіз';
		elseif (isset($_POST['sys']) && $is_root) {
			foreach (['gads_dev_token', 'gads_client_id', 'gads_client_secret'] as $k) { $v = trim((string)@$_POST[$k]); if ($v !== '') sys_set_put($k, $v, $user_id); }
			if (isset($_POST['cron_new'])) sys_set_put('ads_cron_key', bin2hex(random_bytes(16)), $user_id);
			sys_set_all(true);
			$msg = 'Сақталды';
		} elseif ($cmp && isset($pls[(string)@$_POST['pl']])) {
			$pl = (string)$_POST['pl'];
			if (isset($_POST['del'])) { ads::remove($cmp, $pl); $msg = $pls[$pl]['n'].' ажыратылды'; }
			else {
				ads::save($cmp, $pl, @$_POST['account_id'], @$_POST['token'], @$_POST['extra'], @$_POST['rate'], 1);
				$acc = ads::accounts($cmp)[$pl] ?? null;
				// бірден тексеру: алғашқы 30 күн алынады
				if ($acc && $acc['account_id'] !== '' && (string)$acc['token'] !== '') {
					@set_time_limit(120);
					$r = ads::sync_one($acc);
					$msg = isset($r['err']) ? 'Сақталды, бірақ API қатесі: '.$r['err'] : 'Қосылды: '.$r['from'].' — '.$r['to'].' шығыны '.number_format($r['sum'], 0, '.', ' ').' ₸'.($r['warn'] ? ' ('.$r['warn'].')' : '');
				} else $msg = 'Сақталды. Аккаунт ID мен токенді толтырыңыз';
			}
		}
	}

	$acc = $cmp ? ads::accounts($cmp) : [];
	// соңғы 14 күн
	$days = [];
	for ($i = 13; $i >= 0; $i--) $days[] = date('Y-m-d', strtotime("-$i day"));
	$dv = [];
	if ($cmp) {
		$q = db::query("select `day`, platform, spend, currency, spend_kzt, impr, clicks from company_ads_day where company_id = '$cmp' and `day` >= '{$days[0]}'");
		while ($q && $r = mysqli_fetch_assoc($q)) $dv[$r['day']][$r['platform']] = $r;
	}
	$mask = function ($t) { $t = (string)$t; return $t === '' ? '' : '••••'.substr($t, -4); };
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
	$dt = function ($v) { return $v ? date('d.m H:i', strtotime($v)) : '—'; };
	$money = function ($v) { return number_format((float)$v, 0, '.', ' '); };
	$cron_key = $is_root ? sys_set('ads_cron_key') : '';
	$host = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http').'://'.preg_replace('/[^a-z0-9.\-:]/i', '', (string)@$_SERVER['HTTP_HOST']);

	// site setting
	$menu_name = 'ads';
	$page_name = 'Жарнама кабинеттері';
	$page_back = ['/company/#c_other', t::w('Company settings', 'Компания баптаулары')];
	$css = ['clients', 'ads'];
	$js = [];
?>
<? include "../block/header.php"; ?>

<div class="bl_c cl_page ad_page">

	<? if ($msg): ?><div class="lc_msg ad_msg"><?=$h($msg)?></div><? else: ?><div class="ad_msg"></div><? endif ?>

	<div class="cl_box ad_lead">
		<div class="cl_box_h"><div><i class="fal fa-bullhorn"></i> Таргет шығыны API арқылы</div></div>
		<p>Жарнама кабинетін қоссаңыз, күн сайынғы шығын, көрсетілім мен клик <b>ОПиУ ▸ Маркетинг</b> және <b>РНП ▸ Таргет расход</b> жолдарына өзі түседі (₸-ге Ұлттық банк курсымен). Қолмен жазылған «Таргет - зал / жеткізу» өзгермейді, екеуі қосылады: бір шығынды екі рет жазбаңыз.</p>
		<p class="cl_small">Деректер ОПиУ не РНП ашылғанда 2 сағатта бір рет, әрі серверде cron болса — өзі жаңарады. Соңғы <?=ads::AUTO_DAYS?> күн әр жолы қайта алынады.</p>
	</div>

	<? if (!$cmp): ?>
		<div class="cl_box"><div class="cl_empty">Жоғарыдан компанияны таңдаңыз</div></div>
	<? else: ?>

	<div class="ad_grid">
	<? foreach ($pls as $pl => $p): $a = $acc[$pl] ?? null; $on = $a && $a['is_on'] && $a['account_id'] !== '' && (string)$a['token'] !== ''; ?>
		<form class="cl_box ad_card<?=$on ? ' ad_on' : ''?>" method="post" autocomplete="off" data-ajx=".ad_page" data-ajx-msg=".ad_msg">
			<input type="hidden" name="csrf" value="<?=$h($_SESSION['csrf'])?>">
			<input type="hidden" name="pl" value="<?=$pl?>">
			<div class="cl_box_h"><div><i class="<?=$p['i']?>"></i> <?=$h($p['n'])?></div>
				<span class="cl_seg <?=$on ? (@$a['last_err'] ? 'ad_seg_warn' : 'cl_seg_new') : 'cl_seg_archive'?>"><?=$on ? (@$a['last_err'] ? 'Қате' : 'Қосулы') : 'Қосылмаған'?></span></div>
			<label><span><?=$h($p['acc'])?></span><input type="text" name="account_id" class="cl_inp" value="<?=$h(@$a['account_id'])?>" placeholder="<?=$pl == 'meta' ? 'act_1234567890' : ($pl == 'google' ? '123-456-7890' : '7012345678901234567')?>"></label>
			<label><span><?=$h($p['tok'])?></span><input type="password" name="token" class="cl_inp" value="" placeholder="<?=$a && (string)$a['token'] !== '' ? $h($mask($a['token'])).' — өзгертпесеңіз бос қалдырыңыз' : 'Токенді қойыңыз'?>" autocomplete="new-password"></label>
			<? if (!empty($p['extra'])): ?><label><span><?=$h($p['extra'])?></span><input type="text" name="extra" class="cl_inp" value="<?=$h(@$a['extra'])?>" placeholder="агенттік аккаунты арқылы кірсе"></label><? endif ?>
			<label><span>Қолмен курс, 1 <?=$h(@$a['currency'] ?: 'USD')?> = ? ₸ (міндетті емес)</span><input type="text" name="rate" class="cl_inp" inputmode="decimal" value="<?=$a && $a['rate_manual'] ? $h(rtrim(rtrim($a['rate_manual'], '0'), '.')) : ''?>" placeholder="Ұлттық банк курсы алынбаса ғана"></label>
			<? if ($a): ?>
				<div class="ad_st">
					<span>Валюта: <b><?=$h($a['currency'] ?: '—')?></b></span>
					<span>Соңғы жаңарту: <b><?=$dt($a['last_ok'])?></b></span>
					<? if ($a['last_err']): ?><span class="ad_err"><?=$h($a['last_err'])?></span><? endif ?>
				</div>
			<? endif ?>
			<div class="ad_btns">
				<button type="submit" class="cl_btn cl_btn_green"><i class="fal fa-plug"></i> <?=$on ? 'Сақтау және тексеру' : 'Қосу'?></button>
				<? if ($a && (string)$a['token'] !== ''): ?><button type="submit" name="del" value="1" class="pm_lnk ad_del" data-ask-danger data-ask="<?=$h($p['n'])?> ажыратамыз ба? Бұрынғы шығындар ОПиУ мен РНП-да қалады."><i class="fal fa-unlink"></i> Ажырату</button><? endif ?>
			</div>
		</form>
	<? endforeach ?>
	</div>

	<div class="cl_box">
		<div class="cl_box_h"><div><i class="fal fa-calendar-alt"></i> Соңғы 14 күн, ₸</div>
			<div class="ad_sync"><select id="ad_days" class="cl_inp"><option value="7">7 күн</option><option value="30">30 күн</option><option value="90">90 күн</option></select>
			<button type="button" class="cl_btn cl_btn_light" id="ad_now" data-csrf="<?=$h($_SESSION['csrf'])?>"><i class="fal fa-sync"></i> Қазір жаңарту</button></div></div>
		<div class="ad_tw"><table class="ad_tb">
			<tr><th>Күн</th><? foreach ($pls as $pl => $p): ?><th><?=$h(explode(' ', $p['n'])[0])?></th><? endforeach ?><th>Барлығы</th><th>Көрсетілім</th><th>Клик</th></tr>
			<? foreach (array_reverse($days) as $d): $x = $dv[$d] ?? []; $s = 0; $im = 0; $cl = 0; ?>
				<tr><td><?=date('d.m', strtotime($d))?></td>
				<? foreach ($pls as $pl => $p): $r = $x[$pl] ?? null; if ($r) { $s += $r['spend_kzt']; $im += $r['impr']; $cl += $r['clicks']; } ?>
					<td><?=$r && $r['spend_kzt'] ? $money($r['spend_kzt']).($r['currency'] && $r['currency'] != 'KZT' ? '<small>'.$h(rtrim(rtrim($r['spend'], '0'), '.')).' '.$h($r['currency']).'</small>' : '') : '<span class="ad_0">—</span>'?></td>
				<? endforeach ?>
				<td><b><?=$s ? $money($s) : '—'?></b></td><td><?=$im ? $money($im) : '—'?></td><td><?=$cl ? $money($cl) : '—'?></td></tr>
			<? endforeach ?>
		</table></div>
	</div>
	<? endif ?>

	<div class="cl_box ad_help">
		<div class="cl_box_h"><div><i class="fal fa-question-circle"></i> ID мен токенді қайдан аламыз</div></div>
		<details><summary>Meta (Facebook / Instagram)</summary><ol>
			<li><a href="https://business.facebook.com/settings" target="_blank" rel="noopener">business.facebook.com/settings</a> ▸ <b>Пайдаланушылар ▸ Жүйелік пайдаланушылар</b> ▸ «Қосу», рөлі Admin.</li>
			<li>Сол пайдаланушыға <b>Активтерді тағайындау</b> ▸ Жарнама аккаунттары ▸ аккаунтыңыз ▸ «Есептерді қарау» (View performance) жеткілікті.</li>
			<li><b>Токен жасау</b> ▸ кез келген қолданба (жоқ болса developers.facebook.com-да Business түрлі қолданба ашыңыз) ▸ мерзімі «Ешқашан» ▸ рұқсаттар <b>ads_read</b> (және read_insights) ▸ токенді көшіріп осында қойыңыз.</li>
			<li>Аккаунт ID: Ads Manager адресіндегі <b>act=</b> кейінгі сан, не Business баптауы ▸ Жарнама аккаунттары.</li>
		</ol></details>
		<details><summary>TikTok Ads</summary><ol>
			<li><a href="https://business-api.tiktok.com/portal" target="_blank" rel="noopener">business-api.tiktok.com/portal</a> ▸ «Become a developer» ▸ қолданба (App) ашыңыз, рұқсаттар: <b>Ad Account Management</b> мен <b>Reporting</b>. Мақұлдау 1–2 күн.</li>
			<li>Қолданбаның <b>Advertiser authorization URL</b> сілтемесін ашып, жарнама аккаунтыңызға рұқсат беріңіз: auth_code қайтады, оны App ▸ «Access token» бөлімінде токенге айырбастаңыз (TikTok токені мерзімсіз).</li>
			<li>Advertiser ID: TikTok Ads Manager жоғарғы оң жақтағы аккаунт атауының астындағы сан.</li>
		</ol></details>
		<details><summary>Google Ads</summary><ol>
			<li>Бір рет (жүйе үшін): Google Ads менеджер аккаунтында ▸ Құралдар ▸ <b>API орталығы</b> ▸ Developer token; Google Cloud ▸ «Google Ads API» қосу ▸ OAuth client (Desktop). Бұл үшеуі төмендегі жүйе кілттеріне бір рет жазылады.</li>
			<li>Әр компания: OAuth Playground (<a href="https://developers.google.com/oauthplayground" target="_blank" rel="noopener">developers.google.com/oauthplayground</a>) ▸ ⚙ «Use your own OAuth credentials» ▸ scope <b>https://www.googleapis.com/auth/adwords</b> ▸ жарнама аккаунтына қолжетімді Google-мен кіру ▸ «Exchange» ▸ <b>Refresh token</b>-ды осында қойыңыз.</li>
			<li>Customer ID: Google Ads жоғарғы оң жақтағы 123-456-7890. Агенттік (MCC) арқылы кірсеңіз, MCC ID-ін де жазыңыз.</li>
		</ol></details>
	</div>

	<? if ($is_root): ?>
	<form class="cl_box ad_sys" method="post" autocomplete="off" data-ajx=".ad_page" data-ajx-msg=".ad_msg">
		<div class="cl_box_h"><div><i class="fal fa-key"></i> Жүйе кілттері (тек Создатель)</div></div>
		<input type="hidden" name="csrf" value="<?=$h($_SESSION['csrf'])?>"><input type="hidden" name="sys" value="1">
		<div class="ad_grid">
			<label><span>Google Ads developer token</span><input type="password" name="gads_dev_token" class="cl_inp" placeholder="<?=sys_set('gads_dev_token') !== '' ? $h($mask(sys_set('gads_dev_token'))) : 'жоқ'?>" autocomplete="new-password"></label>
			<label><span>Google OAuth client ID</span><input type="text" name="gads_client_id" class="cl_inp" placeholder="<?=$h(sys_set('gads_client_id') ?: 'жоқ')?>"></label>
			<label><span>Google OAuth client secret</span><input type="password" name="gads_client_secret" class="cl_inp" placeholder="<?=sys_set('gads_client_secret') !== '' ? $h($mask(sys_set('gads_client_secret'))) : 'жоқ'?>" autocomplete="new-password"></label>
		</div>
		<div class="ad_st">
			<? if ($cron_key): ?><span>Cron (күніне 3–4 рет): <code>curl -s "<?=$h($host)?>/ads/sync.php?cron=<?=$h($cron_key)?>"</code></span><? else: ?><span>Cron кілті әлі жоқ</span><? endif ?>
		</div>
		<div class="ad_btns"><button type="submit" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> Сақтау</button>
			<button type="submit" name="cron_new" value="1" class="pm_lnk"><i class="fal fa-sync"></i> <?=$cron_key ? 'Cron кілтін ауыстыру' : 'Cron кілтін жасау'?></button></div>
	</form>
	<? endif ?>
<script>
(function () {
	var b = document.getElementById('ad_now');
	if (!b || b._on) return; b._on = 1;
	b.addEventListener('click', function () {
		if (b.disabled) return;
		b.disabled = true; b.querySelector('i').className = 'fal fa-spinner fa-spin';
		var fd = new FormData(); fd.append('csrf', b.getAttribute('data-csrf')); fd.append('days', document.getElementById('ad_days').value);
		fetch('/ads/sync.php?now=1', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json() }).then(function (j) {
			var t = [];
			if (!j.ok) t.push(j.err || 'Қате');
			else for (var k in j.res) t.push(k + ': ' + (j.res[k].err ? j.res[k].err : Math.round(j.res[k].sum).toLocaleString('ru-RU') + ' ₸'));
			if (typeof mess === 'function') mess(t.join(' · ')); else console.log(t.join(' · '));
			setTimeout(function () { location.reload() }, 1200);
		}).catch(function () { b.disabled = false; b.querySelector('i').className = 'fal fa-sync'; if (typeof mess === 'function') mess('Байланыс қатесі') });
	});
})();
</script>
</div>



<? include "../block/footer.php"; ?>
