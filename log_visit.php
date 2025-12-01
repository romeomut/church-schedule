<?php
// log_visit.php
// Расширенный логгер посещений в файл visits.log

// Файл лога
$logFile = __DIR__ . '/visits.log';
// Файл кеша геолокации
$geoCacheFile = __DIR__ . '/geo_cache.json';

/**
 * Получить IP клиента с учётом возможных прокси
 */
function getClientIp(): string {
    $keys = [
        'HTTP_CF_CONNECTING_IP', // Cloudflare
        'HTTP_X_FORWARDED_FOR',
        'HTTP_CLIENT_IP',
        'REMOTE_ADDR',
    ];

    foreach ($keys as $key) {
        if (!empty($_SERVER[$key])) {
            $ipList = explode(',', $_SERVER[$key]);
            return trim($ipList[0]);
        }
    }
    return 'UNKNOWN';
}

/**
 * Простое определение ОС из User-Agent
 */
function detectOs(string $ua): string {
    $ua = strtolower($ua);

    if (strpos($ua, 'windows nt') !== false) return 'Windows';
    if (strpos($ua, 'mac os x') !== false || strpos($ua, 'macintosh') !== false) return 'macOS';
    if (strpos($ua, 'android') !== false) return 'Android';
    if (strpos($ua, 'iphone') !== false || strpos($ua, 'ipad') !== false || strpos($ua, 'ios') !== false) return 'iOS';
    if (strpos($ua, 'linux') !== false) return 'Linux';

    return 'Other';
}

/**
 * Тип устройства: desktop / mobile / tablet / other
 */
function detectDeviceType(string $ua): string {
    $ua = strtolower($ua);

    if (strpos($ua, 'ipad') !== false || strpos($ua, 'tablet') !== false) {
        return 'tablet';
    }

    if (
        strpos($ua, 'mobi') !== false ||
        strpos($ua, 'iphone') !== false ||
        strpos($ua, 'android') !== false
    ) {
        return 'mobile';
    }

    if (
        strpos($ua, 'windows') !== false ||
        strpos($ua, 'macintosh') !== false ||
        strpos($ua, 'x11') !== false
    ) {
        return 'desktop';
    }

    return 'other';
}

/**
 * Определение браузера по User-Agent
 */
function detectBrowser(string $ua): string {
    $ua = strtolower($ua);

    if (strpos($ua, 'edg/') !== false || strpos($ua, 'edge') !== false) return 'Edge';
    if (strpos($ua, 'opr/') !== false || strpos($ua, 'opera') !== false) return 'Opera';
    if (strpos($ua, 'chrome') !== false && strpos($ua, 'chromium') === false && strpos($ua, 'edg/') === false) return 'Chrome';
    if (strpos($ua, 'firefox') !== false) return 'Firefox';
    if (strpos($ua, 'safari') !== false && strpos($ua, 'chrome') === false) return 'Safari';

    return 'Other';
}

/**
 * Простейший чек: приватный/локальный IP
 */
function isPrivateIp(string $ip): bool {
    if ($ip === 'UNKNOWN') return true;

    if (
        $ip === '127.0.0.1' ||
        strpos($ip, '10.') === 0 ||
        strpos($ip, '192.168.') === 0 ||
        strpos($ip, '172.16.') === 0 ||
        strpos($ip, '172.17.') === 0 ||
        strpos($ip, '172.18.') === 0 ||
        strpos($ip, '172.19.') === 0 ||
        strpos($ip, '172.20.') === 0 ||
        strpos($ip, '172.21.') === 0 ||
        strpos($ip, '172.22.') === 0 ||
        strpos($ip, '172.23.') === 0 ||
        strpos($ip, '172.24.') === 0 ||
        strpos($ip, '172.25.') === 0 ||
        strpos($ip, '172.26.') === 0 ||
        strpos($ip, '172.27.') === 0 ||
        strpos($ip, '172.28.') === 0 ||
        strpos($ip, '172.29.') === 0 ||
        strpos($ip, '172.30.') === 0 ||
        strpos($ip, '172.31.') === 0
    ) {
        return true;
    }

    return false;
}

/**
 * Загрузить кеш геолокации IP
 */
function loadGeoCache(string $file): array {
    if (!file_exists($file)) return [];
    $json = file_get_contents($file);
    if (!$json) return [];
    $data = json_decode($json, true);
    return is_array($data) ? $data : [];
}

/**
 * Сохранить кеш геолокации
 */
function saveGeoCache(string $file, array $cache): void {
    file_put_contents($file, json_encode($cache, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/**
 * Получить страну по IP с кешем.
 * Используем бесплатный сервис ip-api.com (можно заменить на любой другой).
 */
function getCountryByIp(string $ip, string $cacheFile): array {
    // Для локальных IP не дергаем внешние сервисы
    if (isPrivateIp($ip)) {
        return ['code' => 'LOCAL', 'name' => 'Local network'];
    }

    $cache = loadGeoCache($cacheFile);
    if (isset($cache[$ip]) && is_array($cache[$ip])) {
        return $cache[$ip];
    }

    $code = '';
    $name = '';

    // Тихо пытаемся получить гео-инфо
    $url = 'http://ip-api.com/json/' . urlencode($ip) . '?fields=status,country,countryCode';
    $context = stream_context_create([
        'http' => [
            'timeout' => 1.5, // не зависать
        ]
    ]);

    $resp = @file_get_contents($url, false, $context);
    if ($resp !== false) {
        $data = json_decode($resp, true);
        if (is_array($data) && ($data['status'] ?? '') === 'success') {
            $code = $data['countryCode'] ?? '';
            $name = $data['country'] ?? '';
        }
    }

    if ($code === '' && $name === '') {
        $code = '??';
        $name = 'Unknown';
    }

    $cache[$ip] = ['code' => $code, 'name' => $name];
    saveGeoCache($cacheFile, $cache);

    return $cache[$ip];
}

// ==== Основная логика ====

$ip  = getClientIp();
$ua  = $_SERVER['HTTP_USER_AGENT'] ?? '';

// тело запроса от фронта
$rawBody = file_get_contents('php://input');
$data = json_decode($rawBody, true);
if (!is_array($data)) $data = [];

$page      = $data['page']      ?? '';
$lang      = $data['language']  ?? '';
$langsArr  = $data['languages'] ?? [];
$timezone  = $data['timezone']  ?? '';
$screenW   = $data['screen']['width']  ?? '';
$screenH   = $data['screen']['height'] ?? '';
$winW      = $data['window']['innerWidth']  ?? '';
$winH      = $data['window']['innerHeight'] ?? '';
$referrer  = $data['referrer'] ?? '';

$langs     = is_array($langsArr) ? implode('|', $langsArr) : '';

if (!$ua) {
    // если по какой-то причине PHP не увидел UA, берём из тела
    if (!empty($data['userAgent'])) {
        $ua = $data['userAgent'];
    }
}

$os         = detectOs($ua);
$deviceType = detectDeviceType($ua);
$browser    = detectBrowser($ua);

$country = getCountryByIp($ip, $geoCacheFile);
$countryCode = $country['code'] ?? '';
$countryName = $country['name'] ?? '';

$now = date('Y-m-d H:i:s');

// Компактные строки для размеров
$screenStr = ($screenW && $screenH) ? "{$screenW}x{$screenH}" : '';
$windowStr = ($winW && $winH) ? "{$winW}x{$winH}" : '';

// Чистим от переводов строки и точек с запятой, чтобы не ломать формат
$clean = function($s) {
    $s = str_replace(["\n", "\r"], ' ', (string)$s);
    $s = str_replace(';', ' ', $s);
    return trim($s);
};

$line = sprintf(
    "%s;%s;%s;%s;%s;%s;%s;%s;%s;%s;%s;%s;%s;%s\n",
    $now,
    $clean($ip),
    $clean($countryCode),
    $clean($countryName),
    $clean($os),
    $clean($deviceType),
    $clean($browser),
    $clean($page),
    $clean($lang),
    $clean($langs),
    $clean($timezone),
    $clean($screenStr),
    $clean($windowStr),
    $clean($referrer . ' | UA: ' . $ua)
);

// Пишем в файл
file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);

// Ответ фронтенду
header('Content-Type: text/plain; charset=utf-8');
echo "ok";
