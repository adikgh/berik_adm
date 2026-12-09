// start jquery
$(document).ready(function() {

	// btn_return_sn
	$(document).on('click', '.btn_return_sn', function () {
		btn = $(this)
      $.ajax({
         url: "/orders/get.php?return_sn",
         type: "POST",
         dataType: "html",
         data: ({ id: btn.data('id'), }),
         success: function(data){ 
            if (data == 'yes') ajxReload(btn);
            console.log(data);
         },
         beforeSend: function(){ },
         error: function(data){ }
      })
	})



	// 
	$(document).on('click', '.on_delete', function () {
		btn = $(this)
      $.ajax({
         url: "/orders/get.php?delete",
         type: "POST",
         dataType: "html",
         data: ({ id: btn.data('id'), }),
         success: function(data){ 
            if (data == 'yes') ajxReload(btn);
            console.log(data);
         },
         beforeSend: function(){ },
         error: function(data){ }
      })
	})


   // 
	$(document).on('change', '.on_staff', function () {
      // id = $(this).children('option:selected').attr('data-id')
		btn = $(this)
      $.ajax({
         url: "/orders/get.php?change_staff",
         type: "POST",
         dataType: "html",
         data: ({ 
            id: btn.children('option:selected').attr('data-id'),
            order_id: btn.attr('data-order-id'),
         }),
         success: function(data){ 
            // if (data == 'yes') location.reload();
            console.log(data);
         },
         beforeSend: function(){ },
         error: function(data){ }
      })
	})


   // 
	$(document).on('change', '.on_status', function () {
		var btn = $(this), opt = btn.children('option:selected'), card = btn.closest('.or_card')
		var kept = opt.attr('data-kept'), need_r = opt.attr('data-refuse') == '1' // Отказ: себебі міндетті, Отказ вне: бізде қалған сома
		var cancel = function(){ ajxReload(btn) }
		var step2 = function(k){
			if (!need_r) return go(k, '')
			or_ask({ kind: 'reason', title: 'Отказ себебі', text: '№' + ($.trim(card.find('.uc_uil2_nmb').first().text()) || '') + ' тапсырысқа отказ қойылады. Себебін жазыңыз.', quick: ['Клиент бас тартты', 'Клиент телефон алмады', 'Мекенжай қате', 'Ұзақ күтті', 'Тағам біткен'], ok: 'Отказ қою' }, function(r){ go(k, r) }, cancel)
		}
		if (kept !== undefined) or_ask({ kind: 'sum', title: 'Бізде қалған сома', text: 'Тапсырыстан бізде қанша ақша қалды?', value: kept, ok: 'Растау' }, function(v){ step2(String(v).replace(/\D/g, '') || '0') }, cancel)
		else step2(undefined)
		function go(k, reason) {
			var c = opt.attr('data-clr'); if (c && card.length) card[0].style.setProperty('--st', c)
			card.addClass('or_busy')
			$.ajax({
				url: "/orders/get.php?change_status",
				type: "POST",
				dataType: "html",
				data: ({ id: opt.attr('data-id'), order_id: btn.attr('data-order-id'), reason: reason, kept: k === undefined ? '' : k }),
				success: function(data){
					if (data == 'yes') ajxReload(btn)
					else { mess(data == 'need_reason' ? 'Отказ себебін жазыңыз' : 'Өзгерту мүмкін болмады'); setTimeout(cancel, 900) }
				},
				error: function(){ mess('Байланыс қатесі'); setTimeout(cancel, 900) }
			})
		}
	})


   // 
	$(document).on('change', '.on_stype', function () {
		btn = $(this)
      $.ajax({
         url: "/orders/get.php?change_type",
         type: "POST",
         dataType: "html",
         data: ({ 
            id: btn.children('option:selected').attr('data-id'),
            order_id: btn.attr('data-order-id'),
         }),
         success: function(data){ 
            if (data == 'yes') ajxReload(btn);
            console.log(data);
         },
         beforeSend: function(){ },
         error: function(data){ }
      })
	})
   
   
   
   // 
	$(document).on('change', '.on_sort_status', function () {
      var val = $(this).children('option:selected').attr('data-id');
      const url = new URL(window.location);
      url.searchParams.set('status', val); 
      ajxUrl(this, url);
	})

   
   // формат (заказ түрі) сүзгісі
	$(document).on('change', '.on_sort_type', function () {
      var val = $(this).children('option:selected').attr('data-id');
      const url = new URL(window.location);
      if (val) url.searchParams.set('type', val); else url.searchParams.delete('type');
      ajxUrl(this, url);
	})


   // 
	$(document).on('change', '.on_sort_staff', function () {
      var val = $(this).children('option:selected').attr('data-id');
      const url = new URL(window.location);
      url.searchParams.set('staff', val); 
      ajxUrl(this, url);
	})





















	$(document).on('click', '.on_print', function () {
      window.open("/orders/" + "order_print.php?" + "&orderID=" + $(this).attr('data-id'), "mywin","width=570,height=570,left=250,top=50");
	})
	// $('.on_print').on('click', function () {

	// })







   // cashbox_pay
	$(document).on('click', '.on_info', function(){
		$('.on_info_block').addClass('pop_bl_act');
		$('#html').addClass('ovr_h');

      $.ajax({
         url: "/orders/info.php",
         type: "POST",
         dataType: "html",
         data: ({ 
            id: $(this).attr('data-id'),
         }),
         success: function(data){
            $('.osigoi').html(data)
         },
         beforeSend: function(){ },
         error: function(data){ }
      })
	})
	$(document).on('click', '.on_info_back', function(){
		$('.on_info_block').removeClass('pop_bl_act');
		$('#html').removeClass('ovr_h');
	})














	// cashbox_pay
	$(document).on('click', '.cashbox_pay', function(){
		$('.cashbox_pay_block').addClass('pop_bl_act');
		$('#html').addClass('ovr_h');
	})
	$(document).on('click', '.cashbox_pay_back', function(){
		$('.cashbox_pay_block').removeClass('pop_bl_act');
		$('#html').removeClass('ovr_h');
	})

   // cashbox_pay
	$(document).on('click', '.cashbox_pay2', function () {
		btn = $(this)
      $.ajax({
         url: "/orders/get.php?cashbox_pay",
         type: "POST",
         dataType: "html",
         data: ({ 
            number: $('.order_number_sel').attr('data-val'),
            total: $('.btype_totol').attr('data-val'),
            delivery: $('.btype_delivery').attr('data-val'),
            qr: $('.btype_qr').attr('data-val'),
            branch: btn.attr('data-branch'),
         }),
         success: function(data){
            if (btn.attr('data-type') == 'check') {
               
            } else {
               if (data == 'yes') { $('.cashbox_pay_block').removeClass('pop_bl_act'); $('#html').removeClass('ovr_h'); mess('Сақталды'); ajxReload(btn) }
               else if (data == 0) mess('Вам необходимо заполнить все поля')
            }
            console.log(data);
         },
         beforeSend: function(){ },
         error: function(data){ }
      })
	})


}) // end jquery

// Тізімді айналдырған сайын 30-дан жүктеу (2026-12-09). Сервер: orders/index.php ?part=K.
// Жүктелген санды адреске (?n=) жазамыз: статус ауысып блок жаңарса, тізім сол күйі қалады.
;(function () {
	var busy = false
	function moreUrl(p) {
		var u = new URL(location.href)
		u.searchParams.delete('n')
		u.searchParams.set('part', p)
		return u.pathname + u.search
	}
	function check() {
		var m = document.querySelector('.or_lazy')
		if (!m || busy || !m.offsetParent) return
		if (m.getBoundingClientRect().top > window.innerHeight + 600) return
		busy = true
		var next = +m.getAttribute('data-next'), step = +m.getAttribute('data-step') || 30
		fetch(moreUrl(next), { credentials: 'same-origin', headers: { 'X-Ajx': '1' } })
			.then(function (r) { return r.text() })
			.then(function (html) {
				if (!m.isConnected) return
				var box = document.createElement('div'); box.innerHTML = html
				var cards = box.querySelectorAll('.or_card')
				for (var i = 0; i < cards.length; i++) { m.parentNode.insertBefore(cards[i], m); if (window.ajxInit) ajxInit(cards[i]); if (window.or_dd) or_dd($(cards[i])) }
				var n = next + step
				if (cards.length < step) m.remove(); else m.setAttribute('data-next', n)
				var u = new URL(location.href); u.searchParams.set('n', n)
				history.replaceState(history.state, '', u.pathname + u.search)
			})
			.catch(function () {})
			.then(function () { busy = false; setTimeout(check, 50) })
	}
	document.addEventListener('scroll', check, true)
	window.addEventListener('resize', check)
	setInterval(check, 800) // блок ajx арқылы ауысса да
})()
