<? 

	class fun {
		
		function __construct() {}

		// Өлшем бірліктері: негізгі жиын және әртүрлі жазылуын біріктіру (шт/дана/pcs → шт, kg → кг …)
		public static $units = ['кг', 'г', 'л', 'мл', 'шт'];
		public static function unit_norm($u) {
			$k = mb_strtolower(trim(str_replace('.', '', (string)$u)));
			if ($k === '') return '';
			$map = [
				'шт' => ['шт', 'штук', 'штука', 'штуки', 'штк', 'дана', 'ед', 'единица', 'pcs', 'pc'],
				'кг' => ['кг', 'kg', 'килограмм', 'килограм'],
				'г'  => ['г', 'гр', 'gr', 'g', 'грамм', 'грам'],
				'л'  => ['л', 'l', 'литр'],
				'мл' => ['мл', 'ml', 'миллилитр'],
			];
			foreach ($map as $n => $list) if (in_array($k, $list, true)) return $n;
			return mb_substr(trim((string)$u), 0, 20); // белгісіз өлшем сол күйінде қалады
		}

		// Тағам атауындағы рұқсат етілген белгілеу: <b>, <i>, <span>, класы тек cl_red / cl_green / cl_blue
		public static $name_cls = ['cl_red', 'cl_green', 'cl_blue'];

		// базаға жазар алдында: рұқсат етілмеген тег пен атрибуттың бәрін алып тастау
		public static function name_save($s) {
			$s = trim(strip_tags(html_entity_decode((string)$s, ENT_QUOTES, 'UTF-8'), '<b><i><span>'));
			$s = preg_replace_callback('~<(b|i|span)\b([^>]*)>~iu', function ($m) {
				$c = preg_match('~class\s*=\s*["\']?(cl_red|cl_green|cl_blue)~i', $m[2], $k) ? ' class="'.strtolower($k[1]).'"' : '';
				return '<'.strtolower($m[1]).$c.'>';
			}, $s);
			$s = preg_replace('~</\s*(b|i|span)\s*>~iu', '</$1>', $s);
			// ашылған/жабылған тег саны сәйкес келмесе — таза мәтін
			foreach (['b', 'i', 'span'] as $t) if (preg_match_all("~<$t\b~", $s) != substr_count($s, "</$t>")) return trim(strip_tags($s));
			return preg_replace('~<(b|i|span)[^>]*>\s*</\1>~', '', $s);
		}

		// экранға шығару: бәрін экрандап, тек рұқсат етілген тегтерді қайтарамыз
		public static function name_html($s) {
			$s = htmlspecialchars(self::name_save($s), ENT_QUOTES, 'UTF-8');
			$s = preg_replace('~&lt;(b|i|span)( class=&quot;(cl_red|cl_green|cl_blue)&quot;)?&gt;~', '<$1 class="$3">', $s);
			$s = str_replace(' class=""', '', $s);
			return preg_replace('~&lt;/(b|i|span)&gt;~', '</$1>', $s);
		}

		// «+ кола», «+ 2л сок» сияқты сусын қосымшасын бас әріппен қызыл ету: «Хан + <b class="cl_red">КОЛА</b>».
		// Белгісі бар атау өзгермейді. Сусын емес бөлік («+ маргарита») сол күйінде қалады.
		public static $addon_rx = '~(?<!\p{L})(кол[аыуе]|cola|coca|кока|пепси|pepsi|фант[аы]|fanta|спрайт|sprite|миринд\p{L}*|mirinda|сок|сока|соки|компот\p{L}*|каркаде|лимонад\p{L}*|морс|мохито|mojito|чай|айран\p{L}*|напит\p{L}*|сусын\p{L}*|газировк\p{L}*|вода|воды|кофе|juice|tea)(?!\p{L})~iu';
		public static function addon_hl($s) {
			$s = (string)$s;
			if ($s === '' || strpos($s, '+') === false || strpos($s, '<') !== false) return $s;
			return preg_replace_callback('~\+(\s*)([^+]+?)(\s*)(?=\+|$)~u', function ($m) {
				if (!preg_match(self::$addon_rx, $m[2])) return $m[0];
				return '+'.$m[1].'<b class="cl_red">'.htmlspecialchars(mb_strtoupper($m[2]), ENT_NOQUOTES, 'UTF-8').'</b>'.$m[3];
			}, $s);
		}

		// іздеу/сұрыптау үшін таза мәтін
		public static function name_text($s) {
			return trim(strip_tags(html_entity_decode((string)$s, ENT_QUOTES, 'UTF-8')));
		}

		// кестеде баған бар ма (SQL әлі қосылмаса, бет құламасын)
		public static $cols = [];
		public static function has_col($table, $col) {
			$k = $table.'.'.$col;
			if (!isset(self::$cols[$k])) {
				$t = str_replace('`', '', $table); $c = mysqli_real_escape_string(db::$connect, $col);
				$q = @sch::q("SHOW COLUMNS FROM `$t` LIKE '$c'");
				self::$cols[$k] = $q && mysqli_num_rows($q) > 0;
			}
			return self::$cols[$k];
		}


		

		// курьер ақшаны қалай алды: батырмалар (заказ карточкасы мен кассада)
		public static function cpay_block($o) {
			if (!self::has_col('retail_orders', 'courier_method')) return '';
			$sum = intval($o['pay_cash']);
			if ($sum <= 0) return '';
			$m = $o['courier_method'] ?? '';
			$c = intval($o['courier_cash'] ?? 0); $k = intval($o['courier_kaspi'] ?? 0);
			$f = function($v) { return number_format($v, 0, '', ' '); };
			$h = '<div class="cpay'.($m ? ' cpay_done' : '').'" data-id="'.$o['id'].'" data-sum="'.$sum.'">';
			$h .= '<div class="cpay_h"><i class="fal fa-hand-holding-usd"></i><span>Курьер '.$f($sum).' тг қалай алды?</span></div>';
			$h .= '<div class="cpay_b">';
			foreach (['cash' => ['Қолма-қол', 'fa-money-bill-wave'], 'kaspi' => ['Kaspi', 'fa-mobile-alt'], 'mix' => ['Аралас', 'fa-random']] as $key => $v)
				$h .= '<div class="cpay_i'.($m == $key ? ' cpay_act' : '').'" data-m="'.$key.'"><i class="fal '.$v[1].'"></i><span>'.$v[0].'</span></div>';
			$h .= '</div>';
			$h .= '<div class="cpay_r">'.($m ? 'Қолма-қол: <b>'.$f($c).' тг</b> · Kaspi: <b>'.$f($k).' тг</b>' : 'Әлі белгіленбеген').'</div>';
			$h .= '</div>';
			return $h;
		}

		// retail_order
		public static function retailo($id) {
			$sql = db::query("select * from retail_orders where id = '$id'");
			return mysqli_fetch_array($sql);
		}
		public static function retailo_quantity($id) {
			$sql = db::query("select * from retail_orders_products where order_id = '$id'"); $q = 0;
			if (mysqli_num_rows($sql)) { while ($res = mysqli_fetch_array($sql)) $q = $q + $res['quantity']; }
			return $q;
		}

		// retail_orders_products
		public static function retailop($id) {
			$sql = db::query("select * from retail_orders_products where id = '$id'");
			return mysqli_fetch_array($sql);
		}


		

		
		// retail_order
		public static function order_sts($id) { // 2026-12-09: бүкіл кесте бір рет оқылады (бұрын әр карточкаға бір сұраныс)
			static $all = null;
			if ($all === null) { $all = []; $q = db::query("select * from retail_orders_status"); while ($q && $r = mysqli_fetch_array($q)) $all[(string)$r['id']] = $r; }
			return isset($all[(string)$id]) ? $all[(string)$id] : null;
		}



		// retail_order
		public static function retail_returns($id) {
			$sql = db::query("select * from retail_returns where id = '$id'");
			return mysqli_fetch_array($sql);
		}
		public static function retail_returns_total($id) {
			$sql = db::query("select * from retail_returns_products where return_id = '$id'"); $q = 0;
			if (mysqli_num_rows($sql)) { while ($res = mysqli_fetch_array($sql)) $q = $q + ($res['quantity'] * $res['price']); }
			return $q;
		}
		public static function retail_returns_quantity($id) {
			$sql = db::query("select * from retail_returns_products where return_id = '$id'"); $q = 0;
			if (mysqli_num_rows($sql)) { while ($res = mysqli_fetch_array($sql)) $q = $q + $res['quantity']; }
			return $q;
		}

		// retail_orders_products
		public static function retail_returnsp($id) {
			$sql = db::query("select * from retail_returns_products where id = '$id'");
			return mysqli_fetch_array($sql);
		}












		// 
		public static function report_сourier($id, $uid) {
			$sql = db::query("select * from report_сourier where report_id = '$id' and сourier_id = '$uid'");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}






		// филиал, компания (Раздача экраны, API)
		public static function branch($id) {
			$sql = db::query("select * from company_branch where id = '".(int)$id."'");
			if (!mysqli_num_rows($sql)) return 0;
			$b = mysqli_fetch_array($sql);
			$b['code'] = self::onum_pfx($b['id']); // ортақ нөмірде (1) белгі көрсетілмейді
			return $b;
		}
		// Тапсырыс нөмірлеу (company.order_num_mode, 2026-12-05): 0 — әр точка бөлек, 1 — барлық точкаға ортақ нөмір.
		// 0-режимде точка белгісі (company_branch.code, мыс. «Y-») толтырылса нөмір алдында көрсетіледі; 1-режимде белгі жоқ.
		public static function onum_mode($cid) {
			static $c = [], $col = null;
			$cid = (int)$cid;
			if ($col === null) $col = (bool)mysqli_num_rows(sch::q("SHOW COLUMNS FROM `company` LIKE 'order_num_mode'"));
			if (!$col) return -1;
			if (!isset($c[$cid])) $c[$cid] = (int)@mysqli_fetch_row(db::query("select order_num_mode from company where id = '$cid'"))[0];
			return $c[$cid];
		}
		// Нөмір алдындағы точка белгісі ('' — белгісіз)
		public static function onum_pfx($bid) {
			static $c = [];
			$bid = (int)$bid;
			if (!$bid) return '';
			if (!isset($c[$bid])) {
				$b = mysqli_fetch_assoc(db::query("select company_id, code from company_branch where id = '$bid'"));
				$m = $b ? self::onum_mode($b['company_id']) : 0;
				$c[$bid] = ($b && $m != 1) ? trim((string)$b['code']) : '';
			}
			return $c[$bid];
		}
		// Көрсетілетін нөмір: «J-12» не «12»
		public static function onum($o) {
			return self::onum_pfx(@$o['branch_id']).@$o['number'];
		}
		public static function company($id) {
			return mysqli_fetch_array(db::query("select * from company where id = '".(int)$id."'"));
		}

		// user
		public static function user($id) {
			static $m = []; $g = (@$_SERVER['REQUEST_METHOD'] === 'GET'); // 2026-12-09: бет көрсеткенде бір адам бір рет
			if ($g && isset($m[(string)$id])) return $m[(string)$id];
			$sql = db::query("select * from user where id = '$id'");
			$r = mysqli_num_rows($sql) ? mysqli_fetch_array($sql) : 0;
			if ($g) $m[(string)$id] = $r;
			return $r;
		}
		public static function user_phone($phone) {
			$sql = db::query("select * from user where phone = '$phone'");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}

		// лауазымның аты ағымдағы тілде (Аккаунт шапкасы)
		public static function pos_name($id) {
			$n = [
				1 => ['Жасаушы', 'Создатель', 'Creator', 'Yaratuvchi', 'Түзүүчү'],
				2 => ['Директор', 'Директор', 'Director', 'Direktor', 'Директор'],
				3 => ['Басқарушы', 'Управляющий', 'Manager', 'Boshqaruvchi', 'Башкаруучу'],
				4 => ['Менеджер', 'Менеджер', 'Sales manager', 'Menejer', 'Менеджер'],
				5 => ['Кассир', 'Кассир', 'Cashier', 'Kassir', 'Кассир'],
				6 => ['Курьер', 'Курьер', 'Courier', 'Kuryer', 'Курьер'],
				7 => ['Маркетолог', 'Маркетолог', 'Marketer', 'Marketolog', 'Маркетолог'],
				8 => ['Раздача', 'Раздача', 'Dispatch', 'Tarqatish', 'Таратуу'],
				9 => ['Аспазшы', 'Повар', 'Cook', 'Oshpaz', 'Ашпозчу'],
				10 => ['Поставщик', 'Поставщик', 'Supplier', 'Yetkazib beruvchi', 'Жеткирүүчү'],
			];
			$l = array_search(t::lang(), ['kz', 'ru', 'en', 'uz', 'ky']);
			return $n[(int)$id][(int)$l] ?? '';
		}

		// user management
		public static function user_staffw($id) {
			$sql = db::query("select * from company_staff where user_id = '".(int)$id."' order by positions_id is null, positions_id limit 1");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}


		// user staff
		public static function user_staff($id) {
			$sql = db::query("select * from company_staff where id = '$id' limit 1");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}
		public static function user_staff_name($id) {
			$sql = db::query("select * from company_staff where id = '$id'");
			return (mysqli_fetch_array($sql))['name_ru'];
		}
		public static function user_staff_positions($id) {
			$sql = db::query("select * from company_staff_positions where id = '$id'");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}

		// autor
		// public static function autor($id) {
		// 	$sql = db::query("select * from u_autor where id = '$id'");
		// 	return mysqli_fetch_array($sql);
		// }











		//  chat
		public static function chat($id) {
			$sql = db::query("select * from h_chat where user_id = '$id'");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}
		public static function chat2($id) {
			$sql = db::query("select * from h_chat where id = '$id'");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}
		public static function chat_txt_end($id) {
			$sql = db::query("select * from h_chat_item where chat_id = '$id' order by ins_dt desc limit 1");
			if (mysqli_num_rows($sql)) return mysqli_fetch_array($sql); else return 0;
		}
		public static function chat_view_sum() {
			$sql = db::query("select * from h_chat where view is null");
			return mysqli_num_rows($sql);
		}
		public static function chat_item_view_sum($id) {
			$sql = db::query("select * from h_chat_item where chat_id = '$id' and user_id is null and view is null");
			return mysqli_num_rows($sql);
		}
		public static function chat_view_sum2($id) {
			$sql = db::query("select * from h_chat where user_id = '$id'");
			if (mysqli_num_rows($sql)) {
				$chat_d = mysqli_fetch_array($sql); 
				$chat_id = $chat_d['id'];
				$chad_i = db::query("select * from h_chat_item where chat_id = '$chat_id' and user_id is not null and view is null");
				return mysqli_num_rows($chad_i);
			} else return 0;
		}




		






		







		// mall send
		public static function send_mail($mail, $txt) {
			$from = "info@aruacademy.kz";
			$subject = "Aru Academy";
			$headers = "From:" . $from. "\r\n";
			$headers .= "Content-type:text/html;charset=UTF-8";
		$mess = "<html>
							<head><title>$subject</title></head>
							<body>
								<div><b>$txt<b></div>
							</body>
						</html>";
			return mail($mail, $subject, $mess, $headers);
		}

















	}