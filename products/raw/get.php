<? include "../../config/core.php";
	include "../cost/lib.php";
	// Тағамдар ▸ Шикізат беті (products/raw/index.php) сервері. Жауап: yes немесе қате коды (exists, used, hist, name, error)
	// std_* — стандарт (company_raw_type, products/cost2/rawtype.php), br_* — бренд (product_raw)
	if (!$user_id || !$company) exit('error');
	require_once __DIR__.'/../cost2/rawtype.php';
	if (!c2type::v2()) exit('error');
	$cmp = (int)$company;
	$a = (string)@$_GET['a'];
	$P = function ($k) { return trim(strip_tags((string)@$_POST[$k])); };
	$num = function ($v) { return round((float)str_replace([',', ' '], ['.', ''], (string)$v), 4); };
	$esc = function ($v) { return mysqli_real_escape_string(db::$connect, (string)$v); };
	$one = function ($sql) { $q = db::query($sql); return $q ? mysqli_fetch_assoc($q) : null; };
	$tb = function ($t) { $q = sch::q("show tables like '$t'"); return $q && mysqli_num_rows($q) > 0; };
	$done = function ($ok) use ($cmp) { c2type::$cache = []; if ($ok && cost::ready()) cost::recalc($cmp); exit($ok ? 'yes' : 'error'); };
	$std_of = function ($id) use ($one, $cmp) { return $one("select * from company_raw_type where id = '".(int)$id."' and company_id = '$cmp' and (arh is null or arh = 0)"); };
	$raw_of = function ($id) use ($one, $cmp) { return $one("select * from product_raw where id = '".(int)$id."' and company_id = '$cmp'"); };
	$bunit = function ($u) { $u = fun::unit_norm($u); return in_array($u, fun::$units, true) ? $u : 'шт'; };
	$name_busy = function ($n, $not = 0) use ($one, $cmp, $esc) { $e = $esc($n); return (bool)$one("select id from product_raw where company_id = '$cmp' and (name_ru = '$e' or name_kz = '$e')".($not ? " and id <> '".(int)$not."'" : '')." limit 1"); };
	// стандарттың соңғы бренді кетсе — стандарт архивке
	$std_gc = function ($tid) use ($one, $cmp) { $tid = (int)$tid; if ($tid && !$one("select id from product_raw where company_id = '$cmp' and type_id = '$tid' limit 1")) db::query("update company_raw_type set arh = 1 where id = '$tid' and company_id = '$cmp'"); };

	// ── Стандарт: терезеден сақтау (атауы, өлшемі, баға режимі, қолмен баға, брендтердің k)
	if ($a == 'std_save') {
		$ks = json_decode((string)@$_POST['ks'], true);
		$done(c2type::save($cmp, (int)@$_POST['id'], ['name' => $P('name'), 'unit' => $P('unit'), 'mode' => $P('mode'), 'hand' => $P('hand'), 'ks' => is_array($ks) ? $ks : []]));
	}
	if ($a == 'std_split') $done(c2type::split($cmp, (int)@$_POST['raw']));
	if ($a == 'std_merge') $done(c2type::merge($cmp, (int)@$_POST['id'], (int)@$_POST['from']));
	if ($a == 'std_del') { $r = c2type::del($cmp, (int)@$_POST['id']); if ($r === 'used') exit('used'); $done($r); }

	// ── Жаңа шикізат: бар стандартқа бренд (std > 0) не жаңа стандарт + оның бренді
	if ($a == 'br_add') {
		$n = mb_substr($P('name'), 0, 255); if ($n === '') exit('name');
		if ($name_busy($n)) exit('exists');
		$sid = (int)@$_POST['std']; $price = max(0, $num($P('price'))); $k = $num($P('k'));
		if ($sid) {
			$t = $std_of($sid); if (!$t) exit('error');
			$u = $bunit($P('unit'));
		} else {
			$u = in_array($P('unit'), c2type::$units, true) ? $P('unit') : 'кг';
			if (!db::query("insert into company_raw_type (company_id, name, unit, area, price_mode) values ('$cmp', '".$esc(mb_substr($n, 0, 120))."', '$u', '', 'auto')")) exit('error');
			$sid = (int)mysqli_insert_id(db::$connect); $k = 1;
		}
		$ok = db::query("insert into product_raw (company_id, name_kz, name_ru, unit, price, type_id, type_k) values ('$cmp', '".$esc($n)."', '".$esc($n)."', '".$esc($u)."', '".round($price)."', '$sid', ".($k > 0 ? "'$k'" : 'NULL').")");
		$done($ok);
	}

	// ── Бренд: атауы, өлшемі, бағасы, k, басқа стандартқа жылжыту
	if ($a == 'br_save') {
		$r = $raw_of(@$_POST['id']); if (!$r) exit('error');
		$n = mb_substr($P('name'), 0, 255); if ($n === '') exit('name');
		if ($name_busy($n, $r['id'])) exit('exists');
		$old = (int)$r['type_id']; $sid = (int)@$_POST['std'];
		if ($sid && $sid != $old && !$std_of($sid)) exit('error');
		if (!$sid) $sid = $old;
		$k = $num($P('k')); $e = $esc($n);
		$ok = db::query("update product_raw set name_kz = if(name_kz is null or name_kz = '' or name_kz = name_ru, '$e', name_kz), name_ru = '$e', unit = '".$esc($bunit($P('unit')))."',
			price = '".round(max(0, $num($P('price'))))."', type_id = ".($sid ? "'$sid'" : 'NULL').", type_k = ".($k > 0 ? "'$k'" : 'NULL')." where id = '{$r['id']}' and company_id = '$cmp'");
		if ($ok && $old && $old != $sid) $std_gc($old);
		$done($ok);
	}

	// ── Бренд жою: рецептте тұрса — used, накладной / қалдық тарихы болса — hist (жылжытуға болады)
	if ($a == 'br_del') {
		$r = $raw_of(@$_POST['id']); if (!$r) exit('error'); $id = (int)$r['id'];
		$u = $one("select (select count(*) from product_comp where raw_id = '$id') + ".($tb('product_comp_part') ? "(select count(*) from product_comp_part where raw_id = '$id')" : '0')." n");
		if ($u && (int)$u['n'] > 0) exit('used');
		foreach (['waybill_item', 'product_raw_stock', 'product_raw_move', 'revision_item', 'supplier_item'] as $t) if ($tb($t) && $one("select raw_id from $t where raw_id = '$id' limit 1")) exit('hist');
		$ok = db::query("delete from product_raw where id = '$id' and company_id = '$cmp'");
		if ($ok) $std_gc($r['type_id']);
		$done($ok);
	}

	exit('error');
