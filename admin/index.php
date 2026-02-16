<?php
require_once 'admin_check.php';
require_once 'admin_header.php';

$today = date('Y-m-d');

try {
    // --- 1. KPI Cards ---

    // 本日のチェックイン
    $sql_kpi1 = "SELECT COUNT(*) FROM bookings WHERE check_in_date = :today AND status = 'confirmed'";
    $stmt = $dbh->prepare($sql_kpi1);
    $stmt->execute([':today' => $today]);
    $kpi_checkin_today = $stmt->fetchColumn();

    // 本日のチェックアウト
    $sql_kpi2 = "SELECT COUNT(*) FROM bookings WHERE check_out_date = :today AND status IN ('checked_in', 'confirmed')";
    $stmt = $dbh->prepare($sql_kpi2);
    $stmt->execute([':today' => $today]);
    $kpi_checkout_today = $stmt->fetchColumn();

    // 本日の売上見込み
    $sql_kpi4 = "SELECT SUM(total_price) FROM bookings WHERE check_in_date = :today AND status IN ('confirmed', 'checked_in')";
    $stmt = $dbh->prepare($sql_kpi4);
    $stmt->execute([':today' => $today]);
    $kpi_sales = $stmt->fetchColumn() ?: 0;


    // --- 2. Action Lists ---

    // 本日到着のお客様
    $sql_list1 = "SELECT
                    b.id,
                    COALESCE(u.name, b.guest_name) as guest_name,
                    GROUP_CONCAT(DISTINCT rt.name SEPARATOR ', ') as room_type_name,
                    b.total_price,
                    b.payment_status,
                    b.checkin_status
                  FROM bookings b
                  LEFT JOIN users u ON b.user_id = u.id
                  JOIN booking_rooms br ON b.id = br.booking_id
                  JOIN rooms r ON br.room_id = r.id
                  JOIN room_types rt ON r.room_type_id = rt.id
                  WHERE b.check_in_date = :today
                  AND b.status = 'confirmed'
                  GROUP BY b.id
                  ORDER BY b.id ASC";
    $stmt = $dbh->prepare($sql_list1);
    $stmt->execute([':today' => $today]);
    $list_checkin = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 本日出発のお客様
    $sql_list2 = "SELECT
                    b.id,
                    COALESCE(u.name, b.guest_name) as guest_name,
                    GROUP_CONCAT(DISTINCT rt.name SEPARATOR ', ') as room_type_name,
                    b.total_price,
                    b.payment_status,
                    b.checkin_status
                  FROM bookings b
                  LEFT JOIN users u ON b.user_id = u.id
                  JOIN booking_rooms br ON b.id = br.booking_id
                  JOIN rooms r ON br.room_id = r.id
                  JOIN room_types rt ON r.room_type_id = rt.id
                  WHERE b.check_out_date = :today
                  AND b.status IN ('checked_in', 'confirmed')
                  GROUP BY b.id
                  ORDER BY b.id ASC";
    $stmt = $dbh->prepare($sql_list2);
    $stmt->execute([':today' => $today]);
    $list_checkout = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $error_message = "データ取得エラー: " . h($e->getMessage());
}
?>

<?php if (isset($error_message)): ?>
    <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded shadow-sm" role="alert">
        <p><?php echo h($error_message); ?></p>
    </div>
<?php endif; ?>

<!-- KPI Cards Section -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
    <!-- KPI Card 1: Check-ins -->
    <div
        class="bg-white dark:bg-surface-dark rounded-xl p-6 shadow-sm border border-slate-100 dark:border-slate-800 hover:shadow-md transition-shadow">
        <div class="flex justify-between items-start mb-4">
            <div>
                <p class="text-slate-500 dark:text-slate-400 text-sm font-medium mb-1">本日のチェックイン</p>
                <h3 class="text-3xl font-bold text-slate-900 dark:text-white tracking-tight">
                    <?php echo h(number_format($kpi_checkin_today)); ?></h3>
            </div>
            <div class="p-3 bg-blue-50 dark:bg-primary/20 rounded-lg text-primary">
                <span class="material-symbols-outlined">login</span>
            </div>
        </div>
        <div class="flex items-center text-sm">
            <span
                class="text-emerald-500 flex items-center font-medium bg-emerald-50 dark:bg-emerald-500/10 px-1.5 py-0.5 rounded mr-2">
                <span class="material-symbols-outlined text-[16px] mr-0.5">trending_up</span>
                <!-- Dummy trend for now -->
                --
            </span>
            <span class="text-slate-400 dark:text-slate-500">件数</span>
        </div>
    </div>

    <!-- KPI Card 2: Check-outs -->
    <div
        class="bg-white dark:bg-surface-dark rounded-xl p-6 shadow-sm border border-slate-100 dark:border-slate-800 hover:shadow-md transition-shadow">
        <div class="flex justify-between items-start mb-4">
            <div>
                <p class="text-slate-500 dark:text-slate-400 text-sm font-medium mb-1">本日のチェックアウト</p>
                <h3 class="text-3xl font-bold text-slate-900 dark:text-white tracking-tight">
                    <?php echo h(number_format($kpi_checkout_today)); ?></h3>
            </div>
            <div class="p-3 bg-blue-50 dark:bg-primary/20 rounded-lg text-primary">
                <span class="material-symbols-outlined">logout</span>
            </div>
        </div>
        <div class="flex items-center text-sm">
            <span
                class="text-slate-500 flex items-center font-medium bg-slate-50 dark:bg-slate-700 px-1.5 py-0.5 rounded mr-2">
                <span class="material-symbols-outlined text-[16px] mr-0.5">remove</span>
                --
            </span>
            <span class="text-slate-400 dark:text-slate-500">件数</span>
        </div>
    </div>

    <!-- KPI Card 3: Expected Sales -->
    <div
        class="bg-white dark:bg-surface-dark rounded-xl p-6 shadow-sm border border-slate-100 dark:border-slate-800 hover:shadow-md transition-shadow">
        <div class="flex justify-between items-start mb-4">
            <div>
                <p class="text-slate-500 dark:text-slate-400 text-sm font-medium mb-1">本日の売上見込</p>
                <h3 class="text-3xl font-bold text-slate-900 dark:text-white tracking-tight">
                    ¥<?php echo h(number_format($kpi_sales)); ?></h3>
            </div>
            <div class="p-3 bg-blue-50 dark:bg-primary/20 rounded-lg text-primary">
                <span class="material-symbols-outlined">payments</span>
            </div>
        </div>
        <div class="flex items-center text-sm">
            <span
                class="text-emerald-500 flex items-center font-medium bg-emerald-50 dark:bg-emerald-500/10 px-1.5 py-0.5 rounded mr-2">
                <span class="material-symbols-outlined text-[16px] mr-0.5">trending_up</span>
                --
            </span>
            <span class="text-slate-400 dark:text-slate-500">金額</span>
        </div>
    </div>
</div>

<!-- Tables Section -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mt-8">

    <!-- Arriving Guests Table -->
    <div
        class="bg-white dark:bg-surface-dark rounded-xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden flex flex-col">
        <div
            class="px-6 py-5 border-b border-slate-100 dark:border-slate-800 flex justify-between items-center bg-slate-50/50 dark:bg-slate-800/20">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                <span class="material-symbols-outlined text-primary">login</span>
                到着予定ゲスト
            </h3>
            <span
                class="text-xs font-medium bg-primary/10 text-primary py-1 px-2 rounded-full"><?php echo count($list_checkin); ?>件</span>
        </div>
        <div class="overflow-x-auto">
            <?php if (empty($list_checkin)): ?>
                <p class="text-slate-500 text-center py-8 text-sm">本日の到着予定はありません。</p>
            <?php else: ?>
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr
                            class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-xs uppercase tracking-wider">
                            <th class="px-6 py-4 font-semibold">ゲスト名</th>
                            <th class="px-6 py-4 font-semibold">部屋タイプ</th>
                            <th class="px-6 py-4 font-semibold">ステータス</th>
                            <th class="px-6 py-4 font-semibold text-right">料金</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <?php foreach ($list_checkin as $row): ?>
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors cursor-pointer"
                                onclick="window.location='edit_booking.php?id=<?php echo $row['id']; ?>'">
                                <td class="px-6 py-4 text-sm font-medium text-slate-900 dark:text-white whitespace-nowrap">
                                    <?php echo h($row['guest_name']); ?>
                                </td>
                                <td class="px-6 py-4 text-sm text-slate-500 dark:text-slate-400">
                                    <?php echo h($row['room_type_name']); ?>
                                </td>
                                <td class="px-6 py-4">
                                    <?php
                                    $badgeClass = 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300';
                                    $statusText = '-';
                                    if ($row['checkin_status'] === 'waiting') {
                                        $badgeClass = 'bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-400';
                                        $statusText = '到着待ち';
                                    } elseif ($row['checkin_status'] === 'checked_in') {
                                        $badgeClass = 'bg-green-50 text-green-700 dark:bg-green-500/10 dark:text-green-400';
                                        $statusText = 'チェックイン済';
                                    }
                                    ?>
                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $badgeClass; ?>">
                                        <?php echo $statusText; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-sm text-right font-medium text-slate-900 dark:text-white">
                                    ¥<?php echo number_format($row['total_price']); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Departing Guests Table -->
    <div
        class="bg-white dark:bg-surface-dark rounded-xl border border-slate-100 dark:border-slate-800 shadow-sm overflow-hidden flex flex-col">
        <div
            class="px-6 py-5 border-b border-slate-100 dark:border-slate-800 flex justify-between items-center bg-slate-50/50 dark:bg-slate-800/20">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                <span class="material-symbols-outlined text-red-500">logout</span>
                出発予定ゲスト
            </h3>
            <span
                class="text-xs font-medium bg-red-100 text-red-600 dark:bg-red-500/10 dark:text-red-400 py-1 px-2 rounded-full"><?php echo count($list_checkout); ?>件</span>
        </div>
        <div class="overflow-x-auto">
            <?php if (empty($list_checkout)): ?>
                <p class="text-slate-500 text-center py-8 text-sm">本日の出発予定はありません。</p>
            <?php else: ?>
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr
                            class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-xs uppercase tracking-wider">
                            <th class="px-6 py-4 font-semibold">ゲスト名</th>
                            <th class="px-6 py-4 font-semibold">部屋タイプ</th>
                            <!-- Changed from Room Number as logic fetches type name -->
                            <th class="px-6 py-4 font-semibold">支払状況</th>
                            <th class="px-6 py-4 font-semibold text-right">料金</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <?php foreach ($list_checkout as $row): ?>
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors cursor-pointer"
                                onclick="window.location='edit_booking.php?id=<?php echo $row['id']; ?>'">
                                <td class="px-6 py-4 text-sm font-medium text-slate-900 dark:text-white whitespace-nowrap">
                                    <?php echo h($row['guest_name']); ?>
                                </td>
                                <td class="px-6 py-4 text-sm text-slate-500 dark:text-slate-400">
                                    <?php echo h($row['room_type_name']); ?>
                                </td>
                                <td class="px-6 py-4">
                                    <?php if ($row['payment_status'] === 'paid'): ?>
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-50 text-green-700 dark:bg-green-500/10 dark:text-green-400">
                                            支払済
                                        </span>
                                    <?php else: ?>
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-400">
                                            未払
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 text-sm text-right font-medium text-slate-900 dark:text-white">
                                    ¥<?php echo number_format($row['total_price']); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once 'admin_footer.php'; ?>