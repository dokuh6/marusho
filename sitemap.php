<?php
/**
 * 動的サイトマップ生成
 * 部屋情報やニュース記事等をデータベースから取得し、XML形式で出力する
 */
require_once __DIR__ . '/includes/init.php';

header('Content-Type: application/xml; charset=utf-8');

// ベースURL
$base_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <!-- トップページ -->
    <url>
        <loc>
            <?php echo h($base_url); ?>/
        </loc>
        <changefreq>weekly</changefreq>
        <priority>1.0</priority>
    </url>

    <!-- 部屋一覧 -->
    <url>
        <loc>
            <?php echo h($base_url); ?>/rooms.php
        </loc>
        <changefreq>weekly</changefreq>
        <priority>0.9</priority>
    </url>

    <!-- お問い合わせ -->
    <url>
        <loc>
            <?php echo h($base_url); ?>/contact.php
        </loc>
        <changefreq>monthly</changefreq>
        <priority>0.7</priority>
    </url>

    <!-- 予約確認 -->
    <url>
        <loc>
            <?php echo h($base_url); ?>/check_booking.php
        </loc>
        <changefreq>monthly</changefreq>
        <priority>0.5</priority>
    </url>

    <!-- ニュース一覧 -->
    <url>
        <loc>
            <?php echo h($base_url); ?>/news.php
        </loc>
        <changefreq>weekly</changefreq>
        <priority>0.8</priority>
    </url>

    <!-- 各部屋の詳細ページ -->
    <?php
    try {
        $stmt = $dbh->query("SELECT id, updated_at FROM rooms WHERE is_active = 1 ORDER BY id");
        while ($room = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $lastmod = !empty($room['updated_at']) ? date('Y-m-d', strtotime($room['updated_at'])) : date('Y-m-d');
            ?>
            <url>
                <loc>
                    <?php echo h($base_url); ?>/room_detail.php?id=
                    <?php echo $room['id']; ?>
                </loc>
                <lastmod>
                    <?php echo $lastmod; ?>
                </lastmod>
                <changefreq>weekly</changefreq>
                <priority>0.8</priority>
            </url>
            <?php
        }
    } catch (Exception $e) {
        // エラー時は静的ページのみ出力
    }
    ?>

    <!-- ニュース記事 -->
    <?php
    try {
        $stmt = $dbh->query("SELECT id, updated_at FROM news WHERE is_published = 1 ORDER BY created_at DESC");
        while ($news = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $lastmod = !empty($news['updated_at']) ? date('Y-m-d', strtotime($news['updated_at'])) : date('Y-m-d');
            ?>
            <url>
                <loc>
                    <?php echo h($base_url); ?>/news_detail.php?id=
                    <?php echo $news['id']; ?>
                </loc>
                <lastmod>
                    <?php echo $lastmod; ?>
                </lastmod>
                <changefreq>monthly</changefreq>
                <priority>0.6</priority>
            </url>
            <?php
        }
    } catch (Exception $e) {
        // エラー時は無視
    }
    ?>
</urlset>