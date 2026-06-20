# 🎨 お絵描き当てっこ (oekaki)

お題を描いて、みんなでチャットで当てる、リアルタイム対戦お絵描きゲーム。
Laravel 13 + [Laravel Reverb](https://reverb.laravel.com/)（WebSocket）で実装。

🔗 **デモ: https://oekaki.1qaz.jp**

![screenshot](docs/screenshot.png)

## 特徴

- **リアルタイム描画同期** — 出題者のストロークを WebSocket で全員に即時配信
- **合言葉で入室** — 5文字のルームコードを共有して誰でも参加
- **ラウンド制とスコアリング** — 早く当てるほど高得点、出題者にも正解者ボーナス
- **カンニング防止** — 正解語は出題者にしか配信されない（他プレイヤーには伏字のみ）。出題者・正解済みプレイヤーのチャットはターン中ブロック
- **かな表記ゆれ吸収** — 「ネコ／ねこ」など半角・カタカナ・ひらがなを正規化して判定
- **キューワーカー不要** — ブロードキャストは `ShouldBroadcastNow`（同期発行）。Reverb プロセスのみで動作

## 技術スタック

| 層 | 技術 |
|---|---|
| バックエンド | PHP 8.3 / Laravel 13 |
| リアルタイム | Laravel Reverb（first-party WebSocket サーバー） |
| フロントエンド | Blade + Alpine.js + Laravel Echo + Tailwind CSS v4 |
| ビルド | Vite |
| DB | SQLite（差し替え可） |

## アーキテクチャ

サーバー主導の設計で、ゲームロジックはすべて PHP 側に集約している。

```
ブラウザ ──HTTP──▶ Laravel (Controller → GameService)
   ▲                     │ broadcast(ShouldBroadcastNow)
   │                     ▼
   └────WSS / wss──── Reverb ◀── nginx が /app/ を 127.0.0.1:8080 へプロキシ
```

- **公開チャンネル** `room.{code}` に 3 種のイベントを配信
  - `RoomUpdated` … 部屋状態スナップショット（伏字のお題・スコア・プレイヤー一覧）
  - `CanvasUpdated` … 描画ストローク／クリア（`toOthers()` で出題者以外へ）
  - `ChatPosted` … チャット・正誤・お題公開などの行
- ゲーム進行（採点・ターン交代・ラウンド管理）は [`app/Game/GameService.php`](app/Game/GameService.php) に集約
- ターンタイマーはクライアント駆動・サーバー検証（`turn_seq` と期限で二重進行を防止）

## ローカル開発

```bash
git clone https://github.com/masafykun/oekaki-battle.git
cd oekaki
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate

# 3 プロセスを起動（別ターミナル or concurrently）
php artisan serve          # アプリ
php artisan reverb:start    # WebSocket サーバー
npm run dev                 # Vite
```

`.env` の `VITE_REVERB_HOST` / `VITE_REVERB_PORT` / `VITE_REVERB_SCHEME` をローカルでは
`localhost` / `8080` / `http` に設定する。

## デプロイ（本番構成例）

- nginx が `/app/` を `127.0.0.1:8080`（Reverb）へ WebSocket プロキシ
- Reverb は systemd で常駐（`php artisan reverb:start --host=127.0.0.1 --port=8080`）
- `php artisan optimize`（config / route / view キャッシュ）
- ブラウザは `wss://<domain>/app/<key>`、サーバーは内部 `127.0.0.1:8080` へ発行

## テスト

```bash
php artisan test
```

ゲームロジック（ルーム作成・開始条件・採点・ターン交代・かな正規化）と
HTTP ルートのフィーチャーテストを収録。

## ライセンス

MIT
