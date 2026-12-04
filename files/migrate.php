<? include "../config/core.php";
	include "../config/cfile.php";

	// Тағам мен санат фотоларын компанияның Google Drive папкасына көшіру. Екі түрі көшіріледі:
	//  - хостингтегі файл (assets/uploads/products/ не catalog/);
	//  - басқа Drive-тағы ашық сурет (lh3.googleusercontent.com/d/<id>), мысалы басқа жүйеден импортталған мәзір.
	// Әр басқанда 5 фото: Drive-қа жүктейді, «сілтемесі барлар көреді» қылады, img-ге жаңа Drive сілтемесін жазады.
	// Бұрынғы мәні company_file.path-та қалады (қажет болса қайтаруға). Хостингтегі файл әзірге өшірілмейді.
	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }
	$cmp = (int)$company;
	cfile::install();
	$lh3 = 'https://lh3.googleusercontent.com/d/';
	$dirs = ['product' => __DIR__.'/../assets/uploads/products/', 'product_catalog' => __DIR__.'/../assets/uploads/catalog/'];

	// Көшірілмегені: хостингтегі файл не осы компанияның Drive-ында жоқ lh3 сілтеме
	$pending = function ($t) use ($cmp, $lh3) {
		return "company_id = '$cmp' and img is not null and img <> '' and (img not like 'http%'
			or (img like '$lh3%' and not exists (select 1 from company_file f where f.company_id = '$cmp' and f.drive_id = substring_index(substring(img, ".(strlen($lh3) + 1)."), '=', 1))))";
	};
	$left = function () use ($pending) {
		$n = 0;
		foreach (['product', 'product_catalog'] as $t) { $q = db::query("select count(*) c from $t where ".$pending($t)); $n += $q ? (int)mysqli_fetch_assoc($q)['c'] : 0; }
		return $n;
	};
	// Суреттің байттары: хостингтен не сілтемеден (lh3 — түпнұсқа өлшемде)
	$fetch = function ($img, $dir) use ($lh3) {
		if (strpos($img, $lh3) === 0) {
			$ch = curl_init($lh3.mg_drive_id($img, $lh3).'=s0');
			curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_FOLLOWLOCATION => 1, CURLOPT_TIMEOUT => 60]);
			$b = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $mime = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
			curl_close($ch);
			if ($code != 200 || !$b || strpos($mime, 'image/') !== 0) return [null, null, 'сурет ашылмады ('.$code.')'];
			return [$b, $mime, ''];
		}
		$path = $dir.basename($img);
		if (!is_file($path)) return [null, null, 'хостингте файл жоқ'];
		$info = @getimagesize($path);
		return [file_get_contents($path), $info['mime'] ?? 'image/jpeg', ''];
	};
	function mg_drive_id($img, $lh3) { return explode('=', substr($img, strlen($lh3)))[0]; }

	if (isset($_GET['run'])) {
		header('Content-Type: application/json; charset=utf-8');
		if (!cfile::drive_on()) exit(json_encode(['ok' => 0, 'msg' => 'Google Drive қосылмаған'], JSON_UNESCAPED_UNICODE));
		@set_time_limit(300);
		$skip = array_filter(explode(',', (string)@$_POST['skip']), fn($s) => preg_match('/^[pc]\d+$/', $s));
		$done = []; $fail = [];
		foreach (['product' => 'p', 'product_catalog' => 'c'] as $t => $pre) {
			$sk = array_map(fn($s) => (int)substr($s, 1), array_filter($skip, fn($s) => $s[0] === $pre));
			$q = db::query("select id, name_kz, img from $t where ".$pending($t).($sk ? " and id not in (".implode(',', $sk).")" : '')." order by id limit ".max(0, 5 - count($done) - count($fail)));
			while ($q && $p = mysqli_fetch_assoc($q)) {
				$pid = (int)$p['id']; $key = $pre.$pid;
				[$bytes, $mime, $err] = $fetch($p['img'], $dirs[$t]);
				if (!$bytes) { $fail[] = ['id' => $key, 'n' => $p['name_kz'], 'msg' => $err]; continue; }
				$name = strpos($p['img'], $lh3) === 0 ? $key.'.'.(['image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? 'jpg') : basename($p['img']);
				$f = cfile::put($bytes, $name, $mime, 'product', $cmp, $t === 'product' ? $pid : 0, $user_id, $p['img']);
				if (!$f || !cfile::make_public($f['drive_id'])) { $fail[] = ['id' => $key, 'n' => $p['name_kz'], 'msg' => cfile::$err ?: 'Drive қатесі']; continue; }
				$u = mysqli_real_escape_string(db::$connect, cfile::img_url($f['drive_id']));
				$old = mysqli_real_escape_string(db::$connect, $p['img']);
				db::query("update $t set img = '$u'".($t === 'product' ? ", upd_dt = NOW()" : '')." where id = '$pid' and company_id = '$cmp' and img = '$old'");
				$done[] = ['id' => $key, 'n' => $p['name_kz'], 'url' => cfile::img_url($f['drive_id'], 200)];
			}
		}
		exit(json_encode(['ok' => 1, 'done' => $done, 'fail' => $fail, 'left' => $left()], JSON_UNESCAPED_UNICODE));
	}

	$menu_name = 'products';
	$page_name = 'Фотоларды Drive-қа көшіру';
	$css = ['waybill'];
	$n = $left();
?>
<? include "../block/header.php"; ?>

<div class="bl_c wb_page">
	<div class="wb_box">
		<div class="wb_box_h"><div><i class="fab fa-google-drive"></i> Тағам фотоларын Google Drive-қа көшіру</div></div>
		<? if (!cfile::drive_on()): ?>
			<p>Алдымен Google Drive-ты қосыңыз: <a href="/files/drive.php">/files/drive.php</a></p>
		<? else: ?>
			<p>Drive-қа көшірілмеген фото (тағам мен санат): <b class="mg_left"><?=$n?></b>. Олар «Berik POS / Меню фотолары / <?=htmlspecialchars(cfile::cmp_label($cmp))?>» папкасына көшеді, касса мен админ суретті Drive-тан ашатын болады.</p>
			<? if ($n): ?><div class="wb_btn wb_btn_green mg_go"><i class="fal fa-cloud-upload"></i> Көшіруді бастау</div><? endif ?>
			<div class="mg_log"></div>
		<? endif ?>
	</div>
</div>

<style>
	.wb_box p { margin: 8px 0 12px; line-height: 1.5; }
	.mg_log { margin-top: 14px; display: grid; gap: 6px; }
	.mg_row { display: flex; gap: 10px; align-items: center; font-size: 14px; }
	.mg_row img { width: 40px; height: 40px; object-fit: cover; border-radius: 8px; }
	.mg_bad { color: #dc2626; }
</style>
<script>
	(function () {
		var btn = document.querySelector('.mg_go'), log = document.querySelector('.mg_log'), skip = [], ok = 0;
		if (!btn) return;
		function step() {
			var fd = new FormData(); fd.append('skip', skip.join(','));
			fetch('?run=1', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
				if (!d.ok) { log.insertAdjacentHTML('beforeend', '<div class="mg_bad">' + d.msg + '</div>'); btn.classList.remove('wb_btn_wait'); return; }
				d.done.forEach(function (x) { ok++; log.insertAdjacentHTML('afterbegin', '<div class="mg_row"><img src="' + x.url + '" alt=""> ✓ ' + (x.n || ('#' + x.id)) + '</div>'); });
				d.fail.forEach(function (x) { skip.push(x.id); log.insertAdjacentHTML('afterbegin', '<div class="mg_row mg_bad">✗ ' + (x.n || ('#' + x.id)) + ': ' + x.msg + '</div>'); });
				document.querySelector('.mg_left').textContent = d.left;
				if (d.left > skip.length && (d.done.length || d.fail.length)) step();
				else { btn.classList.remove('wb_btn_wait'); btn.innerHTML = 'Дайын: ' + ok + ' фото көшірілді' + (skip.length ? ', ' + skip.length + ' қате' : ''); }
			}).catch(function () { btn.classList.remove('wb_btn_wait'); log.insertAdjacentHTML('afterbegin', '<div class="mg_bad">Байланыс қатесі, қайта басыңыз</div>'); });
		}
		btn.addEventListener('click', function () { if (btn.classList.contains('wb_btn_wait')) return; btn.classList.add('wb_btn_wait'); btn.textContent = 'Көшіріп жатырмыз...'; step(); });
	})();
</script>

<? include "../block/footer.php"; ?>
