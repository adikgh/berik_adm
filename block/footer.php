	<!-- body end -->
	</div>

	<? if ($site_set['footer']): ?>
		<footer class="footer">
			<div class="bl_c">
				<div class="footer_b">
					<div class="footer_bl">© <?=$site['name']?>, 2026</div>
					<div class="footer_br">
						<a href="https://gprog.kz" target="_blank" class="gprog_bl">
							<span>#gprog-та</span>
							<div class="gprog_heart"><i class="fas fa-heart"></i></div>
							<span>жасалған</span>
							<div class="gprog_ab">
								<div class="gprog_lg"><div class="lazy_img" data-src="https://gprog.kz/assets/img/logo/logo.png"></div></div>
								<div class="gprog_h">G prog</div>
								<div class="gprog_p">Кәсіпті басқару, автоматтандыру</div>
							</div>
						</a>
					</div>
				</div>
			</div>
		</footer>
	<? endif ?>

	<!-- main js -->
	<? foreach ($sjs as $i): ?> <script src="/assets/js/<?=$i?>.js?v=<?=$ver?>"></script> <? endforeach ?>
	<? foreach ($js as $i): ?> <script src="/assets/js/<?=$i?>.js?v=<?=$ver?>.<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/js/'.$i.'.js')?>"></script> <? endforeach ?>
	<script>window.ui_lang = <?=json_encode($ui_lang ?? 'kz')?>; window.bw = <?=json_encode(t::all(), JSON_UNESCAPED_UNICODE)?>;</script>
	<script src="/assets/js/berik_admin.js?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/js/berik_admin.js')?>"></script>
	<script src="/assets/js/berik_mobile.js?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/js/berik_mobile.js')?>"></script>
	<script src="/assets/js/theme.js?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/js/theme.js')?>"></script>
	<script src="/assets/js/lg.js?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/js/lg.js')?>"></script>
	<? include __DIR__."/acc_pop.php"; // Аккаунт поп-апы ?>
	<script>/* шапкадағы «+ Қосу» тізімі (block/menu.php) */ $(document).on('click', '.qa_tg', function (e) { e.stopPropagation(); var q = $(this).parent(), i = q.find('.qa_i'); if (i.length == 1) i.trigger('click'); else q.toggleClass('qa_on') }); /* жалғыз болса тізімсіз бірден ашылады (Шеф-повар: Накладной) */ $(document).on('click', function (e) { if (!$(e.target).closest('.head_qa').length) $('.head_qa').removeClass('qa_on') });</script>
	<? if (!empty($qa_on) || in_array('waybill_import', $js)): // накладнойды ЖИ оқу анимациясы (aiWait, fun.js) ?>
		<link rel="stylesheet" href="/assets/css/wb_scan.css?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/css/wb_scan.css')?>">
		<script src="/assets/js/wb_scan.js?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/js/wb_scan.js')?>"></script>
	<? endif ?>
	<? if (!empty($qa_on)): // «+ Қосу» поп-аптары: Расход, Зарплата, Накладной ?>
		<link rel="stylesheet" href="/assets/css/qa_pop.css?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/css/qa_pop.css')?>">
		<script src="/assets/js/qa_pop.js?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/js/qa_pop.js')?>"></script>
	<? endif ?>
	<? include __DIR__."/onboard.php"; // «Жұмысты бастау» виджеті (config/onboard.php) ?>
		
</body>
</html>

	<? include "modal.php"; ?>