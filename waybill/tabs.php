<? // Кухня хостында (config/alias.php) тек Накладнойлар мен Ревизия ?>
<div class="wb_bar<?=($wb_tab == 'revision' ? ' wb_bar_rev' : '')?>">
	<div class="wb_tabs">
		<? if (@$user_right['positions_id'] != 9): ?><a class="wb_tab <?=($wb_tab == 'list' ? 'wb_tab_act' : '')?>" href="/waybill/"><i class="fal fa-file-invoice"></i> Накладнойлар</a><? endif ?>
		<? if (empty($ktc) && @$user_right['positions_id'] != 3): // Админ тек накладнойлар тізімін көреді ?>		<a class="wb_tab <?=($wb_tab == 'group' ? 'wb_tab_act' : '')?>" href="/waybill/group.php"><i class="fal fa-layer-group"></i> Топтап</a><? endif ?>
		<? if (empty($ktc) && @$user_right['positions_id'] != 3): ?>		<a class="wb_tab <?=($wb_tab == 'prices' ? 'wb_tab_act' : '')?>" href="/waybill/prices.php"><i class="fal fa-chart-line"></i> Бағалар</a><? endif ?>
		<? if (empty($ktc) && @$user_right['positions_id'] != 3): ?>		<a class="wb_tab <?=($wb_tab == 'suppliers' ? 'wb_tab_act' : '')?>" href="/waybill/suppliers.php"><i class="fal fa-truck"></i> Жеткізушілер</a><? endif ?>
		<? if (empty($ktc) && @$user_right['positions_id'] != 3): ?>		<a class="wb_tab <?=($wb_tab == 'stock' ? 'wb_tab_act' : '')?>" href="/waybill/stock.php"><i class="fal fa-boxes-alt"></i> Шикізат қалдығы</a><? endif ?>
		<? if (!empty($ktc) || @$user_right['positions_id'] != 3): ?><a class="wb_tab <?=($wb_tab == 'revision' ? 'wb_tab_act' : '')?>" href="/waybill/revision.php"><i class="fal fa-clipboard-list-check"></i> Ревизия</a><? endif ?>
	</div>
	<div class="wb_bar_btns">
		<? if (@$user_right['positions_id'] != 9): ?><a class="wb_btn wb_btn_light" href="/waybill/item.php?import=1"><i class="fal fa-file-import"></i> Файлдан жүктеу</a><? endif ?>
		<? if (@$user_right['positions_id'] != 9): ?><a class="wb_btn <?=(!empty($qa_on) ? 'wb_btn_light' : 'wb_btn_green')?>" href="/waybill/item.php"><i class="fal fa-plus"></i> Жаңа накладной</a><? endif ?>
		<? if (!empty($qa_on)): // «+ Қосу» ▸ Накладной терезесі (assets/js/qa_pop.js) ?><a class="wb_btn <?=(!empty($wb_new_rev) ? 'wb_btn_light' : 'wb_btn_green')?> qa_btn" data-qa="wb" href="#"><i class="fal fa-camera"></i> Фотоға түсіру</a><? endif ?>
		<? if (!empty($wb_new_rev)): // Ревизиялар тізімі (revision.php): басты батырма осы қатарда ?>
			<form method="post" action="/waybill/revision.php" data-ajx=".wb_page">
				<input type="hidden" name="csrf" value="<?=wb::h($_SESSION['wb_csrf'])?>">
				<button class="wb_btn wb_btn_green" name="create" value="1"><i class="fal fa-clipboard-list-check"></i> Жаңа ревизия</button>
			</form>
		<? endif ?>
	</div>
</div>
