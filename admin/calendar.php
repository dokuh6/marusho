<?php
require_once 'admin_check.php';

// 部屋リソースを取得してJSに渡す
try {
    $sql = "SELECT id, name AS title FROM rooms ORDER BY id ASC";
    $stmt = $dbh->query($sql);
    $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);
    // IDを文字列にキャスト（JS側での不一致防止）
    foreach ($rooms as &$room) {
        $room['id'] = (string) $room['id'];
    }
    unset($room);
} catch (PDOException $e) {
    $rooms = [];
    $error = "部屋情報の取得に失敗しました。";
}

require_once 'admin_header.php';
?>

<!-- Tailwind Layout -->
<div class="max-w-7xl mx-auto px-4 py-8">
    <div class="flex items-center justify-between mb-6">
        <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">空室カレンダー</h2>
        <a href="add_booking.php"
            class="bg-primary hover:bg-opacity-90 text-white font-bold py-2 px-4 rounded-lg shadow-sm transition flex items-center gap-2">
            <span class="material-icons">add</span> 新規予約
        </a>
    </div>

    <!-- Calendar Card -->
    <div class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-gray-700 p-4">
        <div id='calendar' class="w-full min-h-[600px]"></div>
    </div>
</div>

<!-- FullCalendar Scheduler (Trial) -->
<script src='https://cdn.jsdelivr.net/npm/fullcalendar-scheduler@6.1.8/index.global.min.js'></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var calendarEl = document.getElementById('calendar');
        if (!calendarEl) return;
        var calendar = new FullCalendar.Calendar(calendarEl, {
            schedulerLicenseKey: 'GPL-My-Project-Is-Open-Source', // オープンソース/開発用ライセンスキー
            initialView: 'resourceTimelineMonth',
            locale: 'ja',
            height: 'auto', // Tailwind container controls height mostly, but this adjusts to content
            contentHeight: 600, // Fixed height or auto
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'resourceTimelineMonth,dayGridMonth'
            },
            views: {
                resourceTimelineMonth: {
                    buttonText: '部屋別',
                    resourceAreaWidth: '15%'
                },
                dayGridMonth: {
                    buttonText: '月別'
                }
            },
            resourceAreaHeaderContent: '部屋',
            resources: <?php echo json_encode($rooms, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>,
            events: 'api/calendar_events.php',
            selectable: true,
            nowIndicator: true,
            businessHours: true,

            // Event Handling
            select: function (info) {
                var startDate = info.startStr.split('T')[0];
                var endDate = info.endStr.split('T')[0];
                var url = 'add_booking.php?check_in=' + startDate + '&check_out=' + endDate;

                if (info.resource) {
                    var roomId = info.resource.id;
                    url += '&room_id=' + roomId;
                }
                window.location.href = url;
            },

            // Styles for events
            eventDidMount: function (info) {
                // You can add Tailwind classes to elements here if needed, 
                // but FullCalendar renders its own DOM. Custom CSS (below) is often cleaner for overrides.
            },

            datesSet: function (info) {
                if (info.view.type === 'resourceTimelineMonth') {
                    // DOMレンダリング完了後にスクロールを実行
                    setTimeout(function () {
                        var now = new Date();
                        now.setHours(0, 0, 0, 0);
                        if (now >= info.start && now < info.end) {
                            var year = now.getFullYear();
                            var month = (now.getMonth() + 1).toString().padStart(2, '0');
                            var day = now.getDate().toString().padStart(2, '0');
                            var dateStr = year + '-' + month + '-' + day;
                            // 複数のセレクタを試みる
                            var slot = document.querySelector('.fc-timeline-slot[data-date="' + dateStr + '"]')
                                || document.querySelector('th[data-date="' + dateStr + '"]')
                                || document.querySelector('[data-date="' + dateStr + '"]');
                            if (slot) {
                                slot.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' });
                            }
                        }
                    }, 300);
                }
            }
        });
        calendar.render();
    });
</script>

<style>
    /* FullCalendar Customizations for Tailwind Compatibility */
    :root {
        --fc-border-color: #e5e7eb;
        /* gray-200 */
        --fc-button-bg-color: #3b82f6;
        /* blue-500 (primary) */
        --fc-button-border-color: #3b82f6;
        --fc-button-hover-bg-color: #2563eb;
        /* blue-600 */
        --fc-button-hover-border-color: #2563eb;
        --fc-button-active-bg-color: #1d4ed8;
        /* blue-700 */
        --fc-button-active-border-color: #1d4ed8;
        --fc-event-bg-color: #3b82f6;
        --fc-event-border-color: #3b82f6;
        --fc-today-bg-color: #eff6ff;
        /* blue-50 */
    }

    .dark {
        --fc-border-color: #374151;
        /* gray-700 */
        --fc-page-bg-color: #1f2937;
        /* gray-800 */
        --fc-neutral-bg-color: #111827;
        /* gray-900 */
        --fc-list-event-hover-bg-color: #374151;
    }

    /* Toolbar responsive */
    @media (max-width: 768px) {
        .fc-toolbar {
            flex-direction: column;
            gap: 1rem;
        }

        .fc-toolbar-title {
            font-size: 1.25rem;
        }
    }

    /* Hide license warning for dev/demo */
    .fc-license-message {
        display: none;
    }

    .fc-event {
        cursor: pointer;
    }

    /* FullCalendar ナビゲーションアイコン修正（Material Icons使用） */
    .fc .fc-icon {
        font-family: 'Material Icons' !important;
        font-weight: normal;
        font-style: normal;
        font-size: 24px;
        /* Material Iconsの標準サイズ */
        line-height: 1;
        letter-spacing: normal;
        text-transform: none;
        display: inline-block;
        white-space: nowrap;
        word-wrap: normal;
        direction: ltr;
        -webkit-font-feature-settings: 'liga';
        -webkit-font-smoothing: antialiased;
    }

    /* 前月・次月アイコンのコードポイント置換 */
    .fc-icon-chevron-left::before {
        content: "\e5cb" !important;
        /* chevron_left */
    }

    .fc-icon-chevron-right::before {
        content: "\e5cc" !important;
        /* chevron_right */
    }

    /* ボタン内のアイコン位置調整 */
    .fc .fc-button .fc-icon {
        vertical-align: middle;
        font-size: 1.25em;
        /* ボタンサイズに合わせて少し調整 */
    }
</style>

<?php require_once 'admin_footer.php'; ?>