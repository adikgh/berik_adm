<?
// Шикізат ТҮРІ: бір зат әртүрлі бренд / накладной нұсқаларымен («Ун» ▸ Цесна 2 кг, Алтын дән 25 кг …), қолдану аймағымен (Тесто, Соус, Сусын …).
// Нұсқалар бөлек product_raw болып қалады (накладной, қалдық өзгермейді), product_raw.type_id түрге байлайды.
// Рецепттегі кез келген нұсқа ТҮР (стандарт) бағасымен есептеледі (cost::comps → c2type::raw_prices): price_mode = auto — соңғы 2 апта накладнойының орташасы,
// hand — қолмен (ескі last / avg мәндері auto болып саналады). Жаңа шикізат (ЖИ, шаблон, накладной) алдымен түрді атауы бойынша табады (c2type::find).
class c2type {
	public static function ready() {
		static $ok = null;
		if ($ok !== null) return $ok;
		$t = sch::q("show tables like 'company_raw_type'");
		$c = sch::q("show columns from product_raw like 'type_id'");
		return $ok = $t && mysqli_num_rows($t) && $c && mysqli_num_rows($c);
	}
	// СТАНДАРТ (2026-12-18, пайдаланушы): Себесте тек стандарт атау («Ун») көрінеді, брендтер ішінде. Өлшемі тек кг / л / шт (қап, шелек емес).
	// Бағасы: auto — барлық брендтің соңғы 2 аптадағы накладнойы жинақталып, стандарт өлшемге шаққандағы орташа (сома / стандарт мөлшер);
	// hand — қолмен (price_hand). Брендтің өлшемі басқа болса (1 қап = 25 кг) product_raw.type_k. SQL: products/cost2/cost2_rawstd.sql
	public static $units = ['кг', 'л', 'шт'];
	public static function v2() {
		static $ok = null;
		if ($ok !== null) return $ok;
		return $ok = self::ready() && fun::has_col('company_raw_type', 'price_hand') && fun::has_col('product_raw', 'type_k');
	}
	public static function std_unit($u) {
		$n = fun::unit_norm($u);
		if ($n == 'г' || $n == 'кг') return 'кг';
		if ($n == 'мл' || $n == 'л') return 'л';
		return $n == 'шт' ? 'шт' : '';
	}
	// брендтің 1 өлшемі = неше стандарт өлшем: қолмен жазылғаны, болмаса өлшемнен (г → 0.001 кг); білінбесе null
	// өлшемі шелек / қап болса, атауынан: «Майонез 10 кг», «Соус 5л», «Сметана 1/25» (1 шелек = 25 кг) — сол сан стандарт өлшемде
	public static function k($vu, $tu, $tk = null, $name = '') {
		if ((float)$tk > 0) return (float)$tk;
		$v = fun::unit_norm($vu); $t = fun::unit_norm($tu);
		if ($v === '' || $v === $t) return 1.0;
		if (($v == 'г' && $t == 'кг') || ($v == 'мл' && $t == 'л')) return 0.001;
		if ($t != 'шт' && $name !== '') {
			$n = mb_strtolower((string)$name, 'UTF-8'); $num = function ($x) { return (float)str_replace(',', '.', $x); };
			$big = $t == 'кг' ? 'кг|kg|килограмм\p{L}*' : 'л|l|литр\p{L}*'; $small = $t == 'кг' ? 'г|гр|g|грамм\p{L}*' : 'мл|ml';
			if (preg_match('/(?<![\d.,])(\d+(?:[.,]\d+)?)\s*(?:'.$big.')(?!\p{L})/u', $n, $m) && $num($m[1]) > 0) return $num($m[1]);
			if (preg_match('/(?<![\d.,])(\d+(?:[.,]\d+)?)\s*(?:'.$small.')(?!\p{L})/u', $n, $m) && $num($m[1]) > 0) return $num($m[1]) / 1000;
			if (preg_match('/(?<![\d.,])1\s*\/\s*(\d+(?:[.,]\d+)?)(?![\d])/u', $n, $m) && $num($m[1]) > 0) return $num($m[1]);
		}
		// бума / пачка → дана: «Нори 100 листов», «Перчатки 100 шт», «Нори 1/100»
		if ($t == 'шт' && $name !== '') {
			$n = mb_strtolower((string)$name, 'UTF-8');
			if (preg_match('/(?<![\d.,])(\d+)\s*(?:шт|штук\p{L}*|лист\p{L}*|pcs|дана)(?!\p{L})/u', $n, $m) && (int)$m[1] > 0) return (float)$m[1];
			if (preg_match('/(?<![\d.,])1\s*\/\s*(\d+)(?![\d])/u', $n, $m) && (int)$m[1] > 0) return (float)$m[1];
		}
		return null;
	}
	// өлшемнен өлшемге: бірдей → 1, г → кг 0.001, мл → л 0.001; басқасы null
	public static function conv($from, $to) {
		$a = fun::unit_norm($from); $b = fun::unit_norm($to);
		if ($a === '' || $b === '') return null;
		if ($a === $b) return 1.0;
		if (($a == 'г' && $b == 'кг') || ($a == 'мл' && $b == 'л')) return 0.001;
		return null;
	}
	// [type_id => ['id', 'name', 'unit', 'area', 'mode', 'hand', 'auto', 'price', 'n', 'from', 'to', 'nw', 'vars' => [...]]]
	public static $cache = [];
	public static function all($cmp) {
		$cmp = (int)$cmp; $out = [];
		if (!self::ready()) return $out;
		if (isset(self::$cache[$cmp])) return self::$cache[$cmp];
		$v2 = self::v2();
		$q = db::query("select * from company_raw_type where company_id = '$cmp' and (arh is null or arh = 0) order by name");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$mode = $r['price_mode'] == 'hand' && $v2 ? 'hand' : 'auto';
			$out[(int)$r['id']] = ['id' => (int)$r['id'], 'name' => $r['name'], 'unit' => self::std_unit($r['unit']) ?: 'кг', 'area' => (string)$r['area'], 'mode' => $mode,
				'hand' => $v2 ? (float)$r['price_hand'] : 0, 'auto' => 0, 'price' => 0, 'n' => 0, 'from' => null, 'to' => null, 'nw' => 0, 'vars' => []];
		}
		if (!$out) return $out;
		$ids = implode(',', array_keys($out));
		$q = db::query("select r.id, r.type_id, r.name_ru, r.name_kz, r.unit, r.price".($v2 ? ', r.type_k' : '')." from product_raw r where r.company_id = '$cmp' and r.type_id in ($ids) order by r.name_ru, r.id");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$t = (int)$r['type_id']; $k = self::k($r['unit'], $out[$t]['unit'], $v2 ? $r['type_k'] : null, $r['name_ru'] ?: $r['name_kz']);
			$out[$t]['vars'][(int)$r['id']] = ['id' => (int)$r['id'], 'name' => trim($r['name_ru'] ?: $r['name_kz']), 'unit' => (string)$r['unit'], 'k' => $k, 'kset' => $v2 && (float)$r['type_k'] > 0,
				'price' => (float)$r['price'], 'pstd' => $k ? (float)$r['price'] / $k : 0, 'last_d' => null, 'wid' => 0, 'fx' => 0, 'sup' => '', 'q14' => 0, 's14' => 0];
			$out[$t]['n']++;
		}
		// накладной жолдары: стандарт мөлшер = саны × factor × k, сомасы = саны × бағасы
		$hasf = fun::has_col('waybill_item', 'factor'); $lines = [];
		$t = sch::q("show tables like 'waybill_item'");
		if ($t && mysqli_num_rows($t)) {
			$q = db::query("select i.raw_id, i.quantity, i.price, i.unit iu, w.id wid".($hasf ? ', i.factor' : '').", w.doc_date, s.name sname, r.type_id from waybill_item i join waybill w on w.id = i.waybill_id
				join product_raw r on r.id = i.raw_id left join supplier s on s.id = w.supplier_id where w.company_id = '$cmp' and r.type_id in ($ids) and i.quantity > 0 and i.price > 0".self::wb_where('w')." order by w.doc_date, w.id, i.id");
			while ($q && $i = mysqli_fetch_assoc($q)) {
				$t = (int)$i['type_id']; if (!isset($out[$t]['vars'][(int)$i['raw_id']])) continue;
				$v = &$out[$t]['vars'][(int)$i['raw_id']];
				$v['last_d'] = $i['doc_date']; $v['sup'] = (string)$i['sname']; $v['wid'] = (int)$i['wid']; $v['wu'] = (string)$i['iu'];
				$f = $hasf && (float)$i['factor'] > 0 ? (float)$i['factor'] : 1;
				$tu = $out[$t]['unit'];
				// накладной жолының өлшемі стандартпен сай болса (кг, г, л, мл) — тікелей; factor бар болса (қап 1/25 → 25), саны × factor
				// базалық өлшемде (кг), бренд k-сы қайта көбейтілмейді; қалған жағдайда бренд k
				if ($f != 1) { $c = self::conv($v['unit'], $tu); $sq = (float)$i['quantity'] * $f * ($c ?: 1); if (!$c && !$v['kset']) $v['fx'] = 1; }
				// шт → шт: накладнойдағы 1 шт — бума / пачка болуы мүмкін (1 пачка = 500 соусник), онда k
				elseif (fun::unit_norm($tu) == 'шт' && in_array(fun::unit_norm($i['iu']), ['шт', ''], true) && (float)$v['k'] > 1) $sq = (float)$i['quantity'] * (float)$v['k'];
				elseif ($c = self::conv($i['iu'], $tu)) $sq = (float)$i['quantity'] * $c;
				else $sq = (float)$i['quantity'] * ($v['k'] ?: 1);
				$v['pstd'] = $sq > 0 ? (float)$i['quantity'] * (float)$i['price'] / $sq : $v['pstd'];
				$lines[$t][] = ['raw' => (int)$i['raw_id'], 'd' => $i['doc_date'], 'sq' => $sq, 'sum' => (float)$i['quantity'] * (float)$i['price']];
				unset($v);
			}
		}
		// factor-мен келген бренд (қап → кг): бағасы базалық өлшемде, k = 1
		foreach ($out as &$t) foreach ($t['vars'] as &$v) if (!empty($v['fx'])) { $v['k'] = 1.0; if (!$v['last_d']) $v['pstd'] = $v['price']; }
		unset($t, $v);
		foreach ($out as $id => &$t) {
			if (!empty($lines[$id])) {
				// соңғы 2 апта: ең соңғы накладной күнінен 14 күн артқа (бүгін сатып алса — осы 2 апта)
				$last = end($lines[$id])['d']; $from = date('Y-m-d', strtotime($last.' -14 days'));
				$sq = 0; $sum = 0; $nw = 0;
				foreach ($lines[$id] as $l) if ($l['d'] >= $from) { $sq += $l['sq']; $sum += $l['sum']; $nw++; $t['vars'][$l['raw']]['q14'] += $l['sq']; $t['vars'][$l['raw']]['s14'] += $l['sum']; }
				if ($sq > 0) { $t['auto'] = round($sum / $sq, 2); $t['from'] = $from; $t['to'] = $last; $t['nw'] = $nw; }
			}
			if (!$t['auto']) { // накладной жоқ: брендтердің бағасы бар орташасы (стандарт өлшемге шаққанда)
				$ps = array_filter(array_column($t['vars'], 'pstd'), function ($p) { return $p > 0; });
				if ($ps) $t['auto'] = round(array_sum($ps) / count($ps), 2);
			}
			$t['price'] = $t['mode'] == 'hand' && $t['hand'] > 0 ? $t['hand'] : $t['auto'];
		}
		unset($t);
		return self::$cache[$cmp] = $out;
	}
	// cost::comps үшін: [raw_id => брендтің өз өлшеміне шаққандағы стандарт бағасы] (стандарт бағасы × k)
	// бағаға кіретін накладной: қабылданған (status 1) және, баған бар болса, «Себеске қосылды» (waybill.cost_on = 1)
	public static function wb_where($a = 'w') { return " and $a.status = 1".(fun::has_col('waybill', 'cost_on') ? " and $a.cost_on = 1" : ""); }
	public static function raw_prices($cmp) {
		$out = [];
		foreach (self::all($cmp) as $t) if ($t['price'] > 0) foreach ($t['vars'] as $v) $out[$v['id']] = $t['price'] * self::rk($v, $t['unit']);
		return $out;
	}
	// рецептте бренд өз өлшемінде жазылады (л, кг, г...): өлшемі стандартқа аударылса — сол коэффициент (1 л = 1 л), k емес;
	// k тек накладнойдағы орам үшін (1 шелек = 10 л). Аударылмайтын өлшемде (шт, қап) — k
	public static function rk($v, $tu) { $c = self::conv($v['unit'], $tu); return $c ?: ($v['k'] ?: 1); }
	// рецептке қойылатын стандарт шикізат: өлшемі стандартпен бірдей бренд (сатып алынғаны алдымен), болмаса стандарт атымен жаңа жол
	public static function std_raw($cmp, $tid) {
		$cmp = (int)$cmp; $tid = (int)$tid;
		$ts = self::all($cmp); $t = $ts[$tid] ?? null; if (!$t) return 0;
		$best = 0; $bs = -1;
		foreach ($t['vars'] as $v) if (self::rk($v, $t['unit']) == 1) { $s = ($v['last_d'] ? 2 : 0) + ($v['price'] > 0 ? 1 : 0); if ($s > $bs) { $bs = $s; $best = $v['id']; } }
		if ($best) return $best;
		$e = function ($s) { return mysqli_real_escape_string(db::$connect, (string)$s); };
		$ok = db::query("insert into product_raw (company_id, name_kz, name_ru, unit, price, type_id".(self::v2() ? ', type_k' : '').") values ('$cmp', '".$e($t['name'])."', '".$e($t['name'])."', '".$e($t['unit'])."', '".round($t['price'])."', '$tid'".(self::v2() ? ", 1" : '').")");
		$nid = $ok ? (int)mysqli_insert_id(db::$connect) : 0; self::$cache = [];
		return $nid;
	}
	// стандарты жоқ шикізатқа стандарт: аты (көлемсіз кілті) бірдей бар стандарт болса — соған, болмаса жаңа стандарт (аты көлемсіз, өлшемі кг / л / шт)
	public static function auto($cmp) { self::$cache = [];
		$cmp = (int)$cmp; if (!self::v2()) return 0;
		require_once __DIR__.'/rawdup.php';
		$q = db::query("select id, name_ru, name_kz, unit from product_raw where company_id = '$cmp' and (type_id is null or type_id = 0) order by id");
		$by = [];
		while ($q && $r = mysqli_fetch_assoc($q)) { $nm = trim($r['name_ru'] ?: $r['name_kz']); $k = c2raw::key($nm); if ($k === '') $k = mb_strtolower($nm); if ($k === '') continue; $by[$k][] = ['id' => (int)$r['id'], 'name' => $nm, 'unit' => (string)$r['unit']]; }
		if (!$by) return 0;
		$tk = [];
		$q = db::query("select id, name from company_raw_type where company_id = '$cmp' and (arh is null or arh = 0) order by id");
		while ($q && $r = mysqli_fetch_assoc($q)) { $k = c2raw::key($r['name']); if ($k !== '' && !isset($tk[$k])) $tk[$k] = (int)$r['id']; }
		$e = function ($s) { return mysqli_real_escape_string(db::$connect, (string)$s); };
		$n = 0;
		foreach ($by as $k => $it) {
			$tid = $tk[$k] ?? 0;
			if (!$tid) {
				$nm = c2raw::strip($it[0]['name']) ?: $it[0]['name']; $nm = mb_strtoupper(mb_substr($nm, 0, 1)).mb_substr($nm, 1);
				$us = array_count_values(array_filter(array_map(function ($i) { return self::std_unit($i['unit']); }, $it))); arsort($us);
				if (!db::query("insert into company_raw_type (company_id, name, unit, area, price_mode) values ('$cmp', '".$e(mb_substr($nm, 0, 120))."', '".$e(key($us) ?: 'кг')."', '', 'auto')")) continue;
				$tid = (int)mysqli_insert_id(db::$connect);
			}
			db::query("update product_raw set type_id = '$tid' where company_id = '$cmp' and id in (".implode(',', array_column($it, 'id')).")");
			$n += count($it);
		}
		return $n;
	}
	// стандарт терезесінен сақтау: атауы, өлшемі, баға режимі (auto | hand), қолмен баға, брендтердің k мәні
	public static function save($cmp, $id, $d) { self::$cache = [];
		$cmp = (int)$cmp; $id = (int)$id; if (!self::v2()) return false;
		$e = function ($s) { return mysqli_real_escape_string(db::$connect, trim(strip_tags((string)$s))); };
		$num = function ($v) { return round((float)str_replace([',', ' '], ['.', ''], (string)$v), 4); };
		if (!mysqli_fetch_row(db::query("select id from company_raw_type where id = '$id' and company_id = '$cmp'"))) return false;
		$set = [];
		if (isset($d['name']) && trim((string)$d['name']) !== '') $set[] = "name = '".$e(mb_substr($d['name'], 0, 120))."'";
		if (isset($d['unit']) && in_array($d['unit'], self::$units, true)) $set[] = "unit = '".$e($d['unit'])."'";
		if (isset($d['mode'])) $set[] = "price_mode = '".($d['mode'] == 'hand' ? 'hand' : 'auto')."'";
		if (isset($d['hand'])) { $h = $num($d['hand']); $set[] = 'price_hand = '.($h > 0 ? "'$h'" : 'NULL'); }
		if ($set && !db::query("update company_raw_type set ".implode(', ', $set)." where id = '$id' and company_id = '$cmp'")) return false;
		foreach ((array)($d['ks'] ?? []) as $rid => $k) { $k = $num($k); db::query("update product_raw set type_k = ".($k > 0 ? "'$k'" : 'NULL')." where id = '".(int)$rid."' and company_id = '$cmp' and type_id = '$id'"); }
		return true;
	}
	// брендті стандарттан бөлу: өз атымен жаңа стандарт болады
	public static function split($cmp, $raw) { self::$cache = [];
		$cmp = (int)$cmp; $raw = (int)$raw; if (!self::v2()) return false;
		$r = db::query("select name_ru, name_kz, unit from product_raw where id = '$raw' and company_id = '$cmp' and type_id > 0"); $r = $r ? mysqli_fetch_assoc($r) : null;
		if (!$r) return false;
		$e = function ($s) { return mysqli_real_escape_string(db::$connect, (string)$s); };
		if (!db::query("insert into company_raw_type (company_id, name, unit, area, price_mode) values ('$cmp', '".$e(mb_substr(trim($r['name_ru'] ?: $r['name_kz']), 0, 120))."', '".$e(self::std_unit($r['unit']) ?: 'кг')."', '', 'auto')")) return false;
		$t = (int)mysqli_insert_id(db::$connect);
		return db::query("update product_raw set type_id = '$t', type_k = NULL where id = '$raw' and company_id = '$cmp'");
	}
	// керек емес стандартты жою: рецептте (тағам / дайындама құрамында) қолданылса — жоқ.
	// Накладной / қалдық тарихы жоқ брендтер өшіріледі; тарихы барлары қалады, бірақ архивтегі стандартқа тіркеулі болғандықтан Себесте шықпайды (auto қайта жинамайды)
	public static function del($cmp, $id) { self::$cache = [];
		$cmp = (int)$cmp; $id = (int)$id; if (!self::v2()) return false;
		$t = db::query("select id from company_raw_type where id = '$id' and company_id = '$cmp' and (arh is null or arh = 0)"); if (!$t || !mysqli_num_rows($t)) return false;
		$ids = []; $q = db::query("select id from product_raw where company_id = '$cmp' and type_id = '$id'"); while ($q && $r = mysqli_fetch_row($q)) $ids[] = (int)$r[0];
		if ($ids) {
			$in = implode(',', $ids);
			$u = mysqli_fetch_row(db::query("select (select count(*) from product_comp where raw_id in ($in)) + (select count(*) from product_comp_part where raw_id in ($in))"));
			if ($u && (int)$u[0] > 0) return 'used';
			$has = function ($tb) { $q = sch::q("show tables like '$tb'"); return $q && mysqli_num_rows($q) > 0; };
			$keep = [];
			foreach (['waybill_item', 'product_raw_stock', 'product_raw_move', 'revision_item', 'supplier_item'] as $tb) if ($has($tb)) { $q = db::query("select distinct raw_id from $tb where raw_id in ($in)"); while ($q && $r = mysqli_fetch_row($q)) $keep[(int)$r[0]] = 1; }
			$del = array_diff($ids, array_keys($keep));
			if ($del && !db::query("delete from product_raw where company_id = '$cmp' and id in (".implode(',', $del).")")) return false;
		}
		return db::query("update company_raw_type set arh = 1 where id = '$id' and company_id = '$cmp'");
	}
	// бір брендті басқа стандартқа көшіру (k атауынан қайта анықталады); ескі стандартта бренд қалмаса — архивке
	public static function move($cmp, $raw, $to) { self::$cache = [];
		$cmp = (int)$cmp; $raw = (int)$raw; $to = (int)$to; if (!self::v2() || !$raw || !$to) return false;
		$t = db::query("select id from company_raw_type where id = '$to' and company_id = '$cmp' and (arh is null or arh = 0)"); if (!$t || !mysqli_num_rows($t)) return false;
		$r = db::query("select type_id from product_raw where id = '$raw' and company_id = '$cmp'"); $r = $r ? mysqli_fetch_row($r) : null; if (!$r) return false;
		$from = (int)$r[0]; if ($from == $to) return true;
		if (!db::query("update product_raw set type_id = '$to', type_k = NULL where id = '$raw' and company_id = '$cmp'")) return false;
		if ($from) { $n = mysqli_fetch_row(db::query("select count(*) from product_raw where company_id = '$cmp' and type_id = '$from'")); if ($n && !(int)$n[0]) db::query("update company_raw_type set arh = 1 where id = '$from' and company_id = '$cmp'"); }
		return true;
	}
	// басқа стандартты (оның барлық брендін) осы стандартқа қосу
	public static function merge($cmp, $id, $from) { self::$cache = [];
		$cmp = (int)$cmp; $id = (int)$id; $from = (int)$from; if (!self::v2() || $id == $from) return false;
		$n = mysqli_fetch_row(db::query("select count(*) from company_raw_type where company_id = '$cmp' and id in ('$id', '$from') and (arh is null or arh = 0)"));
		if (!$n || (int)$n[0] != 2) return false;
		return db::query("update product_raw set type_id = '$id', type_k = NULL where type_id = '$from' and company_id = '$cmp'") && db::query("update company_raw_type set arh = 1 where id = '$from' and company_id = '$cmp'");
	}
	// атауы бойынша түр: түр кілті (c2raw::key) шикізат кілтінің сөздерінде толық болса; біреу ғана болса
	public static function find($cmp, $name) {
		if (!self::ready()) return 0;
		require_once __DIR__.'/rawdup.php';
		$w = explode(' ', c2raw::key($name)); $hit = [];
		$q = db::query("select id, name from company_raw_type where company_id = '".(int)$cmp."' and (arh is null or arh = 0)");
		while ($q && $r = mysqli_fetch_assoc($q)) { $tw = array_filter(explode(' ', c2raw::key($r['name']))); if ($tw && !array_diff($tw, $w)) $hit[(int)$r['id']] = 1; }
		// түр басқаша аталса («Ун»): нұсқаларының бірінші сөзі бойынша («Мука Цесна» → «Мука …» нұсқалары бар түр)
		if (!$hit) {
			$f = self::first($name);
			$q = db::query("select r.type_id, r.name_ru, r.name_kz from product_raw r join company_raw_type t on t.id = r.type_id and (t.arh is null or t.arh = 0) where r.company_id = '".(int)$cmp."'");
			while ($q && $r = mysqli_fetch_assoc($q)) if ($f !== '' && self::first($r['name_ru'] ?: $r['name_kz']) === $f) $hit[(int)$r['type_id']] = 1;
		}
		return count($hit) == 1 ? (int)key($hit) : 0;
	}
	public static function first($name) {
		require_once __DIR__.'/rawdup.php';
		$f = mb_strtolower(preg_split('/[\s,]+/u', c2raw::strip($name))[0] ?? '', 'UTF-8');
		return mb_strlen($f) >= 3 ? str_replace('ё', 'е', $f) : '';
	}
	// түрдің бір нұсқасы (рецептке қойылатын): сатып алынғаны > бағасы бары > ескісі
	public static function variant($type_id) {
		$r = mysqli_fetch_row(db::query("select r.id from product_raw r where r.type_id = '".(int)$type_id."' order by exists (select 1 from waybill_item i where i.raw_id = r.id) desc, (r.price > 0) desc, r.id limit 1"));
		return $r ? (int)$r[0] : 0;
	}
	// жаңа шикізатты түрге байлау (атауы сәйкес болса)
	public static function attach($cmp, $raw_id, $name) { self::$cache = [];
		if (!self::ready() || !$raw_id) return 0;
		$t = self::find($cmp, $name);
		if ($t) db::query("update product_raw set type_id = '$t' where id = '".(int)$raw_id."' and company_id = '".(int)$cmp."' and (type_id is null or type_id = 0)");
		return $t;
	}

	// «Бір түрге жинау» ұсыныстары: түрі жоқ шикізат атауының бірінші сөзі (көлемсіз, синониммен) бойынша; кілті бірдейлері бұл жерде емес (олар — біріктіру)
	public static function candidates($cmp) {
		$cmp = (int)$cmp; $by = [];
		if (!self::ready()) return [];
		require_once __DIR__.'/rawdup.php';
		$q = db::query("select r.id, r.name_ru, r.name_kz, r.unit, r.price from product_raw r where r.company_id = '$cmp' and (r.type_id is null or r.type_id = 0) order by r.id");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$nm = trim($r['name_ru'] ?: $r['name_kz']); $f = self::first($nm);
			if ($f === '') continue;
			$by[$f][] = ['id' => (int)$r['id'], 'name' => $nm, 'unit' => (string)$r['unit'], 'price' => (float)$r['price'], 'key' => c2raw::key($nm)];
		}
		$out = [];
		foreach ($by as $f => $it) {
			if (count(array_unique(array_column($it, 'key'))) < 2) continue; // бәрі бірдей кілт — бұл біріктіру
			$out[] = ['first' => $f, 'name' => mb_strtoupper(mb_substr($f, 0, 1)).mb_substr($f, 1), 'items' => $it];
		}
		usort($out, function ($a, $b) { return count($b['items']) - count($a['items']); });
		return $out;
	}
	// түрге жинау: аты бар түр болса соған, болмаса жаңа түр; нұсқалар өзгермейді
	public static function group($cmp, $first, $ids = null, $area = '') { self::$cache = [];
		$cmp = (int)$cmp; $g = null;
		foreach (self::candidates($cmp) as $x) if ($x['first'] === $first) { $g = $x; break; }
		if (!$g) return 0;
		$items = $ids ? array_values(array_filter($g['items'], function ($i) use ($ids) { return in_array($i['id'], $ids); })) : $g['items'];
		if (count($items) < 2) return 0;
		$e = function ($s) { return mysqli_real_escape_string(db::$connect, (string)$s); };
		$t = mysqli_fetch_row(db::query("select id from company_raw_type where company_id = '$cmp' and lower(name) = lower('".$e($g['name'])."') limit 1"));
		$tid = $t ? (int)$t[0] : 0;
		if (!$tid) {
			$u = array_count_values(array_filter(array_column($items, 'unit'))); arsort($u);
			if (!db::query("insert into company_raw_type (company_id, name, unit, area, price_mode) values ('$cmp', '".$e($g['name'])."', '".$e(self::std_unit(key($u)) ?: 'кг')."', '".$e($area)."', 'auto')")) return 0;
			$tid = (int)mysqli_insert_id(db::$connect);
		}
		$ids = implode(',', array_map(function ($i) { return (int)$i['id']; }, $items));
		db::query("update product_raw set type_id = '$tid' where company_id = '$cmp' and id in ($ids)");
		return count($items);
	}
	public static function set($cmp, $id, $f, $v) { self::$cache = [];
		$cmp = (int)$cmp; $id = (int)$id; $e = mysqli_real_escape_string(db::$connect, trim(strip_tags((string)$v)));
		if ($f == 'name' && $e !== '') return db::query("update company_raw_type set name = '$e' where id = '$id' and company_id = '$cmp'");
		if ($f == 'area') return db::query("update company_raw_type set area = '".mb_substr($e, 0, 40)."' where id = '$id' and company_id = '$cmp'");
		if ($f == 'mode') return db::query("update company_raw_type set price_mode = '".($e == 'hand' ? 'hand' : 'auto')."' where id = '$id' and company_id = '$cmp'");
		if ($f == 'ungroup') return db::query("update product_raw set type_id = null where type_id = '$id' and company_id = '$cmp'") && db::query("update company_raw_type set arh = 1 where id = '$id' and company_id = '$cmp'");
		return false;
	}
}
