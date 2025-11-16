# セットアップ手順

## 必要な環境

- PHP 7.4以上（SQLite3拡張が有効）
- ウェブサーバー（Apache、Nginxなど）
- または PHPが使えるレンタルサーバー

## インストール手順

### 1. ファイルのアップロード

以下のファイルをサーバーの任意のディレクトリにアップロードします：

```
komalog/
├── index.html
├── api.php
├── config.php
└── themes.css
```

例：`https://yourdomain.com/komalog/` にアクセスできるように配置

### 2. パーミッション設定

データベースファイル（worktime.db）が自動生成されるため、ディレクトリに書き込み権限が必要です。

```bash
chmod 755 /path/to/chimachima-time/
```

または、レンタルサーバーのファイルマネージャーで、ディレクトリのパーミッションを `755` に設定します。

### 3. 動作確認

ブラウザで `https://yourdomain.com/komalog/` にアクセスします。

初回アクセス時に、`worktime.db` ファイルが自動的に作成されます。

### 4. テーマ設定（オプション）

デフォルトテーマを変更したい場合は、`config.php` の以下の部分を編集します：

```php
'default_theme' => 'milktea',  // 'milktea', 'greyge', 'natural', 'mocha' から選択
```

ユーザーは画面右上の歯車アイコンから個別にテーマを変更することもできます。

### 5. 完了

「開始」ボタンを押して作業時間の記録を開始できます！

## トラブルシューティング

### データベースが作成されない

**症状**: セッションを開始しても記録されない

**確認事項**:
1. ディレクトリの書き込み権限を確認
2. PHPのエラーログを確認
3. ブラウザの開発者ツールでネットワークエラーを確認

**解決方法**:
```bash
# ディレクトリに書き込み権限を付与
chmod 755 /path/to/chimachima-time/
```

### SQLite3拡張が見つからない

**症状**: "Class 'SQLite3' not found" エラー

**解決方法**:
1. レンタルサーバーのPHP設定を確認
2. php.iniで `extension=sqlite3` が有効か確認
3. サーバー管理者に問い合わせ

### CORS エラーが出る

**症状**: ブラウザのコンソールに "CORS policy" エラー

**解決方法**:
api.php に以下を追加（すでに含まれています）:
```php
header('Access-Control-Allow-Origin: *');
```

## ローカル開発環境

### PHPビルトインサーバーで動作確認

```bash
cd /path/to/komalog/
php -S localhost:8000
```

ブラウザで `http://localhost:8000/` にアクセス

### XAMPPを使用する場合

1. XAMPPをインストール
2. `htdocs/komalog/` にファイルを配置
3. Apache起動
4. `http://localhost/komalog/` にアクセス

## セキュリティ強化（オプション）

### 1. パスワード保護

api.phpの冒頭に以下を追加：

```php
// 簡易認証
session_start();
if (!isset($_SESSION['authenticated'])) {
    if (!isset($_POST['password']) || $_POST['password'] !== 'your_password') {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
    $_SESSION['authenticated'] = true;
}
```

### 2. .htaccess でディレクトリ保護

```apache
AuthType Basic
AuthName "Restricted Area"
AuthUserFile /path/to/.htpasswd
Require valid-user
```

### 3. HTTPS化

レンタルサーバーのSSL証明書を有効にすることを推奨します。

## バックアップ

定期的に `worktime.db` ファイルをバックアップしてください。

```bash
# 手動バックアップ
cp worktime.db worktime.db.backup-$(date +%Y%m%d)
```

## アップデート

新しいバージョンがリリースされた場合：

1. `worktime.db` をバックアップ
2. `index.html` と `api.php` を新しいバージョンに置き換え
3. データベースはそのまま使用可能

## 削除（アンインストール）

以下のファイルを削除：
- index.html
- api.php  
- worktime.db（データも削除される）
