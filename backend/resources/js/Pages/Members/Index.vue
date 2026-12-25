<template>
    <AppLayout>
        <Head title="SLP Members" />
        <div class="page-header">
            <div class="header-titles">
                <h1>SLP Members</h1>
                <p class="header-sub">Sustainable Livelihood Program members — earn points on purchase, redeem for store credit</p>
            </div>
            <div class="header-actions">
                <Link href="/users" class="btn-cancel" style="display: inline-flex; align-items: center; gap: 6px;">
                    <Icon name="users" :size="16" /> Manage Staff & Users
                </Link>
                <Link href="/members/create" class="btn-submit">
                    <Icon name="plus" :size="16" /> Add Member / Staff
                </Link>
            </div>
        </div>

        <div v-if="$page.props.flash?.success" class="alert alert-success">
            <span>{{ $page.props.flash?.success }}</span>
            <Link 
                v-if="$page.props.flash?.success?.includes('Cashier') || $page.props.flash?.success?.includes('Staff')" 
                href="/users" 
                style="margin-left: 8px; font-weight: 600; text-decoration: underline;"
            >
                → View in User Management
            </Link>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><Icon name="award" /> Registered Members ({{ members.total }})</h3>
                <form method="GET" class="search-bar">
                    <span class="search-icon"><Icon name="search" :size="16" /></span>
                    <input type="text" name="search" :value="search" placeholder="Search name, SLP ID, contact, or barcode..." class="search-input" />
                </form>
            </div>

            <div class="table-responsive">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>SLP ID</th>
                            <th>Contact</th>
                            <th>Points</th>
                            <th>Credit (₱)</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in members.data" :key="m.id">
                            <td class="font-semibold">{{ m.name }}</td>
                            <td>{{ m.slp_id || 'N/A' }}</td>
                            <td>{{ m.contact_number || 'N/A' }}</td>
                            <td><span class="badge-info">{{ m.points_balance }}</span></td>
                            <td>₱{{ formatNumber(m.credit_balance) }}</td>
                            <td>
                                <span class="status-badge" :class="m.status === 'Active' ? 'badge-success' : 'badge-danger'">{{ m.status }}</span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <Link :href="`/members/${m.id}`" class="btn-icon" title="View">
                                        <Icon name="eye" :size="14" />
                                    </Link>
                                    <Link :href="`/members/${m.id}/edit`" class="btn-icon" title="Edit">
                                        <Icon name="pencil" :size="14" />
                                    </Link>
                                    <button @click="confirmDelete(m.id)" class="btn-icon btn-delete" title="Delete">
                                        <Icon name="trash-2" :size="14" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="members.data.length === 0">
                            <td colspan="7" class="text-center text-muted">No members found.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="card-pagination" v-if="members.links">
                <div class="pagination-nav">
                    <template v-for="(link, index) in members.links" :key="index">
                        <span
                            v-if="link.url === null"
                            class="pagination-item pagination-disabled"
                            v-html="link.label"
                        />
                        <Link
                            v-else
                            :href="link.url"
                            class="pagination-item pagination-link"
                            :class="{ 'pagination-active': link.active, 'pagination-disabled': !link.url }"
                            v-html="link.label"
                        />
                    </template>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script>
import AppLayout from '@Layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import Icon from '@Components/UI/Icon.vue';

export default {
    components: { AppLayout, Head, Link, Icon },
    props: {
        members: Object,
        search: String,
    },
    methods: {
        formatNumber(v) {
            return Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },
        confirmDelete(id) {
            if (confirm('Remove this member? This cannot be undone.')) {
                this.$inertia.delete(`/members/${id}`);
            }
        },
    },
};
</script>

<style scoped>
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: var(--space-5);
    padding: var(--space-5) 0;
    flex-wrap: wrap;
    gap: 16px;
}

.header-titles h1 {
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

.header-actions {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    flex-wrap: wrap;
}

.search-bar {
    display: flex;
    align-items: center;
    background: var(--bg-surface);
    border: 1px solid var(--gray-300);
    border-radius: var(--radius-full);
    padding: var(--space-2) var(--space-4);
    gap: var(--space-2);
    flex: 1;
    min-width: 250px;
}

.search-icon {
    color: var(--gray-500);
    flex-shrink: 0;
}

.search-input {
    flex: 1;
    border: none;
    outline: none;
    font-size: 0.875rem;
    color: var(--gray-700);
}

.action-buttons {
    display: flex;
    gap: var(--space-2);
}

.card-pagination {
    display: flex;
    justify-content: center;
    align-items: center;
    padding: var(--space-4) var(--space-5);
    border-top: 1px solid var(--border-color);
    background: var(--bg-surface);
}

.pagination-nav {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}

.pagination-item {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 36px;
    height: 36px;
    padding: 0 12px;
    font-size: 0.813rem;
    font-weight: 500;
    border-radius: var(--radius-md);
    border: 1px solid var(--border-color);
    text-decoration: none;
    transition: all var(--transition-fast);
}

.pagination-link {
    background: var(--bg-surface);
    color: var(--text-primary);
    cursor: pointer;
}

.pagination-link:hover {
    background: var(--bg-subtle);
    border-color: var(--brand-primary);
    color: var(--brand-primary);
}

.pagination-link.pagination-active {
    background: var(--brand-primary);
    border-color: var(--brand-primary);
    color: white;
    font-weight: 600;
}

.pagination-disabled {
    background: var(--bg-subtle);
    color: var(--text-muted);
    border-color: var(--border-light);
    opacity: 0.5;
    cursor: not-allowed;
}

.alert {
    display: flex;
    align-items: center;
    padding: var(--space-3) var(--space-4);
    border-radius: var(--radius-md);
    margin-bottom: var(--space-4);
    font-weight: 500;
}

.alert-success {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid #a7f3d0;
}

/* badge-info reuses status-info palette */
.badge-info {
    background: rgba(59, 130, 246, 0.12);
    color: #2563eb;
    padding: var(--space-1) var(--space-3);
    border-radius: var(--radius-full);
    font-size: 0.813rem;
    font-weight: 600;
}

.badge-success {
    background: var(--badge-high-bg);
    color: var(--badge-high-fg);
}

.badge-danger {
    background: var(--status-error);
    color: white;
}

.text-muted {
    color: var(--text-muted);
}

.btn-delete {
    background: #fee2e2;
    color: #dc2626;
    border: none;
    cursor: pointer;
}

.btn-delete:hover {
    background: #fecaca;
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

    .header-actions .btn-submit {
        width: 100%;
        justify-content: center;
        min-height: 44px;
    }

    .search-bar {
        width: 100%;
        max-width: 100%;
    }
}
</style>
