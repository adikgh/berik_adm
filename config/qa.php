<?php
// «+ Қосу» (шапкада, телефонның төменгі мәзірінде, Berik POS программасында): кімге не шығады. Сервер де осы тізіммен тексереді.
//   exp — Расход, sh — Смена, zp — Жалақы, wb — Накладной
// user 2026-12-23: Админге Накладной мен Смена, Расходтың тек өзі айтқан санаттары, Жалақы жоқ;
// накладной Поварлардың ішінде тек «Шеф-повар» белгісі барына (company_staff.chef, Жұмысшылар бетінде қойылады).
// Кілттер — company_staff_positions.id
const QA_ROLES = [
	1 => ['exp', 'sh', 'zp', 'wb'], // Создатель
	2 => ['exp', 'sh', 'zp', 'wb'], // Директор
	3 => ['exp', 'sh', 'wb'],       // Админ (Басқарушы)
	9 => ['wb'],                    // Повар: тек «Шеф-повар» белгісімен
];
// Расходтың Админге ашық санаттары (company_pnl.row_key, тізімі opiu/lib.php rnp_rows). Бос болса, Админге Расход шықпайды.
const QA_ADMIN_EXP = [];

function qa_boss($pos) { return in_array((int)$pos, [1, 2], true); }
// $r — company_staff жолы (positions_id, chef)
function qa_chef($r) { return (int)@$r['positions_id'] === 9 && !empty($r['chef']); }
function qa_items($r) {
	$p = (int)@$r['positions_id']; $a = QA_ROLES[$p] ?? [];
	if ($p === 9 && !qa_chef($r)) return [];
	return qa_boss($p) || QA_ADMIN_EXP ? $a : array_values(array_diff($a, ['exp']));
}
function qa_can($r, $k) { return in_array($k, qa_items($r), true); }
// Расход санаты осы рөлге ашық па
function qa_exp_ok($r, $key) { return qa_boss(@$r['positions_id']) || (qa_can($r, 'exp') && in_array($key, QA_ADMIN_EXP, true)); }
// Осы беттің шапкасында «+ Қосу» не көрсетеді: 2+ компаниясы барларға таңдағыш тұрады, Раздача сайтында жоқ, Кухняда тек Накладной
function qa_menu() {
	global $user_id, $user_right, $company, $my_companies, $alias;
	if (empty($user_id) || !$company || count($my_companies ?: []) > 1 || @$alias == 'dist') return [];
	$a = qa_items($user_right);
	return @$alias == 'ktc' ? array_values(array_intersect($a, ['wb'])) : $a;
}
// Адамның осы компаниядағы барлық рөлі бойынша (программаның API-і: рөлі екеу болуы мүмкін)
function qa_of($uid, $cmp) {
	$o = []; $q = db::query("select * from company_staff where user_id = '".(int)$uid."' and (company_id = '".(int)$cmp."' or positions_id = 1) and IFNULL(archive, 0) = 0");
	while ($q && $r = mysqli_fetch_assoc($q)) $o = array_merge($o, qa_items($r));
	return array_values(array_unique($o));
}
// «Шеф-повар» белгісінің бағаны (бір рет қосылады). Бұрын лауазымы «Шеф-повар» болғандарға белгі өзі қойылады
function qa_chef_col() {
	if (sch::col('company_staff', 'chef')) return;
	try { if (!db::query("ALTER TABLE `company_staff` ADD COLUMN `chef` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = Шеф-повар: накладнойды фотомен қосады, тауарды түгелдейді'")) return; } catch (Throwable $e) { return; }
	if (sch::col('company_staff_pay_tpl', 'user_id')) db::query("update company_staff s join company_staff_pay_tpl t on t.company_id = s.company_id and t.user_id = s.user_id and t.pos = 'chef' and IFNULL(t.arh, 0) = 0 set s.chef = 1 where s.positions_id = 9");
}
