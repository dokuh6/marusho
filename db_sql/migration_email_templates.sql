-- Create email_templates table
CREATE TABLE IF NOT EXISTS email_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL COMMENT 'Template Code (e.g., booking_confirmed)',
    language VARCHAR(10) NOT NULL DEFAULT 'ja' COMMENT 'Language Code (ja, en)',
    subject VARCHAR(255) NOT NULL COMMENT 'Email Subject',
    body TEXT NOT NULL COMMENT 'Email Body (HTML)',
    description VARCHAR(255) COMMENT 'Description',
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_code_lang (code, language)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default templates (Japanese)
INSERT INTO email_templates (code, language, subject, description, body) VALUES
('booking_confirmed', 'ja', '【ゲストハウスマル正】ご予約確定のお知らせ', '予約確定時に送信されるメール',
'<html>
<head>
    <style>
        body { font-family: sans-serif; color: #333; line-height: 1.6; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; background-color: #f9f9f9; }
        .header { background-color: #0f4c81; color: #ffffff; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
        .header h1 { margin: 0; font-size: 24px; }
        .content { padding: 20px; background-color: #ffffff; }
        .booking-details { width: 100%; border-collapse: collapse; margin: 20px 0; }
        .booking-details th, .booking-details td { padding: 12px; border-bottom: 1px solid #eee; text-align: left; }
        .booking-details th { background-color: #f2f2f2; width: 40%; }
        .footer { margin-top: 20px; font-size: 12px; color: #777; text-align: center; }
        .button { display: inline-block; padding: 10px 20px; background-color: #0f4c81; color: #ffffff; text-decoration: none; border-radius: 4px; margin-top: 20px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>ゲストハウスマル正</h1>
            <p>ご予約ありがとうございます</p>
        </div>
        <div class="content">
            <p>{{guest_name}} 様</p>
            <p>この度は、ゲストハウスマル正にご予約いただき、誠にありがとうございます。<br>
            以下の内容でご予約が確定いたしました。</p>

            <table class="booking-details">
                <tr>
                    <th>予約番号</th>
                    <td><strong>{{booking_number}}</strong></td>
                </tr>
                <tr>
                    <th>お部屋</th>
                    <td>{{room_name}} ({{room_type}})</td>
                </tr>
                <tr>
                    <th>チェックイン</th>
                    <td>{{check_in_date}} {{check_in_time}}</td>
                </tr>
                <tr>
                    <th>チェックアウト</th>
                    <td>{{check_out_date}} {{check_out_time}}</td>
                </tr>
                <tr>
                    <th>ご利用人数</th>
                    <td>{{num_guests}}名 (子供: {{num_children}}名)</td>
                </tr>
                <tr>
                    <th>合計金額</th>
                    <td><span style="color: #c0392b; font-weight: bold;">¥{{total_price}}</span></td>
                </tr>
                <tr>
                    <th>備考</th>
                    <td>{{notes}}</td>
                </tr>
            </table>

            <p>当日はお気をつけてお越しください。<br>
            スタッフ一同、お会いできることを心よりお待ちしております。</p>

            <div style="text-align: center;">
                <a href="https://maps.google.com/?q=ゲストハウスマル正" class="button" style="color: #ffffff;">地図を見る</a>
            </div>
        </div>
        <div class="footer">
            <p>ゲストハウスマル正<br>
            TEL: 090-8860-9417</p>
            <p>※このメールは自動送信されています。</p>
        </div>
    </div>
</body>
</html>'),

('booking_cancelled', 'ja', '【ゲストハウスマル正】ご予約キャンセルのお知らせ', '予約キャンセル時に送信されるメール',
'<html>
<head>
    <style>
        body { font-family: sans-serif; color: #333; line-height: 1.6; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; background-color: #f9f9f9; }
        .header { background-color: #7f8c8d; color: #ffffff; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
        .header h1 { margin: 0; font-size: 24px; }
        .content { padding: 20px; background-color: #ffffff; }
        .footer { margin-top: 20px; font-size: 12px; color: #777; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>ゲストハウスマル正</h1>
            <p>ご予約キャンセル</p>
        </div>
        <div class="content">
            <p>{{guest_name}} 様</p>
            <p>以下のご予約のキャンセルを承りました。</p>
            <p>予約番号: <strong>{{booking_number}}</strong></p>
            <p>チェックイン日: {{check_in_date}}</p>
            
            <p>またのご利用を心よりお待ちしております。</p>
        </div>
        <div class="footer">
            <p>ゲストハウスマル正</p>
        </div>
    </div>
</body>
</html>'),

('booking_modified', 'ja', '【ゲストハウスマル正】ご予約内容変更のお知らせ', '予約変更時に送信されるメール',
'<html>
<head>
    <style>
        body { font-family: sans-serif; color: #333; line-height: 1.6; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; background-color: #f9f9f9; }
        .header { background-color: #e67e22; color: #ffffff; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
        .header h1 { margin: 0; font-size: 24px; }
        .content { padding: 20px; background-color: #ffffff; }
        .booking-details { width: 100%; border-collapse: collapse; margin: 20px 0; }
        .booking-details th, .booking-details td { padding: 12px; border-bottom: 1px solid #eee; text-align: left; }
        .booking-details th { background-color: #f2f2f2; width: 40%; }
        .footer { margin-top: 20px; font-size: 12px; color: #777; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>ゲストハウスマル正</h1>
            <p>予約内容変更のお知らせ</p>
        </div>
        <div class="content">
            <p>{{guest_name}} 様</p>
            <p>いつもご利用ありがとうございます。<br>
            ご予約内容の変更を承りました。以下の内容をご確認ください。</p>

            <table class="booking-details">
                <tr>
                    <th>予約番号</th>
                    <td><strong>{{booking_number}}</strong></td>
                </tr>
                <tr>
                    <th>お部屋</th>
                    <td>{{room_name}} ({{room_type}})</td>
                </tr>
                <tr>
                    <th>チェックイン</th>
                    <td>{{check_in_date}} {{check_in_time}}</td>
                </tr>
                <tr>
                    <th>チェックアウト</th>
                    <td>{{check_out_date}} {{check_out_time}}</td>
                </tr>
                <tr>
                    <th>ご利用人数</th>
                    <td>{{num_guests}}名 (子供: {{num_children}}名)</td>
                </tr>
                <tr>
                    <th>合計金額</th>
                    <td><span style="color: #c0392b; font-weight: bold;">¥{{total_price}}</span></td>
                </tr>
            </table>

            <p>ご不明な点がございましたら、お気軽にお問い合わせください。</p>
        </div>
        <div class="footer">
            <p>ゲストハウスマル正</p>
        </div>
    </div>
</body>
</html>'),

('user_registered', 'ja', '【ゲストハウスマル正】会員登録ありがとうございます', '会員登録完了時に送信されるメール',
'<html>
<head>
    <style>
        body { font-family: sans-serif; color: #333; line-height: 1.6; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; background-color: #f9f9f9; }
        .header { background-color: #0f4c81; color: #ffffff; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
        .content { padding: 20px; background-color: #ffffff; }
        .button { display: inline-block; padding: 10px 20px; background-color: #0f4c81; color: #ffffff; text-decoration: none; border-radius: 4px; margin-top: 20px; }
        .footer { margin-top: 20px; font-size: 12px; color: #777; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>ゲストハウスマル正</h1>
            <p>会員登録完了</p>
        </div>
        <div class="content">
            <p>{{name}} 様</p>
            <p>会員登録ありがとうございます。<br>
            ゲストハウスマル正へようこそ！</p>
            <p>以下のボタンよりログインして、ご予約をお楽しみください。</p>
            <div style="text-align: center;">
                <a href="{{login_url}}" class="button">ログインする</a>
            </div>
        </div>
        <div class="footer">
            <p>ゲストハウスマル正</p>
        </div>
    </div>
</body>
</html>'),

('password_reset', 'ja', '【ゲストハウスマル正】パスワード再設定のお知らせ', 'パスワードリセット時に送信されるメール',
'<html>
<head>
    <style>
        body { font-family: sans-serif; color: #333; line-height: 1.6; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; background-color: #f9f9f9; }
        .header { background-color: #e74c3c; color: #ffffff; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
        .content { padding: 20px; background-color: #ffffff; }
        .button { display: inline-block; padding: 10px 20px; background-color: #e74c3c; color: #ffffff; text-decoration: none; border-radius: 4px; margin-top: 20px; }
        .footer { margin-top: 20px; font-size: 12px; color: #777; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>ゲストハウスマル正</h1>
            <p>パスワード再設定</p>
        </div>
        <div class="content">
            <p>以下のリンクをクリックして、パスワードの再設定を行ってください。</p>
            <div style="text-align: center;">
                <a href="{{reset_link}}" class="button">パスワードをリセットする</a>
            </div>
            <p style="font-size: 12px; color: #777; margin-top: 20px;">
                リンクがクリックできない場合は、以下のURLをブラウザに貼り付けてください。<br>
                {{reset_link}}
            </p>
        </div>
        <div class="footer">
            <p>ゲストハウスマル正<br>※このメールは自動送信されています。</p>
        </div>
    </div>
</body>
</html>')
ON DUPLICATE KEY UPDATE
    subject = VALUES(subject),
    body = VALUES(body),
    description = VALUES(description);
