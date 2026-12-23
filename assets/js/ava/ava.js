// Аватар мен фон: Аккаунт поп-апындағы таңдау және «Ещё» мәзірінің басындағы тірі көрініс.
// Ауыр файлдар (live.js, bg.js) тек поп-ап не мәзір ашылғанда жүктеледі.
(function () {
	if (window.avaReady) return; window.avaReady = 1;
	var P = document.querySelector('.acp'); if (!P) return;
	var V = P.dataset.v, calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
	var saved = JSON.parse(P.dataset.ava), cur = copy(saved), files = {img: null, bg: null}, urls = [];
	function copy(o) { return JSON.parse(JSON.stringify(o)); }
	function $q(s, r) { return (r || P).querySelector(s); }
	function el(t, c) { var e = document.createElement(t); if (c) e.className = c; return e; }

	var FILM = ['lion', 'fox', 'panda', 'rabbit', 'chick', 'horse', 'unicorn'];
	var COL = {lion: '#ffd58a', fox: '#ffcfa6', panda: '#b9f0c4', rabbit: '#ffc4d8', chick: '#a8e6ff', horse: '#b9f0c4', unicorn: '#c9c4ff', tiger: '#a9dcff', owl: '#c9c4ff', monkey: '#ffd58a', dog_a: '#a8e6ff'};
	var G = [
		'lion fox panda dog_a rabbit tiger owl chick monkey horse unicorn mysyq',
		'moto race jeep taxi truck tractor train heli plane ship rocket ufo',
		'burger pizza doner hotdog sushi fries samsa manty baursak ice coffee lemon',
		'snow star cloud flame comet planet',
		'g_aq g_cat g_chef g_cour g_king g_dj g_ninja g_astro g_pirate g_batyr g_wizard g_boss',
		'aq berik kok kulgin alqyzyl shabdaly sary tun chef courier bai batyr king ninja goal dj cool bee'
	].map(function (s) { return s.split(' '); });
	// Әр кейіпкерге тек жарасатын бас киім: түсін, басын не өз киімін жаппайтындары
	var ALL = 'chef cap takiya crown beanie bow glasses phones', HATS = {};
	'burger baursak ice cloud planet g_aq aq berik kok kulgin alqyzyl shabdaly sary'.split(' ').forEach(function (k) { HATS[k] = ALL; });
	Object.assign(HATS, {
		comet: 'chef cap takiya crown beanie glasses phones', tun: 'chef cap takiya crown beanie bow phones', sushi: 'chef cap takiya crown beanie bow glasses', star: 'chef cap takiya crown beanie bow glasses',
		samsa: 'chef cap takiya crown beanie bow glasses', manty: 'chef takiya crown beanie bow glasses', mysyq: 'crown beanie bow', g_cat: 'crown bow glasses', pizza: 'bow glasses', hotdog: 'glasses',
		doner: 'glasses', fries: 'glasses', coffee: 'glasses', lemon: 'glasses', snow: 'glasses', flame: 'glasses', g_astro: 'glasses', g_wizard: 'glasses', bee: 'glasses', goal: 'glasses'
	});
	var MOODS = 'happy love star wow think ask done dance dizzy sleep'.split(' ');
	function kindOf(k) { return FILM.indexOf(k) >= 0 ? 'film' : k in {tiger: 1, owl: 1, monkey: 1, dog_a: 1} ? 'look' : 'live'; }
	function hatsOf(k) { return HATS[k] ? HATS[k].split(' ') : []; }
	function moodsOf(k, hat) { if (kindOf(k) !== 'live' || Live.A[k].car) return []; return hat === 'glasses' ? ['happy', 'think', 'ask', 'done', 'dance'] : MOODS; } // көзілдірік көзді жабады

	// ---------- жүктеу ----------
	var got = {};
	function load(n) { return got[n] = got[n] || new Promise(function (ok, no) { var s = el('script'); s.src = '/assets/js/ava/' + n + '.js?v=' + V; s.onload = ok; s.onerror = function () { got[n] = 0; no(); }; document.head.append(s); }); }

	// ---------- бір аватар: canvas (кодпен салынатын), WebGL не дайын анимация ----------
	function Ava(box, c) {
		var a = {box: box, k: c.kind + c.id + c.hat + c.mood + c.img}; box.className = 'avx'; box.replaceChildren(); box.style.removeProperty('--c');
		if (c.kind === 'none') { box.classList.add('avx_ini'); box.textContent = box.dataset.ini || ''; a.tick = function () {}; return a; }
		if (c.kind === 'photo') { var i = el('img'); i.alt = ''; i.src = c.img; box.append(i); box.classList.add('avx_ph'); a.tick = function () {}; return a; }
		var clip = el('span', 'avx_c'); box.append(clip);
		box.style.setProperty('--c', c.kind === 'live' ? Live.A[c.id].bg : COL[c.id]);
		if (c.kind === 'film') { var f = el('img'); f.alt = ''; f.src = '/assets/img/ava/' + c.id + '.webp'; clip.append(f); a.tick = function () {}; return a; }
		var cv = el('canvas'), o; clip.append(cv);
		if (c.kind === 'look') { cv.className = 'avx_z'; cv.width = cv.height = 306; o = Look.born(c.id); a.tick = function (dt) { Look.step(o, dt); Look.paint(cv, o); }; a.poke = function () { Look.poke(o); }; return a; }
		var car = Live.A[c.id].car; cv.width = cv.height = car ? 600 : 438; box.classList.toggle('avx_free', !!car);
		o = Live.born(c.id, c.hat); o.shadow = false; if (car) o.big = 1.65;
		var next = 0; if (c.mood !== 'idle') { Live.feel(o, c.mood, 3200); next = 3.2 + 4; } else Live.feel(o, 'happy', 1200);
		a.tick = function (dt) { if (c.mood !== 'idle' && o.t > next) { Live.feel(o, c.mood, 3200); next = o.t + 7; } Live.step(o, dt, null); Live.paint(cv, o); }; // көңіл күйі арасында қалыпты қалпына келеді
		a.poke = function () { Live.feel(o, 'happy', 1300); };
		return a;
	}

	// ---------- карточка: фон + аватар (поп-ап басы және «Ещё» мәзірінің басы) ----------
	var low = 0;
	function Card(host, box) {
		var bg = el('canvas', 'av_bgc'), img = el('img', 'av_bgc'), on = '', av = null, t0 = Math.random() * 20 + 10; img.alt = '';
		// ескі фон бірден жоғалмайды, жаңасының үстінде баяу өшеді
		function melt() {
			if (calm || !on || on === 'own' || !bg.width || !bg.isConnected) return;
			var o = el('canvas', 'av_bgc av_old'); o.width = bg.width; o.height = bg.height; o.getContext('2d').drawImage(bg, 0, 0); host.prepend(o); o.onanimationend = function () { o.remove(); };
		}
		return {
			set: function (c) {
				var k = c.kind + c.id + c.hat + c.mood + c.img; if (!av || av.k !== k) av = Ava(box, c);
				if (on !== c.bg || on === 'own' && img.getAttribute('src') !== c.bgimg) melt(); on = c.bg; bg.remove(); img.remove(); host.classList.toggle('av_on', !!on);
				if (on === 'own') { img.src = c.bgimg; host.prepend(img); } else if (on) host.prepend(bg);
			},
			tick: function (dt, t) {
				if (av) av.tick(dt);
				if (on && on !== 'own' && window.Bg) { var w = Math.round(host.clientWidth * (low ? .8 : 1.6)), h = Math.round(host.clientHeight * (low ? .8 : 1.6)); if (w && h) { if (bg.width !== w || bg.height !== h) { bg.width = w; bg.height = h; } try { Bg.draw(on, t + t0, bg); } catch (e) { on = ''; bg.remove(); host.classList.remove('av_on'); } } }
			},
			poke: function () { if (av && av.poke) av.poke(); }
		};
	}

	// ---------- қозғалыс циклі: тек бірдеңе ашық тұрғанда жүреді ----------
	var hero = Card($q('.acp_hero'), $q('.acp_hero .avx')), menu = null, tiles = [], covs = [], ci = 0, odd = 0, run = false, was = 0, slow = 0, openP = false, openM = false;
	function seen(e) { var r = e.getBoundingClientRect(); return r.width && r.bottom > 0 && r.top < innerHeight; }
	function frame(dt, t) {
		if (openP) {
			hero.tick(dt, t); odd ^= 1;
			tiles.forEach(function (p, i) { p.dt = (p.dt || 0) + dt; if (i % 2 !== odd && !calm) return; if (p.tick && seen(p.b)) p.tick(p.dt); p.dt = 0; });
			var l = covs.filter(function (b) { return seen(b) && (!low || !b.done); });
			if (l.length && window.Bg) { var b = l[ci++ % l.length]; b.done = 1; try { Bg.draw(b.dataset.b, t, b.firstChild); } catch (e) { covs = []; } }
		} else if (openM && menu) menu.tick(dt, t);
	}
	function loop(now) {
		if (!run) return; requestAnimationFrame(loop);
		var d = now - was; if (d < 30) return; was = now;
		slow = d > 60 && d < 3000 ? slow + 1 : Math.max(0, slow - .3); if (slow > 12) low = 1; // құрылғы үлгермесе, фон кішірейеді
		frame(Math.min(.1, d / 1000), now / 1000);
	}
	function wake() {
		var need = openP || openM;
		if (calm) { if (need) { frame(.03, 20); covs.forEach(function () { frame(.03, 20); }); } return; }
		if (need && !run) { run = true; was = performance.now(); requestAnimationFrame(loop); } else if (!need) run = false;
	}

	// ---------- таңдау ----------
	var grp = 0;
	function press(box, b) { box.querySelectorAll('button,label').forEach(function (x) { x.setAttribute('aria-pressed', x === b); }); }
	function liveTile(b, id, hat, mood) {
		var cv = el('canvas'), o = Live.born(id, hat); cv.width = cv.height = 168; b.append(cv); o.shadow = false;
		if (mood) Live.feel(o, mood, 0);
		return {b: b, o: o, tick: function (dt) { Live.step(o, dt, null); Live.paint(cv, o); }};
	}
	function tile(box, id, name) { var b = el('button', 'av_t'); b.type = 'button'; b.dataset.k = id; if (name) { b.title = name; b.setAttribute('aria-label', name); } box.append(b); return b; }
	function icons() {
		var box = $q('.av_icons'); box.replaceChildren(); tiles = tiles.filter(function (p) { return !p.icon; });
		G[grp].forEach(function (k) {
			var kd = kindOf(k), b = tile(box, k, kd === 'live' ? Live.A[k].t : ''), p; b.setAttribute('aria-pressed', cur.id === k);
			if (kd === 'live') p = liveTile(b, k, 'none');
			else if (kd === 'look') { var cv = el('canvas'), o = Look.born(k); cv.width = cv.height = 168; b.append(cv); p = {b: b, tick: function (dt) { Look.step(o, dt); Look.paint(cv, o); }}; }
			else { var s = el('i', 'av_film'); s.style.backgroundPositionX = FILM.indexOf(k) / 6 * 100 + '%'; b.append(s); p = {b: b, film: s}; }
			p.icon = 1; tiles.push(p);
		});
		P.querySelectorAll('.av_chips button').forEach(function (b) { b.setAttribute('aria-pressed', +b.dataset.g === grp); });
	}
	function extras() {
		var hb = $q('.av_hats'), mb = $q('.av_moods'), hg = $q('.av_g', hb), mg = $q('.av_g', mb); tiles = tiles.filter(function (p) { return !p.ext; });
		hg.replaceChildren(); mg.replaceChildren();
		var lv = cur.kind === 'live', hs = lv ? hatsOf(cur.id) : [], ms = lv ? moodsOf(cur.id, cur.hat) : [];
		hb.hidden = !hs.length; mb.hidden = !ms.length;
		if (hs.length) ['none'].concat(hs).forEach(function (h) { var b = tile(hg, h, Live.H[h].t), p = liveTile(b, cur.id, h); b.setAttribute('aria-pressed', cur.hat === h); p.ext = 1; tiles.push(p); });
		if (ms.length) ['idle'].concat(ms).forEach(function (m) { var b = tile(mg, m, ''), p = liveTile(b, cur.id, cur.hat, m === 'idle' ? '' : m); b.setAttribute('aria-pressed', cur.mood === m); p.ext = 1; tiles.push(p); });
	}
	// Дайын жануар анимациясы ауыр: бір мезетте үшеуі ғана ойнайды, қалғаны сурет болып тұрады
	var fi = 0;
	setInterval(function () {
		if (!openP || calm || document.hidden) return; var l = tiles.filter(function (p) { return p.film; }); if (!l.length) return;
		l.forEach(function (p) { p.film.classList.remove('on'); p.film.replaceChildren(); }); l = l.filter(function (p) { return seen(p.b); }); if (!l.length) return;
		for (var n = 0; n < 3 && n < l.length; n++) (function (p) { var i = new Image(); i.alt = ''; i.onload = function () { if (p.film.isConnected) { p.film.classList.add('on'); p.film.replaceChildren(i); } }; i.src = '/assets/img/ava/' + p.b.dataset.k + '.webp'; })(l[fi++ % l.length]);
	}, 3000);
	function covers() {
		var g = $q('.bg_g'); if (!g.children.length) Object.keys(Bg.S).forEach(function (k) { var b = el('button'), c = el('canvas'); b.type = 'button'; b.dataset.b = k; b.title = Bg.S[k][0]; b.setAttribute('aria-label', Bg.S[k][0]); c.width = 300; c.height = 205; b.append(c); g.append(b); });
		covs = [].slice.call(g.children);
		covs.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.b === cur.bg); });
	}
	function changed() { return ['kind', 'id', 'hat', 'mood', 'bg', 'img', 'bgimg'].some(function (k) { return cur[k] !== saved[k]; }); }
	function sync() {
		hero.set(cur);
		$q('.av_none').setAttribute('aria-pressed', cur.kind === 'none'); $q('.acp_ava .av_own').setAttribute('aria-pressed', cur.kind === 'photo');
		$q('.bg_none').setAttribute('aria-pressed', !cur.bg); $q('.acp_cov .av_own').setAttribute('aria-pressed', cur.bg === 'own');
		P.querySelectorAll('.av_icons button').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.k === cur.id); });
		covs.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.b === cur.bg); });
		$q('.av_save').classList.toggle('dsp_n', !changed()); wake();
	}
	function pick(o) { Object.assign(cur, o); extras(); sync(); }

	$(P).on('click', '.av_chips button', function () { grp = +this.dataset.g; icons(); wake(); });
	$(P).on('click', '.av_icons button', function () { var k = this.dataset.k, kd = kindOf(k); files.img = null; pick({kind: kd, id: k, hat: 'none', mood: 'idle', img: ''}); });
	$(P).on('click', '.av_hats button', function () { var h = this.dataset.k; pick({hat: h, mood: moodsOf(cur.id, h).indexOf(cur.mood) < 0 ? 'idle' : cur.mood}); });
	$(P).on('click', '.av_moods button', function () { pick({mood: this.dataset.k}); });
	$(P).on('click', '.av_none', function () { files.img = null; pick({kind: 'none', id: '', hat: 'none', mood: 'idle', img: ''}); });
	$(P).on('click', '.bg_g button', function () { files.bg = null; cur.bg = this.dataset.b; cur.bgimg = ''; sync(); });
	$(P).on('click', '.bg_none', function () { files.bg = null; cur.bg = cur.bgimg = ''; sync(); });
	function url(f) { var u = URL.createObjectURL(f); urls.push(u); return u; }
	// Телефон фотосы үлкен болады: жібермей тұрып кішірейтеміз (HEIC-ті де браузер ашса, JPG болады)
	function shrink(f, max) { return new Promise(function (ok, no) { var i = new Image(), u = URL.createObjectURL(f); i.onload = function () { var k = Math.min(1, max / Math.max(i.naturalWidth, i.naturalHeight)), c = el('canvas'); c.width = i.naturalWidth * k; c.height = i.naturalHeight * k; var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(i, 0, 0, c.width, c.height); URL.revokeObjectURL(u); c.toBlob(function (b) { b ? ok(b) : no(); }, 'image/jpeg', .9); }; i.onerror = no; i.src = u; }); }
	function word(k) { return {kz: ['Бұл фото ашылмады, басқасын таңдаңыз', 'Байланыс қатесі, қайта көріңіз'], ru: ['Фото не открылось, выберите другое', 'Ошибка связи, попробуйте ещё раз'], en: ['This photo could not be opened, pick another', 'Connection error, please try again'], uz: ['Rasm ochilmadi, boshqasini tanlang', 'Aloqa xatosi, qayta urinib ko‘ring'], ky: ['Сүрөт ачылган жок, башкасын тандаңыз', 'Байланыш катасы, кайра аракет кылыңыз']}[window.ui_lang || 'kz'][k]; }
	$(P).on('change', '.av_file, .bg_file', function () {
		var f = this.files[0], bg = this.className === 'bg_file'; this.value = ''; if (!f) return;
		shrink(f, bg ? 1600 : 1000).then(function (b) { if (bg) { files.bg = b; cur.bg = 'own'; cur.bgimg = url(b); sync(); } else { files.img = b; pick({kind: 'photo', id: '', hat: 'none', mood: 'idle', img: url(b)}); } }, function () { mess(word(0), 'err'); });
	});
	$(P).on('keydown', 'label.av_own', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.querySelector('input').click(); } });

	// Тізімдерге арналған қозғалмайтын сурет: 400×400
	function still() {
		var c = el('canvas'), x = c.getContext('2d'); c.width = c.height = 400;
		var q = x.createRadialGradient(140, 100, 0, 140, 100, 380); q.addColorStop(0, '#fff'); q.addColorStop(1, cur.kind === 'live' ? Live.A[cur.id].bg : COL[cur.id]); x.fillStyle = q; x.fillRect(0, 0, 400, 400);
		var done = function () { return new Promise(function (ok, no) { c.toBlob(function (b) { b ? ok(b) : no(); }, 'image/png'); }); };
		var t = el('canvas'), o, n;
		if (cur.kind === 'live') { t.width = t.height = 440; o = Live.born(cur.id, cur.hat); o.shadow = false; o.blink = o.look = 99; o.go = 0; if (cur.mood !== 'idle') Live.feel(o, cur.mood, 0); for (n = 0; n < (Live.A[cur.id].car ? 1 : 40); n++) Live.step(o, .03, [0, 0]); Live.paint(t, o); x.drawImage(t, -20, -25); return done(); }
		if (cur.kind === 'look') { t.width = t.height = 360; o = Look.born(cur.id); Look.paint(t, o); x.drawImage(t, 20, 28); return done(); }
		return new Promise(function (ok, no) { var i = new Image(); i.onload = function () { x.drawImage(i, FILM.indexOf(cur.id) * 192, 0, 192, 192, 25, 35, 350, 350); ok(); }; i.onerror = no; i.src = '/assets/img/ava/film.webp'; }).then(done);
	}
	$(P).on('click', '.av_save button', function () {
		var btn = this, d = new FormData(), icon = ['live', 'look', 'film'].indexOf(cur.kind) >= 0; btn.classList.add('acp_wait');
		['kind', 'id', 'hat', 'mood', 'bg'].forEach(function (k) { d.append(k, cur[k]); }); d.append('csrf', P.dataset.csrf);
		(icon ? still() : Promise.resolve(files.img)).then(function (b) {
			if (b) d.append('img', b, 'a.' + (icon ? 'png' : 'jpg')); if (files.bg && cur.bg === 'own') d.append('bgimg', files.bg, 'b.jpg');
			return fetch('/acc/get.php?ava', {method: 'POST', body: d}).then(function (r) { return r.json(); });
		}).catch(function () { return {ok: false, msg: word(1)}; }).then(function (r) {
			btn.classList.remove('acp_wait'); mess(r.msg, r.ok ? 'ok' : 'err'); if (!r.ok) return;
			saved = r.ava; cur = copy(saved); files = {img: null, bg: null}; urls.splice(0).forEach(URL.revokeObjectURL); sync(); heads();
		});
	});

	// ---------- шапка мен «Ещё» мәзірі ----------
	function heads() {
		var ini = $q('.acp_hero .avx').dataset.ini;
		document.querySelectorAll('.ub1_lti.ava_box').forEach(function (b) { if (saved.img) { var i = el('img'); i.alt = ''; i.src = saved.img; b.replaceChildren(i); } else b.textContent = ini; });
		document.querySelectorAll('.bp_prof_av').forEach(function (b) { b.style.backgroundImage = saved.img ? 'url("' + saved.img + '")' : ''; b.textContent = saved.img ? '' : ini.charAt(0); });
		if (menu) menu.set(saved);
	}
	var mh = document.querySelector('.acc_menu .acc_hd'), mw = document.querySelector('.ub1_lx');
	if (mh && mw) {
		var ma = mh.querySelector('.acc_hd_av'), mb = el('span', 'avx'); mb.dataset.ini = $q('.acp_hero .avx').dataset.ini; ma.replaceChildren(mb); ma.classList.add('ac_open', 'av_hd'); ma.dataset.tab = 'ava'; ma.setAttribute('role', 'button');
		menu = Card(mh, mb);
		var first = function () { if (saved.kind === 'none' || saved.kind === 'photo') menu.set(saved.bg && !window.Bg && saved.bg !== 'own' ? Object.assign(copy(saved), {bg: ''}) : saved); }; first();
		var look = function () {
			var m = mw.parentElement.classList.contains('menu_act'); if (m === openM) return; openM = m;
			if (m) ready().then(function () { menu.set(saved); wake(); }, function () {}); else wake();
		};
		new MutationObserver(look).observe(mw.parentElement, {attributes: true, attributeFilter: ['class']});
	}
	// Тек керегі жүктеледі: иконка не дайын фон таңдалмаса, ештеңе алынбайды
	function ready(all) { return Promise.all([all || ['live', 'look'].indexOf(saved.kind) >= 0 ? load('live') : 0, all || (saved.bg && saved.bg !== 'own') ? load('bg') : 0]); }

	// account.js шақырады
	$(document).on('acp:open', function () { openP = true; ready().then(function () { sync(); }, function () { hero.set(Object.assign(copy(cur), {bg: '', kind: cur.img ? 'photo' : 'none'})); }); });
	$(document).on('acp:close', function () { openP = false; if (changed()) { cur = copy(saved); files = {img: null, bg: null}; urls.splice(0).forEach(URL.revokeObjectURL); } wake(); });
	$(document).on('acp:tab', function (e, t) {
		$q('.av_save').classList.toggle('av_hide', t !== 'ava' && t !== 'bg');
		if (t !== 'ava') tiles = []; if (t !== 'bg') covs = [];
		if (t !== 'ava' && t !== 'bg') return;
		ready(1).then(function () {
			if (t === 'ava') { var i = G.findIndex(function (g) { return g.indexOf(cur.id) >= 0; }); if (i >= 0) grp = i; tiles = []; icons(); extras(); } else covers();
			sync();
		}, function () { mess(word(1), 'err'); });
	});
	$(P).on('click', '.acp_face', function () { hero.poke(); });
})();
