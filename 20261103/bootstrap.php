<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
$configFile = getenv('WHOLESALE_CONFIG') ?: dirname(__DIR__) . '/config.php';
$config = require is_file($configFile) ? $configFile : dirname(__DIR__) . '/config.example.php';
if (PHP_SAPI !== 'cli') {
    session_name($config['session_name']);
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) !== 'off', 'path' => '/']);
    session_start();
} else { $_SESSION = []; }
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');
set_exception_handler(function(Throwable $e): void {
    error_log((string)$e);
    if (PHP_SAPI === 'cli') { fwrite(STDERR, $e->getMessage() . PHP_EOL); exit(1); 
    http_response_code(500);}
    echo '<!doctype html><html lang="ja"><meta charset="utf-8"><title>処理エラー</title><h1>処理を完了できませんでした。</h1><p>DB接続設定・初期化状態とPHPエラーログを確認してください。</p></html>';
});
function db(): PDO {
    global $config;
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO("mysql:host={$config['db_host']};port={$config['db_port']};dbname={$config['db_name']};charset=utf8mb4", $config['db_user'], $config['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
        $pdo->exec("SET time_zone = '+09:00'");
    }
    return $pdo;
}
function query (string $sql, array $params = []): PDOStatement { $s = db()->prepare($sql); $s->execute($params); return $s; }
function rows(string $sql, array $params = []): array { return query($sql, $params)->fetchAll(); }
function row(string $sql, array $params = []): array { return query($sql, $params)->fetch() ?: []; }
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path): string { global $config; return rtrim($config['base_path'], '/') . '/' . ltrim($path, '/'); }
function redirect(string $path): void { header('Location: ' . url($path)); exit; }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrfInput(): string { return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">'; }
function checkCsrf(): void { if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('操作の有効期限が切れました。画面を再読み込みしてください。'); } }
function requireLogin(): void { if (empty($_SESSION['user'])) redirect('/app/login.php'); }
function flash(string $message, string $type = 'success'): void { $_SESSION['flash'] = [$message, $type]; }
function money($value): string { return '¥' . number_format((float)$value); }
function positiveInt($value, string $label, int $max = 1000000): int {
    $n = filter_var($value, FILTER_VALIDATE_INT);
    if ($n === false || $n < 1 || $n > $max) throw new DomainException($label . 'は1～' . $max . '以下の整数で入力してください。');
    return $n;
}
function validDate(string $date): string {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) throw new DomainException('日付が正しくありません。');
    return $date;
}
function badge(string $status): string {
    $labels = ['new'=>'未引当','allocated'=>'引当済','shipped'=>'出荷済','unbilled'=>'未請求','issued'=>'発行済','exported'=>'連携済','success'=>'正常終了','failed'=>'異常終了','open'=>'未対応','investigating'=>'調査中','resolved'=>'解決済'];
    return '<span class="badge ' . e($status) . '">' . e($labels[$status] ?? $status) . '</span>';
}
function actionForm(string $action, string $label, array $fields = [], string $class = 'primary'): string {
    $html = '<form method="post" class="inline">' . csrfInput() . '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($fields as $k => $v) $html .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $html . '<button class="' . e($class) . '">' . e($label) . '</button></form>';
    }
function pageStart(string $title, string $section): void {
    $nav = ['dashboard'=>['/app/dashboard.php','概要','01'], 'orders'=>['/orders/order_list.php','受注管理','02'],
    'stock'=>['/stock/stock_list.php','在庫一覧','03'], 'allocation'=>['/stock/allocation_status.php','引当状況','04'],
    'shipping'=>['shipping/shipment_list.php','出荷管理','05'], 'sales'=>['/sales/sale_list.php','売上管理','06'],
    'billing'=>['/billing/invoice_list.php','請求管理','07'], 'batch'=>['/batch/batch_history.php','バッチ履歴','08'],
    'incident'=>['/incident/incident_list.php','障害管理','09'],
    ];
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
        <title>' . e($title) . ' | MINATO Wholesale</title>
        <link rel="stylesheet" href="' . e(url('/assets/style.css')) . '">
        <script defer src="' . e(url('/assets/app.js')) . '"></script></head>
        <body><aside><a class="brand" href="' . e(url('/app/dashboard.php')) . '">
        <span class="brand-icon">M</span><span>MINATO<small>WHOLESALE SYSTEM</small></span></a>
        <div class="nav-caption">WORKSPACE</div><nav>';
            foreach ($nav as $key => [$path,$label,$num])
                echo '<a class="' . ($key === $section ? 'active' : '') . '" href="' . e(url($path)) . '"><span>' . $num . '</span>' . e($label) . '</a>';
                echo '</nav><div class="sidebar-bottom"><span class="live-dot"></span> 架空データ・デモ環境<br>
                <small>MINATO / Operations v1.0</small></div></aside>
                <main><header><div><span class="eyebrow">OPERATIONS / ' . strtoupper(e($section)) . '</span>
                <h1>' . e($title) . '</h1></div><div class="account"><span>' . e($_SESSION['user']['name']) . '<small>' .
                 date('Y.m.d') . '</small></span>'
                 . actionForm('logout','ログアウト',[],'text-button') . '</div></header>';
                    if (isset($_SESSION['flash'])) { [$m,$t] = $_SESSION['flash']; unset($_SESSION['flash']);
                        echo '<div role="status" class="notice ' . e($t) . '">' . e($m) . '</div>'; }
                        }
                    function pageEnd(): void { echo '<footer>MINATO Wholesale <span>架空の卸売業務システム</span></footer></main></body></html>'; }
                    function tableStart(array $headers): void { echo '<div class="table-wrap"<table><thead><tr>'; foreach
                    ($headers as $h) echo '<th>' . e($h) . '</th>'; echo '</tr></thead><tbody>'; }
                    function tableEnd(int $count, int $cols): void { if (!$count) echo '<tr><td colspan="' . $cols . '"
                    class="empty">該当するデータはありません。</td></tr>'; echo '</tbody></table></div>'; }