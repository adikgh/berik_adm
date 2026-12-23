<? include "../config/core.php";
	include "../config/cfile.php";

	// Файлды ашу: /files/?id=N (тек өз компанияның файлы). Drive-тан не жабық папкадан беріледі (config/cfile.php).
	if (!$user_id) { http_response_code(403); exit('Кіру рұқсаты жоқ'); }
	$f = cfile::get((int)@$_GET['id'], (int)$company);
	if (!$f) { http_response_code(404); exit('Файл табылмады'); }
	// Бастықтан басқасы: накладной фотосын Админ мен Повар, чектің фотосын тек өзі салған адам көреді
	$fp = (int)@$user_right['positions_id'];
	if ((in_array($fp, [3, 9], true) || !empty($alias)) && !in_array($f['kind'], ['waybill', 'waybill_bad'], true) && (int)$f['user_id'] !== (int)$user_id) { http_response_code(403); exit('Кіру рұқсаты жоқ'); }
	if (isset($_GET['drive']) && $f['drive_id']) { header('Location: https://drive.google.com/file/d/'.rawurlencode($f['drive_id']).'/view'); exit; }
	cfile::output($f, isset($_GET['dl']));
