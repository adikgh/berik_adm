<?php
	// «Тек программа арқылы» (user 2026-12-22): компания баптауында қосулы болса (company.app_only), жұмысшылар тек Berik POS программасымен істейді,
	// олардың сайттағы жұмыс беттері программаны жүктеуге шақырады. Директор мен Админнің админкасы, Касса, Поставщик өзгермейді.
	// Жүктеу сілтемесі: sys_setting.app_ios_url (әзірге бос: программа App Store-да жоқ). Осы файлдың көшірмесі курьер сайтында да бар (berik_dlv).
	function app_only_on($cmp) {
		$r = mysqli_fetch_assoc(db::query("select * from company where id = '".(int)$cmp."'"));
		return $r && !empty($r['app_only']);
	}
	// Программаның Android нұсқасы әзірге жоқ: ондай телефондағы адам сайтпен жалғастыра алады (сол күнге)
	function app_only_skip() {
		if (stripos((string)@$_SERVER['HTTP_USER_AGENT'], 'android') === false) return false;
		if (isset($_GET['app_web'])) { setcookie('app_web', date('Ymd'), time() + 86400, '/'); header('location: '.strtok((string)$_SERVER['REQUEST_URI'], '?')); exit(); }
		return (string)@$_COOKIE['app_web'] === date('Ymd');
	}
	// $links — программада әлі жоқ, сайтта ашық қалатын беттер: [адрес => атауы]
	function app_only_page($ru, $links = []) {
		if (!empty($_POST) || preg_match('~(^|_)get\.php$~', basename((string)@$_SERVER['SCRIPT_NAME']))) { http_response_code(403); exit('none'); }
		$w = function ($kz, $r) use ($ru) { return htmlspecialchars($ru ? $r : $kz, ENT_QUOTES); };
		$ua = (string)@$_SERVER['HTTP_USER_AGENT']; $and = stripos($ua, 'android') !== false;
		$url = (string)sys_set('app_ios_url'); if (!preg_match('~^https://~', $url)) $url = '';
		http_response_code(403); header('Cache-Control: no-store'); ?><!DOCTYPE html>
<html lang="<?=$ru ? 'ru' : 'kk'?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Berik POS</title>
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f7f8f6;font-family:Nunito,system-ui,sans-serif;color:#1c1f1d}
main{box-sizing:border-box;width:min(400px,calc(100% - 32px));margin:24px 0;padding:28px 24px;background:#fff;border:1px solid #e6e8e4;border-radius:20px;text-align:center}
img{display:block;margin:0 auto 18px}
h1{margin:0 0 10px;font-size:22px;line-height:1.25}
p{margin:0 0 20px;font-size:15px;line-height:1.5;color:#545a56}
a{display:block;box-sizing:border-box;margin-top:10px;padding:14px;border-radius:12px;font-size:16px;font-weight:700;text-decoration:none;color:#1c1f1d;background:#f1f3f0}
a.go{background:#0c8f59;color:#fff}
a.out{background:none;color:#767c78;font-weight:600;padding:10px}
h2{margin:24px 0 0;font-size:14px;color:#767c78;font-weight:600}
</style></head><body><main>
	<img src="/assets/img/logo/berik-icon.svg" alt="" width="72" height="72">
	<h1><?=$w('Berik POS программасын ашыңыз', 'Откройте программу Berik POS')?></h1>
	<p><?=$w('Компанияңызда жұмыс енді телефондағы программамен жүреді. Осы нөміріңіз бен құпиясөзіңізбен кіресіз.', 'Ваша компания работает через программу на телефоне. Войдите с тем же номером и паролем.')?>
	<?php if ($and): ?><br><?=$w('Android нұсқасы әзірге жоқ, сайтпен жалғастыра беріңіз.', 'Версии для Android пока нет, продолжайте на сайте.')?><?php elseif (!$url): ?><br><?=$w('Программаны орнатуды бастықтан сұраңыз.', 'Установить программу попросите у руководителя.')?><?php endif ?></p>
	<?php if ($and): ?><a class="go" href="?app_web=1"><?=$w('Сайтпен жалғастыру', 'Продолжить на сайте')?></a>
	<?php elseif ($url): ?><a class="go" href="<?=htmlspecialchars($url, ENT_QUOTES)?>"><?=$w('iPhone-ға жүктеу', 'Скачать на iPhone')?></a><?php endif ?>
	<?php if ($links): ?><h2><?=$w('Сайтта қалғаны', 'Осталось на сайте')?></h2><?php foreach ($links as $u => $n): ?><a href="<?=htmlspecialchars($u, ENT_QUOTES)?>"><?=htmlspecialchars($n, ENT_QUOTES)?></a><?php endforeach ?><?php endif ?>
	<a class="out" href="/exit.php"><?=$w('Шығу', 'Выйти')?></a>
</main></body></html><?php exit();
	}
