<?php
// Дауысты мәтінге айналдыру. Claude API дауыс қабылдамайды, ал iPhone-ның өз диктанты қазақша білмейді,
// сондықтан браузер жазып алған дыбыс Google Gemini-ге жіберіледі (қазақша мен орысша аралас сөйлегенді де түсінеді).
// Кілті базада: sys_setting gemini_key (aistudio.google.com ▸ Get API key), моделі gemini_model. Кілт жоқ болса, дауыс батырмасы
// браузердің өз танығышымен істейді (Android, компьютердегі Chrome), iPhone-да шықпайды.
require_once __DIR__.'/sys_set.php';
require_once __DIR__.'/claude.php';

class speech {
	public static $err = '';
	public static function ready() { return sys_set('gemini_key') !== ''; }

	// $bytes — дыбыс файлы, $mime — audio/webm, audio/mp4, audio/ogg, audio/wav... Қайтарады: мәтін, қате болса ''
	public static function text($bytes, $mime, $hint = '') {
		self::$err = '';
		if (!self::ready()) { self::$err = 'Дауыс қосылмаған'; return ''; }
		$mime = strtolower(trim(explode(';', (string)$mime)[0]));
		$mime = ['video/webm' => 'audio/webm', 'video/mp4' => 'audio/m4a', 'audio/mp4' => 'audio/m4a', 'audio/x-m4a' => 'audio/m4a', 'audio/x-wav' => 'audio/wav', 'application/ogg' => 'audio/ogg'][$mime] ?? $mime;
		if (!preg_match('~^audio/(webm|m4a|ogg|wav|aac|mpeg|mp3|flac|opus)$~', $mime)) { self::$err = 'Дыбыс форматы танылмады'; return ''; }
		if (strlen($bytes) > 12 * 1024 * 1024) { self::$err = 'Дауыс тым ұзын'; return ''; }
		$model = preg_replace('~[^a-z0-9.\-]~', '', sys_set('gemini_model', 'gemini-3.5-flash-lite'));
		claude::unlock();
		$ch = curl_init(defined('SPEECH_URL') ? SPEECH_URL : 'https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent'); // SPEECH_URL тек тест үшін
		curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 15,
			CURLOPT_HTTPHEADER => ['content-type: application/json', 'x-goog-api-key: '.sys_set('gemini_key')],
			CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [
				['text' => 'Дыбыстағы сөзді дәл сол күйінде мәтінге айналдыр. Адам қазақша, орысша не екеуін араластырып сөйлейді. Сандарды цифрмен жаз (екі мың бес жүз = 2500). Түсіндірме қоспа, аударма жасама. Сөз естілмесе, бос жауап қайтар.'.($hint !== '' ? ' '.$hint : '')],
				['inlineData' => ['mimeType' => $mime, 'data' => base64_encode($bytes)]],
			]]]], JSON_UNESCAPED_UNICODE)]);
		$res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $ce = curl_error($ch); curl_close($ch);
		$j = $res === false ? null : json_decode($res, true);
		if ($code != 200 || !is_array($j)) {
			error_log('speech '.$code.': '.($ce ?: ($j['error']['message'] ?? substr((string)$res, 0, 300))));
			self::$err = [400 => 'Дауыс кілті не дыбысы қате', 401 => 'Дауыс кілті қате', 403 => 'Дауыс кілті қате', 429 => 'Сұрау көп, сәлден соң қайталаңыз'][$code] ?? 'Дауыс танылмады, қайта көріңіз';
			return '';
		}
		$u = $j['usageMetadata'] ?? [];
		$f = claude::$feature; claude::$feature = 'speech';
		claude::log($model, ['input_tokens' => (int)($u['promptTokenCount'] ?? 0), 'output_tokens' => (int)($u['candidatesTokenCount'] ?? 0) + (int)($u['thoughtsTokenCount'] ?? 0)]);
		claude::$feature = $f;
		$t = ''; foreach ($j['candidates'][0]['content']['parts'] ?? [] as $p) if (empty($p['thought'])) $t .= $p['text'] ?? '';
		$t = trim($t);
		if ($t === '') self::$err = 'Сөз естілмеді, қайта айтып көріңіз';
		return mb_substr($t, 0, 1000);
	}
}
