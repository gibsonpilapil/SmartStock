<template>
    <AppLayout>
        <Head :title="product.name" />
    <div class="page-header">
        <h1>{{ product.name }}</h1>
        <div class="header-actions">
            <Link :href="`/products/${product.id}/edit`" class="btn-edit"><Icon name="pencil" :size="14" /> Edit</Link>
            <Link href="/products" class="btn-cancel">← Back to Products</Link>
        </div>
    </div>

    <div class="product-detail-grid">
        <div class="product-info-card">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Product Information</h3>
                    <span :class="`status-badge status-${product.status}`">
                        {{ ucfirst(product.status) }}
                    </span>
                </div>
                
                <div class="product-details">
                    <div class="detail-row">
                        <span class="label">Category:</span>
                        <span class="value">{{ product.category.name }}</span>
                    </div>
                    <div class="detail-row">
                        <span class="label">Quantity:</span>
                        <span class="value">{{ product.quantity }} {{ product.unit }}</span>
                    </div>
                    <div class="detail-row">
                        <span class="label">Unit Price:</span>
                        <span class="value">₱{{ formatNumber(product.unit_price) }}</span>
                    </div>
                    <div class="detail-row">
                        <span class="label">Total Value:</span>
                        <span class="value">₱{{ formatNumber(product.total_price) }}</span>
                    </div>
                    <div class="detail-row" v-if="product.max_stock">
                        <span class="label">Max Stock:</span>
                        <span class="value">{{ product.max_stock }} {{ product.unit }}</span>
                    </div>
                    <div class="detail-row">
                        <span class="label">Min Stock:</span>
                        <span class="value">{{ product.min_stock }} {{ product.unit }}</span>
                    </div>
                    <div class="detail-row">
                        <span class="label">Expiry Date:</span>
                        <span :class="['value', `expiry-${expiryStatus}`]">
                            {{ expiryDisplay }}
                        </span>
                    </div>
                    <div class="detail-row" v-if="product.barcode">
                        <span class="label">Barcode:</span>
                        <span class="value font-mono">{{ product.barcode }}</span>
                    </div>
                    <div class="detail-row">
                        <span class="label">Created:</span>
                        <span class="value">{{ formatDate(product.created_at) }}</span>
                    </div>
                    <div class="detail-row">
                        <span class="label">Last Updated:</span>
                        <span class="value">{{ formatDate(product.updated_at) }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="stock-status-card">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Stock Status</h3>
                </div>
                
                <div class="stock-indicator">
                    <div class="stock-circle" :class="`stock-${product.status}`">
                        <div class="stock-percentage">
                            {{ getStockPercentage() }}%
                        </div>
                    </div>
                    <div class="stock-info">
                        <div class="stock-status">{{ getStockStatusText() }}</div>
                        <div class="stock-description">{{ getStockDescription() }}</div>
                    </div>
                </div>

                <div class="quick-actions" v-if="product.status !== 'high'">
                    <button @click="openQuickStockModal" class="btn-stock-in">
                        <Icon name="arrow-down-to-line" :size="16" /> Quick Stock In
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="transactions-section">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Transaction History</h3>
                <Link href="/transactions" class="btn-view-all">View All →</Link>
            </div>
            
            <div class="transactions-list">
                <div v-if="product.transactions.length === 0" class="empty-state">
                    <div style="font-size: 48px; margin-bottom: 10px; color: #999; display:flex; justify-content:center;"><Icon name="clipboard-list" :size="44" /></div>
                    <div>No transactions yet</div>
                </div>
                
                <div v-for="transaction in product.transactions" :key="transaction.id" class="transaction-item">
                    <div class="transaction-type" :class="transaction.type">
                        <Icon :name="transaction.type === 'stock_in' ? 'arrow-down-to-line' : 'arrow-up-from-line'" :size="18" />
                    </div>
                    <div class="transaction-details">
                        <div class="transaction-amount">
                            {{ transaction.type === 'stock_in' ? '+' : '-' }}{{ transaction.quantity }} {{ product.unit }}
                        </div>
                        <div class="transaction-meta">
                            {{ formatDate(transaction.created_at) }} • {{ transaction.user?.name || 'System' }}
                        </div>
                        <div v-if="transaction.notes" class="transaction-notes">
                            {{ transaction.notes }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Stock Modal -->
    <div v-if="showQuickStockModal" class="modal active">
        <div class="modal-backdrop" @click="closeQuickStockModal"></div>
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title"><Icon name="zap" :size="20" /> Quick Stock In</h3>
                <button type="button" class="close-modal" @click="closeQuickStockModal">
                    <Icon name="x" :size="18" />
                </button>
            </div>
            <form @submit.prevent="submitQuickStock" class="modal-form">
                <input type="hidden" v-model="quickStockForm.product_id">
                
                <div class="form-group">
                    <label class="form-label">Product</label>
                    <input type="text" class="form-input" :value="product.name" readonly disabled style="opacity: 0.8;">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Quantity to Add *</label>
                    <div class="quantity-stepper-group">
                        <div class="stepper-subgroup">
                            <button type="button" class="btn-step" @click="adjustQuickQuantity(-10)">-10</button>
                            <button type="button" class="btn-step" @click="adjustQuickQuantity(-1)">-1</button>
                        </div>
                        <input 
                            type="number" 
                            class="form-input stepper-input" 
                            v-model="quickStockForm.quantity" 
                            min="1" 
                            required
                        >
                        <div class="stepper-subgroup">
                            <button type="button" class="btn-step" @click="adjustQuickQuantity(1)">+1</button>
                            <button type="button" class="btn-step" @click="adjustQuickQuantity(10)">+10</button>
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Notes (Optional)</label>
                    <textarea class="form-input" v-model="quickStockForm.notes" rows="2" placeholder="e.g., Emergency restock"></textarea>
                </div>
                
                <div class="modal-actions">
                    <button type="button" class="btn-cancel" @click="closeQuickStockModal">Cancel</button>
                    <button type="submit" class="btn-submit" :disabled="quickStockForm.processing">
                        <Icon name="check" :size="16" /> Add Stock
                    </button>
                </div>
            </form>
        </div>
    </div>
</AppLayout>
</template>

<script>
import { Link, useForm } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import AppLayout from '@Layouts/AppLayout.vue';
import Icon from '@Components/UI/Icon.vue';

export default {
    components: {
        Link,
        AppLayout,
        Icon,
    },
    props: {
        product: Object,
    },
    setup(props) {
        const showQuickStockModal = ref(false);

        const quickStockForm = useForm({
            product_id: props.product.id,
            // type must live in the form data: the old markup carried it in
            // an unbound hidden input, which Inertia never submits — the
            // endpoint requires type, so Quick Stock In always failed 422.
            type: 'stock_in',
            quantity: 10,
            notes: '',
        });

        function formatNumber(num) {
            return parseFloat(num).toFixed(2);
        }

        function ucfirst(str) {
            return str.charAt(0).toUpperCase() + str.slice(1);
        }

        function formatDate(dateString) {
            return new Date(dateString).toLocaleDateString('en-US', {
                year: 'numeric',
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        }

        function getStockPercentage() {
            if (!props.product.max_stock) return 100;
            return Math.round((props.product.quantity / props.product.max_stock) * 100);
        }

        function daysUntilExpiry() {
            if (!props.product.expiry_date) return null;
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            const expiry = new Date(props.product.expiry_date.substring(0, 10) + 'T00:00:00');
            return Math.ceil((expiry - today) / (1000 * 60 * 60 * 24));
        }

        const expiryStatus = computed(() => {
            const days = daysUntilExpiry();
            if (days === null) return 'none';
            if (days < 0) return 'expired';
            if (days <= 7) return 'expiring_soon';
            return 'ok';
        });

        const expiryDisplay = computed(() => {
            if (!props.product.expiry_date) return 'No expiry set';
            const date = props.product.expiry_date.substring(0, 10);
            const days = daysUntilExpiry();
            if (days < 0) return `${date} — expired ${Math.abs(days)} day${Math.abs(days) === 1 ? '' : 's'} ago`;
            if (days === 0) return `${date} — expires today!`;
            if (days <= 7) return `${date} — ${days} day${days === 1 ? '' : 's'} left`;
            return date;
        });

        function getStockStatusText() {
            return ucfirst(props.product.status.replace('_', ' '));
        }

        function getStockDescription() {
            const status = props.product.status;
            switch (status) {
                case 'high':
                    return 'Stock level is healthy';
                case 'medium':
                    return 'Stock level is moderate';
                case 'low':
                    return 'Stock level is low, consider restocking';
                case 'out':
                    return 'Out of stock, immediate restocking required';
                default:
                    return '';
            }
        }

        function openQuickStockModal() {
            showQuickStockModal.value = true;
            quickStockForm.reset();
            quickStockForm.product_id = props.product.id;
        }

        function closeQuickStockModal() {
            showQuickStockModal.value = false;
            quickStockForm.reset();
        }

        function adjustQuickQuantity(amount) {
            const currentValue = parseInt(quickStockForm.quantity) || 0;
            quickStockForm.quantity = Math.max(1, currentValue + amount);
        }

        function submitQuickStock() {
            quickStockForm.post('/transactions', {
                onSuccess: () => {
                    closeQuickStockModal();
                },
            });
        }

        return {
            showQuickStockModal,
            quickStockForm,
            formatNumber,
            ucfirst,
            formatDate,
            getStockPercentage,
            getStockStatusText,
            getStockDescription,
            expiryStatus,
            expiryDisplay,
            openQuickStockModal,
            closeQuickStockModal,
            adjustQuickQuantity,
            submitQuickStock,
        };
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
    align-items: center;
}

.product-detail-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: var(--space-5);
    margin-bottom: var(--space-5);
}

.product-details {
    padding: var(--space-5);
}

.detail-row {
    display: flex;
    justify-content: space-between;
    padding: var(--space-3) 0;
    border-bottom: 1px solid var(--border-light);
    font-size: 0.875rem;
}

.detail-row:last-child {
    border-bottom: none;
}

.label {
    font-weight: 600;
    color: var(--text-muted);
}

.value {
    font-weight: 600;
    color: var(--text-primary);
}

.value.expiry-ok { color: #28a745; }
.value.expiry-expiring_soon { color: #fd7e14; }
.value.expiry-expired { color: #dc3545; font-weight: 700; }

.stock-indicator {
    display: flex;
    align-items: center;
    gap: var(--space-4);
    padding: var(--space-5);
}

.stock-circle {
    width: 74px;
    height: 74px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    color: white;
    font-size: 1.125rem;
    flex-shrink: 0;
    box-shadow: var(--shadow-sm);
}

.stock-high { background: var(--status-high); }
.stock-medium { background: var(--status-medium); }
.stock-low { background: var(--status-low); }
.stock-out { background: var(--status-out); }

.stock-info {
    flex: 1;
}

.stock-status {
    font-size: 1.125rem;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 2px;
}

.stock-description {
    color: var(--text-muted);
    font-size: 0.813rem;
}

.quick-actions {
    padding: 0 var(--space-5) var(--space-5);
}

.btn-stock-in {
    width: 100%;
    padding: var(--space-3);
    background: var(--brand-primary);
    color: white;
    border: none;
    border-radius: var(--radius-md);
    cursor: pointer;
    font-weight: 600;
    font-size: 0.875rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: var(--space-2);
    transition: var(--transition-normal);
}

.btn-stock-in:hover {
    background: var(--brand-primary-dark);
}

.transactions-list {
    padding: var(--space-5);
}

.transaction-item {
    display: flex;
    align-items: flex-start;
    gap: var(--space-3);
    padding: var(--space-3) 0;
    border-bottom: 1px solid var(--border-light);
}

.transaction-item:last-child {
    border-bottom: none;
}

.transaction-type {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
    flex-shrink: 0;
}

.transaction-type.stock_in {
    background: var(--badge-high-bg);
    color: var(--badge-high-fg);
}

.transaction-type.stock_out {
    background: var(--badge-low-bg);
    color: var(--badge-low-fg);
}

.transaction-details {
    flex: 1;
}

.transaction-amount {
    font-weight: 600;
    color: var(--text-primary);
    font-size: 0.875rem;
    margin-bottom: 2px;
}

.transaction-meta {
    color: var(--text-muted);
    font-size: 0.75rem;
}

.transaction-notes {
    color: var(--text-secondary);
    font-size: 0.75rem;
    font-style: italic;
    margin-top: 2px;
}

.empty-state {
    text-align: center;
    padding: var(--space-8);
    color: var(--text-muted);
}

.btn-edit {
    padding: 8px 16px;
    background: var(--status-info);
    color: white;
    text-decoration: none;
    border-radius: var(--radius-md);
    font-size: 0.875rem;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: var(--space-1.5);
    transition: var(--transition-normal);
}

.btn-edit:hover {
    background: #1d4ed8;
}

/* Modal and Quantity Stepper */
.modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.5);
    backdrop-filter: blur(3px);
    z-index: 1000;
}

.modal-content {
    position: relative;
    z-index: 1001;
    background: var(--bg-surface);
    border-radius: var(--radius-xl);
    padding: var(--space-6);
    width: 90%;
    max-width: 460px;
    box-shadow: var(--shadow-lg);
    border: 1px solid var(--border-color);
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: var(--space-5);
    padding-bottom: var(--space-3);
    border-bottom: 1px solid var(--border-color);
}

.modal-title {
    margin: 0;
    font-size: 1.125rem;
    font-weight: 700;
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: var(--space-2);
}

.close-modal {
    background: none;
    border: none;
    cursor: pointer;
    color: var(--text-muted);
    padding: 4px;
    border-radius: var(--radius-sm);
    display: flex;
    align-items: center;
    justify-content: center;
}

.close-modal:hover {
    color: var(--text-primary);
    background: var(--border-light);
}

.quantity-stepper-group {
    display: flex;
    align-items: center;
    gap: var(--space-2);
}

.stepper-subgroup {
    display: flex;
    gap: 4px;
}

.btn-step {
    padding: 8px 12px;
    background: var(--bg-subtle);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    color: var(--text-primary);
    font-weight: 600;
    font-size: 0.813rem;
    cursor: pointer;
    transition: var(--transition-fast);
}

.btn-step:hover {
    background: var(--brand-primary);
    color: white;
    border-color: var(--brand-primary);
}

.stepper-input {
    text-align: center;
    font-size: 1.125rem;
    font-weight: 700;
    min-width: 70px;
}

.modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: var(--space-3);
    margin-top: var(--space-6);
    padding-top: var(--space-5);
    border-top: 1px solid var(--border-color);
}

@media (max-width: 768px) {
    .product-detail-grid {
        grid-template-columns: 1fr;
    }
    
    .header-actions {
        flex-direction: column;
        width: 100%;
    }
    
    .stock-indicator {
        flex-direction: column;
        text-align: center;
    }
}
</style>
