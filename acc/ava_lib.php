<?php
// Профиль аватары мен фоны (2026-12-23). Базаға жаңа баған керек емес:
//  - сурет (өз фотосы не иконканың қозғалмайтын көрінісі) бұрынғыдай user.img-та: барлық тізімдер соны көрсетеді;
//  - иконканың өзі, бас киімі, көңіл күйі мен фоны assets/uploads/users/p<id>.json файлында.
class ava {

	const LIVE = ['moto','race','jeep','taxi','truck','tractor','train','heli','plane','ship','rocket','ufo','burger','pizza','doner','hotdog','sushi','fries','samsa','manty','baursak','ice','coffee','lemon','snow','star','cloud','flame','comet','planet','g_aq','g_cat','g_chef','g_cour','g_king','g_dj','g_ninja','g_astro','g_pirate','g_batyr','g_wizard','g_boss','aq','berik','kok','kulgin','alqyzyl','shabdaly','sary','tun','chef','bai','courier','king','dj','cool','bee','goal','batyr','mysyq','ninja'];
	const LOOK = ['tiger','owl','monkey','dog_a'];
	const FILM = ['lion','fox','panda','rabbit','chick','horse','unicorn'];
	const HAT = ['none','chef','cap','takiya','crown','beanie','bow','glasses','phones'];
	const MOOD = ['idle','happy','love','star','wow','think','ask','done','dance','dizzy','sleep'];
	const BG = ['lake','ridge','field','city','yurt','bloom','sea','cmoon','snow','space','earth','lamp'];

	public static function dir() { return $_SERVER['DOCUMENT_ROOT'].'/assets/uploads/users/'; }

	// Қазіргі таңдау: ['kind' => none|photo|live|look|film, 'id', 'hat', 'mood', 'bg' => ''|own|кілт, 'bgimg', 'img' => URL]
	public static function get($user) {
		$r = ['kind' => 'none', 'id' => '', 'hat' => 'none', 'mood' => 'idle', 'bg' => '', 'bgimg' => '', 'img' => ''];
		$f = basename((string)@$user['img']);
		if ($f !== '' && is_file(self::dir().$f)) { $r['kind'] = 'photo'; $r['img'] = '/assets/uploads/users/'.rawurlencode($f); }
		$j = @json_decode((string)@file_get_contents(self::dir().'p'.(int)@$user['id'].'.json'), true);
		if (!is_array($j)) return $r;
		$k = (string)@$j['kind'];
		// сурет басқа жерден ауысса (мысалы Раздача беті), ескі иконка көрсетілмейді
		if ($r['kind'] == 'photo' && @$j['img'] === $f && self::has($k, @$j['id'])) {
			$r['kind'] = $k; $r['id'] = $j['id'];
			if (in_array(@$j['hat'], self::HAT, true)) $r['hat'] = $j['hat'];
			if (in_array(@$j['mood'], self::MOOD, true)) $r['mood'] = $j['mood'];
		}
		$b = (string)@$j['bg'];
		if (in_array($b, self::BG, true)) $r['bg'] = $b;
		elseif ($b === 'own') { $bf = basename((string)@$j['bgimg']); if ($bf !== '' && is_file(self::dir().$bf)) { $r['bg'] = 'own'; $r['bgimg'] = '/assets/uploads/users/'.rawurlencode($bf); } }
		return $r;
	}

	// Аватары не фоны жоқ адамға кірген кезде бір рет кездейсоғы беріледі (user 2026-12-23), жетпегені ғана.
	// Адам өзі алып тастаса (json ішінде no = аватар, nobg = фон), енді берілмейді. Файлы жоғалған ескі фото да «жоқ» болып саналады
	private static function need($j, $img) {
		return [(string)$img === '' || !is_file(self::dir().basename((string)$img)) ? empty($j['no']) : false, (string)@$j['bg'] === '' && empty($j['nobg'])];
	}
	public static function gift($user) {
		$uid = (int)@$user['id']; $file = self::dir().'p'.$uid.'.json';
		if (!$uid || !array_key_exists('img', $user)) return $user;
		$read = function () use ($file) { $j = @json_decode((string)@file_get_contents($file), true); return is_array($j) ? $j : []; };
		if (self::need($read(), $user['img']) === [false, false]) return $user;
		$h = @fopen($file, 'c');
		if (!$h || !flock($h, LOCK_EX)) return $user; // қатар келген сұраулар бірін-бірі күтеді, екіншісі дайынын алады
		$j = $read(); $r = db::query("select img from user where id = '$uid'"); $u = $r ? mysqli_fetch_assoc($r) : null;
		if ($u) {
			$user['img'] = $old = $u['img'];
			list($a, $b) = self::need($j, $old);
			$j += ['kind' => '', 'id' => '', 'img' => (string)$old, 'hat' => 'none', 'mood' => 'idle', 'bg' => '', 'bgimg' => ''];
			if ($b) $j['bg'] = self::BG[array_rand(self::BG)];
			if ($a) {
				$l = array_merge(self::LIVE, self::LOOK, self::FILM); $id = $l[array_rand($l)];
				$n = 'u'.$uid.'_'.bin2hex(random_bytes(6)).'.jpg';
				if (@copy($_SERVER['DOCUMENT_ROOT'].'/assets/img/ava/still/'.$id.'.jpg', self::dir().$n)) {
					$st = mysqli_prepare(db::$connect, "UPDATE `user` SET img = ? WHERE id = ?");
					mysqli_stmt_bind_param($st, 'si', $n, $uid);
					if (mysqli_stmt_execute($st)) {
						$j['kind'] = in_array($id, self::LOOK, true) ? 'look' : (in_array($id, self::FILM, true) ? 'film' : 'live');
						$j['id'] = $id; $j['hat'] = 'none'; $j['mood'] = 'idle'; $j['img'] = $user['img'] = $n;
					} else self::drop($n, $uid);
				}
			}
			if ($a || $b) { ftruncate($h, 0); fwrite($h, json_encode($j)); fflush($h); }
		}
		flock($h, LOCK_UN); fclose($h);
		return $user;
	}

	public static function has($kind, $id) {
		$l = ['live' => self::LIVE, 'look' => self::LOOK, 'film' => self::FILM];
		return isset($l[$kind]) && in_array($id, $l[$kind], true);
	}

	// Жүктелген суретті тексеріп, JPG етіп сақтайды. Қайтарады: [файл аты, қате]
	public static function store($f, $uid, $w, $h, $tag = '') {
		if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return ['', 'file'];
		if ($f['size'] > 8 * 1024 * 1024) return ['', 'size'];
		$info = @getimagesize($f['tmp_name']);
		$types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
		if (!$info || !isset($types[$info[2]]) || min($info[0], $info[1]) < 50 || max($info[0], $info[1]) > 8000) return ['', 'type'];
		$name = 'u'.(int)$uid.'_'.$tag.bin2hex(random_bytes(6));
		if (!function_exists('imagecreatetruecolor')) {
			$name .= '.'.$types[$info[2]];
			return move_uploaded_file($f['tmp_name'], self::dir().$name) ? [$name, ''] : ['', 'save'];
		}
		$src = $info[2] == IMAGETYPE_JPEG ? @imagecreatefromjpeg($f['tmp_name']) : ($info[2] == IMAGETYPE_PNG ? @imagecreatefrompng($f['tmp_name']) : @imagecreatefromwebp($f['tmp_name']));
		if (!$src) return ['', 'type'];
		if ($info[2] == IMAGETYPE_JPEG && function_exists('exif_read_data')) { // телефон фотосының бұрылысы
			$o = (int)@exif_read_data($f['tmp_name'])['Orientation'];
			if ($o == 3) $src = imagerotate($src, 180, 0); elseif ($o == 6) $src = imagerotate($src, -90, 0); elseif ($o == 8) $src = imagerotate($src, 90, 0);
		}
		// ортасынан керекті пішінде қиып алу
		$sw = imagesx($src); $sh = imagesy($src); $k = min($sw / $w, $sh / $h); $cw = (int)round($w * $k); $ch = (int)round($h * $k);
		$dst = imagecreatetruecolor($w, $h);
		imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
		imagecopyresampled($dst, $src, 0, 0, (int)(($sw - $cw) / 2), (int)(($sh - $ch) / 2), $w, $h, $cw, $ch);
		$name .= '.jpg';
		return imagejpeg($dst, self::dir().$name, 86) ? [$name, ''] : ['', 'save'];
	}

	// Тек осы адам өзі жүктеген файл өшіріледі
	public static function drop($name, $uid) {
		$name = (string)$name;
		if (preg_match('/^u'.(int)$uid.'_(bg_)?[a-f0-9]{12}\.(jpg|png|webp)$/', $name) && is_file(self::dir().$name)) @unlink(self::dir().$name);
	}

	// Сақтау. $p: kind, id, hat, mood, bg; $files: img (фото не иконканың суреті), bgimg. Қайтарады: '' не қате коды
	public static function save($user, $p, $files) {
		$uid = (int)$user['id']; $file = self::dir().'p'.$uid.'.json';
		$j = @json_decode((string)@file_get_contents($file), true); if (!is_array($j)) $j = [];
		$kind = (string)@$p['kind']; $img = (string)@$user['img']; $oldimg = $img; $oldbg = (string)@$j['bgimg']; $bgimg = $oldbg;
		$icon = in_array($kind, ['live', 'look', 'film'], true);
		if ($icon && !self::has($kind, (string)@$p['id'])) return 'type';
		$bg = (string)@$p['bg'];
		if ($bg !== '' && $bg !== 'own' && !in_array($bg, self::BG, true)) return 'type';

		if ($kind === 'none') $img = '';
		elseif (!empty($files['img']['name'])) { list($n, $e) = self::store($files['img'], $uid, 400, 400); if ($e) return $e; $img = $n; }
		elseif ($icon) return 'file';
		if ($bg === 'own' && !empty($files['bgimg']['name'])) {
			list($n, $e) = self::store($files['bgimg'], $uid, 1100, 640, 'bg_');
			if ($e) { if ($img !== $oldimg) self::drop($img, $uid); return $e; }
			$bgimg = $n;
		} elseif ($bg !== 'own') $bgimg = '';

		$new = ['kind' => $icon ? $kind : '', 'id' => $icon ? (string)$p['id'] : '', 'img' => $img,
			'hat' => in_array(@$p['hat'], self::HAT, true) ? $p['hat'] : 'none', 'mood' => in_array(@$p['mood'], self::MOOD, true) ? $p['mood'] : 'idle',
			'bg' => $bg, 'bgimg' => $bgimg];
		// бұрын бар аватарды не фонды өзі алып тастады: gift() қайта бермейді
		if ($kind === 'none' && ($oldimg !== '' || !empty($j['no']))) $new['no'] = 1;
		if ($bg === '' && ((string)@$j['bg'] !== '' || !empty($j['nobg']))) $new['nobg'] = 1;
		if (@file_put_contents($file, json_encode($new), LOCK_EX) === false) { if ($img !== $oldimg) self::drop($img, $uid); if ($bgimg !== $oldbg) self::drop($bgimg, $uid); return 'save'; }
		if ($img !== $oldimg) {
			$st = mysqli_prepare(db::$connect, "UPDATE `user` SET img = ?, upd_dt = ? WHERE id = ?"); $dt = date('Y-m-d H:i:s');
			mysqli_stmt_bind_param($st, 'ssi', $img, $dt, $uid);
			if (!mysqli_stmt_execute($st)) { @file_put_contents($file, json_encode($j), LOCK_EX); self::drop($img, $uid); return 'save'; }
			self::drop($oldimg, $uid);
		}
		if ($bgimg !== $oldbg) self::drop($oldbg, $uid);
		return '';
	}
}
