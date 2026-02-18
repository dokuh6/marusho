<?php
require_once 'includes/init.php';

// Initialize variables
$errors = [];
$booking = null;
$can_view = false;
$nights = 0;

// 1. URLから情報を取得
$booking_id = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);
$token = filter_input(INPUT_GET, 'token');
$booking_number = filter_input(INPUT_GET, 'booking_number');
$email = filter_input(INPUT_GET, 'guest_email');

if (!$booking_id && !$token && !$booking_number) {
    header('Location: index.php');
    exit();
}

$user_id = isset($_SESSION['user']['id']) ? $_SESSION['user']['id'] : null;

// トークンがある場合は、トークンで予約を特定
if ($token) {
    $search_by_token = true;
} elseif ($booking_number && $email) {
    $search_by_token = false;
    $search_by_number_email = true;
} else {
    $search_by_token = false;
    // 1. 直前に予約したユーザー (セッションチェック)
    if (isset($_SESSION['last_booking_id']) && $_SESSION['last_booking_id'] == $booking_id) {
        $can_view = true;
    }
    // 2. ログイン済みユーザーで、自分の予約の場合
    elseif (isset($user_id)) {
        // DB照合後
    } else {
        $errors[] = t('error_permission_denied');
    }
}

// 2. データベースから予約情報を取得
if (empty($errors)) {
    try {
        $sql = "SELECT
                    b.id,
                    b.booking_number,
                    b.user_id,
                    b.guest_name,
                    b.guest_email,
                    b.guest_phone AS guest_tel,
                    b.check_in_date,
                    b.check_out_date,
                    b.check_in_time,
                    b.check_out_time,
                    b.num_guests,
                    b.num_children,
                    b.has_pet,
                    b.total_price,
                    b.status,
                    b.notes,
                    br.room_id as room_id,
                    r.name as room_name,
                    r.name_en as room_name_en,
                    rt.name as type_name,
                    rt.name_en as type_name_en
                FROM bookings b
                LEFT JOIN booking_rooms br ON b.id = br.booking_id
                LEFT JOIN rooms r ON br.room_id = r.id
                LEFT JOIN room_types rt ON r.room_type_id = rt.id";

        if ($search_by_token) {
            $sql .= " WHERE b.booking_token = :token";
        } elseif (isset($search_by_number_email) && $search_by_number_email) {
            $sql .= " WHERE b.booking_number = :booking_number AND b.guest_email = :email";
        } else {
            if ($booking_number) {
                $sql .= " WHERE b.booking_number = :booking_number";
            } else {
                $sql .= " WHERE b.id = :booking_id";
            }
        }

        $stmt = $dbh->prepare($sql);

        if ($search_by_token) {
            $stmt->bindParam(':token', $token, PDO::PARAM_STR);
        } elseif (isset($search_by_number_email) && $search_by_number_email) {
            $stmt->bindParam(':booking_number', $booking_number, PDO::PARAM_STR);
            $stmt->bindParam(':email', $email, PDO::PARAM_STR);
        } else {
            if ($booking_number) {
                $stmt->bindParam(':booking_number', $booking_number, PDO::PARAM_STR);
            } else {
                $stmt->bindParam(':booking_id', $booking_id, PDO::PARAM_INT);
            }
        }

        $stmt->execute();
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($booking) {
            if ($search_by_token || (isset($search_by_number_email) && $search_by_number_email)) {
                $expiry_date = date('Y-m-d', strtotime($booking['check_out_date'] . ' + 30 days'));
                if (date('Y-m-d') > $expiry_date) {
                    $errors[] = t('error_token_expired') ?? "Link expired";
                    $can_view = false;
                } else {
                    $can_view = true;
                }
            } else {
                if (isset($user_id)) {
                    if ($booking['user_id'] == $user_id) {
                        $can_view = true;
                    } elseif (isset($_SESSION['user']['role']) && $_SESSION['user']['role'] == 1) {
                        $can_view = true;
                    }
                }
            }
        }

        if (!$can_view && empty($errors)) {
            $errors[] = t('error_permission_denied');
        }

    } catch (PDOException $e) {
        $errors[] = "Database error: " . h($e->getMessage());
    }
}

require_once 'includes/header.php';

if (!empty($errors) || !$booking) {
    echo "<div class='min-h-screen flex items-center justify-center bg-brand-bg relative overflow-hidden'>";
    echo "<div class='texture-overlay'></div>";
    echo "<div class='text-center relative z-10 card-glass p-12'>";
    if (!empty($errors)) {
        foreach ($errors as $error) {
            echo "<p class='text-brand-red font-bold mb-4 flex items-center justify-center gap-2'><i class='material-icons'>error</i> " . h($error) . "</p>";
        }
    } else {
        echo "<h2 class='text-2xl font-bold text-brand-dark mb-4'>" . h(t('confirm_not_found')) . "</h2>";
    }
    echo "<a href='index.php' class='btn-primary mt-6 inline-block'>" . h(t('btn_back_to_top')) . "</a>";
    echo "</div></div>";
    require_once 'includes/footer.php';
    exit();
}

$datetime1 = new DateTime($booking['check_in_date']);
$datetime2 = new DateTime($booking['check_out_date']);
$nights = $datetime1->diff($datetime2)->days;
?>



<div class="relative min-h-screen bg-brand-bg pb-24">
    <div class="texture-overlay"></div>

    <div class="max-w-4xl mx-auto pt-16 px-4 relative z-10">

        <!-- Stepper -->
        <div class="flex items-center justify-center mb-12">
            <div class="flex items-center opacity-70">
                <div
                    class="w-10 h-10 rounded-full bg-brand-gold/20 text-brand-gold flex items-center justify-center font-bold border border-brand-gold">
                    ✓</div>
                <span
                    class="ml-3 font-bold text-gray-500 hidden sm:block"><?php echo h(t('booking_step_info')); ?></span>
            </div>
            <div class="w-16 h-1 bg-brand-gold mx-4"></div>
            <div class="flex items-center opacity-70">
                <div
                    class="w-10 h-10 rounded-full bg-brand-gold/20 text-brand-gold flex items-center justify-center font-bold border border-brand-gold">
                    ✓</div>
                <span
                    class="ml-3 font-bold text-gray-500 hidden sm:block"><?php echo h(t('booking_step_confirm')); ?></span>
            </div>
            <div class="w-16 h-1 bg-brand-gold mx-4"></div>
            <div class="flex items-center">
                <div
                    class="w-10 h-10 rounded-full bg-brand-gold text-white flex items-center justify-center font-bold shadow-lg ring-4 ring-brand-gold/30">
                    3</div>
                <span
                    class="ml-3 font-bold text-brand-dark hidden sm:block"><?php echo h(t('booking_step_complete')); ?></span>
            </div>
        </div>

        <div class="card-glass overflow-hidden shadow-2xl animate-fade-in-up">

            <?php if ($booking['status'] === 'cancelled'): ?>
                <div class="bg-gray-100 p-12 text-center border-b border-gray-200">
                    <div class="w-24 h-24 bg-gray-200 rounded-full flex items-center justify-center mx-auto mb-6">
                        <span class="material-icons text-6xl text-gray-400">cancel</span>
                    </div>
                    <h2 class="text-4xl font-display font-bold text-gray-500 mb-2"><?php echo h(t('cancelled_title')); ?>
                    </h2>
                    <p class="text-gray-500 font-serif"><?php echo h(t('cancelled_message')); ?></p>
                </div>
            <?php else: ?>
                <div class="bg-gradient-to-b from-green-50 to-white p-12 text-center border-b border-green-100">
                    <div
                        class="w-24 h-24 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-6 shadow-inner">
                        <span class="material-icons text-6xl text-green-600 animate-bounce-slow">check_circle</span>
                    </div>
                    <h2 class="text-4xl font-display font-bold text-brand-dark mb-2"><?php echo h(t('confirm_title')); ?>
                    </h2>
                    <p class="text-brand-dark/70 font-serif text-lg"><?php echo h(t('confirm_message')); ?></p>
                </div>
            <?php endif; ?>

            <div class="p-8 md:p-12">
                <div class="text-center mb-10">
                    <p class="text-xs text-gray-400 uppercase tracking-widest mb-1">
                        <?php echo h(t('confirm_booking_id')); ?>
                    </p>
                    <p class="text-3xl font-mono font-bold text-brand-dark tracking-wider select-all">
                        <?php echo h($booking['booking_number'] ?? $booking['id']); ?>
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-12 border-t border-gray-100 pt-8">

                    <div>
                        <h3 class="text-lg font-bold text-brand-dark mb-6 flex items-center gap-2">
                            <span class="material-icons text-brand-gold">hotel</span>
                            <?php echo h(t('reservation_details')); ?>
                        </h3>
                        <dl class="space-y-4 text-sm">
                            <div>
                                <dt class="text-xs text-gray-400 uppercase tracking-widest">
                                    <?php echo h(t('label_room')); ?>
                                </dt>
                                <dd class="font-bold text-brand-dark text-lg">
                                    <?php echo h($current_lang === 'en' && !empty($booking['room_name_en']) ? $booking['room_name_en'] : $booking['room_name']); ?>
                                </dd>
                                <dd class="text-brand-gold">
                                    <?php echo h($current_lang === 'en' && !empty($booking['type_name_en']) ? $booking['type_name_en'] : $booking['type_name']); ?>
                                </dd>
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <dt class="text-xs text-gray-400 uppercase tracking-widest">
                                        <?php echo h(t('label_check_in')); ?>
                                    </dt>
                                    <dd class="font-bold text-brand-dark"><?php echo h($booking['check_in_date']); ?>
                                    </dd>
                                    <?php if ($booking['check_in_time']): ?>
                                        <dd class="text-xs text-gray-500"><?php echo h($booking['check_in_time']); ?></dd>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <dt class="text-xs text-gray-400 uppercase tracking-widest">
                                        <?php echo h(t('label_check_out')); ?>
                                    </dt>
                                    <dd class="font-bold text-brand-dark"><?php echo h($booking['check_out_date']); ?>
                                    </dd>
                                    <?php if ($booking['check_out_time']): ?>
                                        <dd class="text-xs text-gray-500"><?php echo h($booking['check_out_time']); ?></dd>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div>
                                <dt class="text-xs text-gray-400 uppercase tracking-widest">
                                    <?php echo h(t('label_date')); ?>
                                </dt>
                                <dd class="font-bold text-brand-dark">
                                    <?php echo h(sprintf(t('label_nights'), $nights)); ?>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-gray-400 uppercase tracking-widest">
                                    <?php echo h(t('label_guests')); ?>
                                </dt>
                                <dd class="font-bold text-brand-dark">
                                    <?php echo h(sprintf(t('label_guests_adults'), $booking['num_guests'])); ?>
                                    <?php if ($booking['num_children'] > 0)
                                        echo h(sprintf(t('label_guests_children'), $booking['num_children'])); ?>
                                </dd>
                            </div>
                            <?php if ($booking['has_pet']): ?>
                                <div>
                                    <dt class="text-xs text-gray-400 uppercase tracking-widest">
                                        <?php echo h(t('label_with_pet')); ?>
                                    </dt>
                                    <dd class="font-bold text-brand-gold flex items-center gap-1"><i
                                            class="material-icons text-sm">pets</i> <?php echo h(t('label_pet_yes')); ?>
                                    </dd>
                                </div>
                            <?php endif; ?>
                        </dl>
                    </div>

                    <div>
                        <h3 class="text-lg font-bold text-brand-dark mb-6 flex items-center gap-2">
                            <span class="material-icons text-brand-gold">person</span>
                            <?php echo h(t('guest_details')); ?>
                        </h3>
                        <dl class="space-y-4 text-sm">
                            <div>
                                <dt class="text-xs text-gray-400 uppercase tracking-widest">
                                    <?php echo h(t('form_name')); ?>
                                </dt>
                                <dd class="font-bold text-brand-dark"><?php echo h($booking['guest_name']); ?></dd>
                            </div>
                            <div>
                                <dt class="text-xs text-gray-400 uppercase tracking-widest">
                                    <?php echo h(t('form_email')); ?>
                                </dt>
                                <dd class="font-bold text-brand-dark"><?php echo h($booking['guest_email']); ?></dd>
                            </div>
                            <div>
                                <dt class="text-xs text-gray-400 uppercase tracking-widest">
                                    <?php echo h(t('form_tel')); ?>
                                </dt>
                                <dd class="font-bold text-brand-dark"><?php echo h($booking['guest_tel']); ?></dd>
                            </div>
                            <?php if (!empty($booking['notes'])): ?>
                                <div class="mt-4">
                                    <dt class="text-xs text-gray-400 uppercase tracking-widest">
                                        <?php echo h(t('label_notes')); ?>
                                    </dt>
                                    <dd class="bg-yellow-50 p-3 rounded text-gray-700 italic border border-yellow-100 mt-1">
                                        <?php echo nl2br(h($booking['notes'])); ?>
                                    </dd>
                                </div>
                            <?php endif; ?>
                        </dl>

                        <div class="mt-8 pt-6 border-t border-gray-100">
                            <div class="flex justify-between items-end">
                                <span
                                    class="text-lg font-bold text-brand-dark"><?php echo h(t('label_total')); ?></span>
                                <span
                                    class="text-4xl font-display font-bold text-brand-red">¥<?php echo number_format($booking['total_price']); ?></span>
                            </div>
                            <p class="text-right text-xs text-gray-400 mt-1"><?php echo h(t('label_payment_method')); ?>
                            </p>
                        </div>
                    </div>

                </div>

                <div class="mt-12 flex flex-col md:flex-row justify-center gap-4">
                    <a href="index.php" class="btn-primary">
                        <?php echo h(t('btn_back_to_top')); ?>
                    </a>

                    <?php if (isset($booking['status']) && $booking['status'] === 'confirmed'): ?>
                        <div class="flex gap-2 justify-center">
                            <button onclick="window.print()" class="btn-outline flex items-center gap-2 px-6">
                                <span class="material-icons">print</span>
                                <?php echo h(t('btn_print') ?? 'Print'); ?>
                            </button>
                            <?php
                            // 予約変更ページへのリンク生成
                            $modify_url = 'book.php?id=' . $booking['room_id']
                                . '&check_in=' . urlencode($booking['check_in_date'])
                                . '&check_out=' . urlencode($booking['check_out_date'])
                                . '&num_guests=' . $booking['num_guests'];
                            ?>
                            <a href="<?php echo h($modify_url); ?>"
                                class="btn-outline flex items-center gap-2 px-6 text-brand-gold border-brand-gold/30 hover:bg-brand-gold/5">
                                <span class="material-icons">edit</span>
                                <?php echo h(t('btn_modify_booking') ?? '予約を変更する'); ?>
                            </a>
                            <?php
                            // キャンセル確認ページへのリンク生成
                            $cancel_url = "cancel_booking.php?booking_id=" . $booking['id'];
                            if ($token)
                                $cancel_url .= "&token=" . urlencode($token);
                            elseif ($booking_number && $email)
                                $cancel_url .= "&booking_number=" . urlencode($booking_number) . "&guest_email=" . urlencode($email);
                            ?>
                            <a href="<?php echo h($cancel_url); ?>"
                                class="btn-outline text-brand-red border-brand-red/30 hover:bg-brand-red/5 flex items-center gap-2 px-6">
                                <span class="material-icons">cancel</span>
                                <?php echo h(t('btn_cancel_booking')); ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($token): ?>
                    <div class="mt-12 bg-blue-50 border border-blue-100 rounded-xl p-6 text-center">
                        <div
                            class="w-12 h-12 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center mx-auto mb-4">
                            <span class="material-icons">assignment_ind</span>
                        </div>
                        <h4 class="font-bold text-blue-800 mb-2">
                            <?php echo h(t('guest_registry_required') ?? 'Guest Registry Required'); ?>
                        </h4>
                        <p class="text-sm text-blue-700 mb-6 max-w-lg mx-auto">
                            <?php echo h(t('guest_registry_notice') ?? 'Please fill out the guest registry before arrival to ensure a smooth check-in process.'); ?>
                        </p>
                        <a href="guest_register.php?token=<?php echo h($token); ?>"
                            class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-8 rounded-lg shadow transition-colors">
                            <?php echo h(t('btn_fill_registry')); ?>
                        </a>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
</div>

<!-- キャンセルモーダルはcancel_booking.phpの確認ページに移行 -->

<?php require_once 'includes/footer.php'; ?>