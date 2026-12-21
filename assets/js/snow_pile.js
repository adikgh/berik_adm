// Футерге жиналатын қар + екі кейіпкер (шана тепкен бала, аққала жасап жатқан бала). theme.js-тен кейін жүктеледі.
// Баптауы dev ▸ Админ темасы: adm_snow_pile, adm_snow_pile_max (%), adm_snow_kids. Деңгей браузерде (localStorage bp_pile) өсіп отырады.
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
		box.classList.toggle('bp_pile_kids', !!T.kids && H >= 70 && W >= 700);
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

	var SLED = '<svg viewBox="0 0 240 130" aria-hidden="true"><defs>'
		+ '<radialGradient id="bpk_sk" cx=".4" cy=".35" r=".7"><stop offset="0" stop-color="#ffe0c4"/><stop offset="1" stop-color="#e0a57d"/></radialGradient>'
		+ '<linearGradient id="bpk_rd" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff6b5e"/><stop offset="1" stop-color="#c8322a"/></linearGradient>'
		+ '<linearGradient id="bpk_bl" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4f8de8"/><stop offset="1" stop-color="#2a5bb0"/></linearGradient>'
		+ '<linearGradient id="bpk_wd" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#c98b52"/><stop offset="1" stop-color="#8a5326"/></linearGradient>'
		+ '<linearGradient id="bpk_hl" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#d7e4ec"/></linearGradient>'
		+ '</defs>'
		+ '<path d="M-20 130 C-6 80 6 38 30 36 C70 36 110 66 150 94 C185 116 215 124 250 128 L250 130Z" fill="url(#bpk_hl)"/>'
		+ '<path d="M-6 80 C4 50 14 37 30 36 C70 36 110 66 150 94 C185 116 215 124 250 128" fill="none" stroke="rgba(110,145,170,.35)" stroke-width="1.2" transform="translate(0,-1.2)"/>'
		+ '<path d="M-6 80 C4 50 14 37 30 36 C70 36 110 66 150 94 C185 116 215 124 250 128" fill="none" stroke="#fff" stroke-width="2.5"/>'
		+ '<g class="bpk_sled_go bpk_sh"><g transform="rotate(24 40 30)">'
		+ '<ellipse cx="40" cy="44" rx="30" ry="3" fill="rgba(60,90,120,.18)"/>'
		+ '<path d="M10 40 H62 Q72 40 70 32" fill="none" stroke="#7a4a22" stroke-width="2.6" stroke-linecap="round"/>'
		+ '<rect x="12" y="30" width="48" height="6" rx="2.5" fill="url(#bpk_wd)"/>'
		+ '<line x1="20" y1="36" x2="20" y2="40" stroke="#7a4a22" stroke-width="2.2"/><line x1="50" y1="36" x2="50" y2="40" stroke="#7a4a22" stroke-width="2.2"/>'
		+ '<path d="M36 28 Q46 26 58 27 L60 31 Q48 33 36 32Z" fill="url(#bpk_bl)"/>'
		+ '<ellipse cx="60" cy="29.5" rx="4" ry="3" fill="#2b2f36"/>'
		+ '<rect x="22" y="10" width="17" height="21" rx="8" fill="url(#bpk_rd)"/>'
		+ '<path d="M36 16 Q46 19 54 22" fill="none" stroke="#c8322a" stroke-width="5" stroke-linecap="round"/>'
		+ '<circle cx="55" cy="22.5" r="3" fill="#2a5bb0"/>'
		+ '<path d="M56 23 Q63 25 68 31" fill="none" stroke="#6b3e1a" stroke-width="1.2"/>'
		+ '<circle cx="31" cy="4" r="8" fill="url(#bpk_sk)"/>'
		+ '<path d="M23 2 Q31 -9 39 2Z" fill="url(#bpk_bl)"/><circle cx="31" cy="-6" r="2.6" fill="#fff"/>'
		+ '<path d="M23 11 Q31 15 39 11" fill="none" stroke="#f2c230" stroke-width="3.2" stroke-linecap="round"/>'
		+ '<circle cx="34.5" cy="4" r="1" fill="#2b2f36"/><path d="M33 7.5 Q35 8.8 37 7.5" fill="none" stroke="#9b4a3a" stroke-width=".9"/>'
		+ '<circle cx="36.5" cy="6.3" r="1.6" fill="rgba(255,120,120,.45)"/>'
		+ '</g></g>'
		+ '<g class="bpk_puff"><circle cx="0" cy="0" r="4" fill="#fff"/><circle cx="-6" cy="2" r="3" fill="#fff"/><circle cx="-11" cy="-1" r="2" fill="#fff"/></g>'
		+ '</svg>';

	var SNOWMAN = '<svg viewBox="0 0 220 140" aria-hidden="true"><defs>'
		+ '<radialGradient id="bpk_sb" cx=".38" cy=".32" r=".75"><stop offset="0" stop-color="#ffffff"/><stop offset=".65" stop-color="#eef4f8"/><stop offset="1" stop-color="#bccfdc"/></radialGradient>'
		+ '<radialGradient id="bpk_sk2" cx=".4" cy=".35" r=".7"><stop offset="0" stop-color="#ffe0c4"/><stop offset="1" stop-color="#e0a57d"/></radialGradient>'
		+ '<linearGradient id="bpk_gr" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3fd08f"/><stop offset="1" stop-color="#0c8f59"/></linearGradient>'
		+ '<linearGradient id="bpk_pk" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff8db3"/><stop offset="1" stop-color="#d94a7c"/></linearGradient>'
		+ '<linearGradient id="bpk_hat" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#1d2124"/><stop offset=".5" stop-color="#3a4046"/><stop offset="1" stop-color="#15181a"/></linearGradient>'
		+ '</defs>'
		+ '<ellipse cx="100" cy="132" rx="90" ry="7" fill="rgba(60,90,120,.15)"/>'
		// аққала
		+ '<circle cx="80" cy="108" r="26" fill="url(#bpk_sb)"/>'
		+ '<circle cx="80" cy="70" r="19" fill="url(#bpk_sb)"/>'
		+ '<circle cx="80" cy="64" r="1.8" fill="#2b2f36"/><circle cx="80" cy="73" r="1.8" fill="#2b2f36"/><circle cx="80" cy="100" r="2" fill="#2b2f36"/>'
		+ '<path d="M62 66 L40 52 M46 56 L40 58 M46 56 L44 49" fill="none" stroke="#6b3e1a" stroke-width="2.2" stroke-linecap="round"/>'
		+ '<path d="M97 62 Q104 52 112 50" fill="none" stroke="#6b3e1a" stroke-width="2.2" stroke-linecap="round"/>'
		+ '<path d="M64 56 Q80 62 96 56 L97 61 Q80 67 63 61Z" fill="#d93b3b"/><path d="M90 60 L94 76 L88 76Z" fill="#c22f2f"/>'
		+ '<g class="bpk_head">'
		+ '<circle cx="80" cy="38" r="14" fill="url(#bpk_sb)"/>'
		+ '<circle cx="75" cy="35" r="1.7" fill="#2b2f36"/><circle cx="85" cy="35" r="1.7" fill="#2b2f36"/>'
		+ '<path d="M80 39 L94 41.5 L80 42.5Z" fill="#f08a24"/>'
		+ '<path d="M74 45 Q80 48.5 86 45" fill="none" stroke="#2b2f36" stroke-width="1.3" stroke-linecap="round" stroke-dasharray="0.1 3"/>'
		+ '<rect x="68" y="24" width="24" height="3.5" rx="1.5" fill="url(#bpk_hat)"/><rect x="72" y="11" width="16" height="14" rx="2" fill="url(#bpk_hat)"/><rect x="72" y="20" width="16" height="2.6" fill="#d93b3b"/>'
		+ '</g>'
		// бала
		+ '<g class="bpk_kid2 bpk_sh">'
		+ '<rect x="140" y="104" width="7" height="22" rx="3" fill="#3a4a7a"/><rect x="151" y="104" width="7" height="22" rx="3" fill="#2e3c66"/>'
		+ '<ellipse cx="143" cy="127" rx="6" ry="3.5" fill="#2b2f36"/><ellipse cx="155" cy="127" rx="6" ry="3.5" fill="#2b2f36"/>'
		+ '<rect x="136" y="76" width="26" height="34" rx="11" fill="url(#bpk_gr)"/>'
		+ '<g class="bpk_arm"><path d="M139 84 Q124 80 112 72" fill="none" stroke="#0c8f59" stroke-width="7" stroke-linecap="round"/><circle cx="111" cy="71" r="4.2" fill="url(#bpk_pk)"/></g>'
		+ '<path d="M159 84 Q164 96 160 104" fill="none" stroke="#0a7a4c" stroke-width="7" stroke-linecap="round"/><circle cx="160" cy="105" r="4.2" fill="url(#bpk_pk)"/>'
		+ '<path d="M138 78 Q149 84 160 78" fill="none" stroke="#f2c230" stroke-width="4" stroke-linecap="round"/>'
		+ '<circle cx="149" cy="64" r="11" fill="url(#bpk_sk2)"/>'
		+ '<path d="M138 62 Q149 46 160 62Z" fill="url(#bpk_pk)"/><circle cx="149" cy="50" r="3.4" fill="#fff"/>'
		+ '<circle cx="144" cy="65" r="1.2" fill="#2b2f36"/><path d="M142 69.5 Q144.5 71.5 147 69.5" fill="none" stroke="#9b4a3a" stroke-width="1"/>'
		+ '<circle cx="141" cy="68" r="2" fill="rgba(255,120,120,.45)"/>'
		+ '</g>'
		+ '<g class="bpk_ball"><circle cx="186" cy="124" r="9" fill="url(#bpk_sb)"/></g>'
		+ '</svg>';

	function build() {
		box = document.createElement('div');
		box.id = 'bp_pile'; box.setAttribute('aria-hidden', 'true');
		cv = document.createElement('canvas'); cx = cv.getContext('2d');
		box.appendChild(cv);
		if (T.kids) {
			var a = document.createElement('div'); a.className = 'bp_kid bp_kid_sled'; a.innerHTML = SLED;
			var b = document.createElement('div'); b.className = 'bp_kid bp_kid_snow'; b.innerHTML = SNOWMAN;
			box.appendChild(a); box.appendChild(b);
		}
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
