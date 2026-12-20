<? // Қызметкерлер ЗП беттерінің табтары: ЗП жазу | Жұмысшылар (/team/ — бір толық тізім, қосу/өзгерту поп-апы)
	$zp_tab = $zp_tab ?? 'zp'; ?>
<div class="rnp_seg zp_tabs">
	<a class="rnp_seg_i<?=($zp_tab == 'zp' ? ' rnp_seg_act' : '')?>" href="/zp/"><i class="fal fa-pen"></i> ЗП жазу</a>
	<a class="rnp_seg_i" href="/team/"><i class="fal fa-users"></i> Жұмысшылар<?=(!empty($zp_cnt) ? ' · '.(int)$zp_cnt : '')?></a>
</div>
