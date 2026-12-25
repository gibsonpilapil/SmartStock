<template>
    <AppLayout>
        <Head title="User Management & Audit Trail" />
        <div class="page-header">
            <div>
                <h1>User Management</h1>
                <p class="header-sub">Manage existing system accounts, roles, and status</p>
            </div>
            <div class="header-actions">
                <Link href="/members/create" class="btn-submit">
                    <Icon name="plus" :size="16" /> Add User / Member
                </Link>
            </div>
        </div>

        <div v-if="$page.props.flash?.success" class="alert alert-success">
            {{ $page.props.flash?.success }}
        </div>

        <!-- Sub Tabs -->
        <div class="user-tabs-bar">
            <button 
                class="user-tab-btn" 
                :class="{ active: activeTab === 'users' }" 
                @click="activeTab = 'users'"
            >
                <Icon name="users" :size="16" />
                <span>User Accounts ({{ users.length }})</span>
            </button>
            <button 
                class="user-tab-btn" 
                :class="{ active: activeTab === 'audit' }" 
                @click="activeTab = 'audit'"
            >
                <Icon name="history" :size="16" />
                <span>Audit Trail & Activity Logs ({{ (activityLogs || []).length }})</span>
            </button>
        </div>

        <!-- Tab 1: User Accounts -->
        <div v-if="activeTab === 'users'" class="card">
            <div class="card-header">
                <h3 class="card-title"><Icon name="users" /> Registered System Users ({{ filteredUsers.length }})</h3>
                <div class="header-filters-row">
                    <div class="search-bar">
                        <span class="search-icon"><Icon name="search" :size="16" /></span>
                        <input 
                            type="text" 
                            v-model="userSearch" 
                            placeholder="Search by name, email, or phone..." 
                            class="search-input"
                        >
                    </div>
                    <select v-model="selectedRole" class="role-select">
                        <option value="">All Roles</option>
                        <option value="Cashier">Cashier</option>
                        <option value="Staff">Staff</option>
                        <option value="Member">Member</option>
                        <option value="Manager">Manager</option>
                        <option value="Admin">Admin</option>
                    </select>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="user in filteredUsers" :key="user.id">
                            <td class="font-semibold">{{ user.name }}</td>
                            <td>{{ user.email }}</td>
                            <td>{{ user.phone || 'N/A' }}</td>
                            <td>
                                <span class="status-badge" :class="getRoleClass(user.role)">
                                    {{ user.role }}
                                </span>
                            </td>
                            <td>
                                <span class="status-badge" :class="getStatusClass(user.status)">
                                    {{ user.status }}
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <template v-if="$page.props.auth?.role === 'Admin' || user.role !== 'Admin'">
                                        <Link :href="`/users/${user.id}/edit`" class="btn-icon" title="Edit User">
                                            <Icon name="pencil" :size="14" />
                                        </Link>
                                        <Link
                                            v-if="$page.props.auth?.role === 'Admin' && user.id !== $page.props.auth?.id"
                                            :href="`/users/${user.id}/reset-password`"
                                            class="btn-icon btn-reset"
                                            title="Reset Password">
                                            <Icon name="rotate-ccw" :size="14" />
                                        </Link>
                                        <button 
                                            v-if="user.id !== $page.props.auth?.id" 
                                            @click="confirmDelete(user.id)" 
                                            class="btn-icon btn-delete" 
                                            title="Delete User"
                                        >
                                            <Icon name="trash-2" :size="14" />
                                        </button>
                                    </template>
                                    <span v-else class="badge-protected" title="Admin accounts can only be modified by Administrators">
                                        <Icon name="shield-check" :size="14" />
                                    </span>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="filteredUsers.length === 0">
                            <td colspan="6" class="text-center py-8 text-muted">
                                No accounts found matching your filter.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tab 2: Activity Logs & Audit Trail -->
        <div v-else class="card">
            <div class="card-header">
                <h3 class="card-title"><Icon name="shield-check" /> Real-time System Activity Trail</h3>
                <div class="search-bar">
                    <span class="search-icon"><Icon name="search" :size="16" /></span>
                    <input 
                        type="text" 
                        v-model="auditSearch" 
                        placeholder="Search logs by staff, action, or description..."
                        class="search-input"
                    >
                </div>
            </div>

            <div class="table-responsive">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>User / Staff</th>
                            <th>Action</th>
                            <th>Target</th>
                            <th>Details & Changes</th>
                            <th>IP Address</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="log in filteredAuditLogs" :key="log.id">
                            <td class="text-xs text-muted font-mono whitespace-nowrap">
                                {{ formatTimestamp(log.created_at) }}
                            </td>
                            <td>
                                <div class="font-semibold text-sm">{{ log.user ? log.user.name : 'System' }}</div>
                                <div class="text-xs text-muted">{{ log.user ? log.user.role : 'Automated' }}</div>
                            </td>
                            <td>
                                <span :class="['action-pill', `action-${log.action}`]">
                                    {{ log.action.toUpperCase() }}
                                </span>
                            </td>
                            <td class="font-medium text-xs">
                                {{ log.model }} #{{ log.model_id }}
                            </td>
                            <td class="text-sm">
                                {{ log.description }}
                            </td>
                            <td class="text-xs text-muted font-mono">
                                {{ log.ip_address || '127.0.0.1' }}
                            </td>
                        </tr>
                        <tr v-if="filteredAuditLogs.length === 0">
                            <td colspan="6" class="text-center py-8 text-muted">
                                No activity logs found matching your query.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Delete Confirmation -->
        <ConfirmDialog
            :open="deleteModal"
            title="Delete User"
            message="Are you sure you want to delete this user? This action cannot be undone."
            confirm-text="Delete"
            @confirm="handleDelete"
            @cancel="deleteModal = false"
        />
    </AppLayout>
</template>

<script>
import { Link } from '@inertiajs/vue3';
import { router } from '@inertiajs/vue3';
import AppLayout from '@Layouts/AppLayout.vue';
import Icon from '@Components/UI/Icon.vue';
import ConfirmDialog from '@Components/UI/ConfirmDialog.vue';

export default {
    components: {
        ConfirmDialog,
        Link,
        AppLayout,
        Icon,
    },
    props: {
        users: Array,
        activityLogs: Array,
    },
    data() {
        return {
            activeTab: 'users',
            userSearch: '',
            selectedRole: '',
            auditSearch: '',
            deleteModal: false,
            deleteId: null,
            deleting: false,
        };
    },
    computed: {
        filteredUsers() {
            let list = this.users || [];
            if (this.selectedRole) {
                list = list.filter(u => u.role === this.selectedRole);
            }
            if (this.userSearch) {
                const q = this.userSearch.toLowerCase().trim();
                list = list.filter(u => 
                    (u.name && u.name.toLowerCase().includes(q)) ||
                    (u.email && u.email.toLowerCase().includes(q)) ||
                    (u.phone && u.phone.toLowerCase().includes(q)) ||
                    (u.role && u.role.toLowerCase().includes(q))
                );
            }
            return list;
        },
        filteredAuditLogs() {
            const logs = this.activityLogs || [];
            if (!this.auditSearch) return logs;
            const q = this.auditSearch.toLowerCase().trim();
            return logs.filter(log => 
                (log.user && log.user.name.toLowerCase().includes(q)) ||
                (log.action && log.action.toLowerCase().includes(q)) ||
                (log.description && log.description.toLowerCase().includes(q)) ||
                (log.model && log.model.toLowerCase().includes(q))
            );
        }
    },
    methods: {
        formatTimestamp(ts) {
            if (!ts) return 'N/A';
            const d = new Date(ts);
            return d.toLocaleString('en-US', {
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            });
        },
        getRoleClass(role) {
            return {
                'status-high': role === 'Admin',
                'status-medium': role === 'Manager',
                'status-low': role === 'Cashier',
            };
        },
        getStatusClass(status) {
            return {
                'status-high': status === 'Active',
                'status-low': status === 'Inactive',
            };
        },
        confirmDelete(userId) {
            this.deleteId = userId;
            this.deleteModal = true;
        },
        handleDelete() {
            if (!this.deleteId) return;
            this.deleting = true;
            router.delete(`/users/${this.deleteId}`, {
                onSuccess: () => {
                    this.deleteModal = false;
                    this.deleteId = null;
                    this.deleting = false;
                },
                onError: () => {
                    this.deleting = false;
                },
            });
        }
    }
};
</script>

<style scoped>
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: var(--space-4);
    padding: var(--space-4) 0;
    flex-wrap: wrap;
    gap: 12px;
}

.page-header h1 {
    font-size: 1.875rem;
    font-weight: 700;
    color: var(--gray-800);
    margin: 0 0 4px 0;
}

.header-sub {
    font-size: 0.875rem;
    color: var(--text-muted);
    margin: 0;
}

/* User Tabs Bar */
.user-tabs-bar {
    display: flex;
    gap: 12px;
    margin-bottom: var(--space-4);
}

.user-tab-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 18px;
    border-radius: var(--radius-md);
    background: var(--bg-surface);
    border: 1px solid var(--border-color);
    color: var(--text-muted);
    font-weight: 600;
    font-size: 0.875rem;
    cursor: pointer;
    transition: all var(--transition-normal);
}

.user-tab-btn:hover {
    background: var(--bg-subtle, var(--gray-50));
    color: var(--text-primary);
}

.user-tab-btn.active {
    background: var(--brand-primary);
    color: #ffffff;
    border-color: var(--brand-primary);
    box-shadow: var(--shadow-sm);
}

.header-filters-row {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.role-select {
    padding: 8px 12px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    background: var(--bg-surface);
    color: var(--text-primary);
    font-size: 0.875rem;
    cursor: pointer;
}

.badge-protected {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--text-muted);
    padding: 4px;
}

/* Action Pills */
.action-pill {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 4px;
    font-size: 0.688rem;
    font-weight: 700;
    letter-spacing: 0.3px;
}

.action-create { background: #dcfce7; color: #15803d; }
.action-update { background: #e0f2fe; color: #0369a1; }
.action-delete { background: #fee2e2; color: #b91c1c; }
.action-stock_in { background: #dcfce7; color: #166534; }
.action-stock_out { background: #fef3c7; color: #92400e; }
.action-waste { background: #fee2e2; color: #991b1b; }
.action-audit { background: #f3e8ff; color: #6b21a8; }
.action-diagnostic { background: #e0e7ff; color: #3730a3; }

.header-actions {
    display: flex;
    gap: var(--space-3);
}

.action-buttons {
    display: flex;
    gap: var(--space-2);
}

.btn-reset {
    background: #fef3c7;
    color: #d97706;
    border: none;
    cursor: pointer;
    transition: var(--transition-fast);
}

.btn-reset:hover {
    background: #fde68a;
}

.btn-delete {
    background: #fee2e2;
    color: #dc2626;
    border: none;
    cursor: pointer;
    transition: var(--transition-fast);
}

.btn-delete:hover {
    background: #fecaca;
}

.alert {
    padding: 12px 16px;
    border-radius: 8px;
    margin-bottom: 16px;
    font-weight: 500;
}

.alert-success {
    background: #d1fae5;
    color: #065f46;
}

/* Modal Styles */
.modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 1000;
    padding: 20px;
}

.modal-content {
    background: var(--bg-surface);
    border-radius: 16px;
    padding: 24px;
    max-width: 400px;
    width: 100%;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

.modal-title {
    font-size: 1.25rem;
    font-weight: 700;
    margin-bottom: 12px;
}

.modal-text {
    color: var(--text-muted);
    margin-bottom: 24px;
    line-height: 1.5;
}

.modal-actions {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
}

.btn-cancel {
    padding: 10px 20px;
    background: var(--bg-subtle);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
    color: var(--text-secondary);
}

.btn-danger {
    padding: 10px 20px;
    background: #dc2626;
    color: white;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
}

.btn-danger:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.table-responsive {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        gap: var(--space-3);
        align-items: flex-start;
    }

    .header-actions {
        width: 100%;
    }

    .header-actions .btn-submit,
    .header-actions .btn-secondary-action {
        width: 100%;
        justify-content: center;
        min-height: 44px;
    }

    .search-bar {
        width: 100%;
        max-width: 100%;
    }
    
    .table-responsive {
        font-size: 0.875rem;
    }
}
</style>