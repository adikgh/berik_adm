<? include "../config/core.php";
	include "lib.php";
	include "../config/claude.php";

	// Claude накладнойды/чекті оқиды. Файл екі жолмен келеді:
	//  1) ids — браузер бұрын Google Drive-қа жүктеген (company_file), сервер Drive-тан алады;
	//  2) f[] — Drive қосылмаса, файл осы сұраумен тікелей келеді (серверде сақталмайды).
	// Жауап: тауарлар тізімі. Базаға ештеңе жазылмайды, оны адам тексеріп «Сақтау» басады.
	header('Content-Type: application/json; charset=utf-8');
	$out = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); };

	if (!$user_id) $out(['ok' => 0, 'msg' => 'Кіру рұқсаты жоқ']);
	if (!claude::ready()) $out(['ok' => 0, 'msg' => 'Claude қосылмаған: config/ai.php ішіне ANTHROPIC_API_KEY жазыңыз']);
	@set_time_limit(300);

	// ?ping — Claude-пен байланысты тексеру (өте қысқа сұрау, 1 теңгеге жетпейді)
	if (isset($_GET['ping'])) {
		$t = microtime(true);
		$pm = claude::model() == 'auto' ? claude::CHEAP : claude::model();
		$d = claude::json('Байланысты тексеру. ok өрісіне "ok" деп жаз.', [['type' => 'text', 'text' => 'ping']],
			['type' => 'object', 'additionalProperties' => false, 'required' => ['ok'], 'properties' => ['ok' => ['type' => 'string']]], 'low', $pm);
		if (!$d) $out(['ok' => 0, 'msg' => claude::$err]);
		$out(['ok' => 1, 'model' => (claude::model() == 'auto' ? 'авто: ' : '').$pm, 'ms' => (int)round((microtime(true) - $t) * 1000)]);
	}
	$cmp = (int)$company;

	// файлдар (5-ке дейін: ұзын чек бірнеше фото болуы мүмкін)
	$content = []; $names = [];
	$add = function ($b, $mime, $name) use (&$content, &$names, $out) {
		if ($mime == 'application/pdf') $content[] = claude::pdf_block($b);
		elseif (preg_match('~^image/(jpeg|png|webp|gif)$~', (string)$mime)) $content[] = claude::image_block($b, $mime);
		else $out(['ok' => 0, 'msg' => 'Claude тек фото немесе PDF оқиды']);
		$names[] = $name;
	};
	$ids = array_slice(array_filter(array_map('intval', explode(',', (string)@$_POST['ids']))), 0, 5);
	if ($ids) {
		include "../config/cfile.php";
		foreach ($ids as $fid) {
			$f = cfile::get($fid, $cmp);
			if (!$f || $f['kind'] != 'waybill') $out(['ok' => 0, 'msg' => 'Файл табылмады']);
			$b = cfile::bytes($f);
			if ($b === false || $b === '') $out(['ok' => 0, 'msg' => 'Файлды Drive-тан алу мүмкін болмады. '.cfile::$err]);
			$add($b, $f['mime'], $f['name']);
		}
	} elseif (!empty($_FILES['f']['tmp_name'])) {
		$F = $_FILES['f'];
		foreach (array_slice((array)$F['tmp_name'], 0, 5, true) as $k => $tmp) {
			if ((int)((array)$F['error'])[$k] !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) $out(['ok' => 0, 'msg' => 'Файл жүктелмеді (өлшемі тым үлкен болуы мүмкін)']);
			if (filesize($tmp) > 25 * 1024 * 1024) $out(['ok' => 0, 'msg' => 'Файл 25 МБ-тан үлкен']);
			$b = file_get_contents($tmp);
			$mime = function_exists('mime_content_type') ? mime_content_type($tmp) : ((array)$F['type'])[$k];
			$add($b, $mime, basename((string)((array)$F['name'])[$k]));
		}
	}
	if (!$content) $out(['ok' => 0, 'msg' => 'Файл таңдалмады']);
	include "ai_lib.php";
	$out(wb_ai_read($cmp, $content, $names));
