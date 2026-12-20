<? // Қызметкерлер ЗП беттерінің табтары: ЗП жазу | Жұмысшылар | + Жұмысшы қосу ($zp_tab = zp | list | add) ?>
<div class="rnp_seg zp_tabs">
	<a class="rnp_seg_i<?=($zp_tab == 'zp' ? ' rnp_seg_act' : '')?>" href="/zp/"><i class="fal fa-pen"></i> ЗП жазу</a>
	<a class="rnp_seg_i<?=($zp_tab == 'list' ? ' rnp_seg_act' : '')?>" href="/zp/workers.php"><i class="fal fa-users"></i> Жұмысшылар<?=(!empty($zp_cnt) ? ' · '.(int)$zp_cnt : '')?></a>
	<a class="rnp_seg_i<?=($zp_tab == 'add' ? ' rnp_seg_act' : '')?>" href="/zp/worker.php"><i class="fal fa-user-plus"></i> Жұмысшы қосу</a>
</div>
