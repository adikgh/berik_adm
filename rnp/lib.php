<?
	// РНП (рука на пульсе) — Google кестедегі «РНП - Барлыгы GPRO» құрылымы:
	// әр бренд бойынша күн сайын Айналым, Заказ саны, Орташа чек, Таргет расход, Клиент бағасы.
	// Айналым, заказ, жаңа/қайта келген клиенттер — базадан. Жарнама шығындары ОПиУ-мен ортақ (company_pnl m_*),
	// көрсетілім/клик/лид — тек РНП (rnp_*). Қолмен тек бір күннен жазылады (болашақ күн жоқ).
	// Кесте мен сақтау ОПиУ бетімен ортақ (../opiu/lib.php).
	include_once __DIR__.'/../opiu/lib.php';

	// Көрінетін компаниялар: тек жоғарыда таңдалған компания
	function rnp_companies($company, $user_right) {
		$list = [];
		// жоғарыда компания таңдалса — тек сол; таңдалмаса Создатель (1) бәрін көреді
		$all = @$user_right['positions_id'] == 1 && !intval($company);
		$q = db::query("select id, name from company ".($all ? "" : "where id = '".intval($company)."'")." order by number asc, id asc");
		while ($q && $d = mysqli_fetch_assoc($q)) $list[intval($d['id'])] = $d['name'];
		return $list;
	}

	// Қолмен жазылатын РНП жолдары: суффикс → company_pnl row_key (ОПиУ-мен ортақтары бір деректер)
	function rnp_in_map() {
		return [
			'th' => 'm_t_hall',  // Таргет - зал (ОПиУ)
			'td' => 'm_t_dlv',   // Таргет - жеткізу (ОПиУ)
			'tt' => 'm_tiktok',  // Тик-ток (ОПиУ)
			'ta' => 'm_agg',     // Glovo реклама (ОПиУ)
			'tp' => 'm_print',   // Жарнамалық материалдар (ОПиУ)
			'to' => 'm_other',   // Басқа маркетинг (ОПиУ)
			'im' => 'rnp_impr',  // Көрсетілім (тек РНП)
			'cl' => 'rnp_click', // Клик (тек РНП)
			'ld' => 'rnp_lead',  // Лид / хабарлама (тек РНП)
		];
	}

	// API арқылы түсетін жолдар (config/ads.php → company_pnl): row_key → суффикс
	function rnp_api_map() {
		return ['ad_meta' => 'tm', 'ad_tiktok' => 'tk', 'ad_google' => 'tg', 'ad_impr' => 'ima', 'ad_click' => 'cla'];
	}

	// Бір бренд блогы. $p — кілт префиксі (c13 не all). Жолдар: базадан (auto), қолмен (in), қосынды/есеп.
	function rnp_block($p, $name, $style) {
		$k = function ($x) use ($p) { return $p.'_'.$x; };
		return [
			['k' => '', 'n' => $name, 't' => 'title'],
			// сатылым — базадан
			['k' => $k('s'), 'n' => 'Айналым', 't' => 'auto', 'fmt' => 'm', 'st' => $style],
			['k' => $k('c'), 'n' => 'Заказ саны', 't' => 'auto', 'fmt' => 'c', 'st' => 'b'],
			['k' => $k('a'), 'n' => 'Орташа чек', 't' => 'calc', 'f' => ['div', $k('s'), $k('c')], 'fmt' => 'm', 'st' => 'l1'],
			// клиенттер — базадан (тапсырысқа байланған клиент бойынша)
			['k' => $k('nc'), 'n' => 'Жаңа клиенттер', 't' => 'auto', 'fmt' => 'c', 'st' => 'l1'],
			['k' => $k('rc'), 'n' => 'Қайта келген клиенттер', 't' => 'auto', 'fmt' => 'c', 'st' => 'l1'],
			['k' => $k('ncp'), 'n' => 'Жаңа клиент үлесі, %', 't' => 'calc', 'f' => ['pct', $k('nc'), $k('cc')], 'fmt' => 'p', 'st' => 'l1'],
			['k' => $k('cc'), 'n' => 'клиенттер', 't' => 'sum', 'of' => [$k('nc'), $k('rc')], 'fmt' => 'c', 'st' => 'l1', 'hide' => true],
			['k' => '', 't' => 'gap'],
			// жарнама шығыны
			['k' => $k('ad'), 'n' => 'Жарнама шығыны', 't' => 'sum', 'of' => [$k('t'), $k('tt'), $k('ta'), $k('tp'), $k('to')], 'fmt' => 'm', 'st' => 'hd_d'],
			['k' => $k('t'), 'n' => 'Таргет расход', 't' => 'sum', 'of' => [$k('th'), $k('td'), $k('tx'), $k('tm'), $k('tk'), $k('tg')], 'fmt' => 'm', 'st' => 'grp'],
			['k' => $k('th'), 'n' => 'Таргет - зал', 't' => 'in', 'fmt' => 'm', 'st' => 'l2', 'pg' => 'Таргет расход'],
			['k' => $k('td'), 'n' => 'Таргет - жеткізу', 't' => 'in', 'fmt' => 'm', 'st' => 'l2', 'pg' => 'Таргет расход'],
			// 2026-12-21: жарнама кабинетінен API арқылы (/ads/, config/ads.php) — дерегі болса ғана көрінеді ('old')
			['k' => $k('tm'), 'n' => 'Meta (FB/IG) · API', 't' => 'auto', 'fmt' => 'm', 'st' => 'l2', 'old' => 1],
			['k' => $k('tk'), 'n' => 'TikTok · API', 't' => 'auto', 'fmt' => 'm', 'st' => 'l2', 'old' => 1],
			['k' => $k('tg'), 'n' => 'Google · API', 't' => 'auto', 'fmt' => 'm', 'st' => 'l2', 'old' => 1],
			['k' => $k('tx'), 'n' => 'ескі таргет', 't' => 'auto', 'fmt' => 'm', 'st' => 'l2', 'hide' => true],
			['k' => $k('tt'), 'n' => 'Тик-ток', 't' => 'in', 'fmt' => 'm', 'st' => 'l1', 'pg' => 'Басқа жарнама'],
			['k' => $k('ta'), 'n' => 'Glovo реклама', 't' => 'in', 'fmt' => 'm', 'st' => 'l1', 'pg' => 'Басқа жарнама'],
			['k' => $k('tp'), 'n' => 'Жарнамалық материалдар', 't' => 'in', 'fmt' => 'm', 'st' => 'l1', 'pg' => 'Басқа жарнама'],
			['k' => $k('to'), 'n' => 'Басқа маркетинг', 't' => 'in', 'fmt' => 'm', 'st' => 'l1', 'pg' => 'Басқа жарнама'],
			['k' => '', 't' => 'gap'],
			// таргет воронкасы — жарнама кабинетінен күн сайын жазылады
			['k' => '', 'n' => 'Таргет воронкасы (жарнама кабинетінен)', 't' => 'sec'],
			['k' => $k('im'), 'n' => 'Көрсетілім', 't' => 'in', 'fmt' => 'c', 'st' => 'l1', 'pg' => 'Таргет воронкасы'],
			['k' => $k('ima'), 'n' => 'Көрсетілім · API', 't' => 'auto', 'fmt' => 'c', 'st' => 'l1', 'old' => 1],
			['k' => $k('cl'), 'n' => 'Клик', 't' => 'in', 'fmt' => 'c', 'st' => 'l1', 'pg' => 'Таргет воронкасы'],
			['k' => $k('cla'), 'n' => 'Клик · API', 't' => 'auto', 'fmt' => 'c', 'st' => 'l1', 'old' => 1],
			['k' => $k('imt'), 'n' => 'көрсетілім барлығы', 't' => 'sum', 'of' => [$k('im'), $k('ima')], 'fmt' => 'c', 'st' => 'l1', 'hide' => true],
			['k' => $k('clt'), 'n' => 'клик барлығы', 't' => 'sum', 'of' => [$k('cl'), $k('cla')], 'fmt' => 'c', 'st' => 'l1', 'hide' => true],
			['k' => $k('ctr'), 'n' => 'CTR, %', 't' => 'calc', 'f' => ['pct', $k('clt'), $k('imt')], 'fmt' => 'p', 'st' => 'l2'],
			['k' => $k('cpc'), 'n' => 'Клик бағасы (CPC)', 't' => 'calc', 'f' => ['div', $k('t'), $k('clt')], 'fmt' => 'm', 'st' => 'l2'],
			['k' => $k('ld'), 'n' => 'Лид / хабарлама', 't' => 'in', 'fmt' => 'c', 'st' => 'l1', 'pg' => 'Таргет воронкасы'],
			['k' => $k('cpl'), 'n' => 'Лид бағасы (CPL)', 't' => 'calc', 'f' => ['div', $k('t'), $k('ld')], 'fmt' => 'm', 'st' => 'l2'],
			['k' => $k('cv'), 'n' => 'Лид → заказ, %', 't' => 'calc', 'f' => ['pct', $k('c'), $k('ld')], 'fmt' => 'p', 'st' => 'l2'],
			['k' => '', 't' => 'gap'],
			// тиімділік
			['k' => '', 'n' => 'Тиімділік', 't' => 'sec'],
			['k' => $k('cpc2'), 'n' => 'Клиент бағасы (таргет / заказ)', 't' => 'calc', 'f' => ['div', $k('t'), $k('c')], 'fmt' => 'm', 'st' => 'l1'],
			['k' => $k('cpo'), 'n' => 'Бір заказ бағасы (барлық жарнама)', 't' => 'calc', 'f' => ['div', $k('ad'), $k('c')], 'fmt' => 'm', 'st' => 'l1'],
			['k' => $k('cac'), 'n' => 'Жаңа клиент бағасы (CAC)', 't' => 'calc', 'f' => ['div', $k('ad'), $k('nc')], 'fmt' => 'm', 'st' => 'l1'],
			['k' => $k('drr'), 'n' => 'ДРР (жарнама / айналым), %', 't' => 'calc', 'f' => ['pct', $k('ad'), $k('s')], 'fmt' => 'p', 'st' => 'l1'],
			['k' => $k('rn'), 'n' => 'айналым − жарнама', 't' => 'calc', 'f' => ['sub', $k('s'), $k('ad')], 'fmt' => 'm', 'st' => 'l1', 'hide' => true],
			['k' => $k('romi'), 'n' => 'ROMI (айналым бойынша), %', 't' => 'calc', 'f' => ['pct', $k('rn'), $k('ad')], 'fmt' => 'p', 'st' => 'l1'],
			['k' => '', 't' => 'gap'],
		];
	}

	// API жолдары ('old'): кезеңде ешбір компанияда дерегі жоқ суффикс — алынады («Жалпы» блогында да)
	function rnp_api_trim($rows, $val) {
		$has = [];
		foreach ($val as $x) foreach ($x as $k => $v) if ($v && preg_match('/^c\d+_([a-z]+)$/', $k, $m)) $has[$m[1]] = 1;
		$drop = [];
		foreach ($rows as $r) if (!empty($r['old']) && preg_match('/^[a-z0-9]+_([a-z]+)$/', $r['k'], $m) && !isset($has[$m[1]])) $drop[$r['k']] = 1;
		if (!$drop) return $rows;
		$out = [];
		foreach ($rows as $r) {
			if (isset($drop[$r['k']])) continue;
			if ($r['t'] == 'sum') $r['of'] = array_values(array_filter($r['of'], function ($k) use ($drop) { return !isset($drop[$k]); }));
			$out[] = $r;
		}
		return $out;
	}

	function rnp_rows_all($companies) {
		$rows = [];
		$one = count($companies) == 1;
		if (!$one) {
			// «Жалпы»: базадан/қолмен жолдар — барлық компанияның қосындысы, есептер — сол формуламен
			foreach (rnp_block('all', 'Жалпы', 'hd_d') as $r) {
				if ($r['t'] == 'auto' || $r['t'] == 'in') {
					$x = substr($r['k'], 4); $r['t'] = 'sum'; $r['of'] = [];
					foreach ($companies as $id => $n) $r['of'][] = "c{$id}_$x";
				}
				$rows[] = $r;
			}
		}
		foreach ($companies as $id => $n) foreach (rnp_block("c$id", $n, 'hd_g') as $r) {
			if ($r['t'] == 'title' && $one) $r['hide'] = true; // бір компания болса атауы жоғарыда тұр
			$rows[] = $r;
		}
		return $rows;
	}
