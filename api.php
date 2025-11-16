<?php
/**
 * コマログ - バックエンドAPI
 * 
 * RESTful APIとして設計されたバックエンド
 * SQLite3を使用してデータを永続化
 */

// エラー表示（本番環境では無効化すること）
// error_reporting(E_ALL);
// ini_set('display_errors', 1);

// CORSヘッダー設定
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

// プリフライトリクエスト対応
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// 設定ファイルの読み込み
$config = require_once __DIR__ . '/config.php';

// データベースファイルパス
define('DB_PATH', $config['db_path']);

/**
 * データベース接続を取得
 * 
 * @return SQLite3 データベース接続
 */
function getDatabase() {
    try {
        $db = new SQLite3(DB_PATH);
        $db->busyTimeout(5000); // ロック時の待機時間
        
        // 初回起動時にテーブルを作成
        initializeDatabase($db);
        
        return $db;
    } catch (Exception $e) {
        sendError('データベース接続エラー: ' . $e->getMessage(), 500);
    }
}

/**
 * データベースを初期化（テーブル作成）
 * 
 * @param SQLite3 $db データベース接続
 */
function initializeDatabase($db) {
    $sql = <<<SQL
    CREATE TABLE IF NOT EXISTS sessions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        date TEXT NOT NULL,
        start_time TEXT NOT NULL,
        end_time TEXT,
        duration INTEGER,
        memo TEXT,
        created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
    );
    
    CREATE INDEX IF NOT EXISTS idx_date ON sessions(date);
    SQL;
    
    $db->exec($sql);
    
    // 既存のテーブルにmemoカラムが存在しない場合は追加（マイグレーション）
    try {
        $result = $db->query("PRAGMA table_info(sessions)");
        $columns = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $columns[] = $row['name'];
        }
        
        if (!in_array('memo', $columns)) {
            $db->exec("ALTER TABLE sessions ADD COLUMN memo TEXT");
        }
    } catch (Exception $e) {
        // カラムが既に存在する場合は何もしない
    }
}

/**
 * エラーレスポンスを送信して終了
 * 
 * @param string $message エラーメッセージ
 * @param int $code HTTPステータスコード
 */
function sendError($message, $code = 400) {
    http_response_code($code);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * 成功レスポンスを送信して終了
 * 
 * @param array $data レスポンスデータ
 */
function sendSuccess($data) {
    http_response_code(200);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * セッション開始処理
 */
function startSession() {
    $db = getDatabase();
    
    $date = date('Y-m-d');
    $start_time = date('c'); // ISO 8601形式
    
    $stmt = $db->prepare('INSERT INTO sessions (date, start_time) VALUES (:date, :start_time)');
    $stmt->bindValue(':date', $date, SQLITE3_TEXT);
    $stmt->bindValue(':start_time', $start_time, SQLITE3_TEXT);
    
    if ($stmt->execute()) {
        $session_id = $db->lastInsertRowID();
        sendSuccess([
            'success' => true,
            'session_id' => $session_id,
            'date' => $date,
            'start_time' => $start_time
        ]);
    } else {
        sendError('セッションの開始に失敗しました', 500);
    }
}

/**
 * セッション停止処理
 */
function stopSession() {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['session_id'])) {
        sendError('session_idが必要です');
    }
    
    $session_id = intval($input['session_id']);
    $db = getDatabase();
    
    // セッション情報を取得
    $stmt = $db->prepare('SELECT start_time FROM sessions WHERE id = :id AND end_time IS NULL');
    $stmt->bindValue(':id', $session_id, SQLITE3_INTEGER);
    $result = $stmt->execute();
    $session = $result->fetchArray(SQLITE3_ASSOC);
    
    if (!$session) {
        sendError('セッションが見つからないか、既に停止されています', 404);
    }
    
    $end_time = date('c');
    $start_timestamp = strtotime($session['start_time']);
    $end_timestamp = strtotime($end_time);
    $duration = $end_timestamp - $start_timestamp;
    
    // セッションを更新
    $stmt = $db->prepare('UPDATE sessions SET end_time = :end_time, duration = :duration WHERE id = :id');
    $stmt->bindValue(':end_time', $end_time, SQLITE3_TEXT);
    $stmt->bindValue(':duration', $duration, SQLITE3_INTEGER);
    $stmt->bindValue(':id', $session_id, SQLITE3_INTEGER);
    
    if ($stmt->execute()) {
        sendSuccess([
            'success' => true,
            'duration' => $duration,
            'end_time' => $end_time
        ]);
    } else {
        sendError('セッションの停止に失敗しました', 500);
    }
}

/**
 * セッション一覧取得
 */
function getSessions() {
    // 日数制限（デフォルト30日）
    $days = isset($_GET['days']) ? intval($_GET['days']) : 30;
    if ($days < 1) $days = 1;
    if ($days > 365) $days = 365;
    
    $db = getDatabase();
    
    // 指定日数分のセッションを取得
    $stmt = $db->prepare('
        SELECT * FROM sessions 
        WHERE end_time IS NOT NULL 
        AND date >= date("now", "-" || :days || " days")
        ORDER BY date DESC, start_time DESC
    ');
    $stmt->bindValue(':days', $days, SQLITE3_INTEGER);
    $result = $stmt->execute();
    
    $sessions = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        // 時刻表示用に整形
        $start_dt = new DateTime($row['start_time']);
        $end_dt = new DateTime($row['end_time']);
        
        $row['start_time_str'] = $start_dt->format('H:i');
        $row['end_time_str'] = $end_dt->format('H:i');
        
        $sessions[] = $row;
    }
    
    sendSuccess(['sessions' => $sessions]);
}

/**
 * セッション削除
 */
function deleteSession() {
    if (!isset($_GET['id'])) {
        sendError('idパラメータが必要です');
    }
    
    $id = intval($_GET['id']);
    $db = getDatabase();
    
    $stmt = $db->prepare('DELETE FROM sessions WHERE id = :id');
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    
    if ($stmt->execute()) {
        sendSuccess(['success' => true]);
    } else {
        sendError('セッションの削除に失敗しました', 500);
    }
}

/**
 * 利用可能な日付リスト取得
 */
function getAvailableDates() {
    $db = getDatabase();
    
    $result = $db->query('SELECT DISTINCT date FROM sessions WHERE end_time IS NOT NULL ORDER BY date DESC');
    
    $dates = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $dates[] = $row['date'];
    }
    
    sendSuccess(['dates' => $dates]);
}

/**
 * 進行中のセッションを取得
 */
function getActiveSession() {
    $db = getDatabase();
    
    $result = $db->query('SELECT * FROM sessions WHERE end_time IS NULL ORDER BY id DESC LIMIT 1');
    $session = $result->fetchArray(SQLITE3_ASSOC);
    
    if ($session) {
        $start_dt = new DateTime($session['start_time']);
        $session['start_time_str'] = $start_dt->format('H:i:s');
        sendSuccess(['active_session' => $session]);
    } else {
        sendSuccess(['active_session' => null]);
    }
}

/**
 * アプリケーション設定を取得
 */
function getConfig() {
    global $config;
    
    // クライアントに公開する設定のみを返す
    $publicConfig = [
        'app_name' => $config['app_name'],
        'app_version' => $config['app_version'],
        'default_theme' => $config['default_theme'],
        'timezone' => $config['timezone'],
        'week_start_day' => $config['week_start_day'],
        'features' => $config['features'],
        'ui' => $config['ui'],
    ];
    
    sendSuccess(['config' => $publicConfig]);
}

/**
 * セッションのメモを更新
 */
function updateMemo() {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['session_id'])) {
        sendError('session_idが必要です');
    }
    
    $session_id = intval($input['session_id']);
    $memo = isset($input['memo']) ? trim($input['memo']) : '';
    
    // メモの長さを制限（500文字まで）
    if (mb_strlen($memo) > 500) {
        sendError('メモは500文字以内で入力してください');
    }
    
    $db = getDatabase();
    
    $stmt = $db->prepare('UPDATE sessions SET memo = :memo WHERE id = :id');
    $stmt->bindValue(':memo', $memo, SQLITE3_TEXT);
    $stmt->bindValue(':id', $session_id, SQLITE3_INTEGER);
    
    if ($stmt->execute()) {
        sendSuccess(['success' => true, 'memo' => $memo]);
    } else {
        sendError('メモの更新に失敗しました', 500);
    }
}

/**
 * セッションの時刻を更新
 */
function updateTime() {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['session_id']) || !isset($input['start_time']) || !isset($input['end_time'])) {
        sendError('session_id, start_time, end_timeが必要です');
    }
    
    $session_id = intval($input['session_id']);
    $start_time_str = $input['start_time'];
    $end_time_str = $input['end_time'];
    
    $db = getDatabase();
    
    // 既存のセッション情報を取得
    $stmt = $db->prepare('SELECT date, start_time, end_time FROM sessions WHERE id = :id');
    $stmt->bindValue(':id', $session_id, SQLITE3_INTEGER);
    $result = $stmt->execute();
    $session = $result->fetchArray(SQLITE3_ASSOC);
    
    if (!$session) {
        sendError('セッションが見つかりません', 404);
    }
    
    // 時刻の検証（HH:MM形式）
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $start_time_str) || 
        !preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $end_time_str)) {
        sendError('時刻はHH:MM形式で入力してください');
    }
    
    // 既存の日付を使用して新しいISO 8601形式の日時を作成
    $date = $session['date'];
    $start_time_iso = $date . 'T' . $start_time_str . ':00+09:00';
    $end_time_iso = $date . 'T' . $end_time_str . ':00+09:00';
    
    // 時刻の妥当性チェック（終了時刻 > 開始時刻）
    $start_timestamp = strtotime($start_time_iso);
    $end_timestamp = strtotime($end_time_iso);
    
    if ($end_timestamp <= $start_timestamp) {
        sendError('終了時刻は開始時刻より後である必要があります');
    }
    
    // 稼働時間を計算
    $duration = $end_timestamp - $start_timestamp;
    
    // セッションを更新
    $stmt = $db->prepare('UPDATE sessions SET start_time = :start_time, end_time = :end_time, duration = :duration WHERE id = :id');
    $stmt->bindValue(':start_time', $start_time_iso, SQLITE3_TEXT);
    $stmt->bindValue(':end_time', $end_time_iso, SQLITE3_TEXT);
    $stmt->bindValue(':duration', $duration, SQLITE3_INTEGER);
    $stmt->bindValue(':id', $session_id, SQLITE3_INTEGER);
    
    if ($stmt->execute()) {
        sendSuccess([
            'success' => true,
            'start_time' => $start_time_iso,
            'end_time' => $end_time_iso,
            'duration' => $duration
        ]);
    } else {
        sendError('時刻の更新に失敗しました', 500);
    }
}

/**
 * 新規セッションを作成（手動追加・複製用）
 */
function createSession() {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['date']) || !isset($input['start_time']) || !isset($input['end_time'])) {
        sendError('date, start_time, end_timeが必要です');
    }
    
    $date = $input['date'];
    $start_time_str = $input['start_time'];
    $end_time_str = $input['end_time'];
    $memo = isset($input['memo']) ? trim($input['memo']) : '';
    
    // 日付の検証（YYYY-MM-DD形式）
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        sendError('日付はYYYY-MM-DD形式で入力してください');
    }
    
    // 時刻の検証（HH:MM形式）
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $start_time_str) || 
        !preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $end_time_str)) {
        sendError('時刻はHH:MM形式で入力してください');
    }
    
    // メモの長さを制限（500文字まで）
    if (mb_strlen($memo) > 500) {
        sendError('メモは500文字以内で入力してください');
    }
    
    // ISO 8601形式の日時を作成
    $start_time_iso = $date . 'T' . $start_time_str . ':00+09:00';
    $end_time_iso = $date . 'T' . $end_time_str . ':00+09:00';
    
    // 時刻の妥当性チェック（終了時刻 > 開始時刻）
    $start_timestamp = strtotime($start_time_iso);
    $end_timestamp = strtotime($end_time_iso);
    
    if ($end_timestamp <= $start_timestamp) {
        sendError('終了時刻は開始時刻より後である必要があります');
    }
    
    // 稼働時間を計算
    $duration = $end_timestamp - $start_timestamp;
    
    $db = getDatabase();
    
    // セッションを作成
    $stmt = $db->prepare('INSERT INTO sessions (date, start_time, end_time, duration, memo) VALUES (:date, :start_time, :end_time, :duration, :memo)');
    $stmt->bindValue(':date', $date, SQLITE3_TEXT);
    $stmt->bindValue(':start_time', $start_time_iso, SQLITE3_TEXT);
    $stmt->bindValue(':end_time', $end_time_iso, SQLITE3_TEXT);
    $stmt->bindValue(':duration', $duration, SQLITE3_INTEGER);
    $stmt->bindValue(':memo', $memo, SQLITE3_TEXT);
    
    if ($stmt->execute()) {
        $session_id = $db->lastInsertRowID();
        sendSuccess([
            'success' => true,
            'session_id' => $session_id,
            'date' => $date,
            'start_time' => $start_time_iso,
            'end_time' => $end_time_iso,
            'duration' => $duration,
            'memo' => $memo
        ]);
    } else {
        sendError('セッションの作成に失敗しました', 500);
    }
}

// ルーティング
$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'start':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendError('POSTメソッドが必要です', 405);
            }
            startSession();
            break;
            
        case 'stop':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendError('POSTメソッドが必要です', 405);
            }
            stopSession();
            break;
            
        case 'sessions':
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                sendError('GETメソッドが必要です', 405);
            }
            getSessions();
            break;
            
        case 'delete':
            if ($_SERVER['REQUEST_METHOD'] !== 'DELETE' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendError('DELETEまたはPOSTメソッドが必要です', 405);
            }
            deleteSession();
            break;
            
        case 'dates':
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                sendError('GETメソッドが必要です', 405);
            }
            getAvailableDates();
            break;
            
        case 'active':
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                sendError('GETメソッドが必要です', 405);
            }
            getActiveSession();
            break;
            
        case 'config':
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                sendError('GETメソッドが必要です', 405);
            }
            getConfig();
            break;
            
        case 'update_memo':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendError('POSTメソッドが必要です', 405);
            }
            updateMemo();
            break;
            
        case 'update_time':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendError('POSTメソッドが必要です', 405);
            }
            updateTime();
            break;
            
        case 'create_session':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                sendError('POSTメソッドが必要です', 405);
            }
            createSession();
            break;
            
        default:
            sendError('actionパラメータが不正です');
    }
} catch (Exception $e) {
    sendError('サーバーエラー: ' . $e->getMessage(), 500);
}
