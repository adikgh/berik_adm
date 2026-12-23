// Келу-кету (team/att.php) мен Тапсырма (team/tasks.php) беттері (2026-12-22)
$(function () {
	function post(d, done) {
		d.csrf = $('.att_page').attr('data-csrf')
		$.ajax({ url: '/team/att_get.php', type: 'POST', data: d, dataType: 'json' })
			.done(function (r) { if (!r || !r.ok) return mess((r && r.err) || 'Қате шықты', 'err'); done(r) })
			.fail(function () { mess('Байланыс қатесі, қайта көріңіз', 'err') })
	}
	function open(c) { $(c).addClass('pop_bl_act'); $('#html').addClass('ovr_h') }
	function close() { pkClose(); $('.att_pop').removeClass('pop_bl_act'); $('#html').removeClass('ovr_h') }
	$('html').on('click', '.att_close', close)
	window.attUI = { post: post, open: open } // tabel.js

	// журналын ашу
	$('html').on('click', '.att_row', function () { $(this).toggleClass('att_row_on').next('.att_det').toggleClass('att_det_on') })
	$('html').on('click', '.att_fx_go', function () {
		var f = $(this).closest('.att_fix')
		post({ a: 'fix', id: f.attr('data-id'), in: f.find('.att_fx_in').val(), out: f.find('.att_fx_out').val() }, function () { mess('Сақталды'); ajx('.att_page') })
	})

	// бетті растау / өшіру
	$('html').on('click', '.att_face', function () {
		var b = $(this), u = b.attr('data-u') || b.closest('[data-u]').attr('data-u'), a = b.attr('data-a')
		function go() { post({ a: a, u: u }, function () { mess(a == 'face_ok' ? 'Беті расталды' : 'Өшірілді, жұмысшы бетін қайта тіркейді', 'ok'); if (b.closest('.att_cf_pop').length) b.closest('.att_cf_r').remove(); ajx('.att_page') }) }
		if (a == 'face_ok') go(); else ask('Бет үлгісі өшеді, жұмысшы программада бетін қайта тіркейді. Өшіреміз бе?', go, { ok: 'Өшіру', no: 'Болдырмау', danger: true })
	})

	// ---------- сағат пен күн таңдағыш (браузердікі емес, өз стиліміз) ----------
	var $pk = null, $own = null
	function z(n) { return (n < 10 ? '0' : '') + n }
	function pkClose() { if ($pk) { $pk.remove(); $pk = $own = null } }
	function pkOpen($b, html) {
		pkClose(); $own = $b.closest('.att_tm')
		$pk = $('<div class="att_pk" role="dialog"></div>').html(html).appendTo('body')
		var r = $b[0].getBoundingClientRect(), w = $pk.outerWidth(), h = $pk.outerHeight()
		$pk.css({ left: Math.max(8, Math.min(r.right - w, innerWidth - w - 8)), top: r.bottom + 6 + h < innerHeight ? r.bottom + 6 : Math.max(8, r.top - h - 6) })
	}
	function tmSet($o, v) { var $i = $o.find('input'), $b = $o.find('.att_tm_b'); $i.val(v).trigger('change'); $b.text(v || $b.attr('data-ph')).toggleClass('att_tm_on', !!v) }
	function tmView() { // басылған сағат пен минутты бояу
		var v = $pk.find('.att_pk_v').val(), m = v.match(/^(\d\d):(\d\d)$/)
		$pk.find('[data-h]').each(function () { $(this).toggleClass('att_pk_on', v.substr(0, 2) === $(this).attr('data-h')) })
		$pk.find('[data-m]').each(function () { $(this).toggleClass('att_pk_on', !!m && m[2] === $(this).attr('data-m')) })
		$pk.find('.att_pk_ok').prop('disabled', !m || +m[1] > 23 || +m[2] > 59)
	}
	function tmOpen($b) {
		var h = '<div class="att_pk_h"><b>Уақыты</b><input type="text" class="att_pk_v" inputmode="numeric" maxlength="5" placeholder="09:00"></div><div class="att_pk_s">Сағат</div><div class="att_pk_g">', i
		for (i = 0; i < 24; i++) h += '<button type="button" data-h="' + z((i + 6) % 24) + '">' + z((i + 6) % 24) + '</button>'
		h += '</div><div class="att_pk_s">Минут</div><div class="att_pk_g">'
		for (i = 0; i < 60; i += 5) h += '<button type="button" data-m="' + z(i) + '">' + z(i) + '</button>'
		pkOpen($b, h + '</div><div class="att_pk_f"><button type="button" class="cl_btn cl_btn_light att_pk_no">Тазалау</button><button type="button" class="cl_btn cl_btn_green att_pk_ok">Дайын</button></div>')
		$pk.find('.att_pk_v').val($own.find('input').val()); tmView()
	}
	var mn = ['Қаңтар', 'Ақпан', 'Наурыз', 'Сәуір', 'Мамыр', 'Маусым', 'Шілде', 'Тамыз', 'Қыркүйек', 'Қазан', 'Қараша', 'Желтоқсан']
	function dtHtml(y, m, cur, min) {
		var t = new Date(y, m, 1), h = '<div class="att_pk_h" data-y="' + y + '" data-mo="' + m + '"><button type="button" data-mv="-1"' + (y + '-' + z(m + 1) <= min.substr(0, 7) ? ' disabled' : '') + ' aria-label="Алдыңғы ай">‹</button><b>' + mn[m] + ' ' + y + '</b><button type="button" data-mv="1" aria-label="Келесі ай">›</button></div><div class="att_pk_g att_pk_g7">'
		;['Дс', 'Сс', 'Ср', 'Бс', 'Жм', 'Сб', 'Жс'].forEach(function (x) { h += '<span>' + x + '</span>' })
		for (var i = (t.getDay() + 6) % 7; i > 0; i--) h += '<i></i>'
		for (; t.getMonth() === m; t.setDate(t.getDate() + 1)) { var d = y + '-' + z(m + 1) + '-' + z(t.getDate()); h += '<button type="button" data-d="' + d + '"' + (d < min ? ' disabled' : '') + (d === cur ? ' class="att_pk_on"' : '') + '>' + t.getDate() + '</button>' }
		return h + '</div>'
	}
	$('html').on('click', '.att_tm .att_tm_b', function () {
		var $o = $(this).closest('.att_tm'), same = $own && $own[0] === $o[0]
		if (same) return pkClose()
		if ($o.hasClass('att_dt')) { var $i = $o.find('input'), v = $i.val(); pkOpen($(this), dtHtml(+v.substr(0, 4), +v.substr(5, 2) - 1, v, $i.attr('data-min'))) } else tmOpen($(this))
	})
	$('html').on('click', '.att_pk [data-h]', function () { var v = $pk.find('.att_pk_v').val(); $pk.find('.att_pk_v').val($(this).attr('data-h') + ':' + (/^\d\d:\d\d$/.test(v) ? v.substr(3) : '00')); tmView() })
	$('html').on('click', '.att_pk [data-m]', function () { var v = $pk.find('.att_pk_v').val(); $pk.find('.att_pk_v').val((/^\d\d/.test(v) ? v.substr(0, 2) : '09') + ':' + $(this).attr('data-m')); tmView() })
	$('html').on('input', '.att_pk_v', function () { var d = $(this).val().replace(/\D/g, '').substr(0, 4); $(this).val(d.length > 2 ? d.substr(0, 2) + ':' + d.substr(2) : d); tmView() })
	$('html').on('keydown', '.att_pk_v', function (e) { if (e.key === 'Enter') $pk.find('.att_pk_ok').click() })
	$('html').on('click', '.att_pk_ok', function () { var $o = $own, v = $pk.find('.att_pk_v').val(); pkClose(); tmSet($o, v) })
	$('html').on('click', '.att_pk_no', function () { var $o = $own; pkClose(); tmSet($o, '') })
	$('html').on('click', '.att_pk [data-mv]', function () { var $h = $(this).closest('.att_pk_h'), $i = $own.find('input'), t = new Date(+$h.attr('data-y'), +$h.attr('data-mo') + +$(this).attr('data-mv'), 1); $pk.html(dtHtml(t.getFullYear(), t.getMonth(), $i.val(), $i.attr('data-min'))) })
	$('html').on('click', '.att_pk [data-d]', function () { var d = $(this).attr('data-d'), $o = $own; pkClose(); $o.find('input').val(d); $o.find('.att_tm_b').text(d.split('-').reverse().join('.')) })
	document.addEventListener('mousedown', function (e) { if ($pk && !$pk[0].contains(e.target) && !$own[0].contains(e.target)) pkClose() }, true)
	document.addEventListener('scroll', function (e) { if ($pk && !$pk[0].contains(e.target) && !$pk.find('.att_pk_v').is(':focus')) pkClose() }, true) // телефонда пернетақта ашылғанда да бет жылжиды
	$(document).on('keydown', function (e) { if (e.key === 'Escape') pkClose() })

	// ---------- орындар ----------
	var map, mk, circ, cur = {}, found = []
	function rad() { return +$('.att_r').val() }
	function put(la, lo, fly) {
		cur.lat = la; cur.lon = lo
		if (!mk) {
			mk = L.marker([la, lo], { draggable: true, icon: L.divIcon({ className: 'att_mk', iconSize: [30, 30], iconAnchor: [15, 15] }) }).addTo(map).on('drag', function (e) { cur.lat = e.latlng.lat; cur.lon = e.latlng.lng; circ.setLatLng(e.latlng) })
			circ = L.circle([la, lo], { radius: rad(), color: '#0EA768', weight: 2, fillOpacity: .15 }).addTo(map)
		} else { mk.setLatLng([la, lo]); circ.setLatLng([la, lo]) }
		if (fly) fit()
	}
	// аймақ түгел көрінетіндей жақындату
	function fit() { if (circ && cur.lat != null) map.fitBounds(L.latLng(cur.lat, cur.lon).toBounds(Math.max(160, rad() * 2.6)), { maxZoom: 18, animate: false }) }
	function mapOn() {
		if (map) return
		map = L.map($('.att_map')[0]).setView([48, 67], 4)
		map.attributionControl.setPrefix(false)
		L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map)
		map.on('click', function (e) { put(e.latlng.lat, e.latlng.lng) })
	}
	function srList(l) { found = l || []; var $l = $('.att_sr_l').empty(); found.forEach(function (r, i) { $('<button type="button"></button>').attr('data-i', i).append($('<b></b>').text(r.name), $('<span></span>').text(r.addr)).appendTo($l) }) }
	function plEdit(p) {
		cur = p ? $.extend({}, p) : {}
		$('.att_pl_i').removeClass('att_pl_on')
		$('.att_pl_i').filter(function () { return p ? (JSON.parse($(this).attr('data-p') || '{}').id == p.id) : $(this).hasClass('att_pl_new') }).addClass('att_pl_on')
		$('.att_pl_name').val(cur.name || ''); $('.att_sr_q').val(''); srList()
		$('.att_r').val(cur.radius || $('.att_r').attr('min')).trigger('input')
		$('.att_pl_del').toggle(!!cur.id)
		if (mk) { mk.remove(); circ.remove(); mk = circ = null }
		map.invalidateSize()
		if (cur.id) return put(cur.lat, cur.lon, true)
		var f = $('.att_pl_i[data-p]').first().attr('data-p')
		if (f) { f = JSON.parse(f); map.setView([f.lat, f.lon], 15) }
		else post({ a: 'geo', q: '' }, function (r) { if (r.city && cur.lat == null) map.setView(r.city, 13) }) // алғашқы орын: компания қаласы
	}
	$('html').on('click', '.att_pl_open', function () { open('.att_pl_pop'); setTimeout(function () { mapOn(); var f = $('.att_pl_i[data-p]').first().attr('data-p'); plEdit(f ? JSON.parse(f) : null) }, 350) })
	$('html').on('click', '.att_pl_i', function () { var p = $(this).attr('data-p'); plEdit(p ? JSON.parse(p) : null) })
	$('html').on('input', '.att_r', function () { $('.att_r_t').text(rad() + ' м'); this.style.setProperty('--p', (rad() - this.min) / (this.max - this.min) * 100 + '%'); if (circ) { circ.setRadius(rad()); fit() } })
	// координат: «42.34, 69.59» (ендік, бойлық); 2GIS сілтемесінде керісінше — бойлық, ендік
	function coords(v) {
		v = decodeURIComponent(v.replace(/%(?![0-9a-f]{2})/gi, '')).trim(); var n = '(-?\\d{1,3}\\.\\d{2,})', m
		if (/2gis/i.test(v)) { m = v.match(new RegExp('/geo/\\d+/' + n + ',' + n)) || v.match(new RegExp('[?&]m=' + n + ',' + n)) || v.match(new RegExp(n + '[,/]' + n)); return m ? [+m[2], +m[1]] : null }
		m = v.match(new RegExp('^' + n + '[,;\\s]+' + n + '$')); return m && Math.abs(m[1]) <= 90 ? [+m[1], +m[2]] : null
	}
	function search() {
		var v = $('.att_sr_q').val().trim(), c = coords(v), $b = $('.att_sr_go')
		if (!v || $b.prop('disabled')) return
		srList()
		if (c) return put(c[0], c[1], true)
		if (/^https?:|2gis/i.test(v)) return mess('Бұл сілтемеде координат жоқ. Оны браузерде ашып, толық адресін көшіріңіз', 'warn')
		var d = { a: 'geo', q: v, csrf: $('.att_page').attr('data-csrf') }, o = map.getCenter()
		if (map.getZoom() >= 9) { d.lat = o.lat; d.lon = o.lng }
		$b.prop('disabled', true).text('Іздеп жатыр')
		$.ajax({ url: '/team/att_get.php', type: 'POST', data: d, dataType: 'json' })
			.done(function (r) { if (!r || !r.ok) return mess((r && r.err) || 'Қате шықты', 'warn'); srList(r.list); if (r.list.length == 1) $('.att_sr_l button').click() })
			.fail(function () { mess('Байланыс қатесі, қайта көріңіз', 'err') })
			.always(function () { $b.prop('disabled', false).text('Іздеу') })
	}
	$('html').on('click', '.att_sr_go', search)
	$('html').on('keydown', '.att_sr_q', function (e) { if (e.key === 'Enter') { e.preventDefault(); search() } })
	$('html').on('paste', '.att_sr_q', function () { setTimeout(function () { if (coords($('.att_sr_q').val())) search() }, 0) })
	$('html').on('click', '.att_sr_l button', function () {
		var r = found[+$(this).attr('data-i')]; put(r.lat, r.lon, true); srList(); $('.att_sr_q').val(r.name)
		if (!$('.att_pl_name').val().trim()) $('.att_pl_name').val(r.name.substr(0, 80))
	})
	$('html').on('click', '.att_pl_me', function () {
		if (!navigator.geolocation) return mess('Браузер локацияны бермейді', 'err')
		mess('Орныңыз анықталуда..')
		navigator.geolocation.getCurrentPosition(function (p) { put(p.coords.latitude, p.coords.longitude, true); mess('Дәлдігі ±' + Math.round(p.coords.accuracy) + ' м. Керек болса белгіні сүйреп түзетіңіз', p.coords.accuracy > 60 ? 'warn' : 'ok') },
			function () { mess('Орын анықталмады. Браузерде локацияға рұқсат беріңіз не картадан белгілеңіз', 'err') }, { enableHighAccuracy: true, timeout: 15000 })
	})
	function plDone(t) { mess(t, 'ok'); close(); ajx('.att_page, .att_pl_l') }
	$('html').on('click', '.att_pl_save', function () {
		if (cur.lat == null) return mess('Картадан орнын белгілеңіз', 'warn')
		post({ a: 'place_save', id: cur.id || 0, name: $('.att_pl_name').val(), lat: cur.lat, lon: cur.lon, radius: rad() }, function () { plDone('Орын сақталды') })
	})
	$('html').on('click', '.att_pl_del', function () { ask('Бұл орында «Келдім» басуға болмайды. Архивке жібереміз бе?', function () { post({ a: 'place_del', id: cur.id }, function () { plDone('Архивке жіберілді') }) }, { ok: 'Архивке', no: 'Болдырмау', danger: true }) })

	// ---------- баптау ----------
	$('html').on('click', '.att_cf_open', function () { open('.att_cf_pop') })
	$('html').on('change', '.att_cf_a', function () { var v = $(this).val(); $('.att_cf_t').each(function () { tmSet($(this).closest('.att_tm'), v) }) })
	$('html').on('click', '.att_cf_save', function () {
		var d = { a: 'cfg', shift: $('.att_cf_shift').prop('checked') ? 1 : '', h_ot: $('.att_cf_ot').val() }
		$('.att_cf_h').each(function () { d[$(this).attr('data-k')] = this.checked ? 1 : '' })
		$('.att_cf_t').each(function () { d['t[' + $(this).attr('data-id') + ']'] = $(this).val() })
		post(d, function () { mess('Сақталды'); close(); ajx('.att_page') })
	})

	// ---------- өтініш ----------
	$('html').on('click', '.att_rq_go', function () {
		var y = $(this).attr('data-yes'), id = $(this).closest('.att_rq_i').attr('data-id')
		function go() { post({ a: 'req_set', id: id, yes: y }, function () { mess(y ? 'Рұқсат берілді' : 'Жауабы жіберілді', 'ok'); ajx('.att_page') }) }
		y ? go() : ask('Өтінішке рұқсат бермейміз бе?', go, { ok: 'Рұқсат жоқ', no: 'Болдырмау', danger: true })
	})

	// ---------- тапсырма ----------
	$('html').on('click', '.att_tk_open', function () { open('.att_tk_pop'); setTimeout(function () { $('.att_tk_title').focus() }, 250) })
	$('html').on('click', '.att_tk_save', function () {
		post({ a: 'task_add', title: $('.att_tk_title').val(), note: $('.att_tk_note').val(), who: $('.att_tk_who').val(), rep: $('.att_tk_rep').val(), day: $('.att_tk_day').val(), till: $('.att_tk_till').val() },
			function () { mess('Тапсырма берілді', 'ok'); $('.att_tk_title, .att_tk_note').val(''); tmSet($('.att_tk_till').closest('.att_tm'), ''); close(); ajx('.att_page') })
	})
	$('html').on('click', '.att_tk_x', function () {
		var id = $(this).attr('data-id'), r = $(this).attr('data-rep')
		ask(r ? 'Бұл қайталанатын тапсырма, енді ешбір күні шықпайды. Алып тастаймыз ба?' : 'Тапсырманы алып тастаймыз ба?', function () { post({ a: 'task_del', id: id }, function () { mess('Алынды', 'ok'); ajx('.att_page') }) }, { ok: 'Алып тастау', no: 'Болдырмау', danger: true })
	})
	// AJAX-тан кейін күнтізбе атауына қайта қосу — st_pick.js өзі жасайды (ajx:done)
})
