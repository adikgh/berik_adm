// Админ темасы: Жарық / Қараңғы / Авто ауыстырғышы және қар жауу (баптауы dev ▸ Тема, config/theme.php).
// Класс пен dark.css бет басында block/head.php-да қойылады; мұнда тек ауыстыру мен қар.
(function () {
	var T = window.BP_THEME;
	if (!T) return;
	var d = document.documentElement;
	var mq = window.matchMedia ? matchMedia('(prefers-color-scheme: dark)') : null;
	function store(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
	function snowOn() { return d.classList.contains('bp-snow'); }

	// ---------- тема ----------
	function isDark(m) { return m === 'dark' || (m === 'auto' && !!mq && mq.matches); }
	function apply(anim) {
		var dk = T.dark && isDark(T.mode);
		var css = document.querySelectorAll('link.bp_dark_css');
		for (var i = 0; i < css.length; i++) css[i].media = 'all';
		if (anim) { d.classList.add('bp-tr'); clearTimeout(apply.t); apply.t = setTimeout(function () { d.classList.remove('bp-tr'); }, 350); }
		d.classList.toggle('bp-dark', dk);
		var tc = document.querySelector('meta[name=theme-color]');
		if (tc) tc.content = dk ? '#0f1311' : '#0EA768';
		mark();
	}
	function mark() {
		var b = document.querySelectorAll('.acc_th_i');
		for (var i = 0; i < b.length; i++) b[i].classList.toggle('acc_th_act', b[i].getAttribute('data-th') === T.mode);
		var s = document.querySelectorAll('.acc_sn');
		for (var j = 0; j < s.length; j++) { s[j].classList.toggle('acc_sn_on', snowOn()); s[j].setAttribute('aria-checked', snowOn() ? 'true' : 'false'); }
	}
	document.addEventListener('click', function (e) {
		var b = e.target.closest && e.target.closest('.acc_th_i');
		if (b) {
			e.preventDefault(); e.stopPropagation();
			T.mode = b.getAttribute('data-th');
			store('bp_theme', T.mode);
			apply(true);
			return;
		}
		var s = e.target.closest && e.target.closest('.acc_sn');
		if (s) { e.preventDefault(); e.stopPropagation(); toggleSnow(); }
	}, true);
	document.addEventListener('keydown', function (e) {
		if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('acc_sn')) { e.preventDefault(); toggleSnow(); }
	});
	if (mq) {
		var ch = function () { if (T.mode === 'auto') apply(true); };
		if (mq.addEventListener) mq.addEventListener('change', ch); else if (mq.addListener) mq.addListener(ch);
	}
	// басқа қойындыда ауыстырса, мұнда да
	window.addEventListener('storage', function (e) {
		if (e.key === 'bp_theme' && e.newValue && T.dark) { T.mode = e.newValue; apply(false); }
		if (e.key === 'bp_snow' && T.snow && (e.newValue !== '0') !== snowOn()) toggleSnow(true);
	});
	if (window.jQuery) jQuery(document).on('ajx:done', mark);

	// ---------- қар ----------
	function toggleSnow(noSave) {
		var on = !snowOn();
		d.classList.toggle('bp-snow', on);
		d.classList.toggle('bp-winter', on && !!T.snow_cap);
		if (noSave !== true) store('bp_snow', on ? '1' : '0');
		if (on) Snow.start(); else Snow.stop();
		mark();
	}

	var Snow = (function () {
		var cv, cx, W, H, dpr, fl = [], raf = 0, last = 0, t0 = 0, run = false;
		var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
		function count() {
			var base = [0, 25, 55, 110][T.snow_n] || 55;
			return Math.min(240, Math.round(base * (W * H) / (1440 * 900)) + 8);
		}
		function flake(top) {
			var big = Math.random() < 0.06;
			var r = big ? 3.5 + Math.random() * 3 : 0.7 + Math.random() * 1.8;
			return {
				x: Math.random() * W, y: top ? -10 - Math.random() * 40 : Math.random() * H,
				r: r, big: big,
				vy: (big ? 0.35 : 0.3 + r * 0.22) * (0.75 + Math.random() * 0.5),
				sw: 0.4 + Math.random() * 1.1, ph: Math.random() * 6.28, fr: 0.6 + Math.random() * 1.2,
				a: big ? 0.4 + Math.random() * 0.25 : 0.3 + Math.random() * 0.45,
				rot: Math.random() * 6.28, vr: (Math.random() - 0.5) * 0.02
			};
		}
		function size() {
			dpr = Math.min(window.devicePixelRatio || 1, 1.5);
			W = window.innerWidth; H = window.innerHeight;
			cv.width = Math.round(W * dpr); cv.height = Math.round(H * dpr);
			cx.setTransform(dpr, 0, 0, dpr, 0, 0);
			var n = count();
			while (fl.length < n) fl.push(flake(false));
			if (fl.length > n) fl.length = n;
		}
		function star(f, col) {
			cx.save();
			cx.translate(f.x, f.y); cx.rotate(f.rot);
			cx.strokeStyle = col; cx.lineWidth = 1.1; cx.lineCap = 'round';
			cx.beginPath();
			for (var i = 0; i < 6; i++) {
				var a = i * Math.PI / 3, c = Math.cos(a), s = Math.sin(a), r = f.r, b = r * 0.55, k = r * 0.28;
				cx.moveTo(0, 0); cx.lineTo(c * r, s * r);
				// бұтақшалар
				var bx = c * b, by = s * b, a1 = a + 0.6, a2 = a - 0.6;
				cx.moveTo(bx, by); cx.lineTo(bx + Math.cos(a1) * k, by + Math.sin(a1) * k);
				cx.moveTo(bx, by); cx.lineTo(bx + Math.cos(a2) * k, by + Math.sin(a2) * k);
			}
			cx.stroke();
			cx.restore();
		}
		function frame(ts) {
			if (!run) return;
			raf = requestAnimationFrame(frame);
			var dt = last ? Math.min(3, (ts - last) / 16.67) : 1; last = ts;
			var t = (ts - t0) / 1000;
			var dark = d.classList.contains('bp-dark');
			var wind = Math.sin(t * 0.13) * 0.35 + Math.sin(t * 0.047) * 0.25;
			cx.clearRect(0, 0, W, H);
			var dot = dark ? '226,236,232' : '160,192,214'; // қараңғыда ақшыл-сұр, көзге батпасын
			for (var i = 0; i < fl.length; i++) {
				var f = fl[i];
				f.y += f.vy * dt;
				f.x += (Math.sin(t * f.fr + f.ph) * f.sw * 0.35 + wind) * dt;
				f.rot += f.vr * dt;
				if (f.y - f.r > H) { fl[i] = flake(true); continue; }
				if (f.x > W + 12) f.x = -12; else if (f.x < -12) f.x = W + 12;
				if (f.big) { star(f, 'rgba(' + dot + ',' + f.a + ')'); continue; }
				cx.beginPath();
				cx.fillStyle = 'rgba(' + dot + ',' + f.a + ')';
				cx.arc(f.x, f.y, f.r, 0, 6.2832);
				cx.fill();
			}
		}
		function start() {
			if (reduce || run) return;
			if (!cv) {
				cv = document.createElement('canvas');
				cv.id = 'bp_snow'; cv.setAttribute('aria-hidden', 'true');
				document.body.appendChild(cv);
				cx = cv.getContext('2d');
				window.addEventListener('resize', function () { if (run) size(); });
			}
			cv.style.display = '';
			size();
			run = true; last = 0; t0 = performance.now();
			raf = requestAnimationFrame(frame);
		}
		function stop() {
			run = false; cancelAnimationFrame(raf);
			if (cv) { cx.clearRect(0, 0, W, H); cv.style.display = 'none'; }
		}
		// жасырын қойындыда тоқтайды: процессор бос тұрсын
		document.addEventListener('visibilitychange', function () {
			if (document.hidden) { if (run) { run = false; cancelAnimationFrame(raf); Snow._p = 1; } }
			else if (Snow._p) { Snow._p = 0; if (snowOn()) { run = true; last = 0; raf = requestAnimationFrame(frame); } }
		});
		return { start: start, stop: stop };
	})();

	mark();
	if (snowOn()) Snow.start();
})();
