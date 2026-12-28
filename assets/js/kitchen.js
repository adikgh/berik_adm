// Кухня экраны (orders/kitchen/): Дайындау / Дайын / Қайтару, күту уақыты, автожаңарту мен дыбыс. Статус тарихы — assets/js/dist.js
// Тізім бетті қайта жүктемей жаңарады: сервер (get.php?queue) белгі өзгергенде ғана дайын карточкаларды береді (list.php), 2026-12-28
;(function () {
	var page = document.querySelector('.kt_page'); if (!page) return
	var list = page.querySelector('.kt_list'), cnt = page.querySelectorAll('.pp_number')
	var EVERY = 5000, EVERY_HID = 15000 // көрініп тұрса 5 с, басқа терезенің артында қалса 15 с
	var sig = page.dataset.sig, sort = page.dataset.sort
	var known = page.dataset.ids ? page.dataset.ids.split(',') : [] // дыбысы шыққан не көрінген тапсырыстар


	// ---------- Күту уақыты: тапсырыс түскеннен бері (15 мин сары, 25 мин қызыл) ----------
	var tick = function () {
		var now = Date.now() / 1000
		list.querySelectorAll('.kt_wait').forEach(function (el) {
			var m = Math.max(0, Math.floor((now - el.dataset.t) / 60))
			el.textContent = m + ' ' + KT.min
			el.classList.toggle('kt_w1', m >= 15 && m < 25)
			el.classList.toggle('kt_w2', m >= 25)
		})
	}


	// ---------- Дыбыс (әдепкіде қосулы, батырмамен өшеді) ----------
	var snd = true, ctx = null
	try { snd = localStorage.getItem('kt_snd') != '0' } catch (e) {}
	var btn = document.querySelector('.on_snd')
	var paint = function () { if (btn) { btn.classList.toggle('kt_snd_on', snd); btn.querySelector('i').className = 'far ' + (snd ? 'fa-volume-up' : 'fa-volume-mute') } }
	var audio = function () {
		try { ctx = ctx || new (window.AudioContext || window.webkitAudioContext)(); if (ctx.state != 'running') ctx.resume() } catch (e) {}
	}
	var beep = function () {
		if (!snd) return
		audio()
		if (!ctx || ctx.state != 'running') return
		;[0, 0.25, 0.5].forEach(function (t) {
			var o = ctx.createOscillator(), g = ctx.createGain()
			o.frequency.value = 880; o.connect(g); g.connect(ctx.destination)
			g.gain.setValueAtTime(0.25, ctx.currentTime + t); g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + t + 0.2)
			o.start(ctx.currentTime + t); o.stop(ctx.currentTime + t + 0.2)
		})
	}
	paint()
	document.addEventListener('click', function () { if (snd) audio() }, true) // браузер дыбысты адам бетті бір рет басқаннан кейін ғана рұқсат етеді
	if (btn) btn.addEventListener('click', function () {
		snd = !snd; paint()
		try { localStorage.setItem('kt_snd', snd ? '1' : '0') } catch (e) {}
		if (snd) { audio(); setTimeout(beep, 50) }
	})


	// ---------- Тізімді жаңарту: тек өзгерген карточкалар ауысады, қалғаны орнында тұрады ----------
	var src = {} // id → сервер берген HTML
	list.querySelectorAll('.kt_card').forEach(function (c) { src[c.dataset.id] = c.outerHTML })
	tick(); setInterval(tick, 20000)

	var render = function (html) {
		var box = document.createElement('div'); box.innerHTML = html
		var now = {}, prev = null
		list.querySelectorAll('.kt_card:not(.kt_out)').forEach(function (c) { now[c.dataset.id] = c })
		list.querySelectorAll('.ds_nr').forEach(function (n) { n.remove() })
		Array.prototype.slice.call(box.children).forEach(function (n) {
			var id = n.dataset.id, old = id && now[id], el = n
			if (id) {
				var h = n.outerHTML
				if (old && src[id] == h) el = old
				else if (old) old.replaceWith(n)
				else n.classList.add('kt_in')
				src[id] = h; delete now[id]
			}
			if (prev ? prev.nextElementSibling != el : list.firstElementChild != el) list.insertBefore(el, prev ? prev.nextElementSibling : list.firstElementChild)
			prev = el
		})
		Object.keys(now).forEach(function (id) {
			var c = now[id]; delete src[id]
			c.classList.add('kt_out'); setTimeout(function () { c.remove() }, 250)
		})
		tick()
	}

	var timer = null, seq = 0, fails = 0
	// Кіру мерзімі біткен не рұқсат жоқ: бетті қайта ашамыз (кіру беті шығады), минутына бір реттен жиі емес
	var reopen = function () {
		try { if (Date.now() - (+sessionStorage.getItem('kt_re') || 0) < 60000) return; sessionStorage.setItem('kt_re', Date.now()) } catch (e) { return }
		location.reload()
	}
	var plan = function () { clearTimeout(timer); timer = setTimeout(check, document.hidden ? EVERY_HID : EVERY) }
	var check = function () {
		clearTimeout(timer)
		var my = ++seq // кейін басталған сұрау бар болса, ескі жауап ескерілмейді
		$.ajax({ url: '/orders/kitchen/get.php?queue', data: { sort: sort, sig: sig }, dataType: 'json', cache: false, timeout: 15000,
			success: function (d) {
				if (my != seq) return
				fails = 0; page.classList.remove('kt_off')
				var ids = d.ids.map(String)
				var fresh = ids.filter(function (id) { return known.indexOf(id) < 0 })
				known = known.concat(fresh)
				if (d.html !== undefined) { sig = d.sig; cnt.forEach(function (c) { c.textContent = d.cnt }); render(d.html) }
				if (fresh.length) beep()
			},
			error: function (x) {
				if (my != seq) return
				if (x.status == 200 || x.status == 403) return reopen()
				if (++fails >= 3) page.classList.add('kt_off') // байланыс жоқ: экранда көрінеді
			},
			complete: function () { if (my == seq) plan() } })
	}
	plan()
	document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); else plan() })
	window.addEventListener('online', check)


	// ---------- Дайындау / Дайын / Қайтару ----------
	var send = function (id, st, b) {
		b.classList.add('kt_busy')
		if (known.indexOf(id) < 0) known.push(id) // қайтарылған тапсырыс «жаңа» болып дыбыс шығармайды
		$.ajax({ url: '/orders/kitchen/get.php?kitchen_status', type: 'POST', dataType: 'html', data: { id: id, st: st },
			success: function (d) { if (d != 'yes') mess(KT.err); check() },
			error: function () { mess(KT.net) },
			complete: function () { b.classList.remove('kt_busy') } })
	}
	document.addEventListener('click', function (e) {
		var b = e.target.closest('.on_kst'); if (!b || b.classList.contains('kt_busy')) return
		var go = function () { send(b.dataset.id, b.dataset.st, b) }
		if (b.dataset.ask) ask(b.dataset.ask, go); else go()
	})
})()
