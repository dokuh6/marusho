# Guesthouse Marusho Reservation System

ゲストハウスマル正（Guesthouse Marusho）向けのWeb予約システムです。
電話予約中心の運用から、Web予約への移行をスムーズに行うために設計されています。
**現地現金払い（Cash Only）**を前提としており、オンライン決済機能は意図的に除外されています。

## システム概要

| 項目 | 内容 |
|------|------|
| 運用形態 | 現地現金決済専用（クレジットカード決済非対応） |
| ターゲット | 国内外の旅行者（日本語・英語 多言語対応） |
| 主な目的 | 電話対応コスト削減、予約台帳のデジタル化、24時間予約受付 |

## 機能一覧

### ユーザー向け機能
- **空室検索・予約**: 日付、人数、部屋タイプ指定のリアルタイム検索、レスポンシブUI
- **予約カレンダー**: FullCalendar採用（デスクトップ:月表示 / モバイル:リスト表示）
- **ゲスト予約**: 会員登録なしで予約可能（メールによる本人確認リンク方式）
- **会員機能**: マイページでの予約履歴確認・キャンセル
- **多言語対応 (i18n)**: 日本語・英語切り替え
- **お問い合わせフォーム**: レートリミット付き

### 管理者向け機能
- **ダッシュボード**: チェックイン/チェックアウト状況、未払い予約、売上推移チャート
- **予約台帳管理**: ステータス管理、検索・フィルタ、電話予約登録
- **部屋・在庫管理**: 料金設定、画像管理、公開/非公開設定
- **権限管理 (RBAC)**: Manager（管理者）/ Staff（スタッフ）/ Cleaner（清掃）
- **通知**: LINE Messaging API、Web Push通知、メール通知
- **システム監査**: 管理者操作ログ、メール送信履歴

### バックグラウンド処理
- **メール自動配信**: リマインダー（チェックイン3日前）、サンキュー（チェックアウト翌日）
- Cronジョブ (`cron_mail.php`) による自動化

## 技術スタック

| カテゴリ | 技術 |
|----------|------|
| Backend | PHP 7.4+ |
| Database | MySQL 5.7+ / MariaDB 10.x |
| Frontend | HTML5, JavaScript, Tailwind CSS (CDN) |
| メール送信 | PHPMailer (SMTP) |
| カレンダー | FullCalendar |
| チャート | Chart.js |
| 通知 | LINE Messaging API, Web Push (VAPID) |

## 必須環境

- **OS**: Ubuntu 22.04 LTS / 24.04 LTS（推奨）
- **PHP**: 7.4 以上（`curl`, `openssl`, `mbstring`, `pdo_mysql` 拡張必須）
- **MySQL**: 5.7 以上 / MariaDB 10.x
- **Webサーバー**: Nginx + PHP-FPM（推奨）
- **SSL**: Let's Encrypt (Certbot)
- **ドメイン**: 独自ドメインまたは DDNS（MyDNS.jp 等）

## ディレクトリ構成

```
/
├── admin/              # 管理画面 (要ログイン)
│   ├── api/            # 管理画面用 内部API
│   └── ...             # 各種管理ページ
├── api/                # 公開API (空室状況取得など)
├── assets/             # 静的リソース
│   ├── css/            # スタイルシート
│   └── images/         # 部屋・サイト画像
├── db_sql/             # データベース定義
│   ├── database.sql    # 完全なスキーマ定義 (新規インストール用)
│   └── migration_*.sql # 開発用差分SQL (参照用)
├── includes/           # 共通ライブラリ
│   ├── phpmailer/      # PHPMailer
│   ├── config.php      # 定数・設定
│   ├── db_connect.php  # DB接続設定 (※ .gitignore対象)
│   ├── mail_config.php # SMTP設定 (※ .gitignore対象)
│   └── functions.php   # 共通関数
├── lang/               # 言語ファイル (JSON)
├── scripts/            # 運用スクリプト
└── [root files]        # 公開ページ
```

## インストール手順（ローカル開発）

### 1. リポジトリのクローン

```bash
git clone https://github.com/YOUR_USERNAME/marusho.git
cd marusho
```

### 2. データベースのセットアップ

MySQLでデータベースを作成し、スキーマをインポートします。

```bash
mysql -u root -p -e "CREATE DATABASE guesthouse_marusho CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
mysql -u root -p guesthouse_marusho < db_sql/database.sql
```

> **Note**: `migration_*.sql` ファイルは開発過程の差分記録です。`database.sql` にすべて統合されているため、新規インストールでは `database.sql` のみ使用してください。

### 3. 設定ファイルの作成

サンプルファイルをコピーし、環境に合わせて編集してください。

```bash
# DB接続設定
cp includes/db_connectSample.php includes/db_connect.php

# SMTP設定
cp includes/mail_configSample.php includes/mail_config.php
```

各ファイルを開き、以下を設定:
- **db_connect.php**: DB_HOST, DB_USER, DB_PASS, DB_NAME, ポート番号
- **mail_config.php**: SMTP_HOST, SMTP_PORT, SMTP_USERNAME, SMTP_PASSWORD, MAIL_FROM_ADDRESS

### 4. 初期管理者アカウントの作成

```bash
# 1. Webブラウザで /register.php にアクセスし、アカウント作成
# 2. データベースで権限を管理者に変更
mysql -u root -p guesthouse_marusho -e "UPDATE users SET role = 1 WHERE email = 'your_email@example.com';"
# 3. /admin/ にアクセスしてログイン
```

### 5. Cronジョブの設定（自動メール配信）

```bash
# 毎日午前10時にリマインダー・サンキューメールを自動送信
crontab -e
# 以下を追加:
0 10 * * * /usr/bin/php /path/to/marusho/cron_mail.php >> /var/log/marusho_cron.log 2>&1
```

---

## 本番デプロイ手順（WebARENA Indigo）

### 前提スペック

| 項目 | 推奨値 |
|------|--------|
| OS | Ubuntu 24.04 LTS |
| CPU | 1vCPU 以上 |
| RAM | 1GB 以上（Swap必須） |
| SSD | 20GB 以上 |

### Step 1: Swapファイルの作成（必須）

1GB RAMではMySQLとNginxの同時稼働でOOM Killerが発生する可能性があるため、Swapファイルを作成します。

```bash
# 2GBのSwapファイルを作成
sudo fallocate -l 2G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile

# 永続化（再起動後も有効にする）
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab

# Swappiness調整（メモリ優先で使用し、必要時にSwap）
echo 'vm.swappiness=10' | sudo tee -a /etc/sysctl.conf
sudo sysctl -p

# 確認
free -h
```

### Step 2: 基本パッケージのインストール

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mysql-server php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-curl php8.3-xml php8.3-zip unzip git certbot python3-certbot-nginx
```

### Step 3: MySQLの初期設定

```bash
sudo mysql_secure_installation
# ルートパスワードの設定、匿名ユーザー削除、リモートログイン無効化

# アプリ用DB・ユーザー作成
sudo mysql -e "
  CREATE DATABASE guesthouse_marusho CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
  CREATE USER 'marusho_user'@'localhost' IDENTIFIED BY '強力なパスワードをここに設定';
  GRANT ALL PRIVILEGES ON guesthouse_marusho.* TO 'marusho_user'@'localhost';
  FLUSH PRIVILEGES;
"

# スキーマインポート
sudo mysql guesthouse_marusho < /var/www/marusho/db_sql/database.sql
```

### Step 4: アプリケーションの配置

```bash
cd /var/www
sudo git clone https://github.com/YOUR_USERNAME/marusho.git
sudo chown -R www-data:www-data /var/www/marusho

# 設定ファイル作成
cd /var/www/marusho
sudo cp includes/db_connectSample.php includes/db_connect.php
sudo cp includes/mail_configSample.php includes/mail_config.php
# → 各ファイルをエディタで開き、本番環境の値に編集
```

### Step 5: Nginx設定

```bash
sudo nano /etc/nginx/sites-available/marusho
```

以下の内容を記述します:

```nginx
server {
    listen 80;
    server_name your-domain.com www.your-domain.com;

    root /var/www/marusho;
    index index.php index.html;

    # セキュリティヘッダー
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    # アップロードサイズ上限
    client_max_body_size 10M;

    # メインの処理
    location / {
        try_files $uri $uri/ =404;
    }

    # PHP処理
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    # 機密ディレクトリへの直接アクセスを禁止
    location ~ ^/(includes|db_sql|scripts|db_backups)/ {
        deny all;
        return 404;
    }

    # .htaccess, .git等の隠しファイルへのアクセス禁止
    location ~ /\. {
        deny all;
    }

    # phpMyAdmin（任意: 難読化パスで保護）
    # location /db-admin-xxxx/ {
    #     alias /usr/share/phpmyadmin/;
    #     # Basic認証
    #     auth_basic "Restricted Access";
    #     auth_basic_user_file /etc/nginx/.htpasswd;
    #     location ~ \.php$ {
    #         include snippets/fastcgi-php.conf;
    #         fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    #         fastcgi_param SCRIPT_FILENAME $request_filename;
    #     }
    # }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/marusho /etc/nginx/sites-enabled/
sudo rm /etc/nginx/sites-enabled/default
sudo nginx -t
sudo systemctl restart nginx
```

### Step 6: SSL証明書の取得（Let's Encrypt）

```bash
# SSL証明書の取得と自動設定
sudo certbot --nginx -d your-domain.com -d www.your-domain.com

# 自動更新の確認
sudo certbot renew --dry-run

# 自動更新はcertbotが自動設定（systemd timerで実行）
```

### Step 7: phpMyAdminのセキュリティ対策

phpMyAdminを使用する場合、以下のいずれかの対策を実施してください:

**方法1: Basic認証 + URL難読化（推奨）**
```bash
# phpMyAdminインストール
sudo apt install -y phpmyadmin

# Basic認証用パスワード作成
sudo apt install -y apache2-utils
sudo htpasswd -c /etc/nginx/.htpasswd admin_user

# Nginx設定のphpMyAdminセクションをアンコメントし、パスを任意の文字列に変更
# 例: /db-admin-a3f8k2m1/
```

**方法2: SSHトンネル経由のみ許可（より安全）**
```bash
# phpMyAdminはlocalhostのみリッスン
# SSHトンネル経由でアクセス
ssh -L 8080:localhost:80 user@your-server
# ブラウザで http://localhost:8080/phpmyadmin にアクセス
```

### Step 8: バックアップの設定

```bash
# バックアップスクリプトの設定
cp scripts/backup_database.sh scripts/backup_database_local.sh
nano scripts/backup_database_local.sh
# → DB_USER, DB_PASS をお使いの環境に合わせて編集

chmod +x scripts/backup_database_local.sh

# Cronで毎日午前3時に自動バックアップ
crontab -e
# 以下を追加:
0 3 * * * /var/www/marusho/scripts/backup_database_local.sh >> /var/log/marusho_backup.log 2>&1
0 10 * * * /usr/bin/php /var/www/marusho/cron_mail.php >> /var/log/marusho_cron.log 2>&1
```

### Step 9: ファイアウォール設定

```bash
sudo ufw allow 22/tcp    # SSH
sudo ufw allow 80/tcp    # HTTP
sudo ufw allow 443/tcp   # HTTPS
sudo ufw enable
sudo ufw status
```

### Step 10: DNS設定（MyDNS.jp）

1. MyDNS.jp にログインし、DOMAIN INFO からドメインのAレコードにVPSのIPアドレスを設定
2. DDNS自動更新の設定（Cronで定期的にIPを通知）:

```bash
# 10分ごとにDDNS更新
crontab -e
# 以下を追加:
*/10 * * * * wget -q -O /dev/null "https://your-id:your-password@ipv4.mydns.jp/login.html"
```

---

## メール送信について

本システムはPHPMailerによるSMTP送信を使用しています。
多くのVPS（WebARENA含む）ではOP25B対策で25番ポートがブロックされているため、外部SMTPサービスの利用が必要です。

### 推奨SMTP設定

| サービス | ポート | セキュリティ | 備考 |
|----------|--------|-------------|------|
| Gmail (アプリパスワード) | 587 | TLS | 個人利用向け、送信上限あり |
| SendGrid | 587 | TLS | 無料枠: 100通/日 |
| Amazon SES | 587 | TLS | 従量課金、大量送信向け |

`includes/mail_configSample.php` にGmail SMTPのテンプレートが用意されています。

## ライセンス

MIT License

Copyright (c) 2026 Guesthouse Marusho

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
