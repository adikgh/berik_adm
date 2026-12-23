// Накладнойды ЖИ оқып жатқандағы анимация (user 2026-12-23): қағаз үстімен жұмсақ жасыл жарық жүреді,
// жауап келгенде сол жарық қағазды ұшқынға айналдырып, орнына оқылған тауарлар шығады.
// Іске қосатын: aiWait (assets/js/fun.js), тек /waybill/ai.php сұрауында. Дизайны: assets/css/wb_scan.css
(function () {
	if (window.wbScan) return;
	var ROWS = 5, H = 236, PW = 156, PH = 212, PT = 12; // сахна биіктігі, қағаз өлшемі, қағаздың жоғарғы шеті (wb_scan.css-пен бірдей)
	var CYCLE = 5600, UP = 600, DOWN = 2300, HOLD = 1500;
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function fmt(v) { return String(Math.round(+v || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0'); }
	function ease(t) { return t < 0 ? 0 : t > 1 ? 1 : (1 - Math.cos(Math.PI * t)) / 2; }
	function sum(i) { return +i.sum || (+i.qty || 0) * (+i.price || 0); }

	// el — сахна орны; files — таңдалған файлдар (болмаса қағаз сызылып көрсетіледі)
	function mount(el, files) {
		files = Array.prototype.slice.call(files || []);
		var calm = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
		var img = files.filter(function (f) { return /^image\//.test(f.type); })[0], url = '';
		var lines = ''; for (var i = 0; i < 9; i++) lines += '<i style="width:' + [62, 88, 74, 92, 68, 84, 78, 90, 46][i] + '%"></i>';
		el.className = 'wbs' + (calm ? ' wbs_calm' : '');
		el.innerHTML = (files.length > 1 ? '<div class="wbs_p wbs_p2"></div>' : '') + '<div class="wbs_p wbs_p1"><div class="wbs_ln">' + lines + '</div></div>'
			+ '<div class="wbs_rows"></div><div class="wbs_beam"></div><canvas class="wbs_cv"></canvas>';
		var paper = el.querySelector('.wbs_p1'), back = el.querySelector('.wbs_p2'), beam = el.querySelector('.wbs_beam'), rows = el.querySelector('.wbs_rows'), cv = el.querySelector('canvas');
		var W = el.clientWidth || 320, dpr = Math.min(2, window.devicePixelRatio || 1), cx = cv.getContext('2d');
		cv.width = W * dpr; cv.height = H * dpr; cx.scale(dpr, dpr);

		// фотоның өзі қағаз болып көрінеді, ұшқындар түсін содан алады
		var px = null, SW = 26, SH = 36;
		if (img && window.URL) {
			url = URL.createObjectURL(img);
			var im = new Image();
			im.onload = function () {
				if (dead) return;
				paper.appendChild(im); requestAnimationFrame(function () { im.className = 'wbs_im wbs_im_on'; });
				try {
					var c = document.createElement('canvas'), g = c.getContext('2d'); c.width = SW; c.height = SH;
					var k = Math.max(SW / im.naturalWidth, SH / im.naturalHeight), w = im.naturalWidth * k, h = im.naturalHeight * k;
					g.drawImage(im, (SW - w) / 2, 0, w, h); px = g.getImageData(0, 0, SW, SH).data;
				} catch (e) { px = null; }
			};
			im.className = 'wbs_im'; im.alt = ''; im.src = url;
		}

		var dead = 0, raf = 0, t0 = performance.now(), last = t0, y = 0, parts = [], fin = null, X0 = (W - PW) / 2;
		function color(x, yy) {
			if (px && Math.random() < .6) {
				var o = (Math.min(SH - 1, Math.max(0, Math.floor((yy - PT) / PH * SH))) * SW + Math.min(SW - 1, Math.max(0, Math.floor((x - X0) / PW * SW)))) * 4;
				if (px[o] + px[o + 1] + px[o + 2] < 600) return px[o] + ',' + px[o + 1] + ',' + px[o + 2];
			}
			return ['14,167,104', '63,196,134', '126,214,173'][Math.floor(Math.random() * 3)];
		}
		function spark(burst) {
			var x = X0 + Math.random() * PW, a = burst ? 1 : .55;
			parts.push({ x: x, y: y + (Math.random() * 6 - 3), vx: (x - W / 2) / PW * (burst ? 46 : 10) + (Math.random() - .5) * 14, vy: burst ? 12 + Math.random() * 34 : -(6 + Math.random() * 14), r: .7 + Math.random() * (burst ? 1.5 : .9), l: 0, m: burst ? 900 + Math.random() * 900 : 800 + Math.random() * 700, a: a, c: color(x, y) });
		}
		function draw(dt) {
			cx.clearRect(0, 0, W, H);
			parts = parts.filter(function (p) { return (p.l += dt) < p.m; });
			parts.forEach(function (p) {
				var k = p.l / p.m; p.x += p.vx * dt / 1000; p.y += p.vy * dt / 1000;
				cx.fillStyle = 'rgba(' + p.c + ',' + (p.a * Math.sin(Math.PI * Math.min(1, k * .85 + .15))).toFixed(3) + ')';
				cx.beginPath(); cx.arc(p.x, p.y, p.r, 0, 6.283); cx.fill();
			});
		}
		var acc = 0;
		function emit(dt, perSec, burst) { acc += dt * perSec / 1000; while (acc >= 1) { acc--; spark(burst); } }
		function frame(now) {
			if (dead) return;
			var dt = Math.min(50, now - last); last = now;
			if (!fin) {
				y = PT + PH * ease(((now - t0) % CYCLE) / CYCLE * 2 <= 1 ? ((now - t0) % CYCLE) / CYCLE * 2 : 2 - ((now - t0) % CYCLE) / CYCLE * 2);
				emit(dt, 26, 0);
			} else {
				var t = now - fin.t;
				if (t < UP) y = fin.y + (PT - 4 - fin.y) * ease(t / UP);
				else {
					var k = (t - UP) / DOWN; y = PT - 4 + (PH + 8) * ease(k);
					if (k < 1) emit(dt, 190, 1);
					var cut = 'inset(' + Math.max(0, y - PT).toFixed(1) + 'px -20px -20px -20px)';
					paper.style.clipPath = cut; paper.style.webkitClipPath = cut;
					fin.rows.forEach(function (r) { if (!r.on && y > r.y) { r.on = 1; r.el.classList.add('wbs_on'); } });
					fin.tick(Math.min(1, k * 1.05));
					if (k > .86) paper.classList.add('wbs_off');
					if (k >= 1 && !fin.out) { fin.out = 1; el.classList.add('wbs_done'); }
					if (t > UP + DOWN + HOLD) return end();
				}
			}
			beam.style.transform = 'translateY(' + y.toFixed(1) + 'px)';
			draw(dt); raf = requestAnimationFrame(frame);
		}
		function end() { var f = fin; if (f && f.cb) { var cb = f.cb; f.cb = null; clearTimeout(f.tm); f.tick(1); cb(); } }

		// жауап келді: жарық жоғары шығып, төмен түскенде тауарлар ашылады; tick(0..1) — жалпы сома санағы үшін
		function finish(items, tick, cb) {
			if (dead || fin) return;
			var top = items.length > ROWS ? items.slice(0, ROWS - 1) : items, max = 1;
			top.forEach(function (i) { max = Math.max(max, sum(i)); });
			rows.innerHTML = top.map(function (i) {
				return '<div class="wbs_r"><b>' + esc(i.name) + '</b><em>' + (i.qty ? esc(String(i.qty).replace('.', ',') + ' ' + (i.unit || '')) : '') + '</em><span>' + fmt(sum(i)) + '<span class="tg_sym">₸</span></span><u style="width:' + Math.max(4, Math.round(sum(i) / max * 100)) + '%"></u></div>';
			}).join('') + (items.length > top.length ? '<div class="wbs_r wbs_more">тағы ' + (items.length - top.length) + ' тауар</div>' : '');
			if (back) back.classList.add('wbs_off');
			var list = Array.prototype.map.call(rows.children, function (e) { return { el: e, y: e.offsetTop + e.offsetHeight / 2, on: 0 }; });
			fin = { t: performance.now(), y: y, rows: list, tick: tick, cb: cb };
			fin.tm = setTimeout(end, UP + DOWN + HOLD + 1500); // қойынды жасырын болып, кадр тоқтаса да терезе жабылады
			if (calm) { el.classList.add('wbs_done'); paper.classList.add('wbs_off'); list.forEach(function (r) { r.el.classList.add('wbs_on'); }); tick(1); clearTimeout(fin.tm); fin.tm = setTimeout(end, 1800); }
		}
		if (!calm) raf = requestAnimationFrame(frame);
		return { finish: finish, skip: end, stop: function () { dead = 1; cancelAnimationFrame(raf); if (fin) clearTimeout(fin.tm); if (url) URL.revokeObjectURL(url); } };
	}
	window.wbScan = { mount: mount, sum: sum, fmt: fmt };
})();
