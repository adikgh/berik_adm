// Berik admin: телефонға арналған төменгі шыны мәзір (iPhone-дағыдай, стилі berik_mobile.css .bm_nav).
// Жоғарғы мәзірдің (.mp_topi) сілтемелерін көшіріп алады, сондықтан menu.php өзгерсе де өзі жаңарады.
$(function () {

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
	// Жылдам қосу (block/menu.php .head_qa) бар адамда мәзір үшке бөлінеді: шыны (2 батырма) · жасыл «+» · шыны (2 батырма).
	// Басқаларда (раздача, кухня, бірнеше компания) бұрынғыдай бір шыны жолақ
	var split = $('.head_qa .qa_i').length > 0;
	var bg = '<div class="bm_bg"><div class="bm_lens"></div><div class="bm_glass"></div><div class="bm_rim"></div></div>';
	box.toggleClass('bm_split', split).append(bg + (split ? bg : '') + '<div class="bm_pill"></div><div class="bm_g"></div>' + (split ? '<div class="bm_g"></div>' : ''));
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
			$('.bm_pop').removeClass('bm_pop_on'); $('.bm_qa').removeClass('bm_qa_on'); holder.removeClass('menu_act');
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
	// Сұйық тамшы: жиегі бірнеше толқынның қосындысы, баяу айналады. Сыртқы мөлдір қабат шетінен тасып тұрғандай, ішінде жарық ағады
	function liquid(cv) {
		var S = 300, c = cv.getContext && cv.getContext('2d'), last = 0;
		if (!c) return;
		cv.width = cv.height = S;
		var P = S / 1.5; // батырма диаметрі: canvas одан 1.5 есе кең, толқын қиылмайды
		function blob(R, k, t) {
			c.beginPath();
			for (var i = 0; i <= 90; i++) {
				var a = i / 90 * Math.PI * 2;
				var q = R + P * k * (.019 * Math.sin(3 * a + t * 1.1) + .016 * Math.sin(2 * a - t * .8 + 2) + .007 * Math.sin(4 * a - t * 1.5 + 1));
				c[i ? 'lineTo' : 'moveTo'](q * Math.cos(a), q * Math.sin(a));
			}
			c.closePath();
		}
		function glow(a, d, R, rgb, o) {
			var x = Math.cos(a) * d, y = Math.sin(a) * d, g = c.createRadialGradient(x, y, 0, x, y, R);
			g.addColorStop(0, 'rgba(' + rgb + ',' + o + ')'); g.addColorStop(1, 'rgba(' + rgb + ',0)');
			c.fillStyle = g; c.fillRect(-S, -S, S * 2, S * 2);
		}
		function draw(t) {
			c.setTransform(1, 0, 0, 1, 0, 0); c.clearRect(0, 0, S, S); c.translate(S / 2, S / 2);
			blob(P * .508, 1.5, t * .8 + 2); c.fillStyle = 'rgba(38,205,135,.28)'; c.fill();
			blob(P * .49, 1.25, -t * .7 + 4); c.fillStyle = 'rgba(24,190,120,.42)'; c.fill();
			c.save(); blob(P * .47, .85, t); c.clip();
			var g = c.createLinearGradient(-P * .3, -P * .5, P * .3, P * .5);
			g.addColorStop(0, '#1fbb7a'); g.addColorStop(1, '#0a8d57'); c.fillStyle = g; c.fillRect(-S, -S, S * 2, S * 2);
			glow(t * .45, P * .34, P * .36, '150,250,200', .6);
			glow(t * .45 + 2.6, P * .36, P * .34, '60,225,150', .6);
			glow(-t * .3 + 4.4, P * .38, P * .34, '0,96,62', .45);
			blob(P * .47, .85, t); c.lineWidth = P * .03; c.strokeStyle = 'rgba(255,255,255,.6)'; c.stroke(); // шыны жиек
			c.restore();
		}
		draw(1.2);
		if (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches) return;
		(function frame(ms) {
			requestAnimationFrame(frame); // жасырын қойындыда браузер өзі тоқтатады
			if (!ms || ms - last < 30 || !cv.offsetParent) return; // ~30 кадр жетеді; компьютерде мәзір жоқ
			last = ms; draw(1.2 + ms / 1000);
		})(0);
	}

	// Ортадағы жасыл «+»: шапкадағы «+ Қосу» тізімінің көшірмесі (Расход, Смена, Жалақы, Накладной), басуды qa_pop.js өзі ұстайды
	var plus = $(), qa = $();
	if (split) {
		plus = $('<button type="button" class="bm_plus" aria-expanded="false"><canvas></canvas><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M12 2v20M2 12h20"/></svg></button>').attr('aria-label', w('Add', 'Қосу'));
		cells.first().after(plus);
		liquid(plus.find('canvas')[0]);
		qa = $('<div class="bm_qa"></div>').append($('.head_qa .qa_i').clone());
		$('body').append(qa);
		plus.on('click', function (e) {
			e.preventDefault(); e.stopPropagation();
			var on = !qa.hasClass('bm_qa_on');
			$('.bm_pop').removeClass('bm_pop_on'); holder.removeClass('menu_act');
			qa.toggleClass('bm_qa_on', on); sync();
		});
	}

	// беттің жоғарғы табтары (Тағамдар / Құрамы / Оператор) Аналитика мәзірінде бар болса, телефонда қайталамаймыз
	var ddFiles = $('.mp_dd_c .mp_dd_i').map(function () { return (this.pathname || '').split('/').pop(); }).get();
	$('.tg1_top').each(function () {
		var t = $(this).find('.tg1_topi');
		if (t.length && t.filter(function () { return $.inArray((this.pathname || '').split('/').pop(), ddFiles) < 0; }).length == 0) $(this).addClass('bm_dup');
	});

	mark(home);
	$('body').append(nav).append('<div class="bm_back"></div>');
	$('body').addClass('bm_has_nav');

	// атау ешқашан қиылмайды: сыймаса, бәрінің қарпі бірдей сәл кішірейеді
	function fit() {
		if ($(window).width() > 768 || document.body.classList.contains('bm_min')) return;
		var sp = btns.children('span'), f = 11;
		sp.css('font-size', '');
		f = parseFloat(sp.css('font-size')) || f;
		while (f > 8.5 && sp.filter(function () { return this.scrollWidth > this.clientWidth; }).length) sp.css('font-size', (f -= .5) + 'px');
	}
	fit();
	if (document.fonts && document.fonts.ready) document.fonts.ready.then(fit);
	$(window).on('resize', fit);


	// парақты ашу / жабу (аккаунт мәзірінің өз класы: .aheader_r.menu_act)
	function open(on) {
		$('.bm_pop').removeClass('bm_pop_on'); qa.removeClass('bm_qa_on'); holder.toggleClass('menu_act', on);
		if (on) $('.ub1_lx .acc_menu').scrollTop(0); // парақ әрдайым басынан ашылады
		sync();
	}
	// белсенді батырма (артындағы дөңгелек соған сырғиды)
	function mark(b) {
		btns.removeClass('bm_act'); b.addClass('bm_act');
		box[0].style.setProperty('--bm-n', btns.length); pillAt(btns.index(b));
	}
	// i — нешінші батырма (сырғытқанда бөлшек), s — «+»-тен қаншалық өтті (0..1)
	function pillAt(i) {
		box[0].style.setProperty('--bm-i', i.toFixed(3));
		box[0].style.setProperty('--bm-s', (split ? Math.min(Math.max(i - 1, 0), 1) : 0).toFixed(3));
	}
	function sync() {
		var acc = holder.hasClass('menu_act'), pop = btns.filter(function () { var p = $(this).data('pop'); return p && p.hasClass('bm_pop_on'); });
		var add = qa.hasClass('bm_qa_on'), on = (acc || add || pop.length > 0) && $(window).width() <= 768;
		$('body').toggleClass('bm_open', on);
		if (on) small(false);
		plus.attr('aria-expanded', add && on ? 'true' : 'false');
		mark(pop.length && on ? pop.first() : (acc && on ? more : home));
	}

	// төмен айналдырғанда мәзір кішірейеді, жоғары айналдырса не бет басына келсе қайта үлкейеді
	var lastY = 0, run = 0;
	function small(on) { run = 0; $('body').toggleClass('bm_min', on); }
	function scrollPos() { return Math.min(Math.max(window.pageYOffset, 0), Math.max(document.documentElement.scrollHeight - window.innerHeight, 0)); } // iOS серпілуі есептелмейді
	lastY = scrollPos();
	window.addEventListener('scroll', function () {
		var y = scrollPos(), d = y - lastY;
		lastY = y;
		if (!d || document.body.classList.contains('bm_open')) return;
		if (y < 24) return small(false);
		run = (run > 0) == (d > 0) ? run + d : d;
		if (run > 12) small(true); else if (run < -12) small(false);
	}, { passive: true });

	// iOS сияқты: мәзірді ұстап сырғытса, дөңгелек саусақпен бірге жүреді, жіберген жердегі батырма ашылады
	var bar = box[0], drag = null, eatTill = 0;
	btns.attr('draggable', 'false');
	function dragTo(x) {
		var n = btns.length, c = btns.map(function () { var r = this.getBoundingClientRect(); return r.left + r.width / 2; }).get(), k = 0, pos;
		while (k < n - 2 && x > c[k + 1]) k++;
		pos = n > 1 ? k + (x - c[k]) / (c[k + 1] - c[k]) : 0;
		pillAt(Math.min(Math.max(pos, -.06), n - .94));
		var b = btns.eq(Math.min(Math.max(Math.round(pos), 0), n - 1));
		if (!b.hasClass('bm_act')) { btns.removeClass('bm_act'); b.addClass('bm_act'); if (navigator.vibrate) try { navigator.vibrate(5); } catch (e) {} }
	}
	function dragOn() { drag.on = true; try { bar.setPointerCapture(drag.id); } catch (er) {} $('.bm_qa_on').removeClass('bm_qa_on'); clearTimeout(drag.t); small(false); box.addClass('bm_drag'); dragTo(drag.x); }
	bar.addEventListener('pointerdown', function (e) {
		if (drag || !e.isPrimary || e.button || $(e.target).closest('.bm_plus').length) return;
		drag = { id: e.pointerId, x0: e.clientX, x: e.clientX, on: false, from: btns.filter('.bm_act').first() };
		drag.t = setTimeout(function () { if (drag && !drag.on) dragOn(); }, 220);
	});
	bar.addEventListener('pointermove', function (e) {
		if (!drag || e.pointerId !== drag.id) return;
		drag.x = e.clientX;
		if (drag.on) dragTo(drag.x); else if (Math.abs(drag.x - drag.x0) > 8) dragOn();
	});
	function dragEnd(e) {
		if (!drag || e.pointerId !== drag.id) return;
		var d = drag, to; drag = null; clearTimeout(d.t);
		if (!d.on) return; // жай басу: кәдімгі click
		to = btns.filter('.bm_act').first(); box.removeClass('bm_drag');
		eatTill = Date.now() + 400; // саусақты жібергеннен кейінгі браузердің өз click-і екінші рет ашпасын
		if (e.type === 'pointercancel' || to.is(d.from)) return sync();
		if (to.is(home) && !to.data('pop')) return open(false);
		mark(to); to[0].click();
	}
	bar.addEventListener('pointerup', dragEnd);
	bar.addEventListener('pointercancel', dragEnd);
	bar.addEventListener('contextmenu', function (e) { e.preventDefault(); });
	nav[0].addEventListener('click', function (e) { if (e.isTrusted && Date.now() < eatTill) { e.preventDefault(); e.stopImmediatePropagation(); } }, true);

	// жай сілтеме: бет ашылғанша дөңгелек бірден жаңа батырмаға барады; «артқа» қайтқанда орнына келеді
	btns.not(more).on('click', function (e) { if (!e.isDefaultPrevented() && !e.ctrlKey && !e.metaKey && !e.shiftKey) mark($(this)); });
	window.addEventListener('pageshow', function (e) { if (e.persisted) sync(); });

	more.on('click', function (e) { e.preventDefault(); e.stopPropagation(); open(!holder.hasClass('menu_act')); });
	$('.bm_back').on('click', function () { open(false); });
	$(document).on('click', function (ev) { qa.removeClass('bm_qa_on'); if (!$(ev.target).closest('.bm_pop').length) $('.bm_pop').removeClass('bm_pop_on'); });
	$(document).on('click', function () { setTimeout(sync, 0); });
	$(document).on('keydown', function (e) { if (e.key == 'Escape') open(false); });
	$(window).on('resize', sync);
});

// Телефонда көлденең айналатын қойындылар: белсенді қойынды көрінетін жерге келеді (2026-11-03)
$(function () {
	if ($(window).width() > 768) return;
	var act = '.wb_tab_act, .k_br_act, .cs_tab_act, .pr_seg_on, .cl_tab_act, .tg1_topi_act, .st_seg_act, .rnp_seg_act';
	$('.wb_tabs, .k_br, .cs_tabs, .pr_seg, .cl_tabs, .tg1_topc').each(function () {
		var box = this, a = $(box).children(act).first()[0];
		if (!a || box.scrollWidth <= box.clientWidth) return;
		box.scrollLeft = Math.max(0, a.offsetLeft - box.offsetLeft - 12);
	});
});
