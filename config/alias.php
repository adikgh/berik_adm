<?php
// Админ сайтының алиастары — бөлек папкасыз, бір код (dev сияқты, бірақ сол беттердің өзі). Хостты config/var.php анықтайды:
//   Раздача: dist.* / dst.* / dstb.*  → $dist
//   Кухня:   ktc.* / ktch.* / ktcb.*  → $ktc
// Әр алиаста: кіре алатын лауазымдар, тариф модулі (PLAN_SITE), басты бет, ашылатын беттер тізімі.
// Тізімде жоқ бет серверде жабық: бет болса басты бетке, get.php / POST болса 403 'none'.

$alias_cfgs = [
	'dist' => [
		'pos' => [1, 2, 3, 8], 'site' => 'dist', 'plan' => 'dst', 'home' => '/orders/dist/', 'name' => ['Dispatch', 'Раздача'],
		'pages' => [
			'/orders/dist/index.php', '/orders/dist/item.php', '/orders/dist/get.php', '/orders/dist/acc.php', '/orders/dist/couriers.php',
			'/kassa/index.php', '/kassa/get.php', '/kassa/cday_get.php', '/kassa/ksnap_get.php', '/kassa/couriers.php',
			'/pay/index.php', '/api/index.php',
			'/team/zp.php', '/team/zp_get.php', // Смена: Раздача курьерлерді белгілейді (user 2026-12-20)
		],
		// бұрынғы Раздача сілтемелері (курьер сайтындағы)
		'legacy' => ['/orders/index.php' => '/orders/dist/', '/orders/item.php' => '/orders/dist/item.php', '/users/index.php' => '/orders/dist/couriers.php'],
	],
	'ktc' => [
		'pos' => [1, 2, 3, 9], 'site' => 'ktch', 'plan' => 'ktc', 'home' => '/orders/kitchen/', 'name' => ['Kitchen', 'Кухня'],
		'pages' => [
			'/orders/kitchen/index.php', '/orders/kitchen/get.php',
			'/products/stop/index.php', '/products/stop/get.php',
			'/waybill/index.php', '/waybill/item.php', '/waybill/get.php', '/waybill/ai.php', '/waybill/print.php', '/waybill/revision.php',
			'/waybill/quick.php', '/waybill/photo.php', '/waybill/check.php', '/files/index.php', // «+» ▸ Накладной: фото, түгелдеу (config/qa.php)
			'/pay/index.php',
			'/team/zp.php', '/team/zp_get.php', // Смена: Шеф поварларды белгілейді (user 2026-12-20)
		],
		// бұрынғы Кухня сайтының сілтемелері
		'legacy' => ['/orders/index.php' => '/orders/kitchen/', '/stop/index.php' => '/products/stop/', '/revision/index.php' => '/waybill/revision.php', '/waybill/form.php' => '/waybill/item.php'],
	],
];
$alias = !empty($dist) ? 'dist' : (!empty($ktc) ? 'ktc' : '');
$alias_cfg = $alias ? $alias_cfgs[$alias] : null;
if ($alias_cfg && !defined('PLAN_SITE')) define('PLAN_SITE', $alias_cfg['plan']);

// core.php шақырады (компания анықталғаннан кейін)
function alias_gate() {
	global $alias, $alias_cfg, $core, $user, $user_id, $user_right, $my_companies, $company;
	if (!$alias_cfg) {
		// Негізгі админ хосты: Раздача мен Кухня экрандары тек өз хостында ашылады
		$self = '/' . ltrim(str_replace('\\', '/', (string)@$_SERVER['SCRIPT_NAME']), '/');
		if (preg_match('~^/orders/(dist|kitchen)/~', $self)) {
			if (!empty($_POST) || basename($self) == 'get.php') { http_response_code(403); exit('none'); }
			header('location: /stats/');
			exit();
		}
		// 2026-12-08 рөлдер: Раздача (8) мен Повар (9) негізгі админге кірсе — өз хостына бірден кіргізіп жібереміз (alias_sso),
		// Поставщик (10) — тек өз накладнойлары (/supply/)
		$p = $user_id ? (int)@$user_right['positions_id'] : 0;
		// Шеф-повар Berik POS программасынан «+» ▸ Накладной ашады: сол терезе мен оның сұраулары ғана осы хостта істейді (app_add.php, config/app_web.php)
		require_once __DIR__.'/qa.php';
		if ($p == 9 && qa_chef($user_right) && ($self == '/get.php' ? isset($_GET['app_in']) : in_array($self, ['/app_add.php', '/waybill/quick.php', '/waybill/photo.php', '/waybill/check.php', '/files/index.php'], true))) return;
		if ($p == 8 || $p == 9) {
			if (!empty($_POST) || basename($self) == 'get.php') { http_response_code(403); exit('none'); }
			header('location: ' . alias_sso_url($p == 8 ? 'dist' : 'ktc', (int)$user_id));
			exit();
		}
		if ($p == 10 && !preg_match('~^/supply/|^/exit\.php$|^/get\.php$~', $self)) {
			if (!empty($_POST) || basename($self) == 'get.php') { http_response_code(403); exit('none'); }
			header('location: /supply/');
			exit();
		}
		if ($p == 10 && $self == '/get.php' && array_diff(array_keys($_GET), ['sign', 'sign_code', 'sign_resend', 'reset_send', 'reset_code', 'reset_pass'])) { http_response_code(403); exit('none'); }
		return;
	}

	// лауазым
	if ($user_id && (!$user_right || !in_array((int)$user_right['positions_id'], $alias_cfg['pos'], true))) {
		$core->user_unset();
		$user = []; $user_id = null; $user_right = 0; $my_companies = []; $company = 0;
	}

	// бұрынғы сілтемелер (файл жоқ болса да: Apache 404 → /index.php, сондықтан адрес бойынша)
	$q = (string)@$_SERVER['QUERY_STRING'];
	$q = $q !== '' ? '?' . $q : '';
	$path = (string)parse_url((string)@$_SERVER['REQUEST_URI'], PHP_URL_PATH);
	if (substr($path, -1) == '/') $path .= 'index.php';
	if (isset($alias_cfg['legacy'][$path])) { header('location: ' . $alias_cfg['legacy'][$path] . $q); exit(); }

	// бет
	$self = '/' . ltrim(str_replace('\\', '/', (string)@$_SERVER['SCRIPT_NAME']), '/');
	$open = array_merge(['/index.php', '/get.php', '/exit.php', '/acc/index.php', '/acc/get.php'], $alias_cfg['pages']);
	if (!in_array($self, $open, true)) {
		if (!empty($_POST) || preg_match('~(^|_)get\.php$|^ai\.php$~', basename($self))) { http_response_code(403); exit('none'); }
		header('location: ' . ($user_id ? $alias_cfg['home'] : '/'));
		exit();
	}

	// «Тек программа арқылы» қосулы компания: Раздача мен Повардың тапсырыс беттері жабық, программаға шақырады (config/app_only.php)
	if ($user_id && in_array((int)$user_right['positions_id'], [8, 9], true) && preg_match('~^/orders/(dist|kitchen)/~', $self)) {
		require_once __DIR__ . '/app_only.php';
		if (app_only_on($company) && !app_only_skip()) app_only_page(@$GLOBALS['ui_lang'] == 'ru', $alias == 'ktc'
			? ['/products/stop/' => t::w('Stop list', 'Стоп-лист'), '/waybill/revision.php' => t::w('Revision', 'Ревизия')] : ['/kassa/' => t::w('Cashbox', 'Касса')]);
	}

	// Кухня: накладной мен ревизия тек жоба (бұрынғы Кухня сайтындағыдай) — қабылдау, төлем, ревизияны аяқтау админде
	if ($alias == 'ktc') {
		// Бағасы көрінетін накладной беттері поварға жабық (user 2026-12-23). Шеф-повардікі «+» ▸ Накладной терезесінде, бағасыз. Ревизия ашық
		if ((int)@$user_right['positions_id'] === 9 && in_array($self, ['/waybill/index.php', '/waybill/item.php', '/waybill/print.php', '/waybill/get.php', '/waybill/ai.php'], true)) {
			if (in_array($self, ['/waybill/get.php', '/waybill/ai.php'], true)) { http_response_code(403); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'msg' => 'Кіру рұқсаты жоқ']); exit(); }
			header('location: /waybill/revision.php'); exit();
		}
		if ($self == '/waybill/get.php') {
			foreach (['unpost', 'pay', 'sync_sales', 'supplier_archive'] as $a) if (isset($_GET[$a])) { http_response_code(403); echo json_encode(['ok' => false, 'msg' => 'Кухняда рұқсат жоқ']); exit(); }
			$_POST['post'] = 0;
		}
		if ($self == '/waybill/revision.php') unset($_POST['finish']);
	}
}

// Раздача / Кухня хостына бір реттік кіру сілтемесі (60 с): негізгі хостта кірген адам қайта пароль жазбайды.
// Хост: adm.x → dist.x / ktc.x, admb.x → dstb.x / ktcb.x (cookie әр хостта бөлек)
function alias_sso_url($to, $uid) {
	$host = (string)@$_SERVER['HTTP_HOST'];
	$p = explode('.', $host, 2);
	$b = substr($p[0], -1) === 'b';
	$h = ($to == 'dist' ? ($b ? 'dstb' : 'dist') : ($b ? 'ktcb' : 'ktc')) . '.' . (isset($p[1]) ? $p[1] : '');
	$ts = time();
	$sch = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
	return $sch . '://' . $h . '/get.php?sso&u=' . (int)$uid . '&ts=' . $ts . '&s=' . alias_sso_sig($to, $uid, $ts);
}
// Кілт: auth_key әр хостта бөлек, сондықтан ортақ құпия (client_link_secret, sys_setting). Жоқ болса — ешбір сілтеме өтпейді
function alias_sso_sig($to, $uid, $ts) {
	require_once __DIR__ . '/client_link.php';
	if (CLIENT_LINK_SECRET === '') return bin2hex(random_bytes(20));
	return substr(hash_hmac('sha256', 'alias-sso|' . $to . '|' . (int)$uid . '|' . (int)$ts, CLIENT_LINK_SECRET), 0, 40);
}
// Alias хостында (get.php?sso): тексеріп кіргіземіз
function alias_sso_in() {
	global $alias, $alias_cfg;
	if (!$alias_cfg) { http_response_code(403); exit('none'); }
	$uid = (int)@$_GET['u']; $ts = (int)@$_GET['ts']; $s = (string)@$_GET['s'];
	$ok = $uid && abs(time() - $ts) <= 60 && hash_equals(alias_sso_sig($alias, $uid, $ts), $s);
	$u = $ok ? auth_user_by_id($uid) : null;
	if ($u && auth_staff_ok($uid, $alias_cfg['pos'])) auth_login($u);
	header('location: ' . ($u ? $alias_cfg['home'] : '/'));
	exit();
}
