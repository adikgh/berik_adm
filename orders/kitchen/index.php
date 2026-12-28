<? include "../../config/core.php";
	// Кухня экраны: тапсырыстар кезегі (Жаңа → Дайындалуда → Дайын). Бұрынғы Кухня сайтынан (ktc) көшті.
	// Кухня хостында (ktc.* / ktcb.*) басты бет, админде де ашылады: /orders/kitchen/. Әрекеттер: get.php.
	if (!$user_id) { header('location: /'); exit(); }

	require __DIR__.'/list.php'; // $sort, тапсырыстар, $kt_sig, kt_cards()

	$menu_name = 'kitchen';
	$page_name = t::w('Kitchen', 'Кухня');
	$kt_net = ['kz' => 'Интернет жоқ, жаңа тапсырыс түспей тұр', 'ru' => 'Нет интернета, новые заказы не поступают', 'en' => 'No internet, new orders are not coming in', 'uz' => 'Internet yo‘q, yangi buyurtmalar tushmayapti', 'ky' => 'Интернет жок, жаңы буйрутмалар түшпөй жатат'];
	$kt_net = isset($kt_net[$ui_lang]) ? $kt_net[$ui_lang] : $kt_net['kz'];
	$css = ['dist', 'kitchen'];
	$js = ['dist', 'kitchen'];
?>
<? include "../../block/header.php"; ?>
	<div class="dsp">

	<div class="bp_page kt_page" data-sort="<?=$sort?>" data-sig="<?=$kt_sig?>" data-ids="<?=implode(',', $kt_queue)?>">

		<div class="bp_head">
			<div class="bl_c">
				<div class="bp_head_t">
					<div class="kt_h"><?=$sort == 'queue' ? t::w('In queue', 'Кезекте') : t::w('Ready', 'Дайын')?> <b class="pp_number"><?=$o_cnt?></b></div>
					<div class="bp_tabs kt_tabs"><span class="bp_tabs_sl"></span>
						<a class="bp_tab <?=($sort == 'queue' ? 'bp_tab_act' : '')?>" href="/orders/kitchen/"><?=t::w('In queue', 'Кезекте')?><? if ($sort == 'queue'): ?> <b class="pp_number"><?=$o_cnt?></b><? endif ?></a>
						<a class="bp_tab <?=($sort == 'ready' ? 'bp_tab_act' : '')?>" href="/orders/kitchen/?sort=ready"><?=t::w('Ready', 'Дайын')?><? if ($sort == 'ready'): ?> <b class="pp_number"><?=$o_cnt?></b><? endif ?></a>
					</div>
					<div class="kt_snd on_snd" title="<?=t::h('New order sound', 'Жаңа тапсырыс дыбысы')?>"><i class="far fa-volume-mute"></i></div>
				</div>
			</div>
		</div>

		<div class="bl_c">
			<div class="kt_net"><i class="far fa-exclamation-triangle"></i> <?=htmlspecialchars($kt_net)?></div>
			<div class="uc_u kt_list">
				<? kt_cards() ?>
			</div>
		</div>

	</div>

	<div class="bp_dr bp_hist_sh">
		<div class="bp_dr_bg"></div>
		<div class="bp_dr_c">
			<div class="bp_dr_grab"></div>
			<div class="bp_sh_h"><span><?=t::w('History', 'Тарих')?> <b class="bp_hist_nm"></b></span> <span class="bp_dr_x"><i class="far fa-times"></i></span></div>
			<div class="oh_list"></div>
		</div>
	</div>

	</div>
	<script>
		window.DSP_GET = '/orders/kitchen/get.php?'; // assets/js/dist.js: статус тарихы осы адрестен
		window.KT = { min: <?=json_encode(t::w('min', 'мин'))?>, err: <?=json_encode(t::w('Status changed, page refreshed', 'Статус өзгерді, бет жаңартылды'))?>, net: <?=json_encode($kt_net)?> };
	</script>

<? include "../../block/footer.php"; ?>
