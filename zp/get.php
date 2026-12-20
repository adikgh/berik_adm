<? include "../config/core.php";
	include "../opiu/lib.php";
	include "lib.php";

	// ЗП кестесінің бір ұяшығын сақтау (2026-12-20): POST n = аты, p = лауазымы, d = күн, v = сома.
	// v бос — жазба өшеді (сұр ұсыныс қайта шығады), 0 — «жұмыс істемеді», сан — сол күнгі жалақы (ОПиУ-ға түседі).
	header('Content-Type: application/json; charset=utf-8');
	function zp_out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); }

	if (!$user_id || @$user_right['positions_id'] == 3) zp_out(['ok' => 0, 'err' => 'Рұқсат жоқ']);
	$cmp = (int)$company;
	if (!$cmp) zp_out(['ok' => 0, 'err' => 'Компания таңдалмаған']);
	if ($_SERVER['REQUEST_METHOD'] != 'POST' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)@$_POST['csrf'])) zp_out(['ok' => 0, 'err' => 'Бетті жаңартып, қайта көріңіз']);
	mysqli_report(MYSQLI_REPORT_OFF);
	rnp_table(); zpay::table();

	$today_bd = date('Y-m-d', time() - 6 * 3600);
	$nm = zpay::clean_name(@$_POST['n']); $ps = (string)@$_POST['p']; $d = (string)@$_POST['d'];
	if ($nm === '' || zpay::pos_rk($ps) === '') zp_out(['ok' => 0, 'err' => 'Жұмысшы қате']);
	if (!preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) || !strtotime($d)) zp_out(['ok' => 0, 'err' => 'Күн қате']);
	if ($d > $today_bd) zp_out(['ok' => 0, 'err' => 'Болашақ күнге жазуға болмайды']);
	$v = preg_replace('/[^\d]/', '', (string)@$_POST['v']);
	$a = $v === '' ? -1 : (int)$v;
	if ($a > 10000000) zp_out(['ok' => 0, 'err' => 'Сома тым үлкен']);
	$has_b = rnp_col_ok('company_pnl', 'branch_id');
	zpay::put($cmp, $has_b, 0, $nm, $ps, 'd', $d, $d, $a, (int)$user_id, true);
	zp_out(['ok' => 1, 'v' => $a < 0 ? null : $a]);
