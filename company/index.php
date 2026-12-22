<? include "../config/core.php";

	if (!$user_id) { header('location: /'); exit; }
	if (@$user_right['positions_id'] == 3) { header('location: /kassa/'); exit; }

	// Компания баптаулары: company және company_branch кестелеріндегі баптаулар бөлім-бөлім.
	// Әр бөлімнің өз «Сақтау» батырмасы. Негізгі (атауы, қала, код) тек көрінеді. Тек базада бар бағандар көрінеді (live мен локал әртүрлі болса да істейді).
	// Әзірлеуші баптаулары мұнда жоқ: code, number, ya_city, тариф/мерзім (start_dt, end_dt), филиалдың offline белгісі.
	// Кэшбэк, сыйлық, чек, QR, акциялар — өз беттерінде (төмендегі «Басқа баптаулар» сілтемелері).
	$cmp = (int)$company;
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	mysqli_report(MYSQLI_REPORT_OFF);

	// Аудармалар: бірінші ашылғанда site_word-қа 5 тілде жазылады (бар сөз өзгермейді)
	$cs_ver = 'cs:_v9';
	$W = include __DIR__.'/words.php';
	$wl = ['kz', 'en', 'uz', 'ky', 'ru'];
	if (mysqli_num_rows(sch::q("SHOW TABLES LIKE 'site_word'")) && !mysqli_num_rows(db::query("select id from site_word where name = '$cs_ver' and lang = 'kz'"))) {
		$vals = [];
		foreach ($W as $k => $tr) foreach ($wl as $i => $lg) if (isset($tr[$i]) && $tr[$i] !== '')
			$vals[] = "('".mysqli_real_escape_string(db::$connect, $k)."', '$lg', '".mysqli_real_escape_string(db::$connect, $tr[$i])."')";
		$vals[] = "('$cs_ver', 'kz', '1')";
		foreach (array_chunk($vals, 100) as $ch) db::query("INSERT IGNORE INTO site_word (`name`, `lang`, `txt`) VALUES ".implode(', ', $ch));
		t::$words = null; // жаңа сөздерді қайта оқысын
	}
	$w = function ($k) use ($W) { return t::w($k, isset($W[$k]) ? $W[$k][0] : $k); };
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };

	// Базада бар бағандар
	$cols = function ($tb) { $r = []; $q = sch::q("SHOW COLUMNS FROM `$tb`"); while ($q && $x = mysqli_fetch_assoc($q)) $r[$x['Field']] = 1; return $r; };
	$cc = $cols('company');
	if (!isset($cc['app_only']) && @db::query("ALTER TABLE `company` ADD COLUMN `app_only` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = жұмысшылар тек Berik POS программасымен істейді'")) { sch::reset('company'); $cc['app_only'] = 1; }
	$bc = $cols('company_branch');
	$has = function ($c) use ($cc) { return isset($cc[$c]); };
	$bhas = function ($c) use ($bc) { return isset($bc[$c]); };

	$types = [1 => ['delivery', 'cs:Delivery', 'fa-car'], 2 => ['yourself', 'cs:Takeaway', 'fa-walking'], 4 => ['coffee', 'cs:Cafe', 'fa-utensils'], 3 => ['service', 'cs:Service', 'fa-backpack']];
	$pays = ['transfer' => 'cs:Transfer', 'qr' => 'Kaspi QR', 'cash' => 'cs:Cash', 'mix' => 'cs:Mixed', 'unpaid' => 'cs:Unpaid'];
	$reds = [0, 5, 10];

	// Бизнес түрі (config/biz_types.php): шаблон таңдалса баптаулар соған сай қойылады
	require_once __DIR__.'/../config/biz_types.php';
	require_once __DIR__.'/../config/tables.php';
	$bt_on = $has('biz_type');
	// Бет түрге сай (bt::order_types, bt::page): biz_type NULL болса — бәрі бұрынғыдай
	$bt_t = $bt_on ? bt::load($cmp) : null;
	$ot = $bt_t ? bt::order_types($bt_t) : [];
	$pg = $bt_t ? bt::page($bt_t) : ['delivery' => true, 'multi_cart' => true, 'qr' => true, 'prepay' => false, 'tables' => true];
	// Бизнес түріне сай емес, бірақ қазір қосулы тұрғаны жасырылмайды, өшірілмейді: адам өзі шешеді
	$c0 = $cmp ? (mysqli_fetch_assoc(db::query("select * from company where id = '$cmp'")) ?: []) : [];
	$ot_col = [1 => 'delivery', 2 => 'yourself', 4 => 'coffee', 3 => 'service'];
	$ot_type = function ($tid) use ($ot) { return !$ot || !empty($ot[$tid]['use']); };
	$ot_use = function ($tid) { return true; }; // тапсырыс түрін бизнес түрі бұғаттамайды
	$ot_rare = function ($tid) use ($ot) { return $ot && !empty($ot[$tid]['rare']); };
	if ((int)@$c0['delivery']) $pg['delivery'] = true;
	if ((int)@$c0['coffee']) $pg['tables'] = true;
	if ((int)@$c0['multi_cart']) $pg['multi_cart'] = true;
	if (!$pg['qr'] && mysqli_num_rows(sch::q("SHOW TABLES LIKE 'company_menu'")) && (int)@mysqli_fetch_row(db::query("select is_on from company_menu where company_id = '$cmp'"))[0]) $pg['qr'] = true;
	$ot_name = function ($tid, $def) use ($ot, $w) { return $ot && !empty($ot[$tid]['w']) ? bt::w($ot[$tid]['w']) : $w($def); };

	$msg = ''; $err = '';
	$sw = function ($n) { return !empty($_POST[$n]) ? 1 : 0; };
	$e = function ($v) { return mysqli_real_escape_string(db::$connect, (string)$v); };
	// Точканы өшіруге бола ма: еш жерде қолданылмаған болса ғана (жаңа, қате қосылған точка). Жоқ кесте елемейді.
	$br_used = function ($bid) {
		foreach (['retail_orders', 'retail_shifts', 'company_staff', 'company_device', 'company_kassa_day', 'product_raw_stock', 'product_raw_move', 'waybill', 'revision', 'product', 'product_catalog', 'company_pnl', 'company_table', 'company_promo', 'company_delivery_zone', 'company_stop_list'] as $tb) {
			$q = db::query("select 1 from `$tb` where branch_id = '".(int)$bid."' limit 1");
			if ($q && $q !== true && mysqli_num_rows($q)) return true;
		}
		return false;
	};
	// Тариф: точка саны (0 = шексіз; тариф белгісіз болса шектелмейді)
	$br_lim = class_exists('plan', false) && plan::$sub ? plan::lim('branch') : 0;

	if ($cmp && $_SERVER['REQUEST_METHOD'] == 'POST') {
		$sec = preg_replace('/[^a-z]/', '', (string)@$_POST['sec']);
		if (!hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) $err = $w('cs:Reload');
		else {
			$set = [];
			// Компания атауы, қаласы, коды тек әзірлеуші (dev) панелінде өзгереді, мұнда сақталмайды
			if ($sec == 'biz') {
				// 2026-12-07: bid — точканың түрі (company_branch.biz_type); bid жоқ (точкасыз компания) — company.biz_type
				$bt_id = (int)@$_POST['biz_type']; $bt_bid = $bt_on ? (int)@$_POST['bid'] : 0;
				if ($bt_bid && !isset(bt::branches($cmp)[$bt_bid])) $err = $w('cs:Reload');
				elseif ($bt_bid && @$_POST['bt_mode'] === 'reset') {
					if (bt::reset_branch($cmp, $bt_bid)) $_SESSION['bt_msg'] = 'bt:Reset done';
				} elseif (!$bt_on || !isset(bt::types()[$bt_id])) $err = bt::w('bt:Pick first');
				else { // бар компанияда тек түр сақталады не керегі қосылады (ештеңе өшпейді); толық шаблон — тек жаңа компанияға
					$bt_mode = bt::mode($cmp, (string)@$_POST['bt_mode']);
					bt::apply($cmp, $bt_id, $bt_mode, $bt_bid); unset($_SESSION['ob_'.$cmp]);
					if (!$bt_bid && count(bt::branches($cmp)) < 2 && bt::col('company_branch', 'biz_type')) db::query("update company_branch set biz_type = NULL where company_id = '$cmp'"); // бір точка: түр компанияда
					$_SESSION['bt_msg'] = $bt_mode == 'type' ? 'bt:Saved type' : 'bt:Applied';
				}
				if (!$err) { header('location: /company/?saved=biz#'.($bt_bid ? 'br'.$bt_bid : 'c_biz')); exit; }
			} elseif ($sec == 'types') {
				// 2026-12-07: bid болса — сол точканың тапсырыс түрлері (company_branch), компания бағандары барлық точканың бірігуі болады
				$ot_bid = (int)@$_POST['bid'];
				if ($ot_bid && (!bt::ot_ok() || !isset(bt::branches($cmp)[$ot_bid]))) $ot_bid = 0;
				$on = [];
				foreach ($types as $tid => $t) if ($has($t[0])) { $v = $ot_use($tid) ? $sw($t[0]) : 0; /* түрде жоқ әрі өшік тұрғаны қосылмайды; қосулы тұрғаны өзгермейді өзі */ $set[] = "`$t[0]` = '$v'"; if ($v) $on[] = $tid; }
				if ($has('table_mode') && ($ot_use(4) || (int)@$c0['table_mode'])) $set[] = "table_mode = '".$sw('table_mode')."'"; // өзі 0-ге түспейді
				if (!$on) { $err = $w('cs:At least one type'); $set = []; }
				elseif ($has('type_def')) { $td = (int)@$_POST['type_def']; if (!in_array($td, $on)) $td = $on[0]; $set[] = "type_def = '$td'"; }
				if (!$err && !$ot_bid && bt::ot_ok() && count(bt::branches($cmp)) < 2) // бір точка: тапсырыс түрлері компанияда
					db::query("update company_branch set ".implode(', ', array_map(function ($k) { return "`$k` = NULL"; }, bt::OT))." where company_id = '$cmp'");
				// Ресторан сервис % (2026-12-08): компанияда, «Залда» тапсырысына кассада қосылады
				if (!$err && $has('service_pct') && isset($_POST['service_pct'])) db::query("update company set service_pct = '".max(0, min(30, (int)$_POST['service_pct']))."' where id = '$cmp'");
				if (!$err && $ot_bid) {
					bt::ot_freeze($cmp);
					db::query("update company_branch set ".implode(', ', $set)." where id = '$ot_bid' and company_id = '$cmp'");
					bt::ot_union($cmp);
					header('location: /company/?saved=types#br'.$ot_bid); exit;
				}
			} elseif ($sec == 'app') {
				if ($has('app_only')) $set[] = "app_only = '".$sw('app_only')."'";
			} elseif ($sec == 'delivery') {
				if ($has('delivery_price')) $set[] = "delivery_price = '".max(0, min(1000000, (int)preg_replace('/\D+/', '', (string)@$_POST['delivery_price'])))."'";
				if ($has('kv')) $set[] = "kv = '".$sw('kv')."'";
			} elseif ($sec == 'pos') {
				if ($has('print')) $set[] = "`print` = '".$sw('print')."'";
				if ($has('red')) { $r = (int)@$_POST['red']; $set[] = "red = '".(in_array($r, $reds) ? $r : 0)."'"; }
				if ($has('show_branch')) $set[] = "show_branch = '".$sw('show_branch')."'";
				// бірнеше қатар: бұл түрде жоқ болса — тек бұрыннан қосулы болса ғана өзгереді (жаңадан қосылмайды)
				$mc_ok = $pg['multi_cart'] || ($has('multi_cart') && (int)@mysqli_fetch_assoc(db::query("select multi_cart from company where id = '$cmp'"))['multi_cart']);
				if ($has('multi_cart') && $mc_ok) $set[] = "multi_cart = '".$sw('multi_cart')."'";
				if ($mc_ok && $has('multi_cart_max') && isset($_POST['multi_cart_max'])) $set[] = "multi_cart_max = '".max(2, min(15, (int)$_POST['multi_cart_max']))."'";
			// Telegram (chat_send, chat_id) — тек dev өзгертеді, мұнда сақталмайды
			} elseif ($sec == 'xpay') {
				// Kaspi онлайн төлем: тек төлем түрлері мен предоплата сомасы (кілт, касса аты — dev панелінде)
				if (mysqli_num_rows(sch::q("SHOW TABLES LIKE 'company_xpay'")) && mysqli_num_rows(db::query("select company_id from company_xpay where company_id = '$cmp'"))) {
					$pre = max(0, min(1000000, (int)preg_replace('/\D+/', '', (string)@$_POST['prepay_sum'])));
					$ap = $sw('allow_prepay'); $af = $sw('allow_full'); $al = $sw('allow_later');
					if ($ap && !$pre) $err = t::w('xp:Need prepay', 'Предоплата сомасын жазыңыз.');
					elseif (!$ap && !$af && !$al) $err = t::w('xp:Need option', 'Кемінде бір төлем түрін қосыңыз.');
					else db::query("update company_xpay set prepay_sum = '$pre', allow_prepay = '$ap', allow_full = '$af', allow_later = '$al', upd_dt = now() where company_id = '$cmp'");
				}
			} elseif ($sec == 'branches') {
				// 2026-12-05: точка бойынша бөлек мәзір, ортақ шығынды бөлу (ОПиУ)
				if ($has('branch_menu')) $set[] = "branch_menu = '".$sw('branch_menu')."'";
				// Тапсырыс нөмірлеу: 0 точка бойынша бөлек (белгісі company_branch.code), 1 ортақ нөмір
				if ($has('order_num_mode') && isset($_POST['order_num_mode'])) {
					$onm = (int)$_POST['order_num_mode']; $set[] = "order_num_mode = '".(in_array($onm, [0, 1], true) ? $onm : 0)."'";
					if ($onm == 0 && $bhas('code')) foreach ((array)@$_POST['br_code'] as $bid => $v) {
						$v = mb_substr(preg_replace('/[^\p{L}\p{N}\-]/u', '', (string)$v), 0, 5);
						db::query("update company_branch set code = ".($v === '' ? 'NULL' : "'".$e($v)."'")." where id = '".(int)$bid."' and company_id = '$cmp'");
					}
				}
				if ($has('cost_split')) { $cs = (string)@$_POST['cost_split']; $set[] = "cost_split = '".(in_array($cs, ['orders', 'sales', 'fixed'], true) ? $cs : 'orders')."'"; }
				if ($bhas('cost_share')) foreach ((array)@$_POST['cost_share'] as $bid => $v) {
					$bid = (int)$bid; $v = trim(str_replace(',', '.', (string)$v));
					db::query("update company_branch set cost_share = ".($v === '' ? 'NULL' : "'".max(0, min(100, round((float)$v, 2)))."'")." where id = '$bid' and company_id = '$cmp'");
				}
			} elseif ($sec == 'bset') {
				// 2026-12-07: точканың касса/жеткізу баптаулары (2+ точка). Компаниямен бірдей мән NULL болып жазылады (bt::bs_save)
				$bid = (int)@$_POST['id'];
				if ($bid && bt::bs_ok() && bt::multi($cmp) && isset(bt::branches($cmp)[$bid])) {
					$v = [];
					if (isset($_POST['print'])) $v['print'] = $sw('print');
					if (isset($_POST['red'])) { $r = (int)$_POST['red']; $v['red'] = in_array($r, $reds) ? $r : 0; }
					if (isset($_POST['multi_cart'])) $v['multi_cart'] = $sw('multi_cart');
					if (isset($_POST['multi_cart_max'])) $v['multi_cart_max'] = max(2, min(15, (int)$_POST['multi_cart_max']));
					if (isset($_POST['kv'])) $v['kv'] = $sw('kv');
					if (isset($_POST['delivery_price'])) $v['delivery_price'] = max(0, min(1000000, (int)preg_replace('/\D+/', '', (string)$_POST['delivery_price'])));
					if (isset($_POST['menu_order_on'])) $v['menu_order_on'] = $sw('menu_order_on');
					if (isset($_POST['menu_min_sum'])) $v['menu_min_sum'] = max(0, min(1000000, (int)preg_replace('/\D+/', '', (string)$_POST['menu_min_sum'])));
					bt::bs_save($cmp, $bid, $v);
				}
				header('location: /company/?saved=bset#br'.$bid); exit;
			} elseif ($sec == 'addbr') {
				// 2026-12-07: «Точкаларға бөлу» / «Точка қосу». Жаңа точканың баптаулары NULL = компанияның мәні.
				$bn = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)@$_POST['name']))), 0, 100);
				$n = (int)@mysqli_fetch_row(db::query("select count(*) from company_branch where company_id = '$cmp'"))[0];
				if ($bn === '') $err = $w('cs:Enter name');
				elseif ($br_lim && $n >= $br_lim) $err = sprintf($w('cs:Point limit'), $br_lim);
				else {
					if ($n == 1) { // бөлу: 1-точка компанияның қазіргі баптауларымен қалсын (бір точкада қолданылмаған ескі мәндер тазаланады)
						$nul = [];
						foreach (array_merge(['biz_type', 'receipt_cfg'], bt::OT, array_diff(bt::BS, ['chat_id', 'chat_send', 'tg_title'])) as $k) if ($bhas($k)) $nul[] = "`$k` = NULL";
						if ($nul) db::query("update company_branch set ".implode(', ', $nul)." where company_id = '$cmp'");
					}
					$cl = ['company_id' => "'$cmp'", 'name' => "'".$e($bn)."'"];
					if ($bhas('number')) $cl['number'] = "'".((int)@mysqli_fetch_row(db::query("select max(number) from company_branch where company_id = '$cmp'"))[0] + 1)."'";
					if ($bhas('address')) $cl['address'] = "'".$e(mb_substr(trim(strip_tags((string)@$_POST['address'])), 0, 255))."'";
					if ($bhas('kind')) $cl['kind'] = "'".((int)@$_POST['kind'] == 2 ? 2 : 1)."'";
					db::query("insert into company_branch (`".implode('`, `', array_keys($cl))."`) values (".implode(', ', $cl).")");
					$nb = (int)mysqli_insert_id(db::$connect);
					if ($nb) { header('location: /company/?saved=addbr#br'.$nb); exit; }
					$err = $w('cs:Reload');
				}
			} elseif ($sec == 'delbr') {
				// Тек бос точка (тапсырыс, қызметкер, қалдық т.б. жоқ) және негізгі емес
				$bid = (int)@$_POST['id']; $bl = bt::branches($cmp);
				if ($bid && isset($bl[$bid]) && count($bl) > 1 && $bid != bt::main_branch($cmp) && !$br_used($bid)) {
					db::query("delete from company_branch where id = '$bid' and company_id = '$cmp'");
					header('location: /company/?saved=delbr#'.(count($bl) > 2 ? 'branches' : 'c_main')); exit;
				}
				$err = $w('cs:Point used');
			} elseif ($sec == 'branch') {
				$bid = (int)@$_POST['id'];
				$own = $bid ? mysqli_num_rows(db::query("select id from company_branch where id = '$bid' and company_id = '$cmp'")) : 0;
				$bset = [];
				if ($own) {
					$bn = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)@$_POST['name']))), 0, 100);
					if ($bn !== '') $bset[] = "name = '".$e($bn)."'";
					if ($bhas('address')) $bset[] = "address = '".$e(mb_substr(trim(strip_tags((string)@$_POST['address'])), 0, 255))."'";
					if ($bhas('pay_types')) {
						$pt = array_values(array_intersect(array_keys($pays), (array)@$_POST['pay_types']));
						if (!$pt) $err = $w('cs:Pay one');
						else {
							$bset[] = "pay_types = ".(count($pt) == count($pays) ? 'NULL' : "'".implode(',', $pt)."'"); // бәрі белгіленсе — бос (барлығы)
							if ($bhas('pay_default')) { $pd = (string)@$_POST['pay_default']; $bset[] = "pay_default = ".(in_array($pd, $pt, true) ? "'$pd'" : 'NULL'); }
						}
					}
					if ($bhas('print_width')) { $pw = (int)@$_POST['print_width']; $bset[] = "print_width = ".(in_array($pw, [58, 80]) ? "'$pw'" : 'NULL'); }
					if ($bhas('kind') && isset($_POST['kind'])) $bset[] = "kind = '".((int)$_POST['kind'] == 2 ? 2 : 1)."'"; // 1 бренд (бір ғимарат), 2 бөлек орын
					if ($bhas('print_title')) { $ptl = mb_substr(trim(strip_tags((string)@$_POST['print_title'])), 0, 100); $bset[] = "print_title = ".($ptl === '' ? 'NULL' : "'".$e($ptl)."'"); }
					if (!$err && $bset) db::query("update company_branch set ".implode(', ', $bset)." where id = '$bid' and company_id = '$cmp'");
				}
				if (!$err) { header('location: /company/?saved=branch'.$bid.'#br'.$bid); exit; }
			}
			if (!$err && $set) db::query("update company set ".implode(', ', $set)." where id = '$cmp'");
			if (!$err) { header('location: /company/?saved='.$sec.'#'.$sec); exit; }
		}
	}
	if (@$_GET['saved']) $msg = $_GET['saved'] == 'biz' ? bt::w((string)(@$_SESSION['bt_msg'] ?: 'bt:Applied')) : ($_GET['saved'] == 'addbr' ? $w('cs:Point added') : ($_GET['saved'] == 'delbr' ? $w('cs:Point removed') : $w('cs:Saved')));
	if ($err) $msg = $err;

	$c = $cmp ? mysqli_fetch_assoc(db::query("select * from company where id = '$cmp'")) : null;
	$xp = ($cmp && mysqli_num_rows(sch::q("SHOW TABLES LIKE 'company_xpay'"))) ? mysqli_fetch_assoc(db::query("select * from company_xpay where company_id = '$cmp'")) : null;
	$xp_on = $xp && (int)$xp['is_on'] && $xp['api_key'] !== '';
	$branches = [];
	if ($c) { $q = db::query("select * from company_branch where company_id = '$cmp' order by number is null, number, id"); while ($q && $r = mysqli_fetch_assoc($q)) $branches[] = $r; }
	// 2026-12-07: бір точкалы компанияда «точка» бөлінбейді: бизнес түрі мен тапсырыс түрлері — компания баптауы (Негізгі), төлем мен чек — Касса табында.
	// 2+ точка болғанда «Точка» табы шығады, жаңа точка бос (компанияның мәні) болып басталады.
	$multi = count($branches) > 1;
	$br_full = $br_lim && count($branches) >= $br_lim;

	// Қате болса — жазылғанын қайта көрсетеміз (бет тазаланбасын)
	if ($err && $c && !in_array(@$sec, ['branch', 'addbr', 'delbr'], true)) foreach ($_POST as $k => $v) if (isset($cc[$k]) && is_scalar($v)) $c[$k] = $v;

	// Ауыстырғыш (lc_sw стилі loyalty.css-тен)
	$swh = function ($name, $on, $title, $note = '', $tg = false, $dis = false) use ($w) {
		if ($dis) $on = false; // бизнес түрінде қолданылмайды: өшік, қосуға болмайды
		return '<label class="cmp_opt'.($dis ? ' bt_na' : '').'">'
			.'<span class="cmp_opt_t"><b>'.$title.'</b>'.($note !== '' ? '<small>'.$note.'</small>' : '').'</span>'
			.'<span class="lc_sw"><input type="hidden" name="'.$name.'" value="0"><input type="checkbox" name="'.$name.'" value="1"'.($on ? ' checked' : '').($tg ? ' data-tg="'.$tg.'"' : '').($dis ? ' disabled' : '').'><i></i>'
			.'<span class="lc_sw_t">'.($on ? $w('cs:On') : $w('cs:Off')).'</span></span>'
			.'</label>';
	};
	$form = function ($sec) use ($h) {
		return '<form class="cl_box lc_set cmp_box" id="'.$sec.'" method="post" autocomplete="off" data-ajx=".cmp_page" data-ajx-msg=".cmp_msg">'
			.'<input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'"><input type="hidden" name="sec" value="'.$sec.'">';
	};
	$save = '<div class="lc_save"><button type="submit" class="cl_btn cl_btn_green"><i class="fal fa-check"></i> '.$w('cs:Save').'</button></div>';

	// site setting
	$menu_name = 'company';
	$page_name = $W['Company settings'][0];
	$page_key = 'Company settings';
	$css = ['clients', 'loyalty', 'company'];
	$js = ['company'];
?>
<? include "../block/header.php"; ?>

<style>
.cmp_cats{position:sticky;top:0;z-index:5;display:flex;gap:4px;overflow-x:auto;margin:0 0 14px;padding:6px;background:#fff;border:1px solid #e6e8e4;border-radius:16px;scrollbar-width:none;-webkit-overflow-scrolling:touch}
.cmp_cats::-webkit-scrollbar{display:none}
.cmp_cats a{flex:0 0 auto;display:inline-flex;align-items:center;gap:8px;height:44px;padding:0 16px;border-radius:11px;color:#545a56;font-size:15px;font-weight:600;white-space:nowrap;border:0;outline:none;text-decoration:none;transition:background-color .2s cubic-bezier(.22,1,.36,1),color .2s cubic-bezier(.22,1,.36,1)}
.cmp_cats a i{font-size:16px;color:#767c78;transition:color .2s}
.cmp_cats a:hover{background:#f1f3f0;color:#1c1f1d}
.cmp_cats a.on{background:#e7f5ee;color:#08794b}
.cmp_cats a.on i{color:#0c8f59}
.cmp_cats a:focus-visible{box-shadow:0 0 0 2px #0c8f59 inset}
@media (max-width:760px){.cmp_cats{margin:0 -16px 12px;border-radius:0;border-left:0;border-right:0;padding:6px 12px}.cmp_cats a{height:40px;padding:0 12px;font-size:14px}}
.cmp_page .cmp_h2{scroll-margin-top:64px}
.cmp_tab>.cmp_h2{display:none}
.cmp_tab[hidden]{display:none}
.cmp_tab{padding-top:8px}
.bt_cur{font-size:14px;color:#767c78}.bt_cur b{color:#1c1f1d}
.bt_grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:10px;margin:14px 0 4px}
.bt_card{position:relative;display:flex;gap:12px;align-items:flex-start;padding:14px;border:1px solid #e6e8e4;border-radius:14px;background:#fff;cursor:pointer;transition:border-color .2s cubic-bezier(.22,1,.36,1),background-color .2s cubic-bezier(.22,1,.36,1)}
.bt_card:hover{border-color:#c9cdc8}
.bt_card input{position:absolute;opacity:0;pointer-events:none}
.bt_card.bt_sel{border-color:#0c8f59;background:#f3faf6;box-shadow:0 0 0 1px #0c8f59 inset}
.bt_card:focus-within{box-shadow:0 0 0 2px #0c8f59}
.bt_card_cur::after{content:'';position:absolute;top:10px;right:10px;width:8px;height:8px;border-radius:50%;background:#0c8f59}
.bt_ic{flex:none;width:40px;height:40px;display:flex;align-items:center;justify-content:center;border-radius:11px;background:#f1f3f0;font-size:22px;line-height:1}
.bt_tx{display:flex;flex-direction:column;gap:4px;min-width:0}
.bt_tx b{font-size:15px;color:#1c1f1d}
.bt_tx small{font-size:13px;line-height:1.4;color:#767c78}
.bt_diff{margin-top:16px;padding:14px 16px;border-radius:14px;background:#f7f8f6}
.bt_diff[hidden]{display:none}
.bt_btns{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:flex-end}.bt_btns small{flex:1 1 260px}
.bt_dh{font-weight:700;margin-bottom:8px;color:#1c1f1d}
.bt_dl{list-style:none;margin:0;padding:0;display:flex;flex-direction:column}
.bt_dl li{display:grid;grid-template-columns:minmax(0,1fr) auto auto auto;gap:8px;align-items:baseline;font-size:14px;padding:7px 0;border-bottom:1px solid #e6e8e4}
.bt_dl li:last-child{border-bottom:0}
.bt_dl span{color:#545a56}.bt_dl s{color:#9a9f9b}.bt_dl i{color:#9a9f9b;font-size:12px}.bt_dl b{color:#08794b}
.bt_hint{display:flex;flex-wrap:wrap;gap:6px 18px;margin-top:12px;font-size:14px;color:#545a56}
.bt_hint small{flex-basis:100%;color:#9a9f9b;font-size:12px}
.bt_hint a{color:#08794b}
.bt_fit{display:inline-block;margin-left:6px;padding:2px 8px;border-radius:10px;background:#e7f5ee;color:#08794b;font-size:12px;font-weight:600;vertical-align:1px}
.cmp_opt.bt_na{cursor:not-allowed;opacity:.55}
.cmp_opt.bt_na .lc_sw{pointer-events:none}
.bt_tip{display:flex;gap:10px;align-items:flex-start;width:100%;padding:10px 12px;border-radius:12px;background:#fff8e6;color:#6b5310;font-size:14px;line-height:1.4;box-sizing:border-box}
.bt_tip i{margin-top:2px;opacity:1 !important}
.bt_main{display:inline-flex;align-items:center;gap:6px;font-size:15px;font-weight:700;color:#08794b}
.bt_main i{margin:0 !important;opacity:.6}
.bt_none{display:inline-flex;align-items:center;gap:10px;flex-wrap:wrap}
.bt_pick{height:32px;padding:0 12px;font-size:13px}
.cmp_grid1{grid-template-columns:minmax(0,1fr)}
.cmp_sh{display:flex;align-items:center;gap:8px;margin:0;padding:14px 0 4px;font-size:15px;font-weight:700;color:#1c1f1d}
.cmp_sh i{color:#767c78}
.cmp_br>form+form,.cmp_br>.bt_box+form{border-top:1px solid #e6e8e4}
.bt_box{padding:12px 0 14px}
.bt_head{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px}
.bt_lbl{font-size:15px;font-weight:700;color:#1c1f1d}.bt_lbl i{color:#767c78;margin-right:4px}
.bt_src{padding:2px 8px;border-radius:10px;background:#f1f3f0;color:#545a56;font-size:12px;font-weight:600}
.bt_src_m{background:#e7f5ee;color:#08794b}
.bt_head .bt_tgl{margin-left:auto}
.bt_pnl{margin-top:12px}.bt_pnl[hidden]{display:none}
.bt_badge{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:12px;background:#e7f5ee;color:#08794b;font-size:13px;font-weight:700;white-space:nowrap}
.cmp_lead{margin:-2px 2px 12px;font-size:14px;color:#767c78}
.cmp_more{margin-top:6px;border-top:1px solid #e6e8e4;padding-top:10px}
.cmp_more>summary{cursor:pointer;font-size:14px;font-weight:600;color:#545a56;list-style:none;padding:4px 0}
.cmp_more>summary::-webkit-details-marker{display:none}
.cmp_more>summary::before{content:'+';display:inline-block;width:16px;color:#0c8f59;font-weight:700}
.cmp_more[open]>summary::before{content:'−'}
@media (max-width:760px){.bt_grid{grid-template-columns:1fr}.bt_dl li{font-size:13px}}
.cmp_addr p{margin:0 0 12px;font-size:14px;line-height:1.45;color:#545a56}
.cmp_addl{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px 16px}
.cmp_lim{font-size:14px;color:#6b5310}.cmp_lim a{color:#08794b;font-weight:600;white-space:nowrap}
.cmp_del{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 16px;padding:12px 0 4px;border-top:1px solid #e6e8e4}
.cmp_del small{flex:1 1 240px;font-size:13px;color:#767c78}
.cmp_del_b{display:inline-flex;align-items:center;gap:6px;height:36px;padding:0 12px;border:1px solid #f0d4d1;border-radius:10px;background:#fff;color:#b3261e;font:inherit;font-size:14px;font-weight:600;cursor:pointer;transition:background-color .2s}
.cmp_del_b:hover{background:#fdf1f0}
.cmp_pop{margin:auto;width:min(460px,calc(100% - 24px));max-height:calc(100% - 24px);overflow:auto;padding:0;border:0;border-radius:18px;background:#fff;color:#1c1f1d;box-shadow:0 20px 60px rgba(28,31,29,.25);box-sizing:border-box}
.cmp_pop>form{padding:20px}
.cmp_pop::backdrop{background:rgba(28,31,29,.45)}
.cmp_pop .lc_row{margin-bottom:12px}
.cmp_pop_h{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:6px}
.cmp_pop_h b{font-size:18px}
.cmp_pop_x{width:36px;height:36px;border:0;border-radius:10px;background:#f1f3f0;color:#545a56;font-size:16px;cursor:pointer}
.cmp_pop_n{margin:0 0 14px;font-size:14px;line-height:1.45;color:#545a56}
.cmp_kinds{margin:0 0 14px;padding:0;border:0;display:flex;flex-direction:column;gap:8px}
.cmp_kinds legend{padding:0;margin-bottom:6px}
.cmp_kind{position:relative;display:block;padding:12px 14px 12px 42px;border:1px solid #e6e8e4;border-radius:12px;cursor:pointer;transition:border-color .2s,background-color .2s}
.cmp_kind input{-webkit-appearance:radio;appearance:auto;position:absolute;left:14px;top:14px;width:18px;height:18px;margin:0;opacity:1;accent-color:#0c8f59}
.cmp_kind span{display:flex;flex-direction:column;gap:3px}
.cmp_kind b{font-size:15px}.cmp_kind small{font-size:13px;line-height:1.4;color:#767c78}
.cmp_kind:has(input:checked){border-color:#0c8f59;background:#f3faf6}
.cmp_pop_f{display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap}
.cmp_hall_sub{margin-left:28px;padding-left:12px;border-left:2px solid #e6e8e4}
</style>
<div class="bl_c cl_page lc_page cmp_page">

	<? if (!$c): ?>
		<div class="cl_box"><div class="cl_empty"><?=$w('cs:No company')?></div></div>
	<? else: ?>

	<? if ($msg): ?><div class="lc_msg cmp_msg<?=($err ? ' cmp_msg_err' : '')?>"><?=$h($msg)?></div><? endif ?>

	<? $dl_tab = ($has('delivery') ? (int)$c['delivery'] : $pg['delivery']) && !($multi && bt::bs_ok()) && ($has('delivery_price') || $has('kv')); ?>
	<nav class="cmp_cats"><a href="#c_main"><i class="fal fa-building"></i><?=t::w('xp:cat Main', 'Негізгі')?></a><? if ($multi): ?><a href="#branches"><i class="fal fa-store"></i><?=$h($bt_on ? bt::w('bt:Point') : $w('cs:Branches'))?></a><? endif ?><a href="#c_pos"><i class="fal fa-cash-register"></i><?=$w('cs:Cashbox')?></a><a href="#c_pay"><i class="fal fa-credit-card"></i><?=t::w('xp:cat Pay', 'Онлайн төлем')?></a><? if ($dl_tab): ?><a href="#c_dlv"><i class="fal fa-car"></i><?=$w('cs:Delivery')?></a><? endif ?><a href="#c_tg"><i class="fal fa-bell"></i><?=t::w('xp:cat Notify', 'Хабарламалар')?></a><a href="#c_other"><i class="fal fa-sliders-h"></i><?=$w('cs:Other settings')?></a></nav>

	<? // Тапсырыс түрлері (2026-12-07): $bid = 0 — компанияныкі (точкасыз не SQL салынбаған), әйтпесе сол точканікі ($cv — точканың нақты мәндері, $btp — точканың бизнес түрі)
	$t_has = false; foreach ($types as $t) if ($has($t[0])) $t_has = true;
	$ot_br = $t_has && $multi && bt::ot_ok();
	$bs_br = $multi && bt::bs_ok(); // 2+ точка: авто чек, Kaspi Red, бірнеше тапсырыс, жеткізу — әр точкада
	$types_box = function ($bid, $cv, $btp) use ($types, $has, $h, $w, $swh, $save, $ot_use, $form, $c) {
		$ot = $btp ? bt::order_types($btp) : [];
		$ot_name = function ($tid, $def) use ($ot, $w) { return $ot && !empty($ot[$tid]['w']) ? bt::w($ot[$tid]['w']) : $w($def); };
		$ot_rare = function ($tid) use ($ot) { return $ot && !empty($ot[$tid]['rare']); }; ?>
		<?=($bid ? '<form class="cmp_brs" id="ty'.$bid.'" method="post" autocomplete="off" data-ajx=".cmp_page" data-ajx-msg=".cmp_msg"><input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'"><input type="hidden" name="sec" value="types"><input type="hidden" name="bid" value="'.$bid.'">' : $form('types'))?>

			<div class="<?=($bid ? 'cmp_sh' : 'cl_box_h')?>"><div><i class="fal fa-list-ul"></i> <?=$w('cs:Order types')?></div></div>

			<div class="lc_body cmp_types">

				<? foreach ($types as $tid => $t): if (!$has($t[0])) continue; $tu = $ot_use($tid);

					$tl = '<i class="far '.$t[2].' cmp_ti"></i>'.$h($ot_name($tid, $t[1])).($tu && !empty($ot[$tid]['fit']) ? ' <span class="bt_fit">'.bt::w('bt:Fits type').'</span>' : ''); ?>

					<?=$swh($t[0], (int)$cv[$t[0]], $tl, $ot_rare($tid) ? bt::w('bt:Rare') : '', 't'.$tid, !$tu)?>

					<? if ($tid == 4): // Залда ішкі баптаулары: Залда өшік болса жасырын ?><div class="cmp_hall_sub" data-hall="t4"<?=(!(int)@$cv['coffee'] ? ' hidden' : '')?>><? endif ?>
					<? if ($tid == 4 && $tu && $has('table_mode')): // Залда: үстел нөмірімен (iiko сияқты) не нөмірсіз ?>

					<div class="cmp_sub"><?=$swh('table_mode', (int)$cv['table_mode'], '<i class="far fa-chair cmp_ti"></i>'.$h(bt::w('bt:Table mode')), $h(tbl::w('tb:mode_note')).(tbl::ok() ? ' <a href="/tables/">'.$h(tbl::w('tb:Manage')).' ›</a>' : ''))?></div>

					<? endif ?>

					<? if ($tid == 4 && $tu && $has('service_pct')): // ресторан сервис % ?>
					<div class="cmp_sub" style="display:flex;align-items:center;justify-content:space-between;gap:10px"><label class="cl_lbl"><i class="far fa-concierge-bell cmp_ti"></i><?=$h(t::w('Service charge % (dine-in)', 'Сервис % (залда)'))?></label>
						<input type="number" name="service_pct" class="cl_inp" min="0" max="30" value="<?=(int)@$c['service_pct']?>" style="width:80px"></div>
					<? endif ?>
					<? if ($tid == 4): ?></div><? endif ?>
				<? endforeach ?>

				<? if ($has('type_def')): // кассадағыдай: стандарт түр өшік болса — бірінші қосулысы

					$tdc = (int)$cv['type_def']; $t_on = []; foreach ($types as $tid => $t) if ($has($t[0]) && (int)$cv[$t[0]] && $ot_use($tid)) $t_on[] = $tid;

					if (!in_array($tdc, $t_on) && $t_on) $tdc = $t_on[0]; ?>

				<div class="lc_row">

					<label class="cl_lbl"><?=$w('cs:Default type2')?></label>
					<select name="type_def" class="cl_inp cmp_inp cmp_tdef" data-off="<?=$h(t::w('Off: turn it on above', 'өшік, жоғарыда қосыңыз'))?>">

						<? foreach ($types as $tid => $t): if (!$has($t[0]) || !$ot_use($tid)) continue; ?>

							<option value="<?=$tid?>" data-n="<?=$h($ot_name($tid, $t[1]))?>"<?=($tdc == $tid ? ' selected' : '')?><?=(!(int)$cv[$t[0]] ? ' disabled' : '')?>><?=$h($ot_name($tid, $t[1])).(!(int)$cv[$t[0]] ? ' — '.$h(t::w('Off: turn it on above', 'өшік, жоғарыда қосыңыз')) : '')?></option>

						<? endforeach ?>

					</select>

					<div class="cl_small"><?=$w('cs:types_note')?></div>

				</div>

				<? endif ?>

			</div>

			<?=$save?>

		</form>
	<? };
	// Бизнес түрі (2026-12-07): әр точканың өз түрі. $bid = 0 — точкасыз компания (company.biz_type)
	$bt_all = bt::types(); $bt_brs = $bt_on ? bt::branches($cmp) : []; $bt_mb = $bt_on ? bt::main_branch($cmp) : 0; $bt_multi = count($bt_brs) > 1;
	$bt_new = $bt_on && bt::is_new($cmp);
	$bt_box = function ($bid) use ($c, $cmp, $h, $bt_all, $bt_brs, $bt_mb, $bt_multi, $bt_new) {
		if ($bid) { $x = $bt_brs[$bid]; $eff = $x['type']; $cur = $x['own'] ?: ($bid == $bt_mb ? $eff : 0); $inh = !$x['own'] && $eff && $bid != $bt_mb; }
		else { $cur = $eff = (int)$c['biz_type']; $inh = false; }
		$full = $bt_new && !$bt_multi; $dm = $full ? 'full' : 'add'; ?>
		<form class="bt_box" method="post" autocomplete="off" data-ajx=".cmp_page" data-ajx-msg=".cmp_msg">
			<input type="hidden" name="csrf" value="<?=$h($_SESSION['csrf'])?>"><input type="hidden" name="sec" value="biz"><input type="hidden" name="bid" value="<?=(int)$bid?>"><input type="hidden" name="bt_mode" value="type">
			<div class="bt_head">
				<span class="bt_lbl"><i class="fal fa-store-alt"></i> <?=bt::w('bt:Business type')?></span>
				<? if ($eff): ?><b class="bt_main"><?=$bt_all[$eff][1]?> <?=$h(bt::name($eff))?></b><? else: ?><b class="bt_none"><?=bt::w('bt:Not set')?></b><? endif ?>
				<? if ($inh): ?><small class="bt_src"><?=bt::w('bt:Like main')?></small><? elseif ($bid && $bt_multi && $bid == $bt_mb): ?><small class="bt_src bt_src_m"><?=bt::w('bt:Main point')?></small><? endif ?>
				<button type="button" class="cl_btn bt_pick bt_tgl" aria-expanded="<?=($eff ? 'false' : 'true')?>"><?=bt::w($eff ? 'bt:Change' : 'bt:Choose type')?></button>
			</div>
			<div class="bt_pnl"<?=($eff ? ' hidden' : '')?>>
				<div class="cl_small"><?=$h(bt::w($bid ? 'bt:point_note' : 'bt:type_note'))?><?=($bid && $bt_multi && $bid == $bt_mb ? ' '.$h(bt::w('bt:main_note')) : '')?></div>
				<div class="bt_grid" role="radiogroup">
					<? foreach ($bt_all as $tid => $bt): ?>
					<label class="bt_card<?=($cur == $tid ? ' bt_card_cur bt_sel' : '')?>">
						<input type="radio" name="biz_type" value="<?=$tid?>"<?=($cur == $tid ? ' checked' : '')?>>
						<span class="bt_ic" aria-hidden="true"><?=$bt[1]?></span>
						<span class="bt_tx"><b><?=$h(bt::name($tid))?></b><small><?=$h(bt::desc($tid))?></small></span>
					</label>
					<? endforeach ?>
				</div>
				<? foreach ($bt_all as $tid => $bt): $df = array_values(array_filter(bt::diff($cmp, $tid, $dm, $bid), function ($d) { return $d[0] !== bt::w('bt:Business type'); })); $pgf = bt::preset($tid)['gift']; ?>
				<div class="bt_diff" data-bt="<?=$tid?>" hidden>
					<div class="bt_dh"><?=bt::w($full ? 'bt:Full' : 'bt:Fill')?> · <?=$h(bt::name($tid))?></div>
					<? if (!$df): ?><div class="cl_small"><?=bt::w('bt:No changes')?></div><? else: ?>
					<ul class="bt_dl">
						<? foreach ($df as $d): ?><li><span><?=$h($d[0])?></span><s><?=$h($d[1])?></s><i class="far fa-arrow-right"></i><b><?=$h($d[2])?></b></li><? endforeach ?>
					</ul>
					<? endif ?>
					<div class="bt_hint">
						<span><?=bt::w('bt:Suggested plan')?>: <b><?=$h($bt[2])?></b></span>
						<span><?=bt::w('bt:Suggested grammovka')?>: <b><?=$h(bt::w('bt:'.$bt[3]))?></b></span>
						<? if ($pgf): ?><span><a href="/clients/gift.php"><?=$h(str_replace('{n}', $pgf, bt::w('bt:Suggested gift')))?></a></span><? endif ?>
						<? if (bt::preset($tid)['cashback']): ?><span><a href="/clients/cashback.php"><?=$h(bt::w('bt:Suggested cashback'))?></a></span><? endif ?>
						<small><?=bt::w('bt:hint_note2')?></small>
					</div>
				</div>
				<? endforeach ?>
				<div class="lc_save bt_btns">
					<small class="cl_small"><?=$h(bt::w('bt:save_note').' '.bt::w($full ? 'bt:full_note' : 'bt:fill_note'))?></small>
					<? if ($bid && $bt_brs[$bid]['own'] && $bid != $bt_mb): ?><button type="submit" class="cl_btn cl_btn_light bt_apply" data-mode="reset"><i class="fal fa-undo"></i> <?=bt::w('bt:Reset to company')?></button><? endif ?>
					<button type="submit" class="cl_btn cl_btn_light bt_apply bt_need" data-mode="type" disabled><i class="fal fa-check"></i> <?=bt::w('bt:Save type')?></button>
					<button type="submit" class="cl_btn cl_btn_green bt_apply bt_need" data-mode="<?=$dm?>" disabled><i class="fal fa-magic"></i> <?=bt::w($full ? 'bt:Full' : 'bt:Fill')?></button>
				</div>
			</div>
		</form>
	<? }; ?>


	<section class="cmp_tab" data-tab="c_main">
	<div class="cmp_h2" id="c_main"><i class="fal fa-building"></i> <?=t::w('xp:cat Main', 'Негізгі')?></div>
	<p class="cmp_lead"><?=$w('cs:lead_c_main')?></p>
	<div class="cmp_grid">

		<? // 1. Негізгі ?>
		<div class="cl_box lc_set cmp_box" id="main">
			<div class="cl_box_h"><div><i class="fal fa-building"></i> <?=$w('cs:General')?></div></div>
			<div class="lc_body">
				<div class="cmp_info">
					<div><span><?=$w('cs:Company name')?></span><b><?=$h($c['name'] ?: '—')?></b></div>
					<? if ($has('city')): ?><div><span><?=$w('cs:City')?></span><b><?=$h(mb_convert_case((string)$c['city'], MB_CASE_TITLE, 'UTF-8') ?: '—')?></b></div><? endif ?>
					<? if ($has('code')): ?><div><span><?=$w('cs:Code')?></span><b><?=$h(ltrim((string)$c['code'], '#') ?: '—')?></b></div><? endif ?>
					<? if ($bt_on): ?><div><span><?=bt::w('bt:Business type')?></span><? if ($bt_t): ?><a class="bt_main" href="#<?=($multi ? 'branches' : 'c_biz')?>"><?=bt::types()[$bt_t][1]?> <?=$h(bt::name($bt_t))?> <i class="far fa-angle-right"></i></a><? else: ?><b class="bt_none"><?=bt::w('bt:Not set')?> <a class="cl_btn bt_pick" href="#<?=($multi ? 'branches' : 'c_biz')?>"><?=bt::w('bt:Choose type')?></a></b><? endif ?></div><? endif ?>
				</div>
				<div class="cl_small"><?=$w('cs:info_note')?></div>
			</div>
		</div>

		<? if ($has('app_only')): // жұмысшылар тек программамен (config/app_only.php) ?>
		<?=$form('app')?>
			<div class="cl_box_h"><div><i class="fal fa-mobile"></i> <?=$w('cs:Staff app')?></div><a class="cmp_lnk" href="/team/att.php"><?=$w('cs:Attendance')?> <i class="far fa-angle-right"></i></a></div>
			<div class="lc_body">
				<?=$swh('app_only', (int)$c['app_only'], $w('cs:App only'), $w('cs:app_only_note'))?>
				<div class="cl_small"><?=$w('cs:app_only_who')?></div>
			</div>
			<?=$save?>
		</form>
		<? endif ?>
		<? if ($bt_on && !$multi): // бір точка: бизнес түрі — компания баптауы ?><div class="cl_box lc_set cmp_box cmp_br" id="c_biz"><? $bt_box(0); ?></div><? endif ?>
		<? if ($t_has && !$ot_br) $types_box(0, $c, $bt_t); // бір точка не SQL салынбаған: компанияның тапсырыс түрлері ?>

		<? if (!$multi && $branches): // бір точка: екінші точка қосу ?>
		<div class="cl_box lc_set cmp_box" id="c_split">
			<div class="cl_box_h"><div><i class="fal fa-store"></i> <?=$w('cs:Branches')?></div></div>
			<div class="lc_body cmp_addr">
				<p><?=$w('cs:split_note')?></p>
				<? if ($br_full): ?><p class="cmp_lim"><?=$h(sprintf($w('cs:Point limit'), $br_lim))?> <a href="/pay/"><?=$w('cs:Change plan')?> ›</a></p>
				<? else: ?><button type="button" class="cl_btn" data-pop="brpop"><i class="fal fa-plus"></i> <?=$w('cs:Split points')?></button><? endif ?>
			</div>
		</div>
		<? endif ?>

	</div>

	</section>

	<? ob_start(); // точкалар: 2+ болса «Точка» табында, бір болса Касса табында ?>
		<? // Точкалар: бөлек мәзір, нөмірлеу, ортақ шығынды бөлу (2+ точка не бұрыннан қосулы болса) ?>
		<? // 3б. Точкалар: бөлек мәзір және ортақ шығынды бөлу (2+ точка не бұрыннан қосулы болса)
		$br_all = []; $bq = db::query("select * from company_branch where company_id = '$cmp' order by number, id"); while ($bq && $bx = mysqli_fetch_assoc($bq)) $br_all[] = $bx;
		if (($has('branch_menu') || $has('order_num_mode')) && (count($br_all) > 1 || (int)@$c['branch_menu'])): $csp = $has('cost_split') ? (string)$c['cost_split'] : 'orders'; ?>
		<?=$form('branches')?>
			<div class="cl_box_h"><div><i class="fal fa-store"></i> <?=t::w('br:Branches', 'Точкалар')?></div><a class="cmp_lnk" href="/opiu/"><?=t::w('br:P&L', 'ОПиУ')?> <i class="far fa-angle-right"></i></a></div>
			<div class="lc_body">
				<? if ($has('order_num_mode') && count($br_all) > 1): $onm = (int)$c['order_num_mode']; ?>
				<div class="lc_row">
					<label class="cl_lbl"><?=t::w('on:Numbering', 'Тапсырыс нөмірі')?></label>
					<select name="order_num_mode" class="cl_inp cmp_inp" onchange="var f=this.form.querySelector('.on_mark');if(f)f.hidden=this.value!='0'">
						<? foreach ([0 => t::w('on:Separate', 'Точка бойынша бөлек'), 1 => t::w('on:Shared', 'Ортақ нөмір')] as $k => $n): ?>
						<option value="<?=$k?>"<?=($onm == $k ? ' selected' : '')?>><?=$h($n)?></option>
						<? endforeach ?>
					</select>
					<div class="cl_small"><?=t::w('on:note', 'Бөлек — әр точка 1-ден бастайды (бөлек ғимарат), белгісі толтырылса нөмір алдында шығады (Y-1, V-1). Ортақ — барлық точка бір ретпен (бір ас үй), белгісіз. Нөмір күнде 06:00-де 1-ден басталады.')?></div>
				</div>
				<? if ($bhas('code')): ?>
				<div class="on_mark"<?=($onm != 0 ? ' hidden' : '')?>>
					<? foreach ($br_all as $bx): ?>
					<div class="lc_row">
						<label class="cl_lbl"><?=$h($bx['name'])?> · <?=t::w('on:Mark', 'Белгі')?></label>
						<input type="text" name="br_code[<?=(int)$bx['id']?>]" class="cl_inp cmp_inp" maxlength="5" placeholder="Y-" value="<?=$h((string)$bx['code'])?>">
					</div>
					<? endforeach ?>
					<div class="cl_small"><?=t::w('on:mark_note', 'Мысалы Y- не V-. Бос қалса, белгісіз. Ең көбі 5 таңба: әріп, сан, сызықша.')?></div>
				</div>
				<? endif ?>
				<? endif ?>
				<? if ($has('branch_menu')): ?><?=$swh('branch_menu', (int)$c['branch_menu'], t::w('br:Separate menu', 'Точка бойынша бөлек мәзір'), t::w('br:separate_menu_note', 'Әр точканың өз тағамы мен бағасы. Кассада оператордың точкасының мәзірі шығады; точкасы жоқ адам кассаның үстінен точка таңдайды.'))?><? endif ?>
				<? if ($has('cost_split')): ?>
				<div class="lc_row">
					<label class="cl_lbl"><?=t::w('br:Cost split', 'Ортақ шығынды бөлу (аренда, коммуналка, жалақы)')?></label>
					<select name="cost_split" class="cl_inp cmp_inp" onchange="var f=this.form.querySelector('.br_fix');if(f)f.hidden=this.value!='fixed'">
						<? foreach (['orders' => t::w('br:By orders', 'Тапсырыс санына қарай'), 'sales' => t::w('br:By sales', 'Сатылым сомасына қарай'), 'fixed' => t::w('br:Fixed', 'Точкаға бекітілген %')] as $k => $n): ?>
						<option value="<?=$k?>"<?=($csp == $k ? ' selected' : '')?>><?=$h($n)?></option>
						<? endforeach ?>
					</select>
					<div class="cl_small"><?=t::w('br:cost_split_note', 'Мысалы 70 және 50 тапсырыс болса, ортақ шығын 58% мен 42% болып бөлінеді. Себес бөлінбейді: әр точка өзі сатқан тағамның граммовкасы бойынша.')?></div>
				</div>
				<? if ($bhas('cost_share')): ?>
				<div class="br_fix"<?=($csp != 'fixed' ? ' hidden' : '')?>>
					<? foreach ($br_all as $bx): ?>
					<div class="lc_row">
						<label class="cl_lbl"><?=$h($bx['name'])?></label>
						<div class="lc_num lc_num_sum"><input type="number" name="cost_share[<?=(int)$bx['id']?>]" class="cl_inp" min="0" max="100" step="0.01" value="<?=($bx['cost_share'] === null ? '' : $h($bx['cost_share'] + 0))?>"><span>%</span></div>
					</div>
					<? endforeach ?>
					<div class="cl_small"><?=t::w('br:fixed_note', 'Бос қалса, қалған пайыз тең бөлінеді.')?></div>
				</div>
				<? endif ?>
				<? endif ?>
			</div>
			<?=$save?>
		</form>
		<? endif ?>
	<? foreach ($branches as $b): $bid = (int)$b['id'];
		$bpt = trim((string)@$b['pay_types']); $bpt = $bpt === '' ? array_keys($pays) : array_map('trim', explode(',', $bpt)); ?>
		<div class="cl_box lc_set cmp_box cmp_br" id="br<?=$bid?>">
			<? if (!$multi): ?><div class="cl_box_h"><div><i class="fal fa-receipt"></i> <?=bt::w('bt:Pay and receipt')?></div></div><? else: ?>
			<div class="cl_box_h"><div><i class="fal fa-map-marker-alt"></i> <?=$h($b['name'])?></div><? if ($bt_on && $bt_brs[$bid]['type']): $bty = $bt_brs[$bid]['type']; ?><span class="bt_badge"><?=$bt_all[$bty][1]?> <?=$h(bt::name($bty))?></span><? endif ?></div>
			<? endif ?>
			<? if ($bt_on && $multi) $bt_box($bid); ?>
			<? if ($ot_br) $types_box($bid, bt::ot($cmp, $bid, $c), $bt_on ? $bt_brs[$bid]['type'] : 0); ?>
			<? if ($bs_br): // 2+ точка: касса мен жеткізу баптаулары әр точкада (мәндер — осы точкада қазір істейтіні)
				$bv = bt::ot($cmp, $bid, $c); $bpg = ($bt_on && $bt_brs[$bid]['type']) ? bt::page($bt_brs[$bid]['type']) : $pg;
				$b_mc = $has('multi_cart') && bt::bs_ok('multi_cart') && ($bpg['multi_cart'] || (int)$bv['multi_cart']);
				$b_dl = (int)@$bv['delivery'] && bt::bs_ok('delivery_price'); ?>
			<form class="cmp_brf" method="post" autocomplete="off" data-ajx=".cmp_page" data-ajx-msg=".cmp_msg">
				<input type="hidden" name="csrf" value="<?=$h($_SESSION['csrf'])?>"><input type="hidden" name="sec" value="bset"><input type="hidden" name="id" value="<?=$bid?>">
				<div class="cmp_sh"><div><i class="fal fa-cash-register"></i> <?=$w('cs:Point cashbox')?></div></div>
				<div class="lc_body">
					<? if ($has('print')): ?><?=$swh('print', (int)$bv['print'] == 1, $w('cs:Auto print'), $w('cs:auto_print_note'))?><? endif ?>
					<? if ($has('red')): $rv = (int)$bv['red']; $rr = $reds; if (!in_array($rv, $rr)) $rr[] = $rv; sort($rr); ?>
					<div class="lc_row">
						<label class="cl_lbl"><?=$w('cs:RED2')?></label>
						<div class="lc_chips cmp_chips">
							<input type="hidden" name="red" value="<?=$rv?>">
							<? foreach ($rr as $v): ?><button type="button" class="lc_chip<?=($rv == $v ? ' lc_chip_on' : '')?>" data-v="<?=$v?>"><?=($v ? $v.'%' : $w('cs:Hidden'))?></button><? endforeach ?>
						</div>
						<div class="cl_small"><?=$w('cs:red_note2')?></div>
					</div>
					<? endif ?>
					<? if ($b_mc): $mc = (int)$bv['multi_cart']; ?>
					<div class="lc_tg cmp_sub<?=($mc ? '' : ' lc_off')?>">
						<?=$swh('multi_cart', $mc, $w('cs:Multi cart2'), $w('cs:multi_cart_note'))?>
						<? if ($has('multi_cart_max')): ?><div class="lc_body cmp_sub_b"><div class="lc_row"><label class="cl_lbl"><?=$w('cs:Max carts')?></label><div class="lc_num"><input type="number" name="multi_cart_max" class="cl_inp" min="2" max="15" value="<?=max(2, min(15, (int)$bv['multi_cart_max'] ?: 15))?>"></div></div></div><? endif ?>
					</div>
					<? endif ?>
					<? if ($b_dl): ?>
					<? if ($has('kv')): ?><?=$swh('kv', (int)$bv['kv'], $w('cs:Address details'), $w('cs:kv_note'))?><? endif ?>
					<? if ($has('delivery_price')): ?>
					<div class="lc_row">
						<label class="cl_lbl"><?=$w('cs:Delivery price2')?></label>
						<div class="lc_num lc_num_sum"><input type="number" name="delivery_price" class="cl_inp" min="0" step="50" value="<?=(int)$bv['delivery_price']?>"><span>тг</span></div>
						<div class="cl_small"><?=$w('cs:delivery_price_note2')?> <a href="/delivery/"><?=$w('cs:Delivery zones')?> ›</a></div>
					</div>
					<? endif ?>
					<? endif ?>
					<? if ($pg['qr'] && bt::bs_ok('menu_order_on')): // QR мәзір қосулы компанияда ?>
					<?=$swh('menu_order_on', (int)$bv['menu_order_on'], $w('cs:QR orders'), $w('cs:qr_orders_note'))?>
					<div class="lc_row">
						<label class="cl_lbl"><?=$w('cs:QR min sum')?></label>
						<div class="lc_num lc_num_sum"><input type="number" name="menu_min_sum" class="cl_inp" min="0" step="100" value="<?=(int)$bv['menu_min_sum']?>"><span>тг</span></div>
						<div class="cl_small"><?=$w('cs:qr_min_note')?></div>
					</div>
					<? endif ?>
					<div class="cl_small"><a href="/receipt/?b=<?=$bid?>"><i class="fal fa-print"></i> <?=$w('cs:Point receipt')?> ›</a></div>
					<? if (trim((string)@$b['chat_id']) !== ''): $tgo = (int)$bv['chat_send'] == 1; ?>
					<div class="cmp_info"><div><span><?=$w('cs:Telegram group')?></span><b class="<?=($tgo ? 'cl_c_green' : '')?>"><?=$h(trim((string)@$b['tg_title']) ?: $w($tgo ? 'cs:Connected' : 'cs:Off'))?></b></div></div>
					<? endif ?>
				</div>
				<?=$save?>
			</form>
			<? endif ?>
		<form class="cmp_brf" method="post" autocomplete="off" data-ajx=".cmp_page" data-ajx-msg=".cmp_msg">
			<input type="hidden" name="csrf" value="<?=$h($_SESSION['csrf'])?>"><input type="hidden" name="sec" value="branch"><input type="hidden" name="id" value="<?=$bid?>">
			<? if ($multi): ?><div class="cmp_sh"><div><i class="fal fa-sliders-h"></i> <?=$w('cs:Branch name')?>, <?=mb_strtolower($w('cs:Pay types'))?></div></div><? endif ?>
			<div class="lc_body">
				<div class="cmp_2">
					<div class="lc_row"><label class="cl_lbl"><?=($multi ? $w('cs:Branch name') : bt::w('bt:Place name'))?></label><input type="text" name="name" class="cl_inp cmp_inp" maxlength="100" value="<?=$h($b['name'])?>" required></div>
					<? if ($bhas('address')): ?><div class="lc_row"><label class="cl_lbl"><?=$w('cs:Address')?></label><input type="text" name="address" class="cl_inp cmp_inp" maxlength="255" value="<?=$h(@$b['address'])?>"></div><? endif ?>
				</div>
				<? if ($bhas('kind') && count($branches) > 1): $bk = (int)$b['kind'] == 2 ? 2 : 1; ?>
				<div class="lc_row">
					<label class="cl_lbl"><?=bt::w('bt:Kind')?></label>
					<select name="kind" class="cl_inp cmp_inp"><option value="1"<?=($bk == 1 ? ' selected' : '')?>><?=$h(bt::w('bt:Kind brand'))?></option><option value="2"<?=($bk == 2 ? ' selected' : '')?>><?=$h(bt::w('bt:Kind place'))?></option></select>
					<div class="cl_small"><?=$h(bt::w('bt:kind_note'))?></div>
				</div>
				<? endif ?>
				<? if ($bhas('pay_types')): ?>
				<div class="lc_row">
					<label class="cl_lbl"><?=$w('cs:Pay types')?></label>
					<div class="cmp_checks">
						<? foreach ($pays as $pk => $pn): ?>
							<label class="cmp_chk"><input type="checkbox" name="pay_types[]" value="<?=$pk?>"<?=(in_array($pk, $bpt) ? ' checked' : '')?>><span><?=(strpos($pn, 'cs:') === 0 ? $w($pn) : $pn)?></span></label>
						<? endforeach ?>
					</div>
					<div class="cl_small"><?=$w('cs:pay_note')?></div>
				</div>
				<? if ($bhas('pay_default')): $bpd = (string)@$b['pay_default']; ?>
				<div class="lc_row">
					<label class="cl_lbl"><?=$w('cs:Pay default')?></label>
					<select name="pay_default" class="cl_inp cmp_inp cmp_pdef">
						<option value=""><?=$w('cs:Not selected')?></option>
						<? foreach ($pays as $pk => $pn): ?><option value="<?=$pk?>"<?=($bpd === $pk ? ' selected' : '')?><?=(!in_array($pk, $bpt) ? ' disabled' : '')?>><?=(strpos($pn, 'cs:') === 0 ? $w($pn) : $pn)?></option><? endforeach ?>
					</select>
				</div>
				<? endif ?>
				<? endif ?>
				<details class="cmp_more"><summary><?=$w('cs:More')?>: <?=mb_strtolower($w('cs:Print width'))?>, <?=mb_strtolower($w('cs:Print title'))?></summary>
				<div class="cmp_2">
					<? if ($bhas('print_width')): $bpw = (int)@$b['print_width']; ?>
					<div class="lc_row">
						<label class="cl_lbl"><?=$w('cs:Print width')?></label>
						<select name="print_width" class="cl_inp cmp_inp">
							<option value="0"<?=(!in_array($bpw, [58, 80]) ? ' selected' : '')?>><?=$w('cs:Auto')?></option>
							<option value="80"<?=($bpw == 80 ? ' selected' : '')?>>80 мм</option>
							<option value="58"<?=($bpw == 58 ? ' selected' : '')?>>58 мм</option>
						</select>
					</div>
					<? endif ?>
					<? if ($bhas('print_title')): ?>
					<div class="lc_row">
						<label class="cl_lbl"><?=$w('cs:Print title')?></label>
						<input type="text" name="print_title" class="cl_inp cmp_inp" maxlength="100" value="<?=$h(@$b['print_title'])?>" placeholder="SUSHI - PIZZA">
					</div>
					<? endif ?>
				</div>
				<? if ($bhas('print_title')): ?><div class="cl_small"><?=$w('cs:print_title_note')?></div><? endif ?>
				</details>
			</div>
			<?=$save?>
		</form>
		<? if ($multi && $bid != (int)$branches[0]['id'] && !$br_used($bid)): ?>
		<form class="cmp_del" method="post" data-ask="<?=$h(sprintf($w('cs:remove_ask'), $b['name']))?>" onsubmit="return confirm(this.getAttribute('data-ask'))">
			<input type="hidden" name="csrf" value="<?=$h($_SESSION['csrf'])?>"><input type="hidden" name="sec" value="delbr"><input type="hidden" name="id" value="<?=$bid?>">
			<small><?=$w('cs:remove_note')?></small>
			<button type="submit" class="cmp_del_b"><i class="fal fa-trash-alt"></i> <?=$w('cs:Remove point')?></button>
		</form>
		<? endif ?>
		</div>
	<? endforeach ?>
	<? $br_cards = ob_get_clean(); ?>
	<? if ($multi): ?>
	<section class="cmp_tab" data-tab="branches">
	<div class="cmp_h2" id="branches"><i class="fal fa-store"></i> <?=$h($bt_on ? bt::w('bt:Point') : $w('cs:Branches'))?></div>
	<div class="cmp_lead cmp_addl"><span><?=$w('cs:lead_branches')?></span>
		<? if ($br_full): ?><span class="cmp_lim"><?=$h(sprintf($w('cs:Point limit'), $br_lim))?> <a href="/pay/"><?=$w('cs:Change plan')?> ›</a></span>
		<? else: ?><button type="button" class="cl_btn cl_btn_green" data-pop="brpop"><i class="fal fa-plus"></i> <?=$w('cs:Add point')?></button><? endif ?>
	</div>
	<div class="cmp_grid cmp_grid1"><?=$br_cards?></div>
	</section>
	<? endif ?>


	<? if (!$br_full): $b1 = $branches ? $branches[0]['name'] : ''; ?>
	<dialog class="cmp_pop" id="brpop" aria-labelledby="brpop_t">
		<form method="post" autocomplete="off">
			<input type="hidden" name="csrf" value="<?=$h($_SESSION['csrf'])?>"><input type="hidden" name="sec" value="addbr">
			<div class="cmp_pop_h"><b id="brpop_t"><?=$w($multi ? 'cs:New point' : 'cs:Split points')?></b><button type="button" class="cmp_pop_x" data-close aria-label="<?=$h($w('cs:Cancel'))?>"><i class="fal fa-times"></i></button></div>
			<p class="cmp_pop_n"><?=($multi ? $w('cs:add_pop') : $h(sprintf($w('cs:split_pop'), $b1)))?></p>
			<div class="lc_row"><label class="cl_lbl" for="brpop_n"><?=$w('cs:Branch name')?></label><input type="text" id="brpop_n" name="name" class="cl_inp cmp_inp" maxlength="100" required></div>
			<? if ($bhas('address')): ?><div class="lc_row"><label class="cl_lbl" for="brpop_a"><?=$w('cs:Address')?></label><input type="text" id="brpop_a" name="address" class="cl_inp cmp_inp" maxlength="255"></div><? endif ?>
			<? if ($bhas('kind')): ?>
			<fieldset class="cmp_kinds"><legend class="cl_lbl"><?=bt::w('bt:Kind')?></legend>
				<label class="cmp_kind"><input type="radio" name="kind" value="1" checked><span><b><?=$w('cs:kind1_t')?></b><small><?=$w('cs:kind1_d')?></small></span></label>
				<label class="cmp_kind"><input type="radio" name="kind" value="2"><span><b><?=$w('cs:kind2_t')?></b><small><?=$w('cs:kind2_d')?></small></span></label>
			</fieldset>
			<? endif ?>
			<div class="cmp_pop_f"><button type="button" class="cl_btn cl_btn_light" data-close><?=$w('cs:Cancel')?></button><button type="submit" class="cl_btn cl_btn_green"><i class="fal fa-plus"></i> <?=$w('cs:Add')?></button></div>
		</form>
	</dialog>
	<? endif ?>

	<section class="cmp_tab" data-tab="c_pos">
	<div class="cmp_h2" id="c_pos"><i class="fal fa-cash-register"></i> <?=$w('cs:Cashbox')?></div>
	<p class="cmp_lead"><?=$w('cs:lead_c_pos')?></p>
	<? if (!$multi): // бір точка: төлем мен чек ?><div class="cmp_grid cmp_grid1"><?=$br_cards?><? if (!$branches): ?><div class="cl_box"><div class="cl_empty"><?=$w('cs:No branches')?></div></div><? endif ?></div><? endif ?>
	<div class="cmp_grid">
		<? // 3. Касса ?>
		<?=$form('pos')?>
			<div class="cl_box_h"><div><i class="fal fa-cash-register"></i> <?=$w('cs:Cashbox')?></div></div>
			<div class="lc_body">
				<? if ($has('print') && !$bs_br): ?><?=$swh('print', (int)$c['print'] == 1, $w('cs:Auto print'), $w('cs:auto_print_note'))?><? endif ?>
				<? if ($has('show_branch') && $multi): ?><?=$swh('show_branch', (int)$c['show_branch'], $w('cs:Show branch'), $w('cs:show_branch_note'))?><? endif ?>
				<? if ($has('red') && !$bs_br): $rv = (int)$c['red']; if (!in_array($rv, $reds)) $reds[] = $rv; sort($reds); ?>
				<div class="lc_row">
					<label class="cl_lbl"><?=$w('cs:RED2')?></label>
					<div class="lc_chips cmp_chips">
						<input type="hidden" name="red" value="<?=$rv?>">
						<? foreach ($reds as $v): ?><button type="button" class="lc_chip<?=($rv == $v ? ' lc_chip_on' : '')?>" data-v="<?=$v?>"><?=($v ? $v.'%' : $w('cs:Hidden'))?></button><? endforeach ?>
					</div>
					<div class="cl_small"><?=$w('cs:red_note2')?></div>
				</div>
				<? endif ?>
				<? if ($has('multi_cart') && !$bs_br && ($pg['multi_cart'] || (int)$c['multi_cart'])): $mc = (int)$c['multi_cart']; // бұл түрде жоқ болса тек қосулы тұрғанда көрінеді ?>
				<div class="lc_tg cmp_sub<?=($mc ? '' : ' lc_off')?>">
					<?=$swh('multi_cart', $mc, $w('cs:Multi cart2'), $w('cs:multi_cart_note'))?>
					<? if ($has('multi_cart_max')): ?>
					<div class="lc_body cmp_sub_b">
						<div class="lc_row">
							<label class="cl_lbl"><?=$w('cs:Max carts')?></label>
							<div class="lc_num"><input type="number" name="multi_cart_max" class="cl_inp" min="2" max="15" value="<?=max(2, min(15, (int)$c['multi_cart_max'] ?: 15))?>"></div>
						</div>
					</div>
					<? endif ?>
				</div>
				<? endif ?>
			</div>
			<?=$save?>
		</form>


	</div>

	</section>

	<section class="cmp_tab" data-tab="c_pay">
	<div class="cmp_h2" id="c_pay"><i class="fal fa-credit-card"></i> <?=t::w('xp:cat Pay', 'Онлайн төлем')?></div>
	<p class="cmp_lead"><?=$w('cs:lead_c_pay')?></p>
	<div class="cmp_grid">
		<? if ($xp_on): ?>
		<?=$form('xpay')?>
			<div class="cl_box_h"><div><i class="fal fa-credit-card"></i> Kaspi</div><a class="cmp_lnk" href="/kaspi/"><?=t::w('xp:Payments', 'Онлайн төлемдер')?> <i class="far fa-angle-right"></i></a></div>
			<div class="lc_body">
				<? if ($pg['prepay']): ?><div class="bt_tip"><i class="fal fa-lightbulb"></i><span><?=$h(bt::w('bt:prepay_hint').($bt_t == 10 ? ' '.bt::w('bt:prepay_hint catering') : ''))?></span></div><? endif ?>
				<?=$swh('allow_prepay', (int)$xp['allow_prepay'], t::w('xp:Prepay', 'Предоплата'), t::w('xp:Prepay note', 'Клиент төмендегі соманы төлейді, қалғанын алғанда. Тек жеткізу мен өзі алып кетуге.'))?>
				<div class="lc_row">
					<label class="cl_lbl"><?=t::w('xp:Prepay sum', 'Предоплата сомасы')?></label>
					<div class="lc_num lc_num_sum"><input type="number" name="prepay_sum" class="cl_inp" min="0" step="100" value="<?=(int)$xp['prepay_sum']?>"><span>тг</span></div>
				</div>
				<?=$swh('allow_full', (int)$xp['allow_full'], t::w('xp:Full', 'Толық төлеу'), t::w('xp:Full note', 'Клиент бүкіл соманы бірден төлейді.'))?>
				<?=$swh('allow_later', (int)$xp['allow_later'], t::w('xp:Later', 'Алғанда төлеу (Kaspi-сіз)'), t::w('xp:Later note', 'Өшік болса, тапсырыс төлемсіз берілмейді.'))?>
			</div>
			<?=$save?>
		</form>
		<? else: ?>
		<div class="cl_box lc_set cmp_box">
			<div class="cl_box_h"><div><i class="fal fa-credit-card"></i> Kaspi</div></div>
			<div class="lc_body"><? if ($pg['prepay']): ?><div class="bt_tip"><i class="fal fa-lightbulb"></i><span><?=$h(bt::w('bt:prepay_hint').($bt_t == 10 ? ' '.bt::w('bt:prepay_hint catering') : ''))?></span></div><? endif ?><div class="cl_small"><?=t::w('xp:Not connected', 'Мәзірден Kaspi арқылы онлайн төлем әлі қосылмаған. Қосу үшін бізге жазыңыз.')?></div></div>
		</div>
		<? endif ?>
	</div>

	</section>

	<? if ($dl_tab): // жеткізу өшік болса не 2+ точкада (баптауы точкада) таб жасырын ?>
	<section class="cmp_tab" data-tab="c_dlv">
	<div class="cmp_h2" id="c_dlv"><i class="fal fa-car"></i> <?=$w('cs:Delivery')?></div>
	<p class="cmp_lead"><?=$w('cs:lead_c_dlv')?></p>
	<div class="cmp_grid">
		<? // 4. Жеткізу ?>
		<? if ($has('delivery_price') || $has('kv')): ?>
		<?=$form('delivery')?>
			<div class="cl_box_h"><div><i class="fal fa-car"></i> <?=$w('cs:Delivery')?></div><a class="cmp_lnk" href="/delivery/"><?=$w('cs:Delivery zones')?> <i class="far fa-angle-right"></i></a></div>
			<div class="lc_body">
				<? if ($has('kv')): ?><?=$swh('kv', (int)$c['kv'], $w('cs:Address details'), $w('cs:kv_note'))?><? endif ?>
				<? if ($has('delivery_price')): ?>
				<div class="lc_row">
					<label class="cl_lbl"><?=$w('cs:Delivery price2')?></label>
					<div class="lc_num lc_num_sum"><input type="number" name="delivery_price" class="cl_inp" min="0" step="50" value="<?=(int)$c['delivery_price']?>"><span>тг</span></div>
					<div class="cl_small"><?=$w('cs:delivery_price_note2')?></div>
				</div>
				<? endif ?>
			</div>
			<?=$save?>
		</form>
		<? endif ?>

	</div>

	</section>
	<? endif ?>

	<section class="cmp_tab" data-tab="c_tg">
	<div class="cmp_h2" id="c_tg"><i class="fal fa-bell"></i> <?=t::w('xp:cat Notify', 'Хабарламалар')?></div>
	<p class="cmp_lead"><?=$w('cs:lead_c_tg')?></p>
	<div class="cmp_grid">
		<? // 5. Telegram ?>
		<? if ($has('chat_send') || $has('chat_id')): ?>
		<div class="cl_box lc_set cmp_box" id="tg">
			<div class="cl_box_h"><div><i class="fab fa-telegram-plane"></i> <?=$w('cs:Telegram')?></div></div>
			<div class="lc_body">
				<div class="cmp_info">
					<? if ($has('chat_send')): $tgo = (int)$c['chat_send'] == 1 && trim((string)@$c['chat_id']) !== ''; ?><div><span><?=$w('cs:Send orders')?></span><b class="<?=($tgo ? 'cl_c_green' : '')?>"><?=($tgo ? $w('cs:On') : $w('cs:Off'))?></b></div><? endif ?>
					<? if ($has('chat_id') && trim((string)$c['chat_id']) !== ''): ?><div><span><?=$w('cs:Telegram group')?></span><b><?=$h(trim((string)@$c['tg_title']) ?: $w('cs:Connected'))?></b></div><? endif ?>
				</div>
				<div class="cl_small"><?=$w('cs:tg_note')?></div>
			</div>
		</div>
		<? endif ?>

	</div>

	<? // 6. Точкалар ?>
	</section>


	<section class="cmp_tab" data-tab="c_other">
	<div class="cmp_h2" id="c_other"><i class="fal fa-sliders-h"></i> <?=$w('cs:Other settings')?></div>
	<p class="cmp_lead"><?=$w('cs:lead_c_other')?></p>
	<div class="cmp_links">
		<a href="/team/"><i class="fal fa-user-headset"></i><span><?=$w('cs:Staff')?></span><i class="far fa-angle-right"></i></a>
		<? if ($pg['delivery']): ?><a href="/delivery/"><i class="fal fa-map-marked-alt"></i><span><?=$w('cs:Delivery zones')?></span><i class="far fa-angle-right"></i></a><? endif ?>
		<a href="/clients/cashback.php"><i class="fal fa-coins"></i><span><?=$w('cs:Cashback')?></span><i class="far fa-angle-right"></i></a>
		<a href="/clients/gift.php"><i class="fal fa-gift"></i><span><?=$w('cs:Gift')?></span><i class="far fa-angle-right"></i></a>
		<a href="/promo/"><i class="fal fa-tags"></i><span><?=$w('cs:Promotions')?></span><i class="far fa-angle-right"></i></a>
		<a href="/ads/"><i class="fal fa-bullhorn"></i><span><?=t::w('ads:Ad accounts', 'Жарнама кабинеттері (таргет API)')?></span><i class="far fa-angle-right"></i></a>
		<a href="/receipt/"><i class="fal fa-print"></i><span><?=$w('cs:Receipt')?></span><i class="far fa-angle-right"></i></a>
		<? if ($pg['tables'] && tbl::ok()): ?><a href="/tables/"><i class="fal fa-chair"></i><span><?=$h(tbl::w('tb:Tables'))?></span><i class="far fa-angle-right"></i></a><? endif ?>
		<? if ($pg['qr']): ?><a href="/qr/"><i class="fal fa-qrcode"></i><span><?=$w('cs:QR menu')?></span><i class="far fa-angle-right"></i></a><? endif ?>
		<? if (!$bt_t || !empty(bt::feats($bt_t)['pickup'])): // шақыру экраны: залдағы теледидарда «Дайын — алыңыз» нөмірлері ?><a href="/call/" target="_blank" rel="noopener"><i class="fal fa-tv"></i><span><?=t::w('Call screen (TV)', 'Шақыру экраны (ТВ)')?></span><i class="far fa-angle-right"></i></a><? endif ?>
		<a href="/kaspi/"><i class="fal fa-credit-card"></i><span><?=t::w('xp:Payments', 'Онлайн төлемдер')?></span><i class="far fa-angle-right"></i></a>
	</div>
	</section>

	<? endif ?>
</div>
<script>
// Бизнес түрі: карточка таңдалса — сол түрдің «не өзгереді» тізімі көрінеді, «Қолдану» ашылады
document.addEventListener('change', function (e) {
	var r = e.target; if (!r || r.name !== 'biz_type') return;
	var f = r.closest('form'); if (!f) return;
	f.querySelectorAll('.bt_card').forEach(function (c) { c.classList.toggle('bt_sel', c.contains(r)); });
	f.querySelectorAll('.bt_diff').forEach(function (d) { d.hidden = d.getAttribute('data-bt') !== r.value; });
	f.querySelectorAll('.bt_need').forEach(function (b) { b.disabled = false; });
});
document.addEventListener('click', function (e) { // точканың бизнес түрі: «Өзгерту» — карточкаларды ашады/жабады
	var b = e.target.closest && e.target.closest('.bt_tgl'); if (!b) return;
	var p = b.closest('.bt_box').querySelector('.bt_pnl'); if (!p) return;
	p.hidden = !p.hidden; b.setAttribute('aria-expanded', p.hidden ? 'false' : 'true');
});
document.addEventListener('click', function (e) { // қай батырма: тек түр / толықтыру / толық шаблон
	var b = e.target.closest && e.target.closest('.bt_apply'); if (!b) return;
	var i = b.form && b.form.querySelector('[name=bt_mode]'); if (i) i.value = b.getAttribute('data-mode');
}, true);
// Тапсырыс түрі қосылса/өшсе — «Кассада бірінші ашылатын түрі» тізімі бірден жаңарады (сақтамай-ақ)
document.addEventListener('change', function (e) {
	var c = e.target, tg = c && c.getAttribute && c.getAttribute('data-tg'); if (!tg || !/^t\d+$/.test(tg)) return;
	var f = c.closest('form'), hs = tg === 't4' && f && f.querySelector('.cmp_hall_sub[data-hall="t4"]'); if (hs) hs.hidden = !c.checked;
	var s = f && f.querySelector('.cmp_tdef'); if (!s) return;
	var o = s.querySelector('option[value="' + tg.slice(1) + '"]'); if (!o) return;
	o.disabled = !c.checked; o.textContent = o.getAttribute('data-n') + (c.checked ? '' : ' — ' + s.getAttribute('data-off'));
	if (s.selectedOptions[0] && s.selectedOptions[0].disabled) { var a = s.querySelector('option:not([disabled])'); if (a) s.value = a.value; }
});
// Точка қосу попапы
document.addEventListener('click', function (e) {
	var o = e.target.closest && e.target.closest('[data-pop]');
	if (o) { var d = document.getElementById(o.getAttribute('data-pop')); if (!d) return; if (d.showModal) d.showModal(); else d.setAttribute('open', ''); var i = d.querySelector('input[type=text]'); if (i) i.focus(); return; }
	var c = e.target.closest && e.target.closest('[data-close]');
	if (c) { var p = c.closest('dialog'); if (p) { if (p.close) p.close(); else p.removeAttribute('open'); } return; }
	if (e.target.tagName === 'DIALOG' && e.target.close) e.target.close(); // фонды басса жабылады
});
// Компания баптаулары: санаттар — бөлек табтар, URL #хэште сақталады
(function () {
	var cur = '';
	function show(h, scroll) {
		var tabs = document.querySelectorAll('.cmp_tab'); if (!tabs.length) return;
		if (h === 'c_biz' && !document.getElementById('c_biz')) h = 'branches'; // ескі сілтеме: бизнес түрі енді «Точка» табында
		var t = h ? document.querySelector('.cmp_tab[data-tab="' + h + '"]') : null;
		if (!t && h) { var el = document.getElementById(h); if (el && el.closest) t = el.closest('.cmp_tab'); }
		if (!t) t = document.querySelector('.cmp_tab[data-tab="' + cur + '"]') || tabs[0];
		cur = t.getAttribute('data-tab');
		tabs.forEach(function (x) { x.hidden = x !== t; x.setAttribute('data-ok', '1'); });
		document.querySelectorAll('.cmp_cats a').forEach(function (a) { a.classList.toggle('on', a.getAttribute('href') === '#' + cur); });
		if (scroll) window.scrollTo(0, 0);
	}
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('.cmp_cats a'); if (!a) return;
		e.preventDefault();
		var h = a.getAttribute('href').slice(1);
		try { history.replaceState(null, '', '#' + h); } catch (er) {}
		show(h, true);
	});
	window.addEventListener('hashchange', function () { show(location.hash.slice(1), false); });
	show(location.hash.slice(1), false);
	// AJAX сақтаудан кейін бет ішкі HTML-і ауысады: сол табты қайта ашамыз
	if (window.MutationObserver) new MutationObserver(function () {
		if (document.querySelector('.cmp_tab:not([data-ok])')) show(cur, false);
	}).observe(document.body, { childList: true, subtree: true });
})();
</script>

<? include "../block/footer.php"; ?>
