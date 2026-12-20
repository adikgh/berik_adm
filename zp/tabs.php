<? // Қызметкерлер беттерінің табтары (user 2026-12-20): Смена | ЗП | Жұмысшылар, сосын батырмалар (Жалақы берілді, WhatsApp тізімі)
	$zp_tab = $zp_tab ?? 'shift'; ?>
<div class="zp_top">
	<div class="rnp_seg zp_tabs">
		<a class="rnp_seg_i<?=($zp_tab == 'shift' ? ' rnp_seg_act' : '')?>" href="/zp/"><i class="fal fa-calendar-check"></i> Смена</a>
		<a class="rnp_seg_i<?=($zp_tab == 'zp' ? ' rnp_seg_act' : '')?>" href="/zp/?t=zp"><i class="fal fa-wallet"></i> ЗП</a>
		<a class="rnp_seg_i<?=($zp_tab == 'team' ? ' rnp_seg_act' : '')?>" href="/team/"><i class="fal fa-users"></i> Жұмысшылар<?=(!empty($zp_cnt) ? ' · '.(int)$zp_cnt : '')?></a>
	</div>
	<? if (!empty($zp_btns)): ?>
		<button type="button" class="cl_btn cl_btn_light zp_md_open" data-md="zp_md_pay"><i class="fal fa-hand-holding-usd"></i> Жалақы берілді</button>
		<button type="button" class="cl_btn cl_btn_light zp_md_open" data-md="zp_md_wa"><i class="fal fa-paste"></i> WhatsApp тізімі</button>
	<? endif ?>
</div>
