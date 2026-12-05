<? include "../../config/core.php";

	// кірмеген адамға ештеңе жоқ
	if (!$user_id || !$company) { echo 'error'; exit(); }

	function ctg_esc($v) { return mysqli_real_escape_string(db::$connect, trim(strip_tags($v))); }
	function ctg_color($v) { return preg_match('/^#[0-9a-fA-F]{3,6}$/', $v) ? $v : '#666666'; }
	// Мәзірдегі санат суреті: product_catalog.img (фото файлы) және icon (эмодзи). Бағандар жоқ болса, өзі қосылады (тек қосу, ештеңе өшпейді).
	function ctg_cols() {
		if (!fun::has_col('product_catalog', 'img')) db::query("ALTER TABLE `product_catalog` ADD `img` varchar(255) NULL DEFAULT NULL");
		if (!fun::has_col('product_catalog', 'icon')) db::query("ALTER TABLE `product_catalog` ADD `icon` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL");
		// иконка эмодзи (4 байт): баған utf8mb4 болмаса, ауыстырамыз (тек осы баған, деректер өшпейді)
		$cs = @mysqli_fetch_row(db::query("select character_set_name from information_schema.columns where table_schema = database() and table_name = 'product_catalog' and column_name = 'icon'"))[0];
		if ($cs && $cs != 'utf8mb4') db::query("ALTER TABLE `product_catalog` MODIFY `icon` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL");
	}
	// бір эмодзи ғана (әріп, сан, тег емес), 16 байтқа дейін
	function ctg_icon($v) {
		$v = trim((string)$v);
		if ($v === '' || strlen($v) > 16 || preg_match('/[\p{L}\p{N}<>"\'\s]/u', $v)) return '';
		return $v;
	}


	// қосу / өзгерту
	if (isset($_GET['save'])) {
		$id = intval(@$_POST['id']);
		$name_kz = ctg_esc(@$_POST['name_kz']);
		$name_ru = ctg_esc(@$_POST['name_ru']);
		$color = ctg_color(@$_POST['color']);
		if ($name_kz == '') { echo 'empty'; exit(); }
		if ($name_ru == '') $name_ru = $name_kz;
		ctg_cols();
		$icon = mysqli_real_escape_string(db::$connect, ctg_icon(@$_POST['icon']));
		$icon = $icon === '' ? 'NULL' : "'$icon'";

		// өзгерту уақыты: бағаны бар болса ғана (ескі базада ubd_dt, жаңасында upd_dt болуы мүмкін, жоқ болса сақтау құламасын)
		$upd_dt = '';
		foreach (['upd_dt', 'ubd_dt'] as $dc) if (fun::has_col('product_catalog', $dc)) { $upd_dt = ", `$dc` = '".date('Y-m-d H:i:s')."'"; break; }

		// точка (company.branch_menu): '' = барлық точка (NULL), id = тек сол точка
		$br_sql = null;
		require_once __DIR__.'/../../config/pbranch.php';
		if (isset($_POST['branch']) && pbr::load($company)) { $b = (int)$_POST['branch']; $br_sql = pbr::ok($b) ? "'$b'" : 'NULL'; }

		if ($id) {
			$upd = db::query("UPDATE `product_catalog` SET `name_kz` = '$name_kz', `name_ru` = '$name_ru', `color` = '$color', `icon` = $icon$upd_dt WHERE id = '$id' and company_id = '$company'");
		} else {
			$new_id = (mysqli_fetch_assoc(db::query("SELECT max(id) m FROM `product_catalog`")))['m'] + 1;
			$number = (mysqli_fetch_assoc(db::query("SELECT max(number) m FROM `product_catalog` where company_id = '$company' and (arh is null or arh = 0)")))['m'] + 1;
			$upd = db::query("INSERT INTO `product_catalog` (`id`, `name_kz`, `name_ru`, `number`, `company_id`, `type`, `color`, `level`, `icon`) VALUES ('$new_id', '$name_kz', '$name_ru', '$number', '$company', 'main', '$color', 1, $icon)");
			$id = $new_id;
		}
		if ($upd && $br_sql !== null) {
			// точкасы ауысса (не жаңа санат) — сол точка тобының соңына: әр точканың реті бөлек (1..N)
			$old_br = mysqli_fetch_row(db::query("select branch_id from product_catalog where id = '".(int)$id."' and company_id = '$company'"));
			$new_br = $br_sql === 'NULL' ? null : (string)(int)trim($br_sql, "'");
			if ($old_br && ($old_br[0] !== $new_br || !(int)@$_POST['id'])) {
				$bw = $new_br === null ? 'branch_id is null' : "branch_id = '$new_br'";
				$nn = (int)mysqli_fetch_row(db::query("select max(number) from product_catalog where company_id = '$company' and (arh is null or arh = 0) and $bw and id != '".(int)$id."'"))[0] + 1;
				db::query("UPDATE `product_catalog` SET `branch_id` = $br_sql, `number` = '$nn' WHERE id = '".(int)$id."' and company_id = '$company'");
			}
		}
		echo $upd ? 'yes:'.$id : 'error: '.mysqli_error(db::$connect); // id: жаңа санатқа фотоны бірден жүктеу үшін
		exit();
	}


	// Санат фотосы: ?img (жүктеу) және ?img_del. Файл assets/uploads/catalog/k{id}_{уақыт}.jpg, 480px-ке дейін кішірейеді. Жауап: JSON.
	if (isset($_GET['img']) || isset($_GET['img_del'])) {
		header('Content-Type: application/json; charset=utf-8');
		$out = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit(); };
		ctg_cols();
		$id = intval(@$_POST['id']);
		$q = db::query("select id, img from product_catalog where id = '$id' and company_id = '$company'");
		if (!$q || !mysqli_num_rows($q)) $out(['ok' => 0, 'err' => 'error']);
		$old = (string)mysqli_fetch_assoc($q)['img'];
		$dir = __DIR__.'/../../assets/uploads/catalog/';
		$rm_old = function () use ($old, $id, $dir) { if (preg_match('/^k'.$id.'_\d+\.(jpg|png|webp)$/', $old) && is_file($dir.$old)) @unlink($dir.$old); };

		if (isset($_GET['img_del'])) {
			db::query("update product_catalog set img = NULL where id = '$id' and company_id = '$company'");
			$rm_old();
			$out(['ok' => 1]);
		}

		$f = @$_FILES['file'];
		if (!$f || !empty($f['error']) || !is_uploaded_file($f['tmp_name'])) $out(['ok' => 0, 'err' => 'file']);
		if ($f['size'] > 15 * 1024 * 1024) $out(['ok' => 0, 'err' => 'size']);
		$info = @getimagesize($f['tmp_name']);
		$types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
		if (!$info || !isset($types[$info[2]])) $out(['ok' => 0, 'err' => 'type']);
		if (!is_dir($dir)) @mkdir($dir, 0775, true);

		$name = 'k'.$id.'_'.time();
		$saved = false;
		// GD бар болса: шаршы етіп ортасынан қиып, 480px JPEG (мәзірде дөңгелек болып шығады)
		if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
			$src = @imagecreatefromstring(file_get_contents($f['tmp_name']));
			if ($src) {
				$w = imagesx($src); $h = imagesy($src); $s = min($w, $h); $n = min(480, $s);
				$dst = imagecreatetruecolor($n, $n);
				imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // мөлдір фон ақ болады
				imagecopyresampled($dst, $src, 0, 0, (int)(($w - $s) / 2), (int)(($h - $s) / 2), $n, $n, $s, $s);
				$name .= '.jpg';
				$saved = imagejpeg($dst, $dir.$name, 85);
				imagedestroy($src); imagedestroy($dst);
			}
		}
		if (!$saved) {
			$name = 'k'.$id.'_'.time().'.'.$types[$info[2]];
			$saved = move_uploaded_file($f['tmp_name'], $dir.$name);
		}
		if (!$saved) $out(['ok' => 0, 'err' => 'save']);
		$n = mysqli_real_escape_string(db::$connect, $name);
		if (!db::query("update product_catalog set img = '$n' where id = '$id' and company_id = '$company'")) { @unlink($dir.$name); $out(['ok' => 0, 'err' => 'db']); }
		if ($old !== $name) $rm_old();
		$out(['ok' => 1, 'img' => $name, 'url' => '/assets/uploads/catalog/'.$name]);
	}


	// QR мәзірдегі «Ұсыныс»: бүкіл санатты белгілеу / алу (product_catalog.recommend)
	if (isset($_GET['rec'])) {
		$id = intval(@$_POST['id']); $on = (int)!empty($_POST['on']);
		$upd = db::query("UPDATE `product_catalog` SET `recommend` = '$on' WHERE id = '$id' and company_id = '$company'");
		echo $upd ? 'yes' : 'error';
		exit();
	}


	// ретін сақтау: ids[] жаңа ретпен келеді
	if (isset($_GET['sort'])) {
		$ids = @$_POST['ids'];
		if (!is_array($ids)) { echo 'error'; exit(); }
		// реті тек бір точканың тобы ішінде: әр түрлі точканың санаттары бір ретке қосылмайды
		$ids = array_values(array_filter(array_map('intval', $ids)));
		if ($ids && fun::has_col('product_catalog', 'branch_id')) {
			$bq = mysqli_fetch_row(db::query("select count(distinct coalesce(branch_id, 0)) from product_catalog where company_id = '$company' and id in (".implode(',', $ids).")"));
			if ((int)$bq[0] > 1) { echo 'mixed'; exit(); }
		}
		$n = 0;
		foreach ($ids as $id) {
			$id = intval($id); if (!$id) continue;
			$n++;
			db::query("UPDATE `product_catalog` SET `number` = '$n' WHERE id = '$id' and company_id = '$company'");
		}
		echo 'yes';
		exit();
	}


	// өшіру = архивке жіберу (толық өшпейді). Ішіндегі тағамдар орнында қалады, «Каталогсыз» тобында көрінеді.
	if (isset($_GET['delete'])) {
		$id = intval(@$_POST['id']);
		$upd = db::query("UPDATE `product_catalog` SET `arh` = 1 WHERE id = '$id' and company_id = '$company'");
		echo $upd ? 'yes' : 'error';
		exit();
	}
