<template>
    <AppLayout>
        <Head title="Settings" />
        
        <div class="card settings-card">
            <div class="card-header">
                <h3 class="card-title">
                    <Icon name="settings" :size="20" />
                    System Settings
                </h3>
            </div>

            <!-- Flash Alerts -->
            <div v-if="$page.props.flash?.success" class="alert alert-success">
                <Icon name="check-circle-2" :size="16" />
                <span>{{ $page.props.flash?.success }}</span>
            </div>
            <div v-if="$page.props.flash?.info" class="alert alert-info">
                <Icon name="info" :size="16" />
                <span>{{ $page.props.flash?.info }}</span>
            </div>
            <div v-if="$page.props.errors && Object.keys($page.props.errors).length > 0" class="alert alert-danger">
                <Icon name="alert-triangle" :size="18" />
                <div class="alert-errors">
                    <div v-for="(error, key) in $page.props.errors" :key="key">{{ error }}</div>
                </div>
            </div>
            
            <form @submit.prevent="submit" class="settings-form">
                <!-- Profile Section -->
                <div class="settings-section">
                    <div class="section-header">
                        <h4><Icon name="user" :size="18" /> Profile Settings</h4>
                        <p class="section-desc">Manage your public display name, email, and avatar profile picture.</p>
                    </div>
                    
                    <div class="avatar-row">
                        <div class="profile-avatar-upload" @click="triggerAvatarInput" title="Click to change avatar">
                            <img v-if="form.avatar && !isAvatarFile && !avatarError" :src="`/storage/${form.avatar}`" alt="Avatar" class="avatar-img" @error="avatarError = true">
                            <img v-else-if="isAvatarFile" :src="avatarPreview" alt="Avatar" class="avatar-img">
                            <span v-else class="avatar-initial">{{ getInitial() }}</span>
                            <div class="avatar-overlay"><Icon name="camera" :size="14" /> Change</div>
                        </div>
                        <div class="avatar-info">
                            <button type="button" class="btn-cancel btn-sm" @click="triggerAvatarInput">
                                <Icon name="upload" :size="14" /> Upload New Photo
                            </button>
                            <button v-if="form.avatar" type="button" class="btn-remove-avatar" @click="removeAvatar">
                                <Icon name="trash-2" :size="14" /> Remove Photo
                            </button>
                            <span class="avatar-hint">JPG, PNG, GIF up to 5MB</span>
                        </div>
                    </div>
                    
                    <!-- Hidden file input for avatar -->
                    <input 
                        ref="avatarInput"
                        type="file"
                        accept="image/*"
                        @change="handleAvatarChange"
                        style="display: none"
                    >
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Display Name *</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="user" :size="16" /></span>
                                <input 
                                    type="text" 
                                    v-model="form.display_name" 
                                    placeholder="Enter your display name"
                                    class="form-input"
                                    required
                                >
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Email Address *</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="mail" :size="16" /></span>
                                <input 
                                    type="email" 
                                    v-model="form.email" 
                                    placeholder="your.email@example.com"
                                    class="form-input"
                                    required
                                >
                            </div>
                        </div>
                    </div>

                    <div v-if="$page.props.auth?.role === 'Manager'" class="form-group">
                        <label class="form-label">Store / Branch Name</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="home" :size="16" /></span>
                            <input
                                type="text"
                                v-model="form.store_name"
                                class="form-input"
                                placeholder="e.g. Barangay Alpha SLP Store"
                            />
                        </div>
                        <span class="form-hint">Displayed on printed and mobile receipts for your store's sales.</span>
                    </div>
                </div>

                <!-- Notification Settings -->
                <div class="settings-section">
                    <div class="section-header">
                        <h4><Icon name="bell" :size="18" /> Notification Settings</h4>
                        <p class="section-desc">Configure automated stock warnings and email alerts.</p>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Low Stock Threshold (Units)</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="alert-triangle" :size="16" /></span>
                                <input 
                                    type="number" 
                                    v-model="form.low_stock_threshold" 
                                    class="form-input"
                                    min="1"
                                    placeholder="Items below this will trigger alerts"
                                >
                            </div>
                            <span class="field-hint">Products with quantity at or below this value will be flagged as Low Stock.</span>
                        </div>
                    </div>
                    
                    <div class="checkbox-list">
                        <label class="checkbox-item">
                            <input type="checkbox" v-model="form.email_low_stock">
                            <div class="checkbox-text">
                                <div class="checkbox-title">Email alerts for low stock</div>
                                <div class="checkbox-subtitle">Receive an automated notification when items reach low stock levels</div>
                            </div>
                        </label>
                        <label class="checkbox-item">
                            <input type="checkbox" v-model="form.email_daily_report">
                            <div class="checkbox-text">
                                <div class="checkbox-title">Daily inventory reports</div>
                                <div class="checkbox-subtitle">Get a daily digest summarizing inventory valuations and movements</div>
                            </div>
                        </label>
                        <label class="checkbox-item">
                            <input type="checkbox" v-model="form.email_transaction_alerts">
                            <div class="checkbox-text">
                                <div class="checkbox-title">Transaction alerts</div>
                                <div class="checkbox-subtitle">Get alerted immediately when major stock outs or adjustments occur</div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Security Settings -->
                <div class="settings-section">
                    <div class="section-header">
                        <h4><Icon name="lock" :size="18" /> Security Settings</h4>
                        <p class="section-desc">Manage your password, login security, and session timeouts.</p>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Current Password</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="lock" :size="16" /></span>
                            <input 
                                type="password" 
                                v-model="form.current_password" 
                                placeholder="Enter current password to set a new one"
                                class="form-input"
                                autocomplete="current-password"
                            >
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">New Password</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="lock" :size="16" /></span>
                                <input 
                                    type="password" 
                                    v-model="form.password" 
                                    placeholder="Min 8 characters"
                                    class="form-input"
                                    autocomplete="new-password"
                                >
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Confirm New Password</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="check-circle-2" :size="16" /></span>
                                <input 
                                    type="password" 
                                    v-model="form.password_confirmation" 
                                    placeholder="Confirm new password"
                                    class="form-input"
                                    autocomplete="new-password"
                                >
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Session Timeout (minutes)</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="clock" :size="16" /></span>
                                <input 
                                    type="number" 
                                    v-model="form.session_timeout" 
                                    class="form-input"
                                    min="5"
                                    max="120"
                                >
                            </div>
                            <span class="field-hint">Auto log-out inactive sessions after this duration (5-120 minutes).</span>
                        </div>
                    </div>
                    
                    <div class="checkbox-list">
                        <label class="checkbox-item">
                            <input type="checkbox" v-model="form.require_2fa">
                            <div class="checkbox-text">
                                <div class="checkbox-title">Enable two-factor authentication (2FA)</div>
                                <div class="checkbox-subtitle">Require an authentication code for extra account protection</div>
                            </div>
                        </label>
                        <label class="checkbox-item">
                            <input type="checkbox" v-model="form.email_login_notifications">
                            <div class="checkbox-text">
                                <div class="checkbox-title">Email notifications for login attempts</div>
                                <div class="checkbox-subtitle">Receive an email whenever a sign-in is detected from a new device</div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Data Management -->
                <div class="settings-section">
                    <div class="section-header">
                        <h4><Icon name="clipboard-list" :size="18" /> Data Management & Maintenance</h4>
                        <p class="section-desc">Export backups, clear application cache, and maintain database health.</p>
                    </div>
                    
                    <div class="data-actions-grid">
                        <div class="data-action-card">
                            <div class="data-action-info">
                                <div class="data-action-title">Export All Data</div>
                                <div class="data-action-desc">Download complete JSON dump of products, transactions, and categories</div>
                            </div>
                            <button type="button" class="btn-cancel btn-sm" @click="exportData">
                                <Icon name="download" :size="15" /> Export All Data
                            </button>
                        </div>

                        <div class="data-action-card">
                            <div class="data-action-info">
                                <div class="data-action-title">Clear System Cache</div>
                                <div class="data-action-desc">Flush cached views, application configurations, and route states</div>
                            </div>
                            <button type="button" class="btn-danger-outline btn-sm" @click="clearCache">
                                <Icon name="trash-2" :size="15" /> Clear Cache
                            </button>
                        </div>

                        <div class="data-action-card danger-card" v-if="$page.props.auth && $page.props.auth.role === 'Admin'">
                            <div class="data-action-info">
                                <div class="data-action-title">Full System Reset</div>
                                <div class="data-action-desc">Delete ALL products, stock logs, sales, purchases, SLP members and every non-Admin account (e.g. for client handover). Backup copies of the main tables are saved in the database first. Only Admin accounts remain.</div>
                            </div>
                            <button type="button" class="btn-danger-solid btn-sm" @click="openFullReset">
                                <Icon name="alert-triangle" :size="15" /> Full Reset
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Push Notifications & Mobile Device Health -->
                <div class="settings-section">
                    <div class="section-header">
                        <div class="section-title-row">
                            <h4><Icon name="smartphone" :size="18" /> Mobile Devices & Push Notifications</h4>
                            <button type="button" class="btn-test-push" :disabled="sendingTestPush" @click="sendTestPush">
                                <Icon name="send" :size="14" />
                                <span>{{ sendingTestPush ? 'Sending...' : 'Send Test Notification' }}</span>
                            </button>
                        </div>
                        <p class="section-desc">Active Expo push tokens registered on mobile devices for instant low-stock and expiry alerts.</p>
                    </div>

                    <div v-if="(pushDevices || []).length > 0" class="table-responsive push-devices-table">
                        <table class="inventory-table">
                            <thead>
                                <tr>
                                    <th>Device / OS</th>
                                    <th>User Account</th>
                                    <th>Push Token</th>
                                    <th>Status</th>
                                    <th>Last Active</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="dev in pushDevices" :key="dev.id">
                                    <td class="font-semibold">
                                        <span class="device-pill" :class="dev.device_type">
                                            {{ dev.device_type === 'ios' ? '🍏 iOS' : '🤖 Android' }}
                                        </span>
                                        <span class="device-name">{{ dev.device_name || 'Mobile Phone' }}</span>
                                    </td>
                                    <td>{{ dev.user ? dev.user.name : 'Unknown' }}</td>
                                    <td class="font-mono text-xs text-muted max-w-xs truncate">
                                        {{ dev.token_preview || 'N/A' }}
                                    </td>
                                    <td>
                                        <span class="status-badge" :class="dev.is_active ? 'status-high' : 'status-low'">
                                            {{ dev.is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </td>
                                    <td class="text-xs text-muted">{{ formatDate(dev.updated_at) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="empty-devices-box">
                        <Icon name="smartphone" :size="24" />
                        <span>No mobile devices registered yet. Open and log in on the Expo mobile app to register device token.</span>
                    </div>
                </div>

                <!-- System Health & Stats -->
                <div class="settings-section" v-if="systemStats">
                    <div class="section-header">
                        <h4><Icon name="cpu" :size="18" /> System Architecture & Environment</h4>
                        <p class="section-desc">Technical specifications and live environment metadata.</p>
                    </div>
                    
                    <div class="system-stats-grid">
                        <div class="system-stat-item">
                            <span class="sys-label">Total Products:</span>
                            <span class="sys-val">{{ systemStats.total_products }}</span>
                        </div>
                        <div class="system-stat-item">
                            <span class="sys-label">Total Transactions:</span>
                            <span class="sys-val">{{ systemStats.total_transactions }}</span>
                        </div>
                        <div class="system-stat-item">
                            <span class="sys-label">Active Users:</span>
                            <span class="sys-val">{{ systemStats.total_users }}</span>
                        </div>
                        <div class="system-stat-item">
                            <span class="sys-label">Push Endpoints:</span>
                            <span class="sys-val">{{ systemStats.active_devices }}</span>
                        </div>
                        <div class="system-stat-item">
                            <span class="sys-label">PHP Engine:</span>
                            <span class="sys-val font-mono">{{ systemStats.php_version }}</span>
                        </div>
                        <div class="system-stat-item">
                            <span class="sys-label">Laravel Framework:</span>
                            <span class="sys-val font-mono">{{ systemStats.laravel_version }}</span>
                        </div>
                    </div>
                </div>

                <!-- Form Submit Footer -->
                <div class="form-actions">
                    <button type="button" class="btn-cancel" @click="resetSettings">
                        <Icon name="refresh-cw" :size="15" /> Reset Defaults
                    </button>
                    <button type="submit" class="btn-submit" :disabled="form.processing">
                        <span v-if="!form.processing" class="btn-inner">
                            <Icon name="check" :size="16" /> Save Settings
                        </span>
                        <span v-else class="btn-inner">
                            <div class="spinner"></div>
                            Saving...
                        </span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Full Reset Confirmation (Admin only) -->
        <div v-if="fullResetOpen" class="reset-backdrop" @click.self="fullResetOpen = false">
            <div class="reset-modal">
                <h4><Icon name="alert-triangle" :size="18" /> Full System Reset</h4>
                <p>
                    This permanently deletes <strong>all products, stock logs, sales, purchases,
                    SLP members (including their points and store credit) and every Manager,
                    Cashier, Staff and Member account</strong>. Only Admin accounts remain.
                    Backup copies of the main tables are saved inside the database first
                    (<code>*_backup_*</code> tables), but treat this as irreversible.
                </p>
                <label class="reset-label">
                    Type <strong>RESET</strong> to confirm
                    <input type="text" v-model="fullResetText" placeholder="RESET" class="form-input" autocomplete="off" />
                </label>
                <div class="reset-actions">
                    <button type="button" class="btn-cancel btn-sm" @click="fullResetOpen = false">Cancel</button>
                    <button type="button" class="btn-danger-solid btn-sm" :disabled="fullResetText !== 'RESET' || fullResetBusy" @click="runFullReset">
                        {{ fullResetBusy ? 'Resetting…' : 'Delete Everything' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Confirmation Dialog -->
        <ConfirmDialog
            :open="confirmOpen"
            :title="confirmTitle"
            :message="confirmMessage"
            :confirm-text="confirmActionText"
            :icon="confirmIcon"
            @confirm="runConfirmed"
            @cancel="confirmOpen = false"
        />
    </AppLayout>
</template>

<script>
import { useForm } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import AppLayout from '@Layouts/AppLayout.vue';
import Icon from '@Components/UI/Icon.vue';
import ConfirmDialog from '@Components/UI/ConfirmDialog.vue';
import { router } from '@inertiajs/vue3';

export default {
    components: {
        AppLayout,
        Icon,
        ConfirmDialog,
    },
    props: {
        settings: Object,
        pushDevices: Array,
        systemStats: Object,
        links: Array,
    },
    setup(props) {
        const avatarInput = ref(null);
        const avatarError = ref(false);
        const sendingTestPush = ref(false);

        const form = useForm({
            display_name: props.settings?.display_name || '',
            store_name: props.settings?.store_name || '',
            email: props.settings?.email || '',
            phone: props.settings?.phone || '',
            avatar: props.settings?.avatar || '',
            low_stock_threshold: props.settings?.low_stock_threshold || 10,
            email_low_stock: props.settings?.email_low_stock ?? true,
            email_daily_report: props.settings?.email_daily_report ?? false,
            email_transaction_alerts: props.settings?.email_transaction_alerts ?? true,
            session_timeout: props.settings?.session_timeout || 30,
            require_2fa: props.settings?.require_2fa ?? false,
            email_login_notifications: props.settings?.email_login_notifications ?? true,
            current_password: '',
            password: '',
            password_confirmation: '',
        });

        // Computed properties
        const isAvatarFile = computed(() => {
            return form.avatar && typeof form.avatar === 'object' && form.avatar.constructor.name === 'File';
        });

        const avatarPreview = computed(() => {
            if (isAvatarFile.value) {
                return URL.createObjectURL(form.avatar);
            }
            return null;
        });

        watch(() => props.settings?.avatar, (newAvatar) => {
            if (!isAvatarFile.value) {
                form.avatar = newAvatar || '';
                avatarError.value = false;
            }
        });

        function getInitial() {
            const name = props.settings?.display_name || window.pageProps?.auth?.user || 'User';
            return name.charAt(0).toUpperCase();
        }

        function handleAvatarChange(event) {
            const file = event.target.files[0];
            if (file) {
                form.avatar = file;
                avatarError.value = false;
            }
        }

        function triggerAvatarInput() {
            if (avatarInput.value) {
                avatarInput.value.click();
            }
        }

        function submit() {
            const formData = new FormData();
            
            formData.append('display_name', form.display_name);
            formData.append('store_name', form.store_name || '');
            formData.append('email', form.email);
            formData.append('low_stock_threshold', form.low_stock_threshold);
            formData.append('email_low_stock', form.email_low_stock ? '1' : '0');
            formData.append('email_daily_report', form.email_daily_report ? '1' : '0');
            formData.append('email_transaction_alerts', form.email_transaction_alerts ? '1' : '0');
            formData.append('session_timeout', form.session_timeout);
            formData.append('require_2fa', form.require_2fa ? '1' : '0');
            formData.append('email_login_notifications', form.email_login_notifications ? '1' : '0');
            
            if (form.current_password) {
                formData.append('current_password', form.current_password);
            }
            if (form.password) {
                formData.append('password', form.password);
                formData.append('password_confirmation', form.password_confirmation);
            }
            
            if (form.avatar instanceof File) {
                formData.append('avatar', form.avatar);
            }
            
            router.post('/settings', formData, {
                preserveScroll: true,
                onSuccess: (page) => {
                    const newAvatar = page?.props?.settings?.avatar ?? props.settings?.avatar;
                    form.avatar = newAvatar || '';
                    avatarError.value = false;
                    form.current_password = '';
                    form.password = '';
                    form.password_confirmation = '';
                },
                onFinish: () => {
                    form.current_password = '';
                    form.password = '';
                    form.password_confirmation = '';
                },
                onError: (errors) => {
                    console.error('Settings save errors:', errors);
                }
            });
        }

        function exportData() {
            window.location.href = '/settings/export-data';
        }

        const confirmOpen = ref(false);
        const confirmTitle = ref('');
        const confirmMessage = ref('');
        const confirmIcon = ref('alert-triangle');
        const confirmActionText = ref('Confirm');
        let pendingAction = null;

        function askConfirm(title, message, action, icon = 'alert-triangle', actionText = 'Confirm') {
            confirmTitle.value = title;
            confirmMessage.value = message;
            confirmIcon.value = icon;
            confirmActionText.value = actionText;
            pendingAction = action;
            confirmOpen.value = true;
        }

        function runConfirmed() {
            if (pendingAction) pendingAction();
            confirmOpen.value = false;
            pendingAction = null;
        }

        const fullResetOpen = ref(false);
        const fullResetText = ref('');
        const fullResetBusy = ref(false);

        function openFullReset() {
            fullResetText.value = '';
            fullResetOpen.value = true;
        }

        function runFullReset() {
            if (fullResetText.value !== 'RESET') return;
            fullResetBusy.value = true;
            router.post('/settings/full-reset', { confirm: fullResetText.value }, {
                preserveScroll: true,
                onFinish: () => {
                    fullResetBusy.value = false;
                    fullResetOpen.value = false;
                },
            });
        }

        function clearCache() {
            askConfirm(
                'Clear Cache',
                'Are you sure you want to clear all cached data? This action cannot be undone.',
                () => { window.location.href = '/settings/clear-cache'; },
                'trash-2',
                'Clear'
            );
        }

        function resetSettings() {
            askConfirm(
                'Reset Settings',
                'Are you sure you want to reset all settings to default values?',
                () => { window.location.href = '/settings/reset'; },
                'refresh-cw',
                'Reset'
            );
        }

        function removeAvatar() {
            askConfirm(
                'Remove Avatar',
                'Are you sure you want to remove your avatar picture?',
                () => {
                    router.delete('/settings/avatar', {
                        preserveScroll: true,
                        onSuccess: () => {
                            form.avatar = '';
                            avatarError.value = false;
                        }
                    });
                },
                'user',
                'Remove'
            );
        }

        function sendTestPush() {
            sendingTestPush.value = true;
            router.post('/settings/test-notification', {}, {
                preserveScroll: true,
                onFinish: () => {
                    sendingTestPush.value = false;
                }
            });
        }

        function formatDate(dt) {
            if (!dt) return 'N/A';
            return new Date(dt).toLocaleDateString('en-US', {
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        }

        return {
            form,
            avatarInput,
            avatarError,
            isAvatarFile,
            avatarPreview,
            getInitial,
            handleAvatarChange,
            triggerAvatarInput,
            submit,
            exportData,
            clearCache,
            fullResetOpen,
            fullResetText,
            fullResetBusy,
            openFullReset,
            runFullReset,
            resetSettings,
            removeAvatar,
            sendTestPush,
            sendingTestPush,
            formatDate,
            confirmOpen,
            confirmTitle,
            confirmMessage,
            confirmIcon,
            confirmActionText,
            runConfirmed,
        };
    },
};
</script>

<style scoped>
.settings-card {
    max-width: 900px;
    margin: 0 auto var(--space-8);
}

.section-title-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}

.btn-test-push {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #3b82f6;
    color: #ffffff;
    border: none;
    padding: 6px 14px;
    border-radius: var(--radius-md);
    font-size: 0.813rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.btn-test-push:hover {
    background: #2563eb;
}

.btn-test-push:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.device-pill {
    display: inline-block;
    padding: 2px 6px;
    border-radius: 4px;
    font-size: 0.688rem;
    font-weight: 700;
    margin-right: 6px;
}

.device-pill.ios { background: #e0f2fe; color: #0284c7; }
.device-pill.android { background: #dcfce7; color: #16a34a; }

.empty-devices-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 24px;
    background: #f8fafc;
    border: 1px dashed #cbd5e1;
    border-radius: 8px;
    color: #64748b;
    gap: 8px;
    text-align: center;
    font-size: 0.875rem;
}

.table-responsive {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    width: 100%;
}

.system-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 12px;
    margin-top: 12px;
}

.system-stat-item {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    padding: 12px 16px;
    border-radius: 8px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.sys-label {
    font-size: 0.813rem;
    color: #64748b;
}

.sys-val {
    font-size: 0.938rem;
    font-weight: 700;
    color: #1e293b;
}

.settings-form {
    padding: var(--space-6) var(--space-8);
}

.alert {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    padding: var(--space-3) var(--space-4);
    margin: var(--space-4) var(--space-8) 0;
    border-radius: var(--radius-md);
    font-size: 0.875rem;
}

.alert-success {
    background: #ecfdf5;
    color: #065f46;
    border: 1px solid #a7f3d0;
}

.alert-info {
    background: #eff6ff;
    color: #1e40af;
    border: 1px solid #bfdbfe;
}

.alert-danger {
    background: #fef2f2;
    color: #991b1b;
    border: 1px solid #fecaca;
    align-items: flex-start;
}

.alert-errors {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.settings-section {
    margin-bottom: var(--space-8);
    padding-bottom: var(--space-8);
    border-bottom: 1px solid var(--border-color);
}

.settings-section:last-of-type {
    border-bottom: none;
    margin-bottom: var(--space-4);
    padding-bottom: 0;
}

.section-header {
    margin-bottom: var(--space-5);
}

.section-header h4 {
    margin: 0 0 var(--space-1) 0;
    color: var(--text-primary);
    font-size: 1.125rem;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: var(--space-2);
}

.section-desc {
    margin: 0;
    font-size: 0.813rem;
    color: var(--text-muted);
}

.avatar-row {
    display: flex;
    align-items: center;
    gap: var(--space-5);
    margin-bottom: var(--space-6);
    padding: var(--space-4);
    background: var(--bg-subtle);
    border-radius: var(--radius-lg);
    border: 1px solid var(--border-light);
}

.profile-avatar-upload {
    width: 80px;
    height: 80px;
    border-radius: var(--radius-full);
    position: relative;
    overflow: hidden;
    background: var(--brand-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 2rem;
    font-weight: bold;
    cursor: pointer;
    border: 3px solid var(--bg-surface);
    box-shadow: var(--shadow-sm);
    flex-shrink: 0;
    transition: var(--transition-normal);
}

.profile-avatar-upload:hover {
    transform: scale(1.04);
    border-color: var(--brand-primary-light);
}

.avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.avatar-initial {
    font-size: 2rem;
    font-weight: 700;
}

.avatar-overlay {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    background: rgba(0, 0, 0, 0.75);
    color: white;
    padding: 3px 0;
    font-size: 0.688rem;
    text-align: center;
    opacity: 0;
    transition: var(--transition-fast);
}

.profile-avatar-upload:hover .avatar-overlay {
    opacity: 1;
}

.avatar-info {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
    align-items: flex-start;
}

.avatar-hint {
    font-size: 0.75rem;
    color: var(--text-muted);
}

.btn-remove-avatar {
    background: transparent;
    border: none;
    color: var(--status-error);
    font-size: 0.813rem;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: var(--space-1);
    padding: 2px 0;
}

.btn-remove-avatar:hover {
    text-decoration: underline;
}

.btn-sm {
    padding: 6px 14px;
    font-size: 0.813rem;
}

.btn-export {
    background: var(--bg-surface);
    color: var(--brand-primary);
    border: 1px solid var(--brand-primary);
    padding: 8px 16px;
    border-radius: var(--radius-md);
    font-size: 0.875rem;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    transition: var(--transition-normal);
}

.btn-export:hover {
    background: var(--brand-primary);
    color: white;
}

.btn-danger-outline {
    background: var(--bg-surface);
    color: var(--status-error);
    border: 1px solid #fca5a5;
    padding: 6px 14px;
    border-radius: var(--radius-md);
    font-size: 0.813rem;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: var(--space-1.5);
    transition: var(--transition-normal);
}

.btn-danger-outline:hover {
    background: #fee2e2;
    border-color: var(--status-error);
}

.btn-danger-solid {
    background: #dc2626;
    color: #fff;
    border: 1px solid #dc2626;
    padding: 6px 14px;
    border-radius: var(--radius-md);
    font-size: 0.813rem;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: var(--space-1.5);
    transition: var(--transition-normal);
}

.btn-danger-solid:hover:not(:disabled) {
    background: #b91c1c;
}

.btn-danger-solid:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.data-action-card.danger-card {
    border-color: #fca5a5;
    background: #fef2f2;
}

.reset-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: var(--space-4);
    z-index: 1000;
}

.reset-modal {
    background: var(--bg-surface, #fff);
    color: var(--text-primary);
    width: 100%;
    max-width: 480px;
    border-radius: var(--radius-lg);
    padding: var(--space-5);
}

.reset-modal h4 {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #b91c1c;
    margin: 0 0 var(--space-3);
}

.reset-label {
    display: flex;
    flex-direction: column;
    gap: 6px;
    font-size: 0.875rem;
    margin-top: var(--space-3);
}

.reset-actions {
    display: flex;
    justify-content: flex-end;
    gap: var(--space-3);
    margin-top: var(--space-4);
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: var(--space-4);
}

.form-group {
    margin-bottom: var(--space-4);
}

.field-hint,
.form-hint {
    display: block;
    margin-top: var(--space-1);
    font-size: 0.75rem;
    color: var(--text-muted);
}

.checkbox-list {
    display: flex;
    flex-direction: column;
    gap: var(--space-3);
    margin-top: var(--space-2);
}

.checkbox-item {
    display: flex;
    align-items: flex-start;
    gap: var(--space-3);
    padding: var(--space-3) var(--space-4);
    background: var(--bg-subtle);
    border: 1px solid var(--border-light);
    border-radius: var(--radius-md);
    cursor: pointer;
    transition: var(--transition-normal);
}

.checkbox-item:hover {
    border-color: var(--border-color);
    background: var(--bg-surface);
}

.checkbox-item input[type="checkbox"] {
    margin-top: 3px;
    width: 1.125rem;
    height: 1.125rem;
    accent-color: var(--brand-primary);
    cursor: pointer;
    flex-shrink: 0;
}

.checkbox-text {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.checkbox-title {
    font-size: 0.875rem;
    font-weight: 600;
    color: var(--text-primary);
}

.checkbox-subtitle {
    font-size: 0.75rem;
    color: var(--text-muted);
}

.data-actions-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: var(--space-3);
}

.data-action-card {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: var(--space-4);
    background: var(--bg-subtle);
    border: 1px solid var(--border-light);
    border-radius: var(--radius-md);
    gap: var(--space-4);
}

.data-action-title {
    font-size: 0.875rem;
    font-weight: 600;
    color: var(--text-primary);
    margin-bottom: 2px;
}

.data-action-desc {
    font-size: 0.75rem;
    color: var(--text-muted);
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: var(--space-3);
    padding-top: var(--space-6);
    margin-top: var(--space-4);
    border-top: 1px solid var(--border-color);
}

.btn-inner {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
}

.spinner {
    display: inline-block;
    width: 14px;
    height: 14px;
    border: 2px solid transparent;
    border-top: 2px solid currentColor;
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

@media (max-width: 768px) {
    .card-header {
        flex-direction: column;
        align-items: flex-start;
        gap: var(--space-3);
    }

    .header-actions {
        width: 100%;
    }

    .header-actions .btn-export {
        width: 100%;
        justify-content: center;
        min-height: 44px;
    }

    .section-title-row {
        flex-direction: column;
        align-items: flex-start;
        gap: var(--space-2);
    }

    .btn-test-push {
        width: 100%;
        justify-content: center;
        min-height: 44px;
    }

    .avatar-row {
        flex-direction: column;
        align-items: flex-start;
        gap: var(--space-3);
    }

    .avatar-info {
        width: 100%;
    }

    .avatar-info .btn-cancel {
        width: 100%;
        justify-content: center;
        min-height: 44px;
    }

    .avatar-info .btn-remove-avatar {
        min-height: 44px;
        display: inline-flex;
        align-items: center;
    }

    .btn-export,
    .btn-test-push,
    .btn-submit,
    .btn-cancel,
    .btn-danger-outline,
    .btn-remove-avatar {
        min-height: 44px;
    }

    .settings-form {
        padding: var(--space-4);
    }
    
    .form-row {
        grid-template-columns: 1fr;
        gap: 0;
    }
    
    .data-action-card {
        flex-direction: column;
        align-items: flex-start;
        gap: var(--space-3);
    }
    
    .data-action-card button {
        width: 100%;
        justify-content: center;
        min-height: 44px;
    }
    
    .form-actions {
        flex-direction: column-reverse;
        gap: var(--space-2);
    }
    
    .form-actions button {
        width: 100%;
        justify-content: center;
        min-height: 44px;
    }
}
</style>
