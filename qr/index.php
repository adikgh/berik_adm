<? include "../config/core.php";

	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }

	// QR меню: компания өзі баптайды (company_menu), сілтемелер мен QR кодтар осында
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	@include_once "../config/client_link.php";
	include_once "../config/company_slug.php";

	$has = mysqli_num_rows(db::query("SHOW TABLES LIKE 'company_menu'")) > 0;
	$c = mysqli_fetch_assoc(db::query("select id, name, code, delivery, yourself, coffee, delivery_price from company where id = '$cmp'"));
	$m = ['is_on' => 0, 'order_on' => 1, 'delivery_on' => 1, 'pickup_on' => 1, 'table_on' => 1, 'tables' => 0, 'min_sum' => 0, 'note' => ''];
	if ($has) { $r = mysqli_fetch_assoc(db::query("select * from company_menu where company_id = '$cmp'")); if ($r) $m = array_merge($m, $r); }

	$branches = [];
	$bq = db::query("select id, name from company_branch where company_id = '$cmp' order by number asc, id asc");
	while ($b = mysqli_fetch_assoc($bq)) $branches[$b['id']] = $b['name'];
	// Точка бойынша бөлек мәзір (company.branch_menu): әр точкаға өз сілтемесі ?b=id
	$bmenu = fun::has_col('company', 'branch_menu') && count($branches) > 1 && (int)@mysqli_fetch_row(db::query("select branch_menu from company where id = '$cmp'"))[0];
	// QR мәзір (company.branch_qr): 0 Бірге — бір QR, мәзірде точка чиптері; 1 Бөлек — әр точкаға өз QR коды мен сілтемесі
	$bqr_col = fun::has_col('company', 'branch_qr');
	$bqr = $bmenu && $bqr_col && (int)@mysqli_fetch_row(db::query("select branch_qr from company where id = '$cmp'"))[0];

	// Мәзір ашылатын сайттар: QR меню (qr.* алиасы) және жеке кабинет
	$live = preg_match('~gprog\.kz$~i', (string)@$_SERVER['HTTP_HOST']);
	$qr_base = $live ? 'https://qrb.gprog.kz' : 'http://qr.berik.c';
	$my_base = $live ? 'https://myb.gprog.kz' : 'http://my.berik.c';
	// Клиентке ашық сілтеме компания атауымен (?c=yaki). company.code — құпия, тек касса мен админге.
	$slug = slug_of($cmp);
	$code = $slug;
	// Компанияның өз домені (company.domain, dev-те жазылады): QR мен сілтемелер сол доменмен, ?c керек емес
	$own = fun::has_col('company', 'domain') ? (string)@mysqli_fetch_row(db::query("select domain from company where id = '$cmp'"))[0] : '';
	$menu_url = $own !== '' ? 'https://'.$own.'/' : $qr_base.'/?c='.$code;
	// Точка сілтемесі (бет ауыстырғышпен жаңармай-ақ ауысады, сондықтан бөлек режимнің сілтемелері әрқашан есептеледі). Таза сілтеме: бірінші (негізгі) точка — компания сілтемесінің өзі,
	// біріктірілген компанияның точкасы — сол компанияның ескі атауы (?c=vimo-sushi), қалғаны ?b=<id>
	$blinks = [];
	$bsrc = fun::has_col('company_branch', 'src_company_id');
	$bi = 0;
	foreach ($branches as $bid => $bn) {
		$u = $menu_url.($own !== '' ? '?' : '&').'b='.$bid;
		if ($bqr_col) {
			$src = $bsrc ? (int)@mysqli_fetch_row(db::query("select src_company_id from company_branch where id = '".(int)$bid."'"))[0] : 0;
			if ($bi === 0) $u = $menu_url;
			elseif ($src && $own === '' && ($ss = slug_of($src)) !== '') $u = $qr_base.'/?c='.$ss;
		}
		$blinks[$bid] = $u;
		$bi++;
	}

	// Санаттар (баспа мәзірдің әр бетіндегі QR): онлайн сатылатын тағамы бар санаттар, ?k=<id> сол санатқа ашады
	$cats = [];
	$kq = db::query("select k.id, coalesce(nullif(k.name_kz, ''), k.name_ru) name from product_catalog k
		where k.company_id = '$cmp' and k.type = 'main' and k.arh is null
			and exists (select 1 from product p where p.catalog_id = k.id and p.arh = 0 and p.sale_online = 1)
		order by k.number, k.id");
	while ($kq && $k = mysqli_fetch_assoc($kq)) $cats[] = ['id' => (int)$k['id'], 'name' => trim(strip_tags((string)$k['name']))];

	// QR дизайны: компанияның өз файлында (assets/uploads/qr/c<id>.json), логотип сол папкада
	$st = ['color' => '#111111', 'bg' => '#ffffff', 'frame_color' => '#0EA768', 'dots' => 'round', 'eyes' => 'round', 'frame' => 1,
		'title' => (string)$c['name'], 'text' => 'Мәзір · сканерлеңіз', 'logo' => ''];
	$sf = $_SERVER['DOCUMENT_ROOT'].'/assets/uploads/qr/c'.$cmp.'.json';
	if (is_file($sf) && is_array($sj = json_decode((string)file_get_contents($sf), true))) $st = array_merge($st, array_intersect_key($sj, $st));
	// Точкалардың өз логотипі (blogo: точка id => файл), жоқ болса QR-да компанияның логотипі
	$blogo = [];
	if (is_array($sj ?? null) && is_array($sj['blogo'] ?? null)) foreach ($sj['blogo'] as $bk => $bf) if (is_file($_SERVER['DOCUMENT_ROOT'].'/assets/uploads/qr/'.basename((string)$bf))) $blogo[(int)$bk] = '/assets/uploads/qr/'.basename((string)$bf).'?v='.filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/uploads/qr/'.basename((string)$bf));
	$logo = ($st['logo'] && is_file($_SERVER['DOCUMENT_ROOT'].'/assets/uploads/qr/'.basename($st['logo']))) ? '/assets/uploads/qr/'.basename($st['logo']) : '';

	// Мәзір көрінісі (company_menu.look, JSON)
	$look_col = $has && mysqli_num_rows(db::query("SHOW COLUMNS FROM company_menu LIKE 'look'")) > 0;
	// Шаблондар тізімі мен бизнес түрі (company.biz_type, NULL = түр таңдалмаған)
	include_once "../config/menu_tpls.php";
	$biz = fun::has_col('company', 'biz_type') ? (int)@mysqli_fetch_row(db::query("select biz_type from company where id = '$cmp'"))[0] : 0;
	$look = ['tpl' => 0, 'accent' => '#0ea768', 'layout' => 'list', 'photos' => 1, 'search' => 1, 'card' => 1, 'upsell' => 1, 'start' => 0];
	if (!empty($m['look']) && is_array($lj = json_decode((string)$m['look'], true))) $look = array_merge($look, array_intersect_key($lj, $look));
	// Бөлек режимде точканың өз көрінісі (company_branch.menu_look), ?lb=<точка id>; бос болса — компанияныкі
	$blook_col = $bmenu && fun::has_col('company_branch', 'menu_look');
	$lb = $bqr && $blook_col && isset($branches[(int)@$_GET['lb']]) ? (int)$_GET['lb'] : 0;
	$lb_own = false;
	if ($lb && class_exists('bt', false) && ($lbt = bt::branch($cmp, $lb))) $biz = $lbt; // 2026-12-07: шаблондар точканың бизнес түріне қарай
	if ($lb) {
		$bl = (string)@mysqli_fetch_row(db::query("select menu_look from company_branch where id = '$lb' and company_id = '$cmp'"))[0];
		if ($bl !== '' && is_array($lj = json_decode($bl, true))) { $look = array_merge($look, array_intersect_key($lj, $look)); $lb_own = true; }
	}
	// Ұсынылатын тағамдар енді Мәзір бетінде ★-пен (product.recommend, product_catalog.recommend)
	$rec = fun::has_col('product', 'recommend') && fun::has_col('product_catalog', 'recommend')
		? mysqli_fetch_assoc(db::query("select (select count(*) from product p join product_catalog k on k.id = p.catalog_id
				where k.company_id = '$cmp' and k.arh is null and p.arh = 0 and p.sale_online = 1 and p.recommend = 1) n,
			(select count(*) from product_catalog where company_id = '$cmp' and arh is null and recommend = 1) k"))
		: null;

	$dishes = (int)@mysqli_fetch_row(db::query("select count(*) from product p join product_catalog k on k.id = p.catalog_id
		where k.company_id = '$cmp' and k.type = 'main' and k.arh is null and p.arh = 0 and p.sale_online = 1"))[0];

	// site setting
	$menu_name = 'qr';
	$page_name = 'QR меню';
	$css = ['clients', 'qr'];
	$js = ['qr'];
?>
<? include "../block/header.php"; ?>

<div class="bl_c cl_page qr_page" data-csrf="<?=$_SESSION['csrf']?>" data-qr="<?=htmlspecialchars($qr_base)?>" data-my="<?=htmlspecialchars($my_base)?>" data-code="<?=htmlspecialchars($code)?>" data-dom="<?=htmlspecialchars($own)?>" data-name="<?=htmlspecialchars($c['name'])?>" data-bqr="<?=(int)$bqr?>">

	<? if (!$has): ?>
		<div class="cl_box cl_empty">Базада company_menu кестесі жоқ. Алдымен berik_004_menu.sql іске қосу керек.</div>
	<? else: ?>

	<div class="qr_grid">
		<form class="cl_box qr_form" autocomplete="off">
			<div class="cl_box_h"><div class="qr_h">Баптау</div></div>

			<label class="qr_sw"><input type="checkbox" name="is_on" value="1" <?=($m['is_on'] ? 'checked' : '')?>><span></span><b>Мәзір клиенттерге ашық</b></label>
			<label class="qr_sw"><input type="checkbox" name="order_on" value="1" <?=($m['order_on'] ? 'checked' : '')?>><span></span><b>Мәзірден тапсырыс қабылдау</b></label>

			<div class="qr_sub">
				<div class="cl_small">Тапсырыс түрлері</div>
				<label class="qr_sw qr_sw_s"><input type="checkbox" name="delivery_on" value="1" <?=($m['delivery_on'] ? 'checked' : '')?>><span></span><b>Жеткізу</b><? if (!$c['delivery']): ?> <i class="cl_small">(компанияда өшірулі)</i><? endif ?></label>
				<label class="qr_sw qr_sw_s"><input type="checkbox" name="pickup_on" value="1" <?=($m['pickup_on'] ? 'checked' : '')?>><span></span><b>Өзі алып кету</b><? if (!$c['yourself']): ?> <i class="cl_small">(компанияда өшірулі)</i><? endif ?></label>
				<label class="qr_sw qr_sw_s"><input type="checkbox" name="table_on" value="1" <?=($m['table_on'] ? 'checked' : '')?>><span></span><b>Үстелге (QR үстелде)</b><? if (!$c['coffee']): ?> <i class="cl_small">(компанияда «Кафе» өшірулі)</i><? endif ?></label>
			</div>

			<div class="qr_fields">
				<label><span>Үстел саны</span><input type="number" name="tables" class="cl_inp" min="0" max="300" value="<?=(int)$m['tables']?>"></label>
				<label><span>Жеткізуге ең аз сома, тг</span><input type="number" name="min_sum" class="cl_inp" min="0" step="100" value="<?=(int)$m['min_sum']?>"></label>
			</div>
			<label class="qr_note"><span>Мәзір үстіндегі хабарлама</span><textarea name="note" class="cl_inp" rows="2" maxlength="500" placeholder="Мысалы: Жұмыс уақыты 10:00–23:00"><?=htmlspecialchars((string)$m['note'])?></textarea></label>

			<div class="cl_small">Мәзірде <b><?=$dishes?></b> тағам. Тағам мен бағасы «Тағамдар» бөлімінен алынады (тек «онлайн сатылады» белгісі барлары).</div>
			<div class="qr_b"><button type="submit" class="cl_btn cl_btn_green qr_save"><i class="fal fa-check"></i> Сақтау</button></div>
		</form>

		<div class="cl_box qr_links">
			<div class="cl_box_h"><div class="qr_h">QR код дизайны</div></div>
			<div class="qr_main">
				<div class="qr_prev"><canvas class="qr_cv" data-url="<?=htmlspecialchars($menu_url)?>"></canvas></div>
				<form class="qr_design" autocomplete="off">
					<div class="qr_row">
						<label><span>QR түсі</span><input type="color" name="color" value="<?=htmlspecialchars($st['color'])?>"></label>
						<label><span>Жақтау түсі</span><input type="color" name="frame_color" value="<?=htmlspecialchars($st['frame_color'])?>"></label>
						<label><span>Фон</span><input type="color" name="bg" value="<?=htmlspecialchars($st['bg'])?>"></label>
					</div>
					<div class="qr_opt"><span>Нүкте пішіні</span>
						<? foreach (['square' => 'Шаршы', 'round' => 'Жұмсақ', 'dot' => 'Дөңгелек'] as $k => $v): ?>
							<label><input type="radio" name="dots" value="<?=$k?>" <?=($st['dots'] == $k ? 'checked' : '')?>><i><?=$v?></i></label>
						<? endforeach ?>
					</div>
					<div class="qr_opt"><span>Бұрыштары</span>
						<? foreach (['square' => 'Шаршы', 'round' => 'Дөңгеленген', 'circle' => 'Дөңгелек'] as $k => $v): ?>
							<label><input type="radio" name="eyes" value="<?=$k?>" <?=($st['eyes'] == $k ? 'checked' : '')?>><i><?=$v?></i></label>
						<? endforeach ?>
					</div>
					<label class="qr_sw qr_sw_s"><input type="checkbox" name="frame" value="1" <?=($st['frame'] ? 'checked' : '')?>><span></span><b>Жақтау мен жазу</b></label>
					<div class="qr_row qr_frame_f">
						<label><span>Үстіңгі жазу</span><input type="text" name="title" class="cl_inp" maxlength="40" value="<?=htmlspecialchars($st['title'])?>"></label>
						<label><span>Астыңғы жазу</span><input type="text" name="text" class="cl_inp" maxlength="40" value="<?=htmlspecialchars($st['text'])?>"></label>
					</div>
					<div class="qr_logo_r">
						<span class="cl_small">Ортадағы логотип</span>
						<label class="cl_btn cl_btn_light qr_logo_up"><i class="fal fa-image"></i> <?=($logo ? 'Ауыстыру' : 'Жүктеу')?><input type="file" accept="image/png,image/jpeg,image/webp" hidden></label>
						<button type="button" class="cl_btn cl_btn_light qr_logo_del <?=($logo ? '' : 'dsp_n')?>"><i class="fal fa-trash-alt"></i></button>
						<input type="hidden" name="logo" value="<?=htmlspecialchars($logo)?>">
					</div>
					<div class="qr_btns">
						<button type="submit" class="cl_btn cl_btn_green qr_dsave"><i class="fal fa-check"></i> Дизайнды сақтау</button>
						<button type="button" class="cl_btn cl_btn_light qr_png"><i class="fal fa-download"></i> PNG</button>
					</div>
				</form>
			</div>
			<? if ($bmenu): // QR мәзір: Бірге | Бөлек — бет жаңармай ауысады (data-bqr), төмендегі блоктардың бірі көрінеді ?>
			<div class="qr_urls qr_burls">
				<div class="qr_opt qr_bqr"><span><?=t::w('QR menu', 'QR мәзір')?></span>
					<label><input type="radio" name="branch_qr" value="0" <?=(!$bqr ? 'checked' : '')?>><i><?=t::w('Together', 'Бірге')?></i></label>
					<label><input type="radio" name="branch_qr" value="1" <?=($bqr ? 'checked' : '')?>><i><?=t::w('Separate per branch', 'Точка бойынша бөлек')?></i></label>
				</div>
				<? if (!$bqr_col): ?><div class="cl_small cl_red"><?=t::w('To use «Separate per branch», run the SQL first: live_qr_branch_20261205.sql', '«Точка бойынша бөлек» үшін алдымен SQL салыңыз: live_qr_branch_20261205.sql')?></div><? endif ?>
				<div class="cl_small qr_m0"><?=t::w('One QR code for the whole company. The menu shows branch chips at the top, the guest switches between them; one order goes to one branch.', 'Бүкіл компанияға бір QR код. Мәзір үстінде точка чиптері шығады, қонақ ауыстырады; бір тапсырыс бір точкаға түседі.')?></div>
				<div class="cl_small qr_m1"><?=t::w('Each branch has its own QR code and link: it opens only that branch menu, the guest does not see other branches.', 'Әр точканың өз QR коды мен сілтемесі бар: тек сол точканың мәзірін ашады, қонақ басқа точканы көрмейді.')?></div>
			</div>
			<? endif ?>
			<div class="qr_urls<?=($bmenu ? ' qr_m0' : '')?>">
				<div><div class="cl_small">QR меню (кірусіз ашылады)</div><a class="qr_url" href="<?=htmlspecialchars($menu_url)?>" target="_blank"><?=htmlspecialchars($menu_url)?></a></div>
				<div><div class="cl_small">Жеке кабинетте</div><a class="qr_url" href="<?=htmlspecialchars($my_base.'/?c='.$code)?>" target="_blank"><?=htmlspecialchars($my_base.'/?c='.$code)?></a></div>
				<button type="button" class="cl_btn cl_btn_light qr_copy" data-url="<?=htmlspecialchars($menu_url)?>"><i class="fal fa-copy"></i> Көшіру</button>
			</div>
			<? if ($bmenu): // Бөлек: әр точканың сілтемесі мен QR коды (атауы астыңғы жазуда), PNG және басып шығару ?>
			<div class="qr_brs qr_m1">
				<div class="qr_brs_h"><b><?=t::w('Branch links and QR codes', 'Точкалардың сілтемесі мен QR коды')?></b>
					<button type="button" class="cl_btn cl_btn_light qr_bprint"><i class="fal fa-print"></i> <?=t::w('Print all', 'Барлығын басып шығару')?></button></div>
				<? foreach ($branches as $bid => $bn): $bu = $blinks[$bid]; ?>
				<div class="qr_br qr_bt" data-url="<?=htmlspecialchars($bu)?>" data-name="<?=htmlspecialchars($bn)?>" data-b="<?=$bid?>"<?=(isset($blogo[$bid]) ? ' data-logo="'.htmlspecialchars($blogo[$bid]).'"' : '')?>>
					<canvas></canvas>
					<div class="qr_br_i">
						<b class="qr_bt_n"><?=htmlspecialchars($bn)?></b>
						<a class="qr_url" href="<?=htmlspecialchars($bu)?>" target="_blank"><?=htmlspecialchars($bu)?></a>
						<span class="qr_ct_b">
							<button type="button" class="cl_btn cl_btn_light qr_copy" data-url="<?=htmlspecialchars($bu)?>"><i class="fal fa-copy"></i> <?=t::w('Copy', 'Көшіру')?></button>
							<a class="cl_btn cl_btn_light" href="<?=htmlspecialchars($bu)?>" target="_blank"><i class="fal fa-external-link"></i> <?=t::w('Open', 'Ашу')?></a>
							<button type="button" class="cl_btn cl_btn_light qr_bpng"><i class="fal fa-download"></i> PNG</button>
							<label class="cl_btn cl_btn_light qr_blogo_up" title="<?=t::w('Own logo of this branch (otherwise the company logo)', 'Точканың өз логотипі (болмаса компанияныкі)')?>"><i class="fal fa-image"></i> <?=t::w('Logo', 'Логотип')?><input type="file" accept="image/png,image/jpeg,image/webp" hidden></label>
							<button type="button" class="cl_btn cl_btn_light qr_blogo_del <?=(isset($blogo[$bid]) ? '' : 'dsp_n')?>" title="<?=t::w('Remove branch logo', 'Точка логотипін өшіру')?>"><i class="fal fa-trash-alt"></i></button>
						</span>
					</div>
				</div>
				<? endforeach ?>
			</div>
			<? endif ?>
			<? if (slug_col()): ?>
				<form class="qr_slug" autocomplete="off">
					<label><span class="cl_small">Сілтемедегі атау (компания коды емес, оны клиент көрмейді)</span>
						<span class="qr_slug_r"><i><?=htmlspecialchars(preg_replace('~^https?://~', '', $qr_base))?>/?c=</i><input type="text" name="slug" class="cl_inp" maxlength="30" value="<?=htmlspecialchars($slug)?>" required></span></label>
					<button type="submit" class="cl_btn cl_btn_light qr_slug_save"><i class="fal fa-check"></i> Сақтау</button>
					<div class="cl_small qr_slug_note">Тек латын әріп, сан және сызықша. Атауды ауыстырсаңыз, бұрын басылған QR кодтар ашылмай қалады, оларды қайта басу керек.</div>
				</form>
			<? endif ?>
		</div>
	</div>

	<form class="cl_box qr_look" id="look" autocomplete="off">
		<div class="cl_box_h"><div class="qr_h">Мәзір көрінісі</div><a class="cl_btn cl_btn_light" href="<?=htmlspecialchars($lb ? $blinks[$lb] : $menu_url)?>" target="_blank"><i class="fal fa-external-link"></i> Мәзірді ашу</a></div>
		<? if ($blook_col): // әр точка — өз бренді: шаблон, түс т.б. точкаға бөлек (тек бөлек режимде) ?>
			<input type="hidden" name="look_b" value="<?=$lb?>">
			<div class="qr_opt qr_lbr qr_m1"><span><?=t::w('Look of', 'Кімнің көрінісі')?></span>
				<a href="?lb=0#look"<?=(!$lb ? ' class="on"' : '')?>><i><?=t::w('Company (default)', 'Компания (әдепкі)')?></i></a>
				<? foreach ($branches as $bid => $bn): ?><a href="?lb=<?=$bid?>#look"<?=($lb === (int)$bid ? ' class="on"' : '')?>><i><?=htmlspecialchars($bn)?></i></a><? endforeach ?>
			</div>
			<? if ($lb): ?><div class="cl_small"><?=($lb_own
				? t::w('This branch has its own look.', 'Бұл точканың өз көрінісі бар.').' <button type="button" class="cl_btn cl_btn_light qr_lreset">'.t::w('Use company look', 'Компания көрінісіне қайтару').'</button>'
				: t::w('The branch uses the company look now. Save to give it its own.', 'Точка қазір компания көрінісін алады. Сақтасаңыз, өз көрінісі болады.'))?></div><? endif ?>
		<? endif ?>
		<? if (!$look_col): ?>
			<div class="cl_small">Бұл баптау үшін базаға <b>berik_004_menu_look.sql</b> іске қосу керек.</div>
		<? else: ?>
		<?
			// Шаблондар бизнес түріне қарай: Арнайы (тек осы компанияға), Стандарт 10, Вип 5, қалғаны «Басқа шаблондар» ішінде
			$tg = mtpl_for($biz, $slug);
			$ta = mtpl_all();
			$tcur = mtpl_valid($look['tpl'], $slug);
			$tpl_i = function ($k) use ($ta, $tcur) {
				$t = $ta[$k];
				return '<label class="qr_tpl_i qr_tpl_'.$k.'"><input type="radio" name="tpl" value="'.$k.'"'.($tcur === $k ? ' checked' : '').'>'
					.'<span class="qr_tpl_p" aria-hidden="true"><i></i><i></i><i></i><i></i>'.($t[1] === 'vip' ? '<em>VIP</em>' : '').'</span>'
					.'<b>'.htmlspecialchars($t[0]).'</b><small>№'.$k.'</small></label>';
			};
			$bname = mtpl_type_name($biz);
		?>
		<? if ($tg['own']): // арнайы шаблон бекітілген: басқа шаблонға ауыспайды ?>
			<div class="qr_tpl_h"><b>Арнайы</b><span class="cl_small">Сіздің компанияңызға арнап жасалған. Мәзір осы шаблонмен ғана ашылады, басқа шаблонға ауыспайды.</span></div>
			<div class="qr_tpl qr_tpl_lock"><? foreach ($tg['own'] as $k) echo $tpl_i($k); ?></div>
		<? else: ?>
		<div class="qr_tpl_h"><b>Стандарт</b><span class="cl_small"><?=($bname !== '' ? htmlspecialchars($bname).' үшін' : 'Бизнес түрін <a href="/company/">Компания баптауларында</a> таңдасаңыз, соған сай шаблондар бірінші шығады')?></span></div>
		<div class="qr_tpl"><? foreach ($tg['std'] as $k) echo $tpl_i($k); ?></div>
		<div class="qr_tpl_h"><b>Вип</b><span class="cl_small"><?=($bname !== '' ? htmlspecialchars($bname).' үшін мұқият жасалған' : 'Мұқият жасалған премиум шаблондар')?></span></div>
		<div class="qr_tpl"><? foreach ($tg['vip'] as $k) echo $tpl_i($k); ?></div>
		<? if ($tg['rest']): ?>
			<details class="qr_tpl_more"<?=(in_array($tcur, $tg['rest'], true) ? ' open' : '')?>><summary>Басқа шаблондар (<?=count($tg['rest'])?>)</summary>
				<div class="qr_tpl"><? foreach ($tg['rest'] as $k) echo $tpl_i($k); ?></div>
			</details>
		<? endif ?>
		<? endif ?>
		<div class="qr_look_g">
			<div class="qr_look_c">
				<div class="qr_row qr_row2">
					<? // Негізгі түс: дайын түстер + өз түсі (түрлі түсті шеңбер). Белсендісі сақинамен, қасында hex.
						$pal = ['#0ea768' => 'Жасыл', '#2f8a4f' => 'Шөп', '#0b7a75' => 'Теңіз', '#1d4ed8' => 'Көк', '#7c3aed' => 'Күлгін', '#c2547a' => 'Таңқурай',
							'#d7263d' => 'Қызыл', '#b5462b' => 'Терракота', '#ff7a1a' => 'Қызғылт сары', '#d98a32' => 'Бал', '#b38b4d' => 'Алтын', '#5b6b3a' => 'Зәйтүн', '#111111' => 'Қара'];
						$acc = strtolower((string)$look['accent']); ?>
					<div class="qr_clr"><span>Негізгі түс (батырмалар)</span>
						<div class="qr_clr_r">
							<? foreach ($pal as $hx => $nm): ?><button type="button" class="qr_cs<?=($hx === $acc ? ' on' : '')?>" data-c="<?=$hx?>" style="--c:<?=$hx?>" title="<?=htmlspecialchars($nm)?>" aria-label="<?=htmlspecialchars($nm)?>"></button><? endforeach ?>
							<label class="qr_cs qr_cs_own<?=(isset($pal[$acc]) ? '' : ' on')?>" title="Өз түсіңіз" style="--c:<?=htmlspecialchars($acc)?>"><input type="color" name="accent" value="<?=htmlspecialchars($acc)?>" aria-label="Өз түсіңіз"></label>
						</div>
						<div class="qr_clr_v"><i style="background:<?=htmlspecialchars($acc)?>"></i><b><?=htmlspecialchars(strtoupper($acc))?></b></div>
					</div>
					<div class="qr_opt"><span>Тағамдар</span>
						<? foreach (['list' => 'Тізім', 'grid' => 'Тор (2 бағана)'] as $k => $v): ?>
							<label><input type="radio" name="layout" value="<?=$k?>" <?=($look['layout'] == $k ? 'checked' : '')?>><i><?=$v?></i></label>
						<? endforeach ?>
					</div>
				</div>
				<label class="qr_sw qr_sw_s"><input type="checkbox" name="photos" value="1" <?=($look['photos'] ? 'checked' : '')?>><span></span><b>Тағам фотолары</b></label>
				<label class="qr_sw qr_sw_s"><input type="checkbox" name="search" value="1" <?=($look['search'] ? 'checked' : '')?>><span></span><b>Мәзірден іздеу</b></label>
				<label class="qr_sw qr_sw_s"><input type="checkbox" name="card" value="1" <?=($look['card'] ? 'checked' : '')?>><span></span><b>Тағамды басқанда карточкасы ашылады</b> <i class="cl_small">(өшірулі болса, бірден себетке қосылады)</i></label>
				<label class="qr_sw qr_sw_s"><input type="checkbox" name="upsell" value="1" <?=($look['upsell'] ? 'checked' : '')?>><span></span><b>«Тағы қосасыз ба?» ұсынысы</b></label>
				<label class="qr_sw qr_sw_s"><input type="checkbox" name="start" value="1" <?=($look['start'] ? 'checked' : '')?>><span></span><b>Каталог: басында санаттардың фото-торы</b> <i class="cl_small">(тек қарау мәзірі: себет пен тапсырыс жоқ, тағам карточкасы фото, атау, баға)</i></label>
			</div>
			<div class="qr_up">
				<div class="qr_up_h"><i class="fas fa-star"></i> <span>QR мәзірде тек ★ белгіленген тағамдар көрінеді. Оларды <a href="/products/">Мәзір бетінде</a> (жеке тағам) не <a href="/products/catalog/">Каталогта</a> (бүкіл санат) белгілейсіз. Олар «Тағы қосасыз ба?» ұсынысына да шығады.</span></div>
				<? if ($rec): ?><div class="cl_small">Қазір белгіленген: <b><?=(int)$rec['n']?></b> тағам, <b><?=(int)$rec['k']?></b> санат. Ешнәрсе белгіленбесе, мәзірде барлық тағам көрінеді.</div><? endif ?>
			</div>
		</div>
		<div class="qr_b"><button type="submit" class="cl_btn cl_btn_green qr_lsave"><i class="fal fa-check"></i> Сақтау</button></div>
		<? endif ?>
	</form>

	<div class="cl_box qr_tables" id="tables">
		<div class="cl_box_h">
			<div class="qr_h">Үстелдердің QR кодтары</div>
			<div class="qr_tb">
				<? if (count($branches) >= 2): ?>
					<select class="cl_inp qr_branch">
						<? foreach ($branches as $bid => $bn): ?><option value="<?=$bid?>"><?=htmlspecialchars($bn)?></option><? endforeach ?>
					</select>
				<? endif ?>
				<button type="button" class="cl_btn cl_btn_green qr_print"><i class="fal fa-print"></i> Басып шығару</button>
			</div>
		</div>
		<div class="cl_small qr_tables_e">Үстел санын жазып, сақтаңыз. Әр үстелдің QR коды осы жерде шығады: клиент сканерлесе, тапсырыс сол үстелге түседі.</div>
		<? // «Үстелдер» бетінде үстелдер бар болса — солардың атауымен (точкасына сай), әйтпесе 1..«Үстел саны»
			require_once __DIR__.'/../config/tables.php';
			$tb_names = []; foreach (tbl::all($cmp) as $tb) $tb_names[] = [(string)$tb['name'], (int)$tb['branch_id']]; ?>
		<? if ($tb_names): ?><div class="cl_small"><?=htmlspecialchars(tbl::w('tb:Tables'))?>: <?=count($tb_names)?> · <a href="/tables/"><?=htmlspecialchars(tbl::w('tb:Manage'))?> ›</a></div><? endif ?>
		<div class="qr_list" data-tables="<?=(int)$m['tables']?>" data-names="<?=htmlspecialchars(json_encode($tb_names, JSON_UNESCAPED_UNICODE))?>"></div>
	</div>

	<div class="cl_box qr_cats_box">
		<div class="cl_box_h">
			<div class="qr_h">Санаттардың QR кодтары</div>
			<div class="qr_tb"><? if ($cats): ?><button type="button" class="cl_btn cl_btn_green qr_cprint"><i class="fal fa-print"></i> Басып шығару</button><? endif ?></div>
		</div>
		<div class="cl_small">Баспа мәзірдің әр бетіне сол беттің QR кодын қойыңыз: клиент сканерлесе, мәзір бірден сол санатта ашылады (мысалы «Салаттар»). Суретін басып PNG жүктейсіз.</div>
		<? if (!$cats): ?><div class="cl_small">Онлайн сатылатын тағамы бар санат жоқ.</div><? endif ?>
		<div class="qr_list qr_cats"><? foreach ($cats as $k): ?><div class="qr_t qr_ct" data-k="<?=$k['id']?>" data-name="<?=htmlspecialchars($k['name'])?>"><canvas></canvas>
			<span class="qr_ct_b"><a class="cl_small" href="<?=htmlspecialchars($menu_url.($own !== '' ? '?' : '&').'k='.$k['id'])?>" target="_blank">Ашу</a> <button type="button" class="cl_btn cl_btn_light qr_cpng"><i class="fal fa-download"></i> PNG</button></span></div><? endforeach ?></div>
	</div>

	<? endif ?>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js"></script>
<? include "../block/footer.php"; ?>
