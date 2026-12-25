<template>
    <header class="header">
        <div class="header-container">
            <div class="header-left-group">
                <button 
                    class="icon-button hamburger-btn" 
                    @click="toggleDrawer" 
                    aria-label="Open navigation menu"
                    title="Open navigation menu"
                    :aria-expanded="drawerOpen"
                >
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="3" y1="6" x2="21" y2="6" />
                        <line x1="3" y1="12" x2="21" y2="12" />
                        <line x1="3" y1="18" x2="21" y2="18" />
                    </svg>
                </button>
                <Link href="/dashboard" class="header-left">
                    <img src="/images/logo.png" alt="SmartStock Logo" class="header-logo" />
                    <div class="header-branding">
                        <div class="header-title">SMARTSTOCK</div>
                        <div class="header-subtitle">INVENTORY MANAGEMENT</div>
                    </div>
                </Link>
            </div>

            <nav class="header-nav">
                <Link href="/dashboard" class="nav-tab" :class="{ active: $page.url === '/dashboard' }">
                    <span class="nav-icon"><Icon name="layout-dashboard" :size="16" /></span>
                    <span class="nav-text">Dashboard</span>
                </Link>
                <Link href="/products" class="nav-tab" :class="{ active: $page.url.startsWith('/products') }">
                    <span class="nav-icon"><Icon name="package" :size="16" /></span>
                    <span class="nav-text">Inventory</span>
                </Link>
                <Link href="/transactions" class="nav-tab" :class="{ active: $page.url.startsWith('/transactions') }">
                    <span class="nav-icon"><Icon name="arrow-down-to-line" :size="16" /></span>
                    <span class="nav-text">Stock Logs</span>
                </Link>
                <Link v-if="['Admin', 'Manager'].includes($page.props.auth?.role)" href="/users" class="nav-tab" :class="{ active: $page.url.startsWith('/users') }">
                    <span class="nav-icon"><Icon name="users" :size="16" /></span>
                    <span class="nav-text">Users</span>
                </Link>
                <Link v-if="['Admin', 'Manager'].includes($page.props.auth?.role)" href="/members" class="nav-tab" :class="{ active: $page.url.startsWith('/members') }">
                    <span class="nav-icon"><Icon name="award" :size="16" /></span>
                    <span class="nav-text">Members</span>
                </Link>
                <Link href="/reports" class="nav-tab" :class="{ active: $page.url.startsWith('/reports') || $page.url.startsWith('/sales') }">
                    <span class="nav-icon"><Icon name="bar-chart-3" :size="16" /></span>
                    <span class="nav-text">Reports &amp; Sales</span>
                </Link>
                <Link href="/settings" class="nav-tab" :class="{ active: $page.url.startsWith('/settings') }">
                    <span class="nav-icon"><Icon name="settings" :size="16" /></span>
                    <span class="nav-text">Settings</span>
                </Link>
            </nav>

            <div class="header-right">
                <!-- Live Sync Status -->
                <div class="live-sync-indicator" :class="{ 'syncing': isSyncing }" title="Live Auto-Sync Active">
                    <span class="live-dot"></span>
                    <span class="live-text">{{ isSyncing ? 'Syncing...' : 'Live' }}</span>
                </div>

                <button class="icon-button" @click="toggleTheme" id="themeToggle" :title="isDark ? 'Switch to light mode' : 'Switch to dark mode'">
                    <Icon :name="isDark ? 'sun' : 'moon'" />
                </button>
                <div class="notification-container">
                    <button class="icon-button" @click="toggleNotifications" id="notificationBtn" title="Notifications">
                        <Icon name="bell" />
                        <span class="notification-badge" v-if="notificationCount > 0">{{ notificationCount }}</span>
                    </button>
                    <Notifications :open="showNotifications" @close="showNotifications = false" @update-count="notificationCount = $event" />
                </div>
                
                <Link href="/settings" class="user-avatar" title="Go to Settings">
                    <img 
                        v-if="$page.props.auth?.avatar && !avatarError" 
                        :src="`/storage/${$page.props.auth.avatar}`" 
                        alt="Avatar" 
                        class="avatar-img"
                        @error="avatarError = true"
                    >
                    <span v-else class="avatar-initial">{{ getInitial() }}</span>
                </Link>
                
                <span class="user-name">{{ $page.props.auth?.user }}</span>
                <form @submit.prevent="logout" style="display: inline;">
                    <button class="icon-button" type="submit" title="Logout"><Icon name="log-out" /></button>
                </form>
            </div>
        </div>

        <!-- Mobile Slide-Out Navigation Drawer -->
        <Teleport to="body">
            <Transition name="drawer-fade">
                <div 
                    v-if="drawerOpen" 
                    class="drawer-backdrop" 
                    @click="closeDrawer" 
                    aria-hidden="true"
                />
            </Transition>
            <Transition name="drawer-slide">
                <aside 
                    v-if="drawerOpen" 
                    class="nav-drawer" 
                    role="dialog" 
                    aria-modal="true" 
                    aria-label="Navigation Menu"
                >
                    <div class="drawer-header">
                        <div class="drawer-user-info">
                            <div class="drawer-avatar">
                                <img 
                                    v-if="$page.props.auth?.avatar && !avatarError" 
                                    :src="`/storage/${$page.props.auth.avatar}`" 
                                    alt="Avatar" 
                                    class="avatar-img"
                                    @error="avatarError = true"
                                >
                                <span v-else class="avatar-initial">{{ getInitial() }}</span>
                            </div>
                            <div class="drawer-user-details">
                                <div class="drawer-user-name">{{ $page.props.auth?.user }}</div>
                                <span v-if="$page.props.auth?.role" class="drawer-role-badge">
                                    {{ $page.props.auth.role }}
                                </span>
                            </div>
                        </div>
                        <button class="icon-button drawer-close-btn" @click="closeDrawer" aria-label="Close navigation menu" title="Close">
                            <Icon name="x" :size="20" />
                        </button>
                    </div>

                    <nav class="drawer-nav-list">
                        <Link href="/dashboard" class="drawer-nav-item" :class="{ active: $page.url === '/dashboard' }" @click="closeDrawer">
                            <span class="nav-icon"><Icon name="layout-dashboard" :size="18" /></span>
                            <span class="nav-text">Dashboard</span>
                        </Link>
                        <Link href="/products" class="drawer-nav-item" :class="{ active: $page.url.startsWith('/products') }" @click="closeDrawer">
                            <span class="nav-icon"><Icon name="package" :size="18" /></span>
                            <span class="nav-text">Inventory</span>
                        </Link>
                        <Link href="/transactions" class="drawer-nav-item" :class="{ active: $page.url.startsWith('/transactions') }" @click="closeDrawer">
                            <span class="nav-icon"><Icon name="arrow-down-to-line" :size="18" /></span>
                            <span class="nav-text">Stock Logs</span>
                        </Link>
                        <Link v-if="['Admin', 'Manager'].includes($page.props.auth?.role)" href="/members" class="drawer-nav-item" :class="{ active: $page.url.startsWith('/members') }" @click="closeDrawer">
                            <span class="nav-icon"><Icon name="award" :size="18" /></span>
                            <span class="nav-text">SLP Members</span>
                        </Link>
                        <Link v-if="['Admin', 'Manager'].includes($page.props.auth?.role)" href="/users" class="drawer-nav-item" :class="{ active: $page.url.startsWith('/users') }" @click="closeDrawer">
                            <span class="nav-icon"><Icon name="users" :size="18" /></span>
                            <span class="nav-text">User Management</span>
                        </Link>
                        <Link href="/reports" class="drawer-nav-item" :class="{ active: $page.url.startsWith('/reports') || $page.url.startsWith('/sales') }" @click="closeDrawer">
                            <span class="nav-icon"><Icon name="bar-chart-3" :size="18" /></span>
                            <span class="nav-text">Reports &amp; Sales</span>
                        </Link>
                        <Link href="/settings" class="drawer-nav-item" :class="{ active: $page.url.startsWith('/settings') }" @click="closeDrawer">
                            <span class="nav-icon"><Icon name="settings" :size="18" /></span>
                            <span class="nav-text">Settings</span>
                        </Link>
                    </nav>

                    <div class="drawer-footer">
                        <form @submit.prevent="logout" class="drawer-logout-form">
                            <button type="submit" class="drawer-logout-btn" title="Logout">
                                <Icon name="log-out" :size="18" />
                                <span>Logout</span>
                            </button>
                        </form>
                        <div class="drawer-system-label">
                            <img src="/images/logo.png" alt="SmartStock Logo" class="drawer-system-logo" />
                            <span class="system-name">SMARTSTOCK v1.0</span>
                            <span class="system-desc">INVENTORY MANAGEMENT</span>
                        </div>
                    </div>
                </aside>
            </Transition>
        </Teleport>
    </header>
</template>

<script>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ref, watch, onUnmounted } from 'vue';
import Icon from '@Components/UI/Icon.vue';
import Notifications from './Notifications.vue';

export default {
    components: {
        Link,
        Icon,
        Notifications,
    },
    props: {
        isSyncing: {
            type: Boolean,
            default: false,
        },
        lastSynced: {
            type: String,
            default: '',
        },
    },
    setup() {
        const page = usePage();
        const drawerOpen = ref(false);

        function openDrawer() {
            drawerOpen.value = true;
            if (typeof document !== 'undefined') {
                document.body.style.overflow = 'hidden';
            }
        }

        function closeDrawer() {
            drawerOpen.value = false;
            if (typeof document !== 'undefined') {
                document.body.style.overflow = '';
            }
        }

        function toggleDrawer() {
            if (drawerOpen.value) {
                closeDrawer();
            } else {
                openDrawer();
            }
        }

        function handleKeyDown(e) {
            if (e.key === 'Escape' && drawerOpen.value) {
                closeDrawer();
            }
        }

        watch(drawerOpen, (isOpen) => {
            if (typeof document !== 'undefined') {
                document.body.style.overflow = isOpen ? 'hidden' : '';
            }
            if (typeof window !== 'undefined') {
                if (isOpen) {
                    window.addEventListener('keydown', handleKeyDown);
                } else {
                    window.removeEventListener('keydown', handleKeyDown);
                }
            }
        });

        // Watch route URL to auto-close drawer on navigation
        watch(() => page.url, () => {
            if (drawerOpen.value) {
                closeDrawer();
            }
        });

        onUnmounted(() => {
            if (typeof document !== 'undefined') {
                document.body.style.overflow = '';
            }
            if (typeof window !== 'undefined') {
                window.removeEventListener('keydown', handleKeyDown);
            }
        });
        
        function computeUnreadCount(serverCount, latestAt) {
            try {
                const lastRead = typeof window !== 'undefined' && window.localStorage ? localStorage.getItem('notifications_last_read') : null;
                if (!lastRead) return serverCount || 0;
                if (!latestAt) return 0;
                const lastReadTime = new Date(lastRead).getTime();
                const latestTime = new Date(latestAt).getTime();
                if (latestTime <= lastReadTime) {
                    return 0;
                }
            } catch (e) {
                // Ignore storage errors
            }
            return serverCount || 0;
        }

        const notificationCount = ref(
            computeUnreadCount(page.props?.auth?.notifications_count, page.props?.auth?.notifications_latest_at)
        );
        const avatarError = ref(false);
        const showNotifications = ref(false);
        let initialDark = false;
        try {
            initialDark = localStorage.getItem('theme') === 'dark' || document.documentElement.getAttribute('data-theme') === 'dark';
        } catch (e) {}
        const isDark = ref(initialDark);

        const form = useForm();

        watch(
            () => [page.props?.auth?.notifications_count, page.props?.auth?.notifications_latest_at],
            ([newCount, latestAt]) => {
                notificationCount.value = computeUnreadCount(newCount, latestAt);
            }
        );

        watch(() => page.props?.auth?.avatar, () => {
            avatarError.value = false;
        });

        function getInitial() {
            const name = page.props?.auth?.user || 'U';
            return name.charAt(0).toUpperCase();
        }

        function toggleTheme() {
            isDark.value = !isDark.value;
            const next = isDark.value ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', next);
            localStorage.setItem('theme', next);
        }

        function toggleNotifications() {
            showNotifications.value = !showNotifications.value;
            if (showNotifications.value) {
                notificationCount.value = 0;
                localStorage.setItem('notifications_last_read', new Date().toISOString());
                fetch('/notifications/read-all', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                    }
                }).catch(() => {});
            }
        }

        function logout() {
            form.post('/logout', {
                onSuccess: () => {
                    window.location.href = '/login';
                }
            });
        }

        return {
            drawerOpen,
            openDrawer,
            closeDrawer,
            toggleDrawer,
            notificationCount,
            avatarError,
            showNotifications,
            isDark,
            toggleTheme,
            getInitial,
            toggleNotifications,
            logout,
        };
    },
};
</script>

<style scoped>
.header {
    position: sticky;
    top: 0;
    z-index: 100;
    background: var(--bg-header);
    border-bottom: 1px solid var(--border-color);
    box-shadow: var(--shadow-sm);
    transition: background var(--transition-normal), border-color var(--transition-normal);
}

.header-container {
    max-width: 1400px;
    margin: 0 auto;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0 var(--space-5);
    min-height: 64px;
    gap: var(--space-4);
}

.header-left-group {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
}

.hamburger-btn {
    display: none;
}

.header-left {
    display: flex;
    align-items: center;
    gap: 12px;
    text-decoration: none;
    flex-shrink: 0;
}

.header-logo {
    width: 38px;
    height: 38px;
    object-fit: contain;
    flex-shrink: 0;
}

.header-branding {
    display: flex;
    flex-direction: column;
}

.header-title {
    font-size: 16px;
    font-weight: 700;
    color: #2d5f3f;
    letter-spacing: 1px;
    line-height: 1.2;
}

[data-theme="dark"] .header-title {
    color: #7fb89a;
}

.header-subtitle {
    font-size: 9px;
    color: var(--text-muted);
    letter-spacing: 0.5px;
}

/* Integrated Header Navigation */
.header-nav {
    display: flex;
    align-items: center;
    gap: 4px;
    flex: 1;
    justify-content: center;
}

.nav-tab {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border-radius: var(--radius-md);
    text-decoration: none;
    color: var(--text-secondary);
    font-size: 0.875rem;
    font-weight: 500;
    transition: all var(--transition-fast);
    white-space: nowrap;
}

.nav-tab:hover {
    color: var(--brand-primary);
    background: var(--bg-subtle);
}

.nav-tab.active {
    color: var(--brand-primary);
    background: var(--bg-subtle);
    font-weight: 600;
}

.nav-icon {
    display: flex;
    align-items: center;
}

.header-right {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-shrink: 0;
}

.live-sync-indicator {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 8px;
    border-radius: 12px;
    background: rgba(16, 185, 129, 0.08);
    border: 1px solid rgba(16, 185, 129, 0.2);
    font-size: 0.725rem;
    font-weight: 600;
    color: #059669;
    user-select: none;
}

.live-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #10b981;
    box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
    animation: pulse-green 2s infinite;
}

.live-sync-indicator.syncing .live-dot {
    background: #3b82f6;
    animation: pulse-blue 0.8s infinite;
}

.live-sync-indicator.syncing {
    color: #2563eb;
    background: rgba(59, 130, 246, 0.08);
    border-color: rgba(59, 130, 246, 0.2);
}

@keyframes pulse-green {
    0% {
        transform: scale(0.95);
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
    }
    70% {
        transform: scale(1);
        box-shadow: 0 0 0 4px rgba(16, 185, 129, 0);
    }
    100% {
        transform: scale(0.95);
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0);
    }
}

@keyframes pulse-blue {
    0% {
        transform: scale(0.95);
        box-shadow: 0 0 0 0 rgba(59, 130, 246, 0.7);
    }
    70% {
        transform: scale(1);
        box-shadow: 0 0 0 4px rgba(59, 130, 246, 0);
    }
    100% {
        transform: scale(0.95);
        box-shadow: 0 0 0 0 rgba(59, 130, 246, 0);
    }
}

.notification-container {
    position: relative;
}

.icon-button {
    width: 38px;
    height: 38px;
    border: none;
    border-radius: 50%;
    background: var(--bg-subtle);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    color: var(--text-secondary);
    transition: background var(--transition-fast), color var(--transition-fast);
    position: relative;
}

.icon-button:hover {
    background: var(--border-light);
    color: var(--text-primary);
}

.notification-badge {
    position: absolute;
    top: -2px;
    right: -2px;
    background: #dc3545;
    color: white;
    border-radius: 50%;
    width: 18px;
    height: 18px;
    font-size: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    border: 2px solid var(--bg-header);
}

.user-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: var(--brand-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    color: white;
    font-weight: bold;
    overflow: hidden;
    flex-shrink: 0;
}

.avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.avatar-initial {
    font-size: 15px;
    font-weight: bold;
    color: white;
}

.user-name {
    color: var(--text-secondary);
    font-size: 14px;
    font-weight: 500;
    max-width: 120px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Slide-Out Navigation Drawer */
.drawer-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 9998;
    backdrop-filter: blur(2px);
    -webkit-backdrop-filter: blur(2px);
}

.nav-drawer {
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    width: 280px;
    max-width: 85vw;
    height: 100vh;
    background: var(--bg-surface);
    z-index: 9999;
    display: flex;
    flex-direction: column;
    box-shadow: var(--shadow-lg);
    border-right: 1px solid var(--border-color);
    overflow: hidden;
}

/* Drawer Transitions */
.drawer-fade-enter-active,
.drawer-fade-leave-active {
    transition: opacity 0.25s ease;
}

.drawer-fade-enter-from,
.drawer-fade-leave-to {
    opacity: 0;
}

.drawer-slide-enter-active,
.drawer-slide-leave-active {
    transition: transform 0.28s cubic-bezier(0.16, 1, 0.3, 1);
}

.drawer-slide-enter-from,
.drawer-slide-leave-to {
    transform: translateX(-100%);
}

/* Drawer Header */
.drawer-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: var(--space-4);
    border-bottom: 1px solid var(--border-color);
    background: var(--bg-subtle);
    min-height: 72px;
    gap: 12px;
}

.drawer-user-info {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
    flex: 1;
}

.drawer-avatar {
    width: 44px;
    height: 44px;
    min-width: 44px;
    min-height: 44px;
    border-radius: 50%;
    background: var(--brand-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: bold;
    overflow: hidden;
    flex-shrink: 0;
}

.drawer-user-details {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
    overflow: hidden;
}

.drawer-user-name {
    font-size: 0.95rem;
    font-weight: 600;
    color: var(--text-primary);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.drawer-role-badge {
    display: inline-block;
    align-self: flex-start;
    font-size: 0.72rem;
    font-weight: 600;
    padding: 2px 8px;
    border-radius: var(--radius-full);
    background: rgba(45, 95, 63, 0.12);
    color: var(--brand-primary);
    line-height: 1.3;
}

[data-theme="dark"] .drawer-role-badge {
    background: rgba(111, 184, 148, 0.2);
    color: var(--brand-primary-light);
}

.drawer-close-btn {
    width: 44px;
    height: 44px;
    min-width: 44px;
    min-height: 44px;
    flex-shrink: 0;
}

/* Drawer Navigation List */
.drawer-nav-list {
    flex: 1;
    overflow-y: auto;
    padding: var(--space-3) var(--space-2);
    display: flex;
    flex-direction: column;
    gap: 4px;
    -webkit-overflow-scrolling: touch;
}

.drawer-nav-item {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 44px;
    padding: 10px 14px;
    border-radius: var(--radius-md);
    text-decoration: none;
    color: var(--text-secondary);
    font-size: 0.925rem;
    font-weight: 500;
    transition: all var(--transition-fast);
}

.drawer-nav-item:hover {
    color: var(--brand-primary);
    background: var(--bg-subtle);
}

.drawer-nav-item.active {
    color: var(--brand-primary);
    background: var(--bg-subtle);
    font-weight: 600;
}

.drawer-nav-item .nav-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    color: inherit;
    flex-shrink: 0;
}

.drawer-nav-item .nav-text {
    flex: 1;
}

/* Drawer Footer */
.drawer-footer {
    padding: var(--space-4);
    border-top: 1px solid var(--border-color);
    background: var(--bg-subtle);
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.drawer-logout-form {
    width: 100%;
}

.drawer-logout-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    min-height: 44px;
    padding: 10px 16px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    background: var(--bg-surface);
    color: #ef4444;
    font-size: 0.9rem;
    font-weight: 600;
    cursor: pointer;
    transition: all var(--transition-fast);
}

.drawer-logout-btn:hover {
    background: rgba(239, 68, 68, 0.08);
    border-color: rgba(239, 68, 68, 0.25);
}

.drawer-system-label {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 2px;
    text-align: center;
}

.drawer-system-logo {
    width: 32px;
    height: 32px;
    object-fit: contain;
    margin-bottom: 4px;
}

.drawer-system-label .system-name {
    font-size: 0.75rem;
    font-weight: 700;
    color: var(--text-muted);
    letter-spacing: 0.5px;
}

.drawer-system-label .system-desc {
    font-size: 0.7rem;
    color: var(--text-muted);
}

@media (max-width: 1024px) {
    .header-container {
        padding: 0 var(--space-3);
    }
    
    .nav-tab {
        padding: 7px 10px;
        font-size: 0.813rem;
        gap: 4px;
    }
}

@media (max-width: 860px) {
    .header-container {
        flex-wrap: nowrap;
        min-height: 56px;
        padding: 0 var(--space-3);
        gap: var(--space-2);
    }

    .hamburger-btn {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        min-width: 44px;
        min-height: 44px;
    }

    .header-nav {
        display: none !important;
    }

    .user-name {
        display: none;
    }

    .icon-button {
        width: 44px;
        height: 44px;
        min-width: 44px;
        min-height: 44px;
    }

    .user-avatar {
        width: 44px;
        height: 44px;
        min-width: 44px;
        min-height: 44px;
    }
}

@media (max-width: 480px) {
    .header-container {
        padding: 0 var(--space-2);
        gap: var(--space-1);
    }

    .header-subtitle {
        display: none;
    }

    .header-right {
        gap: 6px;
    }

    .live-text {
        display: none;
    }

    .live-sync-indicator {
        padding: 4px 6px;
    }
}
</style>

