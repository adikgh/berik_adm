// Жұмысшылар — бір тізім (2026-12-20): сүзгі, іздеу, қосу/өзгерту поп-апы (жалақы + жүйеге кіру), архив
$(document).ready(function() {

	function tmChip(box, val) {
		$(box).find('.tm_chip').removeClass('tm_chip_act');
		$(box).find('.tm_chip[data-val="' + val + '"]').addClass('tm_chip_act');
	}
	var W = {}, tmLast = '', sysLock = false, sysPos = 0; // sysPos — жүйедегі рөлі (company_staff.positions_id), Лауазымынан қойылады
	var sysMap = function () { return JSON.parse($('.tm_sysl').attr('data-sys') || '{}') };

	// лауазымға қарай: ставка/ЗП тек жалақы жазылатындарға; PIN — Менеджер (4) мен Кассир (5)
	function tmView() {
		var k = $('.tm_in_k .tm_chip_act'), pay = k.attr('data-pay') == '1';
		// қай жүйеге, қандай рөлмен кіретіні сілтемесімен
		var sm = sysMap(), want = Number(k.attr('data-db')) || 0, st = sm[sysPos || want];
		$('.tm_sysl').toggle(!!(st && st.url));
		if (st && st.url) { $('.tm_sysl_a').attr('href', st.url).text(st.n + ' · ' + st.host); $('.tm_sysl_r').text(st.r ? ' (рөлі: ' + st.r + ')' : ''); }
		// бұрыннан бар рөлі лауазымынан өзгеше болса — өзі ауыспайды, осы жерден бір басумен сәйкестенеді
		var dif = !!(want && sysPos && want != sysPos && W.acc == 1 && sm[want]);
		$('.tm_sysd').prop('hidden', !dif);
		if (dif) {
			$('.tm_sysd span').text(W.fix == 1 ? 'Рөлі басқа компаниядағыдай қалады, сондықтан лауазымынан өзгеше.' : 'Жүйедегі рөлі лауазымынан өзгеше.');
			$('.tm_sysd_a').toggle(W.fix != 1).text('«' + sm[want].r + '» ету');
		}
		$('.tm_pay_sec').toggle(pay); $('.tm_fact_note').toggle(!pay);
		var acc = $('.tm_in_acc').prop('checked');
		$('.tm_acc_box').toggle(!!acc);
		$('.tm_acc_off').toggle(!acc && !!W.acc);
		var op = [4, 5].indexOf(sysPos) != -1;
		$('.tm_code_box').toggle(op);
		$('.tm_chef_box').toggle((sysPos || want) == 9); // Шеф-повар белгісі тек Поварда
	}
	// бекітулі аты-жөні (басқа компанияда да жұмыс істейді не Директор)
	function tmRo(on) {
		$('.tm_in_name, .tm_in_surname').prop('readonly', on).closest('.form_im').toggleClass('tm_ro', on);
		$('.tm_in_phone').prop('readonly', on && W.sid).closest('.form_im').toggleClass('tm_ro', !!(on && W.sid));
		$('.tm_pass_box').toggle(!on);
	}
	function tmOpen(d) {
		W = d || {};
		$('.tm_title').text(W.tid || W.sid ? (W.new ? 'Жалақы мен рөлін толтыру' : 'Жұмысшыны өзгерту') : 'Жұмысшы қосу');
		$('.tm_in_name').val(W.name || ''); $('.tm_in_surname').val(W.surname || '');
		tmChip('.tm_in_k', W.k || 'cook');
		tmChip('.tm_in_fmt', W.fmt || 'd');
		$('.tm_in_amount').val(W.amount || '');
		$('.tm_in_zp').prop('checked', W.tid || W.sid ? W.zp == 1 : true);
		$('.tm_in_acc').prop('checked', W.acc == 1);
		var ph = $('.tm_in_phone');
		ph.val(W.phone ? (ph.masked ? ph.masked(W.phone) : W.phone) : '');
		sysPos = Number(W.dbpos || $('.tm_in_k .tm_chip_act').attr('data-db')) || 0;
		tmChip('.tm_in_branch', W.branch || 0);
		$('.tm_in_code, .tm_in_pass').val('');
		$('.tm_in_chef').prop('checked', W.chef == 1);
		$('.tm_hint').text('').removeClass('tm_hint_warn');
		tmLast = ''; sysLock = W.fix == 1;
		tmRo(W.lock == 1);
		$('.tm_arh_btn').toggle(!!(W.tid || W.sid));
		tmView();
		$('.tm_block').addClass('pop_bl_act'); $('#html').addClass('ovr_h');
		if (!W.tid && !W.sid) setTimeout(function(){ $('.tm_in_name').focus() }, 200);
	}
	function tmClose() { $('.tm_block').removeClass('pop_bl_act'); $('#html').removeClass('ovr_h'); }

	$('html').on('click', '.tm_add_pop', function(){ tmOpen() });
	$('html').on('click', '.tm_back', tmClose);
	$('html').on('click', '.tm_row', function(e){ if ($(e.target).closest('a').length) return; var d = $(this).attr('data-w'); if (d && $('.tm_block').length) tmOpen(JSON.parse(d)) });
	$('html').on('click', '.tm_in_k .tm_chip', function(){
		tmChip('.tm_in_k', $(this).attr('data-val'));
		if (!sysLock) sysPos = Number($(this).attr('data-db')) || 0; // жүйедегі рөлі лауазымынан өзі (бөлек таңдау жоқ)
		if (!W.tid && !W.sid) $('.tm_in_zp').prop('checked', $(this).attr('data-pay') == '1');
		tmView();
	});
	$('html').on('click', '.tm_in_fmt .tm_chip, .tm_in_branch .tm_chip', function(){ tmChip($(this).parent(), $(this).attr('data-val')) });
	$('html').on('click', '.tm_sysd_a', function(e){ e.preventDefault(); if (sysLock) return; sysPos = Number($('.tm_in_k .tm_chip_act').attr('data-db')) || sysPos; tmView() });
	$('html').on('change', '.tm_in_acc', tmView);

	// сүзгі мен іздеу
	function tmFilter() {
		var k = $('.tm_f_act').attr('data-k') || '', q = ($('.tm_q_in').val() || '').toLowerCase().trim(), n = 0;
		$('.tm_row').each(function(){ var ok = (!k || $(this).attr('data-k') == k) && (!q || $(this).attr('data-q').indexOf(q) != -1); $(this).toggle(ok); if (ok) n++ });
		$('.tm_empty_q').toggle(!n);
	}
	$('html').on('click', '.tm_f_i', function(){ $('.tm_f_i').removeClass('tm_f_act'); $(this).addClass('tm_f_act'); tmFilter() });
	$('html').on('input', '.tm_q_in', tmFilter);
	$(document).on('ajx:done', tmFilter);

	// жаңа адам: телефон базада бар болса, сол адам қосылады (екінші рет жасалмайды)
	$('html').on('input change', '.tm_in_phone', function(){
		if (W.sid) return;
		var dg = $(this).val().replace(/\D/g, ''), ph = dg.length >= 11 ? dg.slice(-10) : '', hint = $('.tm_hint');
		// басқа компаниядағы рөліне бекітілген болса, босатылады
		var free = function () { if (sysLock) { sysLock = false; sysPos = Number($('.tm_in_k .tm_chip_act').attr('data-db')) || 0; tmView() } };
		if (ph.length < 10) { tmLast = ''; hint.text('').removeClass('tm_hint_warn'); free(); return; }
		if (ph == tmLast) return;
		tmLast = ph;
		$.post('/team/get.php?find', { phone: ph }, function(d){
			if (ph != tmLast) return;
			hint.text('').removeClass('tm_hint_warn'); free();
			if (!d || !d.name) return;
			var who = (d.name + ' ' + d.surname).trim(), pn = function (p) { return (sysMap()[p] || {}).r || '' };
			if (d.staff == 'here') hint.text(who + ' бұрын осы компанияда болған' + (d.pos ? ' (' + pn(d.pos) + ')' : '') + '. Сақтасаңыз, қайта қосылады.');
			else if (d.staff == 'lead') {
				hint.text(who + ' басқа компанияда ' + pn(d.pos) + '. Мұнда да тек ' + pn(d.pos) + ' болып кіреді.');
				sysPos = Number(d.pos) || 0; sysLock = true; tmView();
			} else if (d.staff == 'other') hint.addClass('tm_hint_warn').text('Бұл нөмір басқа компанияда жұмысшы болып тіркелген.');
			else hint.text('Базада бар адам: ' + who + '. Жаңасы жасалмайды, осы адам қосылады.');
			if (d.staff != 'other' && !$('.tm_in_name').val()) { $('.tm_in_name').val(d.name); $('.tm_in_surname').val(d.surname) }
		}, 'json');
	});

	var errs = { name: 'Атын жазыңыз', phone: 'Телефонды дұрыс жазыңыз', pos: 'Лауазымын таңдаңыз', code: 'PIN 4 сан болуы керек', dup: 'Бұл аты тізімде бар',
		phone_busy: 'Бұл нөмір басқа адамда тұр', already: 'Бұл адам тізімде бар', other_company: 'Бұл нөмір басқа компанияда тіркелген', self: 'Өзіңізді жүйеден шығара алмайсыз',
		pass_lock: 'Бұл адам басқа компанияда да тіркелген не директор, құпиясөзін өзі ауыстырады. Құпиясөз өрісін бос қалдырыңыз.',
		pos_lock: 'Бұл адамның рөлі басқа компаниядағыдай болуы керек' };

	$('html').on('click', '.tm_save', function(){
		var np = $('.tm_in_acc').prop('checked') && $('.tm_in_pass').val().trim();
		$.ajax({
			url: '/team/get.php?wsave', type: 'POST', dataType: 'html',
			data: {
				tid: W.tid || 0, sid: W.sid || 0, name: $('.tm_in_name').val(), surname: $('.tm_in_surname').val(),
				k: $('.tm_in_k .tm_chip_act').attr('data-val'), fmt: $('.tm_in_fmt .tm_chip_act').attr('data-val') || 'd',
				amount: $('.tm_in_amount').val(), zp: $('.tm_in_zp').prop('checked') ? 1 : 0,
				acc: $('.tm_in_acc').prop('checked') ? 1 : 0, phone: $('.tm_in_phone').val(), dbpos: sysPos,
				branch: $('.tm_in_branch .tm_chip_act').attr('data-val') || 0, code: $('.tm_in_code').val(), pass: $('.tm_in_pass').val(),
				chef: $('.tm_in_chef').prop('checked') ? 1 : 0,
			},
			beforeSend: function(){ mess('Сақталуда..') },
			success: function(r){
				if (r == 'yes') { mess(np ? 'Сақталды, жаңа құпиясөз қойылды' : 'Сақталды', 'ok'); tmClose(); ajx('.tm_c') }
				else { mess(errs[r] || 'Қате'); console.log(r) }
			},
		});
	});

	// архив: адам өшірілмейді (жалақы тарихы мен аккаунты қалады), қайтаруға болады
	$('html').on('click', '.tm_arh_btn', function(){
		ask('Жұмысшыны архивке жібереміз бе?<br>Өшірілмейді: жалақы тарихы сақталады, жүйеге кіруі тоқтайды. Кейін «Архив»-тен қайтаруға болады.', function(){ $.ajax({
			url: '/team/get.php?warh', type: 'POST', dataType: 'html', data: { tid: W.tid || 0, sid: W.sid || 0 },
			success: function(r){ if (r == 'yes') { mess('Архивке жіберілді', 'ok'); tmClose(); ajx('.tm_c') } else mess(errs[r] || 'Қате') },
		}) }, { ok: 'Архивке', danger: true });
	});
	$('html').on('click', '.tm_back_arh', function(){
		$.post('/team/get.php?warh', { tid: $(this).closest('.tm_arh_i').attr('data-tid'), back: 1 }, function(r){
			if (r == 'yes') { mess('Тізімге қайтарылды', 'ok'); ajx('.tm_c') } else mess('Қате')
		}, 'html');
	});

	// Мамандар (user 2026-12-21): шаблоннан көшірілген тізім — аты, түрі, Смена, архив; әр өзгеріс бірден сақталады
	var rlChanged = 0;
	var rlErr = { name: 'Атын жазыңыз', dup: 'Бұл маман тізімде бар', error: 'Қате' };
	var rlPost = function (d, ok) { $.post('/team/get.php?roles', d, function (r) {
		if (r == 'yes') { rlChanged = 1; ok && ok(); return; }
		if (/^used:/.test(r)) { mess('Бұл маманда ' + r.split(':')[1] + ' адам бар. Алдымен оларға басқа маман таңдаңыз.'); return; }
		mess(rlErr[r] || 'Қате');
	}, 'html'); };
	var rlRow = function (el) { var t = $(el).closest('.tm_rl_r'); return { a: 'save', id: t.attr('data-id'), name: t.find('.tm_rl_in').val(), rk: t.find('.tm_rl_rk').val(), sys: t.find('.tm_rl_sy').val(), shift: t.find('.tm_rl_shi').prop('checked') ? 1 : 0 }; };
	$('html').on('change', '.tm_rl_sy', function () { $(this).siblings('.tm_rl_go').attr('href', $(this).find(':selected').attr('data-url')); });
	$('html').on('click', '.tm_rl_pop', function () { $('.tm_rl_block').addClass('pop_bl_act'); $('#html').addClass('ovr_h'); });
	$('html').on('click', '.tm_rl_back', function () { $('.tm_rl_block').removeClass('pop_bl_act'); $('#html').removeClass('ovr_h'); if (rlChanged) location.reload(); });
	$('html').on('change', '.tm_rl_in, .tm_rl_rk, .tm_rl_sy, .tm_rl_shi', function () { var el = this; rlPost(rlRow(el), function () { mess('Сақталды', 'ok'); }); });
	$('html').on('keydown', '.tm_rl_in, .tm_rl_add_n', function (e) { if (e.key == 'Enter') { e.preventDefault(); $(this).hasClass('tm_rl_add_n') ? $('.tm_rl_add_b').click() : this.blur(); } });
	$('html').on('click', '.tm_rl_mv i', function () { var t = $(this).closest('.tm_rl_r'), d = +this.getAttribute('data-d');
		rlPost({ a: 'sort', id: t.attr('data-id'), d: d }, function () { if (d < 0) t.prev('.tm_rl_r').before(t); else t.next('.tm_rl_r').after(t); }); });
	$('html').on('click', '.tm_rl_a', function () { var t = $(this).closest('.tm_rl_r');
		rlPost({ a: 'arh', id: t.attr('data-id'), v: 1 }, function () { t.remove(); mess('Архивке жіберілді', 'ok'); }); });
	$('html').on('click', '.tm_rl_back_arh', function () { var t = $(this).closest('.tm_arh_i');
		rlPost({ a: 'arh', id: t.attr('data-id'), v: 0 }, function () { location.reload(); }); });
	$('html').on('click', '.tm_rl_add_b', function () {
		var n = $('.tm_rl_add_n').val().trim(); if (!n) { mess('Атын жазыңыз'); return; }
		rlPost({ a: 'add', name: n, rk: $('.tm_rl_add_rk').val(), shift: $('.tm_rl_add_sh').prop('checked') ? 1 : 0 }, function () { location.reload(); });
	});

	// ЗП бетінен ?w=id — сол жұмысшының терезесі бірден ашылады
	var m = location.search.match(/[?&]w=(\d+)/);
	if (m) $('.tm_row').each(function(){ var d = JSON.parse($(this).attr('data-w')); if (d.tid == m[1]) tmOpen(d) });
	if (/[?&]add=1/.test(location.search)) tmOpen();
});
