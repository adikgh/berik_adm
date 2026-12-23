<? if (!@$user_id) return; // Аккаунт поп-апы: мәзірдегі «Аккаунт» басқанда ашылады. Аты-жөні, аватар, фон, пароль
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	require_once $_SERVER['DOCUMENT_ROOT'].'/acc/ava_lib.php';
	$acp_ph = (string)@$user['phone'];
	$acp_ph = strlen($acp_ph) == 10 ? '8 ('.substr($acp_ph, 0, 3).') '.substr($acp_ph, 3, 3).'-'.substr($acp_ph, 6, 2).'-'.substr($acp_ph, 8, 2) : $acp_ph;
	$acp_v = 0; foreach (['js/account.js', 'js/ava/ava.js', 'js/ava/live.js', 'js/ava/bg.js', 'css/account.css'] as $acp_f) $acp_v = max($acp_v, (int)@filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/'.$acp_f));
	$acp_l = array_search(t::lang(), ['kz', 'ru', 'en', 'uz', 'ky']) ?: 0;
	$aw = function () use ($acp_l) { $a = func_get_args(); return htmlspecialchars($a[$acp_l], ENT_QUOTES); }; // kz, ru, en, uz, ky
	$acp_ini = htmlspecialchars(mb_strtoupper(mb_substr(trim((string)@$user['name']), 0, 1).mb_substr(trim((string)@$user['surname']), 0, 1)));
?>
<link rel="stylesheet" href="/assets/css/account.css?v=<?=$acp_v?>">
<div class="acp" data-csrf="<?=$_SESSION['csrf']?>" data-v="<?=$acp_v?>" data-ava="<?=htmlspecialchars(json_encode(ava::get($user)), ENT_QUOTES)?>" aria-hidden="true">
	<div class="acp_bg acp_x"></div>
	<div class="acp_c" role="dialog" aria-modal="true" aria-label="<?=$aw('Аккаунт', 'Аккаунт', 'Account', 'Akkaunt', 'Аккаунт')?>">
		<div class="acp_hero">
			<button type="button" class="acp_close acp_x" aria-label="<?=$aw('Жабу', 'Закрыть', 'Close', 'Yopish', 'Жабуу')?>"><i class="fal fa-times"></i></button>
			<button type="button" class="acp_face" data-t="ava" aria-label="<?=$aw('Аватарды өзгерту', 'Изменить аватар', 'Change avatar', 'Avatarni o‘zgartirish', 'Аватарды өзгөртүү')?>"><span class="avx" data-ini="<?=$acp_ini?>"></span><i class="far fa-camera"></i></button>
			<div class="acp_hd_t">
				<div class="acp_nm"><?=htmlspecialchars(trim(@$user['name'].' '.@$user['surname']))?></div>
				<? if (($acp_r = fun::pos_name(@$user_right['positions_id'])) !== ''): ?><span class="acc_hd_r"><?=$acp_r?></span><? endif ?>
				<span><?=htmlspecialchars($acp_ph)?></span>
			</div>
		</div>

		<div class="acp_b">
			<div class="acp_tabs">
				<button type="button" class="acp_tab acp_tab_act" data-t="prof"><?=$aw('Профиль', 'Профиль', 'Profile', 'Profil', 'Профиль')?></button>
				<button type="button" class="acp_tab" data-t="ava"><?=$aw('Аватар', 'Аватар', 'Avatar', 'Avatar', 'Аватар')?></button>
				<button type="button" class="acp_tab" data-t="bg"><?=$aw('Фон', 'Фон', 'Cover', 'Fon', 'Фон')?></button>
				<button type="button" class="acp_tab" data-t="pass"><?=$aw('Пароль', 'Пароль', 'Password', 'Parol', 'Сырсөз')?></button>
			</div>

			<form class="acp_f acp_prof" data-t="prof" autocomplete="off">
				<label><span><?=$aw('Аты', 'Имя', 'First name', 'Ismi', 'Аты')?></span><input type="text" name="name" maxlength="50" required value="<?=htmlspecialchars((string)@$user['name'])?>"></label>
				<label><span><?=$aw('Тегі', 'Фамилия', 'Last name', 'Familiyasi', 'Фамилиясы')?></span><input type="text" name="surname" maxlength="50" value="<?=htmlspecialchars((string)@$user['surname'])?>"></label>
				<label><span><?=$aw('Телефон (кіру логині)', 'Телефон (логин для входа)', 'Phone (your login)', 'Telefon (kirish logini)', 'Телефон (кирүү логини)')?></span><input type="text" value="<?=htmlspecialchars($acp_ph)?>" disabled></label>
				<button type="submit" class="acp_btn"><i class="fal fa-check"></i> <?=$aw('Сақтау', 'Сохранить', 'Save', 'Saqlash', 'Сактоо')?></button>
			</form>

			<div class="acp_f acp_ava dsp_n" data-t="ava">
				<div class="av_top">
					<label class="av_own" tabindex="0"><i class="fal fa-camera"></i><?=$aw('Өз фотом', 'Моё фото', 'My photo', 'O‘z rasmim', 'Өз сүрөтүм')?><input type="file" class="av_file" accept="image/jpeg,image/png,image/webp"></label>
					<button type="button" class="av_own av_none"><i class="fal fa-font"></i><?=$aw('Бас әріптер', 'Инициалы', 'Initials', 'Bosh harflar', 'Баш тамгалар')?></button>
				</div>
				<div class="av_chips">
					<button type="button" data-g="0"><?=$aw('Жануарлар', 'Животные', 'Animals', 'Hayvonlar', 'Жаныбарлар')?></button>
					<button type="button" data-g="1"><?=$aw('Көліктер', 'Транспорт', 'Vehicles', 'Transport', 'Унаалар')?></button>
					<button type="button" data-g="2"><?=$aw('Тағам', 'Еда', 'Food', 'Taomlar', 'Тамак')?></button>
					<button type="button" data-g="3"><?=$aw('Ғарыш', 'Космос', 'Space', 'Koinot', 'Космос')?></button>
					<button type="button" data-g="4"><?=$aw('Елестер', 'Призраки', 'Ghosts', 'Arvohlar', 'Элестер')?></button>
					<button type="button" data-g="5"><?=$aw('Кейіпкерлер', 'Герои', 'Characters', 'Qahramonlar', 'Каармандар')?></button>
				</div>
				<div class="av_g av_icons"></div>
				<div class="av_sec av_hats"><b><?=$aw('Бас киімі', 'Головной убор', 'Headwear', 'Bosh kiyimi', 'Баш кийими')?></b><div class="av_g"></div></div>
				<div class="av_sec av_moods"><b><?=$aw('Көңіл күйі', 'Настроение', 'Mood', 'Kayfiyati', 'Маанайы')?></b><div class="av_g"></div></div>
			</div>

			<div class="acp_f acp_cov dsp_n" data-t="bg">
				<div class="av_top">
					<label class="av_own" tabindex="0"><i class="fal fa-image"></i><?=$aw('Өз фотом', 'Моё фото', 'My photo', 'O‘z rasmim', 'Өз сүрөтүм')?><input type="file" class="bg_file" accept="image/jpeg,image/png,image/webp"></label>
					<button type="button" class="av_own bg_none"><i class="fal fa-ban"></i><?=$aw('Фонсыз', 'Без фона', 'No cover', 'Fonsiz', 'Фонсуз')?></button>
				</div>
				<div class="bg_g"></div>
			</div>

			<div class="av_save dsp_n"><button type="button" class="acp_btn"><i class="fal fa-check"></i> <?=$aw('Сақтау', 'Сохранить', 'Save', 'Saqlash', 'Сактоо')?></button></div>

			<form class="acp_f acp_pass dsp_n" data-t="pass" autocomplete="off">
				<label><span><?=$aw('Қазіргі пароль', 'Текущий пароль', 'Current password', 'Hozirgi parol', 'Азыркы сырсөз')?></span><div class="acp_pw"><input type="password" name="old" autocomplete="current-password" required><i class="far fa-eye-slash acp_eye"></i></div></label>
				<label><span><?=$aw('Жаңа пароль', 'Новый пароль', 'New password', 'Yangi parol', 'Жаңы сырсөз')?></span><div class="acp_pw"><input type="password" name="new" autocomplete="new-password" minlength="6" required><i class="far fa-eye-slash acp_eye"></i></div></label>
				<label><span><?=$aw('Жаңа парольді қайталаңыз', 'Повторите новый пароль', 'Repeat the new password', 'Yangi parolni takrorlang', 'Жаңы сырсөздү кайталаңыз')?></span><div class="acp_pw"><input type="password" name="new2" autocomplete="new-password" minlength="6" required><i class="far fa-eye-slash acp_eye"></i></div></label>
				<div class="acp_hint"><?=$aw('Кемінде 6 таңба. Басқа құрылғылардағы кіру өзі жабылады.', 'Не меньше 6 символов. На других устройствах вход закроется сам.', 'At least 6 characters. Other devices will be signed out.', 'Kamida 6 belgi. Boshqa qurilmalarda kirish yopiladi.', 'Кеминде 6 белги. Башка түзмөктөрдөгү кирүү жабылат.')?></div>
				<button type="submit" class="acp_btn"><i class="fal fa-key"></i> <?=$aw('Парольді ауыстыру', 'Сменить пароль', 'Change password', 'Parolni almashtirish', 'Сырсөздү алмаштыруу')?></button>
			</form>
		</div>
	</div>
</div>
<script src="/assets/js/account.js?v=<?=$acp_v?>" defer></script>
<script src="/assets/js/ava/ava.js?v=<?=$acp_v?>" defer></script>
