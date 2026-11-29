/**
 * Student Browser & In-App Notification Manager
 * Handles Web Notifications API with permission request and in-app fallback
 */
(function() {
    'use strict';

    function initStudentNotifications() {
        const badge = document.getElementById('studentNotifBadge');
        
        // 1. Request permission if supported and not yet decided
        if ("Notification" in window) {
            if (Notification.permission === "default") {
                // Request permission quietly on user interaction or after delay
                setTimeout(function() {
                    Notification.requestPermission();
                }, 2000);
            }
        }

        // 2. Fetch unread notifications
        fetch('student-notifications-ajax.php?action=get_unread')
            .then(res => res.json())
            .then(data => {
                if (!data || !data.success) return;

                const count = parseInt(data.unread_count || 0);
                if (badge) {
                    if (count > 0) {
                        badge.textContent = count;
                        badge.classList.remove('d-none');
                    } else {
                        badge.classList.add('d-none');
                    }
                }

                // Check for items that need browser notification
                if (data.notifications && data.notifications.length > 0) {
                    data.notifications.forEach(item => {
                        if (parseInt(item.browser_notified) === 0) {
                            triggerNotification(item);
                        }
                    });
                }
            })
            .catch(err => {
                // Silent catch
                console.log('Notification sync error:', err);
            });
    }

    function triggerNotification(item) {
        // Mark as browser notified on server so it doesn't pop again
        const fd = new FormData();
        fd.append('action', 'mark_browser_notified');
        fd.append('id', item.id);
        fetch('student-notifications-ajax.php', { method: 'POST', body: fd });

        if ("Notification" in window && Notification.permission === "granted") {
            try {
                const notif = new Notification(item.title, {
                    body: item.message,
                    icon: 'assets/img/logo.png',
                    badge: 'assets/img/logo.png',
                    tag: 'hostel-notif-' + item.id
                });

                notif.onclick = function(e) {
                    e.preventDefault();
                    window.focus();
                    if (item.link_url) {
                        window.location.href = item.link_url;
                    }
                    notif.close();
                };
            } catch (ex) {
                showInAppToast(item);
            }
        } else {
            // Permission denied or unsupported -> Show graceful in-app toast
            showInAppToast(item);
        }
    }

    function showInAppToast(item) {
        let container = document.getElementById('studentToastContainer');
        if (!container) {
            container = document.createElement('div');
            container.id = 'studentToastContainer';
            container.style.position = 'fixed';
            container.style.top = '85px';
            container.style.right = '20px';
            container.style.zIndex = '99999';
            container.style.maxWidth = '360px';
            document.body.appendChild(container);
        }

        const toast = document.createElement('div');
        toast.className = 'toast show align-items-center text-white bg-dark border-0 shadow-lg rounded-4 mb-2';
        toast.setAttribute('role', 'alert');
        toast.setAttribute('aria-live', 'assertive');
        toast.setAttribute('aria-atomic', 'true');

        let icon = '<i class="bi bi-bell-fill text-warning me-2 fs-5"></i>';
        if (item.type === 'payment_approved') {
            icon = '<i class="bi bi-check-circle-fill text-success me-2 fs-5"></i>';
        } else if (item.type === 'payment_rejected') {
            icon = '<i class="bi bi-x-circle-fill text-danger me-2 fs-5"></i>';
        } else if (item.type === 'fee_due_7days') {
            icon = '<i class="bi bi-exclamation-triangle-fill text-warning me-2 fs-5"></i>';
        }

        toast.innerHTML = `
            <div class="toast-header bg-dark text-white border-bottom border-secondary py-2">
                ${icon}
                <strong class="me-auto" style="font-size:0.9rem;">${escapeHtml(item.title)}</strong>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
            <div class="toast-body p-3" style="font-size:0.85rem;">
                <p class="mb-2">${escapeHtml(item.message)}</p>
                ${item.link_url ? `<a href="${item.link_url}" class="btn btn-sm btn-primary rounded-pill px-3 py-1 fw-semibold text-white">View Details</a>` : ''}
            </div>
        `;

        toast.querySelector('.btn-close').addEventListener('click', function() {
            toast.remove();
        });

        container.appendChild(toast);

        // Auto remove after 8 seconds
        setTimeout(() => {
            if (toast.parentElement) toast.remove();
        }, 8000);
    }

    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // Auto run on load
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initStudentNotifications);
    } else {
        initStudentNotifications();
    }

    window.refreshStudentNotifications = initStudentNotifications;
})();
