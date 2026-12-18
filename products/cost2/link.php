<?
// Бірдей тағамдар (2026-12-18, пайдаланушы: «Цезарь» мен «Цезарь жареный» — аты бөлек, заты бір).
// product.gram_of = граммовкасы алынатын тағам. Байланған тағамның product_item жолдары көзінің көшірмесі:
// Себес беті ашылғанда sync() айырмашылық болса қайта көшіреді, сондықтан себес, сатылым → шикізат азаюы, Тағамдар тізімі өзгермей істейді.
// SQL: products/cost2/cost2_link.sql
class c2link {
	public static function ready() { return fun::has_col('product', 'gram_of'); }
	// [тағам id => көз id]
	public static function map($cmp) {
		$m = []; if (!self::ready()) return $m;
		$q = db::query("select id, gram_of from product where company_id = '".(int)$cmp."' and gram_of > 0");
		while ($q && $r = mysqli_fetch_row($q)) $m[(int)$r[0]] = (int)$r[1];
		return $m;
	}
	private static function rows($pid) {
		$out = []; $q = db::query("select comp_id, quantity from product_item where product_id = '".(int)$pid."' and comp_id > 0 order by id");
		while ($q && $r = mysqli_fetch_row($q)) $out[] = [(int)$r[0], round((float)$r[1], 4)];
		return $out;
	}
	private static function copy($to, $from) {
		$src = self::rows($from);
		if ($src == self::rows($to)) return false;
		db::query("delete from product_item where product_id = '".(int)$to."' and comp_id > 0");
		foreach ($src as $r) db::query("insert into product_item (product_id, comp_id, quantity) values ('".(int)$to."', '{$r[0]}', '{$r[1]}')");
		return true;
	}
	// байланған тағамдардың граммовкасын көзімен теңестіру (көз жоқ / өшірілген болса — байланыс алынады)
	public static function sync($cmp) {
		$cmp = (int)$cmp; $n = 0;
		foreach (self::map($cmp) as $to => $from) {
			$ok = mysqli_fetch_row(db::query("select id from product where id = '$from' and company_id = '$cmp' and (gram_of is null or gram_of = 0)"));
			if (!$ok) { db::query("update product set gram_of = null where id = '$to' and company_id = '$cmp'"); continue; }
			if (self::copy($to, $from)) $n++;
		}
		return $n;
	}
	public static function link($cmp, $to, $from) {
		$cmp = (int)$cmp; $to = (int)$to; $from = (int)$from;
		if (!self::ready() || !$to || !$from || $to == $from) return false;
		$n = mysqli_fetch_row(db::query("select count(*) from product where company_id = '$cmp' and id in ('$to', '$from')"));
		if (!$n || (int)$n[0] != 2) return false;
		// тізбек болмасын: көз өзі байланған болса, оның көзіне; осы тағамға байланғандар жаңа көзге ауысады
		$f2 = mysqli_fetch_row(db::query("select gram_of from product where id = '$from'")); if ($f2 && (int)$f2[0] > 0) $from = (int)$f2[0];
		if ($from == $to) return false;
		db::query("update product set gram_of = '$from' where company_id = '$cmp' and gram_of = '$to'");
		if (!db::query("update product set gram_of = '$from' where id = '$to' and company_id = '$cmp'")) return false;
		self::copy($to, $from);
		foreach (self::map($cmp) as $t => $f) if ($f == $from) self::copy($t, $from);
		return true;
	}
	public static function unlink($cmp, $to) {
		return self::ready() && db::query("update product set gram_of = null where id = '".(int)$to."' and company_id = '".(int)$cmp."'");
	}
	// БІРІКТІРУ (пайдаланушы: «бірін қалдырып, екіншісін тұрған жерінен ауыстыру»): $dup тағамы тұрған жерде $keep болады —
	// сет құрамы, сыйлық деңгейі, басқа тағамдардың байланысы; $dup архивке түседі (өшірілмейді, архивтен қайтаруға болады);
	// $keep-тің граммовкасы бос болса $dup-тікі көшеді. Өткен тапсырыстар өзгермейді (тарих сол атымен қалады).
	public static function merge($cmp, $keep, $dup) {
		$cmp = (int)$cmp; $keep = (int)$keep; $dup = (int)$dup;
		if (!$keep || !$dup || $keep == $dup) return false;
		$n = mysqli_fetch_row(db::query("select count(*) from product where company_id = '$cmp' and id in ('$keep', '$dup')"));
		if (!$n || (int)$n[0] != 2) return false;
		mysqli_begin_transaction(db::$connect);
		$ok = db::query("update product_set_item set product_id = '$keep' where product_id = '$dup' and set_id <> '$keep'");
		$t = sch::q("show tables like 'company_gift_tier'");
		if ($ok && $t && mysqli_num_rows($t)) $ok = db::query("update company_gift_tier set product_id = '$keep' where company_id = '$cmp' and product_id = '$dup'");
		$t = sch::q("show tables like 'company_stop_list'");
		if ($ok && $t && mysqli_num_rows($t)) $ok = db::query("delete from company_stop_list where company_id = '$cmp' and product_id = '$dup'");
		if ($ok && self::ready()) $ok = db::query("update product set gram_of = '$keep' where company_id = '$cmp' and gram_of = '$dup' and id <> '$keep'")
			&& db::query("update product set gram_of = null where id in ('$keep', '$dup')");
		if ($ok && !self::rows($keep) && self::rows($dup)) self::copy($keep, $dup);
		if ($ok) $ok = db::query("update product set arh = 1 where id = '$dup' and company_id = '$cmp'");
		if ($ok) mysqli_commit(db::$connect); else mysqli_rollback(db::$connect);
		return (bool)$ok;
	}
	// ұсыныстар: бір тағамның аты (көлемсіз кілт сөздері) екіншісінің атында толық бар («Цезарь» ⊂ «Цезарь жареный»),
	// екеуі де сет емес, «қатысы жоқ» емес, архивте емес, әлі байланбаған. Көз = граммовкасы барының аты қысқасы.
	public static function candidates($cmp) {
		$cmp = (int)$cmp;
		require_once __DIR__.'/rawdup.php'; require_once __DIR__.'/kind.php';
		$km = pkind::map($cmp); $ds = [];
		$q = db::query("select p.id, p.name_ru, p.name_kz, p.price, ".(self::ready() ? 'p.gram_of' : '0 gram_of').", (select count(*) from product_item i where i.product_id = p.id and i.comp_id > 0) n
			from product p where p.company_id = '$cmp' and (p.arh is null or p.arh = 0)");
		while ($q && $r = mysqli_fetch_assoc($q)) {
			$k = $km[(int)$r['id']] ?? 0; if ($k == 1 || $k == 4 || $k == 3) continue;
			$nm = trim(strip_tags($r['name_ru'] ?: $r['name_kz'])); $w = array_values(array_unique(array_filter(explode(' ', c2raw::key($nm)), function ($x) { return mb_strlen($x) >= 3; })));
			if (!$w) continue;
			$ds[(int)$r['id']] = ['id' => (int)$r['id'], 'name' => $nm, 'price' => (int)preg_replace('/\D+/', '', (string)$r['price']), 'n' => (int)$r['n'], 'w' => $w, 'of' => (int)$r['gram_of']];
		}
		$out = []; $used = [];
		foreach ($ds as $a) foreach ($ds as $b) {
			if ($a['id'] == $b['id'] || $b['of'] || $a['of'] || count($a['w']) >= count($b['w']) || array_diff($a['w'], $b['w'])) continue;
			if (!$a['n'] && !$b['n']) continue;
			if (isset($used[$b['id']])) continue;
			$src = $a['n'] ? $a : $b; $dst = $src['id'] == $a['id'] ? $b : $a;
			$used[$b['id']] = 1;
			$out[] = ['from' => $src['id'], 'fname' => $src['name'], 'fn' => $src['n'], 'to' => $dst['id'], 'tname' => $dst['name'], 'tn' => $dst['n']];
		}
		usort($out, function ($x, $y) { return strcasecmp($x['fname'], $y['fname']); });
		return $out;
	}
}
