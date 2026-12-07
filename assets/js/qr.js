// QR меню: баптау, QR код дизайны (түс, нүкте, бұрыш, логотип, жақтау), PNG және үстелдерді басып шығару
(function () {
	function page() { return document.querySelector('.qr_page'); }
	if (!page()) return;

	var logoImg = null, logoSrc = '';

	// Дизайн формадан
	function style() {
		var f = page().querySelector('.qr_design');
		if (!f) return {};
		var e = f.elements;
		return { color: e.color.value, bg: e.bg.value, frame_color: e.frame_color.value, dots: e.dots.value, eyes: e.eyes.value,
			frame: e.frame.checked, title: e.title.value, text: e.text.value, logo: e.logo.value };
	}

	function rr(x, c, X, Y, W, H, R) {
		R = Math.min(R, W / 2, H / 2);
		x.beginPath(); x.moveTo(X + R, Y); x.arcTo(X + W, Y, X + W, Y + H, R); x.arcTo(X + W, Y + H, X, Y + H, R);
		x.arcTo(X, Y + H, X, Y, R); x.arcTo(X, Y, X + W, Y, R); x.closePath(); x.fillStyle = c; x.fill();
	}

	// QR код суреті: url → canvas (size px, жақтаусыз шаршы бөлігі)
	// img: точканың өз логотипі (2026-12-08), жоқ болса — компанияныкі
	function draw(cv, url, st, size, bottom, img) {
		if (typeof qrcode === 'undefined') return;
		var LI = img && img.complete && img.naturalWidth ? img : (st.logo ? logoImg : null);
		var logo = LI && LI.complete && LI.naturalWidth;
		var q = qrcode(0, logo ? 'H' : 'M'); q.addData(url); q.make();
		var n = q.getModuleCount(), frame = !!st.frame;
		var pad = Math.round(size * 0.06), cell = (size - pad * 2) / n;
		var top = frame ? Math.round(size * 0.16) : 0, bot = frame ? Math.round(size * 0.16) : 0, fr = frame ? Math.round(size * 0.05) : 0;
		var W = size + fr * 2, H = size + top + bot + fr * 2;
		cv.width = W; cv.height = H;
		var x = cv.getContext('2d');
		x.clearRect(0, 0, W, H);
		if (frame) {
			rr(x, st.frame_color, 0, 0, W, H, size * 0.07);
			x.fillStyle = '#fff'; x.textAlign = 'center'; x.textBaseline = 'middle';
			x.font = '800 ' + Math.round(size * 0.075) + 'px Nunito, Arial, sans-serif';
			fit(x, st.title, W / 2, top / 2 + fr * 0.6, W - fr * 4);
			x.font = '700 ' + Math.round(size * (bottom ? 0.085 : 0.06)) + 'px Nunito, Arial, sans-serif';
			fit(x, bottom || st.text, W / 2, H - bot / 2 - fr * 0.6, W - fr * 4);
		}
		var ox = fr, oy = fr + top;
		rr(x, st.bg, ox, oy, size, size, frame ? size * 0.05 : 0);
		var X0 = ox + pad, Y0 = oy + pad;

		// Логотип орны (ортасы бос)
		var lz = logo ? Math.floor(n * 0.24) | 1 : 0, l0 = (n - lz) / 2, l1 = l0 + lz;
		function eye(r, c) { return (r < 7 && c < 7) || (r < 7 && c >= n - 7) || (r >= n - 7 && c < 7); }

		x.fillStyle = st.color;
		for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) {
			if (!q.isDark(r, c) || eye(r, c)) continue;
			if (logo && r >= l0 - 1 && r < l1 + 1 && c >= l0 - 1 && c < l1 + 1) continue;
			var px = X0 + c * cell, py = Y0 + r * cell;
			if (st.dots === 'dot') { x.beginPath(); x.arc(px + cell / 2, py + cell / 2, cell * 0.45, 0, 7); x.fill(); }
			else if (st.dots === 'round') rr(x, st.color, px + 0.3, py + 0.3, cell - 0.6, cell - 0.6, cell * 0.35);
			else x.fillRect(px, py, cell + 0.5, cell + 0.5);
		}
		// Бұрыштағы үш көз
		[[0, 0], [0, n - 7], [n - 7, 0]].forEach(function (p) {
			var ex = X0 + p[1] * cell, ey = Y0 + p[0] * cell, R = st.eyes === 'circle' ? 3.5 * cell : (st.eyes === 'round' ? 2 * cell : 0);
			rr(x, st.color, ex, ey, 7 * cell, 7 * cell, R);
			rr(x, st.bg, ex + cell, ey + cell, 5 * cell, 5 * cell, R * 0.7);
			rr(x, st.color, ex + 2 * cell, ey + 2 * cell, 3 * cell, 3 * cell, st.eyes === 'square' ? 0 : (st.eyes === 'circle' ? 1.5 * cell : cell));
		});
		if (logo) {
			var lx = X0 + l0 * cell, ly = Y0 + l0 * cell, ls = lz * cell, k = Math.min(ls / LI.naturalWidth, ls / LI.naturalHeight);
			var w = LI.naturalWidth * k, h = LI.naturalHeight * k;
			x.drawImage(LI, lx + (ls - w) / 2, ly + (ls - h) / 2, w, h);
		}
	}

	function fit(x, t, cx, cy, maxw) {
		t = String(t || '');
		while (t.length > 1 && x.measureText(t).width > maxw) t = t.slice(0, -2) + '…';
		x.fillText(t, cx, cy);
	}

	// Мәзір сілтемесі: компанияның өз домені болса https://домен/?..., әйтпесе qr сайты ?c=<атау>&...
	function menuUrl(p, q) {
		if (p.dataset.dom) return 'https://' + p.dataset.dom + '/' + (q ? '?' + q : '');
		return p.dataset.qr + '/?c=' + p.dataset.code + (q ? '&' + q : '');
	}

	function tableUrl(p, n) {
		var b = p.querySelector('.qr_branch');
		return menuUrl(p, (b ? 'b=' + b.value + '&' : '') + 't=' + encodeURIComponent(n));
	}

	// «Үстелдер» бетіндегі үстелдер (атауы, точкасы) бар болса — солар, әйтпесе 1..«Үстел саны»
	function tableList(p) {
		var list = p.querySelector('.qr_list'), names = [], tl = [];
		try { names = JSON.parse(list.dataset.names || '[]'); } catch (e) {}
		var bs = p.querySelector('.qr_branch'), br = bs ? +bs.value : 0;
		if (names.length) names.forEach(function (x) { if (!x[1] || !br || x[1] === br) tl.push(x[0]); });
		else for (var i = 1; i <= (+list.dataset.tables || 0); i++) tl.push(String(i));
		return tl;
	}

	function catUrl(p, k) { return menuUrl(p, 'k=' + k); }

	// Точка логотиптері (.qr_bt[data-logo]): алдын ала жүктеледі
	var bImgs = {};
	function bImg(el) { var s = el.dataset.logo; return s ? bImgs[s] : null; }
	function withLogo(done) {
		var wait = 1, fin = function () { if (--wait === 0) done(); };
		document.querySelectorAll('.qr_bt[data-logo]').forEach(function (el) {
			var s = el.dataset.logo; if (!s || (bImgs[s] && bImgs[s].complete)) return;
			wait++; var im = new Image(); im.onload = im.onerror = fin; im.src = s; bImgs[s] = im;
		});
		withLogo0(fin);
	}
	function withLogo0(done) {
		var st = style();
		if (!st.logo) { logoImg = null; logoSrc = ''; return done(); }
		if (logoSrc === st.logo && logoImg && logoImg.complete) return done();
		logoSrc = st.logo; logoImg = new Image();
		logoImg.onload = logoImg.onerror = done;
		logoImg.src = st.logo;
	}

	function render() {
		withLogo(function () {
			var p = page(); if (!p) return;
			var st = style(), cv = p.querySelector('.qr_cv');
			if (cv) draw(cv, cv.dataset.url, st, 520);
			var list = p.querySelector('.qr_list');
			if (!list) return;
			var tl = tableList(p), n = tl.length;
			list.innerHTML = '';
			tl.forEach(function (t) {
				var a = document.createElement('a'); a.className = 'qr_t'; a.href = tableUrl(p, t); a.target = '_blank';
				var c = document.createElement('canvas'); draw(c, tableUrl(p, t), st, 300, 'Үстел ' + t);
				a.appendChild(c); list.appendChild(a);
			});
			p.querySelectorAll('.qr_ct').forEach(function (el) { draw(el.querySelector('canvas'), catUrl(p, el.dataset.k), st, 300, el.dataset.name); });
			p.querySelectorAll('.qr_bt').forEach(function (el) { draw(el.querySelector('canvas'), el.dataset.url, st, 300, el.dataset.name, bImg(el)); });
			p.querySelector('.qr_tables_e').classList.toggle('dsp_n', n > 0);
			p.querySelector('.qr_print').classList.toggle('dsp_n', n === 0);
			var ff = p.querySelector('.qr_frame_f'); if (ff) ff.classList.toggle('dsp_n', !st.frame);
		});
	}

	function post(act, d, done) {
		d.append('csrf', page().dataset.csrf);
		fetch('/qr/get.php?' + act, { method: 'POST', body: d })
			.then(function (r) { return r.json(); })
			.catch(function () { return { ok: false, msg: 'Байланыс қатесі, қайта көріңіз' }; })
			.then(done);
	}

	// Сілтемедегі атау: сақталса бет жаңарады (сілтемелер мен QR жаңа атаумен)
	$(document).on('input', '.qr_slug input[name=slug]', function () {
		var v = this.value.toLowerCase().replace(/[^a-z0-9-]/g, '');
		if (v !== this.value) this.value = v;
	});
	$(document).on('submit', '.qr_slug', function (e) {
		e.preventDefault();
		var btn = this.querySelector('.qr_slug_save');
		btn.classList.add('cl_btn_wait');
		post('slug', new FormData(this), function (r) {
			btn.classList.remove('cl_btn_wait');
			mess(r.ok ? 'Сәтті сақталды' : (r.msg || 'Қате'));
			if (r.ok) location.reload();
		});
	});

	$(document).on('submit', '.qr_form', function (e) {
		e.preventDefault();
		var p = page(), form = this, btn = form.querySelector('.qr_save');
		btn.classList.add('cl_btn_wait');
		post('save', new FormData(form), function (r) {
			btn.classList.remove('cl_btn_wait');
			mess(r.ok ? 'Сәтті сақталды' : (r.msg || 'Қате'));
			if (r.ok) { p.querySelector('.qr_list').dataset.tables = form.elements.tables.value; render(); }
		});
	});

	// Мәзір көрінісі (company_menu.look)
	// Шаблон таңдалса, түс әлі әдепкі болса, шаблонның өз түсі қойылады
	$(document).on('change', '.qr_tpl input', function () {
		var a = this.form.elements.accent, def = ['#0ea768', '#ff4d6d', '#ff6a2b', '#f4511e', '#b7ce59', '#c6f432', '#f26b1d', '#2f8a4f',
			'#d9b86a', '#b08a3e', '#ff7751', '#111111', '#d98a32', '#eb4302', '#1d4ed8', '#2d8747', '#ff8a3d', '#e34923',
			'#d7263d', '#ff5a1f', '#d6402b', '#c2547a', '#b38b4d', '#0b7a75', '#ff7a1a', '#5b6b3a', '#1f3d3a'];
		if (a && def.indexOf(a.value.toLowerCase()) >= 0) { a.value = def[this.value] || def[0]; clrSync(a.form); }
	});

	// Негізгі түс: дайын түс басылса не өз түсі таңдалса — белсенді сақина мен hex жаңарады
	function clrSync(f) {
		var a = f && f.elements.accent, box = f && f.querySelector('.qr_clr');
		if (!a || !box) return;
		var v = a.value.toLowerCase(), hit = false;
		box.querySelectorAll('button.qr_cs').forEach(function (b) { var on = b.dataset.c === v; b.classList.toggle('on', on); hit = hit || on; });
		var own = box.querySelector('.qr_cs_own');
		own.classList.toggle('on', !hit); own.style.setProperty('--c', v);
		box.querySelector('.qr_clr_v i').style.background = v;
		box.querySelector('.qr_clr_v b').textContent = v.toUpperCase();
	}
	$(document).on('click', '.qr_clr button.qr_cs', function () {
		var f = this.closest('form'); f.elements.accent.value = this.dataset.c; clrSync(f);
	});
	$(document).on('input change', '.qr_clr input[type=color]', function () { clrSync(this.form); });
	$(document).on('submit', '.qr_look', function (e) {
		e.preventDefault();
		var btn = this.querySelector('.qr_lsave');
		btn.classList.add('cl_btn_wait');
		post('look', new FormData(this), function (r) {
			btn.classList.remove('cl_btn_wait');
			mess(r.ok ? 'Сәтті сақталды' : (r.msg || 'Қате'));
		});
	});

	// Точка көрінісін компанияныкіне қайтару
	$(document).on('click', '.qr_lreset', function () {
		var f = this.closest('form'), d = new FormData(f); d.append('look_reset', '1');
		post('look', d, function (r) {
			mess(r.ok ? 'Сәтті сақталды' : (r.msg || 'Қате'));
			if (r.ok) location.reload();
		});
	});

	// Дизайн: өзгерген сайын алдын ала көрініс, «Сақтау» базаға (файлға) жазады
	$(document).on('input change', '.qr_design', render);
	$(document).on('submit', '.qr_design', function (e) {
		e.preventDefault();
		var btn = this.querySelector('.qr_dsave');
		btn.classList.add('cl_btn_wait');
		post('style', new FormData(this), function (r) {
			btn.classList.remove('cl_btn_wait');
			mess(r.ok ? 'Сәтті сақталды' : (r.msg || 'Қате'));
		});
	});

	$(document).on('change', '.qr_logo_up input', function () {
		var f = this.files[0]; if (!f) return;
		var d = new FormData(); d.append('file', f);
		post('logo', d, function (r) {
			mess(r.ok ? 'Сәтті сақталды: логотип' : (r.msg || 'Қате'));
			if (!r.ok) return;
			var p = page();
			p.querySelector('.qr_design').elements.logo.value = r.url;
			p.querySelector('.qr_logo_del').classList.remove('dsp_n');
			render();
		});
		this.value = '';
	});

	$(document).on('click', '.qr_logo_del', function () {
		var b = this;
		ask('Логотипті өшіру керек пе?', function () {
			post('logo_del', new FormData(), function (r) {
				mess(r.ok ? 'Сәтті өшірілді' : (r.msg || 'Қате'));
				if (!r.ok) return;
				page().querySelector('.qr_design').elements.logo.value = '';
				b.classList.add('dsp_n');
				render();
			});
		}, { danger: true, ok: 'Өшіру' });
	});

	$(document).on('change', '.qr_branch', render);
	$(document).on('click', '.qr_copy', function () { copytext(this.dataset.url); });

	// PNG: үлкен өлшемде
	$(document).on('click', '.qr_png', function () {
		withLogo(function () {
			var p = page(), cv = document.createElement('canvas');
			draw(cv, p.querySelector('.qr_cv').dataset.url, style(), 1400);
			var a = document.createElement('a'); a.href = cv.toDataURL('image/png'); a.download = 'qr-menu-' + p.dataset.code + '.png'; a.click();
		});
	});

	// Санат QR: PNG үлкен өлшемде, атауы астыңғы жазуда
	$(document).on('click', '.qr_cpng', function () {
		var el = this.closest('.qr_ct');
		withLogo(function () {
			var p = page(), cv = document.createElement('canvas');
			draw(cv, catUrl(p, el.dataset.k), style(), 1400, el.dataset.name);
			var a = document.createElement('a'); a.href = cv.toDataURL('image/png'); a.download = 'qr-' + p.dataset.code + '-k' + el.dataset.k + '.png'; a.click();
		});
	});

	// QR мәзір: Бірге | Точка бойынша бөлек (company.branch_qr). Бет жаңармайды: data-bqr ауысады,
	// жоғарғы бір сілтеме не точкалардың сілтемесі мен QR коды көрінеді (CSS .qr_m0/.qr_m1). Сақталмаса, таңдау қайтады.
	$(document).on('change', '.qr_bqr input', function () {
		var p = page(), v = this.value, was = p.dataset.bqr, box = this.closest('.qr_bqr');
		p.dataset.bqr = v;
		box.classList.add('qr_wait');
		var d = new FormData(); d.append('branch_qr', v);
		post('bqr', d, function (r) {
			box.classList.remove('qr_wait');
			if (!r.ok) {
				p.dataset.bqr = was;
				var back = box.querySelector('input[value="' + was + '"]'); if (back) back.checked = true;
				return mess(r.msg || 'Қате');
			}
			mess('Сәтті сақталды');
			render();
		});
	});

	// Точканың өз логотипі: жүктеу / өшіру (бос болса компанияның логотипі)
	$(document).on('change', '.qr_blogo_up input', function () {
		var f = this.files[0], el = this.closest('.qr_bt'); if (!f) return;
		var d = new FormData(); d.append('file', f); d.append('b', el.dataset.b);
		post('logo', d, function (r) {
			mess(r.ok ? 'Сәтті сақталды: логотип' : (r.msg || 'Қате'));
			if (!r.ok) return;
			el.dataset.logo = r.url; el.querySelector('.qr_blogo_del').classList.remove('dsp_n');
			render();
		});
		this.value = '';
	});
	$(document).on('click', '.qr_blogo_del', function () {
		var b = this, el = this.closest('.qr_bt');
		ask('Точка логотипін өшіру керек пе?', function () {
			var d = new FormData(); d.append('b', el.dataset.b);
			post('logo_del', d, function (r) {
				mess(r.ok ? 'Сәтті өшірілді' : (r.msg || 'Қате'));
				if (!r.ok) return;
				delete el.dataset.logo; b.classList.add('dsp_n');
				render();
			});
		}, { danger: true, ok: 'Өшіру' });
	});

	// Точка QR: PNG үлкен өлшемде, точка атауы астыңғы жазуда
	$(document).on('click', '.qr_bpng', function () {
		var el = this.closest('.qr_bt');
		withLogo(function () {
			var p = page(), cv = document.createElement('canvas');
			draw(cv, el.dataset.url, style(), 1400, el.dataset.name, bImg(el));
			var a = document.createElement('a'); a.href = cv.toDataURL('image/png'); a.download = 'qr-' + p.dataset.code + '-b' + el.dataset.b + '.png'; a.click();
		});
	});

	// Точкалар: A4 бетке 4-тен
	$(document).on('click', '.qr_bprint', function () {
		withLogo(function () {
			var p = page(), st = style(), h = '';
			p.querySelectorAll('.qr_bt').forEach(function (el) {
				var cv = document.createElement('canvas'); draw(cv, el.dataset.url, st, 900, el.dataset.name, bImg(el));
				h += '<div class="t"><img src="' + cv.toDataURL('image/png') + '"></div>';
			});
			if (h) printPage(p, h);
		});
	});

	// Санаттар: A4 бетке 4-тен
	$(document).on('click', '.qr_cprint', function () {
		withLogo(function () {
			var p = page(), st = style(), h = '';
			p.querySelectorAll('.qr_ct').forEach(function (el) {
				var cv = document.createElement('canvas'); draw(cv, catUrl(p, el.dataset.k), st, 900, el.dataset.name);
				h += '<div class="t"><img src="' + cv.toDataURL('image/png') + '"></div>';
			});
			if (!h) return;
			printPage(p, h);
		});
	});

	function printPage(p, h) {
		var w = window.open('', '_blank');
		if (!w) return mess('Терезе ашылмады, браузерде рұқсат беріңіз');
		w.document.write('<!doctype html><html><head><meta charset="utf-8"><title>QR · ' + $('<div>').text(p.dataset.name).html() + '</title><style>' +
			'@page{size:A4;margin:8mm}body{margin:0}.g{display:grid;grid-template-columns:1fr 1fr;gap:8mm}' +
			'.t{break-inside:avoid;text-align:center}.t img{width:85mm;max-width:100%}' +
			'</style></head><body><div class="g">' + h + '</div><script>onload=function(){print()}<\/script></body></html>');
		w.document.close();
	}

	// Үстелдер: A4 бетке 4-тен, сол дизайнмен
	$(document).on('click', '.qr_print', function () {
		withLogo(function () {
			var p = page(), tl = tableList(p), st = style(), h = '';
			if (!tl.length) return;
			tl.forEach(function (t) {
				var cv = document.createElement('canvas'); draw(cv, tableUrl(p, t), st, 900, 'Үстел ' + t);
				h += '<div class="t"><img src="' + cv.toDataURL('image/png') + '"></div>';
			});
			var w = window.open('', '_blank');
			if (!w) return mess('Терезе ашылмады, браузерде рұқсат беріңіз');
			w.document.write('<!doctype html><html><head><meta charset="utf-8"><title>QR · ' + $('<div>').text(p.dataset.name).html() + '</title><style>' +
				'@page{size:A4;margin:8mm}body{margin:0}.g{display:grid;grid-template-columns:1fr 1fr;gap:8mm}' +
				'.t{break-inside:avoid;text-align:center}.t img{width:85mm;max-width:100%}' +
				'</style></head><body><div class="g">' + h + '</div><script>onload=function(){print()}<\/script></body></html>');
			w.document.close();
		});
	});

	render();
	if (document.fonts && document.fonts.ready) document.fonts.ready.then(render);
	$(document).on('ajx:done', render);
})();
