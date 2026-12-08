// Клиенттер
$(document).on('click', '.cl_save', function () {
	var f = $(this).closest('.cl_form'), btn = $(this);
	btn.addClass('cl_btn_wait');
	$.post('/clients/get.php?client_save', {
		id: f.data('id'),
		name: f.find('.cl_f_name').val(),
		address: f.find('.cl_f_address').val(),
		note: f.find('.cl_f_note').val()
	}, function (r) {
		btn.removeClass('cl_btn_wait');
		if (r == 'yes') { mess('Сақталды'); ajx('.cl_page'); }
		else mess('Қате, қайта көріңіз');
	});
});

$(document).on('click', '.cl_archive', function () {
	var f = $(this).closest('.cl_form'), v = $(this).data('v');
	function go() {
		$.post('/clients/get.php?client_archive', { id: f.data('id'), v: v }, function (r) {
			if (r == 'yes') { mess(v == 1 ? 'Архивке жіберілді' : 'Архивтен шығарылды', 'ok'); ajx('.cl_page'); }
			else mess('Қате, қайта көріңіз');
		});
	}
	if (v == 1) ask('Клиентті архивке жіберу керек пе?<br>Деректері өшпейді.', go, { ok: 'Архивке' }); else go();
});


// Тізімді айналдырған сайын 30-дан жүктеу (2026-12-09). Сервер: clients/index.php ?part=K.
// Жүктелген санды адреске (?n=) жазамыз: бет жаңарса, тізім сол күйі қалады.
;(function () {
	var busy = false
	function check() {
		var m = document.querySelector('.cl_lazy')
		if (!m || busy || !m.offsetParent) return
		if (m.getBoundingClientRect().top > window.innerHeight + 600) return
		busy = true
		var next = +m.getAttribute('data-next'), step = +m.getAttribute('data-step') || 30
		var u = new URL(location.href); u.searchParams.delete('n'); u.searchParams.set('part', next)
		fetch(u.pathname + u.search, { credentials: 'same-origin', headers: { 'X-Ajx': '1' } })
			.then(function (r) { return r.text() })
			.then(function (html) {
				if (!m.isConnected) return
				var box = document.createElement('div'); box.innerHTML = html
				var rows = box.querySelectorAll('a.cl_tr')
				for (var i = 0; i < rows.length; i++) m.parentNode.insertBefore(rows[i], m)
				var n = next + step
				if (rows.length < step) m.remove(); else m.setAttribute('data-next', n)
				var w = new URL(location.href); w.searchParams.set('n', n)
				history.replaceState(history.state, '', w.pathname + w.search)
			})
			.catch(function () {})
			.then(function () { busy = false; setTimeout(check, 50) })
	}
	document.addEventListener('scroll', check, true)
	window.addEventListener('resize', check)
	setInterval(check, 800) // блок ajx арқылы ауысса да
})()
