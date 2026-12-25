<template>
    <AppLayout>
        <Head title="Transaction Details" />
        <div class="page-header">
            <h1>Transaction Details</h1>
            <div class="header-actions">
                <button @click="confirmDelete" class="btn-danger" style="padding: 8px 16px; cursor: pointer; border: none; border-radius: 8px; font-weight: 600;">
                    <Icon name="trash-2" :size="14" /> Delete
                </button>
                <Link href="/transactions" class="btn-cancel" style="text-decoration: none;">
                    ← Back to Transactions
                </Link>
            </div>
        </div>

        <div v-if="$page.props.flash?.success" class="alert alert-success">
            {{ $page.props.flash?.success }}
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    {{ transaction.type === 'stock_in' ? 'Stock In' : 'Stock Out' }}
                </h3>
            </div>
            
            <div class="transaction-details">
                <div class="detail-row">
                    <div class="detail-label">Transaction ID:</div>
                    <div class="detail-value">#{{ transaction.id }}</div>
                </div>
                
                <div class="detail-row">
                    <div class="detail-label">Product:</div>
                    <div class="detail-value">{{ transaction.product?.name || 'N/A' }}</div>
                </div>
                
                <div class="detail-row">
                    <div class="detail-label">Category:</div>
                    <div class="detail-value">{{ transaction.product?.category?.name || 'N/A' }}</div>
                </div>
                
                <div class="detail-row">
                    <div class="detail-label">Quantity:</div>
                    <div class="detail-value">
                        <span class="status-badge" :class="getTransactionTypeClass()">
                            {{ transaction.type === 'stock_in' ? '+' : '-' }} {{ transaction.quantity }} {{ transaction.unit }}
                        </span>
                    </div>
                </div>
                
                <div class="detail-row">
                    <div class="detail-label">Unit Price:</div>
                    <div class="detail-value">₱{{ formatNumber(transaction.product?.unit_price || 0) }}</div>
                </div>
                
                <div class="detail-row">
                    <div class="detail-label">Total Value:</div>
                    <div class="detail-value total-value">
                        ₱{{ formatNumber((transaction.product?.unit_price || 0) * transaction.quantity) }}
                    </div>
                </div>
                
                <div class="detail-row">
                    <div class="detail-label">Processed by:</div>
                    <div class="detail-value">{{ transaction.user?.name || 'N/A' }}</div>
                </div>
                
                <div class="detail-row">
                    <div class="detail-label">Date & Time:</div>
                    <div class="detail-value">{{ formatDateTime(transaction.created_at) }}</div>
                </div>
                
                <div class="detail-row" v-if="transaction.notes">
                    <div class="detail-label">Notes:</div>
                    <div class="detail-value">{{ transaction.notes }}</div>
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
        transaction: Object,
    },
    data() {
        return {
            deleteModal: false,
            deleting: false,
        };
    },
    methods: {
        formatNumber(num) {
            return parseFloat(num).toFixed(2);
        },
        formatDateTime(dateString) {
            const date = new Date(dateString);
            return date.toLocaleString('en-US', {
                year: 'numeric',
                month: 'long',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        },
        getTransactionTypeClass() {
            return {
                'status-high': this.transaction.type === 'stock_in',
                'status-low': this.transaction.type === 'stock_out',
            };
        },
        confirmDelete() {
            this.deleteModal = true;
        },
        handleDelete() {
            this.deleting = true;
            this.$inertia.delete(`/transactions/${this.transaction.id}`, {
                onSuccess: () => {
                    this.deleteModal = false;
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
    color: var(--gray-800);
    margin: 0;
}

.header-actions {
    display: flex;
    gap: var(--space-3);
    align-items: center;
}

.transaction-details {
    padding: var(--space-6);
}

.detail-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: var(--space-4) 0;
    border-bottom: 1px solid var(--gray-200);
}

.detail-row:last-child {
    border-bottom: none;
}

.detail-label {
    font-weight: 600;
    color: var(--gray-600);
    min-width: 150px;
}

.detail-value {
    color: var(--gray-800);
    text-align: right;
    flex: 1;
}

.total-value {
    font-weight: 700;
    font-size: 1.125rem;
    color: var(--brand-primary, #2d5f3f);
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

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        gap: var(--space-3);
        align-items: flex-start;
    }
    
    .detail-row {
        flex-direction: column;
        align-items: flex-start;
        gap: var(--space-2);
    }
    
    .detail-label {
        min-width: auto;
    }
    
    .detail-value {
        text-align: left;
    }
}
</style>