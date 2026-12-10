<? include "../config/core.php";
	session_write_close(); // жиі сұрау: сессия құлпын бірден босатамыз, бір браузердің басқа сұраулары кезекте тұрмасын (хостинг процесс лимиті, 2026-12-10)

	// Шақыру экраны (2026-12-08): залдағы теледидар. Сол жақта «Дайындалуда», оң жақта «Дайын — алыңыз» нөмірлері.
	// Кухня 2 (Дайын) қойса нөмір оңға өтеді, раздача 4 (Аяқталды) қойса жоғалады. Логинсіз ашылады: ?c=компания&b=точка&t=қолтаңба
	require_once __DIR__.'/../config/client_link.php';
	mysqli_report(MYSQLI_REPORT_OFF);
	$sig = function ($c, $b) { return CLIENT_LINK_SECRET === '' ? '' : substr(hash_hmac('sha256', 'call-screen|'.$c.'|'.$b, CLIENT_LINK_SECRET), 0, 24); };

	$c = (int)@$_GET['c']; $b = (int)@$_GET['b']; $t = (string)@$_GET['t'];
	if (!$c || $t === '' || !hash_equals($sig($c, $b), $t)) {
		// Кірген қызметкер: өз компаниясының қолтаңбалы сілтемесіне жібереміз (сол сілтемені теледидарға ашады)
		if (!empty($user_id) && $company && $sig((int)$company, $b) !== '') { header('location: /call/?c='.(int)$company.($b ? '&b='.$b : '').'&t='.$sig((int)$company, $b)); exit; }
		http_response_code(403); exit('403');
	}

	$list = function () use ($c, $b) {
		$r = ['cook' => [], 'ready' => []];
		$q = db::query("select number, branch_id, order_status from retail_orders where company_id = '$c' and paid = 1 and number is not null
			and order_type in (2, 4) and order_status in (1, 8, 2) and ins_dt > now() - interval 12 hour".($b ? " and branch_id = '$b'" : '')."
			and (preorder_dt is null or preorder_dt < now() + interval 1 hour) order by upd_dt, id limit 80");
		while ($q && $o = mysqli_fetch_assoc($q)) $r[$o['order_status'] == 2 ? 'ready' : 'cook'][] = fun::onum($o);
		return $r;
	};
	if (isset($_GET['json'])) { header('Content-Type: application/json'); header('Cache-Control: no-store'); echo json_encode($list(), JSON_UNESCAPED_UNICODE); exit; }

	$cmp_name = (string)@mysqli_fetch_row(db::query("select name from company where id = '$c'"))[0];
	$l = $list();
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
?><!DOCTYPE html>
<html lang="kk">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<link rel="icon" href="/assets/img/logo/favicon-32.png?v=2">
<title><?=$h($cmp_name)?> · Шақыру</title>
<style>
	* { box-sizing: border-box; margin: 0 }
	html, body { height: 100%; background: #111; color: #fff; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; overflow: hidden }
	.wrap { display: grid; grid-template-columns: 1fr 1.4fr; height: 100% }
	.col { padding: 3vh 3vw; display: flex; flex-direction: column; min-height: 0 }
	.col + .col { background: #0b5d3b }
	h2 { font-size: 4.2vh; font-weight: 600; opacity: .9; margin-bottom: 3vh; line-height: 1.2 }
	h2 small { display: block; font-size: 2.6vh; font-weight: 400; opacity: .7 }
	.nums { display: flex; flex-wrap: wrap; align-content: flex-start; gap: 2vh 2vw; overflow: hidden }
	.n { font-size: 9vh; font-weight: 700; line-height: 1; min-width: 2.2em; padding: .15em .25em; border-radius: .15em; text-align: center; font-variant-numeric: tabular-nums }
	.cook .n { font-size: 7vh; opacity: .75 }
	.ready .n { background: #fff; color: #0b5d3b }
	.ready .n.new { animation: pop 1s ease 3 }
	@keyframes pop { 50% { transform: scale(1.15); background: #ffd54a } }
	.foot { margin-top: auto; padding-top: 2vh; font-size: 2.2vh; opacity: .5 }
	.snd { position: fixed; inset: 0; background: rgba(0,0,0,.6); display: flex; align-items: center; justify-content: center; font-size: 3vh; cursor: pointer }
	@media (orientation: portrait) { .wrap { grid-template-columns: 1fr; grid-template-rows: 1fr 1.6fr } }
	@media (prefers-reduced-motion: reduce) { .ready .n.new { animation: none } }
</style>
</head>
<body>
<div class="wrap">
	<div class="col cook"><h2>Дайындалуда<small>Готовится</small></h2><div class="nums" id="cook"><? foreach ($l['cook'] as $n): ?><div class="n"><?=$h($n)?></div><? endforeach ?></div><div class="foot"><?=$h($cmp_name)?></div></div>
	<div class="col ready"><h2>Дайын — алыңыз<small>Готово — заберите</small></h2><div class="nums" id="ready"><? foreach ($l['ready'] as $n): ?><div class="n"><?=$h($n)?></div><? endforeach ?></div></div>
</div>
<div class="snd" id="snd">Дыбысты қосу үшін басыңыз · Нажмите, чтобы включить звук</div>
<script>
(function () {
	var seen = {}, ac = null, url = location.pathname + location.search + '&json'
	document.querySelectorAll('#ready .n').forEach(function (e) { seen[e.textContent] = 1 })
	document.getElementById('snd').onclick = function () { ac = new (window.AudioContext || window.webkitAudioContext)(); this.remove() }
	function ding() {
		if (!ac) return
		[0, .25].forEach(function (d, i) {
			var o = ac.createOscillator(), g = ac.createGain(), s = ac.currentTime + d
			o.frequency.value = i ? 660 : 880; o.connect(g); g.connect(ac.destination)
			g.gain.setValueAtTime(.3, s); g.gain.exponentialRampToValueAtTime(.001, s + .6); o.start(s); o.stop(s + .6)
		})
	}
	function draw(id, arr, mark) {
		var box = document.getElementById(id), fresh = false
		box.textContent = ''
		arr.forEach(function (n) {
			var d = document.createElement('div'); d.className = 'n'; d.textContent = n
			if (mark && !seen[n]) { d.className += ' new'; fresh = true }
			box.appendChild(d)
		})
		return fresh
	}
	function tick() {
		fetch(url, { cache: 'no-store' }).then(function (r) { return r.json() }).then(function (d) {
			draw('cook', d.cook, false)
			if (draw('ready', d.ready, true)) ding()
			seen = {}; d.ready.forEach(function (n) { seen[n] = 1 })
		}).catch(function () {})
	}
	setInterval(tick, 4000)
	setTimeout(function () { location.reload() }, 6 * 3600 * 1000) // ұзақ тұрған теледидар жаңарып тұрсын
})()
</script>
</body>
</html>
