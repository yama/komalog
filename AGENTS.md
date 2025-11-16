# AGENTS.md - AI開発エージェント向けドキュメント

このドキュメントは、Claude CodeやCursorなどのAI開発エージェントがこのプロジェクトを理解し、効果的に開発を支援するためのガイドです。

## プロジェクト概要

**プロジェクト名**: コマログ (Komalog)  
**目的**: リモートワーカー向けの細切れ作業時間記録・管理システム  
**技術**: PHP + SQLite + バニラJS（フレームワークなし）  
**設計思想**: シンプル、軽量、拡張可能

## アーキテクチャ

### システム構成

```
┌─────────────┐
│   Browser   │
│ (index.html)│
│ + themes.css│
└──────┬──────┘
       │ AJAX (JSON)
       ▼
┌─────────────┐      ┌─────────────┐
│   api.php   │◄─────│ config.php  │
│ (REST API)  │      │ (設定)      │
└──────┬──────┘      └─────────────┘
       │ PDO
       ▼
┌─────────────┐
│ worktime.db │
│  (SQLite3)  │
└─────────────┘
```

### データフロー

1. **セッション開始**: ユーザーが「開始」ボタンクリック → フロントエンドがPOST /api.php?action=start → DBにレコード挿入（end_timeはNULL）
2. **セッション停止**: ユーザーが「停止」ボタンクリック → POST /api.php?action=stop&id=X → DBのレコード更新（end_timeセット）
3. **データ取得**: 日付選択 → GET /api.php?action=sessions&date=YYYY-MM-DD → DBから該当日のセッション取得
4. **削除**: ゴミ箱アイコンクリック → DELETE /api.php?action=delete&id=X → DBからレコード削除

## データベーススキーマ

### テーブル: sessions

| カラム名 | 型 | NULL | 説明 |
|---------|-----|------|------|
| id | INTEGER | NOT NULL | 主キー（自動採番） |
| date | TEXT | NOT NULL | 作業日（YYYY-MM-DD形式） |
| start_time | TEXT | NOT NULL | 開始時刻（ISO 8601形式） |
| end_time | TEXT | NULL | 終了時刻（ISO 8601形式、作業中はNULL） |
| duration | INTEGER | NULL | 稼働秒数（作業中はNULL） |
| memo | TEXT | NULL | 作業メモ（500文字以内） |
| created_at | TEXT | NOT NULL | レコード作成日時 |

**インデックス**:
- `idx_date` on `date` - 日付検索の高速化

**制約**:
- PRIMARY KEY on `id`

## API仕様

### ベースURL
`/api.php`

### エンドポイント

#### 1. セッション開始
```
POST /api.php?action=start
Content-Type: application/json

レスポンス:
{
  "success": true,
  "session_id": 123
}
```

#### 2. セッション停止
```
POST /api.php?action=stop
Content-Type: application/json
Body: {"session_id": 123}

レスポンス:
{
  "success": true,
  "duration": 1800
}
```

#### 3. セッション一覧取得
```
GET /api.php?action=sessions&days=30

パラメータ:
- days: 取得する日数（デフォルト30、最大365）

レスポンス:
{
  "sessions": [
    {
      "id": 123,
      "date": "2025-11-16",
      "start_time": "2025-11-16T07:30:00+09:00",
      "end_time": "2025-11-16T08:00:00+09:00",
      "duration": 1800,
      "memo": "メール対応、資料作成",
      "start_time_str": "07:30",
      "end_time_str": "08:00"
    }
  ]
}
```

#### 4. セッション削除
```
DELETE /api.php?action=delete&id=123

レスポンス:
{
  "success": true
}
```

#### 5. 利用可能な日付リスト取得
```
GET /api.php?action=dates

レスポンス:
{
  "dates": ["2025-11-16", "2025-11-15", "2025-11-14"]
}
```

#### 6. 設定取得
```
GET /api.php?action=config

レスポンス:
{
  "config": {
    "app_name": "コマログ",
    "app_version": "1.0.0",
    "default_theme": "milktea",
    "timezone": "Asia/Tokyo",
    "week_start_day": 1,
    "features": {
      "theme_switcher": true,
      "export_csv": false,
      ...
    },
    "ui": {
      "items_per_page": 20,
      "date_format": "Y年m月d日",
      "time_format": "H:i:s"
    }
  }
}
```

#### 7. メモ更新
```
POST /api.php?action=update_memo
Content-Type: application/json
Body: {
  "session_id": 123,
  "memo": "メール対応、資料作成"
}

レスポンス:
{
  "success": true,
  "memo": "メール対応、資料作成"
}
```

#### 8. 時刻更新
```
POST /api.php?action=update_time
Content-Type: application/json
Body: {
  "session_id": 123,
  "start_time": "07:30",
  "end_time": "08:00"
}

レスポンス:
{
  "success": true,
  "start_time": "2025-11-16T07:30:00+09:00",
  "end_time": "2025-11-16T08:00:00+09:00",
  "duration": 1800
}
```

#### 9. 新規セッション作成（複製・手動追加）
```
POST /api.php?action=create_session
Content-Type: application/json
Body: {
  "date": "2025-11-16",
  "start_time": "07:30",
  "end_time": "08:00",
  "memo": "メール対応、資料作成"
}

レスポンス:
{
  "success": true,
  "session_id": 124,
  "date": "2025-11-16",
  "start_time": "2025-11-16T07:30:00+09:00",
  "end_time": "2025-11-16T08:00:00+09:00",
  "duration": 1800,
  "memo": "メール対応、資料作成"
}
```

### エラーレスポンス

すべてのエラーは以下の形式で返されます：

```json
{
  "error": "エラーメッセージ"
}
```

HTTPステータスコード：
- 200: 成功
- 400: リクエスト不正
- 404: リソース不存在
- 500: サーバーエラー

## テーマシステム

### 概要

コマログは4つのテーマカラーを提供し、ユーザーが自由に切り替えられます。

### 利用可能なテーマ

1. **milktea** (ミルクティー): 温かみのあるピンクベージュ系
2. **greyge** (グレージュ): 知的で落ち着いたブルーグレー系
3. **natural** (ナチュラルグリーン): 自然で優しいグリーン系
4. **mocha** (モカ): 温かく大人可愛いブラウン系

### 実装方法

#### CSS変数の使用

`themes.css`でCSS変数を定義：

```css
:root,
[data-theme="milktea"] {
    --bg-gradient-from: #f5f1ed;
    --bg-gradient-to: #f4e4dd;
    --primary: #d4a5a5;
    --primary-dark: #c08f8f;
    ...
}

[data-theme="greyge"] {
    --bg-gradient-from: #f5f3f1;
    --bg-gradient-to: #e8eef2;
    --primary: #8fa8b8;
    ...
}
```

#### テーマの適用

JavaScriptで`data-theme`属性を変更：

```javascript
document.documentElement.setAttribute('data-theme', 'natural');
```

#### 設定の保存

- **サーバー設定**: `config.php`でデフォルトテーマを設定
- **ユーザー設定**: LocalStorageに保存（キー: `komalog_settings`）

### テーマ追加手順

新しいテーマを追加する場合：

1. `themes.css`に新しいテーマのCSS変数を定義
2. `config.php`の利用可能テーマリストに追加（コメントで記載）
3. `index.html`の設定パネルにテーマオプションを追加
4. カラープレビューの色を設定

## 日別グループ化とメモ機能

### 日別グループ化

セッションは日付ごとにグループ化して表示されます。

**実装の特徴**:
- 最近30日分のセッションを取得（APIの`days`パラメータで変更可能）
- 日付の新しい順に表示
- 各日付の合計時間を表示
- 折りたたみ可能（今日以外）

**折りたたみ状態の管理**:
- LocalStorageに保存（キー: `komalog_collapsed_dates`）
- 今日の日付は常に展開状態
- 過去の日付はユーザーの選択を記憶

### メモ機能と時刻編集

各セッションに作業内容のメモを追加し、稼働時間も後から修正できます。

**実装方法**:
- セッション項目の✏️アイコンをクリックで編集モード
- 開始時刻・終了時刻を修正可能（HH:MM形式）
- メモは500文字以内
- 空のメモは表示されない
- インライン編集で直感的な操作

**時刻編集の検証**:
- 終了時刻は開始時刻より後である必要がある
- 時刻変更時に稼働時間を自動再計算
- 既存の日付は維持（同日内での時刻調整のみ）

**将来の拡張案**:
- 停止時にメモ入力欄を表示（案A）
- メモでの検索機能
- タグ機能との統合
- 日付をまたぐ時刻編集

## セッション複製機能

既存のセッションを元に新しいセッションを作成できます。

**実装方法**:
- セッション項目の📋アイコンをクリックで複製モード
- 日付を変更可能（デフォルトは元のセッションと同じ日）
- 開始時刻・終了時刻を変更可能
- メモは元のメモがコピーされている
- 「作成」ボタンで新規セッションとして保存

**ユースケース**:
1. **セッション分割**: 8時間の作業を4時間×2に分割など
2. **記録忘れの補完**: 過去の日付で手動追加
3. **定期作業の記録**: 同じ作業内容を別の日にコピー

**注意事項**:
- 複製は新規レコード作成のため、元のセッションには影響なし
- 編集モードと複製モードは同時に開けない（片方が閉じる）

## コーディング規約

### PHP (api.php)

- **スタイル**: PSR-12準拠を目指す
- **エラーハンドリング**: try-catchで例外をキャッチし、JSONエラーを返す
- **セキュリティ**:
  - プリペアドステートメント必須（SQLインジェクション対策）
  - 入力値の検証（バリデーション）
  - XSS対策（出力時のエスケープ、JSONなので基本不要だが注意）
- **命名規則**:
  - 関数: `camelCase` (例: `getDatabase()`)
  - 変数: `snake_case` (例: `$session_id`)
  - 定数: `UPPER_SNAKE_CASE` (例: `DB_PATH`)

### JavaScript (index.html内)

- **スタイル**: ES6+を使用
- **命名規則**:
  - 関数: `camelCase` (例: `startTracking()`)
  - 変数: `camelCase` (例: `currentSession`)
  - 定数: `UPPER_SNAKE_CASE` (例: `API_BASE_URL`)
- **非同期処理**: `async/await` を優先
- **エラーハンドリング**: `try-catch` で適切にエラーを処理
- **DOM操作**: `getElementById`, `querySelector` など標準API使用

### CSS

- **スタイル**: BEM記法を緩く適用
- **レスポンシブ**: モバイルファーストの考え方
- **ブラウザ互換性**: モダンブラウザ（Chrome, Firefox, Safari, Edge）対象

## 開発ワークフロー

### 新機能追加の流れ

1. **要件定義**: AGENTS.mdに機能仕様を追記
2. **DB変更**: 必要に応じてスキーマ変更とマイグレーション
3. **API実装**: api.phpにエンドポイント追加
4. **フロントエンド実装**: index.htmlに UI/ロジック追加
5. **テスト**: 手動テストまたは自動テスト
6. **ドキュメント更新**: README.md, SETUP.mdを更新

### ブランチ戦略（Git使用時）

- `main`: 本番環境で動作するコード
- `develop`: 開発中のコード
- `feature/*`: 新機能開発
- `bugfix/*`: バグ修正

## 今後の拡張予定

### Phase 1: 基本機能（現在）
- [x] セッション開始・停止
- [x] 日別記録表示
- [x] 合計時間計算
- [x] セッション削除
- [x] テーマカラー切り替え（4種類）
- [x] 設定システム基盤
- [x] 日別グループ化表示
- [x] 折りたたみ機能
- [x] メモ機能（後から編集）
- [x] 稼働時間編集機能
- [x] セッション複製機能（日付変更可能）

### Phase 2: 分析機能
- [ ] 週次・月次サマリー
- [ ] グラフ表示（日別推移）
- [ ] 目標時間設定と達成率
- [ ] CSVエクスポート

### Phase 3: 拡張機能
- [ ] プロジェクト/タスク別記録
- [ ] タグ付け機能
- [ ] メモ・コメント追加
- [ ] 複数ユーザー対応

### Phase 4: 高度な機能
- [ ] リマインダー通知
- [ ] ポモドーロタイマー統合
- [ ] API連携（Slack, Googleカレンダー等）
- [ ] ダークモード

## AIエージェントへの指示例

### 機能追加を依頼する場合

```
週次サマリー機能を追加してください。
- 過去7日間の稼働時間を表示
- 日別の棒グラフを表示
- 平均稼働時間を計算
```

### バグ修正を依頼する場合

```
セッション削除後に画面が更新されない問題を修正してください。
再現手順:
1. セッションを1つ以上記録
2. ゴミ箱アイコンをクリック
3. セッションは削除されるが、画面に残ったまま
```

### コードレビューを依頼する場合

```
api.phpのセキュリティを確認してください。
特に以下の点に注目:
- SQLインジェクション対策
- XSS対策
- CSRF対策の必要性
```

## トラブルシューティング

### よくある問題と解決方法

#### 問題: セッションが記録されない

**原因候補**:
1. データベースファイルが作成できない（権限不足）
2. PHPのSQLite3拡張が無効
3. JSONレスポンスがパースできない

**デバッグ方法**:
```bash
# エラーログ確認
tail -f /var/log/apache2/error.log

# PHPエラー表示を有効化（開発時のみ）
# api.phpの冒頭に追加
error_reporting(E_ALL);
ini_set('display_errors', 1);
```

#### 問題: CORSエラー

**原因**: 異なるドメインからAPIにアクセス

**解決**: api.phpで適切なCORSヘッダーを設定（既に含まれている）

## パフォーマンス最適化

### データベース

- インデックスを適切に設定（dateカラムに既に設定済み）
- 大量データの場合はページネーション検討
- 定期的なVACUUM実行（SQLiteの最適化）

```sql
VACUUM;
```

### フロントエンド

- 不要なDOM操作を削減
- イベントリスナーの適切な管理
- 大量データ表示時は仮想スクロール検討

## セキュリティチェックリスト

- [ ] SQLインジェクション対策（プリペアドステートメント使用）
- [ ] XSS対策（適切なエスケープ）
- [ ] CSRF対策（必要に応じてトークン実装）
- [ ] 入力値のバリデーション
- [ ] エラーメッセージに機密情報を含めない
- [ ] HTTPS使用の推奨
- [ ] データベースファイルへの直接アクセス制限

## テスト方針

### 手動テスト項目

- [ ] セッション開始・停止の基本動作
- [ ] 日付変更時のデータ表示
- [ ] セッション削除機能
- [ ] 合計時間の計算精度
- [ ] レスポンシブデザイン（スマホ・タブレット）
- [ ] ブラウザ互換性（Chrome, Firefox, Safari, Edge）

### 自動テスト（今後実装予定）

- PHPUnit for PHP
- Jest for JavaScript
- E2Eテスト（Playwright等）

## 参考リソース

- [PHP公式ドキュメント](https://www.php.net/manual/ja/)
- [SQLite公式ドキュメント](https://www.sqlite.org/docs.html)
- [MDN Web Docs](https://developer.mozilla.org/ja/)

## 更新履歴

- 2025-11-16: 初版作成
