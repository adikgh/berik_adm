// Келу-кету (team/att.php) мен Тапсырма (team/tasks.php) беттері (2026-12-22)
$(function () {
	function post(d, done) {
		d.csrf = $('.att_page').attr('data-csrf')
		$.ajax({ url: '/team/att_get.php', type: 'POST', data: d, dataType: 'json' })
			.done(function (r) { if (!r || !r.ok) return mess((r && r.err) || 'Қате шықты', 'err'); done(r) })
			.fail(function () { mess('Байланыс қатесі, қайта көріңіз', 'err') })
	}
	function open(c) { $(c).addClass('pop_bl_act'); $('#html').addClass('ovr_h') }
	function close() { $('.att_pop').removeClass('pop_bl_act'); $('#html').removeClass('ovr_h') }
	$('html').on('click', '.att_close', close)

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

	// ---------- орындар ----------
	var map, mk, circ, cur = {}
	function rad() { return +$('.att_r').val() }
	function put(la, lo, fly) {
		cur.lat = la; cur.lon = lo
		if (!mk) {
			mk = L.marker([la, lo], { draggable: true }).addTo(map).on('drag', function (e) { cur.lat = e.latlng.lat; cur.lon = e.latlng.lng; circ.setLatLng(e.latlng) })
			circ = L.circle([la, lo], { radius: rad(), color: '#0EA768', weight: 2, fillOpacity: .15 }).addTo(map)
		} else { mk.setLatLng([la, lo]); circ.setLatLng([la, lo]) }
		if (fly) map.setView([la, lo], 17)
	}
	function mapOn() {
		if (map) return
		L.Icon.Default.imagePath = '/assets/pl/leaflet/images/'
		map = L.map($('.att_map')[0]).setView([48, 67], 4)
		L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map)
		map.on('click', function (e) { put(e.latlng.lat, e.latlng.lng) })
	}
	function plEdit(p) {
		cur = p ? $.extend({}, p) : {}
		$('.att_pl_i').removeClass('att_pl_on')
		$('.att_pl_i').filter(function () { return p ? (JSON.parse($(this).attr('data-p') || '{}').id == p.id) : $(this).hasClass('att_pl_new') }).addClass('att_pl_on')
		$('.att_pl_name').val(cur.name || ''); $('.att_pl_link').val('')
		$('.att_r').val(cur.radius || 100).trigger('input')
		$('.att_pl_del').toggle(!!cur.id)
		if (mk) { mk.remove(); circ.remove(); mk = circ = null }
		map.invalidateSize()
		if (cur.id) put(cur.lat, cur.lon, true)
		else { var f = $('.att_pl_i[data-p]').first().attr('data-p'); if (f) { f = JSON.parse(f); map.setView([f.lat, f.lon], 15) } else map.setView([48, 67], 4) }
	}
	$('html').on('click', '.att_pl_open', function () { open('.att_pl_pop'); setTimeout(function () { mapOn(); var f = $('.att_pl_i[data-p]').first().attr('data-p'); plEdit(f ? JSON.parse(f) : null) }, 250) })
	$('html').on('click', '.att_pl_i', function () { var p = $(this).attr('data-p'); plEdit(p ? JSON.parse(p) : null) })
	$('html').on('input', '.att_r', function () { $('.att_r_t').text(rad() + ' м'); if (circ) circ.setRadius(rad()) })
	// координат: «42.34, 69.59» (ендік, бойлық); 2GIS сілтемесінде керісінше — бойлық, ендік
	$('html').on('input', '.att_pl_link', function () {
		var v = decodeURIComponent($(this).val().replace(/%(?![0-9a-f]{2})/gi, '')).trim(), n = '(-?\\d{1,3}\\.\\d{3,})', m, g = /2gis/i.test(v)
		if (g) { m = v.match(new RegExp('/geo/\\d+/' + n + ',' + n)) || v.match(new RegExp('[?&]m=' + n + ',' + n)) || v.match(new RegExp(n + '[,/]' + n)); if (m) put(+m[2], +m[1], true) }
		else { m = v.match(new RegExp(n + '[,;\\s]+' + n)); if (m && Math.abs(m[1]) <= 90) put(+m[1], +m[2], true) }
		if (g && !m && v.length > 15) mess('Қысқа сілтемеде координат жоқ. Оны браузерде ашып, толық адресін көшіріңіз', 'warn')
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
	$('html').on('click', '.att_cf_save', function () {
		var d = { a: 'cfg', shift: $('.att_cf_shift').prop('checked') ? 1 : '' }
		$('.att_cf_t').each(function () { d['t[' + $(this).attr('data-id') + ']'] = $(this).val() })
		post(d, function () { mess('Сақталды'); close(); ajx('.att_page') })
	})

	// ---------- тапсырма ----------
	$('html').on('click', '.att_tk_open', function () { open('.att_tk_pop'); setTimeout(function () { $('.att_tk_title').focus() }, 250) })
	$('html').on('click', '.att_tk_save', function () {
		post({ a: 'task_add', title: $('.att_tk_title').val(), note: $('.att_tk_note').val(), who: $('.att_tk_who').val(), rep: $('.att_tk_rep').val(), day: $('.att_tk_day').val(), till: $('.att_tk_till').val() },
			function () { mess('Тапсырма берілді', 'ok'); $('.att_tk_title, .att_tk_note, .att_tk_till').val(''); close(); ajx('.att_page') })
	})
	$('html').on('click', '.att_tk_x', function () {
		var id = $(this).attr('data-id'), r = $(this).attr('data-rep')
		ask(r ? 'Бұл қайталанатын тапсырма, енді ешбір күні шықпайды. Алып тастаймыз ба?' : 'Тапсырманы алып тастаймыз ба?', function () { post({ a: 'task_del', id: id }, function () { mess('Алынды', 'ok'); ajx('.att_page') }) }, { ok: 'Алып тастау', no: 'Болдырмау', danger: true })
	})
	// AJAX-тан кейін күнтізбе атауына қайта қосу — st_pick.js өзі жасайды (ajx:done)
})
