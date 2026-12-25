<template>
    <AppLayout>
        <Head title="Products" />
        <div class="page-header">
            <div class="header-titles">
                <h1>Products & Inventory</h1>
                <p class="header-sub">Manage stock levels, expiry dates, barcodes, and restock lists</p>
            </div>
            <div class="header-actions">
                <a href="/products/export" class="btn-secondary-action" title="Export full products inventory as CSV">
                    <Icon name="file-text" :size="16" />
                    <span>Export Inventory CSV</span>
                </a>
                <a href="/products/restock-export" class="btn-secondary-action" title="Download low/out-of-stock restock order list">
                    <Icon name="download" :size="16" />
                    <span>Download Restock List</span>
                </a>
                <Link v-if="$page.props.auth.role === 'Manager'" href="/products/create" class="btn-submit">
                    <Icon name="plus" :size="16" /> Add Product
                </Link>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="filter-chips">
                    <button
                        class="filter-chip"
                        :class="{ active: activeFilter === 'all' }"
                        @click="setFilter('all')"
                    >
                        All ({{ products.length }})
                    </button>
                    <button
                        class="filter-chip chip-warning"
                        :class="{ active: activeFilter === 'low' }"
                        @click="setFilter('low')"
                    >
                        ⚠️ Low Stock ({{ lowStockCount }})
                    </button>
                    <button
                        class="filter-chip chip-info"
                        :class="{ active: activeFilter === 'expiring' }"
                        @click="setFilter('expiring')"
                    >
                        ⏰ Expiring Soon ({{ expiringSoonCount }})
                    </button>
                    <button
                        class="filter-chip chip-danger"
                        :class="{ active: activeFilter === 'expired' }"
                        @click="setFilter('expired')"
                    >
                        🚫 Expired ({{ expiredCount }})
                    </button>
                </div>

                <div class="header-actions">
                    <div class="search-bar">
                        <span class="search-icon"><Icon name="search" :size="16" /></span>
                        <input 
                            type="text" 
                            v-model="search" 
                            placeholder="Search by name, category, or barcode..."
                            class="search-input"
                        >
                    </div>
                </div>
            </div>
            
            <div class="product-stats">
                <div class="stat-item">
                    <div class="stat-icon stat-icon-primary"><Icon name="package" :size="24" /></div>
                    <div class="stat-label">Total Products</div>
                    <div class="stat-value">{{ products.length }}</div>
                </div>
                <div class="stat-item" v-if="$page.props.auth.role !== 'Cashier'">
                    <div class="stat-icon stat-icon-success"><Icon name="bar-chart-3" :size="24" /></div>
                    <div class="stat-label">Total Value</div>
                    <div class="stat-value text-success">₱{{ formatNumber(totalValue) }}</div>
                </div>
                <div class="stat-item" :class="{ 'stat-warning': lowStockCount > 0 }">
                    <div class="stat-icon stat-icon-warning"><Icon name="alert-triangle" :size="24" /></div>
                    <div class="stat-label">Low Stock</div>
                    <div class="stat-value text-warning">{{ lowStockCount }}</div>
                </div>
                <div class="stat-item" :class="{ 'stat-info': expiringSoonCount > 0 }">
                    <div class="stat-icon stat-icon-info"><Icon name="clock" :size="24" /></div>
                    <div class="stat-label">Expiring Soon</div>
                    <div class="stat-value text-info">{{ expiringSoonCount }}</div>
                </div>
            </div>

            <div class="products-grid">
                <div v-for="product in paginatedProducts" :key="product.id" class="product-card">
                    <div class="product-header">
                        <h4 class="product-name">{{ product.name }}</h4>
                        <span :class="`status-badge ${getStockStatusClass(product.quantity, product.max_stock)}`">
                            {{ getStockStatus(product.quantity, product.max_stock) }}
                        </span>
                    </div>
                    <div class="product-details">
                        <div class="detail-item">
                            <span class="detail-label">Category:</span>
                            <span class="detail-value">{{ product.category ? product.category.name : 'Uncategorized' }}</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Quantity:</span>
                            <span class="detail-value font-bold">{{ product.quantity }} {{ product.unit }}</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Price:</span>
                            <span class="detail-value">₱{{ formatNumber(product.unit_price) }}</span>
                        </div>
                        <div class="detail-item" v-if="product.barcode">
                            <span class="detail-label">Barcode:</span>
                            <span class="detail-value font-mono text-xs">{{ product.barcode }}</span>
                        </div>
                        <div class="detail-item" v-if="product.expiry_date">
                            <span class="detail-label">Expiry:</span>
                            <span :class="['detail-value', 'expiry-badge', `expiry-${expiryStatus(product)}`]">
                                {{ expiryLabel(product) }}
                            </span>
                        </div>
                    </div>
                    <div class="product-actions" v-if="$page.props.auth.role === 'Manager'">
                        <Link :href="`/products/${product.id}/edit`" class="btn-edit"><Icon name="pencil" :size="14" /> Edit</Link>
                        <button 
                            v-if="product.quantity > 0 && (expiryStatus(product) === 'expired' || expiryStatus(product) === 'expiring_soon')" 
                            @click="openWasteModal(product)" 
                            class="btn-waste" 
                            title="Log as Discarded/Waste"
                        >
                            <Icon name="trash" :size="14" /> Waste
                        </button>
                        <button @click="deleteProduct(product.id)" class="btn-delete"><Icon name="trash-2" :size="14" /> Delete</button>
                    </div>
                    <div class="product-actions" v-else>
                        <Link :href="`/products/${product.id}`" class="btn-view" style="width: 100%; text-align: center; display: flex; justify-content: center; align-items: center; gap: 4px;"><Icon name="eye" :size="14" /> View Details</Link>
                    </div>
                </div>
            </div>

            <div v-if="filteredProducts.length === 0" class="empty-state">
                <div class="empty-icon"><Icon name="package" :size="48" /></div>
                <h3>No Products Found</h3>
                <p>Try adjusting your search or active filter chips</p>
            </div>

            <div v-if="totalPages > 1" class="pagination">
                <button 
                    v-if="currentPage > 1" 
                    @click="previousPage" 
                    class="btn-pagination"
                    :disabled="currentPage === 1"
                >
                    ← Previous
                </button>
                <span class="page-info">Page {{ currentPage }} of {{ totalPages }}</span>
                <button 
                    v-if="currentPage < totalPages" 
                    @click="nextPage" 
                    class="btn-pagination"
                    :disabled="currentPage === totalPages"
                >
                    Next →
                </button>
            </div>
        </div>

        <!-- Waste / Discard Modal -->
        <div v-if="wasteModalOpen" class="waste-modal-backdrop" @click="wasteModalOpen = false">
            <div class="waste-modal" @click.stop>
                <div class="waste-modal-header">
                    <h3>Record Waste / Discard</h3>
                    <button class="btn-close" @click="wasteModalOpen = false">×</button>
                </div>
                <div class="waste-modal-body" v-if="selectedWasteProduct">
                    <p class="waste-product-info">
                        Product: <strong>{{ selectedWasteProduct.name }}</strong> (Available: {{ selectedWasteProduct.quantity }} {{ selectedWasteProduct.unit }})
                    </p>
                    <div class="form-group">
                        <label>Quantity to Discard:</label>
                        <input 
                            type="number" 
                            v-model.number="wasteForm.quantity" 
                            :max="selectedWasteProduct.quantity" 
                            min="1" 
                            class="form-control"
                        />
                    </div>
                    <div class="form-group">
                        <label>Reason for Disposal:</label>
                        <select v-model="wasteForm.reason" class="form-control">
                            <option value="Expired / Past shelf life">Expired / Past shelf life</option>
                            <option value="Spoilage / Mold">Spoilage / Mold</option>
                            <option value="Damaged packaging / Broken seal">Damaged packaging / Broken seal</option>
                            <option value="Product recall">Product recall</option>
                        </select>
                    </div>
                </div>
                <div class="waste-modal-footer">
                    <button class="btn-cancel" @click="wasteModalOpen = false">Cancel</button>
                    <button class="btn-confirm-waste" :disabled="submittingWaste" @click="submitWaste">
                        {{ submittingWaste ? 'Logging...' : 'Confirm Discard' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation -->
        <ConfirmDialog
            :open="confirmOpen"
            title="Delete Product"
            message="Are you sure you want to delete this product? This action cannot be undone."
            confirm-text="Delete"
            @confirm="confirmDelete"
            @cancel="confirmOpen = false"
        />
    </AppLayout>
</template>

<script>
import { Link } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@Layouts/AppLayout.vue';
import Icon from '@Components/UI/Icon.vue';
import ConfirmDialog from '@Components/UI/ConfirmDialog.vue';

export default {
    components: {
        Link,
        AppLayout,
        Icon,
        ConfirmDialog,
    },
    props: {
        products: Array,
        categories: Array,
    },
    setup(props) {
        const search = ref('');
        const activeFilter = ref('all');
        const currentPage = ref(1);
        const itemsPerPage = 12;

        const wasteModalOpen = ref(false);
        const selectedWasteProduct = ref(null);
        const submittingWaste = ref(false);
        const wasteForm = ref({
            quantity: 1,
            reason: 'Expired / Past shelf life'
        });

        function setFilter(filter) {
            activeFilter.value = filter;
            currentPage.value = 1;
        }

        const filteredProducts = computed(() => {
            let filtered = props.products;

            // Apply filter chip
            if (activeFilter.value === 'low') {
                filtered = filtered.filter(p => {
                    const status = getStockStatus(p.quantity, p.max_stock);
                    return status === 'Low Stock' || status === 'Out of Stock';
                });
            } else if (activeFilter.value === 'expiring') {
                filtered = filtered.filter(p => expiryStatus(p) === 'expiring_soon');
            } else if (activeFilter.value === 'expired') {
                filtered = filtered.filter(p => expiryStatus(p) === 'expired');
            }
            
            if (search.value) {
                const searchTerm = search.value.toLowerCase().trim();
                filtered = filtered.filter(product => 
                    product.name.toLowerCase().includes(searchTerm) ||
                    (product.category && product.category.name.toLowerCase().includes(searchTerm)) ||
                    (product.barcode && product.barcode.toLowerCase().includes(searchTerm))
                );
            }
            
            return filtered;
        });

        const totalValue = computed(() => {
            return props.products.reduce((total, product) => {
                return total + (product.quantity * product.unit_price);
            }, 0);
        });

        const lowStockCount = computed(() => {
            return props.products.filter(product => {
                const status = getStockStatus(product.quantity, product.max_stock);
                return status === 'Low Stock' || status === 'Out of Stock';
            }).length;
        });

        const expiringSoonCount = computed(() => {
            return props.products.filter(product => expiryStatus(product) === 'expiring_soon').length;
        });

        const expiredCount = computed(() => {
            return props.products.filter(product => expiryStatus(product) === 'expired').length;
        });

        const totalPages = computed(() => {
            return Math.ceil(filteredProducts.value.length / itemsPerPage);
        });

        const paginatedProducts = computed(() => {
            const start = (currentPage.value - 1) * itemsPerPage;
            const end = start + itemsPerPage;
            return filteredProducts.value.slice(start, end);
        });

        function getStockStatus(quantity, maxStock) {
            if (quantity === 0) return 'Out of Stock';
            if (maxStock && quantity <= maxStock * 0.2) return 'Low Stock';
            if (maxStock && quantity <= maxStock * 0.5) return 'Medium';
            return 'In Stock';
        }

        function getStockStatusClass(quantity, maxStock) {
            const s = getStockStatus(quantity, maxStock);
            if (s === 'Out of Stock') return 'out';
            if (s === 'Low Stock') return 'low';
            if (s === 'Medium') return 'medium';
            return 'high';
        }

        function expiryStatus(product) {
            if (!product.expiry_date) return 'none';
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            const expiry = new Date(product.expiry_date.substring(0, 10) + 'T00:00:00');
            const days = Math.ceil((expiry - today) / (1000 * 60 * 60 * 24));
            if (days < 0) return 'expired';
            if (days <= 7) return 'expiring_soon';
            return 'ok';
        }

        function expiryLabel(product) {
            if (!product.expiry_date) return '—';
            const date = product.expiry_date.substring(0, 10);
            const status = expiryStatus(product);
            if (status === 'expired') return `${date} (expired!)`;
            if (status === 'expiring_soon') return `${date} (soon)`;
            return date;
        }

        const confirmOpen = ref(false);
        const pendingDeleteId = ref(null);

        function deleteProduct(id) {
            pendingDeleteId.value = id;
            confirmOpen.value = true;
        }

        function confirmDelete() {
            if (pendingDeleteId.value !== null) {
                router.delete(`/products/${pendingDeleteId.value}`);
                confirmOpen.value = false;
                pendingDeleteId.value = null;
            }
        }

        function openWasteModal(product) {
            selectedWasteProduct.value = product;
            wasteForm.value.quantity = 1;
            wasteModalOpen.value = true;
        }

        function submitWaste() {
            if (!selectedWasteProduct.value) return;
            submittingWaste.value = true;
            router.post(`/products/${selectedWasteProduct.value.id}/waste`, wasteForm.value, {
                onFinish: () => {
                    submittingWaste.value = false;
                    wasteModalOpen.value = false;
                }
            });
        }

        function previousPage() {
            if (currentPage.value > 1) {
                currentPage.value--;
            }
        }

        function nextPage() {
            if (currentPage.value < totalPages.value) {
                currentPage.value++;
            }
        }

        function formatNumber(num) {
            return parseFloat(num).toFixed(2);
        }

        return {
            search,
            activeFilter,
            setFilter,
            currentPage,
            filteredProducts,
            totalValue,
            lowStockCount,
            expiringSoonCount,
            expiredCount,
            totalPages,
            paginatedProducts,
            getStockStatus,
            getStockStatusClass,
            expiryStatus,
            expiryLabel,
            deleteProduct,
            confirmDelete,
            confirmOpen,
            wasteModalOpen,
            selectedWasteProduct,
            submittingWaste,
            wasteForm,
            openWasteModal,
            submitWaste,
            previousPage,
            nextPage,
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

.btn-secondary-action {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: var(--bg-surface);
    color: var(--text-primary);
    border: 1px solid var(--border-color);
    padding: var(--space-2) var(--space-4);
    border-radius: var(--radius-md);
    font-size: 0.875rem;
    font-weight: 600;
    text-decoration: none;
    transition: all var(--transition-normal);
}

.btn-secondary-action:hover {
    background: var(--bg-subtle, var(--gray-50));
    border-color: var(--brand-primary);
    color: var(--brand-primary);
}

/* Filter Chips */
.filter-chips {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.filter-chip {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.813rem;
    font-weight: 600;
    border: 1px solid var(--border-color);
    background: var(--bg-surface);
    color: var(--text-muted);
    cursor: pointer;
    transition: all 0.15s ease;
}

.filter-chip:hover {
    background: var(--bg-subtle);
    color: var(--text-primary);
}

.filter-chip.active {
    background: var(--brand-primary);
    color: #ffffff;
    border-color: var(--brand-primary);
}

.chip-warning.active {
    background: #f59e0b;
    border-color: #f59e0b;
}

.chip-info.active {
    background: #3b82f6;
    border-color: #3b82f6;
}

.chip-danger.active {
    background: #ef4444;
    border-color: #ef4444;
}

.btn-waste {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    background: rgba(239, 68, 68, 0.1);
    color: #ef4444;
    border: 1px solid rgba(239, 68, 68, 0.2);
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.75rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.btn-waste:hover {
    background: #ef4444;
    color: #ffffff;
}

/* Waste Modal */
.waste-modal-backdrop {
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

.waste-modal {
    background: var(--bg-surface, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    max-width: 480px;
    width: 100%;
    box-shadow: 0 20px 25px -5px rgba(0,0,0,0.2);
    overflow: hidden;
}

.waste-modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 16px 20px;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
}

.waste-modal-header h3 {
    margin: 0;
    font-size: 1.125rem;
    font-weight: 700;
    color: var(--text-primary, #1e293b);
}

.btn-close {
    background: transparent;
    border: none;
    font-size: 1.5rem;
    cursor: pointer;
    color: var(--text-muted, #64748b);
}

.waste-modal-body {
    padding: 20px;
}

.waste-product-info {
    font-size: 0.938rem;
    color: var(--text-primary, #334155);
    margin-bottom: 16px;
    padding: 10px;
    background: var(--bg-subtle, #f8fafc);
    border-radius: 6px;
    border: 1px solid var(--border-color, #e2e8f0);
}

.form-group {
    margin-bottom: 14px;
}

.form-group label {
    display: block;
    font-size: 0.813rem;
    font-weight: 600;
    color: var(--text-secondary, #475569);
    margin-bottom: 6px;
}

.form-control {
    width: 100%;
    padding: 8px 12px;
    border: 1px solid var(--border-color, #cbd5e1);
    background: var(--bg-surface, #ffffff);
    color: var(--text-primary, #111827);
    border-radius: 6px;
    font-size: 0.875rem;
}

.waste-modal-footer {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    padding: 14px 20px;
    background: var(--bg-subtle, #f8fafc);
    border-top: 1px solid var(--border-color, #e2e8f0);
}

.btn-cancel {
    padding: 8px 16px;
    border: 1px solid var(--border-color, #cbd5e1);
    background: var(--bg-surface, #ffffff);
    color: var(--text-secondary, #374151);
    border-radius: 6px;
    font-size: 0.875rem;
    font-weight: 600;
    cursor: pointer;
}

.btn-confirm-waste {
    padding: 8px 16px;
    background: #ef4444;
    color: #ffffff;
    border: none;
    border-radius: 6px;
    font-size: 0.875rem;
    font-weight: 600;
    cursor: pointer;
}

.product-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: var(--space-4);
    margin-bottom: var(--space-6);
    padding: var(--space-4);
    background: var(--bg-subtle, var(--gray-50));
    border-radius: var(--radius-lg);
    border: 1px solid var(--border-color, var(--gray-200));
}

.stat-item {
    text-align: center;
    padding: var(--space-4);
    background: var(--bg-surface);
    border-radius: var(--radius-md);
    border: 1px solid var(--border-color, var(--gray-200));
    box-shadow: var(--shadow-sm);
    transition: var(--transition-fast);
}

.stat-item:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-md);
}

.stat-icon {
    width: 46px;
    height: 46px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto var(--space-2.5);
    transition: all 0.2s ease;
}

.stat-icon-primary {
    background: rgba(45, 95, 63, 0.12);
    color: #2d5f3f;
}

.stat-icon-success {
    background: rgba(16, 185, 129, 0.12);
    color: #10b981;
}

.stat-icon-warning {
    background: rgba(245, 158, 11, 0.14);
    color: #d97706;
}

.stat-icon-info {
    background: rgba(59, 130, 246, 0.12);
    color: #2563eb;
}

[data-theme="dark"] .stat-icon-primary {
    background: rgba(127, 184, 154, 0.2);
    color: #a7f3d0;
}

[data-theme="dark"] .stat-icon-success {
    background: rgba(52, 211, 153, 0.2);
    color: #6ee7b7;
}

[data-theme="dark"] .stat-icon-warning {
    background: rgba(251, 191, 36, 0.2);
    color: #fcd34d;
}

[data-theme="dark"] .stat-icon-info {
    background: rgba(96, 165, 250, 0.2);
    color: #93c5fd;
}

.stat-label {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--text-muted, var(--gray-600));
    text-transform: uppercase;
    letter-spacing: 0.05em;
    margin-bottom: var(--space-1);
}

.stat-value {
    font-size: 1.35rem;
    font-weight: 800;
    color: var(--text-primary, var(--gray-800));
}

.text-success {
    color: #10b981;
}

.text-warning {
    color: #d97706;
}

.text-info {
    color: #2563eb;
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
    max-width: 300px;
}

.search-input {
    flex: 1;
    border: none;
    outline: none;
    font-size: 0.875rem;
    color: var(--gray-700);
}

.category-filter {
    padding: var(--space-2) var(--space-4);
    border: 1px solid var(--gray-300);
    border-radius: var(--radius-md);
    background: var(--bg-surface);
    font-size: 0.875rem;
    color: var(--gray-700);
    min-width: 150px;
}

.products-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: var(--space-5);
    margin-bottom: var(--space-6);
}

.product-card {
    background: var(--bg-surface);
    border: 1px solid var(--border-color, var(--gray-200));
    border-radius: var(--radius-lg);
    overflow: hidden;
    transition: var(--transition-normal);
    display: flex;
    flex-direction: column;
    height: 100%;
}

.product-card:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-md);
}

.product-header {
    padding: var(--space-4);
    border-bottom: 1px solid var(--border-color, var(--gray-200));
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: var(--space-2);
}

.product-name {
    font-size: 1rem;
    font-weight: 600;
    color: var(--text-primary, var(--gray-800));
    margin: 0;
}

.product-details {
    padding: var(--space-4);
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: var(--space-2.5);
}

.detail-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 0.875rem;
}

.detail-label {
    color: var(--text-muted, var(--gray-600));
    font-weight: 500;
}

.detail-value {
    color: var(--text-primary, var(--gray-800));
    font-weight: 600;
}

.detail-value.expiry-ok { color: #28a745; }
.detail-value.expiry-expiring_soon { color: #fd7e14; }
.detail-value.expiry-expired { color: #dc3545; }

.product-actions {
    padding: var(--space-4);
    display: flex;
    gap: var(--space-3);
    border-top: 1px solid var(--border-color, var(--gray-200));
    margin-top: auto;
}

.btn-edit,
.btn-delete {
    flex: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: var(--space-1.5);
    height: 36px;
    padding: 0 var(--space-3);
    border-radius: var(--radius-md);
    font-size: 0.875rem;
    font-weight: 500;
    text-decoration: none;
    border: none;
    cursor: pointer;
    box-sizing: border-box;
    transition: var(--transition-normal);
}

.btn-edit {
    background: var(--status-info);
    color: white;
}

.btn-edit:hover {
    background: #1d4ed8;
}

.btn-delete {
    background: var(--status-error);
    color: white;
}

.btn-delete:hover {
    background: #dc2626;
}

.empty-state {
    text-align: center;
    padding: var(--space-12);
    color: var(--gray-500);
}

.empty-icon {
    font-size: 4rem;
    margin-bottom: var(--space-4);
}

.pagination {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: var(--space-4);
    padding: var(--space-6);
    border-top: 1px solid var(--gray-200);
}

.btn-pagination {
    padding: var(--space-2) var(--space-4);
    background: var(--gray-100);
    color: var(--gray-700);
    border: 1px solid var(--gray-300);
    border-radius: var(--radius-md);
    cursor: pointer;
    transition: var(--transition-normal);
}

.btn-pagination:hover:not(:disabled) {
    background: var(--gray-200);
}

.btn-pagination:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.page-info {
    padding: var(--space-2) var(--space-4);
    color: var(--gray-600);
    font-size: 0.875rem;
}

/* Responsive Design */
@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: var(--space-3);
    }

    .header-actions {
        width: 100%;
        flex-direction: column;
        gap: var(--space-2);
    }

    .btn-secondary-action,
    .btn-submit {
        width: 100%;
        justify-content: center;
        min-height: 44px;
    }

    .filter-chips {
        flex-wrap: nowrap;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        padding-bottom: 6px;
        width: 100%;
    }

    .filter-chip {
        flex-shrink: 0;
        white-space: nowrap;
    }

    .search-bar {
        width: 100%;
        max-width: 100%;
    }

    .product-stats {
        grid-template-columns: 1fr;
        gap: var(--space-3);
    }
    
    .products-grid {
        grid-template-columns: 1fr;
        gap: var(--space-3);
    }
}
</style>
