<?
	// Точка бойынша бөлек мәзір (company.branch_menu, 2026-12-05): тағам мен санаттың точкасы.
	// product.branch_id / product_catalog.branch_id: NULL = барлық точка, N = тек сол точка. Бағасы точкада өз бағасы.
	class pbr {
		public static $on = null, $list = [];

		public static function load($company) {
			if (self::$on !== null) return self::$on;
			self::$on = false;
			if (!fun::has_col('company', 'branch_menu') || !fun::has_col('product', 'branch_id') || !fun::has_col('product_catalog', 'branch_id')) return false;
			$company = (int)$company;
			$r = mysqli_fetch_row(db::query("select branch_menu from company where id = '$company'"));
			$q = db::query("select id, name from company_branch where company_id = '$company' order by number asc, id asc");
			while ($q && $b = mysqli_fetch_assoc($q)) self::$list[(int)$b['id']] = (string)$b['name'];
			self::$on = $r && (int)$r[0] && self::$list;
			return self::$on;
		}
		public static function ok($b) { return isset(self::$list[(int)$b]); }

		// Каталог/Тағамдар беттеріндегі точка сүзгісі (2026-12-05): ?br= келсе есте сақталады (әр қолданушыға cookie),
		// келмесе — сақталғаны, ол да жоқ болса — бірінші точка (аралас тізім әдепкі емес). 0 = барлығы, -1 = точкасыз ($neg болса).
		public static function pick($user_id, $neg = false) {
			if (!self::$on) return 0;
			$ck = 'adm_br_'.(int)$user_id;
			$ok = function ($v) use ($neg) { return $v === 0 || ($neg && $v === -1) || ($v > 0 && self::ok($v)); };
			if (isset($_GET['br']) && $ok($v = (int)$_GET['br'])) {
				setcookie($ck, (string)$v, time() + 3600 * 24 * 365, '/');
				return $v;
			}
			if (isset($_COOKIE[$ck]) && $ok($v = (int)$_COOKIE[$ck])) return $v;
			return (int)key(self::$list);
		}
		// Санаттардың реті: әр точканың өз реті (number 1..N әр топта бөлек). Точка таңдалса — өз санаттары, соңынан
		// «Барлық точка» (NULL) санаттары; барлығы көрінсе — точкалар ретімен топталады, NULL тобы соңында.
		public static function cat_order($a = '') {
			if (!self::$on) return "{$a}number asc, {$a}id asc";
			return "{$a}branch_id is null asc, field({$a}branch_id, ".implode(',', array_map('intval', array_keys(self::$list))).") asc, {$a}number asc, {$a}id asc";
		}
		// Бірнеше точканың санаты/тағамы бір тізімде көрінсе — атауынан кейін точкасы: «Пицца (Vimo)».
		// $f — беттегі таңдалған точка (0 = барлығы): бір точка таңдалса не branch_menu өшік болса, жақшасыз.
		public static function lbl($name, $b, $f = 0) {
			$name = (string)$name;
			if ($f || !self::$on || !$b || !isset(self::$list[(int)$b])) return $name;
			return $name.' ('.self::$list[(int)$b].')';
		}
		public static function name($b) { return $b && isset(self::$list[(int)$b]) ? self::$list[(int)$b] : t::w('All branches', 'Барлық точка'); }

		// Тағамды басқа точкаға көшіру: атау, сипаттама, фото, түрі, граммовка (product_item), сет құрамы (product_set_item).
		// $cat: жаңа санат id (null = сол санат), $pmap: бұрын көшірілген тағамдар (ескі id => жаңа id), сет ішіндегілерді соған бұрады.
		public static function copy_product($company, $id, $br, $cat = null, $pmap = []) {
			$company = (int)$company; $id = (int)$id; $br = (int)$br;
			$p = mysqli_fetch_assoc(db::query("select * from product where id = '$id' and company_id = '$company'"));
			if (!$p) return 0;
			$skip = ['id' => 1, 'ins_dt' => 1, 'upd_dt' => 1, 'src_company_id' => 1];
			$p['branch_id'] = $br;
			if ($cat !== null) $p['catalog_id'] = $cat ?: null;
			$cols = []; $vals = [];
			foreach ($p as $k => $v) {
				if (isset($skip[$k])) continue;
				$cols[] = "`$k`";
				$vals[] = $v === null ? 'NULL' : "'".mysqli_real_escape_string(db::$connect, (string)$v)."'";
			}
			if (!db::query("insert into product (".implode(',', $cols).") values (".implode(',', $vals).")")) return 0;
			$nid = (int)mysqli_insert_id(db::$connect);
			db::query("insert into product_item (product_id, comp_id, quantity) select '$nid', comp_id, quantity from product_item where product_id = '$id'");
			$sq = db::query("select product_id, comp_id, quantity from product_set_item where set_id = '$id'");
			while ($sq && $s = mysqli_fetch_assoc($sq)) {
				$pid = $s['product_id'] === null ? null : (int)$s['product_id'];
				if ($pid && isset($pmap[$pid])) $pid = $pmap[$pid];
				db::query("insert into product_set_item (set_id, product_id, comp_id, quantity) values ('$nid', ".($pid ? "'$pid'" : 'NULL').", ".($s['comp_id'] === null ? 'NULL' : "'".(int)$s['comp_id']."'").", '".(float)$s['quantity']."')");
			}
			if (mysqli_num_rows(db::query("show tables like 'product_img'"))) {
				$ic = [];
				$cq = db::query("show columns from product_img");
				while ($c = mysqli_fetch_assoc($cq)) if (!in_array($c['Field'], ['id', 'product_id'], true)) $ic[] = '`'.$c['Field'].'`';
				if ($ic) db::query("insert into product_img (product_id, ".implode(',', $ic).") select '$nid', ".implode(',', $ic)." from product_img where product_id = '$id'");
			}
			return $nid;
		}

		// Санатты бүкіл тағамымен көшіру. Сеттер соңынан, ішіндегі позициялар жаңа көшірмелерге бұрылады.
		public static function copy_catalog($company, $kid, $br) {
			$company = (int)$company; $kid = (int)$kid; $br = (int)$br;
			$k = mysqli_fetch_assoc(db::query("select * from product_catalog where id = '$kid' and company_id = '$company'"));
			if (!$k) return 0;
			$skip = ['id' => 1, 'ins_dt' => 1, 'ubd_dt' => 1, 'src_company_id' => 1];
			$k['branch_id'] = $br;
			$cols = []; $vals = [];
			foreach ($k as $c => $v) {
				if (isset($skip[$c])) continue;
				$cols[] = "`$c`";
				$vals[] = $v === null ? 'NULL' : "'".mysqli_real_escape_string(db::$connect, (string)$v)."'";
			}
			if (!db::query("insert into product_catalog (".implode(',', $cols).") values (".implode(',', $vals).")")) return 0;
			$nk = (int)mysqli_insert_id(db::$connect);
			$ids = [];
			$q = db::query("select p.id from product p where p.catalog_id = '$kid' and p.company_id = '$company' and p.arh = 0
				order by exists (select 1 from product_set_item s where s.set_id = p.id) asc, p.id asc");
			while ($q && $r = mysqli_fetch_row($q)) $ids[] = (int)$r[0];
			$map = [];
			foreach ($ids as $pid) if ($n = self::copy_product($company, $pid, $br, $nk, $map)) $map[$pid] = $n;
			return ['id' => $nk, 'n' => count($map)];
		}
	}
