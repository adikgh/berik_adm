<? $menu = mysqli_fetch_array(db::query("select * from `site_menu` where name = '$menu_name' and type = 'admin'")); ?>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<!-- <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no, maximum-scale=1.0"/> -->

<title><?=(@$menu['title_'.$lang] ?: @$page_name)?> | <?=@$site['name']?></title>
<meta name="description" content="<?=@$menu['disc_'.$lang]?> <?=@$site['phone_view']?>">
<meta name="keywords" content="<?=@$menu['keyw_'.$lang]?>">
<meta name="theme-color" content="#0EA768">

<!-- icon -->
<link rel="icon" href="/assets/img/logo/favicon-32.png?v=2" type="image/x-icon">
<link rel="icon" type="image/svg+xml" href="/assets/img/logo/berik-icon.svg?v=2">
<link rel="apple-touch-icon" href="/assets/img/logo/apple-touch-icon.png?v=2">
<link rel="shortcut icon" type="image/icon" href="/assets/img/logo/favicon-32.png?v=2">

<!-- Open Graph -->
<meta property="og:type" content="website" />
<meta property="og:url" content="https://<?=$site['site']?>.kz" />
<meta property="og:site_name" content="<?=$site['name']?>" />
<meta property="og:title" content="<?=$menu['title_'.$lang]?> | <?=$site['name']?>" />
<meta property="og:description" content="<?=$menu['disc_'.$lang]?> <?=$site['phone_view']?>" />
<meta property="og:image" content="/assets/img/logo/logo.jpg" />

<!-- apple -->
<meta name="application-name" lang="<?=$lang?>" content="<?=$site['site']?>">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">

<!-- ms -->
<meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
<meta http-equiv="cleartype" content="on">
<meta name="msapplication-tooltip" content="<?=$menu['title_'.$lang]?> | <?=$site['name']?>">
<meta name="msapplication-TileColor" content="<?=@$site['color']?>">
<meta name="msapplication-starturl" content="https://<?=$site['site']?>">


<!-- css -->
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600&display=swap" />
<link rel="stylesheet" href="/assets/pl/fontawesome/css/all.min.css" />
<link rel="stylesheet" type="text/css" href="/assets/css/anim.css?v=<?=$ver?>" />
<? if (@$site_set['swiper'] == true): ?> <link rel="stylesheet" href="/assets/pl/swiper-bundle.min.css" /> <? endif ?>
<? if (@$site_set['plyr'] == true): ?> <link rel="stylesheet" href="/assets/pl/plyr.css" /> <? endif ?>

<!-- main css -->
<? foreach ($scss as $i): ?> <link rel="stylesheet" type="text/css" href="/assets/css/<?=$i?>.css?v=<?=$ver?>" /> <? endforeach ?>
<? foreach ($css as $i): ?> <link rel="stylesheet" type="text/css" href="/assets/css/<?=$i?>.css?v=<?=$ver?>.<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/css/'.$i.'.css')?>" /> <? endforeach ?>
<link rel="stylesheet" type="text/css" href="/assets/css/berik_admin.css?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/css/berik_admin.css')?>" />
<link rel="stylesheet" type="text/css" href="/assets/css/berik_mobile.css?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/css/berik_mobile.css')?>" />
<link rel="stylesheet" type="text/css" href="/assets/css/berik_icons.css?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/css/berik_icons.css')?>" />
<? // Тема: қараңғы режим мен қар (config/theme.php, dev ▸ Тема). Класс бет салынбай тұрып қойылады, жыпылықтамайды
	require_once $_SERVER['DOCUMENT_ROOT'].'/config/theme.php'; $bp_th = adm_theme();
	// қараңғы жұптар (tools/dark_css.py): тек осы бет жүктейтін CSS-тердікі, басқа беттің ережесі араласпайды
	$bp_dark_css = [];
	if ($bp_th['dark']) {
		$bp_dd = $_SERVER['DOCUMENT_ROOT'].'/assets/css/dark/';
		$bp_pg = '_page'.preg_replace('~\.php$~', '', (string)@$_SERVER['SCRIPT_NAME']);
		foreach (array_merge($scss, $css, ['_base', $bp_pg]) as $i) {
			$i = str_replace('..', '', (string)$i);
			if (is_file($bp_dd.$i.'.css')) $bp_dark_css[] = '/assets/css/dark/'.$i.'.css?v='.filemtime($bp_dd.$i.'.css');
		}
	} ?>
<link rel="stylesheet" type="text/css" href="/assets/css/theme.css?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/css/theme.css')?>" />
<link rel="stylesheet" type="text/css" href="/assets/css/lg.css?v=<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/css/lg.css')?>" />
<script>(function () {
	var T = window.BP_THEME = <?=json_encode($bp_th)?>, d = document.documentElement, m = null, s = null;
	try { m = localStorage.getItem('bp_theme'); s = localStorage.getItem('bp_snow'); } catch (e) {}
	<? if (isset($_COOKIE['bp_app'])): // Berik POS программасының ішінде (config/app_web.php): мәзірсіз, темасы программадағыдай ?>d.classList.add('bp-app'); m = '<?=$_COOKIE['bp_app'] === 'dark' ? 'dark' : 'light'?>'; T.snow = false;<? endif ?>
	if (!T.dark) m = 'light'; else if (m !== 'light' && m !== 'dark' && m !== 'auto') m = T.def;
	T.mode = m;
	var dk = m === 'dark' || (m === 'auto' && !!window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches);
	if (dk) d.classList.add('bp-dark');
	if (T.snow && s !== '0') { d.classList.add('bp-snow'); if (T.snow_cap) d.classList.add('bp-winter'); }
	var L = <?=json_encode($bp_dark_css, JSON_UNESCAPED_SLASHES)?>;
	for (var i = 0; i < L.length; i++) document.write('<link rel="stylesheet" class="bp_dark_css" href="' + L[i] + '"' + (dk ? '' : ' media="not all"') + ' />');
	if (dk) { var tc = document.querySelector('meta[name=theme-color]'); if (tc) tc.content = '#0f1311'; }
})();</script>


<!-- js -->
<script src="/assets/pl/jquery.min.js"></script>
<script src="/assets/pl/jquery.lazy.min.js"></script>
<script src="/assets/pl/jquery.lazy.plugins.min.js"></script>
<script src="/assets/pl/jquery.mask.min.js"></script>
<? if (@$site_set['swiper'] == true): ?> <script src="/assets/pl/swiper-bundle.min.js"></script> <? endif ?>
<? if (@$site_set['plyr'] == true): ?> <script src="/assets/pl/plyr.polyfilled.js"></script> <? endif ?>
<? if (@$site_set['aos'] == true): ?> <script src="/assets/pl/aos.js"></script> <? endif ?>
<? if (@$site_set['autosize'] == true): ?> <script src="/assets/pl/autosize.min.js"></script> <? endif ?>
<script src="/assets/js/fun.js?v=<?=$ver?>.<?=@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/js/fun.js')?>"></script>

