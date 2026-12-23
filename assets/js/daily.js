// Күндік есеп: сан сақталып, блок ауысқанда курсор мен жазылып жатқан сан жоғалмайды (аванстарды қатар жазу үшін)
$(function () {
   var put = window.ajxPut, busy = 0
   if (!put) return
   // ауыстыру кезінде браузер өрістен change жібереді, жартылай жазылған сан сақталып кетпесін
   document.addEventListener('change', function (e) { if (busy) e.stopImmediatePropagation() }, true)
   window.ajxPut = function () {
      var a = $(document.activeElement), on = a.is('.dr_inp'), k = on && a[0].form.elements.k.value, v = on && a.val(), ed = on && v !== a[0].defaultValue
      busy = 1
      try { put.apply(this, arguments) } finally { busy = 0 }
      if (!on) return
      var el = $('.dr_inp').filter(function () { return this.form.elements.k.value === k })[0]
      if (!el) return
      el.focus()
      if (ed) { el.value = v; el._re = 1 } else el.select()
   }
   // қалпына келтірілген мәнге браузер change жібермеуі мүмкін
   $(document).on('change', '.dr_inp', function () { this._re = 0 })
      .on('focusout', '.dr_inp', function () { if (!busy && this._re && this.value !== this.defaultValue) { this._re = 0; this.form.requestSubmit() } })
})
