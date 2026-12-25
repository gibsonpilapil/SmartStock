<template>
    <AppLayout>
        <Head :title="`Edit ${product.name}`" />
    <div class="page-header">
        <h1>Edit Product</h1>
        <Link href="/products" class="btn-cancel">← Back to Products</Link>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Edit Product Information</h3>
            <div class="product-preview">
                <strong>{{ product.name }}</strong>
            </div>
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
                    <div v-if="$page.props.errors?.name" class="error-message">
                        {{ $page.props.errors.name[0] }}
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
                    <div v-if="$page.props.errors?.category_id" class="error-message">
                        {{ $page.props.errors.category_id[0] }}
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
                    <div v-if="$page.props.errors?.quantity" class="error-message">
                        {{ $page.props.errors.quantity[0] }}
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
                    <div v-if="$page.props.errors?.unit" class="error-message">
                        {{ $page.props.errors.unit[0] }}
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
                    <div v-if="$page.props.errors?.unit_price" class="error-message">
                        {{ $page.props.errors.unit_price[0] }}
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
                    <div v-if="$page.props.errors?.max_stock" class="error-message">
                        {{ $page.props.errors.max_stock[0] }}
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Expiry Date</label>
                    <div class="input-wrapper">
                        <span class="input-icon"><Icon name="calendar" :size="16" /></span>
                        <input type="date" v-model="form.expiry_date" class="form-input">
                    </div>
                    <div v-if="form.expiry_date" :class="['expiry-hint', `expiry-${expiryStatus}`]">
                        {{ expiryHintText }}
                    </div>
                    <div v-if="$page.props.errors?.expiry_date" class="error-message">
                        {{ $page.props.errors.expiry_date[0] }}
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
                    <div v-if="$page.props.errors?.barcode" class="error-message">
                        {{ $page.props.errors.barcode[0] }}
                    </div>
                </div>
            </div>

            <div class="form-preview">
                <h4>Preview</h4>
                <div class="preview-card">
                    <div class="preview-name">{{ form.name || 'Product Name' }}</div>
                    <div class="preview-details">
                        <span>Quantity: {{ form.quantity || 0 }} {{ form.unit || 'units' }}</span>
                        <span>Unit Price: ₱{{ formatNumber(form.unit_price || 0) }}</span>
                        <span>Total Value: ₱{{ formatNumber((form.quantity || 0) * (form.unit_price || 0)) }}</span>
                        <span v-if="form.barcode">Barcode: {{ form.barcode }}</span>
                    </div>
                    <div class="preview-status">
                        <span :class="`status-badge status-${getPredictedStatus()}`">
                            {{ ucfirst(getPredictedStatus()) }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="changes-summary" v-if="hasChanges">
                <h4>Changes Summary</h4>
                <ul>
                    <li v-for="change in changes" :key="change.field">
                        <strong>{{ change.field }}:</strong> {{ change.old }} → {{ change.new }}
                    </li>
                </ul>
            </div>

            <div class="form-actions">
                <button type="button" @click="confirmOpen = true" class="btn-delete">
                    <Icon name="trash-2" :size="16" /> Delete
                </button>
                <div class="right-actions">
                    <Link href="/products" class="btn-cancel">Cancel</Link>
                    <button type="submit" class="btn-submit" :disabled="form.processing">
                        <span v-if="!form.processing"><Icon name="check" :size="16" /> Save Changes</span>
                        <span v-else>Saving...</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
        <!-- Delete Confirmation -->
        <ConfirmDialog
            :open="confirmOpen"
            title="Delete Product"
            :message="`Are you sure you want to delete '${product.name}'? This action cannot be undone.`"
            confirm-text="Delete"
            @confirm="confirmDelete"
            @cancel="confirmOpen = false"
        />
    </AppLayout>
</template>

<script>
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@Layouts/AppLayout.vue';
import ConfirmDialog from '@Components/UI/ConfirmDialog.vue';
import Icon from '@Components/UI/Icon.vue';

export default {
    components: {
        Link,
        AppLayout,
        Icon,
        ConfirmDialog,
    },
    props: {
        product: Object,
        categories: Array,
    },
    setup(props) {
        const form = useForm({
            name: props.product.name,
            category_id: props.product.category_id,
            quantity: props.product.quantity,
            unit_price: props.product.unit_price,
            unit: props.product.unit,
            max_stock: props.product.max_stock,
            barcode: props.product.barcode || '',
            expiry_date: props.product.expiry_date ? props.product.expiry_date.substring(0, 10) : '',
        });

        const originalValues = {
            name: props.product.name,
            category_id: props.product.category_id,
            quantity: props.product.quantity,
            unit_price: props.product.unit_price,
            unit: props.product.unit,
            max_stock: props.product.max_stock,
            barcode: props.product.barcode || '',
            expiry_date: props.product.expiry_date ? props.product.expiry_date.substring(0, 10) : '',
        };

        const hasChanges = computed(() => {
            const formFields = ['name', 'category_id', 'quantity', 'unit_price', 'unit', 'max_stock', 'expiry_date', 'barcode'];
            return formFields.some(key => {
                return form[key] != originalValues[key];
            });
        });

        const changes = computed(() => {
            const changesList = [];
            const formFields = ['name', 'category_id', 'quantity', 'unit_price', 'unit', 'max_stock'];
            formFields.forEach(key => {
                if (form[key] != originalValues[key]) {
                    let oldValue = originalValues[key];
                    let newValue = form[key];
                    
                    // Format specific fields
                    if (key === 'unit_price') {
                        oldValue = `₱${parseFloat(oldValue || 0).toFixed(2)}`;
                        newValue = `₱${parseFloat(newValue || 0).toFixed(2)}`;
                    } else if (key === 'category_id') {
                        const oldCategory = props.categories.find(c => c.id == oldValue);
                        const newCategory = props.categories.find(c => c.id == newValue);
                        oldValue = oldCategory?.name || 'Unknown';
                        newValue = newCategory?.name || 'Unknown';
                    } else if (key === 'max_stock') {
                        oldValue = oldValue || 'Not set';
                        newValue = newValue || 'Not set';
                    } else if (key === 'expiry_date') {
                        oldValue = oldValue || 'No expiry';
                        newValue = newValue || 'No expiry';
                    }
                    
                    changesList.push({
                        field: key.replace('_', ' ').replace(/\b\w/g, l => l.toUpperCase()),
                        old: oldValue,
                        new: newValue
                    });
                }
            });
            return changesList;
        });

        function getPredictedStatus() {
            const quantity = parseInt(form.quantity) || 0;
            const maxStock = parseInt(form.max_stock) || 100;
            const percentage = (quantity / maxStock) * 100;
            
            if (quantity === 0) return 'out';
            if (percentage <= 25) return 'low';
            if (percentage <= 60) return 'medium';
            return 'high';
        }

        function daysUntilExpiry() {
            if (!form.expiry_date) return null;
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            const expiry = new Date(form.expiry_date + 'T00:00:00');
            return Math.ceil((expiry - today) / (1000 * 60 * 60 * 24));
        }

        const expiryStatus = computed(() => {
            const days = daysUntilExpiry();
            if (days === null) return 'none';
            if (days < 0) return 'expired';
            if (days <= 7) return 'expiring_soon';
            return 'ok';
        });

        const expiryHintText = computed(() => {
            const days = daysUntilExpiry();
            if (days === null) return '';
            if (days < 0) return `Expired ${Math.abs(days)} day${Math.abs(days) === 1 ? '' : 's'} ago`;
            if (days === 0) return 'Expires today!';
            if (days <= 7) return `Expiring in ${days} day${days === 1 ? '' : 's'}`;
            return `Good for ${days} more days`;
        });

        function submit() {
            form.put(`/products/${props.product.id}`);
        }

        const confirmOpen = ref(false);

        function deleteProduct() {
            confirmOpen.value = true;
        }

        function confirmDelete() {
            useForm().delete(`/products/${props.product.id}`);
            confirmOpen.value = false;
        }

        function formatNumber(num) {
            return parseFloat(num).toFixed(2);
        }

        function ucfirst(str) {
            return str.charAt(0).toUpperCase() + str.slice(1);
        }

        return {
            form,
            hasChanges,
            changes,
            submit,
            deleteProduct,
            formatNumber,
            ucfirst,
            getPredictedStatus,
            expiryStatus,
            expiryHintText,
            deleteProduct, confirmDelete, confirmOpen,
        };
    },
};
</script>

<style scoped>
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.product-form {
    padding: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-label {
    font-weight: 600;
    margin-bottom: 8px;
    color: #333;
}

.form-input {
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 6px;
    font-size: 14px;
    transition: border-color 0.3s;
}

.form-input:focus {
    outline: none;
    border-color: #2d5f3f;
    box-shadow: 0 0 0 3px rgba(45, 95, 63, 0.1);
}

.error-message {
    color: #dc3545;
    font-size: 12px;
    margin-top: 5px;
}

.expiry-hint {
    font-size: 12px;
    margin-top: 5px;
    font-weight: 600;
}

.expiry-ok { color: #28a745; }
.expiry-expiring_soon { color: #fd7e14; }
.expiry-expired { color: #dc3545; }
.expiry-none { color: var(--text-muted); }

.form-preview {
    background: var(--bg-subtle);
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 30px;
}

.form-preview h4 {
    margin-bottom: 15px;
    color: #333;
}

.preview-card {
    background: var(--bg-surface);
    padding: 15px;
    border-radius: 6px;
    border: 1px solid #e9ecef;
}

.preview-name {
    font-weight: 600;
    font-size: 16px;
    margin-bottom: 10px;
    color: #2d5f3f;
}

.preview-details {
    display: flex;
    flex-direction: column;
    gap: 5px;
    font-size: 14px;
    color: var(--text-muted);
    margin-bottom: 10px;
}

.preview-status {
    margin-top: 10px;
}

.changes-summary {
    background: var(--badge-medium-bg);
    border: 1px solid #ffeaa7;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 30px;
}

.changes-summary h4 {
    margin-bottom: 15px;
    color: var(--badge-medium-fg);
}

.changes-summary ul {
    list-style: none;
    padding: 0;
}

.changes-summary li {
    padding: 5px 0;
    color: var(--badge-medium-fg);
}

.form-actions {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 20px;
    border-top: 1px solid #e9ecef;
}

.right-actions {
    display: flex;
    gap: 15px;
}

.btn-cancel {
    padding: 12px 24px;
    background: #6c757d;
    color: white;
    text-decoration: none;
    border-radius: 6px;
    border: none;
    cursor: pointer;
    transition: background 0.3s;
}

.btn-cancel:hover {
    background: #5a6268;
}

.btn-submit {
    padding: 12px 24px;
    background: #2d5f3f;
    color: white;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    transition: background 0.3s;
}

.btn-submit:hover:not(:disabled) {
    background: #245234;
}

.btn-submit:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.btn-delete {
    padding: 12px 24px;
    background: #dc3545;
    color: white;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    transition: background 0.3s;
}

.btn-delete:hover {
    background: #c82333;
}

.product-preview {
    font-size: 14px;
    color: var(--text-muted);
}

@media (max-width: 768px) {
    .form-grid {
        grid-template-columns: 1fr;
    }
    
    .form-actions {
        flex-direction: column;
        gap: 15px;
    }
    
    .right-actions {
        width: 100%;
        justify-content: space-between;
    }
    
    .btn-cancel,
    .btn-submit,
    .btn-delete {
        flex: 1;
        text-align: center;
    }
}
</style>