<? include "config/core.php";
	// «+ Қосу» терезелері Berik POS программасында: Расход, Смена, Зарплата, Накладной (config/app_web.php).
	// Терезенің өзі сол күйі assets/js/qa_pop.js, мұнда тек толық бет болып бірден ашылады
	if (!$user_id) { header('location: /'); exit; }
	$q = (string)@$_GET['q'];
	if (!in_array((int)@$user_right['positions_id'], [1, 2], true) || !in_array($q, ['exp', 'sh', 'zp', 'wb'], true)) { header('location: /stats/'); exit; }

	// site setting
	$menu_name = 'app_add';
	$page_name = t::w('Quick add', 'Жылдам қосу');
	$qa_on = 1;
	$site_set['footer'] = false;
?>
<? include "block/header.php"; ?>
	<script>document.documentElement.classList.add('bp-app-add');</script>
	<a class="qa_i" id="app_qa" data-qa="<?=$q?>" href="#" hidden></a>
<? include "block/footer.php"; ?>
	<script>
	// Терезе жабылса (Дайын, накладной сақталды), программаға белгі барады да, бет жабылады
	$(function () {
		var m = window.mess, txt = '';
		window.mess = function (t, k) { txt = k === 'ok' ? String(t) : ''; return m.apply(this, arguments); };
		$('#app_qa').trigger('click');
		var o = new MutationObserver(function () {
			if (document.querySelector('.qap')) return;
			o.disconnect();
			if (window.Port) Port.postMessage(JSON.stringify({ close: 1, msg: txt })); else history.back();
		});
		o.observe(document.body, { childList: true });
	});
	</script>
