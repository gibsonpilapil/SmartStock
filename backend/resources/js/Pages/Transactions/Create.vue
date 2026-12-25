<template>
    <AppLayout>
        <Head title="Record Restock (Kompra)" />
        
        <div class="page-header">
            <div class="header-titles">
                <h1>Record Restock / Purchase (Kompra)</h1>
                <p class="header-sub">Bulk intake products, compute pack conversions, log supplier purchases, and auto-update inventory</p>
            </div>
            <div class="header-actions">
                <Link href="/transactions" class="btn-cancel">
                    ← Back to Stock Logs
                </Link>
            </div>
        </div>

        <div v-if="pageErrors && Object.keys(pageErrors).length > 0" class="alert alert-danger mb-4">
            <div v-for="(err, key) in pageErrors" :key="key">{{ err }}</div>
        </div>

        <div class="kompra-grid">
            <!-- LEFT COLUMN: ADD ITEM & CART -->
            <div class="kompra-col-main">
                <!-- Section 1: Add Item to List -->
                <div class="card form-card mb-4">
                    <div class="card-header">
                        <h3 class="card-title">
                            <Icon name="package-plus" :size="18" /> Add Product to Restock
                        </h3>
                    </div>

                    <div class="card-body">
                        <!-- Product selection & Pack calculator button -->
                        <div class="form-group">
                            <div class="label-with-action">
                                <label class="form-label">Product *</label>
                                <button 
                                    v-if="selectedProduct" 
                                    type="button" 
                                    class="btn-pack-calc" 
                                    @click="openPackModal"
                                >
                                    <Icon name="calculator" :size="14" /> Pack / Bulk Splitter
                                </button>
                            </div>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="package" :size="16" /></span>
                                <select 
                                    v-model="draft.product_id" 
                                    class="form-input"
                                    @change="onProductChange"
                                >
                                    <option value="">Select a product to restock</option>
                                    <option 
                                        v-for="product in products" 
                                        :key="product.id" 
                                        :value="product.id"
                                    >
                                        {{ product.name }} (Current: {{ product.quantity }} {{ product.unit }})
                                    </option>
                                </select>
                            </div>
                        </div>

                        <!-- Qty and Cost row -->
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">
                                    Quantity <span v-if="selectedProduct">({{ selectedProduct.unit }})</span> *
                                </label>
                                <div class="input-wrapper">
                                    <span class="input-icon"><Icon name="hash" :size="16" /></span>
                                    <input 
                                        type="number" 
                                        v-model.number="draft.quantity" 
                                        placeholder="Enter qty"
                                        class="form-input"
                                        min="1"
                                    >
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Cost per Unit (₱) *</label>
                                <div class="input-wrapper">
                                    <span class="input-icon">₱</span>
                                    <input 
                                        type="number" 
                                        step="0.01"
                                        v-model.number="draft.cost_per_unit" 
                                        placeholder="0.00"
                                        class="form-input"
                                        min="0"
                                    >
                                </div>
                            </div>
                        </div>

                        <!-- Item subtotal preview -->
                        <div v-if="draftSubtotal > 0" class="draft-subtotal-bar">
                            <span class="subtotal-label">Item Subtotal:</span>
                            <span class="subtotal-value">₱{{ formatMoney(draftSubtotal) }}</span>
                        </div>

                        <button 
                            type="button" 
                            class="btn-add-item" 
                            :disabled="!isDraftValid"
                            @click="addItemToCart"
                        >
                            <Icon name="plus" :size="16" /> Add to Restock List
                        </button>
                    </div>
                </div>

                <!-- Section 2: Items Cart Table -->
                <div class="card table-card">
                    <div class="card-header flex-between">
                        <h3 class="card-title">
                            <Icon name="list" :size="18" /> Items to Restock ({{ cartItems.length }})
                        </h3>
                        <span v-if="cartItems.length > 0" class="badge-count">
                            {{ cartItems.length }} item{{ cartItems.length > 1 ? 's' : '' }}
                        </span>
                    </div>

                    <div class="table-responsive">
                        <table class="inventory-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Qty to Add</th>
                                    <th>Cost / Unit</th>
                                    <th>New Stock Preview</th>
                                    <th>Subtotal</th>
                                    <th style="width: 80px; text-align: right;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-if="cartItems.length === 0">
                                    <td colspan="6" class="empty-table-cell">
                                        <div class="empty-state-table">
                                            <Icon name="shopping-bag" :size="32" />
                                            <span>No items added yet. Select product and click "Add to Restock List" above.</span>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-for="(item, index) in cartItems" :key="item.key">
                                    <td>
                                        <strong>{{ item.product.name }}</strong>
                                        <div class="text-xs text-muted">Unit: {{ item.product.unit }}</div>
                                    </td>
                                    <td>
                                        <span class="qty-badge">+{{ item.quantity }} {{ item.product.unit }}</span>
                                    </td>
                                    <td>₱{{ formatMoney(item.cost_per_unit) }}</td>
                                    <td>
                                        <span class="stock-preview">
                                            {{ item.product.quantity }} → <strong>{{ item.product.quantity + item.quantity }}</strong>
                                        </span>
                                    </td>
                                    <td>
                                        <strong>₱{{ formatMoney(item.subtotal) }}</strong>
                                    </td>
                                    <td style="text-align: right;">
                                        <button 
                                            type="button" 
                                            class="btn-action-icon btn-danger-icon" 
                                            title="Remove item"
                                            @click="removeCartItem(index)"
                                        >
                                            <Icon name="trash-2" :size="14" />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot v-if="cartItems.length > 0">
                                <tr>
                                    <td colspan="4" class="text-right font-bold">Items Total:</td>
                                    <td colspan="2" class="font-bold text-success text-base">
                                        ₱{{ formatMoney(itemsSubtotal) }}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <!-- RIGHT COLUMN: SESSION DETAILS & CONFIRMATION -->
            <div class="kompra-col-side">
                <form @submit.prevent="submitKompra" class="card form-card sticky-card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <Icon name="file-text" :size="18" /> Session & Supplier Details
                        </h3>
                    </div>

                    <div class="card-body">
                        <div class="form-group">
                            <label class="form-label">Supplier / Store (Optional)</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="truck" :size="16" /></span>
                                <input 
                                    type="text" 
                                    v-model="form.supplier" 
                                    placeholder="e.g. Puregold, Local Palengke, SM"
                                    class="form-input"
                                >
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Purchase Date *</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="calendar" :size="16" /></span>
                                <input 
                                    type="date" 
                                    v-model="form.purchase_date" 
                                    class="form-input"
                                    required
                                >
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                Other Costs / Freight <span class="text-muted text-xs">(Gas, fare, handling - optional)</span>
                            </label>
                            <div class="input-wrapper">
                                <span class="input-icon">₱</span>
                                <input 
                                    type="number" 
                                    step="0.01"
                                    v-model.number="form.other_costs" 
                                    placeholder="0.00"
                                    class="form-input"
                                    min="0"
                                >
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Notes (Optional)</label>
                            <textarea 
                                v-model="form.notes" 
                                placeholder="Add any details about this restock session..."
                                class="form-input form-textarea"
                                rows="3"
                            ></textarea>
                        </div>

                        <!-- Grand Total Card -->
                        <div class="grand-total-box">
                            <div class="total-breakdown-row">
                                <span>Items Subtotal:</span>
                                <span>₱{{ formatMoney(itemsSubtotal) }}</span>
                            </div>
                            <div v-if="form.other_costs > 0" class="total-breakdown-row">
                                <span>Other Costs:</span>
                                <span>+₱{{ formatMoney(form.other_costs) }}</span>
                            </div>
                            <div class="grand-total-row">
                                <span class="grand-label">Grand Total:</span>
                                <span class="grand-amount">₱{{ formatMoney(grandTotal) }}</span>
                            </div>
                        </div>

                        <div class="form-actions mt-4">
                            <button 
                                type="submit" 
                                class="btn-submit btn-block" 
                                :disabled="cartItems.length === 0 || processing"
                            >
                                <Icon v-if="processing" name="loader-2" :size="18" class="animate-spin" />
                                <Icon v-else name="check" :size="18" />
                                <span>
                                    {{ processing ? 'Processing Restock...' : (cartItems.length === 0 ? 'Add items to list' : `Confirm Restock (${cartItems.length} items)`) }}
                                </span>
                            </button>
                            <Link href="/transactions" class="btn-cancel btn-block text-center mt-2">
                                Cancel
                            </Link>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- PACK / BULK CALCULATOR MODAL -->
        <div v-if="showPackModal" class="modal-backdrop" @click.self="closePackModal">
            <div class="modal-dialog">
                <div class="modal-header">
                    <h3 class="modal-title">
                        <Icon name="calculator" :size="20" /> Pack / Bulk Splitter
                    </h3>
                    <button type="button" class="btn-close" @click="closePackModal">✕</button>
                </div>

                <div class="modal-body">
                    <p class="modal-subtitle">
                        Convert bulk purchase of <strong>{{ selectedProduct?.name }}</strong> into individual <strong>{{ selectedProduct?.unit }}</strong>.
                    </p>

                    <div class="form-group">
                        <label class="form-label">Packs / Boxes Purchased *</label>
                        <input 
                            type="number" 
                            v-model.number="packCalc.packs" 
                            placeholder="e.g. 2"
                            class="form-input"
                            min="1"
                        >
                    </div>

                    <div class="form-group">
                        <label class="form-label">{{ selectedProduct?.unit || 'Units' }} per Pack / Box *</label>
                        <input 
                            type="number" 
                            v-model.number="packCalc.pcs_per_pack" 
                            placeholder="e.g. 24"
                            class="form-input"
                            min="1"
                        >
                    </div>

                    <div class="form-group">
                        <label class="form-label">Total Cost for All Packs (₱) *</label>
                        <input 
                            type="number" 
                            step="0.01"
                            v-model.number="packCalc.total_cost" 
                            placeholder="e.g. 1200.00"
                            class="form-input"
                            min="0"
                        >
                    </div>

                    <!-- Computed summary -->
                    <div v-if="computedPackQty > 0" class="calc-results-box">
                        <div class="calc-res-title">Calculated Results:</div>
                        <div class="calc-res-row">
                            <span>Total Quantity:</span>
                            <strong>{{ computedPackQty }} {{ selectedProduct?.unit }}</strong>
                        </div>
                        <div class="calc-res-row">
                            <span>Cost per Unit:</span>
                            <strong class="text-success">₱{{ formatMoney(computedPackUnitCost) }}</strong>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn-cancel" @click="closePackModal">Cancel</button>
                    <button 
                        type="button" 
                        class="btn-submit" 
                        :disabled="computedPackQty <= 0" 
                        @click="applyPackCalculation"
                    >
                        Apply Calculation
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script>
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/UI/Icon.vue';

export default {
    name: 'TransactionsCreate',
    components: {
        AppLayout,
        Icon
    },
    props: {
        products: {
            type: Array,
            default: () => []
        },
        errors: {
            type: Object,
            default: () => ({})
        }
    },
    data() {
        const today = new Date().toISOString().split('T')[0];
        return {
            processing: false,
            pageErrors: this.errors || {},
            form: {
                supplier: '',
                purchase_date: today,
                other_costs: 0,
                notes: ''
            },
            draft: {
                product_id: '',
                quantity: null,
                cost_per_unit: null
            },
            cartItems: [],
            showPackModal: false,
            packCalc: {
                packs: null,
                pcs_per_pack: null,
                total_cost: null
            }
        };
    },
    computed: {
        selectedProduct() {
            if (!this.draft.product_id) return null;
            return this.products.find(p => p.id === Number(this.draft.product_id)) || null;
        },
        draftSubtotal() {
            const q = Number(this.draft.quantity) || 0;
            const c = Number(this.draft.cost_per_unit) || 0;
            return q * c;
        },
        isDraftValid() {
            return this.selectedProduct && Number(this.draft.quantity) > 0 && Number(this.draft.cost_per_unit) >= 0;
        },
        itemsSubtotal() {
            return this.cartItems.reduce((sum, i) => sum + (Number(i.subtotal) || 0), 0);
        },
        grandTotal() {
            return this.itemsSubtotal + (Number(this.form.other_costs) || 0);
        },
        computedPackQty() {
            const p = Number(this.packCalc.packs) || 0;
            const per = Number(this.packCalc.pcs_per_pack) || 0;
            return p * per;
        },
        computedPackUnitCost() {
            const qty = this.computedPackQty;
            const cost = Number(this.packCalc.total_cost) || 0;
            return qty > 0 ? cost / qty : 0;
        }
    },
    methods: {
        formatMoney(amount) {
            const val = Number(amount) || 0;
            return val.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },
        onProductChange() {
            // Optional: reset draft inputs when switching product
        },
        addItemToCart() {
            if (!this.isDraftValid) return;

            const existingIdx = this.cartItems.findIndex(i => i.product.id === this.selectedProduct.id);
            if (existingIdx !== -1) {
                // Update existing item
                const existing = this.cartItems[existingIdx];
                existing.quantity += Number(this.draft.quantity);
                existing.cost_per_unit = Number(this.draft.cost_per_unit);
                existing.subtotal = existing.quantity * existing.cost_per_unit;
            } else {
                // Add new item
                this.cartItems.push({
                    key: `${this.selectedProduct.id}-${Date.now()}`,
                    product: this.selectedProduct,
                    quantity: Number(this.draft.quantity),
                    cost_per_unit: Number(this.draft.cost_per_unit),
                    subtotal: this.draftSubtotal
                });
            }

            // Reset draft
            this.draft.product_id = '';
            this.draft.quantity = null;
            this.draft.cost_per_unit = null;
        },
        removeCartItem(index) {
            this.cartItems.splice(index, 1);
        },
        openPackModal() {
            this.packCalc = {
                packs: null,
                pcs_per_pack: null,
                total_cost: null
            };
            this.showPackModal = true;
        },
        closePackModal() {
            this.showPackModal = false;
        },
        applyPackCalculation() {
            if (this.computedPackQty <= 0) return;
            this.draft.quantity = this.computedPackQty;
            this.draft.cost_per_unit = Number(this.computedPackUnitCost.toFixed(2));
            this.closePackModal();
        },
        submitKompra() {
            if (this.cartItems.length === 0) return;

            this.processing = true;
            this.pageErrors = {};

            const payload = {
                supplier: this.form.supplier,
                purchase_date: this.form.purchase_date,
                other_costs: this.form.other_costs,
                notes: this.form.notes,
                items: this.cartItems.map(item => ({
                    product_id: item.product.id,
                    quantity: item.quantity,
                    cost_per_unit: item.cost_per_unit
                }))
            };

            router.post('/transactions', payload, {
                onError: (errors) => {
                    this.pageErrors = errors;
                    this.processing = false;
                },
                onFinish: () => {
                    this.processing = false;
                }
            });
        }
    }
};
</script>

<style scoped>
.kompra-grid {
    display: grid;
    grid-template-columns: 1fr 380px;
    gap: 20px;
    align-items: start;
}

@media (max-width: 1024px) {
    .kompra-grid {
        grid-template-columns: 1fr;
    }
}

.sticky-card {
    position: sticky;
    top: 20px;
}

.label-with-action {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 6px;
}

.btn-pack-calc {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    background: rgba(45, 95, 63, 0.1);
    color: var(--brand-primary, #2D5F3F);
    border: 1px solid rgba(45, 95, 63, 0.25);
    border-radius: 6px;
    padding: 3px 8px;
    font-size: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.btn-pack-calc:hover {
    background: var(--brand-primary, #2D5F3F);
    color: #ffffff;
}

.draft-subtotal-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: var(--bg-subtle, #f8fafc);
    border: 1px dashed var(--gray-300, #cbd5e1);
    border-radius: 8px;
    padding: 10px 14px;
    margin-bottom: 14px;
}

.subtotal-label {
    font-size: 0.875rem;
    font-weight: 600;
    color: var(--text-muted, #64748b);
}

.subtotal-value {
    font-size: 1.125rem;
    font-weight: 800;
    color: var(--brand-primary, #2D5F3F);
}

.btn-add-item {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    background: rgba(45, 95, 63, 0.08);
    color: var(--brand-primary, #2D5F3F);
    border: 1.5px solid var(--brand-primary, #2D5F3F);
    border-radius: 8px;
    padding: 10px;
    font-size: 0.938rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.btn-add-item:hover:not(:disabled) {
    background: var(--brand-primary, #2D5F3F);
    color: #ffffff;
}

.btn-add-item:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}

.qty-badge {
    display: inline-block;
    background: #dcfce7;
    color: #15803d;
    padding: 2px 8px;
    border-radius: 6px;
    font-weight: 700;
    font-size: 0.813rem;
}

.stock-preview {
    font-size: 0.875rem;
    color: var(--text-muted, #64748b);
}

.stock-preview strong {
    color: var(--brand-primary, #2D5F3F);
}

.table-responsive {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.grand-total-box {
    background: var(--bg-subtle, #f8fafc);
    border: 1px solid var(--gray-200, #e2e8f0);
    border-radius: 10px;
    padding: 14px;
    margin-top: 14px;
}

.total-breakdown-row {
    display: flex;
    justify-content: space-between;
    font-size: 0.875rem;
    color: var(--text-muted, #64748b);
    margin-bottom: 6px;
}

.grand-total-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-top: 1px solid var(--gray-300, #cbd5e1);
    padding-top: 10px;
    margin-top: 6px;
}

.grand-label {
    font-size: 1rem;
    font-weight: 800;
    color: var(--text-primary, #1e293b);
}

.grand-amount {
    font-size: 1.375rem;
    font-weight: 900;
    color: var(--brand-primary, #2D5F3F);
}

.btn-action-icon {
    background: transparent;
    border: none;
    cursor: pointer;
    padding: 6px;
    border-radius: 4px;
    color: var(--text-muted, #64748b);
    transition: all 0.15s ease;
}

.btn-danger-icon:hover {
    background: rgba(239, 68, 68, 0.1);
    color: #ef4444;
}

/* Modal styles */
.modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.6);
    backdrop-filter: blur(4px);
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
}

.modal-dialog {
    background: var(--bg-surface, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    max-width: 480px;
    width: 100%;
    box-shadow: 0 20px 25px -5px rgba(0,0,0,0.2);
    overflow: hidden;
}

.modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 16px 20px;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
}

.modal-title {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 1.125rem;
    font-weight: 800;
    color: var(--text-primary, #1e293b);
}

.btn-close {
    background: transparent;
    border: none;
    font-size: 1.25rem;
    cursor: pointer;
    color: var(--text-muted, #64748b);
}

.modal-body {
    padding: 20px;
}

.modal-subtitle {
    font-size: 0.875rem;
    color: var(--text-muted, #64748b);
    margin-bottom: 16px;
}

.calc-results-box {
    background: var(--bg-subtle, #f8fafc);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 8px;
    padding: 12px;
    margin-top: 14px;
}

.calc-res-title {
    font-size: 0.75rem;
    font-weight: 700;
    color: var(--text-muted, #64748b);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 6px;
}

.calc-res-row {
    display: flex;
    justify-content: space-between;
    font-size: 0.875rem;
    color: var(--text-primary);
    margin-top: 4px;
}

.modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding: 14px 20px;
    background: var(--bg-subtle, #f8fafc);
    border-top: 1px solid var(--border-color, #e2e8f0);
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: var(--space-3);
    }
    .header-actions,
    .btn-cancel {
        width: 100%;
        justify-content: center;
        min-height: 44px;
    }
    .btn-add-item {
        min-height: 44px;
    }
}

@media (max-width: 640px) {
    .form-row {
        flex-direction: column;
        gap: var(--space-2);
    }
    .modal-dialog {
        width: 94%;
        margin: 12px;
    }
    .draft-subtotal-bar {
        flex-direction: column;
        align-items: flex-start;
        gap: 4px;
    }
    .btn-pack-calc {
        min-height: 36px;
    }
}
</style>
