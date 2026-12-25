<template>
    <div v-if="open">
        <div class="notifications-backdrop" @click="$emit('close')"></div>
        <div class="notifications-panel">
            <div class="notifications-header">
                <div class="header-left">
                    <Icon name="bell" :size="16" />
                    <h4>Notifications</h4>
                </div>
                <button @click="$emit('close')" class="close-btn" aria-label="Close notifications">
                    <Icon name="x" :size="16" />
                </button>
            </div>
            <div class="notifications-list">
                <div v-if="notifications.length === 0" class="empty-notifications">
                    <div class="empty-icon"><Icon name="bell" :size="36" /></div>
                    <div class="empty-title">All Caught Up</div>
                    <div class="empty-desc">No new inventory alerts or notifications</div>
                </div>
                <div v-for="notification in notifications" :key="notification.id" class="notification-item" :class="{ unread: !notification.read_at }">
                    <div class="notification-content">
                        <div class="notification-title">{{ notification.title }}</div>
                        <div class="notification-message">{{ notification.message }}</div>
                        <div class="notification-time">{{ formatTime(notification.created_at) }}</div>
                    </div>
                    <button v-if="!notification.read_at" @click="markAsRead(notification.id)" class="mark-read-btn" title="Mark as read">
                        <Icon name="check" :size="13" />
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import { ref, onMounted, watch } from 'vue';
import Icon from '@Components/UI/Icon.vue';

export default {
    components: {
        Icon,
    },
    props: {
        open: {
            type: Boolean,
            default: false,
        },
    },
    emits: ['close', 'update-count'],
    setup(props, { emit }) {
        const notifications = ref([]);

        function formatTime(dateString) {
            const date = new Date(dateString);
            const now = new Date();
            const diff = now - date;
            
            if (diff < 60000) {
                return 'Just now';
            } else if (diff < 3600000) {
                return Math.floor(diff / 60000) + ' min ago';
            } else if (diff < 86400000) {
                return Math.floor(diff / 3600000) + ' hours ago';
            } else {
                return date.toLocaleDateString();
            }
        }

        async function fetchNotifications() {
            try {
                const response = await fetch('/notifications');
                const data = await response.json();
                notifications.value = data.notifications || [];
            } catch (error) {
                console.error('Error fetching notifications:', error);
            }
        }

        async function markAsRead(notificationId) {
            try {
                await fetch(`/notifications/${notificationId}/read`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                    }
                }).catch(() => {});
                
                const notification = notifications.value.find(n => n.id === notificationId);
                if (notification) {
                    notification.read_at = new Date().toISOString();
                }
            } catch (error) {
                console.error('Error marking notification as read:', error);
            }
        }

        watch(() => props.open, (isOpen) => {
            if (isOpen) {
                fetchNotifications();
                emit('update-count', 0);
            }
        });

        onMounted(() => {
            fetchNotifications();
        });

        return {
            notifications,
            formatTime,
            markAsRead,
            fetchNotifications,
        };
    },
};
</script>

<style scoped>
.notifications-backdrop {
    position: fixed;
    inset: 0;
    z-index: 999;
}

.notifications-panel {
    position: absolute;
    top: calc(100% + 10px);
    right: 0;
    width: 360px;
    max-height: 420px;
    background: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-xl);
    box-shadow: var(--shadow-lg);
    z-index: 1000;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

.notifications-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: var(--space-4) var(--space-5);
    border-bottom: 1px solid var(--border-color);
    background: var(--bg-subtle);
}

.header-left {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    color: var(--brand-primary);
}

.notifications-header h4 {
    margin: 0;
    color: var(--text-primary);
    font-size: 0.938rem;
    font-weight: 600;
}

.close-btn {
    background: none;
    border: none;
    cursor: pointer;
    color: var(--text-muted);
    padding: 4px;
    border-radius: var(--radius-sm);
    display: flex;
    align-items: center;
    justify-content: center;
    transition: var(--transition-fast);
}

.close-btn:hover {
    color: var(--text-primary);
    background: var(--border-light);
}

.notifications-list {
    max-height: 340px;
    overflow-y: auto;
}

.empty-notifications {
    text-align: center;
    padding: var(--space-8) var(--space-5);
    color: var(--text-muted);
}

.empty-icon {
    display: flex;
    justify-content: center;
    margin-bottom: var(--space-2);
    color: var(--text-muted);
    opacity: 0.6;
}

.empty-title {
    font-weight: 600;
    font-size: 0.875rem;
    color: var(--text-primary);
    margin-bottom: 2px;
}

.empty-desc {
    font-size: 0.75rem;
}

.notification-item {
    display: flex;
    align-items: flex-start;
    padding: var(--space-4) var(--space-5);
    border-bottom: 1px solid var(--border-light);
    transition: var(--transition-fast);
    gap: var(--space-3);
}

.notification-item:hover {
    background: var(--bg-subtle);
}

.notification-item.unread {
    background: var(--bg-subtle);
    border-left: 3px solid var(--brand-primary);
}

.notification-item:last-child {
    border-bottom: none;
}

.notification-content {
    flex: 1;
    min-width: 0;
}

.notification-title {
    font-weight: 600;
    color: var(--text-primary);
    margin-bottom: 3px;
    font-size: 0.875rem;
}

.notification-message {
    color: var(--text-secondary);
    font-size: 0.813rem;
    margin-bottom: 5px;
    line-height: 1.4;
    word-break: break-word;
}

.notification-time {
    color: var(--text-muted);
    font-size: 0.688rem;
}

.mark-read-btn {
    width: 26px;
    height: 26px;
    border-radius: 50%;
    border: none;
    background: var(--status-success);
    color: white;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    transition: var(--transition-fast);
}

.mark-read-btn:hover {
    filter: brightness(0.9);
}

@media (max-width: 480px) {
    .notifications-panel {
        position: fixed;
        top: 65px;
        right: 12px;
        left: 12px;
        width: auto;
    }
}
</style>
