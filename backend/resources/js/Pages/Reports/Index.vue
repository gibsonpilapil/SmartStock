<template>
    <AppLayout>
        <Head title="Reports & Sales History" />
        <div class="page-header">
            <h1>Reports &amp; Sales History</h1>
            <div class="header-actions">
                <select v-model="selectedPeriod" @change="updatePeriod" class="form-input period-select">
                    <option value="today">Today</option>
                    <option value="this_week">This Week</option>
                    <option value="this_month">This Month</option>
                    <option value="custom">Custom Range</option>
                </select>
                <button @click="exportReport" class="btn-export-excel" title="Download Excel / CSV Report">
                    <Icon name="download" :size="16" />
                    <span>Export Report</span>
                </button>
                <button @click="exportSales" class="btn-export-excel" title="Download the Sales History list">
                    <Icon name="download" :size="16" />
                    <span>Export Sales</span>
                </button>
            </div>
        </div>

        <div v-if="selectedPeriod === 'custom'" class="custom-range card">
            <label>From <input type="date" v-model="form.start_date" class="form-input" /></label>
            <label>To <input type="date" v-model="form.end_date" class="form-input" /></label>
            <button @click="applyFilters" class="btn-filter">Apply Range</button>
        </div>

        <div class="dashboard-grid">
            <!-- Summary Card -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><Icon name="wallet" /> Total Revenue</h3>
                </div>
                <div class="revenue-display">
                    <div class="revenue-amount">₱{{ formatNumber(totalRevenue) }}</div>
                    <div class="revenue-period">{{ periodLabel }} Sales<template v-if="selectedCashierName"> — {{ selectedCashierName }}</template></div>
                </div>
            </div>

            <!-- Top Products -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><Icon name="trophy" /> Top 5 Products</h3>
                </div>
                <div class="top-products-list">
                    <div v-if="!topProducts || topProducts.length === 0" class="empty-state-small">
                        <div class="empty-icon"><Icon name="inbox" :size="32" /></div>
                        <p>No sales recorded for this period</p>
                    </div>
                    <div v-for="(product, index) in topProducts" :key="product.id" class="top-product-item">
                        <div class="product-rank">{{ index + 1 }}</div>
                        <div class="product-info">
                            <div class="product-name">{{ product.product?.name || 'N/A' }}</div>
                            <div class="product-category">{{ product.product?.category?.name || 'N/A' }}</div>
                        </div>
                        <div class="product-stats">
                            <div class="product-sold">{{ product.total_sold }} sold</div>
                            <div class="product-revenue">₱{{ formatNumber(product.revenue) }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Detailed Sales Table -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><Icon name="bar-chart-3" /> Detailed Sales Report</h3>
            </div>
            
            <div class="table-responsive">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Units Sold</th>
                            <th>Transactions</th>
                            <th>Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!detailedSales || detailedSales.length === 0">
                            <td colspan="5" class="empty-table-cell">
                                <div class="empty-state-table">
                                    <Icon name="inbox" :size="36" />
                                    <span>No detailed sales data available for this period</span>
                                </div>
                            </td>
                        </tr>
                        <tr v-for="item in detailedSales" :key="item.product_id">
                            <td><strong>{{ item.product?.name || 'N/A' }}</strong></td>
                            <td>{{ item.product?.category?.name || 'N/A' }}</td>
                            <td>{{ item.total_sold }}</td>
                            <td>{{ item.transaction_count }}</td>
                            <td><strong>₱{{ formatNumber(item.revenue) }}</strong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Per-Cashier Audit -->
        <div class="card" style="margin-bottom: var(--space-6);">
            <div class="card-header">
                <h3 class="card-title"><Icon name="users" /> Per-Cashier Audit</h3>
                <select v-if="cashiers && cashiers.length" v-model="selectedCashierIdLocal" @change="selectCashier" class="form-input period-select" style="width: 220px;">
                    <option value="">All Cashiers</option>
                    <option v-for="c in cashiers" :key="c.id" :value="String(c.id)">{{ c.name }} ({{ c.role }})</option>
                </select>
                <span v-else-if="selectedCashierId" class="conversion-badge">Showing your own audit only</span>
            </div>
            <div class="table-responsive">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Cashier</th>
                            <th>Completed Sales</th>
                            <th>Total Revenue</th>
                            <th>Member Sales</th>
                            <th>Walk-in Sales</th>
                            <th>Voided</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!perCashier || perCashier.length === 0">
                            <td colspan="6" class="empty-table-cell">No sales recorded for this period</td>
                        </tr>
                        <tr v-for="row in perCashier" :key="row.user_id" :class="{ 'row-selected': String(row.user_id) === String(selectedCashierId) }">
                            <td><strong>{{ row.cashier_name }}</strong> <span class="text-muted">{{ row.cashier_role }}</span></td>
                            <td>{{ row.completed_count }}</td>
                            <td><strong>₱{{ formatNumber(row.total_revenue) }}</strong></td>
                            <td>{{ row.member_count }}</td>
                            <td>{{ row.visitor_count }}</td>
                            <td>{{ row.voided_count }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="selectedCashierId && cashierActivity" class="activity-section">
                <h4 class="top-members-title"><Icon name="clipboard-list" :size="16" /> Audit Trail — {{ selectedCashierName || 'Selected Cashier' }}</h4>
                <div v-if="cashierActivity.length === 0" class="empty-state-small"><p>No recorded activity for this cashier yet</p></div>
                <ul v-else class="activity-list">
                    <li v-for="log in cashierActivity" :key="log.id">
                        <span class="activity-desc">{{ log.description }}</span>
                        <span class="activity-meta">{{ formatDate(log.created_at) }} · {{ log.action }} / {{ log.model }}</span>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Sales History (combined — formerly the separate /sales tab) -->
        <div class="card" style="margin-bottom: var(--space-6);">
            <div class="card-header">
                <h3 class="card-title"><Icon name="shopping-cart" /> Sales History</h3>
                <span v-if="salesMetrics" class="conversion-badge">
                    Filtered: ₱{{ formatNumber(salesMetrics.totalRevenue) }} · {{ salesMetrics.totalCompleted }} completed
                    (Members ₱{{ formatNumber(salesMetrics.memberRevenue) }} / Walk-in ₱{{ formatNumber(salesMetrics.visitorRevenue) }})
                    · Today: ₱{{ formatNumber(salesMetrics.todayRevenue) }}
                </span>
            </div>

            <form class="sales-filters" @submit.prevent="applyFilters">
                <input type="text" v-model="form.search" placeholder="Search invoice, customer, cashier, member…" class="form-input" />
                <select v-model="form.customer_type" class="form-input">
                    <option value="">All Customers</option>
                    <option value="member">SLP Members</option>
                    <option value="visitor">Visitors / Walk-in</option>
                </select>
                <select v-model="form.payment_method" class="form-input">
                    <option value="">All Payments</option>
                    <option value="cash">Cash</option>
                    <option value="gcash">GCash</option>
                    <option value="card">Card</option>
                </select>
                <select v-model="form.status" class="form-input">
                    <option value="">All Statuses</option>
                    <option value="completed">Completed</option>
                    <option value="voided">Voided</option>
                    <option value="refunded">Refunded</option>
                </select>
                <button type="submit" class="btn-filter"><Icon name="filter" :size="14" /> Apply</button>
                <button type="button" class="btn-reset" @click="resetFilters"><Icon name="rotate-ccw" :size="14" /> Reset</button>
            </form>

            <div class="table-responsive">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Invoice #</th>
                            <th>Date &amp; Time</th>
                            <th>Cashier / Staff</th>
                            <th>Customer Type</th>
                            <th>Customer / Member</th>
                            <th>Payment</th>
                            <th>Items</th>
                            <th>Total (₱)</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!sales || !sales.data || sales.data.length === 0">
                            <td colspan="10" class="empty-table-cell">
                                <div class="empty-state-table">
                                    <Icon name="clipboard-list" :size="36" />
                                    <span>No sales receipts found</span>
                                </div>
                            </td>
                        </tr>
                        <tr v-for="sale in sales.data" :key="sale.id" :class="{ 'row-voided': sale.status === 'voided' }">
                            <td><strong>{{ sale.invoice_no }}</strong></td>
                            <td>{{ formatDate(sale.created_at) }}</td>
                            <td>{{ sale.user?.name || 'Staff' }}</td>
                            <td>
                                <span v-if="sale.member" class="points-badge">Member</span>
                                <span v-else>Visitor</span>
                            </td>
                            <td>
                                <span v-if="sale.member">{{ sale.member.name }}<span v-if="sale.member.slp_id" class="slp-id-pill">{{ sale.member.slp_id }}</span></span>
                                <span v-else-if="sale.customer_name">{{ sale.customer_name }}</span>
                                <span v-else class="text-muted">Walk-in</span>
                            </td>
                            <td>{{ (sale.payment_method || 'CASH').toUpperCase() }}</td>
                            <td>{{ (sale.items || []).reduce((acc, i) => acc + (i.quantity || 0), 0) }} pcs</td>
                            <td><strong>₱{{ formatNumber(sale.total_amount) }}</strong></td>
                            <td>
                                <span class="status-badge" :class="sale.status === 'completed' ? 'badge-success' : 'badge-danger'">{{ sale.status }}</span>
                            </td>
                            <td>
                                <button @click="openReceipt(sale)" class="btn-action" title="View Full Receipt">
                                    <Icon name="eye" :size="14" /> Receipt
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="sales && sales.links && sales.links.length > 3" class="pagination-nav">
                <template v-for="(link, index) in sales.links" :key="index">
                    <span v-if="link.url === null" class="pagination-item pagination-disabled" v-html="link.label" />
                    <Link v-else :href="link.url" class="pagination-item" :class="{ 'pagination-active': link.active }" v-html="link.label" />
                </template>
            </div>
            <div v-if="sales" class="footer-info">Showing {{ sales.from || 0 }} to {{ sales.to || 0 }} of {{ sales.total || 0 }} total records</div>
        </div>

        <!-- Receipt Modal -->
        <div v-if="receiptModal" class="modal-backdrop" @click.self="receiptModal = false">
            <div class="receipt-card">
                <div class="receipt-header">
                    <h3>SMARTSTOCK POS RECEIPT</h3>
                    <div><strong>Invoice:</strong> {{ selectedSale?.invoice_no }}</div>
                    <div><strong>Date:</strong> {{ formatDate(selectedSale?.created_at) }}</div>
                    <div><strong>Cashier / Staff:</strong> {{ selectedSale?.user?.name || 'Staff' }}</div>
                    <div v-if="selectedSale?.member"><strong>SLP Member:</strong> {{ selectedSale?.member?.name }} <span v-if="selectedSale?.member?.slp_id">({{ selectedSale?.member?.slp_id }})</span></div>
                    <div v-else-if="selectedSale?.customer_name"><strong>Customer:</strong> {{ selectedSale?.customer_name }}</div>
                    <div><strong>Status:</strong> <span style="text-transform: uppercase; font-weight: bold;">{{ selectedSale?.status }}</span></div>
                </div>
                <div class="receipt-divider"></div>
                <div class="receipt-items">
                    <div v-for="item in selectedSale?.items" :key="item.id" class="receipt-item-row">
                        <span>{{ item.product_name || item.product?.name || 'Product' }} × {{ item.quantity }}</span>
                        <span>₱{{ formatNumber(item.subtotal) }}</span>
                    </div>
                </div>
                <div class="receipt-divider"></div>
                <div class="receipt-totals">
                    <div><span>Subtotal</span><span>₱{{ formatNumber(selectedSale?.subtotal) }}</span></div>
                    <div v-if="parseFloat(selectedSale?.discount_amount || 0) > 0"><span>Discount</span><span>−₱{{ formatNumber(selectedSale?.discount_amount) }}</span></div>
                    <div><strong>Total</strong><strong>₱{{ formatNumber(selectedSale?.total_amount) }}</strong></div>
                    <div><span>Payment</span><span>{{ (selectedSale?.payment_method || 'CASH').toUpperCase() }}</span></div>
                    <div v-if="selectedSale?.amount_tendered !== null && selectedSale?.amount_tendered !== undefined"><span>Tendered</span><span>₱{{ formatNumber(selectedSale?.amount_tendered) }}</span></div>
                    <div v-if="selectedSale?.change_amount !== null && selectedSale?.change_amount !== undefined"><span>Change</span><span>₱{{ formatNumber(selectedSale?.change_amount) }}</span></div>
                </div>
                <div class="receipt-footer">
                    <button type="button" @click="printReceipt" class="btn-print"><Icon name="printer" :size="16" /> Print Receipt</button>
                    <button type="button" @click="receiptModal = false" class="btn-reset">Close</button>
                </div>
            </div>
        </div>

        <!-- SLP Member Loyalty -->
        <div class="card loyalty-card" style="margin-bottom: var(--space-6);">
            <div class="card-header">
                <h3 class="card-title"><Icon name="award" /> SLP Member Loyalty ({{ periodLabel }})</h3>
                <div class="conversion-badge">
                    <Icon name="info" :size="14" />
                    <span>Rate: 100 pts = ₱5.00 Credit (1 pt / ₱1 spent)</span>
                </div>
            </div>
            
            <div class="loyalty-grid" v-if="loyalty">
                <div class="loyalty-stat-card earned">
                    <div class="stat-icon-wrapper">
                        <Icon name="zap" :size="20" />
                    </div>
                    <div class="stat-content">
                        <div class="loyalty-value">{{ loyalty.points_earned }}</div>
                        <div class="loyalty-label">Points Earned</div>
                    </div>
                </div>
                <div class="loyalty-stat-card redeemed">
                    <div class="stat-icon-wrapper">
                        <Icon name="refresh-cw" :size="20" />
                    </div>
                    <div class="stat-content">
                        <div class="loyalty-value">{{ loyalty.points_redeemed }}</div>
                        <div class="loyalty-label">Points Redeemed</div>
                    </div>
                </div>
                <div class="loyalty-stat-card credit">
                    <div class="stat-icon-wrapper">
                        <Icon name="wallet" :size="20" />
                    </div>
                    <div class="stat-content">
                        <div class="loyalty-value">₱{{ formatNumber(loyalty.credit_redeemed) }}</div>
                        <div class="loyalty-label">Credit Value Redeemed</div>
                    </div>
                </div>
            </div>

            <div v-if="loyalty && loyalty.top_members.length" class="top-members-section">
                <div class="section-sub-header">
                    <h4 class="top-members-title"><Icon name="trophy" :size="16" /> Top Loyalty Members</h4>
                </div>
                <div class="table-responsive">
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>SLP ID</th>
                                <th>Points Balance</th>
                                <th>Store Credit</th>
                                <th>Total Points Earned</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="m in loyalty.top_members" :key="m.id">
                                <td>
                                    <strong>{{ m.name }}</strong>
                                </td>
                                <td>
                                    <span class="slp-id-pill">{{ m.slp_id || 'N/A' }}</span>
                                </td>
                                <td>
                                    <span class="badge points-badge">{{ m.points_balance }} pts</span>
                                </td>
                                <td>
                                    <strong class="text-success">₱{{ formatNumber(m.credit_balance) }}</strong>
                                </td>
                                <td>{{ m.total_points_earned }} pts</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '@Layouts/AppLayout.vue';
import Icon from '@Components/UI/Icon.vue';

export default {
    components: {
        Link,
        AppLayout,
        Icon,
    },
    props: {
        topProducts: Array,
        period: String,
        totalRevenue: Number,
        detailedSales: Array,
        loyalty: Object,
        perCashier: Array,
        cashiers: Array,
        selectedCashierId: [Number, String],
        cashierActivity: Array,
        sales: Object,
        salesMetrics: Object,
        filters: Object,
    },
    setup(props) {
        const selectedPeriod = ref(props.period || 'this_month');
        const selectedCashierIdLocal = ref(props.selectedCashierId ? String(props.selectedCashierId) : '');
        const receiptModal = ref(false);
        const selectedSale = ref(null);

        const form = ref({
            search: props.filters?.search || '',
            customer_type: props.filters?.customer_type || '',
            payment_method: props.filters?.payment_method || '',
            status: props.filters?.status || '',
            start_date: props.filters?.start_date || '',
            end_date: props.filters?.end_date || '',
        });

        const periodLabels = {
            today: 'Today',
            this_week: 'This Week',
            this_month: 'This Month',
            custom: 'Custom Range',
            single_day: 'Single Day',
            daily: 'Today',
            weekly: 'This Week',
            monthly: 'This Month',
        };
        const periodLabel = periodLabels[selectedPeriod.value] || 'This Month';

        const selectedCashierName = (() => {
            const row = (props.perCashier || []).find(r => String(r.user_id) === String(props.selectedCashierId));
            if (row) return row.cashier_name;
            const c = (props.cashiers || []).find(c => String(c.id) === String(props.selectedCashierId));
            return c ? c.name : '';
        })();

        function currentParams(extra = {}) {
            return {
                period: selectedPeriod.value,
                cashier_id: selectedCashierIdLocal.value || undefined,
                search: form.value.search || undefined,
                customer_type: form.value.customer_type || undefined,
                payment_method: form.value.payment_method || undefined,
                status: form.value.status || undefined,
                start_date: selectedPeriod.value === 'custom' ? (form.value.start_date || undefined) : undefined,
                end_date: selectedPeriod.value === 'custom' ? (form.value.end_date || undefined) : undefined,
                ...extra,
            };
        }

        function visit(extra = {}) {
            router.get('/reports', currentParams(extra), {
                preserveState: true,
                preserveScroll: true,
            });
        }

        function updatePeriod() {
            visit();
        }

        function selectCashier() {
            visit();
        }

        function applyFilters() {
            visit();
        }

        function resetFilters() {
            form.value = { search: '', customer_type: '', payment_method: '', status: '', start_date: '', end_date: '' };
            visit();
        }

        function exportReport() {
            const params = new URLSearchParams();
            params.set('period', selectedPeriod.value);
            if (selectedCashierIdLocal.value) params.set('cashier_id', selectedCashierIdLocal.value);
            if (selectedPeriod.value === 'custom') {
                if (form.value.start_date) params.set('start_date', form.value.start_date);
                if (form.value.end_date) params.set('end_date', form.value.end_date);
            }
            window.location.href = `/reports/export?${params.toString()}`;
        }

        function exportSales() {
            const params = new URLSearchParams();
            const p = currentParams();
            Object.entries(p).forEach(([k, v]) => { if (v !== undefined) params.set(k, v); });
            window.location.href = `/sales/export?${params.toString()}`;
        }

        function openReceipt(sale) {
            selectedSale.value = sale;
            receiptModal.value = true;
        }

        function printReceipt() {
            window.print();
        }

        function formatDate(dateString) {
            if (!dateString) return 'N/A';
            return new Date(dateString).toLocaleString('en-PH', {
                year: 'numeric', month: 'short', day: 'numeric',
                hour: '2-digit', minute: '2-digit',
            });
        }

        function formatNumber(num) {
            return parseFloat(num || 0).toFixed(2);
        }

        return {
            selectedPeriod,
            selectedCashierIdLocal,
            form,
            periodLabel,
            selectedCashierName,
            receiptModal,
            selectedSale,
            updatePeriod,
            selectCashier,
            applyFilters,
            resetFilters,
            exportReport,
            exportSales,
            openReceipt,
            printReceipt,
            formatDate,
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
    color: var(--text-primary);
    margin: 0;
}

.header-actions {
    display: flex;
    gap: var(--space-3);
    align-items: center;
}

.period-select {
    width: 140px;
}

.btn-export-excel {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #059669;
    color: #ffffff;
    border: none;
    padding: 10px 18px;
    border-radius: var(--radius-md, 8px);
    font-size: 0.875rem;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    transition: background 0.15s ease, transform 0.1s ease;
}
.btn-export-excel:hover {
    background: #047857;
    transform: translateY(-1px);
}

.dashboard-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: var(--space-6);
    margin-bottom: var(--space-6);
}

.revenue-display {
    text-align: center;
    padding: var(--space-8) var(--space-6);
}

.revenue-amount {
    font-size: 2.5rem;
    font-weight: 700;
    color: var(--brand-primary);
    margin-bottom: var(--space-2);
}

.revenue-period {
    font-size: 1rem;
    color: var(--text-muted);
    font-weight: 500;
}

.top-products-list {
    padding: var(--space-4);
}

.empty-state-small {
    text-align: center;
    padding: var(--space-8) var(--space-4);
    color: var(--text-muted);
}

.empty-icon {
    display: flex;
    justify-content: center;
    margin-bottom: var(--space-2);
    opacity: 0.5;
}

.top-product-item {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    padding: var(--space-3);
    border-radius: var(--radius-md);
    margin-bottom: var(--space-2);
    background: var(--bg-subtle);
    border: 1px solid var(--border-light);
    transition: var(--transition-fast);
}

.top-product-item:hover {
    background: var(--border-light);
    transform: translateX(2px);
}

.product-rank {
    width: 30px;
    height: 30px;
    background: var(--brand-primary);
    color: white;
    border-radius: var(--radius-full);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 0.875rem;
    flex-shrink: 0;
}

.product-info {
    flex: 1;
}

.product-name {
    font-weight: 600;
    color: var(--text-primary);
    margin-bottom: var(--space-1);
}

.product-category {
    font-size: 0.875rem;
    color: var(--text-muted);
}

.product-stats {
    text-align: right;
}

.product-sold {
    font-weight: 600;
    color: var(--text-secondary);
    margin-bottom: var(--space-1);
}

.product-revenue {
    font-weight: 700;
    color: var(--brand-primary);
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

/* SLP Member Loyalty Styling */
.loyalty-card {
    overflow: hidden;
}

.conversion-badge {
    display: flex;
    align-items: center;
    gap: 6px;
    background: var(--bg-subtle, var(--gray-100));
    border: 1px solid var(--gray-200);
    padding: 4px 10px;
    border-radius: var(--radius-full, 9999px);
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--text-muted);
}

.loyalty-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: var(--space-4);
    padding: var(--space-5);
    background: var(--bg-surface);
}

.loyalty-stat-card {
    display: flex;
    align-items: center;
    gap: var(--space-4);
    padding: var(--space-4);
    border-radius: var(--radius-lg);
    border: 1px solid var(--gray-200);
    background: var(--bg-subtle, var(--gray-50));
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.loyalty-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-sm);
}

.stat-icon-wrapper {
    width: 44px;
    height: 44px;
    border-radius: var(--radius-md);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.loyalty-stat-card.earned .stat-icon-wrapper {
    background: #e6f4ea;
    color: #137333;
}

.loyalty-stat-card.redeemed .stat-icon-wrapper {
    background: #e8f0fe;
    color: #1a73e8;
}

.loyalty-stat-card.credit .stat-icon-wrapper {
    background: #fef7e0;
    color: #b06000;
}

.stat-content {
    display: flex;
    flex-direction: column;
}

.loyalty-value {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--gray-900);
    line-height: 1.2;
}

.loyalty-label {
    font-size: 0.8125rem;
    color: var(--text-muted);
    font-weight: 500;
    margin-top: 2px;
}

.top-members-section {
    padding: 0 var(--space-5) var(--space-5);
}

.section-sub-header {
    padding: var(--space-3) 0;
    border-top: 1px solid var(--gray-200);
    margin-bottom: var(--space-2);
}

.top-members-title {
    font-size: 0.9375rem;
    font-weight: 600;
    color: var(--gray-800);
    display: flex;
    align-items: center;
    gap: 6px;
    margin: 0;
}

.slp-id-pill {
    display: inline-block;
    padding: 2px 8px;
    background: var(--gray-100);
    border: 1px solid var(--gray-200);
    border-radius: var(--radius-sm);
    font-family: monospace;
    font-size: 0.75rem;
    color: var(--gray-700);
}

.points-badge {
    background: #e8f0fe;
    color: #1a73e8;
    padding: 3px 8px;
    border-radius: var(--radius-sm);
    font-weight: 600;
    font-size: 0.8125rem;
}

.text-success {
    color: #137333 !important;
}

/* Combined Sales History + Per-Cashier Audit */
.custom-range {
    display: flex;
    gap: var(--space-4);
    align-items: end;
    padding: var(--space-4) var(--space-5);
    margin-bottom: var(--space-5);
}

.custom-range label {
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: 0.8125rem;
    font-weight: 500;
    color: var(--text-muted);
}

.sales-filters {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-3);
    padding: var(--space-4) var(--space-5);
    border-bottom: 1px solid var(--border-light);
}

.sales-filters .form-input {
    min-width: 150px;
}

.sales-filters input.form-input {
    flex: 1;
    min-width: 220px;
}

.btn-filter,
.btn-print {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: var(--brand-primary);
    color: #fff;
    border: none;
    padding: 9px 16px;
    border-radius: var(--radius-md, 8px);
    font-size: 0.875rem;
    font-weight: 600;
    cursor: pointer;
}

.btn-reset {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: var(--bg-subtle, var(--gray-100));
    color: var(--text-secondary);
    border: 1px solid var(--border-light);
    padding: 9px 16px;
    border-radius: var(--radius-md, 8px);
    font-size: 0.875rem;
    font-weight: 500;
    cursor: pointer;
}

.btn-action {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: none;
    border: 1px solid var(--border-light);
    padding: 5px 10px;
    border-radius: var(--radius-sm);
    font-size: 0.8125rem;
    cursor: pointer;
    color: var(--brand-primary);
    font-weight: 500;
}

.status-badge {
    padding: 3px 8px;
    border-radius: var(--radius-sm);
    font-weight: 600;
    font-size: 0.8125rem;
    text-transform: capitalize;
}

.badge-success {
    background: #e6f4ea;
    color: #137333;
}

.badge-danger {
    background: #fce8e6;
    color: #a50e0e;
}

.row-voided {
    opacity: 0.65;
}

.row-selected {
    background: var(--bg-subtle);
}

.text-muted {
    color: var(--text-muted);
}

.pagination-nav {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    padding: var(--space-4) var(--space-5) 0;
}

.pagination-item {
    padding: 6px 11px;
    border: 1px solid var(--border-light);
    border-radius: var(--radius-sm);
    font-size: 0.8125rem;
    color: var(--text-secondary);
    text-decoration: none;
}

.pagination-active {
    background: var(--brand-primary);
    color: #fff;
    font-weight: 600;
}

.pagination-disabled {
    opacity: 0.5;
}

.footer-info {
    padding: var(--space-3) var(--space-5) var(--space-4);
    font-size: 0.8125rem;
    color: var(--text-muted);
}

.activity-section {
    padding: var(--space-4) var(--space-5) var(--space-5);
    border-top: 1px solid var(--gray-200);
}

.activity-list {
    list-style: none;
    margin: var(--space-3) 0 0;
    padding: 0;
}

.activity-list li {
    display: flex;
    justify-content: space-between;
    gap: var(--space-4);
    padding: 8px 0;
    border-bottom: 1px solid var(--border-light);
    font-size: 0.875rem;
}

.activity-meta {
    color: var(--text-muted);
    font-size: 0.8125rem;
    white-space: nowrap;
}

.modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: flex-start;
    justify-content: center;
    overflow-y: auto;
    padding: var(--space-6) var(--space-4);
    z-index: 1000;
}

.receipt-card {
    background: #fff;
    color: #111;
    width: 100%;
    max-width: 420px;
    border-radius: var(--radius-lg);
    padding: var(--space-5);
    font-size: 0.875rem;
}

.receipt-header h3 {
    text-align: center;
    margin: 0 0 var(--space-3);
}

.receipt-divider {
    border-top: 1px dashed #999;
    margin: var(--space-3) 0;
}

.receipt-item-row,
.receipt-totals > div {
    display: flex;
    justify-content: space-between;
    gap: var(--space-3);
    padding: 3px 0;
}

.receipt-footer {
    display: flex;
    gap: var(--space-3);
    justify-content: center;
    margin-top: var(--space-4);
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        gap: var(--space-3);
        align-items: flex-start;
    }
    
    .dashboard-grid {
        grid-template-columns: 1fr;
        gap: var(--space-4);
    }
    
    .revenue-amount {
        font-size: 2rem;
    }

    .loyalty-grid {
        grid-template-columns: 1fr;
    }
}
</style>
