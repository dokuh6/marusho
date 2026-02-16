// Service Worker for Push Notifications - Marusho Admin
// 民宿まるしょう 管理画面 プッシュ通知用 Service Worker

const CACHE_NAME = 'marusho-admin-v1';

// プッシュ通知受信時の処理
self.addEventListener('push', function(event) {
    console.log('[SW] Push notification received');
    
    let data = {
        title: '新規予約',
        body: '新しい予約が入りました',
        icon: '/admin/icon-192.png',
        badge: '/admin/badge-72.png',
        url: '/admin/bookings.php'
    };
    
    // JSON形式のデータをパース
    if (event.data) {
        try {
            data = event.data.json();
        } catch (e) {
            data.body = event.data.text();
        }
    }
    
    const options = {
        body: data.body,
        icon: data.icon || '/admin/icon-192.png',
        badge: data.badge || '/admin/badge-72.png',
        tag: data.tag || 'new-booking',
        requireInteraction: true, // 手動で閉じるまで表示し続ける
        vibrate: [200, 100, 200], // バイブレーションパターン
        data: {
            url: data.url || '/admin/bookings.php',
            dateOfArrival: Date.now()
        },
        actions: [
            {
                action: 'view',
                title: '確認する'
            },
            {
                action: 'close',
                title: '閉じる'
            }
        ]
    };
    
    event.waitUntil(
        self.registration.showNotification(data.title, options)
    );
});

// 通知クリック時の処理
self.addEventListener('notificationclick', function(event) {
    console.log('[SW] Notification clicked');
    
    event.notification.close();
    
    if (event.action === 'close') {
        return;
    }
    
    // 通知に含まれるURLを開く
    const urlToOpen = event.notification.data?.url || '/admin/bookings.php';
    
    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true })
            .then(function(clientList) {
                // 既に開いているウィンドウがあればそれをフォーカス
                for (let i = 0; i < clientList.length; i++) {
                    const client = clientList[i];
                    if (client.url.includes('/admin/') && 'focus' in client) {
                        client.navigate(urlToOpen);
                        return client.focus();
                    }
                }
                // なければ新しいウィンドウを開く
                if (clients.openWindow) {
                    return clients.openWindow(urlToOpen);
                }
            })
    );
});

// Service Worker インストール時
self.addEventListener('install', function(event) {
    console.log('[SW] Service Worker installed');
    self.skipWaiting();
});

// Service Worker アクティベート時
self.addEventListener('activate', function(event) {
    console.log('[SW] Service Worker activated');
    event.waitUntil(clients.claim());
});
