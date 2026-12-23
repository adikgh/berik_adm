<!DOCTYPE html>
<html lang="<?=$lang?>" id="html" class="html">
<head>

	<? include "head.php"; ?>

</head>
<body id="body" class="body">
	<?=(!empty($user_id) && class_exists('plan', false)) ? plan::banner() : ''?>
	
	<? if (!empty($user_id) && is_array(@$user)) { require_once $_SERVER['DOCUMENT_ROOT'].'/acc/ava_lib.php'; $user = ava::gift($user); } // аватары мен фоны жоқ адамға бір рет кездейсоғы ?>
	<? include "menu.php"; ?>

	<!-- body start -->
	<div class="app <?=(@$_SESSION['ubd_menu'] == true?'app2':'')?>">