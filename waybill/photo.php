<? include "../config/core.php";
	include "lib.php";
	include "../config/cfile.php";
	require_once "../config/qa.php";

	// Накладнойдың фотосын түсірсе болды (user 2026-12-23: «фотосын жүктесін, сақтай салсын, жоба болып өзі сақталсын,
	// қалғанын компьютерде отырғанда түзетеді, фотоның түпнұсқасы бізде сақталсын»). Склад пен бағаға тимейді, ол тек «Қабылдау» басқанда.
	//   ?new   POST f[]       — түпнұсқасын сақтап, жоба ашады; id берілсе, сол жобаға тағы бет қосады
	//   ?read  POST id        — ЖИ фотоны оқып, жоба әлі бос болса тауарларын жазады. Адам терезені жауып кетсе де аяғына дейін жүреді
	//   ?state POST id        — оқып жатыр ма, неше тауар бар
	header('Content-Type: application/json; charset=utf-8');
	$out = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); };

	$cmp = (int)$company; $uid = (int)$user_id;
	if (!$uid || !$cmp || !qa_can($user_right, 'wb')) $out(['ok' => 0, 'msg' => 'Кіру рұқсаты жоқ']);
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') $out(['ok' => 0, 'msg' => 'Қате сұрау']);
	// Файл сервердің шегінен үлкен болса, PHP $_POST пен $_FILES-ты бос қалдырады: браузер кішірейтіп қайта жібереді
	if (isset($_GET['new']) && !$_FILES && (int)@$_SERVER['CONTENT_LENGTH'] > 0) $out(['ok' => 0, 'err' => 'big', 'msg' => 'Файл тым үлкен']);
	wb::install();

	$draft = function ($id) use ($cmp, $out) {
		$w = wb::get($id, $cmp);
		if (!$w) $out(['ok' => 0, 'msg' => 'Накладной табылмады']);
		return $w;
	};
	$count = function ($id) { return (int)mysqli_fetch_row(db::query("select COUNT(*) from waybill_item where waybill_id = '".(int)$id."'"))[0]; };

	if (isset($_GET['new'])) {
		$fs = cfile::uploaded('f', 5);
		if (!is_array($fs)) $out(['ok' => 0, 'err' => $fs === 'big' ? 'big' : 'file', 'msg' => $fs === 'big' ? 'Файл тым үлкен' : $fs]);
		$id = (int)@$_POST['id'];
		if ($id) {
			$w = $draft($id);
			if ($w['status'] == 1) $out(['ok' => 0, 'msg' => 'Накладной қабылданып қойған']);
			if (count(cfile::list('waybill', $id, $cmp)) + count($fs) > 10) $out(['ok' => 0, 'msg' => 'Бір накладнойға 10 фотоға дейін']);
		}
		// алдымен түпнұсқалар: фотосы сақталмаса, бос жоба ашылмайды
		$ids = [];
		foreach ($fs as $f) {
			$s = cfile::save($f[0], $f[2], $f[1], 'waybill', $cmp, $id, $uid);
			if ($s) $ids[] = (int)$s['id'];
		}
		if (count($ids) < count($fs)) $out(['ok' => 0, 'msg' => 'Фото сақталмады: '.cfile::$err]);
		if (!$id) {
			db::query("SELECT GET_LOCK('wb_num_$cmp', 5)"); // екі адам қатар түсірсе, нөмірі қайталанбасын
			$now = date('Y-m-d H:i:s'); $num = wb::next_number($cmp);
			$ok = db::query("insert into waybill (company_id, branch_id, number, doc_date, user_id, ins_dt) values ('$cmp', '".(int)$branch."', '$num', '".date('Y-m-d')."', '$uid', '$now')");
			$id = $ok ? (int)mysqli_insert_id(db::$connect) : 0;
			db::query("SELECT RELEASE_LOCK('wb_num_$cmp')");
			if (!$id) $out(['ok' => 0, 'msg' => 'Жоба ашылмады, қайта көріңіз']);
			cfile::link($ids, 'waybill', $id, $cmp);
			$w = ['number' => $num];
		}
		include_once "../config/claude.php";
		$out(['ok' => 1, 'id' => $id, 'number' => (int)$w['number'], 'ai' => claude::ready() && !$count($id) ? 1 : 0,
			'msg' => 'Накладной жобаға сақталды']);
	}

	$id = (int)@$_POST['id']; $w = $draft($id); $lock = 'wb_read_'.$id;

	if (isset($_GET['state'])) {
		$b = mysqli_fetch_row(db::query("select IS_USED_LOCK('$lock')"));
		$out(['ok' => 1, 'busy' => $b && $b[0] ? 1 : 0, 'n' => $count($id)]);
	}

	if (isset($_GET['read'])) {
		include "../config/claude.php";
		if (!claude::ready()) $out(['ok' => 0, 'msg' => 'ЖИ қосылмаған']);
		if ($w['status'] == 1 || $count($id)) $out(['ok' => 0, 'msg' => 'Бұл накладнойда тауарлар бар']);
		ignore_user_abort(true); @set_time_limit(300);
		$l = mysqli_fetch_row(db::query("select GET_LOCK('$lock', 0)"));
		if (!$l || !(int)$l[0]) $out(['ok' => 0, 'err' => 'busy', 'msg' => 'ЖИ бұл накладнойды оқып жатыр']);

		$content = []; $names = [];
		foreach (array_slice(cfile::list('waybill', $id, $cmp), 0, 10) as $f) {
			$b = cfile::bytes($f); if ($b === false || $b === '') continue;
			if ($f['mime'] == 'application/pdf') $content[] = claude::pdf_block($b);
			elseif (preg_match('~^image/(jpeg|png|webp|gif)$~', $f['mime'])) $content[] = claude::image_block($b, $f['mime']);
			else continue;
			$names[] = $f['name'];
		}
		if (!$content) $out(['ok' => 0, 'msg' => 'Фотоны ЖИ оқи алмайды, тауарларын қолмен жазыңыз']);
		include "ai_lib.php";
		$d = wb_ai_read($cmp, $content, $names);
		if (!$d['ok']) $out($d);
		$n = wb::ai_fill($id, $cmp, $d);
		db::query("select RELEASE_LOCK('$lock')");
		// бағалары браузерге берілмейді (повар да осы жерден оқытады); компьютердегі «ЖИ-мен толтыру» анимациясына (?ui) тауарлары керек
		$out(['ok' => 1, 'n' => $n] + (isset($_GET['ui']) && !qa_chef($user_right) ? ['items' => $d['items']] : []));
	}

	$out(['ok' => 0, 'msg' => 'Белгісіз сұрау']);
