<? include "../config/core.php";

	// Жүйеге кіру (company_staff) — тек басшылық (1 құрушы, 2 директор). Жалақы бөлігі (company_staff_pay_tpl) — Басқарушыдан (3) басқасы.
	$can_edit = in_array(@$user_right['positions_id'], [1, 2]);
	$can_zp = @$user_right['positions_id'] != 3;
	if (!$user_id || !$company || (!$can_edit && !(isset($_GET['wsave']) || isset($_GET['warh'])) ) || !$can_zp) { echo 'error'; exit(); }

	include_once __DIR__."/lib.php";
	if (zpay::shift_can($company, $user_id, @$user_right['positions_id']) !== true) { echo 'error'; exit(); } // тек Бастық (user 2026-12-20)

	// Мамандар тізімі (шаблоннан, user 2026-12-21): аты, түрі (ОПиУ жолы), Сменада ма, архив. Өшірілмейді, тек архив.
	if (isset($_GET['roles'])) {
		mysqli_report(MYSQLI_REPORT_OFF);
		$cmp = (int)$company; zpay::roles($cmp); zpay::tpl_table(); $now = date('Y-m-d H:i:s');
		$a = (string)@$_POST['a']; $id = intval(@$_POST['id']);
		$nm = mb_substr(zpay::clean_name(@$_POST['name']), 0, 60);
		$rk = (string)@$_POST['rk']; if (!array_key_exists($rk, zpay::$rk_types)) $rk = '';
		$sh = !empty($_POST['shift']) ? 1 : 0;
		$sys = ['st_admin' => 3, 'st_oper' => 5, 'st_kitchen' => 9, 'st_tech' => 5, 'st_agency' => 7, '' => 6][$rk];
		if (isset(zpay::$sys_names[intval(@$_POST['sys'])])) $sys = intval($_POST['sys']); // қай жүйеге кіреді — Мамандарда таңдалады
		$ic = ['st_admin' => 'fa-user-cog', 'st_oper' => 'fa-cash-register', 'st_kitchen' => 'fa-hat-chef', 'st_tech' => 'fa-broom', 'st_agency' => 'fa-bullhorn', '' => 'fa-user'][$rk];
		$row = $id ? mysqli_fetch_assoc(db::query("select * from company_staff_role where id = '$id' and company_id = '$cmp'")) : null;
		$en = mysqli_real_escape_string(db::$connect, $nm);
		if ($a == 'add') {
			if ($nm === '') { echo 'name'; exit(); }
			if (mysqli_fetch_row(db::query("select id from company_staff_role where company_id = '$cmp' and name = '$en' limit 1"))) { echo 'dup'; exit(); }
			$mx = mysqli_fetch_row(db::query("select max(sort) from company_staff_role where company_id = '$cmp'"));
			db::query("insert into company_staff_role (company_id, k, name, rk, sys, shift, icon, sort, upd_dt) values ('$cmp', 'tmp_".mt_rand(100000, 999999)."', '$en', '$rk', '$sys', '$sh', '$ic', '".((int)$mx[0] + 1)."', '$now')");
			$nid = (int)mysqli_insert_id(db::$connect);
			$k = 'c_'.implode('', array_map(function ($d) { return chr(97 + (int)$d); }, str_split((string)$nid))); // кілтте тек әріп: c_bcd
			db::query("update company_staff_role set k = '$k' where id = '$nid'");
			echo 'yes'; exit();
		}
		if (!$row) { echo 'error'; exit(); }
		if ($a == 'save') {
			if ($nm === '') { echo 'name'; exit(); }
			db::query("update company_staff_role set name = '$en', rk = '$rk', sys = '$sys', shift = '$sh', upd_dt = '$now' where id = '$id'");
			// түрі өзгерсе, жұмысшылардың ОПиУ жолы да ауысады (жаңа жазбалар үшін)
			if ($rk !== $row['rk']) db::query("update company_staff_pay_tpl set row_key = '".($rk ?: $row['k'])."', zp = ".($rk === '' ? 0 : 'zp')." where company_id = '$cmp' and pos = '".$row['k']."'");
			echo 'yes'; exit();
		}
		if ($a == 'arh') {
			$v = !empty($_POST['v']) ? 1 : 0;
			if ($v) {
				$n = mysqli_fetch_row(db::query("select count(*) from company_staff_pay_tpl where company_id = '$cmp' and pos = '".$row['k']."' and arh = 0"));
				if ((int)$n[0] > 0) { echo 'used:'.(int)$n[0]; exit(); }
			}
			db::query("update company_staff_role set arh = '$v', upd_dt = '$now' where id = '$id'");
			echo 'yes'; exit();
		}
		if ($a == 'sort') {
			$d = intval(@$_POST['d']) < 0 ? -1 : 1; $all = [];
			$q = db::query("select id from company_staff_role where company_id = '$cmp' and arh = 0 order by sort asc, id asc");
			while ($q && $r = mysqli_fetch_row($q)) $all[] = (int)$r[0];
			$i = array_search($id, $all, true);
			if ($i !== false && isset($all[$i + $d])) { $t = $all[$i + $d]; $all[$i + $d] = $id; $all[$i] = $t; }
			foreach ($all as $j => $rid) db::query("update company_staff_role set sort = '$j' where id = '$rid'");
			echo 'yes'; exit();
		}
		echo 'error'; exit();
	}

	function tm_esc($v) { return mysqli_real_escape_string(db::$connect, trim(strip_tags($v))); }

	// адамның компаниялардағы орны. here — осы компаниядағы лауазымы, other — басқа компанияда жұмыс істейді,
	// lead — басқа компаниядағы лауазымы: мұнда да тек сол лауазыммен қосылады (лауазым өзгермейді).
	// Басқа лауазым керек болса, алдымен ол компания бұл кісіні өз тізімінен шығарады.
	function tm_other($uid, $company) {
		$r = ['here' => 0, 'other' => 0, 'lead' => 0];
		$rank = [2, 3, 7, 8, 5, 9, 10, 6, 4]; // бірнеше компанияда әртүрлі болса — ең жоғарысы
		$q = db::query("select company_id, positions_id, archive from company_staff where user_id = '".(int)$uid."'");
		while ($s = mysqli_fetch_assoc($q)) {
			$p = (int)$s['positions_id'];
			if ($s['company_id'] == $company) { $r['here'] = $p ?: -1; continue; }
			if (!$s['company_id'] || $s['archive'] || $p == 1) continue; // Создатель мен архивтегілер есепке алынбайды
			$r['other'] = 1;
			$i = array_search($p, $rank);
			if ($i !== false && (!$r['lead'] || $i < array_search($r['lead'], $rank))) $r['lead'] = $p;
		}
		return $r;
	}


	// нөмір бойынша базадағы адамды табу (қосу формасы үшін)
	if (isset($_GET['find'])) {
		header('Content-Type: application/json; charset=utf-8');
		$phone = substr(preg_replace('/\D/', '', (string)@$_POST['phone']), -10);
		if (strlen($phone) < 10) { echo '{}'; exit(); }
		$u = mysqli_fetch_assoc(db::query("select id, name, surname from user where phone = '$phone' limit 1"));
		if (!$u) { echo '{}'; exit(); }
		$o = tm_other($u['id'], $company);
		echo json_encode([
			'name' => $u['name'], 'surname' => (string)$u['surname'],
			'staff' => $o['here'] ? 'here' : ($o['lead'] ? 'lead' : ($o['other'] ? 'other' : '')),
			'pos' => $o['here'] ? max(0, $o['here']) : $o['lead'],
		], JSON_UNESCAPED_UNICODE);
		exit();
	}


	// Жүйеге кіретін жұмысшыны қосу / өзгерту (company_staff + user). Қайтарады: ['yes', staff_id, user_id] не [қате коды]
	function tm_staff_save($P) {
		global $company, $user_right, $user_id;
		$staff_id = intval(@$P['id']);
		$name = tm_esc(@$P['name']);
		$surname = tm_esc(@$P['surname']);
		$phone = substr(preg_replace('/\D/', '', (string)@$P['phone']), -10);
		$pos = intval(@$P['pos']);
		$branch_id = intval(@$P['branch']);
		$code = preg_replace('/\D/', '', @$P['code']);
		$pass = trim((string)@$P['pass']); // шеттегі бос орын алынады (көшіргенде қосылып кетеді), қалған таңбалар сол күйінде
		if ($name == '') return ['name'];
		if (strlen($phone) < 10) return ['phone'];
		if ($pos < 2 || !mysqli_num_rows(db::query("select id from company_staff_positions where id = '$pos'"))) return ['pos'];
		if ($code != '' && strlen($code) != 4) return ['code'];
		// точка тек өз компаниясынікі болсын, әйтпесе NULL (барлық точка)
		if ($branch_id && !mysqli_num_rows(db::query("select id from company_branch where id = '$branch_id' and company_id = '$company'"))) $branch_id = 0;
		$br = $branch_id ? "'$branch_id'" : "NULL";
		$set_code = $code != '' ? ", `code` = '$code'" : "";
		$set_pass = $pass !== '' ? ", `password` = '".pass_sql($pass)."'" : "";

		if ($staff_id) {
			// өзгерту: тек өз компаниясындағы жұмысшы
			$st = mysqli_fetch_assoc(db::query("select * from company_staff where id = '$staff_id' and company_id = '$company' and positions_id != 1"));
			if (!$st) return ['error'];
			$uid = $st['user_id'];
			$o = tm_other($uid, $company);
			if ($o['lead'] && $pos != $o['lead']) return ['pos_lock'];
			// басқа компанияда да жұмыс істейтін адамның, не басқа директордың аккаунтын (аты, нөмірі, құпиясөзі) өзгертпейміз
			$lock = $o['other'] || ($st['positions_id'] == 2 && @$user_right['positions_id'] != 1 && $uid != $user_id);
			if ($lock && $pass !== '') return ['pass_lock'];
			if (!$lock) {
				$other = mysqli_fetch_assoc(db::query("select id from user where phone = '$phone' and id != '$uid' limit 1"));
				if ($other) return ['phone_busy'];
				// right = 1 болмаса, пароль дұрыс болса да кіргізбейді (auth_user_by_phone)
				if (!db::query("UPDATE `user` SET `name` = '$name', `surname` = '$surname', `phone` = '$phone', `right` = 1 $set_pass, `upd_dt` = '".date('Y-m-d H:i:s')."' WHERE id = '$uid'")) return ['error'];
				if ($pass !== '') foreach (['admin', 'dist', 'ktch'] as $s) rl_clear('pass|'.$s.'|'.$phone); // бұрынғы қате әрекеттер жаңа парольге кедергі болмасын
			}
			// POS коды company_staff кестесінде
			$upd = db::query("UPDATE `company_staff` SET `positions_id` = '$pos', `branch_id` = $br $set_code WHERE id = '$staff_id'");
			return $upd ? ['yes', $staff_id, (int)$uid] : ['error'];
		}

		// жаңа: нөмір базада бар болса, сол адамды қосамыз
		$u = mysqli_fetch_assoc(db::query("select * from user where phone = '$phone' limit 1"));
		if ($u) {
			$uid = $u['id'];
			$o = tm_other($uid, $company);
			if ($o['other'] && $pass !== '') return ['pass_lock']; // аккаунты ортақ: пароль өзгермейді, үнсіз қалдырмаймыз
			// осы компанияда архивте тұрса — қайта қосылады (адам өшірілмейді, тек архивке түседі)
			$arc = mysqli_fetch_assoc(db::query("select id from company_staff where user_id = '$uid' and company_id = '$company' and archive = 1 and positions_id != 1 limit 1"));
			if ($arc) {
				if ($o['lead'] && $pos != $o['lead']) return ['pos_lock'];
				if (!$o['other']) db::query("UPDATE `user` SET `name` = '$name', `surname` = '$surname' $set_pass WHERE id = '$uid'");
				db::query("UPDATE `company_staff` SET `archive` = 0, `positions_id` = '$pos', `branch_id` = $br $set_code WHERE id = '".(int)$arc['id']."'");
				return ['yes', (int)$arc['id'], (int)$uid];
			}
			if ($o['here']) return ['already'];
			if ($o['other'] && !$o['lead']) return ['other_company'];
			if ($o['lead'] && $pos != $o['lead']) return ['pos_lock'];
			// басқа компаниядағы басшы: аккаунты сол күйі қалады, тек осы компанияға жол қосылады
			if (!$o['other']) db::query("UPDATE `user` SET `name` = '$name', `surname` = '$surname', `right` = 1 $set_pass WHERE id = '$uid'");
		} else {
			$uid = (mysqli_fetch_assoc(db::query("SELECT max(id) m FROM `user`")))['m'] + 1;
			$ins = db::query("INSERT INTO `user` (`id`, `name`, `surname`, `phone`, `password`, `right`) VALUES ('$uid', '$name', '$surname', '$phone', ".($pass !== '' ? "'".pass_sql($pass)."'" : "NULL").", 1)");
			if (!$ins) return ['error'];
		}
		if ($code == '') $code = rand(1000, 9999);
		$sid = (mysqli_fetch_assoc(db::query("SELECT max(id) m FROM `company_staff`")))['m'] + 1;
		$ins = db::query("INSERT INTO `company_staff` (`id`, `user_id`, `positions_id`, `code`, `company_id`, `branch_id`) VALUES ('$sid', '$uid', '$pos', '$code', '$company', $br)");
		return $ins ? ['yes', $sid, (int)$uid] : ['error'];
	}
	if (isset($_GET['save'])) { $r = tm_staff_save($_POST); echo $r[0]; exit(); }




	// тізімнен шығару: тек компаниямен байланысы алынады, адамның аккаунты өшпейді
	if (isset($_GET['remove'])) {
		$staff_id = intval(@$_POST['id']);
		$st = mysqli_fetch_assoc(db::query("select * from company_staff where id = '$staff_id' and company_id = '$company' and positions_id != 1"));
		if (!$st) { echo 'error'; exit(); }
		if ($st['user_id'] == $user_id) { echo 'self'; exit(); }
		$del = db::query("UPDATE `company_staff` SET `archive` = 1 WHERE id = '$staff_id'"); // өшірмейміз, тек архив
		echo $del ? 'yes' : 'error';
		exit();
	}


	// Бір тізім (2026-12-20): жұмысшы = жалақы тізіміндегі жол (company_staff_pay_tpl), қаласа жүйеге кіреді (company_staff).
	// wsave — поп-ап: аты, лауазымы, ставкасы, ЗП учет; басшылыққа — жүйеге кіру (телефон, рөл, точка, PIN, құпиясөз).
	if (isset($_GET['wsave']) || isset($_GET['warh'])) {
		include_once __DIR__."/lib.php";
		mysqli_report(MYSQLI_REPORT_OFF);
		zpay::table(); zpay::tpl_table(); zpay::payout_table();
		$cmp = (int)$company; $now = date('Y-m-d H:i:s');
		$e = function ($v) { return mysqli_real_escape_string(db::$connect, $v); };
		$tid = intval(@$_POST['tid']); $sid = intval(@$_POST['sid']);
		$tpl = $tid ? mysqli_fetch_assoc(db::query("select * from company_staff_pay_tpl where id = '$tid' and company_id = '$cmp'")) : null;
		$st = $sid ? mysqli_fetch_assoc(db::query("select * from company_staff where id = '$sid' and company_id = '$cmp' and positions_id != 1")) : null;
		if (($tid && !$tpl) || ($sid && !$st)) { echo 'error'; exit(); }
		// жүйеден шығару — өшірмейміз, тек архив (company_staff.archive = 1; user өзгермейді). Өзін шығара алмайды
		$unstaff = function () use ($st, $user_id) {
			if (!$st) return 'yes';
			if ($st['user_id'] == $user_id) return 'self';
			return db::query("UPDATE `company_staff` SET `archive` = 1 WHERE id = '".(int)$st['id']."'") ? 'yes' : 'error';
		};

		// Архив (user: «удалит керек емес, тек архив»): жалақы жолы arh = 1, жүйеге кіруі де архивке; user_id сақталады — қайтарғанда бәрі оралады
		if (isset($_GET['warh'])) {
			if (!empty($_POST['back'])) {
				if (!$tpl) { echo 'error'; exit(); }
				db::query("update company_staff_pay_tpl set arh = 0, upd_dt = '$now' where id = '$tid'");
				if ($can_edit && $tpl['user_id']) db::query("update company_staff set archive = 0 where user_id = '".(int)$tpl['user_id']."' and company_id = '$cmp' and positions_id != 1");
				echo 'yes'; exit();
			}
			if ($st) { if (!$can_edit) { echo 'error'; exit(); } $r = $unstaff(); if ($r != 'yes') { echo $r; exit(); } }
			if ($tpl) db::query("update company_staff_pay_tpl set arh = 1".($st ? ", user_id = '".(int)$st['user_id']."'" : '').", upd_dt = '$now' where id = '$tid'");
			elseif ($st) { // жалақы жолы жоқ жүйе адамы: архивте көріну үшін жол жасалады
				$u = mysqli_fetch_assoc(db::query("select name, surname from user where id = '".(int)$st['user_id']."'"));
				$k = zpay::db_pos($st['positions_id']);
				db::query("insert into company_staff_pay_tpl (company_id, user_id, name, pos, row_key, fmt, amount, zp, sort, arh, upd_dt) values ('$cmp', '".(int)$st['user_id']."', '".$e(zpay::clean_name($u['name'].' '.$u['surname']))."', '$k', '".(zpay::pos_rk($k) ?: $k)."', 'd', 0, 0, 0, 1, '$now')");
			}
			echo 'yes'; exit();
		}

		$wpos = zpay::w_pos();
		$nm = zpay::clean_name(@$_POST['name']); $sur = zpay::clean_name(@$_POST['surname']);
		$k = (string)@$_POST['k'];
		if ($nm === '') { echo 'name'; exit(); }
		if (!isset($wpos[$k])) { echo 'pos'; exit(); }
		$full = zpay::clean_name($nm.' '.$sur);
		if (mysqli_num_rows(db::query("select id from company_staff_pay_tpl where company_id = '$cmp' and name = '".$e($full)."' and id != '$tid'"))) { echo 'dup'; exit(); }
		$uid = $tpl && $tpl['user_id'] ? (int)$tpl['user_id'] : ($st ? (int)$st['user_id'] : 0);
		if ($can_edit) {
			if (!empty($_POST['acc'])) {
				$r = tm_staff_save(['id' => $sid, 'name' => $nm, 'surname' => $sur, 'phone' => @$_POST['phone'], 'pos' => intval(@$_POST['dbpos']) ?: zpay::pos_db($k),
					'branch' => @$_POST['branch'], 'code' => @$_POST['code'], 'pass' => @$_POST['pass']]);
				if ($r[0] != 'yes') { echo $r[0]; exit(); }
				$uid = (int)$r[2];
				// «Шеф-повар» белгісі: тек Поварда (config/qa.php)
				qa_chef_col();
				db::query("update company_staff set chef = IF(positions_id = 9, '".(!empty($_POST['chef']) ? 1 : 0)."', 0) where id = '".(int)$r[1]."' and company_id = '$cmp'");
			} elseif ($st) {
				$r = $unstaff(); if ($r != 'yes') { echo $r; exit(); }
				$uid = 0;
			}
		}
		$f = (string)@$_POST['fmt']; if (!isset(zpay::$fmts[$f])) $f = 'd';
		$a = max(0, (int)round((float)str_replace([' ', ','], ['', '.'], (string)@$_POST['amount'])));
		$zp = !empty($_POST['zp']) && zpay::pos_rk($k) !== '' ? 1 : 0;
		$rk = zpay::pos_rk($k) ?: $k;
		$u_sql = $uid ? "'$uid'" : 'NULL';
		if ($tpl) {
			db::query("update company_staff_pay_tpl set name = '".$e($full)."', user_id = $u_sql, pos = '$k', row_key = '$rk', fmt = '$f', amount = '$a', zp = '$zp', upd_dt = '$now' where id = '$tid'");
			if ($tpl['name'] !== $full) { // жалақы мен берілгендер тарихы жаңа атқа көшеді
				db::query("update company_staff_pay set name = '".$e($full)."' where company_id = '$cmp' and name = '".$e($tpl['name'])."'");
				db::query("update company_staff_payout set name = '".$e($full)."' where company_id = '$cmp' and name = '".$e($tpl['name'])."'");
				if (sch::tb('company_staff_adj')) db::query("update company_staff_adj set name = '".$e($full)."' where company_id = '$cmp' and name = '".$e($tpl['name'])."'");
				if (sch::tb('company_staff_shift')) db::query("update ignore company_staff_shift set name = '".$e($full)."' where company_id = '$cmp' and name = '".$e($tpl['name'])."'");
			}
		} else {
			$srt = (int)@mysqli_fetch_row(db::query("select IFNULL(MAX(sort), -1) + 1 from company_staff_pay_tpl where company_id = '$cmp'"))[0];
			db::query("insert into company_staff_pay_tpl (company_id, user_id, name, pos, row_key, fmt, amount, zp, sort, upd_dt) values ('$cmp', $u_sql, '".$e($full)."', '$k', '$rk', '$f', '$a', '$zp', '$srt', '$now')");
		}
		echo 'yes'; exit();
	}
