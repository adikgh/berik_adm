// «Жұмысты бастау» виджеті мен /start/ беті (block/onboard.php, start/index.php)
(function () {
	function setCookie(n, v) { document.cookie = n + '=' + v + '; path=/; max-age=' + (v ? 31536000 : 0) }
	function ls(k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v) } catch (e) { return null } }

	var w = document.getElementById('ob_w');
	if (w) {
		var cmp = w.getAttribute('data-cmp'), key = 'ob_col_' + cmp, hd = w.querySelector('.ob_hd');
		// жию күйі сақталады; алғаш кішкене түйме болып тұрады (контентті жаппасын)
		var col = ls(key);
		if (col !== '0') w.classList.add('ob_col');
		hd.setAttribute('aria-expanded', w.classList.contains('ob_col') ? 'false' : 'true');
		w.hidden = false;
		function toggle() {
			var c = w.classList.toggle('ob_col');
			ls(key, c ? '1' : '0');
			hd.setAttribute('aria-expanded', c ? 'false' : 'true');
		}
		hd.addEventListener('click', toggle);
		hd.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle() } });
		// X және «Жасыру»: виджет барлық бетте жасырылады; қайта ашу — Аккаунт мәзірі ▸ «Жұмысты бастау» (/start/)
		function hideW(e) { if (e) { e.preventDefault(); e.stopPropagation() } setCookie('ob_hide_' + cmp, '1'); w.remove() }
		var x = w.querySelector('.ob_x');
		if (x) { x.addEventListener('click', hideW); x.addEventListener('keydown', function (e) { e.stopPropagation() }) }
		var hide = w.querySelector('.ob_hide');
		if (hide) hide.addEventListener('click', hideW);
	}

	// /start/: «Әр бетте көрсету» ауыстырғышы
	var pg = document.querySelector('.ob_page'), sw = pg && pg.querySelector('.ob_show');
	if (sw) sw.addEventListener('change', function () {
		var c = pg.getAttribute('data-cmp');
		setCookie('ob_hide_' + c, sw.checked ? '' : '1');
		if (sw.checked) ls('ob_col_' + c, '0');
	});
})();
