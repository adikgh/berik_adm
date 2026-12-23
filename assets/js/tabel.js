// Адамның айлық табелі (team/att.php, 2026-12-23): календарь, күнін басса — келген-кеткені. Бастық күн түрін, демалыс кестесін қояды, уақытын түзетеді.
// Дерегі: team/att_get.php a=tabel / tabel_set / fix (team/tabel_lib.php). Программадағы бет те осындай (lib/screens/tabel.dart).
$(function () {
	var R = null, U = 0, D = ''
	var MN = ['Қаңтар', 'Ақпан', 'Наурыз', 'Сәуір', 'Мамыр', 'Маусым', 'Шілде', 'Тамыз', 'Қыркүйек', 'Қазан', 'Қараша', 'Желтоқсан'], WD = ['Дс', 'Сс', 'Ср', 'Бс', 'Жм', 'Сб', 'Жс']
	var ST = { ok: 'Уақытында келді', late: 'Кешікті', shift: 'Сменада белгіленген', miss: 'Келмеді', off: 'Демалыс', vac: 'Отпуск', sick: 'Ауырды', leave: 'Сұранған', now: 'Әлі белгілемеген', next: 'Жұмыс күні', '': 'Белгі жоқ' }
	function e(s) { return $('<i></i>').text(s == null ? '' : s).html() }
	function z(n) { return (n < 10 ? '0' : '') + n }
	function dur(m) { return m < 60 ? m + ' мин' : Math.floor(m / 60) + ' сағ' + (m % 60 ? ' ' + z(m % 60) + ' мин' : '') }
	function tm(c, v) { return '<span class="att_tm"><input type="hidden" class="' + c + '" value="' + v + '"><button type="button" class="att_tm_b' + (v ? ' att_tm_on' : '') + '" data-ph="Қою">' + (v || 'Қою') + '</button></span>' }
	function load(m, more) { attUI.post($.extend({ a: 'tabel', u: U, m: m }, more || {}), function (r) { R = r; draw(); if (more) { mess('Сақталды', 'ok'); ajx('.att_page') } }) }

	function draw() {
		var y = +R.m.substr(0, 4), mo = +R.m.substr(5, 2) - 1, s = R.sum, h = '', i
		$('.tb_name').html(e(R.name) + '<span>' + e(R.role) + '</span>')
		h += '<div class="tb_nav"><button type="button" data-tb-m="-1" aria-label="Алдыңғы ай"><i class="far fa-chevron-left"></i></button><b>' + MN[mo] + ' ' + y + '</b><button type="button" data-tb-m="1" aria-label="Келесі ай"><i class="far fa-chevron-right"></i></button></div>'
		h += '<div class="tb_sum"><div><b>' + s.work + '</b><span>күн жұмыста</span></div><div><b>' + dur(s.min) + '</b><span>жұмыс уақыты</span></div><div class="' + (s.late ? 'att_st_w' : '') + '"><b>' + s.late + '</b><span>рет кешікті' + (s.late ? ', ' + dur(s.late_min) : '') + '</span></div><div class="' + (s.miss ? 'att_st_r' : '') + '"><b>' + s.miss + '</b><span>күн келмеді</span></div></div>'
		h += '<div class="tb_g">' + WD.map(function (x) { return '<span>' + x + '</span>' }).join('')
		for (i = (new Date(y, mo, 1).getDay() + 6) % 7; i > 0; i--) h += '<i></i>'
		R.days.forEach(function (x) { h += '<button type="button" class="tb_d tb_' + (x.st || 'no') + (x.d === R.today ? ' tb_td' : '') + (x.d === D ? ' tb_on' : '') + '" data-tb-d="' + x.d + '" title="' + ST[x.st] + '">' + +x.d.substr(8) + (x.l.length ? '<em>' + x.l[0].in + '</em>' : '') + '</button>' })
		h += '</div><div class="tb_lg">' + ['ok', 'late', 'miss', 'off', 'vac', 'sick', 'leave'].map(function (k) { return '<span class="tb_' + k + '">' + ST[k].replace(' келді', '') + '</span>' }).join('') + '</div>'
		h += '<div class="tb_day">' + day() + '</div>'
		if (R.boss) h += rule()
		$('.tb_c').html(h)
	}
	function day() {
		var x = R.days.filter(function (x) { return x.d === D })[0], h
		if (!x) return '<div class="att_map_h">Күнді бассаңыз, келген-кеткен уақыты шығады.</div>'
		h = '<div class="tb_day_h"><b>' + +D.substr(8) + ' ' + MN[+D.substr(5, 2) - 1].toLowerCase() + '</b><span class="tb_' + (x.st || 'no') + '">' + ST[x.st] + (x.late ? ', ' + dur(x.late) : '') + '</span></div>'
		x.l.forEach(function (s) {
			h += '<div class="tb_s" data-id="' + s.id + '"><b>' + s.in + ' – ' + (s.out || (s.miss ? 'кетуі белгіленбеген' : 'жұмыста')) + '</b><span>' + (s.away_n ? 'сыртта ' + dur(s.away) + ', ' + s.away_n + ' рет' : '') + (s.fix ? ' қолмен түзетілген' : '') + '</span>'
				+ (R.boss ? '<div class="att_fix"><div>Келді ' + tm('tb_in', s.in) + '</div><div>Кетті ' + tm('tb_out', s.out) + '</div><button type="button" class="cl_btn cl_btn_light" data-tb-fix>Түзету</button></div>' : '') + '</div>'
		})
		if (!R.boss) return h
		if (!x.l.length && D <= R.today) h += '<div class="tb_s" data-id="0"><span>Белгілеуді ұмытса, уақытын өзіңіз жазыңыз</span><div class="att_fix"><div>Келді ' + tm('tb_in', '') + '</div><div>Кетті ' + tm('tb_out', '') + '</div><button type="button" class="cl_btn cl_btn_light" data-tb-fix>Қосу</button></div></div>'
		h += '<div class="tb_ch">' + [['', 'Кесте бойынша'], ['work', 'Жұмыс күні'], ['off', 'Демалыс'], ['vac', 'Отпуск'], ['sick', 'Ауырды'], ['leave', 'Сұранған']].map(function (k) { return '<button type="button" data-tb-v="' + k[0] + '"' + (x.set === k[0] ? ' class="tb_ch_on"' : '') + '>' + k[1] + '</button>' }).join('') + '</div>'
		return h
	}
	function rule() {
		var r = R.rule || '', m = r.match(/^w:(\d+)$/), c = r.match(/^c:(\d+)\/(\d+):(.+)$/), w = m ? +m[1] : 0
		var h = '<div class="att_h">Демалыс күндері</div><div class="att_map_h">Апта сайын демалатын күндерін басыңыз не ауысым түрін таңдаңыз. Демалыста кешігу де, келмеу де саналмайды.</div><div class="tb_ch tb_wd">'
		WD.forEach(function (x, i) { h += '<button type="button" data-tb-w="' + (1 << i) + '"' + (w & (1 << i) ? ' class="tb_ch_on"' : '') + '>' + x + '</button>' })
		h += '</div><div class="tb_ch">' + [[2, 2], [1, 1], [3, 3], [5, 2], [6, 1], [1, 3]].map(function (x) { return '<button type="button" data-tb-c="' + x.join('/') + '"' + (c && c[1] == x[0] && c[2] == x[1] ? ' class="tb_ch_on"' : '') + '>' + x.join('/') + '</button>' }).join('') + '</div>'
		if (c) h += '<div class="att_map_h">' + c[1] + ' күн жұмыс, ' + c[2] + ' күн демалыс. Есеп ' + c[3].split('-').reverse().join('.') + ' күнінен басталады: басқа күннен бастау үшін алдымен календардан сол күнді басып, ауысымды қайта таңдаңыз.</div>'
		return h + (r ? '<button type="button" class="cl_btn cl_btn_light" data-tb-c="">Кестені алып тастау</button>' : '')
	}
	$('html').on('click', '.tb_open', function (ev) {
		if (!window.attUI) return
		ev.stopPropagation(); U = $(this).attr('data-u'); D = ''; $('.tb_name').html('&nbsp;'); $('.tb_c').empty(); attUI.open('.tb_pop'); load($(this).attr('data-m'))
	})
	$('html').on('click', '[data-tb-m]', function () { var t = new Date(+R.m.substr(0, 4), +R.m.substr(5, 2) - 1 + +$(this).attr('data-tb-m'), 1); D = ''; load(t.getFullYear() + '-' + z(t.getMonth() + 1)) })
	$('html').on('click', '[data-tb-d]', function () { var d = $(this).attr('data-tb-d'); D = d === D ? '' : d; draw() })
	$('html').on('click', '[data-tb-v]', function () { load(R.m, { a: 'tabel_set', day: D, v: $(this).attr('data-tb-v') }) })
	$('html').on('click', '[data-tb-w]', function () { var m = ((R.rule || '').match(/^w:(\d+)$/) || [0, 0])[1] ^ +$(this).attr('data-tb-w'); if (m == 127) return mess('Аптасына кемі бір жұмыс күні болу керек', 'warn'); load(R.m, { a: 'tabel_set', rule: m ? 'w:' + m : '' }) })
	$('html').on('click', '[data-tb-c]', function () { var v = $(this).attr('data-tb-c'); load(R.m, { a: 'tabel_set', rule: v ? 'c:' + v + ':' + (D || R.today) : '' }) })
	$('html').on('click', '[data-tb-fix]', function () { var s = $(this).closest('.tb_s'); attUI.post({ a: 'fix', id: s.attr('data-id'), u: U, day: D, in: s.find('.tb_in').val(), out: s.find('.tb_out').val() }, function () { load(R.m); mess('Сақталды', 'ok'); ajx('.att_page') }) })
})
