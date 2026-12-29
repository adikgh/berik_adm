<? if ($site_set['menu']): ?>
	<div class="aheader">
		<div class="bl_c">
			<div class="aheader_c">
				<? // Бөлім ішіндегі бет болса «← Ата бөлім» батырмасы. Бет өзі $page_back бермесе, адрес бойынша (2026-11-20)
					if (empty($page_back)) {
						$pb_self = strtok((string)@$_SERVER['SCRIPT_NAME'], '?');
						$pb_map = [
							'/products/item/index.php' => ['/products/', t::w('Menu: sets and items', 'Мәзір')],
							'/products/import/index.php' => ['/products/', t::w('Menu: sets and items', 'Мәзір')],
							'/products/tpl/index.php' => ['/products/', t::w('Menu: sets and items', 'Мәзір')],
							'/products/archive/index.php' => ['/products/', t::w('Menu: sets and items', 'Мәзір')],
							'/products/add/index.php' => ['/products/', t::w('Menu: sets and items', 'Мәзір')],
							'/waybill/item.php' => ['/waybill/', t::w('Purchases', 'Закуп')],
						];
						if (isset($pb_map[$pb_self])) $page_back = $pb_map[$pb_self];
					}
					$ah_title = isset($page_key) ? t::w($page_key, $page_name) : @$page_name; ?>
				<!-- Бет атауы мәзір қатарында, мәзірмен бір биіктікте (2026-11-20, user) -->
				<div class="aheader_tl">
					<? if (!empty($page_back)): ?><a class="aheader_bk" href="<?=$page_back[0]?>"><i class="far fa-arrow-left"></i><span><?=$page_back[1]?></span></a><? endif ?>
					<? if ($ah_title !== ''): ?><div class="aheader_h"><?=$ah_title?></div><? endif ?>
				</div>
				<!-- <div class="aheader_l">
					<div class="alogo" href="/">
						<div class="alogo_i lazy_logo" data-src="/assets/img/logo/logo.png"></div>
					</div>
				</div> -->
				<div class="aheader_r">
					<? if (count(@$my_companies ?: []) > 1): // компания таңдау: тек 2+ компанияға кіре алатын адамға (config/core.php) ?>
						<div class="head_rk">
							<select name="company" class="on_sort_company" >
								<? // рет company.number бойынша (config/core.php). data-val — norm.js осыны оқиды ?>
								<? foreach ($my_companies as $cid => $cd): ?>
									<? $ccode = htmlspecialchars(ltrim((string)$cd['code'], '#')); ?>
									<option value="<?=$ccode?>" data-val="<?=$ccode?>" data-sub="<?=htmlspecialchars(ucfirst((string)$cd['city']))?>" <?=($company == $cid?'selected':'')?>><?=htmlspecialchars($cd['name'])?></option>
								<? endforeach ?>
							</select>
						</div>
					<? elseif ($qa_l = qa_menu()): // таңдағыш жоқта (компания 1) «+ Қосу»: тез қосу тізімі, таңдаса осы беттің өзінде поп-ап (assets/js/qa_pop.js), user 2026-12-21. Кімге не шығатыны — config/qa.php ?>
						<? $qa_on = 1; $qa_n = [
							'exp' => ['qa_c1', 'fa-hand-holding-usd', t::w('Expense', 'Расход'), t::w('Expense hint', 'Аренда, коммуналка, таргет')],
							'sh' => ['qa_c4', 'fa-calendar-check', t::w('Shift', 'Смена'), t::w('Shift hint', 'Бүгін кім жұмыста')],
							'zp' => ['qa_c2', 'fa-wallet', t::w('Salary', 'Зарплата'), t::w('Salary hint', 'Берілді · Бонус · Штраф')],
							'wb' => ['qa_c3', 'fa-file-invoice', t::w('Waybill', 'Накладной'), t::w('Waybill hint', 'Жеткізушіден келген тауар')],
						]; ?>
						<div class="head_rk head_qa">
							<button type="button" class="head_add qa_tg"><span class="qa_pl"><i class="far fa-plus"></i></span><span><?=t::w('Add', 'Қосу')?></span><? if (count($qa_l) > 1): ?><i class="far fa-angle-down qa_dn"></i><? endif ?></button>
							<div class="qa_dd">
								<div class="qa_hd"><?=t::w('Quick add', 'Жылдам қосу')?></div>
								<? foreach ($qa_l as $qk): $qi = $qa_n[$qk]; ?>
								<a class="qa_i <?=$qi[0]?>" href="#" data-qa="<?=$qk?>"><b class="qa_ic"><i class="fal <?=$qi[1]?>"></i></b><span class="qa_tx"><span class="qa_n"><?=$qi[2]?></span><em><?=$qi[3]?></em></span><i class="far fa-angle-right qa_ar"></i></a>
								<? endforeach ?>
							</div>
						</div>
					<? endif ?>
					<div class="mp_top">
						<div class="mp_topc">

							<? if (@$alias == 'ktc'): // Кухня хосты (config/alias.php): Кезекте, Дайын, Стоп-лист, Накладной, Ревизия. Телефонда алғашқы 3-еуі төменде, қалғаны «Тағы» ішінде
									$km = @$menu_name == 'kitchen' ? (@$_GET['sort'] == 'ready' ? 'ready' : 'queue') : (@$menu_name == 'waybill' && strpos((string)@$_SERVER['SCRIPT_NAME'], 'revision') !== false ? 'revision' : (@$menu_name == 'products' ? 'stop' : @$menu_name)); ?>
								<? // Компьютерде екеуінің орнына бір «Заказы»: Кезекте / Дайын ауыстырғышы беттің өзінде тұр (user 2026-12-29). Телефонның төменгі мәзірі бұрынғыдай .mp_topi екеуін алады, .kt_ord ішіндегіні алмайды (berik_mobile.js)
									$kt_ord = ['kz' => 'Заказы', 'ru' => 'Заказы', 'en' => 'Orders', 'uz' => 'Buyurtmalar', 'ky' => 'Буйрутмалар']; ?>
								<style>.mp_topc .kt_ord{ display: flex; } .mp_topc > .kt_mob{ display: none; }</style>
								<div class="kt_ord"><a class="mp_topi <?=(in_array($km, ['queue', 'ready']) ? 'mp_topi_act' : '')?>" href="/orders/kitchen/"><i class="fal fa-receipt"></i><span><?=$kt_ord[@$ui_lang] ?? $kt_ord['kz']?></span></a></div>
								<a class="mp_topi kt_mob <?=($km == 'queue' ? 'mp_topi_act' : '')?>" href="/orders/kitchen/"><i class="fal fa-fire"></i><span><?=t::w('In queue', 'Кезекте')?></span></a>
								<a class="mp_topi kt_mob <?=($km == 'ready' ? 'mp_topi_act' : '')?>" href="/orders/kitchen/?sort=ready"><i class="fal fa-check-circle"></i><span><?=t::w('Ready', 'Дайын')?></span></a>
								<a class="mp_topi <?=($km == 'stop' ? 'mp_topi_act' : '')?>" href="/products/stop/"><i class="fal fa-ban"></i><span><?=t::w('Stop list', 'Стоп-лист')?></span></a>
								<? if (@$user_right['positions_id'] != 9): // поварға бағалы бет жабық (config/alias.php) ?><a class="mp_topi <?=($km == 'waybill' ? 'mp_topi_act' : '')?>" href="/waybill/"><i class="fal fa-file-invoice"></i><span><?=t::w('Waybills', 'Накладной')?></span></a><? endif ?>
								<a class="mp_topi <?=($km == 'revision' ? 'mp_topi_act' : '')?>" href="/waybill/revision.php"><i class="fal fa-clipboard-list-check"></i><span><?=t::w('Revision', 'Ревизия')?></span></a>
								<? include_once __DIR__.'/../team/lib.php'; // Сменаны белгілей алмайтын поварға батырма шықпайды: бет оны басты бетке қайтарып жіберетін
									if (zpay::shift_can($company, $user_id, @$user_right['positions_id'])): ?><a class="mp_topi <?=(@$menu_name == 'zp' ? 'mp_topi_act' : '')?>" href="/team/zp.php"><i class="fal fa-calendar-check"></i><span><?=t::w('Shift', 'Смена')?></span></a><? endif ?>
							<? elseif (!empty($dist)): // Раздача хосты (config/alias.php): тапсырыс түрлері + Касса. Телефонда алғашқы 3-еуі төменде, қалғаны «Тағы» ішінде ?>
								<? $dm_cd = fun::company($company);
									$dm_types = [
										'delivery' => ['new', 'car', 'fa-car', 'Delivery', 'Жеткізу'],
										'yourself' => ['myself', 'user', 'fa-walking', 'Pickup', 'Өзімен'],
										'service' => ['service', 'service', 'fa-backpack', 'Service', 'Сервис'],
										'coffee' => ['coffee', 'coffee', 'fa-utensils', 'Cafe', 'Кафе'],
									];
									$dm_q = db::query("select nms from retail_orders_type order by number asc");
									while ($dm_t = mysqli_fetch_assoc($dm_q)): $dm = @$dm_types[$dm_t['nms']]; if (!$dm || empty($dm_cd[$dm_t['nms']])) continue; ?>
									<a class="mp_topi <?=(@$dist_menu == $dm[1] ? 'mp_topi_act' : '')?>" href="/orders/dist/?sort=<?=$dm[0]?>"><i class="fal <?=$dm[2]?>"></i><span><?=t::w($dm[3], $dm[4])?></span></a>
								<? endwhile ?>
								<a class="mp_topi <?=($menu_name=='kassa'?'mp_topi_act':'')?>" href="/kassa/?time=<?=$time_sort?>"><i class="fal fa-cash-register"></i><span><?=t::w('Cashbox', 'Касса')?></span></a>
								<a class="mp_topi <?=(@$dist_menu == 'none' ? 'mp_topi_act' : '')?>" href="/orders/dist/?sort=none"><i class="fal fa-ban"></i><span><?=t::w('Refusals', 'Бас тарту')?></span></a>
								<a class="mp_topi <?=(@$menu_name == 'zp' ? 'mp_topi_act' : '')?>" href="/team/zp.php"><i class="fal fa-calendar-check"></i><span><?=t::w('Shift', 'Смена')?></span></a>
								<a class="mp_topi <?=(@$dist_menu == 'acc' ? 'mp_topi_act' : '')?>" href="/orders/dist/acc.php"><i class="fal fa-user"></i><span><?=t::w('Account', 'Аккаунт')?></span></a>
							<? elseif ($user_right['positions_id'] == 3): ?>
								<a class="mp_topi <?=($menu_name=='kassa'?'mp_topi_act':'')?>" href="/kassa/?time=<?=$time_sort?>"><i class="fal fa-cash-register"></i><span><?=t::w('Cashbox', 'Касса')?></span></a>
								<a class="mp_topi <?=(@$menu_name == 'zp' ? 'mp_topi_act' : '')?>" href="/team/zp.php"><i class="fal fa-calendar-check"></i><span><?=t::w('Shift', 'Смена')?></span></a>
								<a class="mp_topi <?=(@$menu_name == 'waybill' ? 'mp_topi_act' : '')?>" href="/waybill/"><i class="fal fa-file-invoice"></i><span><?=t::w('Waybills', 'Накладной')?></span></a>
							<? else: ?>
								<? // Аналитика беттері арасында ауысқанда таңдалған күн мен кезең (Күн/Апта/Ай/Жыл) сақталады
									$an_d = null; $an_p = 'day';
									if (in_array(@$menu_name, ['stats', 'abc']) && !empty($p_start_d) && isset($mode)) { $an_p = ['d' => 'day', 'w' => 'week', 'm' => 'month', 'y' => 'year'][$mode] ?? 'day'; $an_d = $mode == 'd' ? ($dd ?? $p_start_d) : ($mode == 'w' ? ($wd0 ?? $p_start_d) : $p_start_d); }
									elseif (in_array(@$menu_name, ['order_product', 'order_comp', 'order_user']) && isset($period)) { $an_p = $period; $an_d = $time_pick ?? $time_sort; }
									$an_q = 'time='.urlencode($an_d ?: $time_sort).($an_d && $an_p != 'day' ? '&period='.$an_p : '');
									$an_sq = !$an_d ? '' : '?'.($an_p == 'week' ? 'mode=w&w='.$an_d : ($an_p == 'month' ? 'mode=m&m='.substr($an_d, 0, 7) : ($an_p == 'year' ? 'mode=y&y='.substr($an_d, 0, 4) : 'mode=d&d='.$an_d))); ?>
								<? $an_act = in_array($menu_name, ['order_product', 'order_comp', 'order_user', 'stats', 'abc']) || strpos((string)$menu_name, 'client') === 0; ?>
								<!-- Аналитика мен Статистика: компьютерде бір батырма, ішінен екі бет ашылады. Телефондағы төменгі мәзір .mp_topi сілтемелерін бөлек көшіреді. -->
								<div class="mp_dd <?=$an_act?'mp_dd_act':''?>">
									<a class="mp_dd_t" href="/stats/<?=htmlspecialchars($an_sq)?>" tabindex="0"><i class="fal fa-chart-pie"></i><span><?=t::w('Analytics', 'Аналитика')?></span><i class="far fa-angle-down mp_dd_ar"></i></a>
									<div class="mp_dd_c">
										<!-- Статистика негізгі бет: Аналитиканы басқанда осы ашылады -->
										<a class="mp_dd_i <?=($menu_name=='stats'?'mp_dd_i_act':'')?>" href="/stats/<?=htmlspecialchars($an_sq)?>"><i class="fal fa-chart-line"></i><span><?=t::w('Statistics', 'Статистика')?></span></a>
										<div class="mp_dd_sep"></div>
										<a class="mp_dd_i <?=($menu_name=='order_product'?'mp_dd_i_act':'')?>" href="/dashboard/order_product.php?<?=htmlspecialchars($an_q)?>"><i class="fal fa-utensils"></i><span><?=t::w('Dishes', 'Тағамдар')?></span></a>
										<a class="mp_dd_i <?=($menu_name=='order_comp'?'mp_dd_i_act':'')?>" href="/dashboard/order_comp.php?<?=htmlspecialchars($an_q)?>"><i class="fal fa-layer-group"></i><span><?=t::w('Ingredients', 'Құрамы')?></span></a>
										<a class="mp_dd_i <?=($menu_name=='abc'?'mp_dd_i_act':'')?>" href="/abc/<?=htmlspecialchars($an_sq)?>"><i class="fal fa-sort-amount-down"></i><span><?=t::w('ABC analysis', 'ABC анализ')?></span></a>
										<div class="mp_dd_sep"></div>
										<a class="mp_dd_i <?=(strpos((string)$menu_name, 'client') === 0?'mp_dd_i_act':'')?>" href="/clients/"><i class="fal fa-users"></i><span><?=t::w('Clients', 'Клиенттер')?></span></a>
										<a class="mp_dd_i <?=($menu_name=='order_user'?'mp_dd_i_act':'')?>" href="/dashboard/order_user.php?<?=htmlspecialchars($an_q)?>"><i class="fal fa-user-headset"></i><span><?=t::w('Operator', 'Оператор')?></span></a>
									</div>
									<!-- телефондағы төменгі мәзір үшін (компьютерде көрінбейді) -->
									<a class="mp_topi mp_dd_m <?=(in_array($menu_name, ['order_product', 'order_comp', 'order_user', 'abc'])?'mp_topi_act':'')?>" href="/stats/<?=htmlspecialchars($an_sq)?>"><i class="fal fa-chart-pie"></i><span><?=t::w('Analytics', 'Аналитика')?></span></a>
									<a class="mp_topi mp_dd_m <?=($menu_name=='stats'?'mp_topi_act':'')?>" href="/stats/<?=htmlspecialchars($an_sq)?>"><i class="fal fa-chart-line"></i><span><?=t::w('Statistics', 'Статистика')?></span></a>
								</div>
								<style>
									.mp_dd{ position: relative; display: flex; }
									.mp_dd_t{ display: flex; align-items: center; gap: 10px; height: 48px; padding: 0 16px; border-radius: 10px; font-size: 15px; font-weight: 500; color: var(--bp-text2, #545a56); cursor: pointer; user-select: none; transition: .15s; }
									.mp_dd_t i{ font-size: 18px; line-height: 1; color: var(--bp-muted, #767c78); }
									.mp_dd_t .mp_dd_ar{ font-size: 14px; margin-left: -2px; transition: transform .15s; }
									.mp_dd:hover .mp_dd_t, .mp_dd:focus-within .mp_dd_t{ background: var(--bp-pill, #f1f3f0); }
									.mp_dd_act .mp_dd_t, .mp_dd_act:hover .mp_dd_t{ background: #e3f5ec; color: var(--bp-green-ink, #08794b); font-weight: 600; }
									.mp_dd_act .mp_dd_t i{ color: var(--bp-green, #0EA768); }
									.mp_dd:hover .mp_dd_ar, .mp_dd:focus-within .mp_dd_ar{ transform: rotate(180deg); }
									.mp_dd_c{ display: none; position: absolute; top: 100%; left: 0; z-index: 50; min-width: 100%; padding: 4px; background: #fff; border-radius: 14px; box-shadow: var(--bp-pop, 0 8px 24px rgba(0,0,0,.08)); flex-direction: column; gap: 2px; margin-top: 8px; }
									.mp_dd_c::before{ content: ''; position: absolute; left: 0; right: 0; top: -8px; height: 8px; }
									.mp_dd:hover .mp_dd_c, .mp_dd:focus-within .mp_dd_c{ display: flex; }
									.mp_dd_i{ display: flex; align-items: center; gap: 10px; height: 44px; padding: 0 12px; border-radius: 10px; font-size: 15px; font-weight: 500; color: var(--bp-text, #1c1f1d); white-space: nowrap; transition: background-color .15s, color .15s; }
									.mp_dd_i i{ width: 18px; text-align: center; font-size: 17px; color: var(--bp-muted, #767c78); }
									.mp_dd_i:hover{ background: var(--bp-pill, #f1f3f0); }
									.mp_dd_i_act, .mp_dd_i_act:hover{ background: #e3f5ec; color: var(--bp-green-ink, #08794b); font-weight: 600; }
									.mp_dd_i_act i{ color: var(--bp-green, #0EA768); }
									.mp_dd_sep{ height: 1px; margin: 4px 8px; background: var(--bp-line, #e6e8e4); }
									.mp_dd_m{ display: none !important; }
									@media (min-width: 769px){ .an_tabs_m{ display: none; } }
									@media (max-width: 1500px){ .mp_dd_t{ padding: 0 12px; gap: 8px; font-size: 15px; } }
								</style>
								<a class="mp_topi <?=($menu_name=='orders'?'mp_topi_act':'')?>" href="/orders/?time=<?=$time_sort?>"><i class="fal fa-receipt"></i><span><?=t::w('Orders', 'Тапсырыстар')?></span></a>
								<!-- Отчет (бұрын «Касса», user 2026-12-20): компьютерде бір батырма, ішінен Касса, ОПиУ, РНП, ЗП ашылады -->
								<div class="mp_dd <?=(in_array($menu_name, ['kassa', 'daily', 'opiu', 'rnp', 'zp'])?'mp_dd_act':'')?>">
									<a class="mp_dd_t" href="/kassa/?time=<?=$time_sort?>" tabindex="0"><i class="fal fa-poll"></i><span><?=t::w('Reports', 'Отчет')?></span><i class="far fa-angle-down mp_dd_ar"></i></a>
									<div class="mp_dd_c">
										<a class="mp_dd_i <?=($menu_name=='kassa'?'mp_dd_i_act':'')?>" href="/kassa/?time=<?=$time_sort?>"><i class="fal fa-cash-register"></i><span><?=t::w('Cashbox', 'Касса')?></span></a>
										<? if (in_array((int)@$user_right['positions_id'], [1, 2], true)): // жалақы көрінеді: тек Бастық ?><a class="mp_dd_i <?=($menu_name=='daily'?'mp_dd_i_act':'')?>" href="/kassa/daily.php"><i class="fal fa-book"></i><span><?=t::w('Daily report', 'Күндік есеп')?></span></a><? endif ?>

										<div class="mp_dd_sep"></div>
										<a class="mp_dd_i <?=($menu_name=='opiu'?'mp_dd_i_act':'')?>" href="/opiu/"><i class="fal fa-table"></i><span><?=t::w('PnL report', 'ОПиУ')?></span></a>
										<a class="mp_dd_i <?=($menu_name=='rnp'?'mp_dd_i_act':'')?>" href="/rnp/"><i class="fal fa-heartbeat"></i><span><?=t::w('Pulse report', 'РНП')?></span></a>
										<!-- Қызметкерлер ЗП: повар, оператор, админ, маркетолог жалақысы (ОПиУ-мен ортақ), курьер фактімен -->
										<a class="mp_dd_i <?=($menu_name=='zp'?'mp_dd_i_act':'')?>" href="/team/zp.php"><i class="fal fa-wallet"></i><span><?=t::w('Salary', 'Жалақы')?></span></a>
									</div>
									<!-- телефондағы төменгі мәзір үшін -->
									<a class="mp_topi mp_dd_m <?=($menu_name=='kassa'?'mp_topi_act':'')?>" href="/kassa/?time=<?=$time_sort?>"><i class="fal fa-cash-register"></i><span><?=t::w('Cashbox', 'Касса')?></span></a>
									<a class="mp_topi mp_dd_m <?=($menu_name=='opiu'?'mp_topi_act':'')?>" href="/opiu/"><i class="fal fa-table"></i><span><?=t::w('PnL report', 'ОПиУ')?></span></a>
									<a class="mp_topi mp_dd_m <?=($menu_name=='rnp'?'mp_topi_act':'')?>" href="/rnp/"><i class="fal fa-heartbeat"></i><span><?=t::w('Pulse report', 'РНП')?></span></a>
									<a class="mp_topi mp_dd_m <?=($menu_name=='zp'?'mp_topi_act':'')?>" href="/team/zp.php"><i class="fal fa-wallet"></i><span><?=t::w('Salary', 'Жалақы')?></span></a>
								</div>
								<!-- Тағамдар: компьютерде бір батырма, ішінен бөлімдері ашылады (Аналитика сияқты) -->
								<? $pm = @$pod_menu_name;
									// қызыл санауыштар: граммовкасы жоқ сатылған тағам, минустағы шикізат
									if (!class_exists('wb')) @include_once $_SERVER['DOCUMENT_ROOT'].'/waybill/lib.php';
									$wbm = class_exists('wb') ? wb::menu_counts(@$company, @$branch) : ['dish' => 0, 'neg' => 0];
									$wbm_b = function ($n, $t) { return $n ? '<b class="mp_cnt" title="'.$t.'" style="min-width:20px;height:20px;padding:0 6px;border-radius:10px;background:#dc2626;color:#fff;font-size:11px;font-weight:600;display:inline-flex;align-items:center;justify-content:center;line-height:1">'.$n.'</b>' : ''; }; ?>
								<div class="mp_dd <?=(in_array(@$menu_name, ['products', 'qr', 'promo', 'waybill'])?'mp_dd_act':'')?>">
									<a class="mp_dd_t" href="javascript:;" tabindex="0"><i class="fal fa-utensils"></i><span><?=t::w('Dishes', 'Тағамдар')?></span><?=$wbm_b($wbm['dish'] + $wbm['neg'], 'Граммовкасы жоқ сатылған тағам: '.$wbm['dish'].', минустағы шикізат: '.$wbm['neg'])?><i class="far fa-angle-down mp_dd_ar"></i></a>
									<div class="mp_dd_c">
										<? // Тағамдар топтары (user 2026-12-20): мәзір | шикізат пен себес | сату құралдары ?>
										<a class="mp_dd_i <?=($menu_name=='products' && ($pm=='main' || $pm=='item')?'mp_dd_i_act':'')?>" href="/products/"><i class="fal fa-list-ul"></i><span><?=t::w('Menu: sets and items', 'Мәзір')?></span></a>
										<a class="mp_dd_i <?=($menu_name=='products' && $pm=='catalog'?'mp_dd_i_act':'')?>" href="/products/catalog/"><i class="fal fa-folder"></i><span><?=t::w('Catalog', 'Каталог')?></span></a>
										<a class="mp_dd_i <?=($menu_name=='products' && $pm=='stop'?'mp_dd_i_act':'')?>" href="/products/stop/"><i class="fal fa-ban"></i><span><?=t::w('Stop list', 'Стоп-лист')?></span></a>
										<div class="mp_dd_sep"></div>
										<a class="mp_dd_i <?=($menu_name=='products' && $pm=='comp'?'mp_dd_i_act':'')?>" href="/products/comp/"><i class="fal fa-layer-group"></i><span><?=t::w('Ingredients', 'Құрамы')?></span></a>
										<a class="mp_dd_i <?=($menu_name=='products' && $pm=='raw'?'mp_dd_i_act':'')?>" href="/products/raw/"><i class="fal fa-box"></i><span><?=t::w('Raw and goods', 'Шикізат (тауар)')?></span></a>
										<a class="mp_dd_i <?=($menu_name=='waybill'?'mp_dd_i_act':'')?>" href="/waybill/"><i class="fal fa-shopping-basket"></i><span><?=t::w('Purchases', 'Закуп')?></span><?=$wbm_b($wbm['neg'], 'Минустағы шикізат')?></a>
										<a class="mp_dd_i <?=($menu_name=='products' && ($pm=='cost2' || $pm=='cost')?'mp_dd_i_act':'')?>" href="/products/cost2/"><i class="fal fa-calculator"></i><span><?=t::w('Cost sheet', 'Себес')?></span><?=$wbm_b($wbm['dish'], 'Граммовкасы жоқ сатылған тағам')?></a>
										<div class="mp_dd_sep"></div>
										<? if (!function_exists('bt_has') || bt_has('qr')): ?>
										<a class="mp_dd_i <?=($menu_name=='qr'?'mp_dd_i_act':'')?>" href="/qr/"><i class="fal fa-qrcode"></i><span><?=t::w('QR menu', 'QR меню')?></span></a>
										<? endif ?>
										<a class="mp_dd_i <?=($menu_name=='promo'?'mp_dd_i_act':'')?>" href="/promo/"><i class="fal fa-tags"></i><span><?=t::w('Promotions', 'Акциялар')?></span></a>
									</div>
									<!-- телефондағы төменгі мәзір үшін -->
									<a class="mp_topi mp_dd_m <?=(in_array(@$menu_name, ['products', 'qr', 'promo', 'waybill'])?'mp_topi_act':'')?>" href="/products/"><i class="fal fa-utensils"></i><span><?=t::w('Dishes', 'Тағамдар')?></span></a>
								</div>
								<!-- <a class="mp_topi <?=($menu_name=='opiu'?'mp_topi_act':'')?>" href="/opiu/?time=<?=$time_sort?>">Есеп</a> -->
								<!-- <a class="mp_topi <?=($menu_name=='products'?'mp_topi_act':'')?>" href="/products/?time=<?=$time_sort?>">Тағамдар</a> -->
								<!-- Клиенттер компьютерде Аналитика ішінде; бұл жасырын сілтеме тек телефонның «Тағы» бөлімі үшін -->
								<a class="mp_topi mp_dd_m <?=(strpos((string)$menu_name, 'client') === 0?'mp_topi_act':'')?>" href="/clients/"><i class="fal fa-users"></i><span><?=t::w('Clients', 'Клиенттер')?></span></a>
								<!-- <a class="mp_topi <?=($menu_name=='staff'?'mp_topi_act':'')?>" href="/staff/?time=<?=$time_sort?>">Жұмысшылар</a> -->
							<? endif ?>

						</div>
					</div>
					<div class="ub1_lx">
<?
								// аватар: файл бар болса сурет, жоқ болса аты-жөнінің бас әріптері
								$ava_url = (@$user['img'] && is_file($_SERVER['DOCUMENT_ROOT'].'/assets/uploads/users/'.basename($user['img']))) ? '/assets/uploads/users/'.rawurlencode(basename($user['img'])) : '';
								$ava_ini = htmlspecialchars(mb_strtoupper(mb_substr(trim(@$user['name']), 0, 1).mb_substr(trim(@$user['surname']), 0, 1)));
								if ($ava_ini === '') $ava_ini = '<i class="fal fa-user"></i>';
								$ava_html = $ava_url ? '<img src="'.$ava_url.'" alt="">' : $ava_ini;
							?>
						<div class="ub1_lt" href="/user/">
							<div class="ub1_ltf">
								<div class=""><?=htmlspecialchars((string)@$user['name'])?> <?=(@$user['surname']?htmlspecialchars(mb_substr($user['surname'],0,1)).'.':'')?></div>
								<span><?//=fun::user_staff_name($user_right['staff_id'])?></span>
							</div>
							<div class="ub1_lti ava_box"><?=$ava_html?></div>
						</div>
						<div class="menu_c acc_menu">
							<div class="acc_hd">
								<div class="acc_hd_av ava_box"><?=$ava_html?></div>
								<div class="acc_hd_t">
									<div><?=htmlspecialchars(trim(@$user['name'].' '.@$user['surname']))?></div>
									<? if (($me_r = fun::pos_name(@$user_right['positions_id'])) !== ''): ?><span class="acc_hd_r"><?=$me_r?></span><? endif ?>
									<? if (@$user['phone']): $me_p = preg_replace('/\D/', '', $user['phone']); ?><span><?=(strlen($me_p) == 10 ? '8 ('.substr($me_p, 0, 3).') '.substr($me_p, 3, 3).'-'.substr($me_p, 6, 2).'-'.substr($me_p, 8, 2) : htmlspecialchars($user['phone']))?></span><? endif ?>
								</div>
								<div class="acc_hd_b">
									<? if (empty($dist)): // компьютерде иконка, телефонда төмендегі жазуы бар батырма ?>
									<a class="acc_hd_i acc_hd_me ac_open" href="/acc/" title="<?=t::w('Account', 'Аккаунт')?>" aria-label="<?=t::w('Account', 'Аккаунт')?>"><i class="fal fa-user"></i></a>
									<? endif ?>
									<a class="acc_hd_i acc_hd_x" href="/exit.php" title="<?=t::w('Log out', 'Шығу')?>" aria-label="<?=t::w('Log out', 'Шығу')?>"><i class="fal fa-sign-out"></i></a>
								</div>
								<? // телефонда адамның өз деректері жазуы бар бөлек батырмамен ашылады (user 2026-12-23) ?>
								<? if (empty($dist)): // Раздачада бұл мәзірдің өзінде (orders/dist/acc.php)
									$me_w = ['kz' => ['Жеке деректер', 'Аты, аватар, фон, пароль'], 'ru' => ['Личные данные', 'Имя, аватар, фон, пароль'], 'en' => ['Personal details', 'Name, avatar, cover, password'], 'uz' => ['Shaxsiy maʼlumotlar', 'Ism, avatar, fon, parol'], 'ky' => ['Жеке маалымат', 'Аты, аватар, фон, сырсөз']];
									$me_w = $me_w[t::lang()] ?? $me_w['kz'];
								?>
								<a class="acc_me ac_open" href="/acc/"><i class="fal fa-user-edit"></i><span><b><?=$me_w[0]?></b><small><?=$me_w[1]?></small></span><i class="fal fa-chevron-right"></i></a>
								<? endif ?>
							</div>
							<div class="acc_lang">
								<div class="acc_lang_h"><i class="fal fa-globe"></i> <?=t::w('Language', 'Тіл')?></div>
								<div class="acc_lang_c">
									<? foreach ($langs_short as $lk => $lv): ?>
										<a class="acc_lang_i <?=($ui_lang==$lk?'acc_lang_act':'')?>" href="?<?=http_build_query(array_merge($_GET, ['lang' => $lk]))?>" title="<?=$langs[$lk]?>"><?=$lv?></a>
									<? endforeach ?>
								</div>
							</div>
							<? $bp_th = function_exists('adm_theme') ? adm_theme() : ['dark' => false, 'snow' => false]; ?>
							<? if ($bp_th['dark'] || $bp_th['snow']): // Тема: жарық / қараңғы / авто және қар (assets/js/theme.js) ?>
								<div class="acc_th">
									<? if ($bp_th['dark']): ?>
										<div class="acc_th_h"><i class="fal fa-adjust"></i> <?=t::w('Theme', 'Тема')?></div>
										<div class="acc_th_c">
											<button type="button" class="acc_th_i" data-th="light"><i class="fal fa-sun"></i><?=t::w('Light', 'Жарық')?></button>
											<button type="button" class="acc_th_i" data-th="dark"><i class="fal fa-moon"></i><?=t::w('Dark', 'Қараңғы')?></button>
											<button type="button" class="acc_th_i" data-th="auto"><i class="fal fa-desktop"></i><?=t::w('Auto', 'Авто')?></button>
										</div>
									<? endif ?>
									<? if ($bp_th['snow']): ?>
										<div class="acc_sn" role="switch" tabindex="0"><span><i class="fal fa-snowflake"></i><?=t::w('Snow', 'Қар')?></span><b class="acc_sw"></b></div>
									<? endif ?>
								</div>
							<? endif ?>
							<div class="acc_list">
								<? if (!empty($alias)): // Раздача / Кухня хосты: тек Оплата, Аккаунт, Шығу (басқа беттер config/alias.php-да жабық) ?>
									<a class="menu_ci" href="/pay/">
										<div class="menu_cin"><i class="fal fa-credit-card"></i></div>
										<div class="menu_cih"><?=t::w('Plan payment', 'Оплата')?></div>
									</a>
								<? else: ?>
								<? if (@$user_right['positions_id'] != 3): // Компания баптаулары: company/index.php ?>
									<a class="menu_ci" href="/start/"><? // «Жұмысты бастау»: виджет X-пен жабылса осы жерден ашылады ?>
										<div class="menu_cin"><i class="fal fa-rocket"></i></div>
										<div class="menu_cih"><?=t::w('Get started', 'Жұмысты бастау')?></div>
									</a>
									<a class="menu_ci" href="/company/">
										<div class="menu_cin"><i class="fal fa-cog"></i></div>
										<div class="menu_cih"><?=t::w('Company settings', 'Компания баптаулары')?></div>
									</a>
								<? endif ?>
								<a class="menu_ci" href="/team/">
									<div class="menu_cin"><i class="fal fa-id-badge"></i></div>
									<div class="menu_cih"><?=t::w('Staff', 'Жұмысшылар')?></div>
								</a>
								<? if (@$user_right['positions_id'] != 3): // бизнес түрінде өшірулі бөлімдер жасырылады (config/biz_types.php) ?>
									<? if (!function_exists('bt_has') || bt_has('delivery')): ?>
									<a class="menu_ci" href="/delivery/">
										<div class="menu_cin"><i class="fal fa-map-marked-alt"></i></div>
										<div class="menu_cih"><?=t::w('Delivery zones', 'Жеткізу аймақтары')?></div>
									</a>
									<? endif ?>
									<a class="menu_ci" href="/receipt/">
										<div class="menu_cin"><i class="fal fa-print"></i></div>
										<div class="menu_cih"><?=t::w('Receipt', 'Чек')?></div>
									</a>
									<? // Касса программасы Отчет тобынан аккаунт мәзіріне көшті (user 2026-12-20) ?>
									<a class="menu_ci" href="/kassa/app/">
										<div class="menu_cin"><i class="fal fa-desktop"></i></div>
										<div class="menu_cih"><?=t::w('Cash desk app', 'Касса программасы')?></div>
									</a>
									<a class="menu_ci" href="/pay/">
										<div class="menu_cin"><i class="fal fa-credit-card"></i></div>
										<div class="menu_cih"><?=t::w('Plan payment', 'Оплата')?></div>
									</a>
								<? endif ?>
								<? endif // Раздача / Кухня хосты ?>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
	<script>/* жоғарғы мәзір биіктігі: бет атауы астынан басталуы үшін (berik_admin.css --ah-h) */(function(){var h=document.querySelector('.aheader');if(!h)return;var s=function(){document.documentElement.style.setProperty('--ah-h',h.offsetHeight+'px')};s();addEventListener('resize',s);addEventListener('load',s);/* шыны шапка: айналдырғанда ғана (berik_admin.css body.ah_scr) */var g=function(){document.body.classList.toggle('ah_scr',(window.scrollY||document.documentElement.scrollTop)>4)};g();addEventListener('scroll',g,{passive:true})})();</script>
<? endif ?>

<!-- <? if ($site_set['menu']): ?>
   <div class="pmenu">
      <div class="pmenu_c">
         <a class="pmenu_i <?=($menu_name=='cashbox'?'pmenu_i_act':'')?>" href="/cashbox/">
				<i class="far fa-shopping-bag"></i>
				<span>Касса</span>
			</a>
         <a class="pmenu_i <?=($menu_name=='return'?'pmenu_i_act':'')?>" href="/return/">
				<i class="far fa-undo"></i>
				<span>Возврат</span>
			</a>
         <a class="pmenu_i <?=($menu_name=='orders'?'pmenu_i_act':'')?>" href="/orders/">
				<i class="far fa-list-ul"></i>
				<span>История</span>
			</a>
         <a class="pmenu_i <?=($menu_name=='acc'?'pmenu_i_act':'')?>" href="/acc/">
				<i class="far fa-user"></i>
				<span>Аккаунт</span>
			</a>
      </div>
   </div>
<? endif ?> -->


<? if ($site_set['menu']): ?>
	<div class="bl_c">
		<div class="head_c<?=(!empty($page_back) ? ' head_c_back' : '')?>">
			<? if (!empty($page_back)): // телефонда жоғарғы мәзір жасырын, сондықтан мұнда ?><a class="head_back head_back_m" href="<?=$page_back[0]?>"><i class="far fa-arrow-left"></i><?=$page_back[1]?></a><? endif ?>
			<h1><?=(isset($page_key) ? t::w($page_key, $page_name) : $page_name)?></h1>
			
		</div>
	</div>
<? endif ?>