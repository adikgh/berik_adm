// Шапкадағы «+ Қосу» поп-аптары (block/qa_pop.php), user 2026-12-21: бет ауыспайды, бәрі осы терезеде.
// Расход → opiu/exp_ai.php + opiu/exp.php, Зарплата → team/zp_quick.php, Накладной → waybill/photo.php (фотодан жоба), waybill/check.php (Шеф-повар түгелдейді), waybill/get.php?save (қолмен)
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
	function close() { if (!$p) return; var k = $p.data('kill'); if (k) k(); $p.remove(); $p = null; $('#html').removeClass('ovr_h'); }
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

	// ---------- Файл жіберу ----------
	// Түпнұсқасы өзгеріссіз кетеді. Сервер «тым үлкен» десе ғана 2400px-ке кішірейтіп, қайта жіберіледі.
	function shrink(f) {
		return new Promise(function (ok) {
			if (!/^image\//.test(f.type) && !/\.hei[cf]$/i.test(f.name || '')) return ok(f);
			var u = URL.createObjectURL(f), im = new Image();
			im.onerror = function () { URL.revokeObjectURL(u); ok(f); };
			im.onload = function () {
				var k = Math.min(1, 2400 / Math.max(im.naturalWidth, im.naturalHeight)), c = document.createElement('canvas');
				c.width = Math.round(im.naturalWidth * k); c.height = Math.round(im.naturalHeight * k);
				c.getContext('2d').drawImage(im, 0, 0, c.width, c.height); URL.revokeObjectURL(u);
				c.toBlob(function (b) { ok(b ? new File([b], (f.name || 'photo').replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : f); }, 'image/jpeg', .86);
			};
			im.src = u;
		});
	}
	function send(url, files, data) {
		var go = function (fl) {
			var fd = new FormData(); Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
			fl.forEach(function (f) { fd.append('f[]', f, f.name || 'photo.jpg'); });
			return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { if (r.status === 413) return { ok: 0, err: 'big' }; return r.json(); }).catch(function () { return { ok: 0, msg: 'Байланыс қатесі, қайта көріңіз' }; });
		};
		// HEIC-ті браузер аша алса (iPhone), серверге JPG болып барады: әйтпесе компьютерде де, ЖИ-ге де ашылмайды
		return Promise.all(files.map(function (f) { return /hei[cf]/i.test(f.type + (f.name || '')) ? shrink(f) : f; })).then(function (l) {
			return go(l).then(function (r) { return r.err === 'big' || r.big ? Promise.all(l.map(shrink)).then(go) : r; });
		});
	}
	function errOf(r) { return (r && (r.msg || (r.err && r.err !== 'big' && r.err !== 'file' ? r.err : ''))) || 'Сақталмады, қайта көріңіз'; }
	function picks(el, n) { var a = Array.prototype.slice.call(el.files || [], 0, n || 5); el.value = ''; return a; }
	function thumb(f) { return /^image\//.test(f.type) ? '<img src="' + URL.createObjectURL(f) + '" alt="">' : '<i class="fal fa-file-pdf"></i>'; }

	// ---------- Дауыс ----------
	// Сервер дауысты түсінсе (Gemini кілті салынған) — жазып алып жібереміз, қазақша да таниды. Әйтпесе Chrome-ның өз танығышы;
	// iPhone-ның танығышы қазақша білмейді, сондықтан онда батырма шықпайды. Программаның ескі нұсқасы микрофонға рұқсат сұрай алмайды.
	var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
	var IOS = /iP(hone|ad|od)/.test(navigator.userAgent) || (/Mac/.test(navigator.platform || '') && navigator.maxTouchPoints > 1);
	function micKind(server) {
		if ($('html').hasClass('bp-app') && !/(^|; )bp_mic=1/.test(document.cookie)) return '';
		if (server && window.MediaRecorder && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) return 'rec';
		return SR && !IOS && !$('html').hasClass('bp-app') ? 'sr' : '';
	}
	// cb: on() — жазу басталды, lv(0..1) — дыбыс күші, text(мәтін, соңы ма), audio(blob), end(қате). Қайтарады: {stop, kill}
	function listen(kind, cb) {
		var dead = false;
		if (kind === 'sr') {
			var r = new SR(), last = ''; r.lang = 'kk-KZ'; r.interimResults = true;
			r.onstart = function () { cb.on(); };
			r.onresult = function (e) { var t = ''; for (var i = 0; i < e.results.length; i++) t += e.results[i][0].transcript; last = t; if (!dead) cb.text(t, false); };
			r.onerror = function (e) { if (!dead && e.error !== 'aborted' && e.error !== 'no-speech') { dead = true; cb.end(e.error === 'not-allowed' || e.error === 'service-not-allowed' ? 'Микрофонға рұқсат беріңіз' : 'Дауыс танылмады, жазып көріңіз'); } };
			r.onend = function () { if (dead) return; dead = true; if (last.trim()) cb.text(last.trim(), true); else cb.end('Сөз естілмеді'); };
			r.start();
			return { stop: function () { r.stop(); }, kill: function () { dead = true; r.abort(); } };
		}
		var rec = null, st = null, ac = null, tm = 0, max = 0, chunks = [], want = false;
		var off = function () { clearInterval(tm); clearTimeout(max); if (st) st.getTracks().forEach(function (t) { t.stop(); }); if (ac) ac.close().catch(function () {}); st = ac = null; };
		navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } }).then(function (s) {
			st = s; if (dead || want) { off(); if (!dead) { dead = true; cb.end(''); } return; }
			var mt = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg'].filter(function (m) { return MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(m); })[0];
			rec = new MediaRecorder(s, mt ? { mimeType: mt, audioBitsPerSecond: 32000 } : {});
			rec.ondataavailable = function (e) { if (e.data && e.data.size) chunks.push(e.data); };
			rec.onstop = function () { off(); if (dead) return; dead = true; var b = new Blob(chunks, { type: rec.mimeType || mt || 'audio/webm' }); if (b.size < 800) cb.end('Сөз естілмеді'); else cb.audio(b); };
			rec.start(); cb.on();
			max = setTimeout(function () { if (rec.state !== 'inactive') rec.stop(); }, 30000);
			// айтып болып 1.8 секунд тынышталса, өзі тоқтайды: қайта басудың керегі жоқ
			try {
				ac = new (window.AudioContext || window.webkitAudioContext)(); var an = ac.createAnalyser(), buf; an.fftSize = 512; buf = new Uint8Array(an.fftSize); ac.createMediaStreamSource(s).connect(an);
				var said = 0, quiet = Date.now(), base = .02;
				tm = setInterval(function () {
					an.getByteTimeDomainData(buf); var x = 0; for (var i = 0; i < buf.length; i++) { var d = (buf[i] - 128) / 128; x += d * d; } x = Math.sqrt(x / buf.length);
					cb.lv(Math.min(1, x * 6)); if (x < base) base = Math.max(.006, base * .9 + x * .1);
					if (x > base * 2.2 + .012) { said += 1; quiet = Date.now(); } else if (said > 3 && Date.now() - quiet > 1800 && rec.state !== 'inactive') rec.stop();
				}, 80);
			} catch (e) {}
		}).catch(function (e) { if (dead) return; dead = true; off(); cb.end(e && e.name === 'NotAllowedError' ? 'Микрофонға рұқсат беріңіз' : 'Микрофон ашылмады'); });
		return { stop: function () { want = true; if (rec && rec.state !== 'inactive') rec.stop(); }, kill: function () { dead = true; if (rec && rec.state !== 'inactive') rec.stop(); off(); } };
	}
	var MIC = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11.5a6.5 6.5 0 0 0 13 0M12 18v3"/></svg>';

	// ---------- Расход ----------
	// user 2026-12-23: бір өріс — жазады, айтады не чегін түсіреді, қалғаны өзі толады. Тізімдегі жазбаны басса, түзетіледі.
	// day — қай күнге жазылады (Күндік есепте ашық тұрған күн), бос болса бүгін
	function openExp(day) {
		var b = shell('fa-receipt', 'Расход қосу'), $w = $p;
		get('/opiu/exp.php' + (day ? '?d=' + day : '')).then(function (r) {
			if (!r.ok) { b.html('<div class="qap_empty">' + esc(r.err || 'Қате') + '</div>'); return; }
			var mk = micKind(r.voice), queue = [], ed = null, mic = null;
			b.html(dayToday(r.d, r.d !== r.today)
				+ '<div class="qap_cmp"><textarea class="qap_say" rows="1" maxlength="1000" placeholder="Мысалы: такси 2000, пакет 1500"></textarea><div class="qap_cmpb">'
				+ '<label class="qap_cb" title="Чек фотосы"><input type="file" class="qap_expf" accept="image/*,application/pdf" multiple hidden><i class="fal fa-camera"></i></label>'
				+ (mk ? '<button type="button" class="qap_cb qap_mic" title="Айту">' + MIC + '</button>' : '')
				+ '<button type="button" class="qap_cb qap_send" title="Жазу" disabled><i class="far fa-arrow-up"></i></button></div><div class="qap_cmps"></div></div>'
				+ '<div class="qap_hint qap_exph">' + (mk ? 'Жазыңыз, айтыңыз не чектің фотосын түсіріңіз.' : 'Жазыңыз не чектің фотосын түсіріңіз.') + ' <a class="qap_lnk qap_man">Қолмен толтыру</a></div>'
				+ '<div class="qap_form" hidden></div><div class="qap_list"></div>');
			var $say = b.find('.qap_say'), $form = b.find('.qap_form'), $c = b.find('.qap_cmp'), $st = b.find('.qap_cmps');

			var list = function (x) {
				var s = '<div class="qap_lh"><span>' + (r.d === r.today ? 'Бүгінгі расходтар' : 'Осы күннің расходтары') + '</span><span>' + money(x.sum) + '</span></div>';
				if (!x.items.length) s += '<div class="qap_empty">Әзірге жоқ</div>';
				x.items.forEach(function (i) {
					s += '<div class="qap_li qap_li_e' + (i['new'] ? ' qap_li_n' : '') + '" data-id="' + i.id + '"><div class="qap_li_m"><b>' + esc(i.note || i.cat) + '</b><span>' + esc([i.note ? i.cat : '', i.pay, i.time, i.who].filter(Boolean).join(' · ')) + '</span></div>'
						+ (i.files.length ? '<a class="qap_li_f" href="' + i.files[0].url + '" target="_blank">' + (i.files[0].img ? '<img src="' + i.files[0].url + '" loading="lazy" alt="">' : '<i class="fal fa-file-pdf"></i>') + '</a>' : '')
						+ '<div class="qap_li_s">' + money(i.amount) + '</div><div class="qap_li_d" data-id="' + i.id + '" title="Өшіру"><i class="fal fa-trash-alt"></i></div></div>';
				});
				b.find('.qap_list').html(s).data('items', x.items);
			};
			list(r);

			// Толық форма: қолмен қосу, жазбаны түзету, не ЖИ сенімсіз болғанда санатын таңдату
			var form = function (v, title) {
				ed = v; var g = null, h = '<div class="qap_fh"><b>' + esc(title) + '</b><a class="qap_lnk qap_fx">Жабу</a></div><div class="qap_f"><div class="qap_l">Сома</div><input class="qap_in qap_big qap_sum" inputmode="numeric" placeholder="0" value="' + (v.v || '') + '"></div>'
					+ '<div class="qap_f"><div class="qap_l">Санат</div>';
				r.cats.forEach(function (c) {
					if (c.g !== g) { h += (g === null ? '' : '</div>') + '<div class="qap_g">' + esc(c.g) + '</div><div class="qap_chips qap_cat">'; g = c.g; }
					h += '<div class="qap_chip' + (c.k === v.k ? ' qap_on' : '') + '" data-v="' + c.k + '">' + esc(c.n) + '</div>';
				});
				h += (g === null ? '' : '</div>') + '</div><div class="qap_f"><div class="qap_l">Не үшін</div><input class="qap_in qap_note" maxlength="255" placeholder="Мысалы: газ баллон, пакет, такси" value="' + esc(v.note || '') + '"></div>'
					+ '<div class="qap_f"><div class="qap_l">Төлем</div><div class="qap_chips qap_pay">' + [['cash', 'Қолма-қол'], ['kaspi', 'Kaspi'], ['card', 'Карта'], ['other', 'Басқа']].map(function (p) { return '<div class="qap_chip' + (p[0] === (v.pay || 'cash') ? ' qap_on' : '') + '" data-v="' + p[0] + '">' + p[1] + '</div>'; }).join('') + '</div></div>'
					+ '<div class="qap_btns"><button type="button" class="qap_btn qap_go"><i class="far fa-check"></i> ' + (v.id ? 'Сақтау' : 'Қосу') + '</button></div>';
				$form.html(h).prop('hidden', false); act($form, '.qap_go', 'Сақталуда', v.id ? 'Сақталды' : 'Қосылды');
				$form[0].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
			};
			var hideForm = function () { ed = null; $form.prop('hidden', true).empty(); };
			var next = function () { var q = queue.shift(); if (!q) return hideForm(); form(q, q.v ? (q.k ? 'Тексеріп, растаңыз' : 'Қай санатқа жазайық?') : 'Сомасын жазыңыз'); };

			// жіберу: мәтін, дыбыс не фото → opiu/exp_ai.php
			var wait = function (on, t) { $c.toggleClass('qap_wait', !!on); $say.prop('disabled', !!on); $st.text(on ? t : ''); };
			var got = function (x) {
				wait(false);
				if (!x || !x.ok) { toast(errOf(x)); return false; }
				$say.val(''); grow(); list(x); if (x.n) live();
				queue = (x.ask || []).map(function (a) { a.files = (x.files || []).join(','); return a; });
				if (x.n) toast(x.n > 1 ? x.n + ' расход жазылды' : 'Расход жазылды' + (x.other ? ' (' + dname(x.other) + ')' : ''), 1);
				if (queue.length) next(); else hideForm();
				return true;
			};
			var text = function () {
				var t = $say.val().trim(); if (!t || $c.hasClass('qap_wait')) return;
				wait(true, 'Жазылып жатыр...'); post('/opiu/exp_ai.php', { t: t, d: r.d }).then(got);
			};
			var grow = function () { var e = $say[0]; e.style.height = 'auto'; e.style.height = Math.min(140, e.scrollHeight) + 'px'; b.find('.qap_send').prop('disabled', !$say.val().trim()); };
			b.on('input', '.qap_say', grow);
			b.on('keydown', '.qap_say', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); text(); } });
			b.on('click', '.qap_send', text);
			b.on('change', '.qap_expf', function () {
				var f = picks(this); if (!f.length) return;
				wait(true, 'Чек оқылып жатыр...'); send('/opiu/exp_ai.php', f, { t: $say.val().trim(), d: r.d }).then(got);
			});
			b.on('click', '.qap_mic', function () {
				if (mic) return mic.stop();
				var fin = function () { mic = null; $c.removeClass('qap_rec').css('--lv', 0); };
				$c.addClass('qap_rec'); $st.text('Рұқсат күтіп тұр...');
				mic = listen(mk, {
					on: function () { $st.text('Айтыңыз, тыңдап тұрмын'); },
					lv: function (v) { $c.css('--lv', v.toFixed(2)); },
					text: function (t, end) { if ($p !== $w) return; $say.val(t); grow(); if (end) { fin(); text(); } },
					audio: function (blob) { fin(); if ($p !== $w) return; wait(true, 'Тыңдап жатыр...'); var fd = new FormData(); fd.append('a', blob, 'voice'); fd.append('d', r.d); fetch('/opiu/exp_ai.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (x) { return x.json(); }).catch(function () { return { ok: 0, err: 'Байланыс қатесі, қайта көріңіз' }; }).then(got); },
					end: function (m) { fin(); $st.text(''); if (m) toast(m); }
				});
				$w.data('kill', function () { if (mic) mic.kill(); });
			});

			b.on('click', '.qap_man', function () { if (ed && !ed.id) hideForm(); else form({}, 'Қолмен толтыру'); });
			b.on('click', '.qap_fx', next);
			// бір топта бірнеше chips блогы: таңдау барлық санатта біреу
			b.on('click', '.qap_cat .qap_chip', function () {
				b.find('.qap_cat .qap_chip').not(this).removeClass('qap_on');
				var c = this; if (ed && !ed.id && ed.d && ed.v && !ed.k) setTimeout(function () { $(c).addClass('qap_on'); $form.find('.qap_go').trigger('click'); }, 0); // ЖИ сомасын білген, тек санаты керек еді: таңдаса болды
			});
			b.on('click', '.qap_go', function () {
				var btn = this, d = { k: b.find('.qap_cat .qap_on').attr('data-v') || '', v: num(b.find('.qap_sum').val()), note: b.find('.qap_note').val(), pay: chipVal('.qap_pay'), d: ed.d || r.d, id: ed.id || 0, files: ed.files || '' };
				if (!d.k) return toast('Санатты таңдаңыз');
				if (d.v <= 0) { b.find('.qap_sum').focus(); return toast('Соманы жазыңыз'); }
				if (btn.classList.contains('qap_wait') || btn._b) return; btn._b = 1; busy(btn);
				post('/opiu/exp.php?' + (d.id ? 'edit' : 'add'), d).then(function (x) {
					btn._b = 0; if (!x.ok) { fail(btn); return toast(x.err || 'Қате'); }
					toast(d.id ? 'Сақталды' : 'Расход қосылды, ОПиУ-ға түсті', 1); live();
					if (d.d === r.d) list(x);
					done(btn, function () { if ($p === $w) next(); });
				});
			});
			b.on('click', '.qap_li_f', function (e) { e.stopPropagation(); });
			b.on('click', '.qap_li_e', function () {
				var id = +this.getAttribute('data-id'), i = (b.find('.qap_list').data('items') || []).filter(function (x) { return x.id === id; })[0]; if (!i) return;
				form({ id: id, k: i.k, v: i.amount, note: i.note, pay: i.p }, 'Расходты түзету');
			});
			b.on('click', '.qap_li_d', function (e) {
				e.stopPropagation(); var id = this.getAttribute('data-id');
				ask('Расходты өшіреміз бе?', function () { post('/opiu/exp.php?del', { id: id }).then(function (x) { if (!x.ok) return toast(x.err || 'Қате'); toast('Өшірілді', 1); if (ed && +ed.id === +id) hideForm(); list(x); live(); }); }, { ok: 'Өшіру', danger: true });
			});
			if (!('ontouchstart' in window)) $say.focus();
		});
	}

	// ---------- Зарплата ----------
	function openZp() {
		var b = shell('fa-wallet', 'Зарплата');
		get('/team/zp_quick.php').then(function (r) {
			if (!r.ok) { b.html('<div class="qap_empty">' + esc(r.err || 'Қате') + '</div>'); return; }
			var people = r.people;
			var h = '<div class="qap_seg qap_kind"><div class="qap_chip qap_on" data-v="p">Берілді</div><div class="qap_chip" data-v="a">Аванс</div><div class="qap_chip" data-v="b">Бонус</div><div class="qap_chip" data-v="f">Штраф</div></div>'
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
				people.forEach(function (w) { s += '<div class="qap_chip' + (w.n === cur ? ' qap_on' : '') + '" data-v="' + esc(w.n) + '" data-sum="' + (w.due === null ? w.bal : w.due) + '">' + esc(w.n) + '<em>' + esc(w.pos) + (w.sh ? ' · смена ' + money(w.sh) + (w.due === 0 ? ' (берілген)' : (w.due < w.sh ? ', беретіні ' + money(w.due) : '')) : '') + (w.bal ? ' · қалдық ' + money(w.bal) : '') + '</em></div>'; });
				b.find('.qap_who').html(s);
			};
			var list = function (items) {
				var s = '<div class="qap_lh"><span>Бүгінгі жазбалар</span></div>';
				if (!items.length) s += '<div class="qap_empty">Әзірге жоқ</div>';
				items.forEach(function (i) { s += '<div class="qap_li"><div class="qap_li_m"><b>' + esc(i.n) + '</b><span>' + esc([i.kind, i.note, i.time].filter(Boolean).join(' · ')) + '</span></div><div class="qap_li_s">' + (i.kind === 'Штраф' ? '−' : '') + money(i.amount) + '</div><div class="qap_li_d" data-id="' + i.id + '" title="Өшіру"><i class="fal fa-trash-alt"></i></div></div>'; });
				b.find('.qap_list').html(s);
			};
			who(); list(r.items);
			b.on('click', '.qap_kind .qap_chip', function () {
				var k = this.getAttribute('data-v'), $s = b.find('.qap_sum'); b.find('.qap_why').prop('hidden', k === 'p' || k === 'a');
				if (k !== 'p' && auto && num($s.val()) === auto) { auto = 0; $s.val(''); } // ұсынылған смена сомасы тек «Берілдіге»
			});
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
					toast({ p: 'Берілді деп жазылды', a: 'Аванс жазылды, қалдықтан ұсталды', b: 'Бонус жазылды', f: 'Штраф жазылды' }[d.kind], 1); live();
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
				if (!any && !r.groups.length) s += '<div class="qap_empty">Жұмысшылар тізімі бос. Алдымен «Жұмысшылар» бетінде қосыңыз.</div>';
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
	// user 2026-12-23: «фотосын жүктесін, сақтай салсын, жоба болып өзі сақталсын», қалғанын компьютерде отырғанда түзетеді.
	// Шеф-повар фотодан кейін бірден түгелдеуге өтеді (openChk). Толық форма «Қолмен толтыру» артында (openWbForm).
	function openWb() {
		var b = shell('fa-file-invoice', 'Накладной');
		post('/waybill/quick.php').then(function (r) {
			if (!r.ok) { b.html('<div class="qap_empty">' + esc(r.msg || r.err || 'Қате') + '</div>'); return; }
			var h = '<label class="qap_shot"><input type="file" class="qap_wbf" accept="image/*" capture="environment" hidden><i class="fal fa-camera"></i><b>Фотоға түсіру</b><em>Жоба болып өзі сақталады</em></label>'
				+ '<div class="qap_btns"><label class="qap_btn qap_btn2"><input type="file" class="qap_wbf" accept="image/*,application/pdf" multiple hidden><i class="fal fa-image"></i> Галерея, PDF</label>'
				+ (r.chef ? '' : '<button type="button" class="qap_btn qap_btn2 qap_man"><i class="fal fa-pen"></i> Қолмен толтыру</button>') + '</div><div class="qap_list"></div>';
			b.html(h);
			var s = '<div class="qap_lh"><span>Жобалар</span></div>';
			if (!r.drafts.length) s += '<div class="qap_empty">Жоба жоқ</div>';
			r.drafts.forEach(function (d) {
				var st = d.chk ? (d.dif ? '<u class="qap_red">' + d.dif + ' айырма</u>' : '<u class="qap_grn">Түгелденді</u>') : (r.chef ? '<u class="qap_grn">Түгелдеу</u>' : '');
				s += '<a class="qap_li qap_wbd" data-id="' + d.id + '" href="/waybill/item.php?id=' + d.id + '"><div class="qap_li_m"><b>№' + d.no + (d.sup ? ' · ' + esc(d.sup) : '') + '</b><span>' + esc(d.dt) + ' · ' + (d.n ? d.n + ' тауар' : 'тауары жазылмаған') + '</span></div>' + st + (d.sum ? '<div class="qap_li_s">' + money(d.sum) + '</div>' : '') + '</a>';
			});
			b.find('.qap_list').html(s);
			b.on('click', '.qap_man', openWbForm.bind(null, r));
			b.on('click', '.qap_wbd', function (e) { if (!r.chef) return; e.preventDefault(); openChk(+this.getAttribute('data-id')); });
			b.on('change', '.qap_wbf', function () { var f = picks(this); if (f.length) shots(f, r); });
		});
	}
	// Фотолар таңдалған бойда жүктеледі де, жоба ашылады
	function shots(files, r) {
		var b = shell('fa-file-invoice', 'Накладной'), id = 0, ai = 0, busyN = 0, read = 0, $w = $p;
		b.html('<div class="qap_svd"><div class="qap_svi"><span class="qap_spin"></span><i class="far fa-check"></i></div><b>Сақталып жатыр...</b><em></em></div><div class="qap_ths"></div>'
			+ '<div class="qap_btns qap_svb"><label class="qap_btn qap_btn2"><input type="file" class="qap_more" accept="image/*,application/pdf" multiple hidden><i class="fal fa-camera"></i> Тағы бет</label><button type="button" class="qap_btn qap_ok" disabled>' + (r.chef ? 'Түгелдеу' : 'Дайын') + '</button></div>');
		var set = function (ok, t, s) { b.find('.qap_svd').toggleClass('qap_svok', ok); b.find('.qap_svd > b').text(t); b.find('.qap_svd > em').text(s || ''); b.find('.qap_ok').prop('disabled', !ok); };
		// ЖИ бәрі жүктелген соң бір рет оқиды; терезе жабылса да сервер аяғына дейін толтырады
		var toRead = function () { if (read || !id || !ai || r.chef) return; read = 1; var fd = new FormData(); fd.append('id', id); if (!(navigator.sendBeacon && navigator.sendBeacon('/waybill/photo.php?read', fd))) fetch('/waybill/photo.php?read', { method: 'POST', body: fd, credentials: 'same-origin' }); };
		var up = function (fl) {
			var $n = $(fl.map(function (f) { return '<div class="qap_th qap_wait">' + thumb(f) + '</div>'; }).join('')); b.find('.qap_ths').append($n);
			busyN++; set(false, 'Сақталып жатыр...');
			return send('/waybill/photo.php?new', fl, id ? { id: id } : {}).then(function (x) {
				busyN--; if ($p !== $w) return;
				if (!x || !x.ok) {
					$n.remove(); toast(errOf(x));
					if (id) set(!busyN, 'Жоба сақталды'); else { set(false, 'Сақталмады', 'Фотоны қайта түсіріңіз'); b.find('.qap_svd').addClass('qap_sver'); }
					return;
				}
				$n.removeClass('qap_wait'); b.find('.qap_svd').removeClass('qap_sver'); id = x.id; ai = x.ai;
				$p.find('.qap_t').text('Накладной №' + x.number);
				set(!busyN, 'Жоба сақталды', r.chef ? 'Енді тауарды түгелдеңіз' : (ai ? 'Тауарларын ЖИ өзі жазып қояды, күтпей жаба беріңіз' : 'Тауарларын кейін компьютерде толтырасыз'));
			});
		};
		b.on('change', '.qap_more', function () { var f = picks(this); if (f.length) up(f); });
		b.on('click', '.qap_ok', function () { if (r.chef) return openChk(id, ai); toRead(); mess('Накладной жобаға сақталды', 'ok', $('html').hasClass('bp-app') ? undefined : { act: 'Ашу', href: '/waybill/item.php?id=' + id }); close(); });
		$w.data('kill', toRead); window.addEventListener('pagehide', toRead, { once: true });
		up(files);
	}

	// ---------- Шеф-повар: тауарды түгелдеу ----------
	// user 2026-12-23 «Осы дұрыс»: әр тауарға «Келді»; кем не артық келсе нақты санын жазады, бүлінгенін фотосымен белгілейді. Бағасы көрінбейді.
	function openChk(id, ai) {
		var b = shell('fa-clipboard-list-check', 'Тауарды түгелдеу'), $w = $p, d = null, key = 'wbchk' + id, st = {}, add = [], tries = 0;
		var q = function (v) { return String(Math.round(v * 1000) / 1000); };
		// терезе кездейсоқ жабылса, белгілегені жоғалмасын
		var keep = function () { try { localStorage.setItem(key, JSON.stringify({ st: st, add: add })); } catch (e) {} };
		var load = function () {
			return post('/waybill/check.php?get', { id: id }).then(function (x) {
				if ($p !== $w) return;
				if (!x.ok) { b.html('<div class="qap_empty">' + esc(errOf(x)) + '</div>'); return; }
				d = x; $p.find('.qap_t').html('Накладной №' + x.number + '<em class="qap_td">' + esc(x.sup || 'Тауарды түгелдеу') + '</em>');
				if (!x.items.length && (ai || x.busy) && tries < 60) {
					b.html('<div class="qap_svd"><div class="qap_svi"><span class="qap_spin"></span></div><b>Тауарлар тізімі шығып жатыр...</b><em>Фотодан оқылуда, әдетте 10–60 секунд</em></div>');
					if (ai) { ai = 0; tries = 1; post('/waybill/photo.php?read', { id: id }).then(function (y) { if ($p !== $w) return; tries = 99; if (!y.ok && y.err === 'busy') tries = 1; else if (!y.ok) toast(errOf(y)); load(); }); }
					else { tries++; setTimeout(function () { if ($p === $w) load(); }, 3000); }
					return;
				}
				try { var o = JSON.parse(localStorage.getItem(key) || '{}'); } catch (e) { o = {}; }
				x.items.forEach(function (i) { var s = (o.st || {})[i.id]; st[i.id] = s || (i.fact === null ? null : { f: i.fact, b: i.bad, file: i.file }); });
				add = o.add || []; draw();
			});
		};
		var row = function (i) {
			var s = st[i.id], dif = s && (Math.abs(s.f - i.doc) > .0005 || s.b > 0), sub = i.doc > 0 ? 'Құжатта ' + q(i.doc) + ' ' + esc(i.u) : 'Құжатта жоқ';
			if (dif) sub += ' · <u class="qap_red">' + (s.f > 0 ? 'келгені ' + q(s.f) : 'келмеді') + (s.b > 0 ? ', бүлінгені ' + q(s.b) : '') + '</u>';
			return '<div class="qap_ck' + (s ? (dif ? ' qap_ckd' : ' qap_on') : '') + '" data-id="' + i.id + '"><div class="qap_ckm"><div class="qap_li_m"><b>' + esc(i.n) + '</b><span>' + sub + '</span></div>'
				+ '<button type="button" class="qap_ckx" title="Саны басқа не бүлінген"><i class="fal fa-pen"></i></button><button type="button" class="qap_cky"><i class="far fa-check"></i> Келді</button></div></div>';
		};
		var left = function () { return d.items.filter(function (i) { return !st[i.id]; }).length; };
		var foot = function () { var n = left(); b.find('.qap_ckall').prop('hidden', n < 2);
			var $n = $('<button type="button" class="qap_btn qap_fin"></button>').text(n ? n + ' тауар қалды' : 'Дайын').prop('disabled', !!n || !(d.items.length + add.length));
			if ($n.prop('disabled') === b.find('.qap_fin').prop('disabled') && !n) return; // дайын күйі өзгермесе, қайта салынбайды
			b.find('.qap_fin').replaceWith($n); if (!n) act(b, '.qap_fin', 'Жіберілуде', 'Жіберілді'); };
		var draw = function () {
			var h = '<div class="qap_ths">' + d.files.map(function (f) { return '<a class="qap_th" href="' + f.url + '" target="_blank">' + (f.img ? '<img src="' + f.url + '" alt="">' : '<i class="fal fa-file-pdf"></i>') + '</a>'; }).join('') + '</div>';
			if (d.st === 1) { b.html(h + '<div class="qap_empty">Бұл накладной қабылданып қойған</div>'); return; }
			h += d.items.length ? '<div class="qap_cks">' + d.items.map(row).join('') + '</div>' : '<div class="qap_empty">Тауарлар тізімі шықпады. Келгенін төменде жазыңыз.</div>';
			h += '<div class="qap_adds"></div><button type="button" class="qap_add"><i class="far fa-plus"></i> ' + (d.items.length ? 'Құжатта жоқ тауар келді' : 'Тауар қосу') + '</button>'
				+ '<div class="qap_btns qap_ckb"><button type="button" class="qap_btn qap_btn2 qap_ckall">Қалғаны толық келді</button><button type="button" class="qap_btn qap_fin" disabled></button></div>';
			b.html(h); adds(); foot();
		};
		var adds = function () {
			b.find('.qap_adds').html(add.map(function (a, k) {
				return '<div class="qap_adr" data-k="' + k + '"><input class="qap_in qap_an" placeholder="Тауар атауы" value="' + esc(a.n) + '"><input class="qap_in qap_aq" inputmode="decimal" placeholder="Саны" value="' + esc(a.qty) + '"><select class="qap_in qap_au">' + d.units.map(function (u) { return '<option' + (u === a.u ? ' selected' : '') + '>' + esc(u) + '</option>'; }).join('') + '</select><div class="qap_li_d qap_ax"><i class="fal fa-times"></i></div></div>';
			}).join(''));
		};
		var item = function (el) { var id = +$(el).closest('.qap_ck').attr('data-id'); return d.items.filter(function (i) { return i.id === id; })[0]; };
		var put = function (i) { b.find('.qap_ck[data-id="' + i.id + '"]').replaceWith(row(i)); keep(); foot(); };
		b.on('click', '.qap_cky', function () { var i = item(this), s = st[i.id]; st[i.id] = s && Math.abs(s.f - i.doc) < .0005 && !s.b ? null : { f: i.doc, b: 0, file: 0 }; put(i); });
		b.on('click', '.qap_ckall', function () { d.items.forEach(function (i) { if (!st[i.id]) { st[i.id] = { f: i.doc, b: 0, file: 0 }; b.find('.qap_ck[data-id="' + i.id + '"]').replaceWith(row(i)); } }); keep(); foot(); });
		b.on('click', '.qap_ckx', function () {
			var i = item(this), $r = $(this).closest('.qap_ck'), s = st[i.id] || { f: i.doc, b: 0, file: 0 };
			if ($r.find('.qap_cke').length) return put(i);
			$r.append('<div class="qap_cke"><div class="qap_row2"><div class="qap_f"><div class="qap_l">Нақты келгені, ' + esc(i.u) + '</div><input class="qap_in qap_cf" inputmode="decimal" value="' + q(s.f) + '"></div><div class="qap_f"><div class="qap_l">Соның бүлінгені</div><input class="qap_in qap_cb2" inputmode="decimal" placeholder="0" value="' + (s.b ? q(s.b) : '') + '"></div></div>'
				+ '<div class="qap_btns"><button type="button" class="qap_btn qap_btn2 qap_c0">Келмеді</button><label class="qap_btn qap_btn2 qap_cph' + (s.file ? ' qap_has' : '') + '"><input type="file" accept="image/*" capture="environment" hidden><i class="fal fa-' + (s.file ? 'check' : 'camera') + '"></i> <span>' + (s.file ? 'Фото бар' : 'Бүлінгені') + '</span></label><button type="button" class="qap_btn qap_cok">Болды</button></div></div>');
			$r.data('file', s.file); var f = $r.find('.qap_cf')[0]; f.focus(); f.select(); $r[0].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
		});
		b.on('click', '.qap_c0', function () { var i = item(this); st[i.id] = { f: 0, b: 0, file: 0 }; put(i); });
		b.on('click', '.qap_cok', function () {
			var i = item(this), $r = $(this).closest('.qap_ck'), f = Math.max(0, num($r.find('.qap_cf').val())), x = Math.max(0, num($r.find('.qap_cb2').val()));
			if (x > f) return toast('Бүлінгені келгенінен көп болмайды');
			st[i.id] = { f: f, b: x, file: x ? $r.data('file') || 0 : 0 }; put(i);
		});
		b.on('change', '.qap_cph input', function () {
			var f = picks(this, 1), $l = $(this).closest('.qap_cph'), $r = $l.closest('.qap_ck'), i = item(this); if (!f.length) return;
			$l.addClass('qap_wait');
			send('/waybill/check.php?bad', f, { id: id }).then(function (x) {
				$l.removeClass('qap_wait'); if (!x || !x.ok) return toast(errOf(x));
				$r.data('file', x.file); $l.addClass('qap_has').find('span').text('Фото бар'); $l.find('i').attr('class', 'fal fa-check');
				var $x = $r.find('.qap_cb2'); if (!num($x.val())) $x.focus();
			});
		});
		b.on('click', '.qap_add', function () { add.push({ n: '', qty: '', u: 'кг' }); adds(); b.find('.qap_an').last().focus(); foot(); });
		b.on('click', '.qap_ax', function () { add.splice(+$(this).closest('.qap_adr').attr('data-k'), 1); adds(); keep(); foot(); });
		b.on('input change', '.qap_adr .qap_in', function () { var a = add[+$(this).closest('.qap_adr').attr('data-k')], $r = $(this).closest('.qap_adr'); a.n = $r.find('.qap_an').val(); a.qty = $r.find('.qap_aq').val(); a.u = $r.find('.qap_au').val(); keep(); });
		b.on('click', '.qap_fin', function () {
			var btn = this, x = add.filter(function (a) { return a.n.trim() || a.qty; });
			if (b.find('.qap_cke').length) return toast('Ашық тұрған тауарда «Болды» басыңыз');
			if (x.some(function (a) { return !a.n.trim() || num(a.qty) <= 0; })) return toast('Қосқан тауардың аты мен санын жазыңыз');
			if (!d.items.length && !x.length) return toast('Келген тауарды жазыңыз');
			if (btn._b) return; btn._b = 1; busy(btn);
			post('/waybill/check.php?save', { id: id, items: JSON.stringify(d.items.map(function (i) { var s = st[i.id]; return { id: i.id, fact: s.f, bad: s.b, file: s.file || 0 }; })), add: JSON.stringify(x) }).then(function (r) {
				btn._b = 0; if (!r.ok) { fail(btn); return toast(errOf(r)); }
				try { localStorage.removeItem(key); } catch (e) {}
				done(btn, function () { toast(r.msg, 1); if ($p === $w) close(); });
			});
		});
		load();
	}

	// Толық форма: фотосыз, қолмен толтыру (r — quick.php жауабы)
	function openWbForm(r) {
		var b = shell('fa-file-invoice', 'Жаңа накладной', true);
		(function () {
			var raw = r.raw, byName = {};
			raw.forEach(function (x) { byName[x.n.toLowerCase()] = x; });
			var dl = '<datalist id="qap_raw">' + raw.map(function (x) { return '<option value="' + esc(x.n) + '">'; }).join('') + '</datalist>';
			var units = ['кг', 'г', 'л', 'мл', 'шт', 'уп'];
			var h = ''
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
				+ '<div class="qap_btns"><button type="button" class="qap_btn qap_btn2 qap_save" data-post="0">Жоба сақтау</button>' + (r.post ? '<button type="button" class="qap_btn qap_save" data-post="1"><i class="far fa-check"></i> Қабылдау (склад)</button>' : '') + '</div>';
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
		})();
	}

	$(document).on('click', '[data-qa-exp]', function (e) { e.preventDefault(); openExp(this.getAttribute('data-qa-exp')); });
	$(document).on('click', '.qa_i[data-qa], .qa_btn[data-qa]', function (e) {
		e.preventDefault(); $('.head_qa').removeClass('qa_on'); $('body').removeClass('bm_open'); $('.bm_pop, .acc_menu').removeClass('menu_act');
		({ exp: openExp, sh: openSh, zp: openZp, wb: openWb })[this.getAttribute('data-qa')]();
	});
})();
