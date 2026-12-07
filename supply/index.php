<? include "../config/core.php";

	// Поставщик (лауазым 10, 2026-12-08): тек өзінің накладнойлары — жеткізуші карточкасындағы телефон кірген адамның телефонымен бірдей.
	// Тек оқу: сома, төленгені, қарыз, тауарлар. Басқа беттерге кірмейді (config/alias.php).
	if (!$user_id) { header('location: /'); exit(); }
	if ((int)@$user_right['positions_id'] != 10 && (int)@$user_right['positions_id'] > 3) { header('location: /'); exit(); }
	mysqli_report(MYSQLI_REPORT_OFF);
	$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
	$m = function ($v) { return number_format((float)$v, 0, '', ' ').' тг'; };
	$cmp = (int)$company;
	$ph = substr(preg_replace('/\D/', '', (string)@$user['phone']), -10);

	// Осы компаниядағы «мен» деген жеткізушілер (телефонның соңғы 10 саны бойынша)
	$sids = []; $snames = [];
	if (strlen($ph) == 10) {
		$sq = db::query("select id, name, phone from supplier where company_id = '$cmp' and phone is not null and phone <> ''");
		while ($sq && $s = mysqli_fetch_assoc($sq)) if (substr(preg_replace('/\D/', '', (string)$s['phone']), -10) === $ph) { $sids[] = (int)$s['id']; $snames[] = $s['name']; }
	}
	$cmp_name = (string)@mysqli_fetch_row(db::query("select name from company where id = '$cmp'"))[0];

	$list = []; $sum = ['total' => 0, 'paid' => 0];
	if ($sids) {
		$in = implode(',', $sids);
		$q = db::query("select id, number, doc_no, doc_date, total, paid from waybill where company_id = '$cmp' and status = 1 and supplier_id in ($in) order by doc_date desc, id desc limit 300");
		while ($q && $w = mysqli_fetch_assoc($q)) { $list[(int)$w['id']] = $w + ['items' => []]; $sum['total'] += $w['total']; $sum['paid'] += $w['paid']; }
		if ($list) {
			$iq = db::query("select waybill_id, name, unit, quantity, price, sum from waybill_item where waybill_id in (".implode(',', array_keys($list)).") order by id");
			while ($iq && $i = mysqli_fetch_assoc($iq)) $list[(int)$i['waybill_id']]['items'][] = $i;
		}
	}
	$qty = function ($v) { return rtrim(rtrim(number_format((float)$v, 3, '.', ' '), '0'), '.'); };
?><!DOCTYPE html>
<html lang="kk">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?=$h(t::w('My waybills', 'Менің накладнойларым'))?> · <?=$h($cmp_name)?></title>
<link rel="icon" href="/assets/img/logo/favicon-32.png?v=2">
<style>
	* { box-sizing: border-box }
	body { margin: 0; background: #f6f7f5; color: #1c1f1d; font: 16px/1.5 Nunito, system-ui, -apple-system, 'Segoe UI', sans-serif }
	.w { max-width: 860px; margin: 0 auto; padding: 18px 16px 40px }
	header { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 14px }
	h1 { font-size: 24px; margin: 0; line-height: 1.2 }
	.sub { color: #6b716d; font-size: 14px }
	a.out { color: #08794b; font-weight: 700; text-decoration: none; white-space: nowrap }
	.kpi { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-bottom: 16px }
	.kpi div { background: #fff; border: 1px solid #e6e8e4; border-radius: 14px; padding: 12px 14px }
	.kpi b { display: block; font-size: 20px; font-variant-numeric: tabular-nums }
	.kpi span { font-size: 13px; color: #6b716d }
	.kpi .debt b { color: #b42318 }
	details { background: #fff; border: 1px solid #e6e8e4; border-radius: 14px; margin-bottom: 8px }
	summary { list-style: none; cursor: pointer; display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 4px 12px; padding: 12px 14px; min-height: 44px }
	summary::-webkit-details-marker { display: none }
	summary .n { font-weight: 700 }
	summary .r { text-align: right; font-variant-numeric: tabular-nums; font-weight: 700 }
	summary .d { font-size: 13px; color: #6b716d }
	summary .st { font-size: 13px; text-align: right; color: #0c8f59; font-weight: 600 }
	summary .st.dt { color: #b42318 }
	table { width: 100%; border-collapse: collapse; font-size: 14px }
	td, th { padding: 8px 14px; border-top: 1px solid #eef0ed; text-align: left }
	th { color: #6b716d; font-weight: 600; font-size: 12px }
	td.r, th.r { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap }
	.empty { background: #fff; border: 1px solid #e6e8e4; border-radius: 14px; padding: 22px; color: #6b716d }
	@media (max-width: 560px) { .kpi { grid-template-columns: 1fr } td, th { padding: 8px 10px } }
</style>
</head>
<body>
<div class="w">
	<header>
		<div><h1><?=$h(t::w('My waybills', 'Менің накладнойларым'))?></h1><div class="sub"><?=$h($cmp_name)?><?=($snames ? ' · '.$h(implode(', ', array_unique($snames))) : '')?></div></div>
		<a class="out" href="/exit.php"><?=$h(t::w('Sign out', 'Шығу'))?></a>
	</header>
	<? if (!$sids): ?>
		<div class="empty"><?=$h(t::w('sup_none', 'Сіздің телефоныңыз бұл компанияның жеткізушілер тізімінде жоқ. Компаниядан жеткізуші карточкасына телефоныңызды жазуды сұраңыз.'))?></div>
	<? else: ?>
		<div class="kpi">
			<div><b><?=$m($sum['total'])?></b><span><?=$h(t::w('Delivered', 'Жеткізілді'))?></span></div>
			<div><b><?=$m($sum['paid'])?></b><span><?=$h(t::w('Paid', 'Төленді'))?></span></div>
			<div class="debt"><b><?=$m(max(0, $sum['total'] - $sum['paid']))?></b><span><?=$h(t::w('Owed to you', 'Сізге қарыз'))?></span></div>
		</div>
		<? if (!$list): ?><div class="empty"><?=$h(t::w('No waybills yet', 'Әзірге накладной жоқ'))?></div><? endif ?>
		<? foreach ($list as $w): $debt = (float)$w['total'] - (float)$w['paid']; ?>
			<details>
				<summary>
					<span class="n">№<?=$h($w['doc_no'] !== '' && $w['doc_no'] !== null ? $w['doc_no'] : $w['number'])?></span><span class="r"><?=$m($w['total'])?></span>
					<span class="d"><?=$h(date('d.m.Y', strtotime($w['doc_date'])))?> · <?=count($w['items'])?> <?=$h(t::w('items', 'тауар'))?></span>
					<span class="st<?=($debt > 0 ? ' dt' : '')?>"><?=($debt > 0 ? $h(t::w('Debt', 'Қарыз')).' '.$m($debt) : $h(t::w('Paid', 'Төленді')))?></span>
				</summary>
				<table>
					<tr><th><?=$h(t::w('Item', 'Тауар'))?></th><th class="r"><?=$h(t::w('Qty', 'Саны'))?></th><th class="r"><?=$h(t::w('Price', 'Бағасы'))?></th><th class="r"><?=$h(t::w('Sum', 'Сомасы'))?></th></tr>
					<? foreach ($w['items'] as $i): ?>
						<tr><td><?=$h($i['name'])?></td><td class="r"><?=$qty($i['quantity'])?> <?=$h($i['unit'])?></td><td class="r"><?=$m($i['price'])?></td><td class="r"><?=$m($i['sum'])?></td></tr>
					<? endforeach ?>
				</table>
			</details>
		<? endforeach ?>
	<? endif ?>
</div>
</body>
</html>
