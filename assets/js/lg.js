// Шыны қозғалыстар: батырма, таңдағыш, қосқыш, терезе, хабарлама, күн сырғыту, тамшы батырма, толқын (стилі assets/css/lg.css), 2026-12-23.
// Серіппе есебі мен сандары Liquid Glass UI-дан алынған: github.com/bilalgursen/liquid-glass
// (MIT, © 2026 Bilal Abdullah Gürşen). Беттің суретін салатын WebGL қозғалтқышы алынбады: iPhone-ды қатырады.
// Мұнда ештеңе тоқтаусыз қозғалмайды: кадр тек саусақ не серіппе қозғалғанда есептеледі.
(function () {
	if (window.LG) return;
	var LG = window.LG = {}, doc = document;
	var mq = window.matchMedia ? matchMedia('(prefers-reduced-motion: reduce)') : null;
	function still() { return !!mq && mq.matches; }
	function phone() { return window.innerWidth <= 768; }
	function clamp(v, a, b) { return Math.min(Math.max(v, a), b); }
	function rubber(d, max) { return d * max / (Math.abs(d) + max); } // әрі тартқан сайын ауырлай береді
	function buzz() { try { if (navigator.vibrate) navigator.vibrate(8); } catch (e) {} }

	// ---------- серіппе ----------
	var SPR = { press: [16, .6], slide: [14, .75], drag: [40, .999] };
	function step(s, to, k, dt) {
		var o = k[0], z = k[1], d = s.x - to, wd = o * Math.sqrt(1 - z * z), b = (s.v + z * o * d) / wd,
			e = Math.exp(-z * o * dt), c = Math.cos(wd * dt), n = Math.sin(wd * dt), x = (d * c + b * n) * e;
		s.x = to + x; s.v = e * wd * (b * c - d * n) - z * o * x;
		var m = Math.max(1, Math.abs(to));
		if (Math.abs(s.x - to) < 1e-3 * m && Math.abs(s.v) < .01 * m) { s.x = to; s.v = 0; return false; }
		return true;
	}
	// fn(dt) шын қайтарғанша әр кадрда шақырылады
	function loop(fn) {
		var last = 0;
		requestAnimationFrame(function go(t) {
			var dt = last ? Math.min((t - last) / 1000, .034) : .016; last = t;
			if (fn(dt)) requestAnimationFrame(go);
		});
	}
	// сырғытудан кейін браузердің өз click-і екінші рет баспасын
	var eat = 0;
	window.addEventListener('click', function (e) { if (e.isTrusted && Date.now() < eat) { eat = 0; e.preventDefault(); e.stopImmediatePropagation(); } }, true);

	// ---------- таңдағыштар: қорап → белсенді батырманың класы ----------
	var SEG = [
		['.st_seg', 'st_seg_act'], ['.rnp_seg', 'rnp_seg_act'], ['.k_br', 'k_br_act'], ['.pr_seg', 'pr_seg_on'], ['.wb_tabs', 'wb_tab_act'],
		['.cs_tabs', 'cs_tab_act'], ['.cl_tabs', 'cl_tab_act'], ['.tg1_topc', 'tg1_topi_act'], ['.acc_th_c', 'acc_th_act'], ['.qap_seg', 'qap_on']
	];
	var ROW = '.k_br, .pr_seg, .wb_tabs, .cs_tabs, .cl_tabs, .tg1_topc, .st_tabs'; // телефонда көлденең айналатындары
	function segOf(el) {
		for (var i = 0; i < SEG.length; i++) { var h = el.closest(SEG[i][0]); if (h) return { host: h, act: SEG[i][1] }; }
		return null;
	}
	function kids(h) { return Array.prototype.filter.call(h.children, function (c) { return !c.classList.contains('lg_lens') && c.offsetWidth > 0; }); }
	function box(el) { return { x: el.offsetLeft, y: el.offsetTop, w: el.offsetWidth, h: el.offsetHeight }; }

	// линза бір батырмадан екіншісіне сырғиды; жолда ісінеді (ені +8 %, биіктігі +16 %), жеткенде басылады
	function lensOn(host, act) {
		var L = host._lg;
		if (L) { L.keep(); return L; }
		var from = host.querySelector(':scope > .' + act);
		if (!from) return null;
		host.classList.add('lg_host');
		var el = doc.createElement('span'), r = getComputedStyle(from).borderTopLeftRadius, b = box(from);
		el.className = 'lg_lens'; el.setAttribute('aria-hidden', 'true'); el.style.borderRadius = r;
		host.appendChild(el); from.classList.add('lg_off');
		L = host._lg = { goal: b, open: true, near: null, dead: false };
		var X = { x: b.x, v: 0 }, Y = { x: b.y, v: 0 }, W = { x: b.w, v: 0 }, H = { x: b.h, v: 0 }, P = { x: 0, v: 0 }, runs = false, wait = 0;
		function draw() {
			var p = clamp(P.x, -.1, 1.15);
			el.style.width = W.x + 'px'; el.style.height = H.x + 'px';
			el.style.transform = 'translate(' + X.x + 'px,' + Y.x + 'px)';
			el.style.scale = (1 + .08 * p) + ' ' + (1 + .16 * p);
		}
		L.go = function () { if (!runs) { runs = true; loop(tick); } };
		function tick(dt) {
			if (L.dead) return false;
			var k = L.held ? SPR.drag : SPR.slide, g = L.goal;
			var a = step(X, g.x, k, dt), b1 = step(Y, g.y, k, dt), c = step(W, g.w, SPR.slide, dt), d = step(H, g.h, SPR.slide, dt);
			var far = Math.abs(X.x - g.x) + Math.abs(Y.x - g.y) > g.w * .06;
			var e = step(P, L.held || far ? 1 : 0, SPR.press, dt);
			draw();
			if (a || b1 || c || d || e) return true;
			runs = false;
			if (!L.held && L.land) L.land();
			return false;
		}
		L.hot = function (n) { if (L.near === n) return false; if (L.near) L.near.classList.remove('lg_near'); L.near = n; if (n) n.classList.add('lg_near'); return true; };
		L.keep = function () { clearTimeout(wait); L.land = null; };
		// сырғып жетті: бет ауысса линза сонда тұра береді, ал сол бетте белсендісі ауысса орнын соған береді
		L.to = function (n) {
			L.keep(); L.held = false; L.goal = box(n); L.hot(n);
			var t0 = Date.now();
			L.land = function () {
				clearTimeout(wait);
				if (n.classList.contains(act) || !host.isConnected || Date.now() - t0 > 6000) return L.end();
				wait = setTimeout(L.land || L.end, 120);
			};
			L.go();
		};
		L.end = function () {
			if (L.dead) return;
			L.dead = true; clearTimeout(wait); host._lg = null; L.hot(null);
			kids(host).forEach(function (c) { c.classList.remove('lg_off'); });
			el.classList.add('lg_out'); setTimeout(function () { el.remove(); }, 200);
		};
		draw();
		return L;
	}
	// жаңа белсенді батырманың өз фоны линза жеткенше көрінбейді
	function hideAct(host, act) { kids(host).forEach(function (c) { if (c.classList.contains(act)) c.classList.add('lg_off'); }); }

	doc.addEventListener('click', function (e) {
		if (still() || e.ctrlKey || e.metaKey || e.shiftKey || !e.target.closest) return;
		var s = segOf(e.target); if (!s) return;
		var to = kids(s.host).filter(function (c) { return c.contains(e.target); })[0];
		if (!to || (to.classList.contains(s.act) && !s.host._lg) || to.matches(':disabled')) return;
		var L = lensOn(s.host, s.act); if (!L) return;
		L.to(to);
		setTimeout(function () { if (!L.dead) hideAct(s.host, s.act); }, 0);
		setTimeout(function () { if (e.defaultPrevented && !L.dead && !s.host.matches('[data-ajx-nav], [data-ajx-nav] *') && !to.classList.contains(s.act) && to.matches('a[href]:not([data-ajx])')) L.end(); }, 700);
	}, true);

	// ұстап сырғыту: айналмайтын таңдағышта линза саусақпен бірге жүреді, жіберген жердегісі ашылады
	doc.addEventListener('pointerdown', function (e) {
		if (!e.isPrimary || e.button || still() || !e.target.closest) return;
		var s = segOf(e.target); if (!s || s.host.scrollWidth > s.host.clientWidth + 2) return;
		var host = s.host, x0 = e.clientX, y0 = e.clientY, L = null, list, id = e.pointerId;
		if (!host.querySelector(':scope > .' + s.act)) return;
		function near(x, y) {
			var r = host.getBoundingClientRect(), best = null, m = 1e9; x -= r.left + host.clientLeft; y -= r.top + host.clientTop;
			list.forEach(function (c) { var d = Math.abs(c.offsetLeft + c.offsetWidth / 2 - x) + 4 * Math.max(0, Math.abs(c.offsetTop + c.offsetHeight / 2 - y) - c.offsetHeight / 2); if (d < m) { m = d; best = c; } });
			return { el: best, x: x };
		}
		function mv(ev) {
			if (ev.pointerId !== id) return;
			if (!L) {
				if (Math.abs(ev.clientX - x0) < 7 || Math.abs(ev.clientX - x0) < Math.abs(ev.clientY - y0)) return;
				list = kids(host); if (list.length < 2 || !(L = lensOn(host, s.act))) return off();
				L.held = true;
			}
			var n = near(ev.clientX, ev.clientY), b = box(n.el), a = list[0], z = list[list.length - 1];
			b.x = clamp(n.x - b.w / 2, Math.min(a.offsetLeft, b.x), Math.max(z.offsetLeft + z.offsetWidth - b.w, b.x));
			L.goal = b; if (L.hot(n.el)) buzz(); L.go();
		}
		function off() { removeEventListener('pointermove', mv); removeEventListener('pointerup', up); removeEventListener('pointercancel', up); }
		function up(ev) {
			if (ev.pointerId !== id) return; off();
			if (!L) return;
			var n = L.near, cur = host.querySelector(':scope > .' + s.act);
			if (ev.type === 'pointercancel' || !n || n === cur) { if (cur) L.to(cur); else L.end(); if (ev.type !== 'pointercancel') eat = Date.now() + 350; return; }
			eat = Date.now() + 350; n.click();
		}
		addEventListener('pointermove', mv); addEventListener('pointerup', up); addEventListener('pointercancel', up);
	});
	doc.addEventListener('dragstart', function (e) { if (e.target.closest && segOf(e.target)) e.preventDefault(); });

	// ---------- батырмалар ----------
	var BTN = '.btn, .cl_btn, .wb_btn, .c2_pbtn, .qap_btn, .qap_x, .qap_add, .qap_caln, .st_nav_b, .bdt_arr, .bdt_today, .bsel_btn, .ctg_b, .head_add, .dr_go, .zp_btn, .rnp_pop_ok, .rnp_pop_x, .rnp_save, .bm_tile, .bm_comp_i, .oask_ok, .oask_no, .or_paid_btn, .or_paid_o, .cpay_i, .acc_hd_b, .qap_chips .qap_chip';
	doc.addEventListener('pointerdown', function (e) {
		if (!e.isPrimary || e.button || still() || !e.target.closest) return;
		var b = e.target.closest(BTN);
		if (!b || b.matches(':disabled, .qap_wait') || e.target.closest('input, select, textarea, .bm_nav') || segOf(b)) return;
		var w = b.offsetWidth, h = b.offsetHeight; if (!w || !h || getComputedStyle(b).display === 'inline') return;
		var st = b._lgp, grow = Math.min(.07, 10 / w), x0 = e.clientX, y0 = e.clientY, id = e.pointerId;
		if (!st) st = b._lgp = { s: { x: 0, v: 0 }, x: { x: 0, v: 0 }, y: { x: 0, v: 0 }, tx: 0, ty: 0, on: false };
		st.down = true; st.t0 = Date.now(); b.classList.add('lg_p');
		function mv(ev) { if (ev.pointerId !== id) return; st.tx = rubber(ev.clientX - x0, 9); st.ty = rubber(ev.clientY - y0, 7); run(); }
		function up(ev) {
			if (ev.pointerId !== id) return;
			removeEventListener('pointermove', mv); removeEventListener('pointerup', up); removeEventListener('pointercancel', up);
			st.tx = st.ty = 0;
			setTimeout(function () { st.down = false; run(); }, Math.max(0, 90 - (Date.now() - st.t0))); // тез басқанда да көрініп үлгереді
		}
		addEventListener('pointermove', mv); addEventListener('pointerup', up); addEventListener('pointercancel', up);
		function run() {
			if (st.on) return; st.on = true;
			loop(function (dt) {
				var a = step(st.s, st.down ? 1 : 0, SPR.press, dt), c = step(st.x, st.tx, SPR.press, dt), d = step(st.y, st.ty, SPR.press, dt);
				var k = 1 + grow * st.s.x, ex = Math.abs(st.x.x) / Math.max(w, 60) * .5, ey = Math.abs(st.y.x) / Math.max(h, 40) * .3;
				b.style.scale = (k + ex - ey * .4).toFixed(4) + ' ' + (k + ey - ex * .4).toFixed(4);
				b.style.translate = st.x.x.toFixed(2) + 'px ' + st.y.x.toFixed(2) + 'px';
				if (a || c || d) return true;
				st.on = false;
				if (!st.down) { b.style.scale = b.style.translate = ''; b.classList.remove('lg_p'); }
				return false;
			});
		}
		run();
	}, { passive: true });

	// ---------- қосқыштар және төменгі мәзір ----------
	function flash(el, c, ms) { if (!el || still()) return; el.classList.remove(c); void el.offsetWidth; el.classList.add(c); clearTimeout(el._lgf); el._lgf = setTimeout(function () { el.classList.remove(c); }, ms); }
	doc.addEventListener('change', function (e) { var s = e.target.closest && e.target.closest('.lc_sw, .zp_sw, .qr_sw, .ob_sw'); if (s) { flash(s, 'lg_flip', 480); buzz(); } });
	window.addEventListener('click', function (e) {
		if (!e.target.closest) return;
		var s = e.target.closest('.acc_sn'); if (s) flash(s, 'lg_flip', 480);
		var i = e.target.closest('.bm_i'); if (i && !i.classList.contains('bm_act')) flash(i.closest('.bm_nav_c').querySelector('.bm_pw'), 'lg_go', 480);
	}, true);

	// ---------- саусақпен сырғыту: терезе төмен, хабарлама жан-жаққа, күн оңға-солға ----------
	function swipe(e, el, o) {
		var id = e.pointerId, x0 = e.clientX, y0 = e.clientY, on = false, d = 0, v = 0, lt = 0, lp = 0;
		function pos(ev) { return o.x ? ev.clientX - x0 : ev.clientY - y0; }
		function mv(ev) {
			if (ev.pointerId !== id) return;
			var p = pos(ev), q = o.x ? ev.clientY - y0 : ev.clientX - x0;
			if (!on) { if (Math.abs(p) < 8) { if (Math.abs(q) > 12) off(); return; } if (Math.abs(p) < Math.abs(q)) return off(); on = true; el.classList.add('lg_hold'); lt = ev.timeStamp; lp = p; }
			var t = ev.timeStamp - lt; if (t > 0) { v = (p - lp) / t; lt = ev.timeStamp; lp = p; }
			d = o.map(p); el.style.translate = o.x ? d + 'px 0' : '0 ' + d + 'px';
		}
		function off() { removeEventListener('pointermove', mv); removeEventListener('pointerup', up); removeEventListener('pointercancel', up); }
		function up(ev) {
			if (ev.pointerId !== id) return; off(); if (!on) return;
			eat = ev.type === 'pointerup' ? Date.now() + 350 : 0; void el.offsetWidth; el.classList.remove('lg_hold');
			if (ev.type === 'pointerup' && o.done(pos(ev), ev.timeStamp - lt > 80 ? 0 : v)) return;
			el.style.translate = '';
		}
		addEventListener('pointermove', mv); addEventListener('pointerup', up); addEventListener('pointercancel', up);
	}
	// [терезенің басы, терезе, басса жабылатын жері]
	var SHEET = [['.qap_hd', '.qap_c', '.qap', '.qap_bg'], ['.bm_pop_h', '.bm_pop', null, '.bm_back'], ['.rnp_pop_h', '.rnp_pop_box', '.rnp_pop', '.rnp_pop_bg'], ['.pop_bl_c > .head_c', '.pop_bl_c', '.pop_bl', '.pop_bl_a']];
	doc.addEventListener('pointerdown', function (e) {
		if (!e.isPrimary || e.button || !e.target.closest) return;
		var t = e.target.closest('.tst');
		if (t && !e.target.closest('.tst_x, .tst_a')) {
			var up = phone() && !t.closest('.tst_open'); // телефонда жинақ жоғары, тізімдегісі мен компьютерде жан-жаққа
			return swipe(e, t, { x: !up, map: function (p) { return up && p > 0 ? rubber(p, 24) : p; }, done: function (p, v) {
				if (up ? !(p < -30 || v < -.4) : !(Math.abs(p) > 80 || Math.abs(v) > .5)) return false;
				t.style.translate = up ? '0 -120px' : (p > 0 ? 380 : -380) + 'px 0'; t.querySelector('.tst_x').click(); return true;
			} });
		}
		if (phone()) for (var i = 0; i < SHEET.length; i++) {
			var q = SHEET[i], h = e.target.closest(q[0]); if (!h) continue;
			if (e.target.closest('input, select, textarea, button, a, .qap_x, .btn')) return;
			var c = h.closest(q[1]), w = q[2] ? h.closest(q[2]) : doc, x = w && w.querySelector(q[3]);
			if (!c || !x || c.getBoundingClientRect().bottom < innerHeight - 40) return;
			c.classList.add('lg_sheet');
			return swipe(e, c, { map: function (p) { return p < 0 ? rubber(p, 18) : p; }, done: function (p, v) {
				if (!(p > 110 || (v > .5 && p > 30))) { setTimeout(function () { c.classList.remove('lg_sheet'); }, 440); return false; }
				c.style.translate = '0 ' + (c.offsetHeight + 40) + 'px';
				setTimeout(function () { x.click(); setTimeout(function () { c.style.translate = ''; c.classList.remove('lg_sheet'); }, 460); }, 200);
				return true;
			} });
		}
		var m = e.target.closest('.st_nav_t, .bdt_main'); if (!m) return;
		var nav = m.closest('.st_nav, .bdt'), bs = nav && nav.querySelectorAll('.st_nav_b, .bdt_arr'); if (!bs || bs.length < 2) return;
		m.classList.add('lg_date');
		swipe(e, m, { x: true, map: function (p) { return rubber(p, 60); }, done: function (p, v) {
			var b = p > 0 ? bs[0] : bs[bs.length - 1]; // оңға — алдыңғы, солға — келесі
			if (!(Math.abs(p) > 48 || Math.abs(v) > .5) || !b.offsetWidth || /_off\b/.test(b.className)) return false;
			m.style.translate = (p > 0 ? 46 : -46) + 'px 0'; m.style.opacity = .35; buzz(); b.click();
			setTimeout(function () { m.style.translate = m.style.opacity = ''; }, 1600); return true;
		} });
	});

	// ---------- айналмалы жолдардың жиегі ----------
	function edges(b) { b.classList.toggle('lg_fl', b.scrollLeft > 4); b.classList.toggle('lg_fr', b.scrollWidth - b.clientWidth - b.scrollLeft > 4); }
	function init() {
		var i, a = doc.querySelectorAll(SEG.map(function (s) { return s[0]; }).join(','));
		for (i = 0; i < a.length; i++) a[i].classList.toggle('lg_seg', a[i].scrollWidth <= a[i].clientWidth + 2);
		a = doc.querySelectorAll(ROW);
		for (i = 0; i < a.length; i++) {
			var over = a[i].scrollWidth > a[i].clientWidth + 2;
			a[i].classList.toggle('lg_fade', over); if (over) edges(a[i]);
			if (!a[i]._lge) { a[i]._lge = 1; a[i].addEventListener('scroll', function () { if (this.classList.contains('lg_fade')) edges(this); }, { passive: true }); }
		}
	}
	window.addEventListener('resize', init);
	if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', init); else init();
	window.addEventListener('load', init);
	window.addEventListener('pageshow', function (e) { // «артқа» қайтқанда жарты жолда қалған линза тұрып қалмасын
		if (!e.persisted) return;
		Array.prototype.forEach.call(doc.querySelectorAll('.lg_lens'), function (l) { var h = l.parentNode; if (h._lg) h._lg.end(); else l.remove(); });
		Array.prototype.forEach.call(doc.querySelectorAll('.lg_date'), function (m) { m.style.translate = m.style.opacity = ''; });
	});

	// ---------- тамшы батырма ----------
	// LG.act(btn, 'Қосылуда', 'Қосылды') → btn.lg.busy() | btn.lg.done(fn) | btn.lg.fail()
	var A = '<svg class="lg_sw_in" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">', Z = '</svg>';
	var ICO = { idle: A + '<path d="M4 12h14M11 5l7 7-7 7"/>' + Z, busy: A.replace('lg_sw_in', 'lg_spin') + '<path d="M21 12a9 9 0 1 1-6.2-8.6"/>' + Z, ok: A + '<path class="lg_draw" d="M4.5 12.8l6 6 9-13.5"/>' + Z };
	LG.act = function (b, busy, ok) {
		if (!b || b.lg) return b;
		var text = (b.textContent || '').trim(), t, ic, timer;
		if (!doc.getElementById('lg_goo')) {
			var s = doc.createElement('div'); s.style.cssText = 'position:absolute;width:0;height:0;overflow:hidden'; s.setAttribute('aria-hidden', 'true');
			s.innerHTML = '<svg width="0" height="0"><filter id="lg_goo" x="-5%" y="-20%" width="110%" height="140%" color-interpolation-filters="sRGB"><feGaussianBlur in="SourceGraphic" stdDeviation="5"/><feColorMatrix values="1 0 0 0 0 0 1 0 0 0 0 0 1 0 0 0 0 0 19 -9"/></filter></svg>';
			doc.body.appendChild(s);
		}
		b.innerHTML = '<span class="lg_a_g"><i></i><i></i></span><span class="lg_a_t"></span><span class="lg_a_i">' + ICO.idle + '</span>';
		b.classList.add('lg_a'); b.setAttribute('data-s', 'idle'); b.setAttribute('aria-live', 'polite');
		t = b.querySelector('.lg_a_t'); ic = b.querySelector('.lg_a_i'); t.textContent = text;
		function set(st, tx) {
			if (b.getAttribute('data-s') === st) return;
			b.setAttribute('data-s', st); b.setAttribute('aria-label', tx); t.textContent = '';
			Array.from(tx).forEach(function (c, i) { var q = doc.createElement('b'); q.textContent = c; q.style.setProperty('--c', i); q.setAttribute('aria-hidden', 'true'); t.appendChild(q); });
			ic.innerHTML = ICO[st];
			if (st !== 'ok') flash(b, 'lg_goo', 560);
		}
		b.lg = {
			busy: function () { clearTimeout(timer); b.lg.t = Date.now(); b.classList.add('qap_wait'); set('busy', busy); },
			// жауап тым тез келсе де, тамшы қосылып үлгереді
			done: function (fn) { setTimeout(function () { if (!b.isConnected) return; set('ok', ok); buzz(); if (fn) fn(); timer = setTimeout(function () { b.classList.remove('qap_wait'); set('idle', text); }, 1500); }, Math.max(0, 520 - (Date.now() - b.lg.t))); },
			fail: function () { b.classList.remove('qap_wait'); set('idle', text); }
		};
		return b;
	};

	// ---------- толқын: маңызды іс біткенде батырмадан бүкіл экранға жайылатын жасыл жарық сақина ----------
	// LG.wave(element не {x,y,w,h}). Бір жарым секундтық, әр батырмаға қойылмайды: Накладной қабылданды, Күндік есеп сақталды
	var FS = 'precision highp float;uniform vec2 c,z;uniform vec4 b;uniform float R,W,A,T,D;'
		+ 'float h(vec2 p){p=fract(p*vec2(123.34,456.21));p+=dot(p,p+45.32);return fract(p.x*p.y);}'
		+ 'void main(){vec2 p=vec2(gl_FragCoord.x,z.y-gl_FragCoord.y);vec2 q=p-c;float a=atan(q.y,q.x);'
		+ 'float d=length(q)*(1.+.018*sin(a*3.+T*1.7)+.012*sin(a*5.-T*2.3));float s=R-d;'
		+ 'float ln=exp(-s*s/(s>0.?900.:260.));float wk=s>0.?exp(-s/W):exp(-s*s/3200.);'
		+ 'float k=clamp(s/W,0.,2.);vec3 pale=vec3(.88,1.,.94),lt=vec3(.42,.93,.68),vv=vec3(.055,.655,.408),dp=vec3(.02,.33,.21);'
		+ 'vec3 col=mix(lt,vv,smoothstep(.05,.5,k));col=mix(col,dp,smoothstep(.5,1.5,k));col=mix(col,mix(vv,pale,D),ln*.85);'
		+ 'float al=clamp(wk*mix(.44,.72,D)+ln*mix(.16,.4,D),0.,.9);'
		+ 'vec2 g=floor(p/34.),o=vec2(h(g),h(g+7.7));float n=h(g+3.1);float sp=smoothstep(1.7,.5,length(p-(g+.12+.76*o)*34.))*step(.55,n)*step(0.,s)*exp(-s/(W*1.5))*(.6+.4*sin(T*9.+n*40.));'
		+ 'col=mix(col,mix(dp,vec3(1.),D),sp);al=max(al,sp*mix(.7,.95,D));'
		+ 'vec2 e=abs(p-b.xy)-b.zw+b.w;float bx=length(max(e,0.))+min(max(e.x,e.y),0.)-b.w;al*=smoothstep(-1.,1.5,bx)*A;'
		+ 'gl_FragColor=vec4(col*al,al);}';
	LG.wave = function (from) {
		if (still() || doc.getElementById('lg_wave')) return false;
		var r = from && from.getBoundingClientRect ? from.getBoundingClientRect() : from || { left: innerWidth / 2, top: innerHeight / 2, width: 0, height: 0 };
		var cv = doc.createElement('canvas'), gl = cv.getContext('webgl', { alpha: true, premultipliedAlpha: true, antialias: false, depth: false });
		if (!gl) return false;
		var w = cv.width = innerWidth, h = cv.height = innerHeight; cv.id = 'lg_wave'; cv.setAttribute('aria-hidden', 'true');
		function sh(t, src) { var x = gl.createShader(t); gl.shaderSource(x, src); gl.compileShader(x); return x; }
		var P = gl.createProgram(); gl.attachShader(P, sh(gl.VERTEX_SHADER, 'attribute vec2 a;void main(){gl_Position=vec4(a,0.,1.);}')); gl.attachShader(P, sh(gl.FRAGMENT_SHADER, FS)); gl.linkProgram(P);
		if (!gl.getProgramParameter(P, gl.LINK_STATUS)) return false;
		gl.useProgram(P); gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer()); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
		gl.enableVertexAttribArray(0); gl.bindAttribLocation(P, 0, 'a'); var at = gl.getAttribLocation(P, 'a'); gl.enableVertexAttribArray(at); gl.vertexAttribPointer(at, 2, gl.FLOAT, false, 0, 0);
		function u(n) { return gl.getUniformLocation(P, n); }
		var cx = r.left + r.width / 2, cy = r.top + r.height / 2, W = clamp(Math.max(w, h) * .2, 110, 230);
		var far = Math.hypot(Math.max(cx, w - cx), Math.max(cy, h - cy)) + W * 1.2, U = { R: u('R'), A: u('A'), T: u('T') };
		gl.viewport(0, 0, w, h); gl.uniform2f(u('c'), cx, cy); gl.uniform2f(u('z'), w, h); gl.uniform1f(u('W'), W);
		gl.uniform4f(u('b'), cx, cy, r.width / 2, r.height / 2); gl.uniform1f(u('D'), doc.documentElement.classList.contains('bp-dark') ? 1 : 0);
		var N = 1500, t0 = performance.now();
		function frame(ms) {
			var k = clamp(ms / N, 0, 1);
			gl.uniform1f(U.R, far * (1 - Math.pow(1 - k, 1.7))); gl.uniform1f(U.T, ms / 1000);
			gl.uniform1f(U.A, Math.min(1, k / .07) * Math.pow(1 - clamp((k - .45) / .55, 0, 1), 1.3));
			gl.drawArrays(gl.TRIANGLES, 0, 3); return k < 1;
		}
		doc.body.appendChild(cv); LG.waveFrame = frame;
		requestAnimationFrame(function go(t) { if (LG.hold) return; if (frame(Math.max(0, t - t0))) requestAnimationFrame(go); else { cv.remove(); var x = gl.getExtension('WEBGL_lose_context'); if (x) x.loseContext(); } });
		return true;
	};

	// Күндік есеп сақталғанда: блок AJAX-пен ауысады, толқын басылған батырманың орнынан шығады
	var day = null;
	doc.addEventListener('submit', function (e) { var b = e.target.matches && e.target.matches('.dr_save') && e.target.querySelector('.dr_go'); if (b) { var r = b.getBoundingClientRect(); day = { left: r.left, top: r.top, width: r.width, height: r.height, t: Date.now() }; } }, true);
	if (window.jQuery) jQuery(doc).on('ajx:done', function () {
		init();
		if (day && Date.now() - day.t < 20000 && !doc.querySelector('.dr_save')) LG.wave(day);
		day = null;
	});
})();
