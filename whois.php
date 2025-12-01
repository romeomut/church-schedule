<?php
// whois.php
// Просмотр расширенной статистики по visits.log

$logFile = __DIR__ . '/visits.log';

$visits = [];
$total  = 0;

if (file_exists($logFile)) {
    $fh = fopen($logFile, 'r');
    if ($fh) {
        while (($line = fgets($fh)) !== false) {
            $line = trim($line);
            if ($line === '') continue;

            // Новый формат:
            // 0 date
            // 1 ip
            // 2 countryCode
            // 3 countryName
            // 4 os
            // 5 deviceType
            // 6 browser
            // 7 page
            // 8 lang
            // 9 langs
            // 10 timezone
            // 11 screen
            // 12 window
            // 13 referrer+UA
            $parts = explode(';', $line);

            $date        = $parts[0] ?? '';
            $ip          = $parts[1] ?? 'UNKNOWN';

            $countryCode = $parts[2] ?? '';
            $countryName = $parts[3] ?? '';
            $os          = $parts[4] ?? '';
            $deviceType  = $parts[5] ?? '';
            $browser     = $parts[6] ?? '';
            $page        = $parts[7] ?? '';
            $lang        = $parts[8] ?? '';
            $langs       = $parts[9] ?? '';
            $timezone    = $parts[10] ?? '';
            $screen      = $parts[11] ?? '';
            $window      = $parts[12] ?? '';
            $meta        = $parts[13] ?? ''; // referrer + UA или просто UA в старых записях

            if (!isset($visits[$ip])) {
                $visits[$ip] = [
                    'count'     => 0,
                    'first'     => $date,
                    'last'      => $date,
                    'countries' => [],
                    'oses'      => [],
                    'devices'   => [],
                    'browsers'  => [],
                    'langs'     => [],
                    'timezones' => [],
                    'pages'     => [],
                    'screens'   => [],
                    'windows'   => [],
                ];
            }

            $v =& $visits[$ip];

            $v['count']++;
            $total++;

            if ($date < $v['first']) $v['first'] = $date;
            if ($date > $v['last'])  $v['last']  = $date;

            // Страна
            $countryKey = trim(($countryCode ? $countryCode . ' ' : '') . $countryName);
            if ($countryKey !== '') {
                if (!isset($v['countries'][$countryKey])) $v['countries'][$countryKey] = 0;
                $v['countries'][$countryKey]++;
            }

            // ОС
            if ($os !== '') {
                if (!isset($v['oses'][$os])) $v['oses'][$os] = 0;
                $v['oses'][$os]++;
            }

            // Тип устройства
            if ($deviceType !== '') {
                if (!isset($v['devices'][$deviceType])) $v['devices'][$deviceType] = 0;
                $v['devices'][$deviceType]++;
            }

            // Браузер
            if ($browser !== '') {
                if (!isset($v['browsers'][$browser])) $v['browsers'][$browser] = 0;
                $v['browsers'][$browser]++;
            }

            // Основной язык
            if ($lang !== '') {
                if (!isset($v['langs'][$lang])) $v['langs'][$lang] = 0;
                $v['langs'][$lang]++;
            }

            // Таймзона
            if ($timezone !== '') {
                if (!isset($v['timezones'][$timezone])) $v['timezones'][$timezone] = 0;
                $v['timezones'][$timezone]++;
            }

            // Страницы
            if ($page !== '') {
                if (!isset($v['pages'][$page])) $v['pages'][$page] = 0;
                $v['pages'][$page]++;
            }

            // Экраны
            if ($screen !== '') {
                if (!isset($v['screens'][$screen])) $v['screens'][$screen] = 0;
                $v['screens'][$screen]++;
            }

            // Окна
            if ($window !== '') {
                if (!isset($v['windows'][$window])) $v['windows'][$window] = 0;
                $v['windows'][$window]++;
            }
        }
        fclose($fh);
    }
}

/**
 * Взять топовые значения с их количеством и собрать строку
 */
function summarize(array $arr, int $limit = 3): string {
    if (empty($arr)) return '-';
    arsort($arr);
    $out = [];
    $i = 0;
    foreach ($arr as $k => $cnt) {
        $out[] = htmlspecialchars($k) . ' (' . $cnt . ')';
        $i++;
        if ($i >= $limit) break;
    }
    return implode(', ', $out);
}

// Переводим ассоциативный массив IP => данные в список и сортируем по количеству
$visitsList = [];
foreach ($visits as $ip => $data) {
    $data['ip'] = $ip;
    $visitsList[] = $data;
}

usort($visitsList, function($a, $b) {
    return $b['count'] <=> $a['count'];
});
?>
<!doctype html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <title>Статистика відвідувань сервісу</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" />
</head>
<body class="bg-light">
<div class="container py-4">
    <h1 class="mb-3">Статистика відвідувань сервісу</h1>

    <p class="mb-3">
        Всього записів: <strong><?= $total ?></strong><br>
        Унікальних IP: <strong><?= count($visitsList) ?></strong>
    </p>

    <?php if (!$total): ?>
        <div class="alert alert-info">Поки що немає жодного відвідування.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle">
                <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>IP</th>
                    <th>Країна</th>
                    <th>Відвідувань</th>
                    <th>Перше відвідування</th>
                    <th>Останнє відвідування</th>
                    <th>ОС / Пристрій</th>
                    <th>Браузер</th>
                    <th>Мови</th>
                    <th>Часові пояси</th>
                    <th>Сторінки</th>
                    <th>Екрани / Вікна</th>
                </tr>
                </thead>
                <tbody>
                <?php $i = 1; foreach ($visitsList as $row): ?>
                    <tr>
                        <td><?= $i++ ?></td>
                        <td><code><?= htmlspecialchars($row['ip']) ?></code></td>
                        <td><?= summarize($row['countries'], 3) ?></td>
                        <td><?= $row['count'] ?></td>
                        <td><?= htmlspecialchars($row['first']) ?></td>
                        <td><?= htmlspecialchars($row['last']) ?></td>
                        <td>
                            ОС: <?= summarize($row['oses'], 3) ?><br>
                            Пристрої: <?= summarize($row['devices'], 3) ?>
                        </td>
                        <td><?= summarize($row['browsers'], 3) ?></td>
                        <td><?= summarize($row['langs'], 3) ?></td>
                        <td><?= summarize($row['timezones'], 3) ?></td>
                        <td><?= summarize($row['pages'], 3) ?></td>
                        <td>
                            Екрани: <?= summarize($row['screens'], 2) ?><br>
                            Вікна: <?= summarize($row['windows'], 2) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
