<?
	// Себес ▸ сақталған нұсқалар (2026-12-21, user: «проект сияқты сақталсын»).
	// «Сақтау» басылған сәттегі бүкіл бет (План және Факт) company_cost_snap-қа жазылады; бет ашылғанда соңғы сақталғаны көрінеді,
	// одан кейінгі өзгерістер оған кірмейді. «Live» — қазіргі деректер (бұрынғы бет), сол жерде «Жаңа нұсқа сақтау».
	// HTML gzcompress-пен сақталады (z = 1), zlib жоқ серверде қалай болса солай (z = 0).
	class c2snap {
		const T = 'company_cost_snap';

		public static function ready() { return sch::tb(self::T); }

		public static function ensure() {
			if (self::ready()) return true;
			db::query("CREATE TABLE IF NOT EXISTS `".self::T."` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`company_id` int(11) NOT NULL,
				`user_id` int(11) NOT NULL DEFAULT 0,
				`created_at` datetime NOT NULL,
				`z` tinyint(1) NOT NULL DEFAULT 0,
				`html_plan` mediumblob NULL,
				`html_fact` mediumblob NULL,
				PRIMARY KEY (`id`),
				KEY `company_id` (`company_id`, `id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT 'Себес бетінің сақталған нұсқалары'");
			sch::reset(self::T);
			return self::ready();
		}

		// тізім (жаңасы бірінші), html-сіз
		public static function all($cmp, $lim = 60) {
			$res = []; if (!self::ready()) return $res;
			$q = db::query("select id, created_at, user_id from `".self::T."` where company_id = '".(int)$cmp."' order by id desc limit ".(int)$lim);
			while ($q && $r = mysqli_fetch_assoc($q)) $res[] = ['id' => (int)$r['id'], 'at' => $r['created_at'], 'user' => (int)$r['user_id']];
			return $res;
		}

		// бір нұсқа (id 0 — соңғысы), $fact — Факт беті; html жоқ болса null
		public static function get($cmp, $id = 0, $fact = false) {
			if (!self::ready()) return null;
			$col = $fact ? 'html_fact' : 'html_plan';
			$q = db::query("select id, created_at, z, $col h from `".self::T."` where company_id = '".(int)$cmp."'".($id ? " and id = '".(int)$id."'" : '')." order by id desc limit 1");
			$r = $q ? mysqli_fetch_assoc($q) : null; if (!$r) return null;
			$h = $r['h'];
			if ($h !== null && $r['z']) $h = @gzuncompress($h);
			return ['id' => (int)$r['id'], 'at' => $r['created_at'], 'html' => $h === false ? null : $h];
		}

		// $id 0 — жаңа нұсқа, әйтпесе бар нұсқаның екінші бетін толтырады. Нұсқаның id-ін қайтарады.
		public static function save($cmp, $uid, $html, $fact = false, $id = 0) {
			if (!self::ensure()) return 0;
			$cmp = (int)$cmp; $col = $fact ? 'html_fact' : 'html_plan';
			$z = function_exists('gzcompress') ? 1 : 0;
			$v = mysqli_real_escape_string(db::$connect, $z ? gzcompress($html, 6) : $html);
			if ($id) {
				$ok = db::query("update `".self::T."` set $col = '$v' where id = '".(int)$id."' and company_id = '$cmp' and z = '$z'");
				return $ok ? (int)$id : 0;
			}
			$ok = db::query("insert into `".self::T."` (company_id, user_id, created_at, z, $col) values ('$cmp', '".(int)$uid."', '".date('Y-m-d H:i:s')."', '$z', '$v')");
			return $ok ? (int)mysqli_insert_id(db::$connect) : 0;
		}

		public static function del($cmp, $id) {
			if (!self::ready()) return false;
			return (bool)db::query("delete from `".self::T."` where id = '".(int)$id."' and company_id = '".(int)$cmp."'");
		}

		// сақталған беттегі План | Факт сілтемелері сол нұсқаға қарасын (сақтағанда Live-тікі болған)
		public static function links($html, $id) {
			return str_replace(['/products/cost2/?live=1&amp;f=1', '/products/cost2/?live=1&f=1', '/products/cost2/?live=1'], ['/products/cost2/?snap='.$id.'&amp;f=1', '/products/cost2/?snap='.$id.'&amp;f=1', '/products/cost2/?snap='.$id], $html);
		}
	}
