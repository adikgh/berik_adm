<? // Қызметкерлер беттерінің табтары (user 2026-12-20): Смена | Келу-кету | Тапсырма | ЗП | Жұмысшылар, сосын батырмалар (WhatsApp тізімі)
	// Келу-кету мен Тапсырма (2026-12-22) — тек негізгі админ хостында (Раздача / Кухня хостында ол беттер жабық)
	$zp_tab = $zp_tab ?? 'shift'; $zp_hx = empty($alias); ?>
<div class="zp_top">
	<div class="rnp_seg zp_tabs">
		<a class="rnp_seg_i<?=($zp_tab == 'shift' ? ' rnp_seg_act' : '')?>" href="/team/zp.php"><i class="fal fa-calendar-check"></i> Смена</a>
		<? if ($zp_hx): ?><a class="rnp_seg_i<?=($zp_tab == 'att' ? ' rnp_seg_act' : '')?>" href="/team/att.php"><i class="fal fa-map-marker-check"></i> Келу-кету</a>
<? if ($zp_tab == 'tasks'): // мәзірден әзірге жасырылды (user 2026-12-23), бет өз сілтемесімен ашылады ?>
		<a class="rnp_seg_i<?=($zp_tab == 'tasks' ? ' rnp_seg_act' : '')?>" href="/team/tasks.php"><i class="fal fa-tasks"></i> Тапсырма</a><? endif ?><? endif ?>
		<? if ($zp_full ?? true): ?><a class="rnp_seg_i<?=($zp_tab == 'zp' ? ' rnp_seg_act' : '')?>" href="/team/zp.php?t=zp"><i class="fal fa-wallet"></i> ЗП</a>
		<a class="rnp_seg_i<?=($zp_tab == 'team' ? ' rnp_seg_act' : '')?>" href="/team/"><i class="fal fa-users"></i> Жұмысшылар<?=(!empty($zp_cnt) ? ' · '.(int)$zp_cnt : '')?></a><? endif ?>
	</div>
	<? if (!empty($zp_btns)): ?>
		<button type="button" class="cl_btn cl_btn_light zp_md_open" data-md="zp_md_wa"><i class="fal fa-paste"></i> WhatsApp тізімі</button>
	<? endif ?>
</div>
