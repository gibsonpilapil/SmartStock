<template>
    <AppLayout>
        <Head title="Stock Movements" />
        <div class="page-header">
            <div class="header-titles">
                <h1>Stock Movements & Logs</h1>
                <p class="header-sub">Track supplier restocks, manual stock adjustments, damages, and deductions</p>
            </div>
            <div class="header-actions">
                <Link v-if="$page.props.auth.role === 'Manager'" href="/transactions/create" class="btn-submit">
                    <Icon name="plus" :size="16" /> Record Stock Movement
                </Link>
            </div>
        </div>

        <div class="card table-card">
            <div class="card-header">
                <h3 class="card-title"><Icon name="refresh-cw" /> Recent Stock Movements</h3>
            </div>
            
            <div v-if="$page.props.flash?.success" class="alert alert-success">
                {{ $page.props.flash?.success }}
            </div>

            <div class="table-responsive">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Product</th>
                            <th>Quantity</th>
                            <th>User</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!transactions || transactions.length === 0">
                            <td colspan="6" class="empty-table-cell">
                                <div class="empty-state-table">
                                    <Icon name="clipboard-list" :size="36" />
                                    <span>No transactions found</span>
                                </div>
                            </td>
                        </tr>
                        <tr v-for="transaction in transactions" :key="transaction.id">
                            <td>{{ formatDate(transaction.created_at) }}</td>
                            <td>
                                <span class="status-badge" :class="getTransactionTypeClass(transaction.type)">
                                    {{ transaction.type === 'stock_in' ? 'Stock In' : 'Stock Out' }}
                                </span>
                            </td>
                            <td><strong>{{ transaction.product?.name || 'N/A' }}</strong></td>
                            <td>{{ transaction.quantity }} {{ transaction.unit }}</td>
                            <td>{{ transaction.user?.name || 'N/A' }}</td>
                            <td>
                                <div class="action-buttons">
                                    <Link :href="`/transactions/${transaction.id}`" class="btn-action" title="View details">
                                        <Icon name="eye" :size="14" />
                                        <span>View</span>
                                    </Link>
                                    <button v-if="$page.props.auth.role === 'Manager'" @click="confirmDelete(transaction.id)" class="btn-action btn-delete" title="Delete transaction">
                                        <Icon name="trash-2" :size="14" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <div v-if="links && links.length > 0" class="card-pagination">
                <div class="pagination-nav">
                    <template v-for="(link, index) in links" :key="index">
                        <span 
                            v-if="link.url === null" 
                            class="pagination-item pagination-disabled" 
                            v-html="link.label"
                        />
                        <Link 
                            v-else 
                            :href="link.url" 
                            class="pagination-item pagination-link"
                            :class="{ 'pagination-active': link.active }"
                            v-html="link.label"
                        />
                    </template>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation -->
        <ConfirmDialog
            :open="deleteModal"
            title="Delete Transaction"
            message="Are you sure you want to delete this transaction? This action cannot be undone."
            confirm-text="Delete"
            @confirm="handleDelete"
            @cancel="deleteModal = false"
        />
    </AppLayout>
</template>

<script>
import { Link } from '@inertiajs/vue3';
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
        transactions: Array,
        links: Array,
    },
    data() {
        return {
            deleteModal: false,
            deleteId: null,
            deleting: false,
        };
    },
    methods: {
        formatDate(dateString) {
            return new Date(dateString).toLocaleDateString('en-US', {
                year: 'numeric',
                month: 'short',
                day: 'numeric'
            });
        },
        getTransactionTypeClass(type) {
            return {
                'status-high': type === 'stock_in',
                'status-low': type === 'stock_out',
            };
        },
        confirmDelete(id) {
            this.deleteId = id;
            this.deleteModal = true;
        },
        handleDelete() {
            if (!this.deleteId) return;
            this.deleting = true;
            this.$inertia.delete(`/transactions/${this.deleteId}`, {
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
    margin-bottom: var(--space-5);
    padding: var(--space-5) 0;
}

.page-header h1 {
    font-size: 1.875rem;
    font-weight: 700;
    color: var(--text-primary);
    margin: 0;
}

.header-actions {
    display: flex;
    gap: var(--space-3);
}

.table-card {
    overflow: hidden;
}

.table-responsive {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.empty-table-cell {
    text-align: center;
    padding: var(--space-8) !important;
}

.empty-state-table {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: var(--space-2);
    color: var(--text-muted);
}

.action-buttons {
    display: flex;
    align-items: center;
    gap: 6px;
}

.btn-action {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    background: var(--bg-subtle);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    color: var(--text-secondary);
    font-size: 0.813rem;
    font-weight: 500;
    text-decoration: none;
    cursor: pointer;
    transition: all var(--transition-fast);
}

.btn-action:hover {
    background: var(--border-light);
    color: var(--text-primary);
}

.btn-delete {
    background: #fee2e2;
    border-color: #fecaca;
    color: #dc2626;
    padding: 6px 9px;
}

.btn-delete:hover {
    background: #fecaca;
    color: #b91c1c;
}

/* Pagination container */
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
    padding: 12px 16px;
    border-radius: var(--radius-md);
    margin: var(--space-4);
    font-weight: 500;
}

.alert-success {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid #a7f3d0;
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
    
    .table-responsive {
        font-size: 0.875rem;
    }
    
    .card-pagination {
        padding: var(--space-3);
    }
}
</style>