<? // ЗП беті /team/zp.php-ге көшті (user 2026-12-20: «барлығын team папкасына»), ескі сілтемелер сонда ауысады
	$q = (string)@$_SERVER['QUERY_STRING'];
	header('location: /team/zp.php'.($q !== '' ? '?'.$q : ''), true, 301); exit;
