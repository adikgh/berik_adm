// Футердің үстіне жиналатын қар. theme.js-тен кейін жүктеледі.
// Баптауы dev ▸ Админ темасы: adm_snow_pile, adm_snow_pile_max (%). Деңгей браузерде (localStorage bp_pile) өсіп отырады.
(function () {
	var T = window.BP_THEME;
	if (!T || !T.snow || !T.pile) return;
	var d = document.documentElement;
	var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
	var MAX = Math.min(0.3, Math.max(0.03, (T.pile_max || 15) / 100));
	var MIN = 0.025, GROW = 8 * 60; // секундта: 8 минутта ең биік деңгейге жетеді
	var box, cv, cx, W = 0, H = 0, dpr = 1, lv = MIN, raf = 0, t0 = 0, glints = [], layers = [];

	function load() {
		try {
			var s = JSON.parse(localStorage.getItem('bp_pile') || 'null');
			if (s && s.l) { lv = Math.min(MAX, s.l); return; }
		} catch (e) {}
		lv = MIN;
	}
	function save() { try { localStorage.setItem('bp_pile', JSON.stringify({ l: lv, t: Date.now() })); } catch (e) {} }

	function seedLayers() {
		layers = [];
		for (var i = 0; i < 3; i++) {
			var w = [];
			for (var k = 0; k < 4; k++) w.push({ a: 0.25 + Math.random() * 0.75, f: (0.6 + k * 1.7 + Math.random()) * Math.PI * 2, p: Math.random() * 6.28 });
			layers.push({ base: [1, 0.8, 0.6][i], amp: [0.45, 0.35, 0.28][i], w: w }); // артқысы биік: үш толқын қабаты көрінсін
		}
	}
	function waveY(L, x, h) { // x 0..1 → биіктік (0 = төменгі шет)
		var s = 0, n = 0;
		for (var k = 0; k < L.w.length; k++) { s += L.w[k].a * Math.sin(x * L.w[k].f + L.w[k].p); n += L.w[k].a; }
		return h * L.base * (1 - L.amp * 0.5 + L.amp * 0.5 * (s / n));
	}
	function colors() {
		return d.classList.contains('bp-dark')
			? [['#5b6b74', '#3c4950'], ['#8797a0', '#55646c'], ['#cfd9de', '#8c9ba3']]
			: [['#c3d5e2', '#a9c0d0'], ['#e2ecf3', '#bfd2df'], ['#ffffff', '#d6e3ec']];
	}
	function size() {
		H = Math.round(window.innerHeight * lv);
		W = box.clientWidth || window.innerWidth;
		dpr = Math.min(window.devicePixelRatio || 1, 1.5);
		cv.width = Math.round(W * dpr); cv.height = Math.round((H + 40) * dpr);
		cv.style.height = (H + 40) + 'px';
		cx.setTransform(dpr, 0, 0, dpr, 0, 0);
		box.style.height = H + 'px';
		d.style.setProperty('--bp-pile', H + 'px');
		var n = Math.round(W / 40);
		while (glints.length < n) glints.push({ x: Math.random(), y: Math.random(), p: Math.random() * 6.28, s: 0.5 + Math.random() });
	}
	function draw(t) {
		var c = colors(), top = 40; // жоғарғы 40px толқын шыңдары үшін
		cx.clearRect(0, 0, W, H + top);
		for (var i = 0; i < layers.length; i++) {
			var L = layers[i], g = cx.createLinearGradient(0, top, 0, H + top);
			g.addColorStop(0, c[i][0]); g.addColorStop(1, c[i][1]);
			cx.beginPath();
			cx.moveTo(0, H + top);
			for (var x = 0; x <= W; x += 8) cx.lineTo(x, H + top - waveY(L, x / W, H + top * 0.6));
			cx.lineTo(W, H + top);
			cx.closePath();
			cx.fillStyle = g;
			cx.fill();
			// шыңның жылтыры: көлемді болсын
			cx.beginPath();
			for (var x2 = 0; x2 <= W; x2 += 8) { var y2 = H + top - waveY(L, x2 / W, H + top * 0.6) + 1.5; x2 ? cx.lineTo(x2, y2) : cx.moveTo(x2, y2); }
			cx.strokeStyle = i == 2 ? 'rgba(255,255,255,.95)' : 'rgba(255,255,255,.5)';
			cx.lineWidth = 2;
			cx.stroke();
			// шыңның үстіндегі жіңішке көлеңке: ақ қар ақ фонда да көрінсін
			cx.save(); cx.translate(0, -1.5);
			cx.beginPath();
			for (var x3 = 0; x3 <= W; x3 += 8) { var y3 = H + top - waveY(L, x3 / W, H + top * 0.6); x3 ? cx.lineTo(x3, y3) : cx.moveTo(x3, y3); }
			cx.strokeStyle = 'rgba(110,145,170,' + (i == 2 ? .35 : .22) + ')'; cx.lineWidth = 1.2; cx.stroke();
			cx.restore();
		}
		// жарқыраған ұшқындар
		var L3 = layers[2];
		for (var j = 0; j < glints.length; j++) {
			var gl = glints[j], gx = gl.x * W, ytop = H + top - waveY(L3, gl.x, H + top * 0.6);
			var gy = ytop + 4 + gl.y * Math.max(4, H * 0.6);
			var a = Math.max(0, Math.sin(t / 700 * gl.s + gl.p)); a = a * a * a;
			if (a < 0.05) continue;
			cx.fillStyle = 'rgba(255,255,255,' + (0.9 * a).toFixed(2) + ')';
			cx.beginPath(); cx.arc(gx, gy, 1.1 + a, 0, 6.2832); cx.fill();
		}
	}
	var last = 0, lastSave = 0;
	function frame(ts) {
		raf = requestAnimationFrame(frame);
		if (ts - last < 80) return; // ~12 кадр: ұшқындар үшін жетеді
		var dt = last ? (ts - last) / 1000 : 0; last = ts;
		if (lv < MAX) {
			var old = Math.round(window.innerHeight * lv);
			lv = Math.min(MAX, lv + (MAX - MIN) * dt / GROW);
			if (Math.round(window.innerHeight * lv) !== old) size();
			if (ts - lastSave > 3000) { save(); lastSave = ts; }
		}
		draw(ts);
	}

	function build() {
		box = document.createElement('div');
		box.id = 'bp_pile'; box.setAttribute('aria-hidden', 'true');
		cv = document.createElement('canvas'); cx = cv.getContext('2d');
		box.appendChild(cv);
		var f = document.querySelector('footer.footer');
		if (f) { f.classList.add('bp_piled'); f.appendChild(box); }
		else { box.classList.add('bp_pile_fixed'); document.body.appendChild(box); }
	}
	function start() {
		if (!box) { build(); load(); seedLayers(); window.addEventListener('resize', size); }
		box.style.display = '';
		d.classList.add('bp-pile');
		size(); draw(0);
		if (!reduce) { cancelAnimationFrame(raf); last = 0; raf = requestAnimationFrame(frame); }
	}
	function stop() {
		cancelAnimationFrame(raf);
		if (box) box.style.display = 'none';
		d.classList.remove('bp-pile');
		save();
	}
	document.addEventListener('visibilitychange', function () {
		if (!box || !d.classList.contains('bp-snow')) return;
		if (document.hidden) { cancelAnimationFrame(raf); save(); } else if (!reduce) { last = 0; raf = requestAnimationFrame(frame); }
	});
	window.addEventListener('pagehide', function () { if (box) save(); });
	// «Қар» тумблері (theme.js) html.bp-snow класын ауыстырады
	new MutationObserver(function () {
		var on = d.classList.contains('bp-snow');
		if (on && (!box || box.style.display === 'none')) start(); else if (!on && box && box.style.display !== 'none') stop();
		else if (on && box) draw(performance.now()); // тема ауысса түсі
	}).observe(d, { attributes: true, attributeFilter: ['class'] });
	if (d.classList.contains('bp-snow')) {
		if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
	}
})();
