<?php

// PHPMailerの読み込み
require_once __DIR__ . '/mail_config.php';
require_once __DIR__ . '/phpmailer/src/Exception.php';
require_once __DIR__ . '/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/phpmailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\SMTP;

/**
 * HTMLエスケープ（XSS対策）
 * @param string $s
 * @return string
 */
function h($s)
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * メール送信履歴を記録する
 * @param string $to
 * @param string $subject
 * @param string $body
 * @param string $headers
 * @param string $status
 * @param string $error_message
 * @param PDO|null $dbh
 */
function log_email_history($to, $subject, $body, $headers, $status, $error_message = '', $dbh = null)
{
    if (!$dbh) {
        // DB接続がない場合はログに記録して終了
        error_log("DB Connection not found in log_email_history");
        return;
    }

    try {
        $sql = "INSERT INTO email_logs (to_email, subject, body, headers, status, error_message, sent_at) VALUES (:to, :subject, :body, :headers, :status, :error_message, NOW())";
        $stmt = $dbh->prepare($sql);
        $stmt->execute([
            ':to' => $to,
            ':subject' => $subject,
            ':body' => $body,
            ':headers' => $headers,
            ':status' => $status,
            ':error_message' => $error_message
        ]);
    } catch (Exception $e) {
        error_log("Failed to log email history: " . $e->getMessage());
    }
}

/**
 * 管理者/ユーザーの操作ログを記録する
 * @param PDO $dbh
 * @param int|null $user_id
 * @param string $action
 * @param array|string $details
 * @return bool
 */
function log_admin_action($dbh, $user_id, $action, $details = [])
{
    try {
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;
        if (is_array($details)) {
            $details = json_encode($details, JSON_UNESCAPED_UNICODE);
        }

        $sql = "INSERT INTO admin_logs (user_id, action, details, ip_address, created_at) VALUES (:user_id, :action, :details, :ip_address, NOW())";
        $stmt = $dbh->prepare($sql);
        $stmt->execute([
            ':user_id' => $user_id,
            ':action' => $action,
            ':details' => $details,
            ':ip_address' => $ip_address
        ]);
        return true;
    } catch (Exception $e) {
        // エラーログに残すが処理は止めない
        error_log("Failed to log admin action: " . $e->getMessage());
        return false;
    }
}

/**
 * 管理者メールアドレスを取得する
 * site_settings.admin_emailから取得し、複数アドレスに対応
 * @param PDO $dbh データベース接続
 * @return array メールアドレスの配列
 */
function get_admin_emails($dbh)
{
    try {
        $stmt = $dbh->query("SELECT setting_value FROM site_settings WHERE setting_key = 'admin_email'");
        $setting = $stmt->fetchColumn();

        if ($setting) {
            // カンマ、セミコロン、改行で分割
            $emails = preg_split('/[\s,;]+/', $setting);
            $valid_emails = [];
            foreach ($emails as $email) {
                $email = trim($email);
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $valid_emails[] = $email;
                }
            }
            if (!empty($valid_emails)) {
                return $valid_emails;
            }
        }
    } catch (Exception $e) {
        error_log("Failed to get admin emails: " . $e->getMessage());
    }

    // フォールバック: ADMIN_EMAIL定数
    if (defined('ADMIN_EMAIL') && filter_var(ADMIN_EMAIL, FILTER_VALIDATE_EMAIL)) {
        return [ADMIN_EMAIL];
    }

    return [];
}

/**
 * 管理者に通知メールを送信する（複数アドレス対応）
 * @param PDO $dbh データベース接続
 * @param string $subject 件名
 * @param string $body 本文
 * @param bool $is_html HTMLメールかどうか
 */
function send_admin_notification($dbh, $subject, $body, $is_html = false)
{
    $emails = get_admin_emails($dbh);
    foreach ($emails as $email) {
        send_email_smtp($email, $subject, $body, $dbh, $is_html);
    }
}

/**
 * SMTPを使用してメールを送信する
 * @param string $to
 * @param string $subject
 * @param string $body
 * @param PDO|null $dbh
 * @param bool $is_html HTMLメールかどうか
 * @return bool
 */
function send_email_smtp($to, $subject, $body, $dbh = null, $is_html = false)
{
    $mail = new PHPMailer(true);
    $status = 'failure';
    $error_message = '';

    $log_headers = "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM_ADDRESS . ">" . "\r\n";
    $content_type = $is_html ? "text/html" : "text/plain";
    $log_headers .= "Content-Type: {$content_type}; charset=UTF-8";

    try {
        // サーバー設定
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_ENCRYPTION;
        $mail->Port = SMTP_PORT;
        $mail->CharSet = 'UTF-8';

        // 送信元・送信先
        $mail->setFrom(MAIL_FROM_ADDRESS, MAIL_FROM_NAME);
        $mail->addAddress($to);

        // コンテンツ
        $mail->isHTML($is_html);
        $mail->Subject = $subject;
        $mail->Body = $body;

        $mail->send();
        $status = 'success';
        $result = true;
    } catch (MailerException $e) {
        $error_message = "Message could not be sent. Mailer Error: {$mail->ErrorInfo}";
        // PHPMailerの例外メッセージをログに残す
        $result = false;
    } catch (Exception $e) {
        $error_message = "An unexpected error occurred: " . $e->getMessage();
        $result = false;
    }

    log_email_history($to, $subject, $body, $log_headers, $status, $error_message, $dbh);

    return $result;
}

/**
 * データベースからメールテンプレートを取得する
 * @param string $code テンプレートコード
 * @param string $language 言語コード
 * @param PDO|null $dbh
 * @return array|false テンプレート情報
 */
function get_email_template($code, $language = 'ja', $dbh = null)
{
    if (!$dbh) {
        global $dbh;
    }
    try {
        $stmt = $dbh->prepare("SELECT * FROM email_templates WHERE code = :code AND language = :language");
        $stmt->execute([':code' => $code, ':language' => $language]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Failed to fetch email template: " . $e->getMessage());
        return false;
    }
}

/**
 * テンプレートを使用してメールを送信する
 * @param string $to 送信先
 * @param string $code テンプレートコード
 * @param array $placeholders 置換する変数の連想配列
 * @param PDO|null $dbh
 * @return bool
 */
function send_email_template($to, $code, $placeholders = [], $dbh = null)
{
    if (!$dbh) {
        global $dbh;
    }

    // テンプレート取得
    $template = get_email_template($code, 'ja', $dbh);

    // テンプレートが見つからない場合はログを出して失敗
    if (!$template) {
        error_log("Email template not found: code={$code}");
        return false;
    }

    $subject = $template['subject'];
    $body = $template['body'];

    // プレースホルダーの置換
    foreach ($placeholders as $key => $value) {
        $search = '{{' . $key . '}}';
        // 値が配列やオブジェクトでないことを確認
        if (is_array($value) || is_object($value)) {
            $value = '';
        }
        $subject = str_replace($search, $value, $subject);
        $body = str_replace($search, $value, $body);
    }

    // 送信
    return send_email_smtp($to, $subject, $body, $dbh, true);
}

/**
 * 予約確認メールを送信する（テンプレート版）
 * @param int $booking_id 予約ID
 * @param PDO $dbh データベース接続オブジェクト
 * @return bool 送信成功でtrue、失敗でfalse
 */
function send_booking_confirmation_email($booking_id, $dbh)
{
    try {
        // 予約情報を取得
        $sql = "SELECT
                    b.id, b.guest_name, b.guest_email, b.check_in_date, b.check_out_date, b.check_in_time, b.check_out_time, b.num_guests, b.num_children, b.has_pet, b.notes, b.total_price,
                    b.booking_number,
                    r.name as room_name, rt.name as type_name
                FROM bookings b
                JOIN booking_rooms br ON b.id = br.booking_id
                JOIN rooms r ON br.room_id = r.id
                JOIN room_types rt ON r.room_type_id = rt.id
                WHERE b.id = :booking_id";

        $stmt = $dbh->prepare($sql);
        $stmt->bindParam(':booking_id', $booking_id, PDO::PARAM_INT);
        $stmt->execute();
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$booking) {
            return false; // 予約が見つからない
        }

        $booking_number = isset($booking['booking_number']) ? $booking['booking_number'] : $booking['id'];
        $formatted_price = number_format($booking['total_price']);

        $placeholders = [
            'guest_name' => h($booking['guest_name']),
            'booking_number' => $booking_number,
            'room_name' => h($booking['room_name']),
            'room_type' => h($booking['type_name']),
            'check_in_date' => $booking['check_in_date'],
            'check_in_time' => $booking['check_in_time'] ? "({$booking['check_in_time']})" : "",
            'check_out_date' => $booking['check_out_date'],
            'check_out_time' => $booking['check_out_time'] ? "({$booking['check_out_time']})" : "",
            'num_guests' => $booking['num_guests'],
            'num_children' => $booking['num_children'],
            'total_price' => $formatted_price,
            'notes' => $booking['notes'] ? nl2br(h($booking['notes'])) : 'なし'
        ];

        return send_email_template($booking['guest_email'], 'booking_confirmed', $placeholders, $dbh);

    } catch (Exception $e) {
        error_log('Email sending failed in send_booking_confirmation_email: ' . $e->getMessage());
        return false;
    }
}

/**
 * 予約キャンセルメールを送信する（テンプレート版）
 * @param int $booking_id 予約ID
 * @param PDO $dbh データベース接続オブジェクト
 * @return bool 送信成功でtrue、失敗でfalse
 */
function send_cancellation_email($booking_id, $dbh)
{
    try {
        // 予約情報を取得
        $sql = "SELECT
                    b.id, b.guest_name, b.guest_email, b.check_in_date, b.check_out_date, b.num_guests, b.total_price,
                    b.booking_number,
                    r.name as room_name, rt.name as type_name
                FROM bookings b
                JOIN booking_rooms br ON b.id = br.booking_id
                JOIN rooms r ON br.room_id = r.id
                JOIN room_types rt ON r.room_type_id = rt.id
                WHERE b.id = :booking_id";

        $stmt = $dbh->prepare($sql);
        $stmt->bindParam(':booking_id', $booking_id, PDO::PARAM_INT);
        $stmt->execute();
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$booking) {
            return false;
        }

        $booking_number = isset($booking['booking_number']) ? $booking['booking_number'] : $booking['id'];

        $placeholders = [
            'guest_name' => h($booking['guest_name']),
            'booking_number' => $booking_number,
            'check_in_date' => $booking['check_in_date'],
            'room_name' => h($booking['room_name'])
        ];

        // ゲストへの送信
        $guest_result = send_email_template($booking['guest_email'], 'booking_cancelled', $placeholders, $dbh);

        // 管理者にも通知を送る（複数アドレス対応）
        send_admin_notification($dbh, t('email_admin_subject_cancel', $booking_number), "予約 {$booking_number} がキャンセルされました。", false);

        return $guest_result;

    } catch (Exception $e) {
        error_log('Email sending failed in send_cancellation_email: ' . $e->getMessage());
        return false;
    }
}

/**
 * 予約変更メールを送信する（テンプレート版）
 * @param int $booking_id 予約ID
 * @param PDO $dbh データベース接続オブジェクト
 * @return bool 送信成功でtrue、失敗でfalse
 */
function send_booking_modification_email($booking_id, $dbh)
{
    try {
        // 予約情報を取得
        $sql = "SELECT
                    b.id, b.guest_name, b.guest_email, b.guest_phone, b.check_in_date, b.check_out_date, b.check_in_time, b.check_out_time, b.num_guests, b.num_children, b.has_pet, b.notes, b.total_price,
                    b.booking_number,
                    r.name as room_name, rt.name as type_name
                FROM bookings b
                JOIN booking_rooms br ON b.id = br.booking_id
                JOIN rooms r ON br.room_id = r.id
                JOIN room_types rt ON r.room_type_id = rt.id
                WHERE b.id = :booking_id";

        $stmt = $dbh->prepare($sql);
        $stmt->bindParam(':booking_id', $booking_id, PDO::PARAM_INT);
        $stmt->execute();
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$booking) {
            return false;
        }

        $booking_number = isset($booking['booking_number']) ? $booking['booking_number'] : $booking['id'];
        $formatted_price = number_format($booking['total_price']);

        $placeholders = [
            'guest_name' => h($booking['guest_name']),
            'booking_number' => $booking_number,
            'room_name' => h($booking['room_name']),
            'room_type' => h($booking['type_name']),
            'check_in_date' => $booking['check_in_date'],
            'check_in_time' => $booking['check_in_time'] ? "({$booking['check_in_time']})" : "",
            'check_out_date' => $booking['check_out_date'],
            'check_out_time' => $booking['check_out_time'] ? "({$booking['check_out_time']})" : "",
            'num_guests' => $booking['num_guests'],
            'num_children' => $booking['num_children'],
            'total_price' => $formatted_price,
            'notes' => $booking['notes'] ? nl2br(h($booking['notes'])) : 'なし'
        ];

        // ゲストへ送信
        $guest_result = send_email_template($booking['guest_email'], 'booking_modified', $placeholders, $dbh);

        // --- 管理者向けメール（複数アドレス対応） ---
        $subject_admin = t('email_admin_subject_modify', $booking_number, $booking['guest_name']);
        $body_admin = t('email_admin_body_modify') . "

        " . t('booking_number') . ": {$booking_number}
        " . t('form_name') . ": {$booking['guest_name']}
        " . t('form_tel') . ": {$booking['guest_phone']}
        " . t('booking_info_check_in') . ": {$booking['check_in_date']} ～ {$booking['check_out_date']}
        " . t('booking_info_guests') . ": {$booking['num_guests']}, " . t('pricing_child') . " {$booking['num_children']} " . ($booking['has_pet'] ? "(ペットあり)" : "") . "
        " . t('booking_info_total_price') . ": ￥{$formatted_price}
        " . t('book_notes_label') . " {$booking['notes']}

        " . t('email_admin_check_panel') . "
        ";

        send_admin_notification($dbh, $subject_admin, $body_admin, false);

        return $guest_result;

    } catch (Exception $e) {
        error_log('Email sending failed in send_booking_modification_email: ' . $e->getMessage());
        return false;
    }
}

/**
 * CSRFトークンを生成し、セッションに保存する
 * @return string 生成されたトークン
 */
function generate_csrf_token()
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $token = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $token;
    return $token;
}

/**
 * 送信されたCSRFトークンを検証する
 */
function validate_csrf_token()
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $_SESSION['error_message'] = '不正なリクエストです。もう一度お試しください。';
        $referer = $_SERVER['HTTP_REFERER'] ?? '/';
        header('Location: ' . $referer);
        exit();
    }
    // トークンを一度使ったら削除
    unset($_SESSION['csrf_token']);
}

/**
 * ファイルアップロードのエラーコードを日本語メッセージに変換する
 * @param int $code $_FILES['...']['error'] の値
 * @return string 日本語エラーメッセージ
 */
function get_file_upload_error_message($code)
{
    switch ($code) {
        case UPLOAD_ERR_OK:
            return 'エラーはありません。';
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'ファイルサイズが大きすぎます (サーバー設定の上限を超えています)。';
        case UPLOAD_ERR_PARTIAL:
            return 'ファイルの一部しかアップロードされていません。';
        case UPLOAD_ERR_NO_FILE:
            return 'ファイルがアップロードされていません。';
        case UPLOAD_ERR_NO_TMP_DIR:
            return '一時保存フォルダが見つかりません。';
        case UPLOAD_ERR_CANT_WRITE:
            return 'ディスクへの書き込みに失敗しました。';
        case UPLOAD_ERR_EXTENSION:
            return 'PHPの拡張機能によってアップロードが停止されました。';
        default:
            return '不明なエラーが発生しました (コード: ' . $code . ')。';
    }
}

/**
 * 汎用画像アップロード処理
 * @param array $file $_FILESの要素 (単一ファイル)
 * @param string $subdir 保存先サブディレクトリ (例: 'rooms/', 'news/')
 * @param string $prefix ファイル名プレフィックス
 * @return array 結果配列 ['status' => bool, 'path' => ?string, 'error' => ?string]
 */
function upload_image($file, $subdir, $prefix = 'img')
{
    // エラーチェック
    if ($file['error'] !== UPLOAD_ERR_OK) {
        if ($file['error'] === UPLOAD_ERR_NO_FILE) {
            return ['status' => true, 'path' => null];
        }
        return ['status' => false, 'error' => get_file_upload_error_message($file['error'])];
    }

    // ファイルタイプの検証
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    if (!in_array($ext, $allowed_exts)) {
        return ['status' => false, 'error' => '許可されていないファイル形式です。'];
    }

    // MIMEタイプチェック (検証強化)
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime_type = $finfo->file($file['tmp_name']);
    $allowed_mimes = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp'
    ];

    if (!in_array($mime_type, $allowed_mimes)) {
        return ['status' => false, 'error' => 'ファイルの内容が不正です。'];
    }

    // ユニークなファイル名を生成
    $filename = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;

    // 絶対パスの取得と構築
    $base_dir = __DIR__ . '/../assets/images';
    $upload_dir = $base_dir . '/' . $subdir;

    // ディレクトリ作成
    if (!file_exists($upload_dir)) {
        $old_mask = umask(0);
        if (!mkdir($upload_dir, 0777, true) && !is_dir($upload_dir)) {
            umask($old_mask);
            return ['status' => false, 'error' => 'ディレクトリの作成に失敗しました: ' . $upload_dir];
        }
        umask($old_mask);
    }

    $upload_path = $upload_dir . $filename;

    // ファイル移動
    if (move_uploaded_file($file['tmp_name'], $upload_path)) {
        // assets/images/ 以下の相対パスを返す (DB保存用)
        // 例: 'images/news/filename.jpg'
        return ['status' => true, 'path' => 'images/' . $subdir . $filename];
    }

    return ['status' => false, 'error' => 'ファイルの保存に失敗しました。'];
}

/**
 * 一意の予約番号を生成する
 * 形式: MRS-YYYYMMDD-NNN（当日の連番3桁）
 * @param PDO $dbh データベース接続
 * @return string 予約番号
 */
function generate_booking_number($dbh)
{
    $date_part = date('Ymd');
    $prefix = 'MRS-' . $date_part . '-';

    try {
        // 当日の最大連番を取得
        $stmt = $dbh->prepare("SELECT booking_number FROM bookings WHERE booking_number LIKE :prefix ORDER BY booking_number DESC LIMIT 1");
        $stmt->execute([':prefix' => $prefix . '%']);
        $last = $stmt->fetchColumn();

        if ($last) {
            // 末尾の連番を取得してインクリメント
            $last_num = intval(substr($last, -3));
            $next_num = $last_num + 1;
        } else {
            $next_num = 1;
        }

        return $prefix . str_pad($next_num, 3, '0', STR_PAD_LEFT);
    } catch (Exception $e) {
        // フォールバック: ランダム生成
        error_log("予約番号生成エラー: " . $e->getMessage());
        return 'MRS-' . $date_part . '-' . strtoupper(bin2hex(random_bytes(2)));
    }
}

/**
 * チェックイン日が繁忙期（GW、お盆、年末年始）かどうかを判定する
 * @param string $check_in_date チェックイン日（Y-m-d形式）
 * @param PDO|null $dbh データベース接続（seasonal_ratesテーブルを参照）
 * @return bool 繁忙期の場合true
 */
function is_peak_season($check_in_date, $dbh = null)
{
    // 入力バリデーション
    if (empty($check_in_date) || !strtotime($check_in_date)) {
        return false;
    }

    // seasonal_ratesテーブルにデータがあればそれを参照
    if ($dbh) {
        try {
            $stmt = $dbh->prepare("SELECT COUNT(*) FROM seasonal_rates WHERE :date BETWEEN start_date AND end_date AND multiplier > 1.0");
            $stmt->execute([':date' => $check_in_date]);
            if ($stmt->fetchColumn() > 0) {
                return true;
            }
        } catch (Exception $e) {
            // テーブルがない場合はフォールバック
        }
    }

    // フォールバック: 固定の繁忙期判定
    try {
        $date = new DateTime($check_in_date);
    } catch (Exception $e) {
        return false;
    }
    $month = (int) $date->format('m');
    $day = (int) $date->format('d');

    // GW: 4/29 - 5/5
    if (($month == 4 && $day >= 29) || ($month == 5 && $day <= 5))
        return true;
    // お盆: 8/10 - 8/16
    if ($month == 8 && $day >= 10 && $day <= 16)
        return true;
    // 年末年始: 12/28 - 1/4
    if (($month == 12 && $day >= 28) || ($month == 1 && $day <= 4))
        return true;

    return false;
}

/**
 * キャンセル料を計算する
 * 
 * 通常期:
 *   - 6日前以上: 0%（無料キャンセル）
 *   - 5日前: 30%
 *   - 2日前: 50%
 *   - 前日・当日・無断キャンセル: 100%
 * 
 * 繁忙期（GW、お盆、年末年始）:
 *   - 8日前以上: 0%（無料キャンセル）
 *   - 7日前: 50%
 *   - 5日前: 70%
 *   - 3日前以降: 100%
 * 
 * @param string $check_in_date チェックイン日（Y-m-d形式）
 * @param float $total_price 予約合計金額
 * @param PDO|null $dbh データベース接続
 * @return array ['fee' => キャンセル料, 'rate' => 料率(%), 'is_peak' => 繁忙期か, 'days_before' => チェックインまでの日数]
 */
function calculate_cancellation_fee($check_in_date, $total_price, $dbh = null)
{
    // 入力バリデーション
    if (empty($check_in_date) || !strtotime($check_in_date)) {
        return ['fee' => 0, 'rate' => 100, 'is_peak' => false, 'days_before' => 0, 'error' => '無効なチェックイン日'];
    }
    $total_price = max(0, floatval($total_price));
    if ($total_price <= 0) {
        return ['fee' => 0, 'rate' => 0, 'is_peak' => false, 'days_before' => 0];
    }

    try {
        $today = new DateTime();
        $today->setTime(0, 0, 0);
        $checkin = new DateTime($check_in_date);
        $checkin->setTime(0, 0, 0);
    } catch (Exception $e) {
        return ['fee' => 0, 'rate' => 100, 'is_peak' => false, 'days_before' => 0, 'error' => '日付解析エラー'];
    }

    $diff = $today->diff($checkin);
    $days_before = $diff->invert ? 0 : $diff->days; // 過去の日付は0日前として扱う

    $is_peak = is_peak_season($check_in_date, $dbh);

    if ($is_peak) {
        // 繁忙期ポリシー
        if ($days_before >= 8) {
            $rate = 0;
        } elseif ($days_before >= 5) {
            $rate = 50;
        } elseif ($days_before >= 3) {
            $rate = 70;
        } else {
            $rate = 100;
        }
    } else {
        // 通常期ポリシー
        if ($days_before >= 6) {
            $rate = 0;
        } elseif ($days_before >= 2) {
            if ($days_before >= 5) {
                $rate = 30;
            } else {
                $rate = 50;
            }
        } else {
            $rate = 100;
        }
    }

    $fee = floor($total_price * $rate / 100);

    return [
        'fee' => $fee,
        'rate' => $rate,
        'is_peak' => $is_peak,
        'days_before' => $days_before
    ];
}
