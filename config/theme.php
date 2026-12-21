<?php
// Админ темасы: қараңғы режим және қыс безендіруі (қар). Баптау базада sys_setting, dev ▸ Тема бетінен өзгертіледі.
//   adm_dark       1 = пайдаланушы қараңғы режимді қоса алады, 0 = тек жарық
//   adm_dark_def   light | dark | auto — пайдаланушы өзі таңдамаса
//   adm_snow       1 = қар жауады (әдепкі 1)
//   adm_snow_n     1 аз | 2 орташа | 3 көп
//   adm_snow_cap   1 = шапкадағы блоктардың үстінде қар қалпағы
//   adm_snow_pile      1 = қар футерге жиналады (әдепкі 1), adm_snow_pile_max ең биігі, экран биіктігінің %-ы (әдепкі 15)
//   adm_snow_kids      1 = жиналған қарда шана тепкен және аққала жасап жатқан балалар (әдепкі 1)
//   adm_snow_from, adm_snow_to   Y-m-d, бос болса шексіз (мысалы 2026-12-01 … 2027-02-28)
// Пайдаланушының өз таңдауы браузерде (localStorage bp_theme, bp_snow), базаға жазылмайды.
if (!function_exists('adm_theme')) {
	function adm_theme() {
		static $t = null;
		if ($t !== null) return $t;
		require_once __DIR__ . '/sys_set.php';
		$def = sys_set('adm_dark_def', 'light');
		if (!in_array($def, ['light', 'dark', 'auto'], true)) $def = 'light';
		$snow = sys_set('adm_snow', '1') === '1';
		$today = date('Y-m-d');
		$from = sys_set('adm_snow_from'); $to = sys_set('adm_snow_to');
		if ($snow && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) && $today < $from) $snow = false;
		if ($snow && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) && $today > $to) $snow = false;
		$n = (int)sys_set('adm_snow_n', '2');
		$pm = (int)sys_set('adm_snow_pile_max', '15');
		return $t = [
			'dark' => sys_set('adm_dark', '1') !== '0',
			'def' => $def,
			'snow' => $snow,
			'snow_n' => $n >= 1 && $n <= 3 ? $n : 2,
			'pile' => $snow && sys_set('adm_snow_pile', '1') !== '0',
			'pile_max' => $pm >= 3 && $pm <= 30 ? $pm : 15,
			'kids' => $snow && sys_set('adm_snow_kids', '1') !== '0',
			'snow_cap' => $snow && sys_set('adm_snow_cap', '0') === '1', // әдепкі өшірулі (user 2026-12-21: ұнамады)
		];
	}
}
