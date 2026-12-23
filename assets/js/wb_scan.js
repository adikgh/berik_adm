// Накладнойды ЖИ оқып жатқандағы анимация (user 2026-12-23, Instagram рилі бойынша, өз стилімізде): қағаз астынан бастап
// жарық талшықтарға айналып, төмендегі «Оқып жатыр» жолағына құйылады; жауап келгенде қалғаны құйылып, оқылған тауарлар шығады.
// Іске қосатын: aiWait (assets/js/fun.js), тек /waybill/ai.php сұрауында. Дизайны: assets/css/wb_scan.css
(function () {
	if (window.wbScan) return;
	var ROWS = 5, H = 320, PW = 140, PH = 190, PT = 20, PY = 286; // сахна биіктігі, қағаз өлшемі мен жоғарғы шеті, жолақ ортасы (wb_scan.css-пен бірдей)
	var POUR = 1900, OPEN = 1500, HOLD = 1500, N = 44;            // құйылу, тауарлардың ашылуы, көрініп тұруы (мс); талшық саны
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function fmt(v) { return String(Math.round(+v || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0'); }
	function clamp(t) { return t < 0 ? 0 : t > 1 ? 1 : t; }
	function ease(t) { return (1 - Math.cos(Math.PI * clamp(t))) / 2; }
	function sum(i) { return +i.sum || (+i.qty || 0) * (+i.price || 0); }

	// el — сахна орны; files — таңдалған файлдар (болмаса қағаз сызылып көрсетіледі)
	function mount(el, files) {
		files = Array.prototype.slice.call(files || []);
		var calm = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
		var img = files.filter(function (f) { return /^image\//.test(f.type); })[0], url = '';
		var lines = ''; for (var i = 0; i < 9; i++) lines += '<i style="width:' + [62, 88, 74, 92, 68, 84, 78, 90, 46][i] + '%"></i>';
		el.className = 'wbs' + (calm ? ' wbs_calm' : '');
		el.innerHTML = '<div class="wbs_p"><div class="wbs_ln">' + lines + '</div></div><canvas class="wbs_cv"></canvas><div class="wbs_rows"></div>'
			+ '<div class="wbs_pill"><u></u><span>Оқып жатыр</span></div>';
		var paper = el.querySelector('.wbs_p'), rows = el.querySelector('.wbs_rows'), pill = el.querySelector('.wbs_pill'), bar = pill.querySelector('u'), lab = pill.querySelector('span'), cv = el.querySelector('canvas');
		var W = el.clientWidth || 340, dpr = Math.min(2, window.devicePixelRatio || 1), cx = cv.getContext('2d'), CX = W / 2;
		cv.width = W * dpr; cv.height = H * dpr; cx.scale(dpr, dpr); cx.lineCap = 'round';

		// фотоның өзі қағаз болып көрінеді
		if (img && window.URL) {
			url = URL.createObjectURL(img);
			var im = new Image();
			im.onload = function () { if (dead) return; paper.appendChild(im); requestAnimationFrame(function () { im.className = 'wbs_im wbs_im_on'; }); };
			im.className = 'wbs_im'; im.alt = ''; im.src = url;
		}

		var dead = 0, raf = 0, t0 = performance.now(), fin = null, p = 0, glow = 0, last = t0, txt = '', kk = 0; // kk — жауап келген сәттегі талшық күші
		// әр талшықтың өз орны, жылдамдығы, тербелісі
		var th = []; for (i = 0; i < N; i++) th.push({ u: (i + .5) / N + (Math.random() - .5) / N, s: .5 + Math.random() * .8, f: Math.random() * 6.283, w: .5 + Math.random() * .9, a: .22 + Math.random() * .5, e: (Math.random() - .5) * 9, d: Math.random() });
		function label(s) { if (s !== txt) { txt = s; lab.textContent = s; } }
		function light(x, y, r, a) {
			var g = cx.createRadialGradient(x, y, 0, x, y, r);
			g.addColorStop(0, 'rgba(214,255,234,' + a + ')'); g.addColorStop(.35, 'rgba(63,208,143,' + a * .45 + ')'); g.addColorStop(1, 'rgba(14,167,104,0)');
			cx.fillStyle = g; cx.fillRect(x - r, y - r, r * 2, r * 2);
		}
		// y — қағаздың жанып тұрған шеті, k — талшық күші (0..1), t — мс
		function draw(t, y, k, bloom) {
			cx.clearRect(0, 0, W, H); cx.globalCompositeOperation = 'lighter';
			if (glow > .01) {
				cx.save(); cx.translate(CX, PY); cx.scale(1.7, 1); light(0, 0, 62 + 6 * Math.sin(t / 700), .75 * glow); cx.restore();
			}
			if (bloom > .01) { cx.save(); cx.translate(CX, PY); cx.scale(1.25, 1); light(0, 0, 330, .5 * bloom); cx.restore(); }
			if (k > .01) {
				var pw = PW - 4, top = PY - 14, d = top - y;
				for (var i = 0; i < N; i++) {
					var q = th[i], x = CX + (q.u - .5) * pw, sw = Math.sin(t / 620 * q.s + q.f), a = q.a * k;
					// шеттен жоғары жылтыр ұштар
					var h = 5 + 9 * Math.abs(Math.sin(t / 380 * q.s + q.f * 2));
					cx.strokeStyle = 'rgba(225,255,240,' + (a * .9).toFixed(3) + ')'; cx.lineWidth = q.w + .5;
					cx.beginPath(); cx.moveTo(x, y + 2); cx.lineTo(x + sw * 1.2, y - h); cx.stroke();
					// жолаққа құйылатын талшық
					var ex = CX + q.e, c1x = x + sw * 5, c1y = y + d * .42, c2x = CX + (q.u - .5) * 26 + sw * 4, c2y = y + d * .55;
					cx.strokeStyle = 'rgba(120,235,180,' + (a * .75).toFixed(3) + ')'; cx.lineWidth = q.w;
					cx.beginPath(); cx.moveTo(x, y); cx.bezierCurveTo(c1x, c1y, c2x, c2y, ex, top); cx.stroke();
					// бойымен ағып түсетін ұшқын
					var m = (t / 1500 * q.s + q.d) % 1, n = 1 - m, z = Math.sin(Math.PI * m);
					cx.fillStyle = 'rgba(240,255,248,' + (z * .9 * k).toFixed(3) + ')';
					cx.beginPath(); cx.arc(n * n * n * x + 3 * n * n * m * c1x + 3 * n * m * m * c2x + m * m * m * ex, n * n * n * y + 3 * n * n * m * c1y + 3 * n * m * m * c2y + m * m * m * top, .6 + q.w * .7, 0, 6.283); cx.fill();
				}
			}
			cx.globalCompositeOperation = 'source-over';
		}
		function frame(now) {
			if (dead) return;
			var t = now - t0, k, bloom = 0, dt = Math.min(60, now - last); last = now;
			if (!fin) {
				// жауаптың қашан келері белгісіз: қағаз баяулап ериді, бірақ 72%-дан аспайды
				p = t < 900 ? 0 : .72 * (1 - Math.exp(-(t - 900) / 26000)) + .06 * ease((t - 900) / 1600);
				k = ease((t - 700) / 1400);
				var s = Math.floor(t / 1000); label('Оқып жатыр · ' + (s >= 60 ? Math.floor(s / 60) + ' мин ' : '') + s % 60 + ' сек');
			} else {
				var f = now - fin.t, e = ease(f / POUR);
				p = fin.p + (1 - fin.p) * e;
				k = Math.max(fin.k, ease(f / 500)) * (1 - ease((f - POUR + 250) / 700));
				label('Оқылды ' + Math.round(fin.n * e) + '/' + fin.n);
				bloom = f < POUR - 200 ? 0 : ease((f - POUR + 200) / 650) * (1 - ease((f - POUR - 450) / 1100));
				if (f > POUR && !fin.on) { fin.on = 1; el.classList.add('wbs_done'); }
				fin.tick(ease((f - POUR) / OPEN));
				if (f > POUR + OPEN + HOLD) return end();
			}
			if (!fin) kk = k;
			glow += ((fin && fin.on ? .28 : k) - glow) * Math.min(1, dt / 350);
			var y = PT + PH * (1 - p), b = PH * p, cut = p ? 'linear-gradient(to top,transparent ' + b.toFixed(1) + 'px,#000 ' + (b + 16 * Math.min(1, p * 12)).toFixed(1) + 'px)' : 'none'; // шеті жұмсақ ериді
			paper.style.webkitMaskImage = cut; paper.style.maskImage = cut;
			bar.style.transform = 'scaleX(' + p.toFixed(4) + ')';
			draw(t, y, k, bloom); raf = requestAnimationFrame(frame);
		}
		function end() { var f = fin; if (f && f.cb) { var cb = f.cb; f.cb = null; clearTimeout(f.tm); f.tick(1); cb(); } }

		// жауап келді: қағаздың қалғаны құйылып, тауарлар ашылады; tick(0..1) — жалпы сома санағы үшін
		function finish(items, tick, cb) {
			if (dead || fin) return;
			var top = items.length > ROWS ? items.slice(0, ROWS - 1) : items, max = 1;
			top.forEach(function (i) { max = Math.max(max, sum(i)); });
			rows.innerHTML = top.map(function (i, j) {
				return '<div class="wbs_r" style="transition-delay:' + j * 130 + 'ms"><b>' + esc(i.name) + '</b><em>' + (i.qty ? esc(String(i.qty).replace('.', ',') + ' ' + (i.unit || '')) : '') + '</em><span>' + fmt(sum(i)) + '<span class="tg_sym">₸</span></span><u style="width:' + Math.max(4, Math.round(sum(i) / max * 100)) + '%;transition-delay:' + (250 + j * 130) + 'ms"></u></div>';
			}).join('') + (items.length > top.length ? '<div class="wbs_r wbs_more" style="transition-delay:' + top.length * 130 + 'ms">тағы ' + (items.length - top.length) + ' тауар</div>' : '');
			rows.offsetWidth;
			fin = { t: performance.now(), p: p, k: kk, n: items.length, tick: tick, cb: cb };
			fin.tm = setTimeout(end, POUR + OPEN + HOLD + 1500); // қойынды жасырын болып, кадр тоқтаса да терезе жабылады
			if (calm) { el.classList.add('wbs_done'); paper.classList.add('wbs_off'); bar.style.transform = 'none'; label('Оқылды ' + fin.n + '/' + fin.n); tick(1); clearTimeout(fin.tm); fin.tm = setTimeout(end, 2000); }
		}
		if (!calm) raf = requestAnimationFrame(frame);
		return { finish: finish, skip: end, stop: function () { dead = 1; cancelAnimationFrame(raf); if (fin) clearTimeout(fin.tm); if (url) URL.revokeObjectURL(url); } };
	}
	window.wbScan = { mount: mount, sum: sum, fmt: fmt };
})();
