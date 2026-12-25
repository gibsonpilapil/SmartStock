<template>
    <AppLayout>
        <Head title="Add Product" />
        <div class="page-header">
            <h1>Add New Product</h1>
            <Link href="/products" class="btn-cancel">← Back to Products</Link>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Product Information</h3>
            </div>
            
            <form @submit.prevent="submit" class="product-form">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Product Name *</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="package" :size="16" /></span>
                            <input 
                                type="text" 
                                v-model="form.name" 
                                class="form-input" 
                                placeholder="Enter product name"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Category *</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="inbox" :size="16" /></span>
                            <select v-model="form.category_id" class="form-input" required>
                                <option value="">Select a category</option>
                                <option v-for="category in categories" :key="category.id" :value="category.id">
                                    {{ category.name }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Quantity *</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="bar-chart-3" :size="16" /></span>
                            <input 
                                type="number" 
                                v-model="form.quantity" 
                                class="form-input" 
                                placeholder="0"
                                min="0"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Unit *</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="pencil" :size="16" /></span>
                            <input 
                                type="text" 
                                v-model="form.unit" 
                                class="form-input" 
                                placeholder="e.g., pcs, kg, liters"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Unit Price (₱) *</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="wallet" :size="16" /></span>
                            <input 
                                type="number" 
                                v-model="form.unit_price" 
                                class="form-input" 
                                placeholder="0.00"
                                min="0"
                                step="0.01"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Max Stock</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="bar-chart-3" :size="16" /></span>
                            <input 
                                type="number" 
                                v-model="form.max_stock" 
                                class="form-input" 
                                placeholder="Optional"
                                min="0"
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Expiry Date</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="clock" :size="16" /></span>
                            <input 
                                type="date" 
                                v-model="form.expiry_date" 
                                class="form-input"
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Barcode</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="scan" :size="16" /></span>
                            <input 
                                type="text" 
                                v-model="form.barcode" 
                                class="form-input"
                                placeholder="Scan or enter barcode (optional)"
                            >
                        </div>
                    </div>
                </div>

                <!-- Product Preview -->
                <div class="form-preview">
                    <h4><Icon name="package" :size="18" /> Product Preview</h4>
                    <div class="preview-card">
                        <div class="preview-name">{{ form.name || 'New Product' }}</div>
                        <div class="preview-details">
                            <div><Icon name="bar-chart-3" :size="14" /> Quantity: {{ form.quantity || 0 }} {{ form.unit || 'units' }}</div>
                            <div><Icon name="wallet" :size="14" /> Unit Price: ₱{{ formatNumber(form.unit_price || 0) }}</div>
                            <div><Icon name="wallet" :size="14" /> Total Value: ₱{{ formatNumber((form.quantity || 0) * (form.unit_price || 0)) }}</div>
                            <div v-if="form.barcode"><Icon name="scan" :size="14" /> Barcode: {{ form.barcode }}</div>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <Link href="/products" class="btn-cancel">Cancel</Link>
                    <button type="submit" class="btn-submit" :disabled="form.processing">
                        <span v-if="!form.processing"><Icon name="plus" :size="16" /> Add Product</span>
                        <span v-else>
                            <div class="spinner"></div>
                            Adding...
                        </span>
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>

<script>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@Layouts/AppLayout.vue';
import Icon from '@Components/UI/Icon.vue';

export default {
    components: {
        Link,
        AppLayout,
        Icon,
    },
    props: {
        categories: Array,
    },
    setup() {
        const form = useForm({
            name: '',
            category_id: '',
            quantity: '',
            unit_price: '',
            unit: '',
            max_stock: '',
            barcode: '',
            expiry_date: '',
        });

        function submit() {
            form.post('/products');
        }

        function formatNumber(num) {
            return parseFloat(num).toFixed(2);
        }

        return {
            form,
            submit,
            formatNumber,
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
    color: var(--gray-800);
    margin: 0;
}

.product-form {
    padding: var(--space-8);
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: var(--space-5);
    margin-bottom: var(--space-8);
}

.form-group {
    margin-bottom: var(--space-5);
}

.form-label {
    display: block;
    margin-bottom: var(--space-2);
    font-weight: 600;
    color: var(--gray-700);
    font-size: 0.875rem;
}

.input-wrapper {
    position: relative;
    display: flex;
    align-items: center;
    background: var(--gray-50);
    border: 1px solid var(--gray-300);
    border-radius: var(--radius-md);
    transition: var(--transition-normal);
}

.input-wrapper:focus-within {
    border-color: var(--brand-primary);
    box-shadow: 0 0 0 3px rgba(45, 95, 63, 0.1);
}

.input-icon {
    width: 20px;
    height: 20px;
    margin-right: var(--space-3);
    color: var(--gray-500);
    font-size: 1rem;
}

.form-input {
    flex: 1;
    border: none;
    background: transparent;
    outline: none;
    font-size: 0.875rem;
    color: var(--gray-700);
    padding: var(--space-3);
}

.form-input::placeholder {
    color: var(--gray-400);
}

.error-message {
    color: var(--status-error);
    font-size: 0.75rem;
    margin-top: var(--space-1);
    display: flex;
    align-items: center;
    gap: var(--space-1);
}

.error-message::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
    display: inline-block;
}

.form-preview {
    background: var(--gray-50);
    padding: var(--space-5);
    border-radius: var(--radius-lg);
    margin-bottom: var(--space-8);
    border: 1px solid var(--gray-200);
}

.form-preview h4 {
    margin-bottom: var(--space-4);
    color: var(--gray-700);
    font-size: 1rem;
    font-weight: 600;
}

.preview-card {
    background: var(--bg-surface);
    padding: var(--space-4);
    border-radius: var(--radius-md);
    border: 1px solid var(--gray-200);
}

.preview-name {
    font-weight: 600;
    font-size: 1rem;
    margin-bottom: var(--space-2);
    color: var(--brand-primary);
}

.preview-details {
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
    font-size: 0.875rem;
    color: var(--gray-600);
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: var(--space-4);
    padding-top: var(--space-5);
    border-top: 1px solid var(--gray-200);
}

.btn-cancel {
    padding: var(--space-3) var(--space-6);
    background: var(--bg-surface);
    color: var(--gray-700);
    text-decoration: none;
    border-radius: var(--radius-md);
    border: 1px solid var(--gray-300);
    font-weight: 500;
    font-size: 0.875rem;
    transition: var(--transition-normal);
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
}

.btn-cancel:hover {
    background: var(--gray-50);
    border-color: var(--gray-400);
    transform: translateY(-1px);
}

.btn-submit {
    padding: var(--space-3) var(--space-6);
    background: var(--brand-primary);
    color: white;
    border: none;
    border-radius: var(--radius-md);
    cursor: pointer;
    font-weight: 500;
    font-size: 0.875rem;
    transition: var(--transition-normal);
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
}

.btn-submit:hover:not(:disabled) {
    background: var(--brand-primary-dark);
    transform: translateY(-1px);
    box-shadow: var(--shadow-md);
}

.btn-submit:disabled {
    opacity: 0.6;
    cursor: not-allowed;
    transform: none;
}

.spinner {
    display: inline-block;
    width: 16px;
    height: 16px;
    border: 2px solid transparent;
    border-top: 2px solid white;
    border-radius: 50%;
    animation: spin 1s linear infinite;
    margin-right: var(--space-2);
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Responsive Design */
@media (max-width: 768px) {
    .form-grid {
        grid-template-columns: 1fr;
        gap: var(--space-4);
    }
    
    .form-actions {
        flex-direction: column;
        gap: var(--space-3);
    }
    
    .btn-cancel,
    .btn-submit {
        width: 100%;
        justify-content: center;
    }
}
</style>
