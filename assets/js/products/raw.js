// Тағамдар ▸ Шикізат (products/raw/index.php): стандарттар тізімі, сүзгі, іздеу, сұрыптау, CSV, стандарт / бренд терезесі. Сервер: /products/raw/get.php
(function () {
	var el = document.querySelector('.rw_data'); if (!el) return;
	var O = JSON.parse(el.dataset.o || '{}'), D = O.d || [], T = O.t || {}, HS = !!O.stock;
	var list = document.querySelector('.rw_list'), none = document.querySelector('.rw_none'), more = document.querySelector('.rw_more');
	var pop = document.querySelector('.rw_pop'), pt = pop.querySelector('.rw_pt'), pb = pop.querySelector('.rw_pb');
	var qi = document.querySelector('.rw_q'), so = document.querySelector('.rw_sort');
	var F = 'all', LIM = 30, lim = LIM, open = {};
	var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
	var nf = function (v) { v = +v || 0; return v > 0 && v < 100 && Math.round(v) != v ? v.toFixed(1).replace('.', ',') : Math.round(v).toLocaleString('ru-RU'); };
	var qf = function (v) { v = +v || 0; return (Math.round(v * 1000) / 1000).toLocaleString('ru-RU', { maximumFractionDigits: 3 }); };
	var msg = function (t, k) { if (window.mess) mess(t, k); else alert(t); };
	var lsk = 'rw_sort'; try { if (localStorage[lsk]) so.value = localStorage[lsk]; } catch (e) {}
	D.forEach(function (x) { x.q = (x.n + ' ' + x.v.map(function (v) { return v.n; }).join(' ')).toLowerCase(); });

	function post(a, data) {
		var fd = new FormData(); Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
		return fetch('/products/raw/get.php?a=' + a, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { return t.trim(); }).catch(function () { return 'error'; });
	}
	function res(r, okText) {
		if (r == 'yes') { msg(okText || T.saved); setTimeout(function () { location.reload(); }, 400); return true; }
		msg(r == 'exists' ? T.exists : r == 'name' ? T.enter : r == 'used' ? T.del_used : r == 'hist' ? T.del_hist : T.err, 'warn');
		return false;
	}

	// ── тізім
	function pass(x) {
		if (F == 'used' && !x.us) return false;
		if (F == 'unused' && x.us) return false;
		if (F == 'noprice' && x.p > 0) return false;
		if (F == 'warn' && !x.wr) return false;
		var q = qi.value.trim().toLowerCase();
		return !q || x.q.indexOf(q) > -1;
	}
	function rows() {
		var s = so.value, r = D.filter(pass);
		r.sort(function (a, b) {
			if (s == 'p') return b.p - a.p;
			if (s == 'us') return b.us - a.us;
			if (s == 'st') return b.st - a.st;
			if (s == 'lk') return (b.lk || '').localeCompare(a.lk || '');
			return a.n.localeCompare(b.n, 'ru');
		});
		return r;
	}
	function brandRows(x) {
		return '<div class="rw_brs">' + x.v.map(function (v) {
			return '<div class="rw_br" data-id="' + v.id + '"><span class="rw_c_n">' + esc(v.n) + '<small>1 ' + esc(v.u) + ' = ' + (v.k === null ? '<i class="rw_kw">?</i>' : qf(v.k)) + ' ' + esc(x.u)
				+ ' · ' + (v.us ? esc(T.used.replace('{n}', v.us)) : esc(T.unused)) + '</small></span>'
				+ '<span class="rw_c_p">' + (v.p ? nf(v.p) + ' ₸' : '—') + '</span>'
				+ (HS ? '<span class="rw_c_s">' + (v.st !== null ? qf(v.st) + ' ' + esc(v.u) : '—') + '</span>' : '')
				+ '<span class="rw_c_l">' + (v.d ? (v.w ? '<a href="/waybill/item.php?id=' + v.w + '" target="_blank">' : '') + esc(v.d) + (v.s ? '<small>' + esc(v.s) + '</small>' : '') + (v.w ? '</a>' : '') : '—') + '</span>'
				+ '<span class="rw_c_b"><a class="ctg_b rw_ib" href="/waybill/raw.php?id=' + v.id + '" title="' + esc(T.hist) + '"><i class="fal fa-chart-line"></i></a><button type="button" class="ctg_b rw_ib rw_be" title="' + esc(T.brand) + '"><i class="fal fa-pen"></i></button></span></div>';
		}).join('') + '<button type="button" class="rw_badd"><i class="far fa-plus"></i> ' + esc(T.new_brand) + '</button></div>';
	}
	function draw() {
		var r = rows(), sh = r.slice(0, lim);
		list.innerHTML = sh.map(function (x, i) {
			var o = open[x.id];
			return '<div class="rw_it' + (o ? ' rw_open' : '') + (x.us ? '' : ' rw_un') + '" data-id="' + x.id + '"><div class="rw_row">'
				+ '<span class="rw_c_n"><i class="fal fa-chevron-right rw_chev"></i><span class="rw_nm"><b>' + esc(x.n) + '</b>' + (x.wr ? ' <i class="fal fa-exclamation-triangle rw_w" title="' + esc(T.warn) + '"></i>' : '')
				+ '<small>' + esc(T.brands_n.replace('{n}', x.v.length)) + ' · ' + esc(x.m == 'hand' ? T.hand : T.auto) + ' · ' + (x.us ? esc(T.used.replace('{n}', x.us)) : '<span class="rw_off">' + esc(T.unused) + '</span>') + '</small></span></span>'
				+ '<span class="rw_c_p">' + (x.p > 0 ? '<b>' + nf(x.p) + ' ₸</b><small>/ ' + esc(x.u) + '</small>' : '<m>' + esc(T.nop) + '</m>') + '</span>'
				+ (HS ? '<span class="rw_c_s">' + (x.st ? qf(x.st) + ' ' + esc(x.u) : '—') + '</span>' : '')
				+ '<span class="rw_c_l">' + (x.ld ? esc(x.ld) + (x.ls ? '<small>' + esc(x.ls) + '</small>' : '') : '—') + '</span>'
				+ '<span class="rw_c_b"><button type="button" class="ctg_b rw_ib rw_se" title="' + esc(T.edit) + '"><i class="fal fa-pen"></i></button></span></div>'
				+ (o ? brandRows(x) : '') + '</div>';
		}).join('');
		none.hidden = r.length > 0; more.hidden = r.length <= lim;
	}
	var byId = function (id) { return D.filter(function (x) { return x.id == id; })[0]; };
	list.addEventListener('click', function (e) {
		var it = e.target.closest('.rw_it'); if (!it) return;
		var x = byId(it.dataset.id);
		if (e.target.closest('a')) return;
		if (e.target.closest('.rw_se')) return stdPop(x);
		if (e.target.closest('.rw_badd')) return addPop(x);
		var b = e.target.closest('.rw_br');
		if (b) return brPop(x, x.v.filter(function (v) { return v.id == b.dataset.id; })[0]);
		if (e.target.closest('.rw_row')) { open[x.id] = !open[x.id]; draw(); }
	});
	qi.addEventListener('input', function () { lim = LIM; draw(); });
	so.addEventListener('change', function () { try { localStorage[lsk] = so.value; } catch (e) {} draw(); });
	more.addEventListener('click', function () { lim += LIM; draw(); });
	window.addEventListener('scroll', function () { if (!more.hidden && more.getBoundingClientRect().top < innerHeight + 200) { lim += LIM; draw(); } }, { passive: true });
	document.querySelectorAll('.rw_sc').forEach(function (b) { b.addEventListener('click', function () {
		F = b.dataset.f; lim = LIM; document.querySelectorAll('.rw_sc').forEach(function (o) { o.classList.toggle('rw_f_act', o === b); }); draw();
	}); });
	var qm = location.search.match(/[?&]q=([^&]*)/); if (qm) qi.value = decodeURIComponent(qm[1].replace(/\+/g, ' '));
	draw();

	// ── CSV (Excel ашады): көрініп тұрған сүзгі бойынша, әр бренд бөлек жол
	document.querySelector('.rw_csv').addEventListener('click', function () {
		var L = [[T.std, T.unit, T.price, T.brand, T.k, T.price + ' / ' + T.unit, T.last, T.stock].join(';')];
		var c = function (s) { s = String(s == null ? '' : s); return /[;"\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; };
		var n = function (v) { return v === null || v === '' ? '' : String(v).replace('.', ','); };
		rows().forEach(function (x) { x.v.forEach(function (v) { L.push([c(x.n), x.u, n(x.p), c(v.n), n(v.k), n(v.p), c(v.d + (v.s ? ' ' + v.s : '')), v.st === null ? '' : n(v.st) + ' ' + v.u].join(';')); }); });
		var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\ufeff' + L.join('\r\n')], { type: 'text/csv;charset=utf-8' }));
		a.download = 'shikizat-' + new Date().toISOString().slice(0, 10) + '.csv'; document.body.appendChild(a); a.click(); a.remove();
	});

	// ── терезе
	var show = function (title, html) { pt.textContent = title; pb.innerHTML = html; pop.classList.add('pop_bl_act'); };
	var hide = function () { pop.classList.remove('pop_bl_act'); };
	pop.querySelectorAll('.rw_back').forEach(function (b) { b.addEventListener('click', hide); });
	document.addEventListener('keydown', function (e) { if (e.key == 'Escape' && pop.classList.contains('pop_bl_act')) hide(); });
	pb.addEventListener('keydown', function (e) { if (e.key == 'Enter' && e.target.matches('input:not(.rw_mi)')) { e.preventDefault(); var b = pb.querySelector('.rw_ok'); if (b && !b.disabled) b.click(); } });
	var seg = function (cls, items, act) { return '<div class="rw_sg ' + cls + '">' + items.map(function (it) { return '<button type="button" class="rw_sg_i' + (it[0] == act ? ' rw_sg_on' : '') + '" data-v="' + esc(it[0]) + '">' + esc(it[1]) + '</button>'; }).join('') + '</div>'; };
	var segVal = function (g) { var b = g && g.querySelector('.rw_sg_on'); return b ? b.dataset.v : ''; };
	pb.addEventListener('click', function (e) { var b = e.target.closest('.rw_sg_i'); if (!b) return; b.parentNode.querySelectorAll('.rw_sg_i').forEach(function (o) { o.classList.toggle('rw_sg_on', o === b); }); b.parentNode.dispatchEvent(new Event('change')); });
	var fld = function (label, inner) { return '<div class="form_im rw_fl"><div class="form_span">' + esc(label) + ':</div>' + inner + '</div>'; };
	var inp = function (cls, val, ph, mode) { return '<input type="text" class="form_txt ' + cls + '" value="' + esc(val == null ? '' : val) + '"' + (ph ? ' placeholder="' + esc(ph) + '"' : '') + (mode ? ' inputmode="' + mode + '"' : '') + ' autocomplete="off">'; };
	var saveBtn = function (t) { return '<button type="button" class="btn rw_ok"><i class="far fa-check"></i><span>' + esc(t || T.save) + '</span></button>'; };
	var stdList = function (cur, withNew) { return '<select class="form_txt rw_std">' + (withNew ? '<option value="0">' + esc(T.std_new) + '</option>' : '') + D.slice().sort(function (a, b) { return a.n.localeCompare(b.n, 'ru'); }).map(function (o) { return '<option value="' + o.id + '"' + (o.id == cur ? ' selected' : '') + '>' + esc(o.n) + ' (' + esc(o.u) + ')</option>'; }).join('') + '</select>'; };
	var dn = function (v) { return v === null || v === undefined || v === '' ? '' : String(+v).replace('.', ','); };

	// стандарт: атауы, өлшемі, баға режимі, брендтер k-сымен, бөлу, басқа стандартты қосу, жою
	function stdPop(x) {
		var others = D.filter(function (o) { return o.id != x.id; });
		show(T.edit, '<div class="form_c">'
			+ fld(T.name, inp('rw_n', x.n))
			+ fld(T.unit, seg('rw_u', (O.units || ['кг', 'л', 'шт']).map(function (u) { return [u, u]; }), x.u))
			+ fld(T.price, seg('rw_m', [['auto', T.auto], ['hand', T.hand]], x.m == 'hand' ? 'hand' : 'auto')
				+ '<div class="rw_pa"' + (x.m == 'hand' ? ' hidden' : '') + '><b>' + nf(x.a) + ' ₸</b> / <span class="rw_uu">' + esc(x.u) + '</span><small>' + esc(x.nw ? T.auto_w.replace('{f}', x.f).replace('{t}', x.t).replace('{n}', x.nw) : T.auto_n) + '</small></div>'
				+ '<div class="rw_ph rw_pw"' + (x.m == 'hand' ? '' : ' hidden') + '>' + inp('rw_h', x.h || '', '0', 'decimal') + '<span class="rw_sfx">₸ / <span class="rw_uu">' + esc(x.u) + '</span></span></div>')
			+ '<p class="rw_hint">' + esc(T.hint) + '</p>'
			+ '<div class="rw_bh">' + esc(T.brands) + ' <span>' + x.v.length + '</span></div>'
			+ '<div class="rw_bl">' + x.v.map(function (v) {
				return '<div class="rw_bi" data-id="' + v.id + '"><div class="rw_bi_n">' + esc(v.n) + '<small>' + (v.d ? esc(T.last) + ': ' + esc(v.d) + (v.s ? ', ' + esc(v.s) : '') : '') + (v.p ? ' · ' + nf(v.p) + ' ₸/' + esc(x.u) : '') + '</small></div>'
					+ '<div class="rw_bi_k">1 ' + esc(v.u) + ' = <input class="rw_kv' + (v.k === null ? ' rw_kw' : '') + '" inputmode="decimal" value="' + dn(v.k) + '"' + (v.k === 1 && !v.ks ? ' data-auto="1"' : '') + '> <span class="rw_uu">' + esc(x.u) + '</span></div>'
					+ (x.v.length > 1 ? '<button type="button" class="rw_sp" title="' + esc(T.split) + '"><i class="fal fa-unlink"></i></button>' : '') + '</div>';
			}).join('') + '</div><p class="rw_hint">' + esc(T.k_h) + '</p>'
			+ (others.length ? '<div class="rw_mg"><input class="form_txt rw_mi" list="rw_dl" placeholder="' + esc(T.merge) + '"><datalist id="rw_dl">' + others.map(function (o) { return '<option value="' + esc(o.n) + '">'; }).join('') + '</datalist><button type="button" class="rw_mb"><i class="far fa-plus"></i> ' + esc(T.add_b) + '</button></div>' : '')
			+ '</div><div class="form_c">' + saveBtn() + (x.us ? '' : '<button type="button" class="rw_del"><i class="fal fa-trash-alt"></i> ' + esc(T.del) + '</button>') + '</div>');
		pb.querySelector('.rw_u').addEventListener('change', function () { var u = segVal(this); pb.querySelectorAll('.rw_uu').forEach(function (i) { i.textContent = u; }); });
		pb.querySelector('.rw_m').addEventListener('change', function () { var h = segVal(this) == 'hand'; pb.querySelector('.rw_pa').hidden = h; pb.querySelector('.rw_ph').hidden = !h; if (h) pb.querySelector('.rw_h').focus(); });
		pb.querySelector('.rw_ok').onclick = function () {
			var mode = segVal(pb.querySelector('.rw_m')), hand = pb.querySelector('.rw_h').value, ks = {};
			if (!pb.querySelector('.rw_n').value.trim()) { msg(T.enter, 'warn'); return; }
			if (mode == 'hand' && !(parseFloat(hand.replace(',', '.')) > 0)) { msg(T.err, 'warn'); pb.querySelector('.rw_h').focus(); return; }
			pb.querySelectorAll('.rw_bi').forEach(function (b) { var i = b.querySelector('.rw_kv'); if (!i.dataset.auto || i.value.replace(',', '.') != '1') ks[b.dataset.id] = i.value; });
			this.disabled = true; var me = this;
			post('std_save', { id: x.id, name: pb.querySelector('.rw_n').value, unit: segVal(pb.querySelector('.rw_u')), mode: mode, hand: hand, ks: JSON.stringify(ks) }).then(function (r) { if (!res(r)) me.disabled = false; });
		};
		pb.querySelectorAll('.rw_sp').forEach(function (b) { b.onclick = function () { b.disabled = true; post('std_split', { raw: b.closest('.rw_bi').dataset.id }).then(function (r) { if (!res(r)) b.disabled = false; }); }; });
		var mb = pb.querySelector('.rw_mb');
		if (mb) mb.onclick = function () {
			var v = pb.querySelector('.rw_mi').value.trim().toLowerCase(), o = others.filter(function (o) { return o.n.trim().toLowerCase() == v; })[0];
			if (!o) { msg(T.pick, 'warn'); return; }
			mb.disabled = true; post('std_merge', { id: x.id, from: o.id }).then(function (r) { if (!res(r)) mb.disabled = false; });
		};
		delBtn(function () { return post('std_del', { id: x.id }); });
		setTimeout(function () { pb.querySelector('.rw_n').focus(); }, 50);
	}
	// «Жою» екі басумен
	function delBtn(fn) {
		var d = pb.querySelector('.rw_del'); if (!d) return;
		d.onclick = function () {
			if (!d.dataset.sure) { d.dataset.sure = 1; d.classList.add('rw_del_on'); d.textContent = T.del_ok; return; }
			d.disabled = true; fn().then(function (r) { if (!res(r, T.deleted)) d.disabled = false; });
		};
	}

	// бренд: атауы, өлшемі, бағасы, k, стандарты (жылжыту), баға тарихы, жою
	function brPop(x, v) {
		show(T.brand, '<div class="form_c">'
			+ fld(T.bname, inp('rw_n', v.n))
			+ fld(T.unit, seg('rw_bu', (O.bunits || ['кг', 'г', 'л', 'мл', 'шт']).concat((O.bunits || []).indexOf(v.u) < 0 ? [v.u] : []).map(function (u) { return [u, u]; }), v.u))
			+ fld(T.price, '<div class="rw_pw">' + inp('rw_p', v.pr ? Math.round(v.pr) : '', '0', 'numeric') + '<span class="rw_sfx">₸ / <span class="rw_bu_t">' + esc(v.u) + '</span></span></div>')
			+ fld(T.std, stdList(x.id))
			+ fld(T.k, '<div class="rw_bi_k rw_bk">1 <span class="rw_bu_t">' + esc(v.u) + '</span> = <input class="rw_kv' + (v.k === null ? ' rw_kw' : '') + '" inputmode="decimal" value="' + dn(v.k) + '"> <span class="rw_su">' + esc(x.u) + '</span></div><p class="rw_hint">' + esc(T.k_h) + '</p>')
			+ '<div class="rw_meta">' + (v.us ? esc(T.used.replace('{n}', v.us)) : esc(T.unused)) + (v.d ? ' · ' + esc(T.last) + ': ' + esc(v.d) + (v.s ? ', ' + esc(v.s) : '') : '')
			+ ' · <a href="/waybill/raw.php?id=' + v.id + '">' + esc(T.hist) + '</a></div>'
			+ '</div><div class="form_c">' + saveBtn() + (v.us ? '' : '<button type="button" class="rw_del"><i class="fal fa-trash-alt"></i> ' + esc(T.del) + '</button>') + '</div>');
		pb.querySelector('.rw_bu').addEventListener('change', function () { var u = segVal(this); pb.querySelectorAll('.rw_bu_t').forEach(function (i) { i.textContent = u; }); });
		pb.querySelector('.rw_std').addEventListener('change', function () { var o = byId(this.value); if (o) pb.querySelector('.rw_su').textContent = o.u; });
		pb.querySelector('.rw_p').addEventListener('input', function () { this.value = this.value.replace(/\D+/g, ''); });
		pb.querySelector('.rw_ok').onclick = function () {
			var n = pb.querySelector('.rw_n').value.trim(); if (!n) { msg(T.enter, 'warn'); return; }
			this.disabled = true; var me = this;
			post('br_save', { id: v.id, name: n, unit: segVal(pb.querySelector('.rw_bu')), price: pb.querySelector('.rw_p').value, k: pb.querySelector('.rw_kv').value, std: pb.querySelector('.rw_std').value }).then(function (r) { if (!res(r)) me.disabled = false; });
		};
		delBtn(function () { return post('br_del', { id: v.id }); });
	}

	// жаңа шикізат: жаңа стандарт (аты бойынша) не бар стандартқа бренд
	function addPop(x) {
		show(x ? T.new_brand : T.add, '<div class="form_c">'
			+ fld(T.name, inp('rw_n', '', x ? x.n + ' …' : ''))
			+ fld(T.std, stdList(x ? x.id : 0, true))
			+ fld(T.unit, '<div class="rw_ua"></div>')
			+ fld(T.price, '<div class="rw_pw">' + inp('rw_p', '', '0', 'numeric') + '<span class="rw_sfx">₸ / <span class="rw_bu_t"></span></span></div>')
			+ '<div class="rw_kf">' + fld(T.k, '<div class="rw_bi_k rw_bk">1 <span class="rw_bu_t"></span> = <input class="rw_kv" inputmode="decimal" value="1"> <span class="rw_su"></span></div><p class="rw_hint">' + esc(T.k_h) + '</p>') + '</div>'
			+ '</div><div class="form_c">' + saveBtn(T.add_b) + '</div>');
		var sel = pb.querySelector('.rw_std');
		var sync = function () {
			var o = byId(sel.value), us = o ? (O.bunits || []) : (O.units || []), cur = o ? o.u : 'кг';
			pb.querySelector('.rw_ua').innerHTML = seg('rw_bu', us.map(function (u) { return [u, u]; }), cur);
			pb.querySelector('.rw_kf').hidden = !o;
			pb.querySelector('.rw_su').textContent = o ? o.u : '';
			pb.querySelectorAll('.rw_bu_t').forEach(function (i) { i.textContent = cur; });
			pb.querySelector('.rw_bu').addEventListener('change', function () { var u = segVal(this); pb.querySelectorAll('.rw_bu_t').forEach(function (i) { i.textContent = u; }); var k = pb.querySelector('.rw_kv'); if (o) k.value = u == o.u ? '1' : (u == 'г' && o.u == 'кг') || (u == 'мл' && o.u == 'л') ? '0,001' : ''; });
		};
		sel.addEventListener('change', sync); sync();
		pb.querySelector('.rw_p').addEventListener('input', function () { this.value = this.value.replace(/\D+/g, ''); });
		pb.querySelector('.rw_ok').onclick = function () {
			var n = pb.querySelector('.rw_n').value.trim(); if (!n) { msg(T.enter, 'warn'); pb.querySelector('.rw_n').focus(); return; }
			this.disabled = true; var me = this;
			post('br_add', { std: sel.value, name: n, unit: segVal(pb.querySelector('.rw_bu')), price: pb.querySelector('.rw_p').value, k: pb.querySelector('.rw_kv').value }).then(function (r) { if (!res(r, T.added)) me.disabled = false; });
		};
		setTimeout(function () { pb.querySelector('.rw_n').focus(); }, 50);
	}
	document.querySelectorAll('.rw_add').forEach(function (b) { b.addEventListener('click', function () { addPop(null); }); });
})();
