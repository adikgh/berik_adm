<? include "../config/core.php";
	require_once "../config/receipt.php";

	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }

	// Чек редакторы: кассадағы чектің (pos.berik.c/orders/order_print.php) көрінісі, әр компанияға бөлек
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	// 2026-12-07: 2+ точкада әр точканың өз чегі (?b=id). b жоқ — барлық точкаға ортақ чек
	$brs = []; $q = db::query("select * from company_branch where company_id = '$cmp' order by number is null, number, id"); while ($q && $x = mysqli_fetch_assoc($q)) $brs[(int)$x['id']] = $x;
	$rb_on = count($brs) > 1 && mysqli_num_rows(db::query("SHOW COLUMNS FROM `company_branch` LIKE 'receipt_cfg'"));
	$rb = $rb_on ? (int)@$_GET['b'] : 0; if (!isset($brs[$rb])) $rb = 0;
	$rc = receipt::get($cmp, $rb);
	$rb_own = $rb ? receipt::own($cmp, $rb) : [];
	// Автомат чек: company.print (касса «Сақтау» басқанда чек өзі шығады). Мұнда да, Компания баптаулары ▸ Касса-да да өзгереді.
	$ap = mysqli_fetch_assoc(db::query("select `print` from company where id = '$cmp'"));
	if ($ap && $rb && class_exists('bt')) $ap = bt::ot($cmp, $rb, $ap + ['id' => $cmp]); // точканың авто чегі
	$logo = $rc['logo']; unset($rc['logo']);

	// Алдын ала көрініс үшін точка (атауы, ені, нөмір коды): таңдалғаны не бірінші
	$br = $rb ? $brs[$rb] : (reset($brs) ?: []);
	$br_title = trim((string)@$br['print_title']) ?: 'SUSHI - PIZZA';
	$br_w = (int)@$br['print_width'] == 58 ? 58 : 80;
	$nbr = (int)@mysqli_fetch_row(db::query("select count(*) from company_branch where company_id = '$cmp'"))[0];

	$chk = function ($k) use ($rc) { return $rc[$k] ? 'checked' : ''; };
	$sw = function ($k, $t, $s = 1) use ($chk) { return '<label class="qr_sw'.($s ? ' qr_sw_s' : '').'"><input type="checkbox" name="'.$k.'" value="1" '.$chk($k).'><span></span><b>'.$t.'</b></label>'; };
	$opt = function ($k, $list) use ($rc) {
		$h = '';
		foreach ($list as $v => $t) $h .= '<label><input type="radio" name="'.$k.'" value="'.$v.'" '.((string)$rc[$k] === (string)$v ? 'checked' : '').'><i>'.$t.'</i></label>';
		return $h;
	};
	$inp = function ($k, $t, $max = 30) use ($rc) { return '<label><span>'.$t.'</span><input type="text" name="'.$k.'" class="cl_inp" maxlength="'.$max.'" autocomplete="off" value="'.htmlspecialchars($rc[$k]).'"></label>'; };

	// site setting
	$menu_name = 'receipt';
	$page_name = 'Чек';
	$css = ['clients', 'qr', 'receipt'];
	$js = ['receipt'];
?>
<? include "../block/header.php"; ?>

<div class="bl_c cl_page rc_page" data-csrf="<?=$_SESSION['csrf']?>" data-title="<?=htmlspecialchars($br_title)?>" data-bw="<?=$br_w?>" data-code="<?=htmlspecialchars((string)@$br['code'])?>">

	<? if ($rb_on): ?>
	<nav class="rc_pts">
		<a href="/receipt/" class="<?=(!$rb ? 'on' : '')?>"><i class="fal fa-store"></i> <?=t::w('rc:All points', 'Барлық точка')?></a>
		<? foreach ($brs as $x): $o = receipt::own($cmp, (int)$x['id']); ?><a href="/receipt/?b=<?=(int)$x['id']?>" class="<?=($rb == $x['id'] ? 'on' : '')?>"><i class="fal fa-map-marker-alt"></i> <?=htmlspecialchars($x['name'])?><? if ($o): ?> <span class="rc_dot" title="<?=htmlspecialchars(t::w('rc:Own', 'Өз баптауы бар'))?>"></span><? endif ?></a><? endforeach ?>
	</nav>
	<div class="cl_small rc_pts_n"><?=htmlspecialchars($rb ? t::w('rc:point_note', 'Тек осы точканың чегі. «Барлық точка» чегінен өзгерткеніңіз ғана осында сақталады.') : t::w('rc:all_note', 'Барлық точканың чегі. Бір точканың чегі басқаша болса, жоғарыдан сол точканы таңдаңыз.'))?></div>
	<? endif ?>
	<div class="rc_grid">
		<form class="rc_form" autocomplete="off">
			<? if ($rb): ?><input type="hidden" name="bid" value="<?=$rb?>"><? endif ?>

			<div class="cl_box rc_sec">
				<div class="cl_box_h"><div class="qr_h">Қағаз және жазу</div></div>
				<div class="qr_opt"><span>Чек ені</span><?=$opt('width', ['0' => 'Филиал бойынша ('.$br_w.' мм)', '80' => '80 мм', '58' => '58 мм'])?></div>
				<div class="qr_opt"><span>Тағамдар жазуының өлшемі</span><?=$opt('font', ['s' => 'Кіші', 'm' => 'Орташа', 'l' => 'Үлкен'])?></div>
				<? if ($nbr > 1 && !$rb_on): ?><div class="cl_small">Баптау компанияның барлық филиалына ортақ.</div><? endif ?>
			</div>

			<div class="cl_box rc_sec">
				<div class="cl_box_h"><div class="qr_h">Чектің басы</div></div>
				<?=$sw('logo_on', 'Логотип')?>
				<div class="rc_sub rc_logo_f">
					<div class="qr_logo_r<?=($rb ? ' dsp_n' : '')?>">
						<img class="rc_logo_i <?=($logo ? '' : 'dsp_n')?>" src="<?=htmlspecialchars($logo)?>" alt="">
						<label class="cl_btn cl_btn_light qr_logo_up"><i class="fal fa-image"></i> <span><?=($logo ? 'Ауыстыру' : 'Жүктеу')?></span><input type="file" class="rc_logo_up" accept="image/png,image/jpeg,image/webp" hidden></label>
						<button type="button" class="cl_btn cl_btn_light rc_logo_del <?=($logo ? '' : 'dsp_n')?>"><i class="fal fa-trash-alt"></i></button>
						<input type="hidden" name="logo" value="<?=htmlspecialchars($logo)?>">
					</div>
					<label class="rc_range"><span>Логотип ені: <b class="rc_lw"><?=$rc['logo_w']?></b>%</span><input type="range" name="logo_w" min="20" max="100" step="5" value="<?=$rc['logo_w']?>"></label>
					<div class="cl_small">Термопринтер ақ-қара басады: қара-ақ, анық логотип жақсы шығады.</div>
				</div>
				<?=$sw('title_on', 'Тақырып')?>
				<div class="rc_sub">
					<div class="qr_fields"><label><span>Тақырып мәтіні</span><input type="text" name="rtitle" class="cl_inp" maxlength="40" autocomplete="off" placeholder="<?=htmlspecialchars($br_title)?>" value="<?=htmlspecialchars($rc['rtitle'])?>"></label></div>
					<div class="qr_opt"><span>Тақырып өлшемі</span><?=$opt('title_size', ['s' => 'Кіші', 'm' => 'Орташа', 'l' => 'Үлкен'])?></div>
				</div>
				<label class="qr_note"><span>Тақырып астындағы жазу (мекенжай, телефон, Instagram)</span><textarea name="head_text" autocomplete="off" class="cl_inp" rows="2" maxlength="300" placeholder="Мысалы: Ақтау, 12 мкр, 5 үй&#10;+7 700 000 00 00"><?=htmlspecialchars($rc['head_text'])?></textarea></label>
				<?=$sw('show_status', 'Қайта басқанда «РАСПЕЧАТАНО · 2» / «ИЗМЕНЕНО» белгісі')?>
				<?=$sw('show_type', 'Тапсырыс түрі (Собой, Кафе)')?>
				<?=$sw('show_number', 'Тапсырыс нөмірі')?>
				<?=$sw('big_number', t::w('rc:Big number', 'Нөмір өте ірі (нөмірмен шақыру үшін)'))?>
				<?=$sw('show_date', 'Күні мен уақыты')?>
				<?=$sw('show_additional', 'Тапсырысқа түсініктеме')?>
			</div>

			<div class="cl_box rc_sec">
				<div class="cl_box_h"><div class="qr_h">Тағамдар және сома</div></div>
				<div class="qr_opt"><span>Тағам атауы</span><?=$opt('item_lang', ['ru' => 'Орысша', 'kz' => 'Қазақша'])?></div>
				<?=$sw('item_num', 'Тағамдарды нөмірлеу (1. 2. 3.)')?>
				<div class="qr_opt"><span>«Доставка» жолы</span><?=$opt('delivery', ['always' => 'Әрқашан', 'nonzero' => 'Сомасы болса', 'never' => 'Жоқ'])?></div>
				<div class="qr_opt"><span>«Предоплата» жолы</span><?=$opt('prepay', ['always' => 'Әрқашан', 'nonzero' => 'Сомасы болса', 'never' => 'Жоқ'])?></div>
				<?=$sw('show_topay', '«К ОПЛАТЕ» жолы')?>
			</div>

			<div class="cl_box rc_sec">
				<div class="cl_box_h"><div class="qr_h">Клиент және соңы</div></div>
				<?=$sw('show_client', 'Клиент бөлімі')?>
				<div class="rc_sub rc_cl_f">
					<?=$sw('show_phone', 'Телефон нөмірі')?>
					<?=$sw('show_address', 'Мекенжай (тек жеткізуде)')?>
					<?=$sw('show_cashback', 'Кэшбэк және баланс')?>
				</div>
				<label class="qr_note"><span>Чектің соңындағы жазу</span><textarea name="footer" autocomplete="off" class="cl_inp" rows="3" maxlength="500" placeholder="Мысалы: Рахмет! Тағы күтеміз :)"><?=htmlspecialchars($rc['footer'])?></textarea></label>
			</div>

			<div class="cl_box rc_sec">
				<div class="cl_box_h"><div class="qr_h">Чек түрлері</div></div>
				<?=$sw('client_on', 'Клиент чегі (баға, сома, клиент)')?>
				<?=$sw('kitchen', 'Кухня чегі (бағасыз, ірі жазу)')?>
				<? if ($ap): ?>
				<input type="hidden" name="has_print" value="1">
				<label class="qr_sw qr_sw_s"><input type="checkbox" name="auto_print" value="1" <?=((int)$ap['print'] == 1 ? 'checked' : '')?>><span></span><b>Сақтағанда чек автомат шықсын</b></label>
				<? endif ?>
				<div class="cl_small">Браузердегі кассада «Тапсырыстар» бетінде әр қосулы чекке бөлек батырма шығады: «Клиентке», «Кухняға». «Чек автомат шықсын» қосулы болса, кассада «Сақтау» басқанда қосулы чектің бәрі бірден шығады (Berik POS программасында сұрамай, өз принтеріне) (программада «Принтер» батырмасынан кухня принтерін таңдайсыз).</div>
				<div class="rc_sub rc_kc_f">
					<div class="qr_fields"><label><span>Тақырып</span><input type="text" name="k_title" class="cl_inp" maxlength="40" autocomplete="off" placeholder="КУХНЯ" value="<?=htmlspecialchars($rc['k_title'])?>"></label></div>
					<div class="qr_opt"><span>Тағамдар жазуының өлшемі</span><?=$opt('k_font', ['s' => 'Кіші', 'm' => 'Орташа', 'l' => 'Үлкен'])?></div>
					<?=$sw('k_show_type', 'Тапсырыс түрі (Доставка, Собой, Кафе)')?>
					<?=$sw('k_show_date', 'Күні мен уақыты')?>
					<?=$sw('k_show_additional', 'Тапсырысқа түсініктеме')?>
					<div class="cl_small">Кухня чегінде баға, сома, клиент телефоны мен мекенжайы жоқ. Тапсырыс нөмірі әрқашан бар.</div>
				</div>
			</div>

			<div class="cl_box rc_sec">
				<div class="cl_box_h">
					<div class="qr_h">Жазулар</div>
					<div class="rc_lang"><button type="button" class="cl_btn cl_btn_light rc_lng" data-l="kz">Қазақша</button><button type="button" class="cl_btn cl_btn_light rc_lng" data-l="ru">Орысша</button></div>
				</div>
				<div class="rc_labels">
					<?=$inp('l_name', 'Тағам бағаны')?><?=$inp('l_qty', 'Саны бағаны')?><?=$inp('l_sum', 'Сома бағаны')?>
					<?=$inp('l_delivery', 'Жеткізу')?><?=$inp('l_total', 'Жалпы')?><?=$inp('l_prepay', 'Алдын ала төлем')?>
					<?=$inp('l_topay', 'Төлеуге')?><?=$inp('l_client', 'Клиент бөлімі')?><?=$inp('l_ph', 'Нөмір жолы')?><?=$inp('l_adr', 'Мекенжай жолы')?>
				</div>
			</div>

			<div class="rc_bar">
				<? if ($rb): ?><? if ($rb_own): ?><button type="button" class="cl_btn cl_btn_light rc_reset" data-b="<?=$rb?>"><i class="fal fa-undo"></i> <?=t::w('rc:As all', 'Барлық точкадағыдай')?></button><? endif ?>
				<? else: ?><button type="button" class="cl_btn cl_btn_light rc_reset"><i class="fal fa-undo"></i> Әдепкі чек</button><? endif ?>
				<button type="submit" class="cl_btn cl_btn_green rc_save"><i class="fal fa-check"></i> Сақтау</button>
			</div>
		</form>

		<div class="rc_side">
			<div class="cl_box rc_pv_box">
				<div class="cl_box_h">
					<div class="qr_h">Алдын ала көрініс</div>
					<div class="qr_opt rc_pv_t">
						<label><input type="radio" name="pv_type" value="1" checked><i>Жеткізу</i></label>
						<label><input type="radio" name="pv_type" value="2"><i>Собой</i></label>
					</div>
				</div>
				<div class="qr_opt rc_pv_t">
					<label><input type="radio" name="pv_kind" value="client" checked><i>Клиентке</i></label>
					<label><input type="radio" name="pv_kind" value="kitchen"><i>Кухняға</i></label>
				</div>
				<div class="qr_opt rc_pv_t">
					<label><input type="radio" name="pv_copy" value="1" checked><i>Негізгі чек</i></label>
					<label><input type="radio" name="pv_copy" value="2"><i>Қайта басу</i></label>
				</div>
				<div class="rc_pv_wrap"><div class="rc_paper"></div></div>
				<div class="cl_small">Мысал тапсырыс. Нақты чек кассада осы баптаумен шығады.</div>
			</div>
		</div>
	</div>

</div>

<? include "../block/footer.php"; ?>
