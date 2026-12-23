// Berik admin: телефонға арналған төменгі шыны мәзір (iPhone-дағыдай, стилі berik_mobile.css .bm_nav).
// Жоғарғы мәзірдің (.mp_topi) сілтемелерін көшіріп алады, сондықтан menu.php өзгерсе де өзі жаңарады.
$(function () {

	if ($('html').hasClass('bp-app')) return; // Berik POS программасының ішінде: төменгі мәзір программаның өзінде
	var W = window.bw || {};
	function w(k, d) { return W[k] || d; }
	// атау тек <span>-нан алынады: қызыл санауыш (.mp_cnt) мәтінге жабысып «Закуп46» болмасын
	function lbl(x) { var sp = x.children('span').first(); return $.trim(sp.length ? sp.text() : x.clone().children('.mp_cnt').remove().end().text()); }
	function cnt(x) { var n = $.trim(x.find('.mp_cnt').first().text()); return n ? $('<b class="bm_cnt"></b>').text(n).attr('title', x.find('.mp_cnt').first().attr('title') || '') : null; }

	var MAX = 3; // төменде «Тағы»-дан басқа қанша батырма тұрады (қалғаны «Тағы» ішінде)
	var links = $('.mp_topc .mp_topi');
	if (!links.length || $('.bm_nav').length) return;

	var nav = $('<nav class="bm_nav"><div class="bm_nav_c"></div></nav>');
	var box = nav.find('.bm_nav_c');
	// Жылдам қосу (block/menu.php .head_qa) бар адамда шыны мәзірдің ортасына жасыл «+» қонып тұрады: 2 батырма · «+» · 2 батырма.
	// Басқаларда (раздача, кухня, бірнеше компания) бұрынғыдай бір шыны жолақ
	var split = $('.head_qa .qa_i').length > 0;
	var bg = '<div class="bm_bg"><div class="bm_lens"></div><div class="bm_glass"></div><div class="bm_rim"></div></div>';
	box.toggleClass('bm_split', split).append(bg + '<div class="bm_pw"><div class="bm_pill"></div></div><div class="bm_g"></div>' + (split ? '<div class="bm_g"></div>' : ''));
	var cells = box.children('.bm_g');

	// Компьютердегі мәзірдің ретімен: әр ашылмалы топ (.mp_dd: Аналитика, Тағамдар ...) телефонда бір батырма,
	// жеке сілтемелер (.mp_topi) өз орнында. Алғашқы MAX батырма төменде, қалғаны «Тағы» ішінде.
	var entries = [];
	var holder = $('.ub1_lx').parent();
	$('.mp_topc').children().each(function () {
		var el = $(this);
		if (el.hasClass('mp_dd')) {
			var sub = el.find('.mp_topi'), t = el.find('.mp_dd_t').first();
			if (!sub.length && !t.length) return;
			var ico = t.find('i').first().length ? t.find('i').first() : sub.first().find('i');
			entries.push({
				href: sub.first().attr('href') || el.find('.mp_dd_i').first().attr('href'),
				icon: ico.clone(),
				text: $.trim(t.find('span').first().text()) || lbl(sub.first()),
				act: el.hasClass('mp_dd_act') || sub.filter('.mp_topi_act').length > 0,
				items: el.find('.mp_dd_c').children() // компьютердегі ашылмалы тізім: телефонда да осы ашылады
			});
		} else if (el.hasClass('mp_topi') && !el.hasClass('mp_dd_m')) {
			entries.push({ href: el.attr('href'), icon: el.find('i').first().clone(), text: lbl(el), cnt: cnt(el), act: el.hasClass('mp_topi_act') });
		}
	});

	// топ батырма (Аналитика, Тағамдар): басқанда компьютердегі ашылмалы тізім төменнен шығады
	function bindPop(btn, e) {
		if (!e.items || !e.items.filter('.mp_dd_i').length) return;
		var pop = $('<div class="bm_pop"><div class="bm_pop_h"></div><div class="bm_pop_c"></div></div>');
		pop.find('.bm_pop_h').text(e.text);
		e.items.each(function () {
			var x = $(this);
			if (x.hasClass('mp_dd_sep')) { pop.find('.bm_pop_c').append('<div class="bm_pop_sep"></div>'); return; }
			if (!x.hasClass('mp_dd_i')) return;
			pop.find('.bm_pop_c').append(
				$('<a class="bm_pop_i"></a>').attr('href', x.attr('href')).toggleClass('bm_pop_act', x.hasClass('mp_dd_i_act'))
					.append(x.find('i').first().clone()).append($('<span></span>').text(lbl(x))).append(cnt(x))
			);
		});
		// Қалдықтар мен Накладной Тағамдар тобына көшірілді (аккаунт тізімінен алынады)
		if (pop.find('.bm_pop_i[href^="/products/"]').length) {
			var moved = $('.acc_list .menu_ci[href^="/remains/"], .acc_list .menu_ci[href^="/waybill/"]');
			var added = false;
			moved.each(function () {
				var a = $(this), h = a.attr('href');
				a.addClass('bm_moved');
				if (pop.find('.bm_pop_i[href^="' + h + '"]').length) return;
				if (!added) { pop.find('.bm_pop_c').append('<div class="bm_pop_sep"></div>'); added = true; }
				pop.find('.bm_pop_c').append(
					$('<a class="bm_pop_i"></a>').attr('href', h).toggleClass('bm_pop_act', location.pathname.indexOf(h) === 0)
						.append(a.find('i').first().clone()).append($('<span></span>').text($.trim(a.find('.menu_cih').text())))
				);
			});
		}
		$('body').append(pop);
		btn.on('click', function (ev) {
			ev.preventDefault(); ev.stopPropagation();
			var on = !pop.hasClass('bm_pop_on');
			$('.bm_pop').removeClass('bm_pop_on'); $('.bm_qa').removeClass('bm_qa_on');
			pop.toggleClass('bm_pop_on', on);
			sync();
		});
		return pop;
	}

	var anyAct = false;
	$.each(entries.slice(0, MAX), function (i, e) {
		// «+» ортада тұрғанда орын тар: ұзын атаудың қысқасы
		var it = $('<a class="bm_i"></a>').attr('href', e.href).append(e.icon).append($('<span></span>').text(split && e.text === 'Тапсырыстар' ? 'Тапсырыс' : e.text)).append(e.cnt || null);
		it.data('pop', bindPop(it, e));
		if (e.act) { it.addClass('bm_act'); anyAct = true; }
		cells.eq(split && i > 1 ? 1 : 0).append(it);
	});
	var restEntries = entries.slice(MAX);

	// «Тағы» (админкада «Аккаунт»): артық сілтемелер + аккаунт мәзірі бір парақта
	var moreTxt = { kz: 'Тағы', ru: 'Ещё', en: 'More', uz: 'Yana', ky: 'Дагы' }[window.ui_lang] || 'Тағы';
	var accTxt = { kz: 'Аккаунт', ru: 'Аккаунт', en: 'Account', uz: 'Akkaunt', ky: 'Аккаунт' }[window.ui_lang] || 'Аккаунт';
	var isAcc = split || $('select.on_sort_company').length > 0; // админкада әрдайым «Аккаунт», раздача мен кухняда «Тағы»
	var more = $('<a class="bm_i bm_more" href="javascript:;"><i class="fal ' + (isAcc ? 'fa-user' : 'fa-bars') + '"></i><span>' + (isAcc ? w('Account', accTxt) : w('More', moreTxt)) + '</span></a>');
	cells.last().append(more);
	// белсенді бет төменгі батырмалардың ішінде болмаса, «Тағы» белсенді болады
	if (!anyAct) more.addClass('bm_act');
	var btns = box.find('.bm_i'), home = btns.filter('.bm_act').first();

	// «Тағы» ішінде: жеке сілтемелер бір торда, ал әр топтың (Тағамдар ...) ішкі пункттері
	// өз атауының астында бірден плитка болып тұрады (бөлек парақ ашылмайды)
	var plain = [], groups = [];
	$.each(restEntries, function (i, e) {
		var sub = e.items ? e.items.filter('.mp_dd_i') : $();
		if (!sub.length) { plain.push(e); return; }
		groups.push({ title: e.text, icon: e.icon, tiles: sub.map(function () {
			var x = $(this);
			return { href: x.attr('href'), icon: x.find('i').first().clone(), text: lbl(x), cnt: cnt(x), act: x.hasClass('mp_dd_i_act') };
		}).get() });
	});
	function makeGrid(list, title, icon) {
		var grid = $('<div class="bm_grid"></div>');
		if (title) grid.append($('<div class="bm_grid_h"></div>').append(icon.clone()).append($('<span></span>').text(title)));
		$.each(list, function (i, e) {
			grid.append($('<a class="bm_tile"></a>').attr('href', e.href).toggleClass('bm_tile_act', !!e.act).append(e.icon).append($('<span></span>').text(e.text)).append(e.cnt || null));
		});
		return grid;
	}
	var after = $('.acc_menu .acc_hd');
	if (plain.length) { var g0 = makeGrid(plain); after.after(g0); after = g0; }
	$.each(groups, function (i, gr) { var g = makeGrid(gr.tiles, gr.title, gr.icon); after.after(g); after = g; });

	// компания таңдау (Nevada ...) «Тағы» парағының ішінде: батырмалар, басқанда бұрынғы select-ке 'change' жіберіледі
	var csel = $('select.on_sort_company').first();
	if (csel.length) {
		var cbox = $('<div class="bm_comp"><div class="bm_comp_h"><i class="fal fa-building"></i> ' + w('Company', 'Компания') + '</div><div class="bm_comp_c"></div></div>');
		csel.find('option').each(function (i) {
			cbox.find('.bm_comp_c').append(
				$('<div class="bm_comp_i"></div>').text($(this).text()).attr('data-i', i).toggleClass('bm_comp_act', this.selected)
			);
		});
		cbox.on('click', '.bm_comp_i', function (e) {
			e.stopPropagation();
			var i = +$(this).attr('data-i');
			if (i == csel.prop('selectedIndex')) return;
			cbox.find('.bm_comp_i').removeClass('bm_comp_act'); $(this).addClass('bm_comp_act');
			csel.prop('selectedIndex', i).trigger('change');
		});
		$('.acc_menu .acc_hd').after(cbox);
	}
	// футер телефонда тек «Аккаунт» бетінің ең соңында тұрады (user 2026-12-23)
	$('.acc_menu').append($('<div class="bm_ft"></div>').append($('.footer .footer_bl, .footer .footer_br').clone()));
	// Ортадағы жасыл «+»: шапкадағы «+ Қосу» тізімінің көшірмесі (Расход, Смена, Жалақы, Накладной), басуды qa_pop.js өзі ұстайды
	var plus = $(), qa = $();
	if (split) {
		plus = $('<button type="button" class="bm_plus" aria-expanded="false"><i class="bm_blob"></i><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 2v20M2 12h20"/></svg></button>').attr('aria-label', w('Add', 'Қосу'));
		cells.first().after(plus);
		// тыныш дөңгелек; арасында ғана бір рет жай толқып, қайта дөңгелек болады (user 2026-12-23)
		var blob = plus.children('.bm_blob').on('animationend', function () { blob.removeClass('bm_wave'); });
		setInterval(function () { if (phone() && !drag && !document.hidden && !$('body').hasClass('bm_open')) blob.addClass('bm_wave'); }, 9000);
		qa = $('<div class="bm_qa"></div>').append($('.head_qa .qa_i').clone());
		$('body').append(qa);
		plus.on('click', function (e) {
			e.preventDefault(); e.stopPropagation();
			var one = qa.find('.qa_i'); if (one.length === 1) { $('.bm_pop').removeClass('bm_pop_on'); sync(); one.trigger('click'); return; } // жалғыз болса бірден ашылады
			var on = !qa.hasClass('bm_qa_on');
			$('.bm_pop').removeClass('bm_pop_on');
			qa.toggleClass('bm_qa_on', on); sync();
		});
	}

	// беттің жоғарғы табтары (Тағамдар / Құрамы / Оператор) Аналитика мәзірінде бар болса, телефонда қайталамаймыз
	var ddFiles = $('.mp_dd_c .mp_dd_i').map(function () { return (this.pathname || '').split('/').pop(); }).get();
	$('.tg1_top').each(function () {
		var t = $(this).find('.tg1_topi');
		if (t.length && t.filter(function () { return $.inArray((this.pathname || '').split('/').pop(), ddFiles) < 0; }).length == 0) $(this).addClass('bm_dup');
	});

	$('body').append(nav).append('<div class="bm_back"></div><div class="bm_st"></div>');
	$('body').addClass('bm_has_nav');

	// Батырманың ені жазуының ұзындығына қарай: әр жартыдағы бос орын бәріне тең бөлінеді, сондықтан әр жазудың екі жағында бірдей аралық қалады.
	// geo: әр батырманың өз жартысындағы басы (l) мен ені (r) бөлшек түрінде, «+»-тің қай жағында (s), толық күйіндегі ортасы (c, px)
	var geo = [], geoW = 0, full = 0, PAD = 8;
	function layout() {
		var vw = $(window).width();
		if (vw > 768) return;
		if (document.body.classList.contains('bm_min')) { geoW = 0; return; } // кішірейген күйде өлшенбейді, үлкейгенде қайта есептеледі
		var P = parseFloat(getComputedStyle(box[0]).getPropertyValue('--bm-p')) || 0;
		full = Math.min(460, nav.width());
		var G = (split ? (full - P) / 2 : full) - 8, sp = btns.children('span'), f, tw;
		function measure() {
			return sp.map(function () { var q = document.createRange(); q.selectNodeContents(this); return q.getBoundingClientRect().width; }).get();
		}
		function room() { // ең тар жартыдағы жазудың бір жағындағы бос орын
			var m = 99;
			cells.each(function () { var k = 0, w = 0; $(this).children('.bm_i').each(function () { w += tw[btns.index(this)]; k++; }); if (k) m = Math.min(m, (G - w) / k / 2); });
			return m;
		}
		geoW = vw; box.addClass('bm_meas'); sp.css('font-size', '');
		f = parseFloat(sp.css('font-size')) || 11; tw = measure();
		while (f > 8.5 && room() < PAD) { sp.css('font-size', (f -= .25) + 'px'); tw = measure(); }
		box.removeClass('bm_meas');
		geo = [];
		cells.each(function (s) {
			var it = $(this).children('.bm_i'), sum = 0, l = 0;
			it.each(function () { sum += tw[btns.index(this)]; });
			it.each(function () {
				var r = (tw[btns.index(this)] + (G - sum) / it.length) / G;
				this.style.flexGrow = r.toFixed(4);
				geo.push({ l: l, r: r, s: s, c: 4 + (l + r / 2) * G + s * (G + 8 + P) });
				l += r;
			});
		});
		sync();
	}

	// «Аккаунт» телефонда бөлек бет сияқты: экранның басынан ашылады, бүкіл бет болып айналады, «артқа» қимылымен жабылады
	var backY = 0;
	function phone() { return $(window).width() <= 768; }
	function clear() { $('.bm_pop').removeClass('bm_pop_on'); qa.removeClass('bm_qa_on'); }
	function top(y) { window.scrollTo({ top: y, behavior: 'instant' }); lastY = y; }
	function acc(on) {
		var was = holder.hasClass('menu_act');
		clear();
		if (on && !was) backY = window.pageYOffset;
		holder.toggleClass('menu_act', on); sync();
		if (on) { top(0); tint(); } else if (was) { top(backY); }
	}
	function hist() { return !!(history.state && history.state.bmAcc); }
	function open(on) {
		if (on == holder.hasClass('menu_act')) { if (on) { clear(); sync(); window.scrollTo({ top: 0, behavior: 'smooth' }); } return; }
		if (on && !hist()) history.pushState({ bmAcc: 1 }, '', location.href);
		acc(on);
		if (!on && hist()) history.back();
	}
	window.addEventListener('popstate', function () {
		if (phone() && hist() != holder.hasClass('menu_act')) acc(hist());
	});
	// Safari жоғарғы жолағын беттің ең үстіндегі жіңішке жолақтың түсіне бояйды: фон суретінің жоғарғы түсін береміз
	function tint() {
		var st = $('.bm_st')[0], n = 0;
		(function go() {
			if (!holder.hasClass('menu_act') || !st) return;
			var b = $('.acc_menu .acc_hd > .av_bgc').last()[0], c = '';
			try {
				var k = document.createElement('canvas'), x = k.getContext('2d'); k.width = k.height = 1;
				if (b && (b.width || b.naturalWidth)) { x.drawImage(b, 0, 0, b.naturalWidth || b.width, Math.max(1, (b.naturalHeight || b.height) * .02), 0, 0, 1, 1); var d = x.getImageData(0, 0, 1, 1).data; if (d[3] > 200) c = 'rgb(' + d[0] + ',' + d[1] + ',' + d[2] + ')'; }
			} catch (e) {}
			st.style.setProperty('--bm-st', c || 'var(--bp-card)');
			if (++n < 6) setTimeout(go, n * 250);
		})();
	}

	// белсенді батырма (артындағы дөңгелек соған сырғиды)
	function mark(b) {
		if (!b.hasClass('bm_act') || btns.filter('.bm_act').length > 1) { btns.removeClass('bm_act'); b.addClass('bm_act'); }
		pillAt(btns.index(b));
	}
	// i — нешінші батырма (сырғытқанда бөлшек). Тек дөңгелектің өз стилі өзгереді, шыны қабаттар қайта есептелмейді
	var pw = box.children('.bm_pw')[0];
	function pillAt(i) {
		if (!geo.length) return;
		var k = Math.min(Math.max(Math.floor(i), 0), Math.max(geo.length - 2, 0)), f = i - k, a = geo[k], b = geo[k + 1] || a;
		pw.style.setProperty('--l', (a.l + (b.l - a.l) * f).toFixed(4));
		pw.style.setProperty('--r', (a.r + (b.r - a.r) * f).toFixed(4));
		pw.style.setProperty('--s', (a.s + (b.s - a.s) * f).toFixed(4));
	}
	function sync() {
		var ph = phone(), isA = ph && holder.hasClass('menu_act'), pop = btns.filter(function () { var p = $(this).data('pop'); return p && p.hasClass('bm_pop_on'); });
		var add = qa.hasClass('bm_qa_on'), on = ph && (add || pop.length > 0);
		$('body').toggleClass('bm_open', on).toggleClass('bm_acc', isA);
		if (on) small(false);
		plus.attr('aria-expanded', add && on ? 'true' : 'false');
		mark(pop.length && on ? pop.first() : (isA ? more : home));
	}

	// төмен айналдырғанда мәзір кішірейеді, жоғары айналдырса не бет басына келсе қайта үлкейеді
	var lastY = 0, run = 0;
	var rs = 0;
	function small(on) {
		run = 0;
		if (document.body.classList.contains('bm_min') == on) return;
		box.addClass('bm_rs'); clearTimeout(rs); // өлшемі өзгеріп жатқанда дөңгелек мәзірмен бірге жүреді, артта қалмайды
		rs = setTimeout(function () { box.removeClass('bm_rs'); if (!on && !geoW) layout(); }, 420);
		$('body').toggleClass('bm_min', on);
	}
	function scrollPos() { return Math.min(Math.max(window.pageYOffset, 0), Math.max(document.documentElement.scrollHeight - window.innerHeight, 0)); } // iOS серпілуі есептелмейді
	lastY = scrollPos();
	window.addEventListener('scroll', function () {
		var y = scrollPos(), d = y - lastY;
		lastY = y;
		$('.bm_st').toggleClass('bm_st_on', y > 180);
		if (!d || document.body.classList.contains('bm_open')) return;
		if (y < 24) return small(false);
		run = (run > 0) == (d > 0) ? run + d : d;
		if (run > 12) small(true); else if (run < -12) small(false);
	}, { passive: true });

	// iOS сияқты: мәзірді ұстап сырғытса, дөңгелек саусақпен бірге жүреді, жіберген жердегі батырма ашылады
	var bar = box[0], drag = null, eatTill = 0;
	// «Тық» сезімі (user 2026-12-23). Android: navigator.vibrate. iPhone-да ол жоқ, діріл тек жүйенің өз ауыстырғышынан (<input switch>) шығады:
	//  - басқанда: батырманың үстінде көрінбейтін <label> тұр, нақты саусақ басуы сол ауыстырғышты қосады (iOS 26.5-тен бері тек осылай);
	//  - сырғытқанда: ауыстырғышты кодпен басып көреміз (iOS 17.4–26.4), қосымша өте жұмсақ «тық» дыбысы. Дыбыссыз режимде үнсіз.
	var ios = !navigator.vibrate && navigator.maxTouchPoints > 0, sw = null, au = null;
	function tick(slide) {
		if (!ios) { try { navigator.vibrate && navigator.vibrate(8); } catch (e) {} return; }
		if (!slide) return; // басқандағы діріл label арқылы өзі шығады
		if (sw) sw.click();
		if (!au || au.state !== 'running') return;
		var t = au.currentTime, o = au.createOscillator(), g = au.createGain();
		o.type = 'sine'; o.frequency.setValueAtTime(1500, t); o.frequency.exponentialRampToValueAtTime(420, t + .014);
		g.gain.setValueAtTime(.0001, t); g.gain.exponentialRampToValueAtTime(.07, t + .002); g.gain.exponentialRampToValueAtTime(.0001, t + .022);
		o.connect(g); g.connect(au.destination); o.start(t); o.stop(t + .03);
	}
	if (ios) {
		$('body').append('<input type="checkbox" switch id="bm_sw" class="bm_sw" tabindex="-1" aria-hidden="true"><label for="bm_sw" class="bm_sw" aria-hidden="true"></label>');
		sw = $('label.bm_sw')[0];
		$('.bm_sw').each(function () { this.addEventListener('click', function (e) { e.stopPropagation(); }); }); // беттің «сыртын басты» өңдеушілері мұны көрмесін
		btns.add(plus).each(function () {
			var b = this, l = $('<label for="bm_sw" class="bm_tap" aria-hidden="true"></label>').appendTo(b)[0];
			// label-дің өз әрекеті (діріл) тоқтатылмайды, ал батырмаға басудың көшірмесі беріледі
			l.addEventListener('click', function (e) { e.stopPropagation(); if (!e.defaultPrevented) b.click(); });
		});
		// Safari дыбысты тек саусақ басқаннан кейін ашады
		var wakeAu = function () {
			try {
				if (!au) { var A = window.AudioContext || window.webkitAudioContext; if (!A) return; if (navigator.audioSession) navigator.audioSession.type = 'ambient'; au = new A(); }
				if (au.state !== 'running') au.resume();
			} catch (e) {}
		};
		bar.addEventListener('touchend', wakeAu, { passive: true });
	} else btns.add(plus).on('click', function (e) { if (e.originalEvent && e.originalEvent.isTrusted) tick(); });

	// Саусақ орны бөлек, сурет салу бөлек: әр кадрда бір рет қана дөңгелек жылжиды, ал бет фоны сол кезде тұра тұрады (iPhone-да қатпауы үшін)
	btns.attr('draggable', 'false');
	function dragTo(x) {
		var n = geo.length, k = 0;
		if (n < 2) return;
		x -= drag.left;
		while (k < n - 2 && x > geo[k + 1].c) k++;
		drag.to = Math.min(Math.max(k + (x - geo[k].c) / (geo[k + 1].c - geo[k].c), -.06), n - .94);
		k = Math.min(Math.max(Math.round(drag.to), 0), n - 1);
		if (drag.k !== undefined && drag.k !== k) tick(true);
		drag.k = k;
	}
	function dragFrame() {
		if (!drag || !drag.on) return;
		requestAnimationFrame(dragFrame);
		var d = drag.to - drag.at;
		if (Math.abs(d) < .0005) return;
		drag.at += Math.abs(d) < .002 ? d : d * .5;
		pillAt(drag.at);
		var b = btns.eq(Math.min(Math.max(Math.round(drag.at), 0), geo.length - 1));
		if (!b.hasClass('bm_act')) { btns.removeClass('bm_act'); b.addClass('bm_act'); }
	}
	function dragOn() {
		clearTimeout(drag.t);
		if (geo.length < 2) return;
		var r = nav[0].getBoundingClientRect();
		drag.on = true; drag.left = r.left + (r.width - full) / 2; drag.at = drag.to = drag.k = Math.max(btns.index(drag.from), 0);
		try { bar.setPointerCapture(drag.id); } catch (er) {}
		qa.removeClass('bm_qa_on'); small(false); box.addClass('bm_drag'); $('body').addClass('bm_still');
		dragTo(drag.x); requestAnimationFrame(dragFrame);
	}
	function dragOff() { if (drag) clearTimeout(drag.t); drag = null; box.removeClass('bm_drag'); $('body').removeClass('bm_still'); }
	bar.addEventListener('pointerdown', function (e) {
		if (!e.isPrimary || e.button) return;
		if (drag) dragOff(); // алдыңғы саусақтың соңы келмей қалса, мәзір қатып қалмасын
		if ($(e.target).closest('.bm_plus').length) return;
		drag = { id: e.pointerId, x0: e.clientX, x: e.clientX, on: false, from: btns.filter('.bm_act').first() };
		drag.t = setTimeout(function () { if (drag && !drag.on) dragOn(); }, 220);
	});
	bar.addEventListener('pointermove', function (e) {
		if (!drag || e.pointerId !== drag.id) return;
		drag.x = e.clientX;
		if (drag.on) dragTo(drag.x); else if (Math.abs(drag.x - drag.x0) > 8) dragOn();
	});
	bar.addEventListener('touchmove', function (e) { if (e.cancelable) e.preventDefault(); }, { passive: false }); // Safari бетті айналдырып, сырғытуды үзбесін
	bar.addEventListener('dragstart', function (e) { e.preventDefault(); });
	function dragEnd(e) {
		if (!drag || e.pointerId !== drag.id) return;
		var d = drag, to;
		if (!d.on) return dragOff(); // жай басу: кәдімгі click
		to = btns.eq(Math.min(Math.max(Math.round(d.to), 0), geo.length - 1)); dragOff();
		eatTill = Date.now() + 400; // саусақты жібергеннен кейінгі браузердің өз click-і екінші рет ашпасын
		if (e.type === 'pointercancel' || to.is(d.from)) return sync();
		mark(to); to[0].click();
	}
	window.addEventListener('pointerup', dragEnd);
	window.addEventListener('pointercancel', dragEnd);
	bar.addEventListener('contextmenu', function (e) { e.preventDefault(); });
	nav[0].addEventListener('click', function (e) { if (e.isTrusted && Date.now() < eatTill) { e.preventDefault(); e.stopImmediatePropagation(); } }, true);

	// жай сілтеме: бет ашылғанша дөңгелек бірден жаңа батырмаға барады; «артқа» қайтқанда орнына келеді
	btns.not(more).on('click', function (e) {
		// «Аккаунт» ашық тұрғанда артындағы беттің өз батырмасы: қайта жүктемей сол бетке қайтады
		if (holder.hasClass('menu_act') && phone() && $(this).is(home) && !$(this).data('pop') && this.pathname === location.pathname) { e.preventDefault(); return open(false); }
		if (!e.isDefaultPrevented() && !e.ctrlKey && !e.metaKey && !e.shiftKey) mark($(this)); });
	window.addEventListener('pageshow', function (e) { if (e.persisted) sync(); });

	more.on('click', function (e) { e.preventDefault(); e.stopPropagation(); open(phone() || !holder.hasClass('menu_act')); });
	$('.bm_back').on('click', function () { clear(); sync(); });
	$(document).on('click', function (ev) { qa.removeClass('bm_qa_on'); if (!$(ev.target).closest('.bm_pop').length) $('.bm_pop').removeClass('bm_pop_on'); });
	$(document).on('click', function () { setTimeout(sync, 0); });
	$(document).on('keydown', function (e) { if (e.key == 'Escape' && !$('.acp_on').length) { if ($('body').hasClass('bm_open')) { clear(); sync(); } else if (phone()) open(false); } });
	$(window).on('resize', function () { if ($(window).width() !== geoW) layout(); sync(); }); // Safari жолағы жасырылғандағы resize-да ені өзгермейді

	// main.js аккаунт мәзірінің кез келген жерін басқанда оны жауып-ашады: бұл тек компьютерге керек
	$('.ub1_lx').off('click').on('click', function () { if (!phone()) holder.toggleClass('menu_act'); });

	box.addClass('bm_rs'); // бет ашылғанда дөңгелек бірден өз орнында тұрады
	layout();
	if (document.fonts && document.fonts.ready) document.fonts.ready.then(layout);
	// тіл ауысса не бет жаңарса, «Аккаунт» ашық күйінде қалады
	$('.acc_lang_i').on('click', function () { if (phone()) try { sessionStorage.setItem('bm_acc', '1'); } catch (e) {} });
	var again = hist();
	try { again = again || sessionStorage.getItem('bm_acc') === '1'; sessionStorage.removeItem('bm_acc'); } catch (e) {}
	if (again && phone()) open(true);
	setTimeout(function () { box.removeClass('bm_rs'); }, 60);
});

// Телефонда көлденең айналатын қойындылар: белсенді қойынды көрінетін жерге келеді (2026-11-03)
$(function () {
	if ($(window).width() > 768) return;
	var act = '.wb_tab_act, .k_br_act, .cs_tab_act, .pr_seg_on, .cl_tab_act, .tg1_topi_act, .st_seg_act, .rnp_seg_act';
	$('.wb_tabs, .k_br, .cs_tabs, .pr_seg, .cl_tabs, .tg1_topc, .zp_tabs').each(function () {
		var box = this, a = $(box).children(act).first()[0];
		if (!a || box.scrollWidth <= box.clientWidth) return;
		// тізім өз орнынан есептеледі: қойынды сол жақтан жартылай қиылып қалмасын
		var x = a.getBoundingClientRect().left - box.getBoundingClientRect().left + box.scrollLeft;
		if (x + a.offsetWidth > box.clientWidth - 8) box.scrollLeft = x - 28;
	});
});

// Сыйлық деңгейлері (clients/gift.php): телефонда кесте басы жоқ, сондықтан әр өрістің аты үстіне жазылады (2026-12-23)
$(function () {
	if ($(window).width() > 768) return;
	var names = $('.lc_tier_h').first().children().map(function () { return $(this).text(); }).get();
	var lo = [1, 2, 5, 7, 8, 11], fo = [3, 4, 6, 9, 10, 13];
	$('.lc_tier').not('.lc_tier_h').each(function () {
		var kids = $(this).children().not('input[type=hidden]').slice(0, 6).get();
		if (names.length < 6 || kids.length < 6) return;
		kids.forEach(function (el, i) {
			el.style.setProperty('--o', fo[i]);
			$('<small class="lc_l"></small>').text(names[i]).css('--o', lo[i]).insertBefore(el);
		});
		$(this).children('.lc_del').each(function () { this.style.setProperty('--o', 14); });
	});
});
