<?
	// ОПиУ (күндік кіріс/шығыс) — Google кестедегі «Kuimak / ОПиУ по расчету» құрылымы.
	// Жолдар осы жерде анықталады. Түрлері:
	//   auto — базадан өзі есептеледі (сатылым, тапсырыс саны, курьер жалақысы)
	//   in   — қолмен енгізіледі (сұр ұяшықтар), company_pnl кестесінде сақталады
	//   sum  — басқа жолдардың қосындысы
	//   calc — формула (пайыз, орташа чек т.б.), JS ішінде есептеледі
	// fmt: m — ақша, c — дана, p — пайыз

	// Кесте жоқ болса, өзі құрылады (тек жаңа бос кесте, бар деректерге тимейді)
	function rnp_table() {
		db::query("CREATE TABLE IF NOT EXISTS `company_pnl` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`company_id` int(11) NOT NULL,
			`branch_id` int(11) NOT NULL DEFAULT 0 COMMENT '0 = бүкіл компания (ортақ шығын)',
			`day` date NOT NULL COMMENT 'жоспар үшін айдың 1-күні',
			`plan` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = айлық жоспар',
			`row_key` varchar(40) NOT NULL,
			`amount` bigint(20) NOT NULL DEFAULT 0,
			`upd_by` int(11) DEFAULT NULL,
			`upd_dt` datetime DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `company_branch_plan_day_row` (`company_id`, `branch_id`, `plan`, `day`, `row_key`),
			KEY `company_day` (`company_id`, `day`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='ОПиУ: күндік шығындар мен жоспар'");
	}

	// ---------- Точкалар (2026-12-05: біріктірілген компания) ----------
	// company_pnl.branch_id: 0 = бүкіл компанияның ортақ шығыны, N = тек сол точканың шығыны.
	// Точка көрінісінде: сатылым/тапсырыс/курьер — сол точканың тапсырыстарынан; қолмен жазылғандар — точканың өзінікі
	// + ортақ шығынның үлесі. Үлес company.cost_split бойынша: orders (тапсырыс саны, әдепкі) | sales (сатылым) | fixed (company_branch.cost_share %).
	// «Себес продукт» (cost) ортақ жазылса — точканың өзі сатқан тағамның граммовкасы бойынша (product_raw_move sale), дерек жоқ болса сатылым үлесімен.
	function rnp_col_ok($t, $c) { $q = sch::q("SHOW COLUMNS FROM `$t` LIKE '$c'"); return $q && mysqli_num_rows($q) > 0; }
	function rnp_branches($company) {
		$b = [];
		$q = db::query("select id, name from company_branch where company_id = '".intval($company)."' order by number asc, id asc");
		while ($q && $r = mysqli_fetch_assoc($q)) $b[intval($r['id'])] = $r['name'];
		return $b;
	}
	function rnp_fbranch($branches) { $f = intval(@$_GET['branch']); return (count($branches) > 1 && isset($branches[$f])) ? $f : 0; }

	// [баған => үлес 0..1] екі түрі: 'sh' — ортақ шығын, 'cost' — себес
	function rnp_shares($company, $fb, $branches, $cols, $b_ord, $p_start, $p_to) {
		$company = intval($company); $fb = intval($fb);
		$sh = []; $cs = [];
		foreach ($cols as $d) { $sh[$d] = 1; $cs[$d] = 1; }
		if (!$fb) return ['sh' => $sh, 'cost' => $cs];
		$cmp = mysqli_fetch_assoc(db::query("select * from company where id = '$company'"));
		$mode = in_array(@$cmp['cost_split'], ['orders', 'sales', 'fixed'], true) ? $cmp['cost_split'] : 'orders';
		// бекітілген %: бос болса — тең бөлінеді
		$fx = 1 / max(1, count($branches));
		if (rnp_col_ok('company_branch', 'cost_share')) {
			$set = 0; $n_null = 0; $mine = null;
			$q = db::query("select id, cost_share from company_branch where company_id = '$company'");
			while ($q && $r = mysqli_fetch_assoc($q)) { if ($r['cost_share'] === null) $n_null++; else $set += floatval($r['cost_share']); if (intval($r['id']) == $fb) $mine = $r['cost_share']; }
			$fx = $mine !== null ? floatval($mine) / 100 : ($n_null ? max(0, 100 - $set) / 100 / $n_null : 0);
		}
		$ok_st = "order_status in (1, 8, 2, 11, 3, 9, 4)";
		$ord = []; $sal = [];
		$q = db::query("select $b_ord as d, SUM(IF(branch_id = '$fb', 1, 0)) as cb, COUNT(*) as ca, SUM(IF(branch_id = '$fb', total, 0)) as sb, SUM(total) as sa
			from retail_orders where company_id = '$company' and number is not null and $ok_st and ins_dt >= '$p_start' and ins_dt < '$p_to' group by d");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			if (intval($r['ca'])) $ord[$r['d']] = intval($r['cb']) / intval($r['ca']);
			if (floatval($r['sa']) > 0) $sal[$r['d']] = floatval($r['sb']) / floatval($r['sa']);
		}
		$raw = [];
		$q = db::query("select ".str_replace('ins_dt', 'dt', $b_ord)." as d, SUM(IF(branch_id = '$fb', -qty * price, 0)) as cb, SUM(-qty * price) as ca
			from product_raw_move where company_id = '$company' and type = 'sale' and dt >= '$p_start' and dt < '$p_to' group by d");
		while ($q && $r = mysqli_fetch_assoc($q)) if (floatval($r['ca']) > 0) $raw[$r['d']] = floatval($r['cb']) / floatval($r['ca']);
		foreach ($cols as $d) {
			$sh[$d] = $mode == 'fixed' ? $fx : ($mode == 'sales' ? ($sal[$d] ?? $fx) : ($ord[$d] ?? $fx));
			$cs[$d] = $raw[$d] ?? ($sal[$d] ?? $sh[$d]);
		}
		return ['sh' => $sh, 'cost' => $cs, 'mode' => $mode];
	}

	// Қолмен жазылғандар (company_pnl, plan = 0): [баған][row_key] => сома. $fb = 0 — бәрі қосылады.
	function rnp_pnl_vals($company, $fb, $shares, $b_pnl, $r_start, $r_end, $keys_sql = '') {
		$company = intval($company); $fb = intval($fb);
		$out = [];
		$has_b = rnp_col_ok('company_pnl', 'branch_id');
		$bc = $has_b ? 'branch_id' : '0';
		$bw = ($fb && $has_b) ? " and branch_id in (0, '$fb')" : '';
		$q = db::query("select $b_pnl as d, row_key, $bc as b, SUM(amount) as amount from company_pnl
			where company_id = '$company' and `plan` = 0 and `day` >= '$r_start' and `day` < '$r_end'$bw$keys_sql group by d, row_key, b");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$d = $r['d']; $k = $r['row_key']; $a = floatval($r['amount']);
			if ($fb && !intval($r['b'])) $a *= $k == 'cost' ? ($shares['cost'][$d] ?? 1) : ($shares['sh'][$d] ?? 1);
			$out[$d][$k] = (isset($out[$d][$k]) ? $out[$d][$k] : 0) + $a;
		}
		foreach ($out as $d => $x) foreach ($x as $k => $v) $out[$d][$k] = intval(round($v));
		return $out;
	}
	// Точка ауыстырғышы (Статистика бетіндегідей)
	function rnp_branch_seg($branches, $fb, $q_period) {
		if (count($branches) < 2) return '';
		$h = '<div class="rnp_seg rnp_seg_sub"><a class="rnp_seg_i'.(!$fb ? ' rnp_seg_act' : '').'" href="?'.htmlspecialchars($q_period).'">Барлығы</a>';
		foreach ($branches as $id => $n) $h .= '<a class="rnp_seg_i'.($fb == $id ? ' rnp_seg_act' : '').'" href="?'.htmlspecialchars($q_period).'&branch='.$id.'">'.htmlspecialchars($n).'</a>';
		return $h.'</div>';
	}

	// Сату арналары: тапсырыс түрі (retail_orders_type) бойынша
	function rnp_channels() {
		return [
			1 => 'Жеткізу',
			2 => 'Собой',
			3 => 'Зал (сервис)',
			4 => 'Кофе',
		];
	}

	// $types — компанияда бар тапсырыс түрлері (сатылымы бар)
	function rnp_rows($types) {
		$ch = rnp_channels();
		$r = [];

		// ---------- Сатылым ----------
		$s = []; $c = [];
		foreach ($types as $t) { $s[] = 's_t'.$t; $c[] = 'c_t'.$t; }
		$s[] = 's_agg'; $c[] = 'c_agg';
		$r[] = ['k' => 'sales', 'n' => 'Жалпы сатылым', 't' => 'sum', 'of' => $s, 'fmt' => 'm', 'st' => 'hd_g'];
		$r[] = ['k' => 'orders', 'n' => 'Тапсырыс саны', 't' => 'sum', 'of' => $c, 'fmt' => 'c', 'st' => 'b'];
		$r[] = ['k' => 'avg', 'n' => 'Орташа чек', 't' => 'calc', 'f' => ['div', 'sales', 'orders'], 'fmt' => 'm', 'st' => 'b'];
		foreach ($types as $t) {
			$r[] = ['k' => 's_t'.$t, 'n' => $ch[$t] ?? ('Түр '.$t), 't' => 'auto', 'fmt' => 'm', 'st' => 'grp'];
			$r[] = ['k' => 'c_t'.$t, 'n' => 'Тапсырыс саны', 't' => 'auto', 'fmt' => 'c', 'st' => 'l1'];
			$r[] = ['k' => 'a_t'.$t, 'n' => 'Орташа чек', 't' => 'calc', 'f' => ['div', 's_t'.$t, 'c_t'.$t], 'fmt' => 'm', 'st' => 'l1'];
		}
		$r[] = ['k' => 's_agg', 'n' => 'Агрегатор (Glovo, Wolt)', 't' => 'in', 'fmt' => 'm', 'st' => 'grp'];
		$r[] = ['k' => 'c_agg', 'n' => 'Тапсырыс саны', 't' => 'in', 'fmt' => 'c', 'st' => 'l1'];
		$r[] = ['k' => 'a_agg', 'n' => 'Орташа чек', 't' => 'calc', 'f' => ['div', 's_agg', 'c_agg'], 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => '', 't' => 'gap'];

		// ---------- Айнымалы шығындар ----------
		$r[] = ['k' => 'var', 'n' => 'Айнымалы шығындар', 't' => 'sum', 'of' => ['gen', 'mkt'], 'fmt' => 'm', 'st' => 'hd_d'];
		$r[] = ['k' => 'gen', 'n' => 'Жалпы шығындар', 't' => 'sum', 'of' => ['ret', 'cost', 'courier', 'var_other'], 'fmt' => 'm', 'st' => 'grp'];
		$r[] = ['k' => 'ret', 'n' => 'Возврат', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'cost', 'n' => 'Себес продукт', 't' => 'auto', 'fmt' => 'm', 'st' => 'l1']; // 2026-12-20: сатылған тағамдардың граммовка себесінен (rnp_cost_auto)
		$r[] = ['k' => 'cost_p', 'n' => 'Себес үлесі, %', 't' => 'calc', 'f' => ['pct', 'cost', 'sales'], 'fmt' => 'p', 'st' => 'l1'];
		$r[] = ['k' => 'courier', 'n' => 'Курьер жалақысы', 't' => 'auto', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'var_other', 'n' => 'Басқада', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => '', 't' => 'gap'];
		$r[] = ['k' => 'mkt', 'n' => 'Маркетинг', 't' => 'sum', 'of' => array_merge(['m_t_hall', 'm_t_dlv', 'm_tiktok', 'm_agg', 'm_print', 'm_other'], rnp_ad_keys()), 'fmt' => 'm', 'st' => 'grp'];
		$r[] = ['k' => 'mkt_cpo', 'n' => 'Бір тапсырыс бағасы', 't' => 'calc', 'f' => ['div', 'mkt', 'orders'], 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'm_t_hall', 'n' => 'Таргет - зал', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'm_t_dlv', 'n' => 'Таргет - жеткізу', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'm_tiktok', 'n' => 'Тик-ток', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'm_agg', 'n' => 'Glovo реклама', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'm_print', 'n' => 'Жарнамалық материалдар', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'm_other', 'n' => 'Басқада', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		// 2026-12-21: жарнама кабинетінен API арқылы (/ads/, config/ads.php) — дерегі болса ғана көрінеді
		$r[] = ['k' => 'ad_meta', 'n' => 'Meta (FB/IG) · API', 't' => 'auto', 'fmt' => 'm', 'st' => 'l1', 'old' => 1];
		$r[] = ['k' => 'ad_tiktok', 'n' => 'TikTok · API', 't' => 'auto', 'fmt' => 'm', 'st' => 'l1', 'old' => 1];
		$r[] = ['k' => 'ad_google', 'n' => 'Google · API', 't' => 'auto', 'fmt' => 'm', 'st' => 'l1', 'old' => 1];
		$r[] = ['k' => '', 't' => 'gap'];

		// ---------- Маржа ----------
		$r[] = ['k' => 'margin', 'n' => 'Маржа пайдасы', 't' => 'calc', 'f' => ['sub', 'sales', 'var'], 'fmt' => 'm', 'st' => 'hd_o'];
		$r[] = ['k' => 'margin_p', 'n' => 'Маржинальность, %', 't' => 'calc', 'f' => ['pct', 'margin', 'sales'], 'fmt' => 'p', 'st' => 'b'];
		$r[] = ['k' => 'roi', 'n' => 'ROI (ақталымы)', 't' => 'calc', 'f' => ['pct', 'margin', 'var'], 'fmt' => 'p', 'st' => 'b'];
		$r[] = ['k' => '', 't' => 'gap'];

		// ---------- Тұрақты шығындар ----------
		$r[] = ['k' => 'fix', 'n' => 'Тұрақты шығындар', 't' => 'sum', 'of' => ['f_rent', 'f_util', 'f_net', 'f_bank', 'f_other', 'staff', 'own'], 'fmt' => 'm', 'st' => 'hd_d'];
		$r[] = ['k' => 'f_rent', 'n' => 'Аренда', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'f_util', 'n' => 'Коммуналдық төлемдер', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'f_net', 'n' => 'Байланыс, Internet, ТВ', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'f_bank', 'n' => 'Банктік шығындар', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'f_other', 'n' => 'Басқада', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => '', 't' => 'gap'];
		// Қызметкерлер жалақысы (2026-12-20): Повар, Оператор, Админ, Маркетолог — қолмен осы жерге жазылады.
		// Курьер жалақысы мұнда емес: ол фактімен (тапсырыстардан / курьер есебінен) жоғарыда «Курьер жалақысы» жолында өзі толады.
		// st_kitchen (бұрын «Кухня») = Повар, st_agency (бұрын «Маркетинг агенттігі») = Маркетолог — бұрынғы жазбалар сақталады.
		// 'old' => 1: ескі жол, кезеңде жазбасы болса ғана көрінеді (бет rnp_rows_trim арқылы алып тастайды).
		$r[] = ['k' => 'staff', 'n' => 'Қызметкерлердің жалақысы', 't' => 'sum', 'of' => rnp_staff_keys(), 'fmt' => 'm', 'st' => 'grp'];
		$r[] = ['k' => 'st_kitchen', 'n' => 'Повар', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'st_oper', 'n' => 'Оператор', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'st_admin', 'n' => 'Админ', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'st_agency', 'n' => 'Маркетолог', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'st_tech', 'n' => 'Тех персонал', 't' => 'in', 'fmt' => 'm', 'st' => 'l1']; // user 2026-12-20
		$r[] = ['k' => 'st_hall', 'n' => 'Зал (ескі)', 't' => 'in', 'fmt' => 'm', 'st' => 'l1', 'old' => 1];
		$r[] = ['k' => 'st_other', 'n' => 'Басқада (ескі)', 't' => 'in', 'fmt' => 'm', 'st' => 'l1', 'old' => 1];
		$r[] = ['k' => '', 't' => 'gap'];
		$r[] = ['k' => 'own', 'n' => 'Басшылық (иесінің үлесі)', 't' => 'sum', 'of' => ['own_hall', 'own_dlv'], 'fmt' => 'm', 'st' => 'grp'];
		$r[] = ['k' => 'own_hall', 'n' => 'Зал', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => 'own_dlv', 'n' => 'Жеткізу', 't' => 'in', 'fmt' => 'm', 'st' => 'l1'];
		$r[] = ['k' => '', 't' => 'gap'];

		// ---------- Нәтиже ----------
		$r[] = ['k' => 'ebitda', 'n' => 'Операциялық пайда (EBITDA)', 't' => 'calc', 'f' => ['sub', 'margin', 'fix'], 'fmt' => 'm', 'st' => 'hd_o'];
		$r[] = ['k' => 'ebitda_p', 'n' => 'EBITDA маржасы, %', 't' => 'calc', 'f' => ['pct', 'ebitda', 'sales'], 'fmt' => 'p', 'st' => 'b'];
		$r[] = ['k' => '', 't' => 'gap'];
		$r[] = ['k' => 'invest', 'n' => 'Қайта салым (вложение)', 't' => 'in', 'fmt' => 'm', 'st' => 'hd_g'];
		$r[] = ['k' => 'net', 'n' => 'Таза пайда', 't' => 'calc', 'f' => ['add', 'ebitda', 'invest'], 'fmt' => 'm', 'st' => 'hd_n'];
		$r[] = ['k' => 'net_p', 'n' => 'Таза пайда маржасы, %', 't' => 'calc', 'f' => ['pct', 'net', 'sales'], 'fmt' => 'p', 'st' => 'b'];

		return $r;
	}

	// «Себес продукт» автомат (user 2026-12-20): сатылған тағам саны × тағамның себесі (граммовка, шикізаттың қазіргі бағасы —
	// Тағамдар / Себес беттерімен бір функция products/cost2/gram.php). Тек сәтті тапсырыстар (отказсыз). Кг тағам — салмағымен.
	// Қайтарады: [баған => себес]. Бұрын қолмен жазылған «cost» (company_pnl) сол күнге қолмен жазылған мән болып қалады.
	function rnp_cost_auto($company, $fb, $b_ord, $p_start, $p_to) {
		$company = intval($company); $fb = intval($fb);
		if (!$company) return [];
		foreach (['product_raw', 'product_comp', 'product_comp_part', 'product_item'] as $tb) { $t = sch::q("SHOW TABLES LIKE '$tb'"); if (!$t || !mysqli_num_rows($t)) return []; }
		require_once __DIR__.'/../products/cost2/gram.php';
		$st = c2gram::status($company);
		$out = [];
		if (!$st) return $out;
		$ok_st = "o.order_status in (1, 8, 2, 11, 3, 9, 4)";
		$qty = fun::has_col('retail_orders_products', 'weight') ? "IF(op.weight > 0, op.weight, op.quantity)" : "op.quantity";
		$q = db::query("select ".str_replace('ins_dt', 'o.ins_dt', $b_ord)." as d, op.product_id as p, SUM($qty) as n
			from retail_orders_products op join retail_orders o on o.id = op.order_id
			where o.company_id = '$company' and o.number is not null and $ok_st and o.ins_dt >= '$p_start' and o.ins_dt < '$p_to'".($fb ? " and o.branch_id = '$fb'" : "")."
			group by d, p");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$c = isset($st[intval($r['p'])]) ? floatval($st[intval($r['p'])]['cost']) : 0;
			if ($c > 0) $out[$r['d']] = (isset($out[$r['d']]) ? $out[$r['d']] : 0) + $c * floatval($r['n']);
		}
		foreach ($out as $d => $v) $out[$d] = intval(round($v));
		return $out;
	}

	// Кезеңнің қорытындысы (Статистика беті үшін, 2026-12-20): ОПиУ кестесімен бірдей формула.
	// Айналым = Жалпы сатылым (тапсырыстар + бізде қалған отказ ақшасы + қолмен жазылған агрегатор),
	// Шығын = айнымалы (возврат, себес, курьер, басқа, маркетинг) + тұрақты (аренда … жалақы, басшылық),
	// Таза пайда = Айналым − Шығын + Қайта салым. $r_start..$r_end — күндер [ , ), $p_start..$p_to — тапсырыс уақыты.
	function rnp_net($company, $fb, $branches, $r_start, $r_end, $p_start, $p_to) {
		$company = intval($company); $fb = intval($fb);
		$bd = "DATE(DATE_SUB(ins_dt, INTERVAL 6 HOUR))";
		$ok_st = "order_status in (1, 8, 2, 11, 3, 9, 4)";
		$br_o = $fb ? " and branch_id = '$fb'" : "";
		$types = implode(', ', array_keys(rnp_channels()));
		$r = mysqli_fetch_assoc(db::query("select SUM(IF($ok_st, total, 0)) + SUM(IF(order_status in (6, 10), kept_sum, 0)) as sm
			from retail_orders where company_id = '$company' and number is not null and order_type in ($types) and ins_dt >= '$p_start' and ins_dt < '$p_to'$br_o"));
		$orders = intval(@$r['sm']);

		// курьер жалақысы — ОПиУ index.php-дегідей: сақталған күндік есеп, болмаса тапсырыстардан
		$courier = 0; $saved = [];
		if (mysqli_num_rows(sch::q("SHOW TABLES LIKE 'courier_day_report'")) > 0) {
			$q = db::query("select `day` as dd, courier_id as u, salary from courier_day_report where company_id = '$company' and `day` >= '$r_start' and `day` < '$r_end'");
			while ($q && $x = mysqli_fetch_assoc($q)) { $saved[$x['dd'].'|'.$x['u']] = intval($x['salary']); if (!$fb) $courier += intval($x['salary']); }
		}
		$dprice = intval(@mysqli_fetch_assoc(db::query("select delivery_price from company where id = '$company'"))['delivery_price']);
		$q = db::query("select $bd as dd, `сourier_id` as u, COUNT(*) as n, SUM(pay_delivery) as pd, SUM(IF(branch_id = '$fb', 1, 0)) as nb, SUM(IF(branch_id = '$fb', pay_delivery, 0)) as pdb
			from retail_orders where company_id = '$company' and number is not null and `сourier_id` > 0 and order_status in (1, 8, 2, 11, 3, 4)
				and ins_dt >= '$p_start' and ins_dt < '$p_to' group by dd, u");
		while ($q && $x = mysqli_fetch_assoc($q)) {
			$sk = $x['dd'].'|'.$x['u'];
			if ($fb) $courier += isset($saved[$sk]) ? (intval($x['n']) ? round($saved[$sk] * intval($x['nb']) / intval($x['n'])) : 0) : intval($x['pdb']) + intval($x['nb']) * $dprice;
			elseif (!isset($saved[$sk])) $courier += intval($x['pd']) + intval($x['n']) * $dprice;
		}

		// қолмен жазылғандар (company_pnl): точкада — өзінікі + ортақтың үлесі
		$m = []; $filled = false; $man_cost = [];
		if (mysqli_num_rows(sch::q("SHOW TABLES LIKE 'company_pnl'")) > 0) {
			$cols = [];
			for ($t = strtotime($r_start); $t < strtotime($r_end); $t += 86400) $cols[] = date('Y-m-d', $t);
			$shares = rnp_shares($company, $fb, $branches, $cols, $bd, $p_start, $p_to);
			foreach (rnp_pnl_vals($company, $fb, $shares, "`day`", $r_start, $r_end) as $d => $x) foreach ($x as $k => $v) { $m[$k] = intval(@$m[$k]) + $v; if ($v && strpos($k, 'dr_') !== 0) $filled = true; if ($k == 'cost' && $v) $man_cost[$d] = 1; }
		}
		// себес: автомат, қолмен жазылған күндерде — қолмен жазылғаны
		$auto = rnp_cost_auto($company, $fb, $bd, $p_start, $p_to);
		foreach ($auto as $d => $v) if (empty($man_cost[$d])) $m['cost'] = intval(@$m['cost']) + $v;
		$g = function ($keys) use ($m) { $s = 0; foreach ($keys as $k) $s += intval(@$m[$k]); return $s; };
		$sales = $orders + $g(['s_agg']);
		$var = $g(array_merge(['ret', 'cost', 'var_other', 'm_t_hall', 'm_t_dlv', 'm_tiktok', 'm_agg', 'm_print', 'm_other'], rnp_ad_keys())) + $courier;
		$fix = $g(array_merge(['f_rent', 'f_util', 'f_net', 'f_bank', 'f_other', 'own_hall', 'own_dlv'], rnp_staff_keys()));
		$net = $sales - $var - $fix + $g(['invest']);
		return ['sales' => $sales, 'var' => $var, 'fix' => $fix, 'cost_p' => intval(@$m['cost']), 'cost' => $var + $fix, 'net' => $net, 'filled' => $filled,
			'net_p' => $sales ? round($net / $sales * 100) : 0];
	}

	// Жарнама кабинетінен API арқылы түсетін шығын кілттері (config/ads.php)
	function rnp_ad_keys() { return ['ad_meta', 'ad_tiktok', 'ad_google']; }

	// Қызметкерлер жалақысының барлық кілттері (ОПиУ мен Себес «Айлық» фактісі ортақ қолданады)
	function rnp_staff_keys() { return ['st_kitchen', 'st_oper', 'st_admin', 'st_agency', 'st_tech', 'st_hall', 'st_other']; }

	// 'old' белгісі бар жолдар: кезеңнің ешбір бағанында мәні жоқ болса — алынады
	function rnp_rows_trim($rows, $val) {
		$drop = [];
		foreach ($rows as $r) if (!empty($r['old'])) {
			$has = false;
			foreach ($val as $x) if (!empty($x[$r['k']])) { $has = true; break; }
			if (!$has) $drop[$r['k']] = 1;
		}
		if (!$drop) return $rows;
		$out = [];
		foreach ($rows as $r) {
			if (isset($drop[$r['k']])) continue;
			if ($r['t'] == 'sum') $r['of'] = array_values(array_filter($r['of'], function ($k) use ($drop) { return !isset($drop[$k]); }));
			$out[] = $r;
		}
		return $out;
	}

	// Сақтауға рұқсат етілген кілттер: күнге — тек «in», жоспарға — «in» мен «auto»
	function rnp_keys($rows, $plan) {
		$k = [];
		foreach ($rows as $r) if ($r['t'] == 'in' || ($plan && $r['t'] == 'auto')) $k[$r['k']] = 1;
		return $k;
	}

	// Компанияда сатылымы бар тапсырыс түрлері (1 мен 2 әрдайым көрінеді)
	function rnp_types($company) {
		$types = [1 => 1, 2 => 1];
		$q = db::query("select distinct order_type from retail_orders where company_id = '$company' and order_type is not null");
		while ($q && $d = mysqli_fetch_assoc($q)) if (isset(rnp_channels()[intval($d['order_type'])])) $types[intval($d['order_type'])] = 1;
		ksort($types);
		return array_keys($types);
	}

	// Кезең: d — ай ішіндегі күндер, w — ай ішіндегі апталар (?m=YYYY-MM), m — жыл айлары (?y=YYYY).
	// Қайтарады: mode, cols (баған кілттері), heads (баған аттары), cur (бүгінгі баған), r_start/r_end (күн аралығы),
	// p_start/p_end/p_to (тапсырыс уақыты), b_ord/b_pnl (SQL топтау өрнегі), title, prev_link, next_link, ym
	function rnp_period($today_bd, $now_dt, $fill = true) {
		$m_names = ['', 'Қаңтар', 'Ақпан', 'Наурыз', 'Сәуір', 'Мамыр', 'Маусым', 'Шілде', 'Тамыз', 'Қыркүйек', 'Қазан', 'Қараша', 'Желтоқсан'];
		$m_low = ['', 'қаңтар', 'ақпан', 'наурыз', 'сәуір', 'мамыр', 'маусым', 'шілде', 'тамыз', 'қыркүйек', 'қазан', 'қараша', 'желтоқсан'];
		$wd = ['Жс', 'Дс', 'Сс', 'Ср', 'Бс', 'Жм', 'Сб'];
		$w_full = ['Жексенбі', 'Дүйсенбі', 'Сейсенбі', 'Сәрсенбі', 'Бейсенбі', 'Жұма', 'Сенбі'];

		// f = Толтыру (бір күн, өзгертуге болады); d, w, m, y = Қарау/анализ (тек оқу)
		// $fill = false — бетте толтыру жоқ (РНП: бәрі базадан мен ОПиУ-дан), тек Қарау
		$mode = in_array(@$_GET['mode'], $fill ? ['f', 'w', 'm', 'y'] : ['w', 'm', 'y'], true) ? $_GET['mode'] : 'w'; // әдепкі — осы апта
		$pm = $mode == 'f' ? 'd' : $mode; // кезең түрі
		$by = ($mode == 'm' && @$_GET['by'] == 'w') ? 'w' : 'd'; // Ай ішінде: күндер не апталар
		$bd = "DATE(DATE_SUB(ins_dt, INTERVAL 6 HOUR))"; // жұмыс күні
		$cols = []; $heads = [];

		// Әр көрініс тек БІР кезеңді көрсетеді (2026-11-03 пайдаланушы талабы):
		// Күн — бір күн, Апта — бір апта (7 күн), Ай — бір ай (күндері), Жыл — бір жыл (айлары).
		// Кезең ?d=YYYY-MM-DD күні арқылы беріледі (ескі ?m=YYYY-MM, ?y=YYYY да жүреді).
		$ad = $today_bd;
		if (preg_match('/^20\d{2}-\d{2}-\d{2}$/', (string)@$_GET['d']) && strtotime($_GET['d'])) $ad = date('Y-m-d', strtotime($_GET['d']));
		elseif (preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', (string)@$_GET['m'])) $ad = $_GET['m'] == substr($today_bd, 0, 7) ? $today_bd : $_GET['m'].'-01';
		elseif (preg_match('/^20\d{2}$/', (string)@$_GET['y'])) $ad = $_GET['y'] == substr($today_bd, 0, 4) ? $today_bd : $_GET['y'].'-01-01';
		$at = strtotime($ad);
		$day_head = function ($t) use ($wd) { $w = intval(date('w', $t)); return [date('d.m', $t), $wd[$w], $w == 0 || $w == 6]; };

		if ($pm == 'd') {
			$r_start = $ad;
			$r_end = date('Y-m-d', strtotime('+1 day', $at));
			$cols[] = $ad; $heads[$ad] = $day_head($at);
			$title = intval(date('j', $at)).' '.$m_low[intval(date('n', $at))].', '.mb_strtolower($w_full[intval(date('w', $at))]).($ad == $today_bd ? ' · бүгін' : '');
			$prev_d = date('Y-m-d', strtotime('-1 day', $at)); $next_d = $r_end;
			$b_ord = $bd; $b_pnl = "`day`";
		} elseif ($pm == 'w') {
			$ws = strtotime('-'.(intval(date('N', $at)) - 1).' day', $at);
			$r_start = date('Y-m-d', $ws);
			$r_end = date('Y-m-d', strtotime('+7 day', $ws));
			for ($i = 0; $i < 7; $i++) { $t = strtotime("+$i day", $ws); $k = date('Y-m-d', $t); $cols[] = $k; $heads[$k] = $day_head($t); }
			$we = strtotime('+6 day', $ws);
			$title = intval(date('j', $ws)).(date('n', $ws) != date('n', $we) ? ' '.$m_low[intval(date('n', $ws))] : '').' – '.intval(date('j', $we)).' '.$m_low[intval(date('n', $we))].($today_bd >= $r_start && $today_bd < $r_end ? ' · осы апта' : '');
			$prev_d = date('Y-m-d', strtotime('-7 day', $ws)); $next_d = $r_end;
			$b_ord = $bd; $b_pnl = "`day`";
		} elseif ($pm == 'm') {
			$r_start = date('Y-m-01', $at);
			$r_end = date('Y-m-d', strtotime("$r_start +1 month"));
			if ($by == 'w') {
				// Ай → Апталар: Дс–Жс апталар, ай шекарасында қиылады (қосындысы айға тең)
				$n = 0;
				for ($t = strtotime($r_start); $t < strtotime($r_end); $t = $e + 86400) {
					$e = strtotime('+'.(7 - intval(date('N', $t))).' day', $t);
					if ($e >= strtotime($r_end)) $e = strtotime($r_end) - 86400;
					$k = 'w'.date('Y-m-d', $t); $n++;
					$cols[] = $k; $heads[$k] = [date('d', $t).'–'.date('d.m', $e), $n.'-апта', false];
					if ($today_bd >= date('Y-m-d', $t) && $today_bd <= date('Y-m-d', $e)) $cur_w = $k;
				}
				$b_ord = "CONCAT('w', GREATEST(DATE_SUB($bd, INTERVAL WEEKDAY($bd) DAY), DATE('$r_start')))";
				$b_pnl = "CONCAT('w', GREATEST(DATE_SUB(`day`, INTERVAL WEEKDAY(`day`) DAY), DATE('$r_start')))";
			} else
			for ($t = strtotime($r_start); $t < strtotime($r_end); $t = strtotime('+1 day', $t)) { $k = date('Y-m-d', $t); $cols[] = $k; $heads[$k] = $day_head($t); }
			$title = $m_names[intval(date('n', $at))].' '.date('Y', $at);
			$prev_d = date('Y-m-d', strtotime("$r_start -1 month")); $next_d = $r_end;
			if ($by != 'w') { $b_ord = $bd; $b_pnl = "`day`"; }
		} else {
			$yy = intval(date('Y', $at));
			$r_start = "$yy-01-01"; $r_end = ($yy + 1).'-01-01';
			for ($i = 1; $i <= 12; $i++) { $k = $yy.'-'.str_pad($i, 2, '0', STR_PAD_LEFT); $cols[] = $k; $heads[$k] = [$m_names[$i], (string)$yy, false]; }
			$title = $yy.' жыл';
			$prev_d = ($yy - 1).'-01-01'; $next_d = $r_end;
			$b_ord = "DATE_FORMAT($bd, '%Y-%m')";
			$b_pnl = "DATE_FORMAT(`day`, '%Y-%m')";
		}
		// бүгін осы кезеңге кірсе, бүгінгі баған белгіленеді
		$cur = $pm == 'y' ? substr($today_bd, 0, 7) : (isset($cur_w) ? $cur_w : $today_bd);
		$q_br = intval(@$_GET['branch']) ? '&branch='.intval($_GET['branch']) : ''; // точка сүзгісі сілтемелерде сақталады
		$q_by = ($by == 'w' ? '&by=w' : '').$q_br;
		$prev_link = "?mode=$mode&d=$prev_d$q_by";
		$next_link = "?mode=$mode&d=$next_d$q_by";
		$single = $pm == 'd';

		// Күн | Апта | Ай | Жыл ауыстырғышы: таңдалған күн сақталады (бүгін кезеңде болса — бүгін)
		$keep = ($today_bd >= $r_start && $today_bd < $r_end) ? $today_bd : $r_start;
		$mode_names = ['w' => 'Апта', 'm' => 'Ай', 'y' => 'Жыл']; // «Күн» көрінісі алынды (пайдаланушы): апта әдепкі
		$q_keep = ($keep == $today_bd ? '' : '&d='.$keep).$q_br;
		// Негізгісі — Қарау (Күн | Апта | Ай | Жыл). Толтыру — оң жақтағы бөлек «Запис қосу» батырмасы, ол әрқашан БҮГІНГІ күнді ашады.
		$mode_seg = '<div class="rnp_seg">';
		foreach ($mode_names as $k => $n) $mode_seg .= '<a class="rnp_seg_i'.($k == $mode ? ' rnp_seg_act' : '').'" href="?mode='.$k.$q_keep.'">'.$n.'</a>';
		$mode_seg .= '</div>';
		// Ай: қалай бөлінеді — Күндер не Апталар
		if ($mode == 'm') $mode_seg .= '<div class="rnp_seg rnp_seg_sub"><a class="rnp_seg_i'.($by != 'w' ? ' rnp_seg_act' : '').'" href="?mode=m'.$q_keep.'">Күндер</a><a class="rnp_seg_i'.($by == 'w' ? ' rnp_seg_act' : '').'" href="?mode=m'.$q_keep.'&by=w">Апталар</a></div>';
		$mode_add = !$fill ? '' : '<a class="rnp_add'.($mode == 'f' ? ' rnp_add_act' : '').'" href="?mode=f'.$q_br.'"><i class="fal fa-pen"></i>Запис қосу</a>';
		$mode_name = $mode == 'f' ? 'Толтыру' : $mode_names[$mode];
		$ym = substr($r_start, 0, 7);

		$p_start = "$r_start 06:00:00";
		$p_end = "$r_end 06:00:00";
		$p_to = ($now_dt < $p_end) ? $now_dt : $p_end; // алдағы предзаказдар есепке кірмейді
		$q_period = 'mode='.$mode.($keep == $today_bd ? '' : '&d='.$keep).($by == 'w' ? '&by=w' : ''); // точка ауыстырғышы үшін
		return compact('q_period', 'q_br', 'mode', 'cols', 'heads', 'cur', 'r_start', 'r_end', 'p_start', 'p_end', 'p_to', 'b_ord', 'b_pnl', 'bd', 'title', 'prev_link', 'next_link', 'ym', 'mode_name', 'mode_seg', 'mode_add', 'single', 'by');
	}
