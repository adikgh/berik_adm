<? if (!@$user_id || count($my_companies ?: []) > 1 || ($my_companies && @$user_right['positions_id'] != 2)) return; // Компаниясыз адам не 1 компанияның Директоры: шапкадағы «+ Қосу» басқанда ашылады, жаңа компания ашады (company/add.php), 2026-12-21
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
?>
<style>
.cadd{ position: fixed; inset: 0; z-index: 9990; display: flex; align-items: center; justify-content: center; padding: 16px; visibility: hidden; opacity: 0; transition: opacity .2s, visibility .2s; }
.cadd.cadd_on{ visibility: visible; opacity: 1; }
.cadd .acp_bg{ position: absolute; inset: 0; background: rgba(15,23,20,.45); }
.cadd.cadd_on .acp_c{ transform: none; }
.cadd_ic{ background: #e3f5ec; color: #0EA768; }
@media (max-width: 560px){
	.cadd{ align-items: flex-end; padding: 0; }
	.cadd .acp_c{ max-width: none; border-radius: 18px 18px 0 0; max-height: 92vh; padding-bottom: calc(20px + env(safe-area-inset-bottom)); }
}
</style>
<div class="cadd" data-csrf="<?=$_SESSION['csrf']?>" aria-hidden="true">
	<div class="acp_bg cadd_x"></div>
	<div class="acp_c" role="dialog" aria-modal="true">
		<div class="acp_hd">
			<div class="acp_av cadd_ic"><i class="fal fa-building"></i></div>
			<div class="acp_hd_t"><div class="acp_nm"><?=t::w('New company', 'Жаңа компания')?></div></div>
			<div class="acp_close cadd_x"><i class="fal fa-times"></i></div>
		</div>
		<form class="acp_f cadd_f" autocomplete="off">
			<label><span><?=t::w('Company name', 'Компания атауы')?></span><input type="text" name="name" maxlength="100" required></label>
			<label><span><?=t::w('City', 'Қала')?></span><input type="text" name="city" maxlength="50" required></label>
			<div class="acp_hint"><?=t::w('You will be the director of this company.', 'Сіз осы компанияның директоры боласыз.')?></div>
			<button type="submit" class="acp_btn"><i class="far fa-plus"></i> <?=t::w('Add', 'Қосу')?></button>
		</form>
	</div>
</div>
<script>
(function () {
	var $p = $('.cadd');
	function close() { $p.removeClass('cadd_on').attr('aria-hidden', 'true'); $('#html').removeClass('ovr_h'); }
	$(document).on('click', '.cadd_open', function (e) {
		e.preventDefault(); e.stopPropagation();
		$p.addClass('cadd_on').attr('aria-hidden', 'false'); $('#html').addClass('ovr_h');
		setTimeout(function () { $p.find('input[name=name]').trigger('focus'); }, 50);
	});
	$(document).on('click', '.cadd_x', close);
	$(document).on('keydown', function (e) { if (e.key === 'Escape' && $p.hasClass('cadd_on')) close(); });
	$(document).on('submit', '.cadd_f', function (e) {
		e.preventDefault();
		var btn = this.querySelector('button[type=submit]'), d = new FormData(this);
		d.append('csrf', $p.attr('data-csrf') || '');
		btn.classList.add('acp_wait');
		fetch('/company/add.php', { method: 'POST', body: d })
			.then(function (r) { return r.json(); })
			.catch(function () { return { ok: false, msg: 'Байланыс қатесі, қайта көріңіз' }; })
			.then(function (r) {
				btn.classList.remove('acp_wait');
				if (typeof mess === 'function') mess(r.msg || 'Қате', r.ok ? 'ok' : 'err');
				if (r.ok) location.href = r.go || '/';
			});
	});
})();
</script>
