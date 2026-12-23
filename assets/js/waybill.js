// Накладной
(function ($) {
	var say = function (t) { if (typeof mess == 'function') mess(t); else alert(t); };
	var num = function (v) { v = String(v || '').replace(/\s+/g, '').replace(',', '.'); var n = parseFloat(v); return isNaN(n) ? 0 : n; };
	var r2 = function (n) { return Math.round(n * 100) / 100; };
	var money = function (n) {
		n = r2(n);
		var s = (Math.floor(n) == n ? n.toFixed(0) : n.toFixed(2));
		return s.replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ₸';
	};
	var raw = window.wb_raw || [];
	var findRaw = function (name) {
		name = $.trim(name).toLowerCase();
		for (var i = 0; i < raw.length; i++) if (raw[i].n.toLowerCase() == name) return raw[i];
		return null;
	};

	var $doc = $('.wb_doc');

	// ---- Жолдар ----
	function total() {
		var t = 0;
		$doc.find('.wb_row').each(function (k) {
			$(this).find('.wb_row_n').text(k + 1);
			t += num($(this).find('.wb_r_sum').val());
		});
		if ($doc.data('posted') != 1) $doc.find('.wb_total_v').text(money(t));
		var tt = $doc.data('posted') == 1 ? num($doc.find('.wb_total_v').text()) : t;
		$doc.find('.wb_debt_v').text(money(Math.max(0, tt - num($doc.find('.wb_f_paid').val()))));
		return t;
	}

	function newRow() {
		var $last = $doc.find('.wb_row').last();
		var $r = $last.clone();
		$r.find('input').val('');
		$r.find('.wb_r_name').attr('data-raw', 0).data('raw', 0);
		$r.removeClass('wb_row_dif').attr('data-iid', 0).find('.wbr_lnk, .wb_dif').remove();
		$r.find('.wb_r_unit').val($last.find('.wb_r_unit').val());
		$doc.find('.wb_rows').append($r);
		total();
		$r.find('.wb_r_name').focus();
	}

	$doc.on('click', '.wb_add_row', newRow);

	$doc.on('click', '.wb_x', function () {
		if ($doc.find('.wb_row').length > 1) $(this).closest('.wb_row').remove();
		else $(this).closest('.wb_row').find('input').val('');
		total();
	});

	// атауы шикізатқа сәйкес келсе, өлшемі мен соңғы бағасын қою
	$doc.on('change', '.wb_r_name', function () {
		var $r = $(this).closest('.wb_row'), m = findRaw($(this).val());
		$(this).data('raw', m ? m.id : 0);
		if (m) {
			if (m.u) {
				var $u = $r.find('.wb_r_unit');
				if (!$u.find('option').filter(function () { return $(this).text() == m.u; }).length) $u.append($('<option>').text(m.u));
				$u.val(m.u);
			}
			if (m.p && !num($r.find('.wb_r_price').val())) $r.find('.wb_r_price').val(m.p).trigger('input');
		}
	});

	$doc.on('input', '.wb_r_qty, .wb_r_price', function () {
		var $r = $(this).closest('.wb_row'), q = num($r.find('.wb_r_qty').val()), p = num($r.find('.wb_r_price').val());
		$r.find('.wb_r_sum').val(q && p ? r2(q * p) : '');
		total();
	});
	// сомасын жазса, бағасы өзі есептеледі
	$doc.on('input', '.wb_r_sum', function () {
		var $r = $(this).closest('.wb_row'), q = num($r.find('.wb_r_qty').val()), s = num($(this).val());
		if (q) $r.find('.wb_r_price').val(r2(s / q));
		total();
	});
	// соңғы жолда Enter басса, жаңа жол
	$doc.on('keydown', '.wb_row input', function (e) {
		if (e.key != 'Enter') return;
		e.preventDefault();
		var $r = $(this).closest('.wb_row');
		if ($r.is($doc.find('.wb_row').last())) newRow();
		else $r.next().find('.wb_r_name').focus();
	});

	$doc.on('input', '.wb_f_paid', total);
	$doc.on('click', '.wb_pay_full', function () {
		var t = $doc.data('posted') == 1 ? num($doc.find('.wb_total_v').text()) : total();
		$doc.find('.wb_f_paid').val(r2(t)).trigger('input');
	});

	$doc.on('change', '.wb_f_supplier', function () {
		$doc.find('.wb_f_supplier_new').toggleClass('dsp_n', $(this).val() != 'new');
		if ($(this).val() == 'new') $doc.find('.wb_f_supplier_new').focus();
	});

	// ---- Сақтау / Қабылдау ----
	$doc.on('click', '.wb_save', function () {
		var btn = $(this), post = btn.data('post');
		var items = [];
		$doc.find('.wb_row').each(function () {
			var $r = $(this);
			items.push({
				iid: $r.attr('data-iid') || 0,
				raw_id: $r.find('.wb_r_name').data('raw') || 0,
				name: $r.find('.wb_r_name').val(),
				unit: $r.find('.wb_r_unit').val(),
				qty: $r.find('.wb_r_qty').val(),
				price: $r.find('.wb_r_price').val()
			});
		});
		if (post == 1 && !btn.data('ok')) { ask('Накладнойды қабылдап, шикізат қалдығына қосамыз ба?', function () { btn.data('ok', 1).click() }, { ok: 'Қабылдау' }); return; }
		btn.data('ok', 0);
		$('.wb_save').addClass('wb_btn_wait');
		$.post('/waybill/get.php?save', {
			id: $doc.data('id'),
			supplier_id: $doc.find('.wb_f_supplier').val(),
			supplier_new: $doc.find('.wb_f_supplier_new').val(),
			doc_date: $doc.find('.wb_f_date').val(),
			doc_no: $doc.find('.wb_f_docno').val(),
			comment: $doc.find('.wb_f_comment').val(),
			paid: $doc.find('.wb_f_paid').val(),
			items: JSON.stringify(items),
			post: post
		}, function (r) {
			$('.wb_save').removeClass('wb_btn_wait');
			say(r.msg || (r.ok ? 'Сақталды' : 'Қате шықты'));
			// қабылданса бет күйі өзгереді (ашамыз); жоба сақталса бет жаңармайды, тек адрес пен id жаңарады
			if (r.id && post == 1) setTimeout(function () { location.href = '/waybill/item.php?id=' + r.id; }, 600);
			else if (r.id) { $doc.data('id', r.id).attr('data-id', r.id); history.replaceState(history.state, '', '/waybill/item.php?id=' + r.id); }
		}, 'json').fail(function () { $('.wb_save').removeClass('wb_btn_wait'); say('Байланыс қатесі, қайта көріңіз'); });
	});

	// Себеске қосу / алу
	$doc.on('click', '.wb_cost', function () {
		var b = $(this); if (b.data('busy')) return; b.data('busy', 1);
		$.post('/waybill/get.php?cost', { id: $doc.data('id'), on: b.data('on') }, function (r) {
			say(r.msg); b.data('busy', 0);
			if (r.ok) setTimeout(function () { location.reload(); }, 500);
		}, 'json');
	});
	$doc.on('click', '.wb_unpost', function () {
		ask('Қабылдауды болдырмаймыз ба?<br>Бұл тауарлар қалдықтан алынады.', function () {
			$.post('/waybill/get.php?unpost', { id: $doc.data('id') }, function (r) {
				say(r.msg);
				// накладной қайта өңдеуге ашылады (импорт құралы да іске қосылуы керек), сондықтан бет қайта ашылады
				if (r.ok) setTimeout(function () { location.reload(); }, 600);
			}, 'json');
		}, { ok: 'Болдырмау', danger: true });
	});

	$doc.on('click', '.wb_delete', function () {
		ask('Накладнойды өшіреміз бе?', function () {
			$.post('/waybill/get.php?delete', { id: $doc.data('id') }, function (r) {
				say(r.msg);
				if (r.ok) setTimeout(function () { location.href = '/waybill/'; }, 600);
			}, 'json');
		}, { ok: 'Өшіру', danger: true });
	});

	$doc.on('click', '.wb_pay_save', function () {
		$.post('/waybill/get.php?pay', { id: $doc.data('id'), paid: $doc.find('.wb_f_paid').val() }, function (r) {
			say(r.msg); // қарызы жолда өзі есептеліп тұр, бет жаңартпаймыз
		}, 'json');
	});

	// Түгелдеуде айырма шыққан жол: адам қаласа, құжаттағы санына қайтарады
	$doc.on('click', '.wb_dif_doc', function () { $(this).closest('.wb_row').find('.wb_r_qty').val($(this).data('q')).trigger('input'); });
	// Түпнұсқа фото: басса үлкейеді, жылжытуға болады; қайта басса кішірейеді
	$('.wb_page').on('click', '.wb_file[data-img="1"]', function (e) { var b = $('.wb_ph_big'); if (!b.length) return; e.preventDefault(); b.removeClass('wb_zoom').html($('<img alt="">').attr('src', this.getAttribute('href'))); });
	$('.wb_page').on('click', '.wb_ph_big img', function (e) {
		var b = $(this).parent(), r = this.getBoundingClientRect(), x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height, on = !b.hasClass('wb_zoom');
		b.toggleClass('wb_zoom', on);
		if (on) { b[0].scrollLeft = b[0].scrollWidth * x - b[0].clientWidth / 2; b[0].scrollTop = b[0].scrollHeight * y - b[0].clientHeight / 2; }
	});
	// Фотомен сақталған, әлі бос жоба: ЖИ оқып толтырады
	$('.wb_page').on('click', '.wb_ai_fill', function () {
		if (window.aiWait && aiWait.files) aiWait.files([]);
		var fd = new FormData(); fd.append('id', $doc.data('id'));
		fetch('/waybill/photo.php?read&ui', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).catch(function () { return { ok: 0, msg: 'Байланыс қатесі, қайта көріңіз' }; }).then(function (r) {
			if (!r.ok) return say(r.msg || 'ЖИ оқи алмады');
			if (!r.n) return say('Тауар табылмады, қолмен жазыңыз');
			var go = function () { location.reload(); };
			if (window.aiWait && aiWait.after) aiWait.after(go); else go();
		});
	});

	if ($doc.length) total();

	// ---- Жеткізушілер ----
	var $sf = $('.wb_sup_form');
	$(document).on('ajx:done', function () { $sf = $('.wb_sup_form'); }); // тізім AJAX-пен жаңарғанда
	function supForm(id, name, phone, note) {
		$sf.data('id', id).removeClass('dsp_n');
		$sf.find('.wb_sup_form_h').text(id ? 'Жеткізушіні өзгерту' : 'Жаңа жеткізуші');
		$sf.find('.wb_s_name').val(name || '').focus();
		$sf.find('.wb_s_phone').val(phone || '');
		$sf.find('.wb_s_note').val(note || '');
		$('html, body').animate({ scrollTop: $sf.offset().top - 90 }, 200);
	}
	$(document).on('click', '.wb_sup_new', function () { supForm(0); });
	$(document).on('click', '.wb_sup_edit', function () {
		var $t = $(this).closest('.wb_tr');
		supForm($t.data('id'), $t.data('name'), $t.data('phone'), $t.data('note'));
	});
	$(document).on('click', '.wb_sup_cancel', function () { $sf.addClass('dsp_n'); });
	$(document).on('click', '.wb_sup_save', function () {
		$.post('/waybill/get.php?supplier_save', {
			id: $sf.data('id'), name: $sf.find('.wb_s_name').val(), phone: $sf.find('.wb_s_phone').val(), note: $sf.find('.wb_s_note').val()
		}, function (r) {
			say(r.msg);
			if (r.ok) ajx('.wb_page');
		}, 'json');
	});
	$(document).on('click', '.wb_sup_arch', function () {
		var id = $(this).closest('.wb_tr').data('id'), v = $(this).data('v');
		function go() {
			$.post('/waybill/get.php?supplier_archive', { id: id, v: v }, function (r) {
				if (r.ok) { mess(v == 1 ? 'Архивке жіберілді' : 'Архивтен шығарылды', 'ok'); ajx('.wb_page'); } else say('Қате шықты');
			}, 'json');
		}
		if (v == 1) ask('Жеткізушіні архивке жібереміз бе?<br>Накладнойлары өшпейді.', go, { ok: 'Архивке' }); else go();
	});
})(jQuery);
