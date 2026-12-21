<? // ОПиУ/РНП ашылғанда жарнама шығынын фонда жаңартады (ads/sync.php?auto=1, 2 сағатта бір рет); жаңа дерек келсе бет қайта жүктеледі ?>
<script>
(function () {
	if (window._ads_sync) return; window._ads_sync = 1;
	fetch('/ads/sync.php?auto=1', { credentials: 'same-origin' }).then(function (r) { return r.json() }).then(function (j) {
		window._ads_sync = 0;
		if (j && j.changed) location.reload();
	}).catch(function () { window._ads_sync = 0 });
})();
</script>
