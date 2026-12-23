<?php
// Berik POS программасы ↔ веб админ (user 2026-12-23: «программа, веб, бәрі бірдей дизайн болу керек»).
// Директор программада вебтегі мәзірді көреді: Аналитика мен Отчет тізімі, «+», Тағамдар плиткалары, баптаулар. Программада өз беті жоқ бөлім
// осы админнің дәл сол беті болып, программаның ішінде ашылады.
// Админ мен Шеф-поварға тек «+» терезелері ашық (app_web_can)
//   app_web_menu()  api a=me: мәзір (атауы, иконкасы, қызыл саны). block/menu.php өзгерсе, мұнда да өзгертіңіз
//   app_web_url()   api a=web: 60 секундтық сілтеме. Мекенжайды программа емес, тек осы жердегі тізім шешеді
//   app_web_in()    get.php?app_in: сілтемені тексеріп, кіргізеді. WhatsApp коды қосулы болса, бұл телефонда бір рет сұралады
// Программа ішінде екені bp_app cookie-імен белгілі: беттің өз мәзірі шықпайды, темасы программадағыдай (block/head.php).

require_once __DIR__.'/qa.php';

// кілт → [мекенжайы, сөз кілті, қазақшасы, иконка]
const APP_WEB = [
	'dishes' => ['/dashboard/order_product.php', 'Dishes', 'Тағамдар', 'utensils'],
	'an_comp' => ['/dashboard/order_comp.php', 'Ingredients', 'Құрамы', 'layer-group'],
	'abc' => ['/abc/', 'ABC analysis', 'ABC анализ', 'sort-amount-down'],
	'clients' => ['/clients/', 'Clients', 'Клиенттер', 'users'],
	'operator' => ['/dashboard/order_user.php', 'Operator', 'Оператор', 'user-headset'],

	'kassa' => ['/kassa/', 'Cashbox', 'Касса', 'cash-register'],
	'daily' => ['/kassa/daily.php', 'Daily report', 'Күндік есеп', 'book'],
	'opiu' => ['/opiu/', 'PnL report', 'ОПиУ', 'table'],
	'rnp' => ['/rnp/', 'Pulse report', 'РНП', 'heartbeat'],
	'zp' => ['/team/zp.php', 'Salary', 'Жалақы', 'wallet'],

	'menu' => ['/products/', 'Menu: sets and items', 'Мәзір', 'list-ul'],
	'catalog' => ['/products/catalog/', 'Catalog', 'Каталог', 'folder'],
	'stop' => ['/products/stop/', 'Stop list', 'Стоп-лист', 'ban'],
	'comp' => ['/products/comp/', 'Ingredients', 'Құрамы', 'layer-group'],
	'raw' => ['/products/raw/', 'Raw and goods', 'Шикізат (тауар)', 'box'],
	'waybill' => ['/waybill/', 'Purchases', 'Закуп', 'shopping-basket'],
	'cost' => ['/products/cost2/', 'Cost sheet', 'Себес', 'calculator'],
	'qr' => ['/qr/', 'QR menu', 'QR меню', 'qrcode'],
	'promo' => ['/promo/', 'Promotions', 'Акциялар', 'tags'],

	'start' => ['/start/', 'Get started', 'Жұмысты бастау', 'rocket'],
	'company' => ['/company/', 'Company settings', 'Компания баптаулары', 'cog'],
	'staff' => ['/team/', 'Staff', 'Жұмысшылар', 'id-badge'],
	'zones' => ['/delivery/', 'Delivery zones', 'Жеткізу аймақтары', 'map-marked-alt'],
	'receipt' => ['/receipt/', 'Receipt', 'Чек', 'print'],
	'desk' => ['/kassa/app/', 'Cash desk app', 'Касса программасы', 'desktop'],
	'plan' => ['/pay/', 'Plan payment', 'Оплата', 'credit-card'],

	// «+»: шапкадағы «+ Қосу» терезелері (assets/js/qa_pop.js), программада толық бет болып ашылады (app_add.php)
	'exp' => ['/app_add.php?q=exp', 'Expense', 'Расход', 'hand-holding-usd'],
	'sh' => ['/app_add.php?q=sh', 'Shift', 'Смена', 'calendar-check'],
	'pay' => ['/app_add.php?q=zp', 'Salary', 'Зарплата', 'wallet'],
	'wb' => ['/app_add.php?q=wb', 'Waybill', 'Накладной', 'file-invoice'],
];

function app_web_list($keys, $n = []) {
	$sub = ['exp' => ['Expense hint', 'Аренда, коммуналка, таргет'], 'sh' => ['Shift hint', 'Бүгін кім жұмыста'], 'pay' => ['Salary hint', 'Берілді · Бонус · Штраф'], 'wb' => ['Waybill hint', 'Жеткізушіден келген тауар']];
	return array_map(function ($k) use ($sub, $n) {
		if ($k === '') return null; // бос жол = бөлгіш сызық
		$w = APP_WEB[$k];
		return ['k' => $k, 't' => t::w($w[1], $w[2]), 'i' => $w[3], 's' => isset($sub[$k]) ? t::w($sub[$k][0], $sub[$k][1]) : '', 'n' => $n[$k] ?? 0];
	}, $keys);
}
// «+» тізімі рөл бойынша (config/qa.php): Админ — Накладной, Смена; Шеф-повар — Накладной. Мұндағы 'pay' = вебтегі 'zp'
function app_web_add($uid, $cmp) { return array_map(function ($k) { return $k === 'zp' ? 'pay' : $k; }, qa_of($uid, $cmp)); }
// Осы бөлімді осы адам аша ала ма: директор бәрін, басқалар тек «+» терезелерін
function app_web_can($uid, $cmp, $key) { return auth_staff_ok($uid, [1, 2]) || in_array($key, app_web_add($uid, $cmp), true); }

function app_web_menu($company, $branch) {
	require_once __DIR__.'/../waybill/lib.php';
	if (class_exists('bt')) bt::load($company, $branch); // API-де core.php компанияны әлі білмейді
	$c = class_exists('wb') ? wb::menu_counts($company, $branch) : ['dish' => 0, 'neg' => 0];
	$has = function ($k) { return !function_exists('bt_has') || bt_has($k); };
	$n = ['waybill' => (int)$c['neg'], 'cost' => (int)$c['dish']];
	$list = function ($keys) use ($n) { return app_web_list($keys, $n); };
	return [
		'an' => $list(['dishes', 'an_comp', 'abc', '', 'clients', 'operator']), // басында программаның өз Статистикасы тұрады
		'rep' => $list(['kassa', 'daily', '', 'opiu', 'rnp', 'zp']),
		'add' => $list(['exp', 'sh', 'pay', 'wb']),
		'dish' => $list(array_merge(['menu', 'catalog', 'stop', 'comp', 'raw', 'waybill', 'cost'], $has('qr') ? ['qr'] : [], ['promo'])),
		'set' => $list(array_merge(['start', 'company', 'staff'], $has('delivery') ? ['zones'] : [], ['receipt', 'desk', 'plan'])),
	];
}

// Құпия: SSO-ның ортақ құпиясы (config/alias.php), ол толтырылмаған болса API токенінің кілті сияқты база деректерінен
function app_web_sig($uid, $cmp, $key, $look, $lang, $ts) {
	require_once __DIR__.'/client_link.php';
	$s = CLIENT_LINK_SECRET !== '' ? CLIENT_LINK_SECRET : hash('sha256', 'berik_app_web|'.db::$name.'|'.db::$pass);
	return hash_hmac('sha256', implode('|', ['app-web', (int)$uid, (int)$cmp, $key, $look, $lang, (int)$ts]), $s);
}
// Программаның API-і Раздача хостында, ал беттер негізгі админде: dstb.x → admb.x, dist.x / dst.x → adm.x
function app_web_url($uid, $cmp, $key, $look, $lang, $mic = false) {
	$look = $look === 'dark' ? 'dark' : 'light';
	$p = explode('.', (string)@$_SERVER['HTTP_HOST'], 2);
	$h = (substr($p[0], -1) === 'b' ? 'admb' : 'adm').'.'.(isset($p[1]) ? $p[1] : '');
	$sch = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
	$ts = time();
	return $sch.'://'.$h.'/get.php?'.http_build_query(['app_in' => 1, 'u' => (int)$uid, 'c' => (int)$cmp, 'k' => $key, 'th' => $look, 'l' => $lang, 'ts' => $ts, 's' => app_web_sig($uid, $cmp, $key, $look, $lang, $ts)] + ($mic ? ['m' => 1] : []));
}
function app_web_in() {
	global $alias, $user_id, $core;
	$g = function ($k) { return is_string(@$_GET[$k]) ? $_GET[$k] : ''; };
	$uid = (int)$g('u'); $cmp = (int)$g('c'); $key = $g('k'); $ts = (int)$g('ts');
	header('Referrer-Policy: no-referrer');
	if ($alias || !isset(APP_WEB[$key]) || abs(time() - $ts) > 60 || !hash_equals(app_web_sig($uid, $cmp, $key, $g('th'), $g('l'), $ts), $g('s'))) { http_response_code(403); exit('none'); }
	$u = auth_user_by_id($uid);
	if (!$u || !app_web_can($uid, $cmp, $key)) { http_response_code(403); exit('none'); }
	$sec = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
	setcookie('bp_app', $g('th'), ['expires' => 0, 'path' => '/', 'secure' => $sec, 'samesite' => 'Lax']);
	setcookie('bp_mic', $g('m') === '1' ? '1' : '', ['expires' => 0, 'path' => '/', 'secure' => $sec, 'samesite' => 'Lax']); // программа микрофонға рұқсат бере алады (1.6.0-ден бастап)
	setcookie('ui_lang', $g('l'), time() + 3600 * 24 * 365, '/');
	$_SESSION['company'] = $cmp;
	$to = APP_WEB[$key][0];
	// Бұл телефонда бұрын кірген адамның өзі ме? Код қосулы болса, бірінші рет вебтің өз кіру беті (пароль мен код) ашылады
	if ((int)$user_id !== $uid) {
		if (wa_login_on('admin') && !trust_ok($u)) {
			$core->user_unset();
			$_SESSION['app_to'] = $to;
			header('location: /');
			exit();
		}
		auth_login($u);
	}
	header('location: '.$to);
	exit();
}
