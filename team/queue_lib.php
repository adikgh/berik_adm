<?php
	// Курьер кезегі (user 2026-12-22): курьер «Келдім» басса кезекке тұрады, заказды алып жолға шықса кезектен шығады,
	// бәрін жеткізіп жұмыс орнына қайтса, кезектің соңына қосылады. Раздача заказды кімге беретінін өзі растайды, біріншісі ұсынылады.
	// Күйі тапсырыстардан есептеледі, бөлек сақталатыны тек кезекке тұрған уақыты: company_staff_att.q_dt.
	// Компания баптауында «Тек программа арқылы» (company.app_only) қосулы болса ғана істейді. Программа: api/, кестелер: team/att_lib.php.
	class cq {
		// Барлық курьер, кезек ретімен. st: queue кезекте | load заказ берілді, әлі шықпады | road жолда | back қайтып келе жатыр | none сменада емес
		public static function all($cmp, $from, $to) {
			$cmp = (int)$cmp; $o = []; $sh = []; $od = [];
			$q = db::query("select id, user_id, in_dt, q_dt from company_staff_att where company_id = '$cmp' and out_dt is null and in_dt > '".date('Y-m-d H:i:s', time() - att::OPEN_H * 3600)."' order by in_dt");
			while ($q && $r = mysqli_fetch_assoc($q)) $sh[(int)$r['user_id']] = $r;
			$q = db::query("select `сourier_id` u, sum(order_status in (1, 8, 2, 11)) w, sum(order_status = 3) r, sum(order_status in (4, 6)) d from retail_orders
				where company_id = '$cmp' and order_type = 1 and `сourier_id` > 0 and ins_dt >= '$from' and ins_dt < '$to' group by `сourier_id`");
			while ($q && $r = mysqli_fetch_assoc($q)) $od[(int)$r['u']] = [(int)$r['w'], (int)$r['r'], (int)$r['d']];
			$q = db::query("select distinct u.id, u.name, u.surname from company_staff s join user u on u.id = s.user_id where s.company_id = '$cmp' and s.positions_id = 6 and IFNULL(s.archive, 0) = 0");
			while ($q && $r = mysqli_fetch_assoc($q)) {
				$id = (int)$r['id']; $s = $sh[$id] ?? null; [$w, $rd, $dn] = $od[$id] ?? [0, 0, 0]; $qt = $s && $s['q_dt'] ? strtotime($s['q_dt']) : 0;
				// басқа жерден «Жолда» болып кетсе де (админ, касса) кезектен шығады
				if ($rd && $qt) { db::query("update company_staff_att set q_dt = NULL where id = '".(int)$s['id']."'"); $qt = 0; }
				$st = $rd ? 'road' : ($w ? 'load' : (!$s ? 'none' : ($qt ? 'queue' : 'back')));
				$o[] = ['id' => $id, 'name' => trim($r['name'].' '.$r['surname']), 'st' => $st, 'since' => $qt, 'n' => $w + $rd, 'done' => $dn, 'pos' => 0, 'on' => (bool)$s];
			}
			$ord = ['queue' => 0, 'load' => 1, 'back' => 2, 'road' => 3, 'none' => 4];
			usort($o, function ($a, $b) use ($ord) { return [$ord[$a['st']], $a['since'], $a['name']] <=> [$ord[$b['st']], $b['since'], $b['name']]; });
			$n = 0; foreach ($o as $k => $x) if ($x['st'] == 'queue') $o[$k]['pos'] = ++$n;
			return $o;
		}
		// Жұмыс орнында тұр: ашық сменасы бар, қолында заказ жоқ болса кезектің соңына тұрады. Кезекте тұрғаны орнын жоғалтпайды
		public static function join($cmp, $uid, $from, $to, $t = 0) {
			$cmp = (int)$cmp; $uid = (int)$uid;
			$s = att::open($cmp, $uid); if (!$s) return 'no_shift';
			$r = mysqli_fetch_row(db::query("select sum(order_status in (1, 8, 2, 11, 3)), max(if(order_status in (4, 6), upd_dt, null)) from retail_orders
				where company_id = '$cmp' and order_type = 1 and `сourier_id` = '$uid' and ins_dt >= '$from' and ins_dt < '$to'"));
			if ((int)$r[0]) return 'has_orders';
			// кейін жеткен оқиғаның өз уақыты алынады, бірақ соңғы тапсырудан ерте болмайды
			$t = max($t ?: time(), $r[1] ? strtotime($r[1]) : 0, strtotime($s['in_dt']));
			db::query("update company_staff_att set q_dt = '".date('Y-m-d H:i:s', min($t, time()))."' where id = '".(int)$s['id']."' and q_dt is null");
			return '';
		}
		public static function leave($cmp, $uid) { db::query("update company_staff_att set q_dt = NULL where company_id = '".(int)$cmp."' and user_id = '".(int)$uid."' and out_dt is null"); }
	}
