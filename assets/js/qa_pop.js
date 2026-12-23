// Шапкадағы «+ Қосу» поп-аптары (block/qa_pop.php), user 2026-12-21: бет ауыспайды, бәрі осы терезеде.
// Расход → opiu/exp.php, Зарплата → team/zp_quick.php, Накладной → waybill/quick.php + waybill/get.php?save
(function () {
	if (window.qapReady) return; window.qapReady = 1;
	var $p, CSRF = '';
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	// Смена ұяшығында ₸-сыз (user 2026-12-21: «тенге неге астына түсіп кеткен» — кейбір қаріпте ₸ жеке жолға түседі)
	function num0(v) { return String(Math.round(+v || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0'); }
	function money(v) { return String(Math.round(+v || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0') + '\u00a0₸'; }
	function num(v) { var n = parseFloat(String(v || '').replace(/\s/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; }
	function ymd(t) { var z = function (n) { return (n < 10 ? '0' : '') + n; }; return t.getFullYear() + '-' + z(t.getMonth() + 1) + '-' + z(t.getDate()); }
	function addDays(d, n) { var t = new Date(d + 'T00:00:00'); t.setDate(t.getDate() + n); return ymd(t); }
	function toast(m, ok) { if (typeof mess === 'function') mess(m, ok ? 'ok' : 'err'); }
	function post(url, data) {
		var fd = new FormData(); Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
		return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.text(); })
			.then(function (t) { try { return JSON.parse(t); } catch (e) { return { ok: false, err: 'Сервер қатесі' }; } })
			.catch(function () { return { ok: false, err: 'Байланыс қатесі, қайта көріңіз' }; });
	}
	function get(url) { return post(url, {}); }
	// тамшы батырма (lg.js): басқанда → батырмаға қосылады, сақталса ✓ шығады. lg.js жоқ болса бұрынғыдай
	function act(b, sel, busy, ok) { b.find(sel).each(function () { if (window.LG) LG.act(this, busy, ok); }); }
	function busy(btn) { if (btn.lg) btn.lg.busy(); else btn.classList.add('qap_wait'); }
	function fail(btn) { if (btn.lg) btn.lg.fail(); else btn.classList.remove('qap_wait'); }
	function done(btn, fn) { if (btn.lg) return btn.lg.done(fn); btn.classList.remove('qap_wait'); if (fn) fn(); }

	function shell(icon, title, wide) {
		$('.qap').remove();
		$p = $('<div class="qap"><div class="qap_bg"></div><div class="qap_c' + (wide ? ' qap_wide' : '') + '" role="dialog" aria-modal="true"><div class="qap_hd"><div class="qap_ic"><i class="fal ' + icon + '"></i></div><div class="qap_t">' + esc(title) + '</div><div class="qap_x"><i class="fal fa-times"></i></div></div><div class="qap_b"><div class="qap_empty">Жүктелуде...</div></div></div></div>');
		$('body').append($p); $('#html').addClass('ovr_h');
		requestAnimationFrame(function () { $p.addClass('qap_on'); });
		$p.on('click', '.qap_bg, .qap_x', close);
		return $p.find('.qap_b');
	}
	function close() { if (!$p) return; $p.remove(); $p = null; $('#html').removeClass('ovr_h'); }
	$(document).on('keydown', function (e) { if (e.key === 'Escape' && $p) close(); });
	// чиптер: бір таңдау
	$(document).on('click', '.qap .qap_chips .qap_chip:not(.qap_dpk), .qap .qap_seg .qap_chip', function () { $(this).addClass('qap_on').siblings().removeClass('qap_on'); });
	function chipVal(sel) { return $p.find(sel + ' .qap_on').attr('data-v') || ''; }
	// күн: Бүгін / Кеше / Алдыңғы күн / «Басқа күн» — өзіміздің күнтізбе (браузердің date өрісі емес), болашақ жабық
	var MN = ['қаңтар', 'ақпан', 'наурыз', 'сәуір', 'мамыр', 'маусым', 'шілде', 'тамыз', 'қыркүйек', 'қазан', 'қараша', 'желтоқсан'];
	var MNB = ['Қаңтар', 'Ақпан', 'Наурыз', 'Сәуір', 'Мамыр', 'Маусым', 'Шілде', 'Тамыз', 'Қыркүйек', 'Қазан', 'Қараша', 'Желтоқсан'];
	function dname(d) { var t = new Date(d + 'T00:00:00'); return t.getDate() + ' ' + MN[t.getMonth()]; }
	// user 2026-12-21: «қосу дегенде күн таңдалмасын, ағымдағы күн қосылсын» — күн өрісі жоқ, әрқашан бүгін (тақырыпта көрінеді)
	// past — бүгін емес, басқа күнге ашылды (Күндік есеп)
	function dayToday(today, past) {
		if ($p) $p.find('.qap_t').html($p.find('.qap_t').text() + '<em class="qap_td">' + dname(today) + (past ? '' : ' · бүгін') + '</em>');
		return '<div class="qap_dayf" data-today="' + today + '" hidden></div>';
	}
	// Накладной: күнді таңдауға болады (user «тек накладной басқа»)
	function dayField(today, label) {
		var h = '<div class="qap_f qap_dayf" data-today="' + today + '"><div class="qap_l">' + (label || 'Күн') + '</div><div class="qap_chips qap_day">';
		[['Бүгін', 0], ['Кеше', -1], ['Алдыңғы күн', -2]].forEach(function (q, i) { h += '<div class="qap_chip' + (i ? '' : ' qap_on') + '" data-v="' + addDays(today, q[1]) + '">' + q[0] + '</div>'; });
		return h + '<div class="qap_chip qap_dpk" data-v=""><span><i class="fal fa-calendar-alt"></i> <b>Басқа күн</b></span></div></div><div class="qap_cal" hidden></div></div>';
	}
	function dayVal() { return $p.find('.qap_day .qap_on').attr('data-v') || $p.find('.qap_dayf').attr('data-today'); }
	function calRender($f, view) {
		var today = $f.attr('data-today'), sel = dayVal(), y = view.getFullYear(), m = view.getMonth();
		var first = new Date(y, m, 1), st = new Date(first); st.setDate(1 - (first.getDay() + 6) % 7);
		var nextOff = ymd(new Date(y, m + 1, 1)) > today;
		var h = '<div class="qap_calh"><a class="qap_caln" data-nav="-1"><i class="far fa-angle-left"></i></a><b>' + MNB[m] + ' ' + y + '</b><a class="qap_caln' + (nextOff ? ' qap_off' : '') + '" data-nav="1"><i class="far fa-angle-right"></i></a></div><div class="qap_calg">';
		['Дс', 'Сс', 'Ср', 'Бс', 'Жм', 'Сб', 'Жс'].forEach(function (w) { h += '<span class="qap_calw">' + w + '</span>'; });
		for (var i = 0; i < 42; i++) {
			var d = ymd(st), c = 'qap_cald' + (st.getMonth() !== m ? ' qap_calo' : '') + (d === today ? ' qap_calt' : '') + (d === sel ? ' qap_on' : '') + (d > today ? ' qap_off' : '');
			h += '<span class="' + c + '" data-d="' + d + '">' + st.getDate() + '</span>';
			st.setDate(st.getDate() + 1);
			if (i >= 34 && st.getMonth() !== m) break;
		}
		$f.find('.qap_cal').html(h + '</div>').data('view', view);
	}
	$(document).on('click', '.qap_day .qap_chip:not(.qap_dpk)', function () { $(this).closest('.qap_dayf').find('.qap_cal').prop('hidden', true); $(this).trigger('qap_day'); });
	$(document).on('click', '.qap_dpk', function () {
		var $f = $(this).closest('.qap_dayf'), c = $f.find('.qap_cal');
		if (!c.prop('hidden') && c.html()) { c.prop('hidden', true); return; }
		calRender($f, new Date((dayVal() || $f.attr('data-today')) + 'T00:00:00')); c.prop('hidden', false);
	});
	$(document).on('click', '.qap_caln:not(.qap_off)', function () {
		var $f = $(this).closest('.qap_dayf'), v = new Date($f.find('.qap_cal').data('view')); v.setDate(1); v.setMonth(v.getMonth() + (+this.getAttribute('data-nav'))); calRender($f, v);
	});
	function setDay($f, d) {
		var today = $f.attr('data-today'); if (!d || d > today) d = today;
		var chips = $f.find('.qap_day .qap_chip'); chips.removeClass('qap_on');
		var same = chips.filter('[data-v="' + d + '"]').not('.qap_dpk');
		if (same.length) { same.addClass('qap_on'); $f.find('.qap_dpk b').text('Басқа күн'); }
		else $f.find('.qap_dpk').attr('data-v', d).addClass('qap_on').find('b').text(dname(d));
	}
	$(document).on('click', '.qap_cald:not(.qap_off)', function () {
		var $f = $(this).closest('.qap_dayf'), d = this.getAttribute('data-d'), today = $f.attr('data-today'), chips = $f.find('.qap_day .qap_chip');
		chips.removeClass('qap_on');
		var same = chips.filter('[data-v="' + d + '"]').not('.qap_dpk');
		if (same.length) { same.addClass('qap_on'); $f.find('.qap_dpk b').text('Басқа күн'); }
		else $f.find('.qap_dpk').attr('data-v', d).addClass('qap_on').find('b').text(dname(d));
		$f.find('.qap_cal').prop('hidden', true);
		$f.trigger('qap_day');
	});

	// Терезеде жазылған дерек артындағы бетте де бірден көрінсін: [data-qa-live] блогы жаңарады (Күндік есеп)
	function live() { if (window.ajx && $('[data-qa-live]').length) ajx('[data-qa-live]'); }

	// ---------- Расход ----------
	// day — қай күнге жазылады (Күндік есепте ашық тұрған күн), бос болса бүгін
	function openExp(day) {
		var b = shell('fa-receipt', 'Расход қосу');
		get('/opiu/exp.php' + (day ? '?d=' + day : '')).then(function (r) {
			if (!r.ok) { b.html('<div class="qap_empty">' + esc(r.err || 'Қате') + '</div>'); return; }
			var h = '<div class="qap_f"><div class="qap_l">Санат</div>', g = null;
			r.cats.forEach(function (c) {
				if (c.g !== g) { h += (g === null ? '' : '</div>') + '<div class="qap_g">' + esc(c.g) + '</div><div class="qap_chips qap_cat">'; g = c.g; }
				h += '<div class="qap_chip" data-v="' + c.k + '">' + esc(c.n) + '</div>';
			});
			h += '</div></div>'
				+ '<div class="qap_f"><div class="qap_l">Сома</div><input class="qap_in qap_big qap_sum" inputmode="numeric" placeholder="0"></div>'
				+ '<div class="qap_f"><div class="qap_l">Не үшін</div><input class="qap_in qap_note" maxlength="255" placeholder="Мысалы: газ баллон, пакет, такси"></div>'
				+ '<div class="qap_f"><div class="qap_l">Төлем</div><div class="qap_chips qap_pay"><div class="qap_chip qap_on" data-v="cash">Қолма-қол</div><div class="qap_chip" data-v="kaspi">Kaspi</div><div class="qap_chip" data-v="card">Карта</div><div class="qap_chip" data-v="other">Басқа</div></div></div>'
				+ dayToday(r.d, r.d !== r.today)
				+ '<div class="qap_btns"><button type="button" class="qap_btn qap_go"><i class="far fa-plus"></i> Қосу</button></div>'
				+ '<div class="qap_list"></div>';
			b.html(h); act(b, '.qap_go', 'Қосылуда', 'Қосылды');
			// бір топта бірнеше chips блогы: таңдау барлық санатта біреу
			b.on('click', '.qap_cat .qap_chip', function () { b.find('.qap_cat .qap_chip').not(this).removeClass('qap_on'); });
			var list = function (x) {
				var s = '<div class="qap_lh"><span>' + (r.d === r.today ? 'Бүгінгі расходтар' : 'Осы күннің расходтары') + '</span><span>' + money(x.sum) + '</span></div>';
				if (!x.items.length) s += '<div class="qap_empty">Әзірге жоқ</div>';
				x.items.forEach(function (i) { s += '<div class="qap_li"><div class="qap_li_m"><b>' + esc(i.cat) + '</b><span>' + esc([i.note, i.pay, i.time, i.who].filter(Boolean).join(' · ')) + '</span></div><div class="qap_li_s">' + money(i.amount) + '</div><div class="qap_li_d" data-id="' + i.id + '" title="Өшіру"><i class="fal fa-trash-alt"></i></div></div>'; });
				b.find('.qap_list').html(s);
			};
			list(r);
			b.on('qap_day', function () { get('/opiu/exp.php?d=' + dayVal()).then(function (x) { if (x.ok) list(x); }); });
			b.on('click', '.qap_go', function () {
				var btn = this, d = { k: b.find('.qap_cat .qap_on').attr('data-v') || '', v: num(b.find('.qap_sum').val()), note: b.find('.qap_note').val(), pay: chipVal('.qap_pay'), d: dayVal() };
				if (!d.k) return toast('Санатты таңдаңыз');
				if (d.v <= 0) { b.find('.qap_sum').focus(); return toast('Соманы жазыңыз'); }
				busy(btn);
				post('/opiu/exp.php?add', d).then(function (x) {
					if (!x.ok) { fail(btn); return toast(x.err || 'Қате'); }
					done(btn);
					toast('Расход қосылды, ОПиУ-ға түсті', 1); list(x); live();
					b.find('.qap_sum, .qap_note').val(''); b.find('.qap_sum').focus();
				});
			});
			b.on('click', '.qap_li_d', function () {
				var id = this.getAttribute('data-id');
				if (!confirm('Расходты өшіресіз бе?')) return;
				post('/opiu/exp.php?del', { id: id }).then(function (x) { if (!x.ok) return toast(x.err || 'Қате'); toast('Өшірілді', 1); list(x); live(); });
			});
		});
	}

	// ---------- Зарплата ----------
	function openZp() {
		var b = shell('fa-wallet', 'Зарплата');
		get('/team/zp_quick.php').then(function (r) {
			if (!r.ok) { b.html('<div class="qap_empty">' + esc(r.err || 'Қате') + '</div>'); return; }
			var people = r.people;
			var h = '<div class="qap_seg qap_kind"><div class="qap_chip qap_on" data-v="p">Берілді</div><div class="qap_chip" data-v="b">Бонус</div><div class="qap_chip" data-v="f">Штраф</div></div>'
				+ '<div class="qap_f"><div class="qap_l">Жұмысшы</div><div class="qap_chips qap_who"></div></div>'
				+ '<div class="qap_f"><div class="qap_l">Сома</div><input class="qap_in qap_big qap_sum" inputmode="numeric" placeholder="0"></div>'
				+ '<div class="qap_f qap_why" hidden><div class="qap_l">Себебі</div><input class="qap_in qap_note" maxlength="200" placeholder="Мысалы: кешікті, жақсы жұмыс"></div>'
				+ dayToday(r.today)
				+ '<div class="qap_btns"><button type="button" class="qap_btn qap_go"><i class="far fa-check"></i> Сақтау</button></div>'
				+ '<div class="qap_list"></div>';
			b.html(h); act(b, '.qap_go', 'Сақталуда', 'Сақталды');
			var who = function () {
				var cur = chipVal('.qap_who'), s = '';
				if (!people.length) s = '<div class="qap_empty">Жұмысшылар тізімі бос. Алдымен «Жұмысшылар» бетінде қосыңыз.</div>';
				people.forEach(function (w) { s += '<div class="qap_chip' + (w.n === cur ? ' qap_on' : '') + '" data-v="' + esc(w.n) + '" data-sum="' + (w.due === null ? w.bal : w.due) + '">' + esc(w.n) + '<em>' + esc(w.pos) + (w.sh ? ' · смена ' + money(w.sh) + (w.due === 0 ? ' (берілген)' : '') : '') + (w.bal ? ' · қалдық ' + money(w.bal) : '') + '</em></div>'; });
				b.find('.qap_who').html(s);
			};
			var list = function (items) {
				var s = '<div class="qap_lh"><span>Бүгінгі жазбалар</span></div>';
				if (!items.length) s += '<div class="qap_empty">Әзірге жоқ</div>';
				items.forEach(function (i) { s += '<div class="qap_li"><div class="qap_li_m"><b>' + esc(i.n) + '</b><span>' + esc([i.kind, i.note, i.time].filter(Boolean).join(' · ')) + '</span></div><div class="qap_li_s">' + (i.kind === 'Штраф' ? '−' : '') + money(i.amount) + '</div><div class="qap_li_d" data-id="' + i.id + '" title="Өшіру"><i class="fal fa-trash-alt"></i></div></div>'; });
				b.find('.qap_list').html(s);
			};
			who(); list(r.items);
			b.on('click', '.qap_kind .qap_chip', function () { b.find('.qap_why').prop('hidden', this.getAttribute('data-v') === 'p'); });
			// Берілді: жұмысшыны таңдаса, сол күнгі сменасы (сменасы жоқ болса жалпы қалдығы) сома болып қойылады; қолмен жазылғанына тимейді
			var auto = 0;
			b.on('click', '.qap_who .qap_chip', function () {
				var v = Math.max(0, +this.getAttribute('data-sum')), $s = b.find('.qap_sum'), c = num($s.val());
				if (chipVal('.qap_kind') === 'p' && (!c || c === auto)) { auto = v; $s.val(v || ''); }
			});
			b.on('qap_day', function () { get('/team/zp_quick.php?d=' + dayVal()).then(function (x) { if (x.ok) list(x.items); }); });
			b.on('click', '.qap_go', function () {
				var btn = this, d = { kind: chipVal('.qap_kind'), name: chipVal('.qap_who'), amount: num(b.find('.qap_sum').val()), note: b.find('.qap_note').val(), d: dayVal() };
				if (!d.name) return toast('Жұмысшыны таңдаңыз');
				if (d.amount <= 0) { b.find('.qap_sum').focus(); return toast('Соманы жазыңыз'); }
				busy(btn);
				post('/team/zp_quick.php?add&d=' + d.d, d).then(function (x) {
					if (!x.ok) { fail(btn); return toast(x.err || 'Қате'); }
					done(btn);
					toast({ p: 'Берілді деп жазылды', b: 'Бонус жазылды', f: 'Штраф жазылды' }[d.kind], 1); live();
					people = x.people; who(); list(x.items); b.find('.qap_sum, .qap_note').val('');
				});
			});
			b.on('click', '.qap_li_d', function () {
				var id = this.getAttribute('data-id');
				if (!confirm('Жазбаны өшіресіз бе?')) return;
				post('/team/zp_quick.php?del&d=' + dayVal(), { id: id }).then(function (x) { if (!x.ok) return toast(x.err || 'Қате'); toast('Өшірілді', 1); people = x.people; who(); list(x.items); live(); });
			});
		});
	}

	// ---------- Смена ----------
	function openSh() {
		var b = shell('fa-calendar-check', 'Смена');
		var load = function (d) {
			return get('/team/zp_quick.php?shift&d=' + (d || '')).then(function (r) {
				if (!r.ok) { b.find('.qap_shg').html('<div class="qap_empty">' + esc(r.err || 'Қате') + '</div>'); return r; }
				var s = '', any = 0;
				r.groups.forEach(function (g) {
					var n = g.p.filter(function (x) { return x.on; }).length;
					s += '<div class="qap_f qap_shgr"><div class="qap_l qap_shl"><span><i class="fal ' + g.ic + '"></i> ' + esc(g.n) + '</span><em>' + n + ' / ' + g.p.length + ' жұмыста</em></div><div class="qap_shc">';
					if (!g.p.length) s += '<div class="qap_empty">Бұл топта жұмысшы жоқ</div>';
					g.p.forEach(function (x) { any = 1; s += '<div class="qap_sh' + (x.on ? ' qap_on' : '') + '" data-n="' + esc(x.n) + '" data-p="' + x.p + '"><i class="far ' + (x.on ? 'fa-check-circle' : 'fa-circle') + '"></i><span><b>' + esc(x.n) + '</b><em>' + (x.on && x.a ? num0(x.a) : (!x.on && x.r ? 'ставка ' + num0(x.r) : esc(x.pn))) + '</em></span></div>'; });
					s += '</div></div>';
				});
				if (!any) s += '<div class="qap_empty">Жұмысшылар тізімі бос. Алдымен «Жұмысшылар» бетінде қосыңыз.</div>';
				b.find('.qap_shg').html(s); b.data('csrf', r.csrf);
				return r;
			});
		};
		get('/team/zp_quick.php?shift').then(function (r) {
			if (!r.ok) { b.html('<div class="qap_empty">' + esc(r.err || 'Қате') + '</div>'); return; }
			b.html(dayToday(r.today) + '<div class="qap_shg"></div><div class="qap_hint">Адамды бассаңыз — жұмыста (жасыл), қайта бассаңыз — жоқ. Күндік жалақылыға ставкасы өзі жазылады.</div>'
				+ '<div class="qap_btns"><button type="button" class="qap_btn qap_x2">Дайын</button></div>');
			load(r.today);
			b.on('qap_day', function () { load(dayVal()); });
			b.on('click', '.qap_x2', close);
			b.on('click', '.qap_sh', function () {
				var $s = $(this), on = !$s.hasClass('qap_on');
				if ($s.hasClass('qap_wait')) return;
				$s.addClass('qap_wait');
				$.post('/team/zp_get.php', { csrf: b.data('csrf'), a: 'shift', n: $s.attr('data-n'), p: $s.attr('data-p'), d: dayVal(), on: on ? 1 : 0 }, null, 'json')
					.done(function (x) { if (!x || !x.ok) { $s.removeClass('qap_wait'); return toast((x && x.err) || 'Қате'); } load(dayVal()); })
					.fail(function () { $s.removeClass('qap_wait'); toast('Байланыс қатесі'); });
			});
		});
	}

	// ---------- Накладной ----------
	function openWb() {
		var b = shell('fa-file-invoice', 'Жаңа накладной', true);
		get('/waybill/quick.php').then(function (r) {
			if (!r.ok) { b.html('<div class="qap_empty">' + esc(r.msg || 'Қате') + '</div>'); return; }
			var raw = r.raw, byName = {};
			raw.forEach(function (x) { byName[x.n.toLowerCase()] = x; });
			var dl = '<datalist id="qap_raw">' + raw.map(function (x) { return '<option value="' + esc(x.n) + '">'; }).join('') + '</datalist>';
			var units = ['кг', 'г', 'л', 'мл', 'шт', 'уп'];
			var h = '<label class="qap_ai"><input type="file" class="qap_aif" accept="image/*,application/pdf" multiple hidden><i class="fal fa-camera"></i><span><b>Фото не PDF жүктеңіз</b><em>ЖИ накладнойды өзі оқиды: жеткізуші, күні, тауарлар</em></span></label>'
				+ '<div class="qap_f"><div class="qap_l">Жеткізуші</div><div class="qap_chips qap_sup">'
				+ r.sup.map(function (s) { return '<div class="qap_chip" data-v="' + s.id + '">' + esc(s.n) + '</div>'; }).join('')
				+ '<div class="qap_chip" data-v="new"><span><i class="far fa-plus"></i> Жаңа</span></div></div>'
				+ '<input class="qap_in qap_supnew" placeholder="Жаңа жеткізушінің аты" hidden></div>'
				+ '<div class="qap_f"><div class="qap_l">Тауарлар</div><div class="qap_wb"><div class="qap_wbr qap_wbh"><span>Атауы</span><span>Саны</span><span>Өлшем</span><span>Бағасы</span><span style="text-align:right">Сома</span><span></span></div></div>'
				+ '<button type="button" class="qap_add"><i class="far fa-plus"></i> Тауар қосу</button>' + dl + '</div>'
				+ '<div class="qap_tot"><span>Барлығы</span><span class="qap_total">0 ₸</span></div>'
				+ dayField(r.today, 'Күні')
				+ '<div class="qap_f"><div class="qap_l">Төленді</div><input class="qap_in qap_paid" inputmode="numeric" placeholder="0"></div>'
				+ '<div class="qap_chips qap_payq"><div class="qap_chip" data-v="all">Толық төленді</div><div class="qap_chip" data-v="none">Қарызға</div></div>'
				+ '<div class="qap_row2"><div class="qap_f"><div class="qap_l">Құжат №</div><input class="qap_in qap_docno" placeholder="міндетті емес"></div>'
				+ '<div class="qap_f"><div class="qap_l">Түсініктеме</div><input class="qap_in qap_cmt" placeholder="міндетті емес"></div></div>'
				+ '<div class="qap_btns"><button type="button" class="qap_btn qap_btn2 qap_save" data-post="0">Жоба сақтау</button><button type="button" class="qap_btn qap_save" data-post="1"><i class="far fa-check"></i> Қабылдау (склад)</button></div>';
			b.html(h); act(b, '.qap_save[data-post="1"]', 'Сақталуда', 'Қабылданды');
			function row() {
				var u = units.map(function (x) { return '<option>' + x + '</option>'; }).join('');
				var $r = $('<div class="qap_wbr qap_wbi"><input class="qap_in qap_wbn" list="qap_raw" placeholder="Тауар атауы"><input class="qap_in qap_wbq" inputmode="decimal" placeholder="0"><select class="qap_in qap_wbu">' + u + '</select><input class="qap_in qap_wbp" inputmode="decimal" placeholder="0"><div class="qap_wbs">0 ₸</div><div class="qap_li_d qap_wbx" title="Жою"><i class="fal fa-times"></i></div></div>');
				b.find('.qap_wb').append($r); return $r;
			}
			function total() {
				var t = 0;
				b.find('.qap_wbi').each(function () { var s = num($(this).find('.qap_wbq').val()) * num($(this).find('.qap_wbp').val()); t += s; $(this).find('.qap_wbs').text(money(s)); });
				b.find('.qap_total').text(money(t)); return t;
			}
			row(); row(); row();
			// ЖИ: фото/PDF → waybill/ai.php (накладной бетіндегідей), нәтиже терезеге толтырылады, адам тексеріп сақтайды
			var byId = {}; raw.forEach(function (x) { byId[x.id] = x; });
			b.on('change', '.qap_aif', function () {
				var files = Array.prototype.slice.call(this.files || [], 0, 5); if (!files.length) return;
				var fd = new FormData(); files.forEach(function (f) { fd.append('f[]', f); });
				var lab = b.find('.qap_ai').addClass('qap_wait').find('b').text('ЖИ оқып жатыр...');
				this.value = '';
				if (window.aiWait && aiWait.files) aiWait.files(files);
				fetch('/waybill/ai.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })
					.catch(function () { return { ok: 0, msg: 'Байланыс қатесі' }; })
					.then(function (d) {
						b.find('.qap_ai').removeClass('qap_wait'); lab.text('Фото не PDF жүктеңіз');
						if (!d || !d.ok) return toast((d && d.msg) || 'ЖИ оқи алмады');
						// жеткізуші: тізімде болса сол, болмаса «Жаңа»
						if (d.supplier) {
							var c = b.find('.qap_sup .qap_chip').filter(function () { return $(this).text().trim().toLowerCase() === d.supplier.toLowerCase(); });
							b.find('.qap_sup .qap_chip').removeClass('qap_on');
							if (c.length) { c.addClass('qap_on'); b.find('.qap_supnew').prop('hidden', true); }
							else { b.find('.qap_sup [data-v="new"]').addClass('qap_on'); b.find('.qap_supnew').prop('hidden', false).val(d.supplier); }
						}
						if (d.date) setDay(b.find('.qap_dayf'), d.date);
						if (d.doc_no) b.find('.qap_docno').val(d.doc_no);
						if (d.note) b.find('.qap_cmt').val(d.note);
						b.find('.qap_wbi').remove();
						(d.items || []).forEach(function (i) {
							var x = byId[i.raw_id], $r = row(), u = x ? x.u : (i.unit || 'кг');
							$r.find('.qap_wbn').val(x ? x.n : i.name);
							if (units.indexOf(u) < 0) $r.find('.qap_wbu').append('<option>' + esc(u) + '</option>');
							$r.find('.qap_wbu').val(u); $r.find('.qap_wbq').val(i.qty || ''); $r.find('.qap_wbp').val(i.price || '');
							if (i.sure === false) $r.addClass('qap_unsure');
						});
						if (!b.find('.qap_wbi').length) row();
						total();
						var done = function () { toast('ЖИ оқыды: ' + (d.items || []).length + ' тауар. Тексеріп, сақтаңыз', 1); };
						if (window.aiWait && aiWait.after) aiWait.after(done); else done();
					});
			});
			if (!$('html').hasClass('bp-app')) b.find('.qap_wbn').first().focus(); // программада толық бет: пернетақта бірден шықпасын
			b.on('click', '.qap_add', function () { row().find('.qap_wbn').focus(); });
			b.on('click', '.qap_wbx', function () { $(this).closest('.qap_wbi').remove(); if (!b.find('.qap_wbi').length) row(); total(); });
			// шикізатты тізімнен таңдаса: өлшемі мен соңғы бағасы өзі қойылады
			b.on('change', '.qap_wbn', function () {
				var x = byName[this.value.trim().toLowerCase()], $r = $(this).closest('.qap_wbi');
				if (!x) return;
				if (units.indexOf(x.u) < 0) $r.find('.qap_wbu').append('<option>' + esc(x.u) + '</option>');
				$r.find('.qap_wbu').val(x.u);
				if (!num($r.find('.qap_wbp').val()) && x.p > 0) $r.find('.qap_wbp').val(x.p);
				$r.find('.qap_wbq').focus(); total();
			});
			b.on('input', '.qap_wbq, .qap_wbp', total);
			b.on('click', '.qap_sup .qap_chip', function () { var n = this.getAttribute('data-v') === 'new'; b.find('.qap_supnew').prop('hidden', !n); if (n) b.find('.qap_supnew').focus(); });
			b.on('click', '.qap_payq .qap_chip', function () { b.find('.qap_paid').val(this.getAttribute('data-v') === 'all' ? Math.round(total() * 100) / 100 : ''); });
			b.on('input', '.qap_paid', function () { b.find('.qap_payq .qap_chip').removeClass('qap_on'); });
			b.on('click', '.qap_save', function () {
				var btn = this, items = [];
				b.find('.qap_wbi').each(function () {
					var n = $(this).find('.qap_wbn').val().trim(), q = num($(this).find('.qap_wbq').val()), pr = num($(this).find('.qap_wbp').val());
					if (!n && !q && !pr) return;
					var x = byName[n.toLowerCase()];
					items.push({ name: n, raw_id: x ? x.id : 0, qty: q, unit: $(this).find('.qap_wbu').val(), price: pr });
				});
				if (!items.length) return toast('Кемінде бір тауар қосыңыз');
				var sup = chipVal('.qap_sup');
				if (sup === 'new' && !b.find('.qap_supnew').val().trim()) { b.find('.qap_supnew').focus(); return toast('Жаңа жеткізушінің атын жазыңыз'); }
				busy(btn);
				post('/waybill/get.php?save', { supplier_id: sup || 0, supplier_new: b.find('.qap_supnew').val(), doc_date: dayVal(), doc_no: b.find('.qap_docno').val(),
					comment: b.find('.qap_cmt').val(), paid: num(b.find('.qap_paid').val()), items: JSON.stringify(items), post: btn.getAttribute('data-post') }).then(function (x) {
					if (!x.ok) { fail(btn); return toast(x.msg || x.err || 'Қате'); }
					// «Қабылдау»: ✓ көрініп, экранға жасыл толқын жайылады, терезе содан кейін жабылады
					var $w = $p;
					done(btn, function () { mess(x.msg || 'Сақталды', 'ok', x.id && { act: 'Ашу', href: '/waybill/item.php?id=' + x.id }); if (!btn.lg) return close(); LG.wave(btn); setTimeout(function () { if ($p === $w) close(); }, 750); });
				});
			});
		});
	}

	$(document).on('click', '[data-qa-exp]', function (e) { e.preventDefault(); openExp(this.getAttribute('data-qa-exp')); });
	$(document).on('click', '.qa_i[data-qa]', function (e) {
		e.preventDefault(); $('.head_qa').removeClass('qa_on'); $('body').removeClass('bm_open'); $('.bm_pop, .acc_menu').removeClass('menu_act');
		({ exp: openExp, sh: openSh, zp: openZp, wb: openWb })[this.getAttribute('data-qa')]();
	});
})();
