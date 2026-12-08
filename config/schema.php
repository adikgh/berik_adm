<?php
	// Кесте/баған бар ма деген тексерулердің кэші (2026-12-09).
	// SHOW TABLES / SHOW COLUMNS әр сұрауда 5–45 мс алады және кесте құлпын (metadata lock) күтеді:
	// бэкап не ауыр ALTER кезінде бүкіл бет тұрып қалатын. Енді жауап файлда сақталады (5 минут),
	// ал база бәрібір нақты mysqli_result қайтарады (жеңіл SELECT), сондықтан шақыратын код өзгермейді.
	// Жоқ (теріс) жауап файлға сақталмайды: әр сұрауда бір рет қайта тексеріледі (ALTER-ден кейін бірден көрінеді).
	// sch::q("SHOW COLUMNS FROM `t` LIKE 'c'") — db::query орнына; sch::col('t', 'c'), sch::tb('t') — true/false.
	class sch {
		const TTL = 300;
		private static $d = null;      // ['t' => [time, [кестелер]], 'c' => [кесте => [time, [жолдар]]]]
		private static $fresh = [];    // осы сұрауда базадан қайта оқылғандар
		private static $dirty = false;
		private static $file = null;

		private static function path() {
			if (self::$file !== null) return self::$file;
			self::$file = '';
			$dir = dirname(__DIR__).'/cache';
			if (!is_dir($dir)) {
				if (!@mkdir($dir, 0755)) return '';
				@file_put_contents($dir.'/.htaccess', "Require all denied\nDeny from all\n");
				@file_put_contents($dir.'/index.html', '');
			}
			if (!is_writable($dir)) return '';
			return self::$file = $dir.'/schema_'.md5(db::$host.'|'.db::$name).'.json';
		}

		private static function load() {
			if (self::$d !== null) return;
			self::$d = ['t' => null, 'c' => []];
			$f = self::path();
			if ($f && is_file($f)) {
				$j = json_decode((string)@file_get_contents($f), true);
				if (is_array($j)) self::$d = $j + self::$d;
			}
			register_shutdown_function([__CLASS__, 'save']);
		}

		public static function save() {
			if (!self::$dirty || !($f = self::path())) return;
			$tmp = $f.'.'.getmypid().'.tmp';
			if (@file_put_contents($tmp, json_encode(self::$d, JSON_UNESCAPED_UNICODE)) !== false) @rename($tmp, $f);
			else @unlink($tmp);
			self::$dirty = false;
		}

		// Базадан кестелер тізімін қайта оқу
		private static function read_tables() {
			$q = db::query("SHOW TABLES");
			if (!$q) return false;
			$a = [];
			while ($r = mysqli_fetch_row($q)) $a[] = $r[0];
			self::$d['t'] = [time(), $a];
			self::$fresh['#t'] = 1;
			self::$dirty = true;
			return true;
		}

		// Базадан бағандарды қайта оқу (кесте жоқ болса false)
		private static function read_cols($t) {
			try { $q = db::query("SHOW COLUMNS FROM `$t`"); } catch (Throwable $e) { $q = false; }
			if (!$q) { unset(self::$d['c'][$t]); self::$fresh[$t] = 1; return false; }
			$a = [];
			while ($r = mysqli_fetch_assoc($q)) $a[] = $r;
			self::$d['c'][$t] = [time(), $a];
			self::$fresh[$t] = 1;
			self::$dirty = true;
			return true;
		}

		// LIKE үлгісі → regex (% және _)
		private static function like($p) {
			return '/^'.str_replace(['%', '_'], ['.*', '.'], preg_quote($p, '/')).'$/i';
		}

		// Кестелер: үлгіге сәйкес аттар
		private static function tables_like($p) {
			self::load();
			$re = self::like($p);
			for ($i = 0; $i < 2; $i++) {
				$t = self::$d['t'];
				$old = !$t || $t[0] < time() - self::TTL;
				if ($old && empty(self::$fresh['#t'])) { if (!self::read_tables()) return null; continue; }
				$m = $t ? preg_grep($re, $t[1]) : [];
				if ($m || !empty(self::$fresh['#t'])) return array_values($m);
				if (!self::read_tables()) return null; // жоқ: бір рет базадан тексереміз
			}
			return null;
		}

		// Бағандар: үлгіге сәйкес жолдар ($p = null — бәрі). Кесте жоқ болса null.
		private static function cols_like($t, $p = null) {
			self::load();
			$re = $p === null ? null : self::like($p);
			for ($i = 0; $i < 2; $i++) {
				$c = isset(self::$d['c'][$t]) ? self::$d['c'][$t] : null;
				$old = !$c || $c[0] < time() - self::TTL;
				if ($old && empty(self::$fresh[$t])) { if (!self::read_cols($t)) return null; continue; }
				if (!$c) return null;
				if ($re === null) return $c[1];
				$m = [];
				foreach ($c[1] as $r) if (preg_match($re, $r['Field'])) $m[] = $r;
				if ($m || !empty(self::$fresh[$t])) return $m;
				if (!self::read_cols($t)) return null;
			}
			return null;
		}

		public static function tb($t) { $m = self::tables_like($t); return !empty($m); }
		public static function col($t, $c) { $m = self::cols_like(str_replace('`', '', $t), $c); return !empty($m); }

		// db::query("SHOW ...") орнына. Танылмаған сұрау — өзгеріссіз базаға.
		public static function q($sql) {
			$s = trim($sql);
			if (preg_match("/^show\s+tables\s+like\s+'([^'\\\\]*)'$/i", $s, $m)) {
				$rows = self::tables_like($m[1]);
				if ($rows === null) return db::query($sql);
				$sel = [];
				foreach ($rows as $n) $sel[] = "select '".mysqli_real_escape_string(db::$connect, $n)."' as `Tables`";
				return db::query($sel ? implode(' union all ', $sel) : "select 1 as `Tables` from dual where 0");
			}
			if (preg_match("/^show\s+columns\s+from\s+`?(\w+)`?(?:\s+like\s+'([^'\\\\]*)')?$/i", $s, $m)) {
				$rows = self::cols_like($m[1], isset($m[2]) ? $m[2] : null);
				if ($rows === null) return db::query($sql); // кесте жоқ: бұрынғыдай (қате/false)
				$sel = [];
				foreach ($rows as $r) {
					$v = [];
					foreach (['Field', 'Type', 'Null', 'Key', 'Default', 'Extra'] as $k) {
						$x = isset($r[$k]) ? $r[$k] : null;
						$v[] = ($x === null ? 'null' : "'".mysqli_real_escape_string(db::$connect, (string)$x)."'")." as `$k`";
					}
					$sel[] = 'select '.implode(', ', $v);
				}
				return db::query($sel ? implode(' union all ', $sel) : "select null as `Field`, null as `Type`, null as `Null`, null as `Key`, null as `Default`, null as `Extra` from dual where 0");
			}
			return db::query($sql);
		}

		// Ауыр фондық жұмысты сирету: $sec секундта бір рет true (барлық сұраныс пен адам үшін ортақ, файл арқылы).
		// Кэш папкасы жазылмаса — сессия бойынша.
		public static function every($key, $sec) {
			$key = preg_replace('/[^a-z0-9_]/i', '_', $key);
			$f = self::path();
			if (!$f) {
				if (session_status() != PHP_SESSION_ACTIVE) return true;
				if (isset($_SESSION['ev_'.$key]) && $_SESSION['ev_'.$key] > time() - $sec) return false;
				$_SESSION['ev_'.$key] = time();
				return true;
			}
			$f = dirname($f).'/ev_'.$key;
			if (is_file($f) && @filemtime($f) > time() - $sec) return false;
			@touch($f);
			return true;
		}

		// ALTER/CREATE-тен кейін бірден жаңарту (міндетті емес: теріс жауап бәрібір қайта тексеріледі)
		public static function reset($t = null) {
			self::load();
			if ($t === null) self::$d = ['t' => null, 'c' => []];
			else { unset(self::$d['c'][$t]); self::$d['t'] = null; }
			self::$fresh = [];
			self::$dirty = true;
		}
	}
