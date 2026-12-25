<template>
    <AppLayout>
        <Head title="Dashboard" />

        <div class="dashboard-wrapper">
            <!-- Role-Specific Welcome & Action Bar -->
            <div v-if="$page.props.auth.role === 'Cashier'" class="role-banner cashier-banner">
                <div class="banner-content">
                    <div class="banner-text">
                        <span class="role-tag">🛒 Cashier Active Shift</span>
                        <h2>Welcome back, {{ $page.props.auth.user }}</h2>
                        <p>You have logged <strong>{{ myTodayTransactionsCount }}</strong> transactions ({{ myTodayItemsTransacted }} items) today.</p>
                    </div>
                    <div class="banner-actions">
                        <Link href="/pos" class="btn-banner-action" style="background: #10b981;">
                            <Icon name="credit-card" :size="18" />
                            <span>⚡ Open POS Register</span>
                        </Link>
                        <Link href="/transactions/create" class="btn-banner-action btn-secondary-banner">
                            <Icon name="plus" :size="18" />
                            <span>Stock Move</span>
                        </Link>
                    </div>
                </div>
            </div>

            <div v-else-if="$page.props.auth.role === 'Admin'" class="role-banner admin-banner">
                <div class="banner-content">
                    <div class="banner-text">
                        <span class="role-tag admin-tag">👑 Administrator Hub</span>
                        <h2>Executive Store Overview</h2>
                        <p>System operating normally across all registers and mobile devices.</p>
                    </div>
                    <div class="banner-actions">
                        <Link href="/users" class="btn-banner-action btn-secondary-banner">
                            <Icon name="users" :size="16" />
                            <span>Audit Trail</span>
                        </Link>
                        <a href="/products/restock-export" class="btn-banner-action">
                            <Icon name="download" :size="16" />
                            <span>Restock Order CSV</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- 4 Compact Stat Cards -->
            <div class="stats-row">
                <div class="stat-card" :class="{ 'stat-highlight': totalItems > 0 }">
                    <div class="stat-icon-wrapper stat-icon-primary">
                        <Icon name="package" :size="20" />
                    </div>
                    <div class="stat-info">
                        <div class="stat-label">Total Products</div>
                        <div class="stat-value">{{ formatNumber(totalItems) }}</div>
                        <div class="stat-sub">Tracked in inventory</div>
                    </div>
                </div>

                <div class="stat-card" :class="{ 'stat-highlight': totalValue > 0 }" v-if="$page.props.auth.role !== 'Cashier'">
                    <div class="stat-icon-wrapper stat-icon-success">
                        <Icon name="wallet" :size="20" />
                    </div>
                    <div class="stat-info">
                        <div class="stat-label">Total Value</div>
                        <div class="stat-value text-success">₱{{ formatNumber(totalValue) }}</div>
                        <div class="stat-sub">Inventory valuation</div>
                    </div>
                </div>

                <div class="stat-card" :class="{ 'stat-highlight': myTodayTransactionsCount > 0 }" v-else>
                    <div class="stat-icon-wrapper stat-icon-success">
                        <Icon name="check-circle" :size="20" />
                    </div>
                    <div class="stat-info">
                        <div class="stat-label">My Shift Output</div>
                        <div class="stat-value text-success">{{ myTodayTransactionsCount }}</div>
                        <div class="stat-sub">{{ myTodayItemsTransacted }} items transacted</div>
                    </div>
                </div>

                <div class="stat-card" :class="{ 'stat-warning': lowStockItems > 0 }">
                    <div class="stat-icon-wrapper stat-icon-warning">
                        <Icon name="alert-triangle" :size="20" />
                    </div>
                    <div class="stat-info">
                        <div class="stat-label">Low Stock Items</div>
                        <div class="stat-value text-warning">{{ lowStockItems }}</div>
                        <div class="stat-sub">{{ lowStockItems > 0 ? 'Requires attention' : 'All stocks healthy' }}</div>
                    </div>
                </div>

                <div class="stat-card" :class="{ 'stat-danger': expiringSoonCount > 0 }">
                    <div class="stat-icon-wrapper stat-icon-info">
                        <Icon name="clock" :size="20" />
                    </div>
                    <div class="stat-info">
                        <div class="stat-label">Expiring Soon</div>
                        <div class="stat-value text-info">{{ expiringSoonCount }}</div>
                        <div class="stat-sub">Within 7 days</div>
                    </div>
                </div>
            </div>

            <!-- Admin Insights: Staff Throughput & Top Moving Items -->
            <div v-if="$page.props.auth.role === 'Admin' && ((staffActivity && staffActivity.length > 0) || (topProducts && topProducts.length > 0))" class="dashboard-row admin-insights-row">
                <div class="card insights-card" v-if="staffActivity && staffActivity.length > 0">
                    <div class="card-header">
                        <h3 class="card-title">
                            <Icon name="users" :size="16" />
                            <span>Staff Transaction Leaderboard (7 Days)</span>
                        </h3>
                    </div>
                    <div class="leaderboard-list">
                        <div v-for="(staff, idx) in staffActivity" :key="staff.user_id" class="leaderboard-item">
                            <div class="leader-rank">#{{ idx + 1 }}</div>
                            <div class="leader-info">
                                <div class="leader-name">{{ staff.user?.name || 'Staff' }}</div>
                                <div class="leader-sub">{{ staff.user?.role || 'Cashier' }}</div>
                            </div>
                            <div class="leader-stats">
                                <span class="leader-txns">{{ staff.txn_count }} txns</span>
                                <span class="leader-items">({{ staff.items_moved }} items)</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card insights-card" v-if="topProducts && topProducts.length > 0">
                    <div class="card-header">
                        <h3 class="card-title">
                            <Icon name="trending-up" :size="16" />
                            <span>Top Moving Products (30 Days)</span>
                        </h3>
                    </div>
                    <div class="leaderboard-list">
                        <div v-for="(prod, idx) in topProducts" :key="prod.product_id" class="leaderboard-item">
                            <div class="leader-rank">#{{ idx + 1 }}</div>
                            <div class="leader-info">
                                <div class="leader-name">{{ prod.product?.name || 'Product' }}</div>
                                <div class="leader-sub">₱{{ formatNumber(prod.product?.unit_price || 0) }} / {{ prod.product?.unit || 'pcs' }}</div>
                            </div>
                            <div class="leader-stats">
                                <span class="badge-volume">{{ prod.total_qty }} sold</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Charts Row (2 Columns) -->
            <div class="dashboard-row charts-row">
                <div class="card chart-card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <Icon name="pie-chart" :size="16" />
                            <span>Stock Status Distribution</span>
                        </h3>
                        <span class="live-pill">Live</span>
                    </div>
                    <div class="chart-container">
                        <div class="chart-wrapper">
                            <canvas ref="stockChart"></canvas>
                            <div class="chart-overlay" v-if="!stockDataLoaded">
                                <div class="loading-spinner"></div>
                                <span>Loading chart data...</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card chart-card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <Icon name="bar-chart-3" :size="16" />
                            <span>Category Distribution</span>
                        </h3>
                        <span class="live-pill">Analytics</span>
                    </div>
                    <div class="chart-container">
                        <div class="chart-wrapper">
                            <canvas ref="categoryChart"></canvas>
                            <div class="chart-overlay" v-if="!categoryDataLoaded">
                                <div class="loading-spinner"></div>
                                <span>Loading chart data...</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bottom Row: Recent Activity & Quick Actions -->
            <div class="dashboard-row bottom-row">
                <!-- Recent Transactions -->
                <div class="card transactions-card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <Icon name="refresh-cw" :size="16" />
                            <span>Recent Transactions</span>
                        </h3>
                        <Link href="/transactions" class="btn-view-all">
                            <span>View All</span>
                            <Icon name="chevron-right" :size="14" />
                        </Link>
                    </div>
                    <div class="transactions-list">
                        <div v-if="recentTransactions.length === 0" class="empty-state-compact">
                            <Icon name="inbox" :size="32" />
                            <h4>No recent transactions</h4>
                            <p>Activity will appear here once products are stocked in or sold.</p>
                        </div>
                        <div v-for="transaction in recentTransactions" :key="transaction.id" class="transaction-item" :class="getTransactionClass(transaction.type)">
                            <div class="transaction-icon">
                                <Icon :name="getTransactionIcon(transaction.type)" :size="14" />
                            </div>
                            <div class="transaction-details">
                                <div class="transaction-header">
                                    <span class="transaction-product">{{ transaction.product?.name || 'Unknown Product' }}</span>
                                    <span class="transaction-quantity" :class="transaction.type">
                                        {{ transaction.type === 'stock_in' ? '+' : '-' }}{{ Math.abs(transaction.quantity) }} {{ transaction.product?.unit || 'pcs' }}
                                    </span>
                                </div>
                                <div class="transaction-meta">
                                    <span class="transaction-type-label">{{ getTransactionTypeText(transaction.type) }}</span>
                                    <span class="transaction-time">{{ formatTime(transaction.created_at) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="card quick-actions-card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <Icon name="zap" :size="16" />
                            <span>Quick Actions</span>
                        </h3>
                    </div>
                    <div class="quick-actions-grid">
                        <Link v-if="$page.props.auth.role === 'Manager'" href="/products/create" class="action-card">
                            <div class="action-icon action-icon-primary"><Icon name="plus" :size="18" /></div>
                            <div class="action-info">
                                <div class="action-title">Add Product</div>
                                <div class="action-desc">New inventory item</div>
                            </div>
                        </Link>
                        <a v-if="$page.props.auth.role === 'Manager'" href="/products/restock-export" class="action-card">
                            <div class="action-icon action-icon-warning"><Icon name="download" :size="18" /></div>
                            <div class="action-info">
                                <div class="action-title">Restock List</div>
                                <div class="action-desc">Download purchase CSV</div>
                            </div>
                        </a>
                        <Link href="/products" class="action-card">
                            <div class="action-icon action-icon-success"><Icon name="package" :size="18" /></div>
                            <div class="action-info">
                                <div class="action-title">Inventory</div>
                                <div class="action-desc">Browse all products</div>
                            </div>
                        </Link>
                        <Link href="/transactions/create" class="action-card">
                            <div class="action-icon action-icon-info"><Icon name="arrow-down-to-line" :size="18" /></div>
                            <div class="action-info">
                                <div class="action-title">Transaction</div>
                                <div class="action-desc">Stock In / Out</div>
                            </div>
                        </Link>
                        <Link v-if="['Admin', 'Manager'].includes($page.props.auth?.role)" href="/users" class="action-card">
                            <div class="action-icon action-icon-primary"><Icon name="users" :size="18" /></div>
                            <div class="action-info">
                                <div class="action-title">Users & Audit</div>
                                <div class="action-desc">Activity logs</div>
                            </div>
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script>
import { Link } from '@inertiajs/vue3';
import { Head } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref } from 'vue';
import Chart from 'chart.js/auto';
import AppLayout from '@Layouts/AppLayout.vue';
import Icon from '@Components/UI/Icon.vue';

export default {
    components: {
        Link,
        AppLayout,
        Icon,
    },
    props: {
        totalItems: Number,
        totalValue: Number,
        lowStockItems: Number,
        stockStatus: Object,
        categories: Array,
        recentTransactions: Array,
        expiringSoonCount: Number,
        myTodayTransactionsCount: Number,
        myTodayItemsTransacted: Number,
        topProducts: Array,
        staffActivity: Array,
    },
    setup(props) {
        const stockChart = ref(null);
        const categoryChart = ref(null);
        const stockDataLoaded = ref(true);
        const categoryDataLoaded = ref(true);
        let stockChartInstance = null;
        let categoryChartInstance = null;

        onMounted(() => {
            if (stockChartInstance) {
                stockChartInstance.destroy();
                stockChartInstance = null;
            }
            if (categoryChartInstance) {
                categoryChartInstance.destroy();
                categoryChartInstance = null;
            }

            const isDark = typeof document !== 'undefined' && document.documentElement.getAttribute('data-theme') === 'dark';
            const chartBorderColor = isDark ? '#18211c' : '#ffffff';
            const chartTextColor = isDark ? '#c4d2ca' : '#374151';
            const chartGridColor = isDark ? 'rgba(255, 255, 255, 0.08)' : 'rgba(0, 0, 0, 0.05)';

            // Stock Status Chart
            if (stockChart.value) {
                stockChartInstance = new Chart(stockChart.value, {
                    type: 'doughnut',
                    data: {
                        labels: ['In Stock', 'Low Stock', 'Out of Stock'],
                        datasets: [{
                            data: [
                                props.stockStatus?.in_stock || 0,
                                props.stockStatus?.low_stock || 0,
                                props.stockStatus?.out_of_stock || 0
                            ],
                            backgroundColor: [
                                '#10b981',
                                '#f59e0b',
                                '#ef4444'
                            ],
                            borderWidth: 2,
                            borderColor: chartBorderColor,
                            hoverOffset: 8
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: {
                                    font: {
                                        size: 12,
                                        weight: '600'
                                    },
                                    color: chartTextColor,
                                    padding: 20,
                                    usePointStyle: true,
                                    pointStyle: 'circle'
                                }
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                        const percentage = total > 0 ? ((context.parsed / total) * 100).toFixed(1) : 0;
                                        return `${context.label}: ${context.parsed} (${percentage}%)`;
                                    }
                                }
                            }
                        },
                        animation: {
                            animateRotate: true,
                            animateScale: true,
                            duration: 1000
                        }
                    }
                });
            }

            // Category Distribution Chart
            if (categoryChart.value) {
                categoryChartInstance = new Chart(categoryChart.value, {
                    type: 'bar',
                    data: {
                        labels: props.categories?.map(c => c.name) || [],
                        datasets: [{
                            label: 'Products by Category',
                            data: props.categories?.map(c => c.count) || [],
                            backgroundColor: [
                                '#2d5f3f',
                                '#3b82f6',
                                '#8b5cf6',
                                '#ec4899',
                                '#f59e0b',
                                '#10b981',
                                '#06b6d4',
                                '#f43f5e'
                            ],
                            borderColor: isDark ? '#3a7554' : '#1e40af',
                            borderWidth: 2,
                            borderRadius: 8,
                            hoverBackgroundColor: isDark ? '#4a9169' : '#1e40af'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return `${context.dataset.label}: ${context.parsed.y} products`;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    stepSize: 1,
                                    color: chartTextColor,
                                    font: {
                                        size: 11
                                    }
                                },
                                grid: {
                                    display: true,
                                    drawBorder: false,
                                    color: chartGridColor
                                }
                            },
                            x: {
                                ticks: {
                                    color: chartTextColor,
                                    font: {
                                        size: 11
                                    }
                                },
                                grid: {
                                    display: false
                                }
                            }
                        },
                        animation: {
                            duration: 1500,
                            easing: 'easeInOutQuart'
                        }
                    }
                });
            }
        });

        onUnmounted(() => {
            if (stockChartInstance) {
                stockChartInstance.destroy();
                stockChartInstance = null;
            }
            if (categoryChartInstance) {
                categoryChartInstance.destroy();
                categoryChartInstance = null;
            }
        });

        function formatNumber(num) {
            return parseFloat(num).toFixed(2);
        }

        function formatTime(dateString) {
            const date = new Date(dateString);
            return date.toLocaleTimeString('en-US', {
                hour: '2-digit',
                minute: '2-digit'
            });
        }

        function getTransactionIcon(type) {
            switch (type) {
                case 'stock_in':
                    return 'arrow-down-to-line';
                case 'stock_out':
                    return 'arrow-up-from-line';
                default:
                    return 'clipboard-list';
            }
        }

        function getTransactionTypeText(type) {
            switch (type) {
                case 'stock_in':
                    return 'Stock In';
                case 'stock_out':
                    return 'Stock Out';
                default:
                    return 'Unknown';
            }
        }

        function getTransactionClass(type) {
            return `transaction-${type}`;
        }

        function refreshCharts() {
            stockDataLoaded.value = false;
            categoryDataLoaded.value = false;
            
            setTimeout(() => {
                stockDataLoaded.value = true;
                categoryDataLoaded.value = true;
            }, 1000);
        }

        return {
            stockChart,
            categoryChart,
            stockDataLoaded,
            categoryDataLoaded,
            formatNumber,
            formatTime,
            getTransactionIcon,
            getTransactionTypeText,
            getTransactionClass,
            refreshCharts,
            ...props,
        };
    },
};
</script>

<style scoped>
.dashboard-wrapper {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
}

/* Role Banners */
.role-banner {
    border-radius: var(--radius-lg);
    padding: var(--space-4) var(--space-5);
    border: 1px solid var(--border-color);
    box-shadow: var(--shadow-sm);
}

.cashier-banner {
    background: linear-gradient(135deg, rgba(16, 185, 129, 0.08) 0%, rgba(59, 130, 246, 0.05) 100%);
    border-left: 4px solid #10b981;
}

.admin-banner {
    background: linear-gradient(135deg, rgba(99, 102, 241, 0.08) 0%, rgba(168, 85, 247, 0.05) 100%);
    border-left: 4px solid #6366f1;
}

.banner-content {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}

.role-tag {
    display: inline-block;
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #10b981;
    margin-bottom: 4px;
}

.admin-tag {
    color: #6366f1;
}

.banner-text h2 {
    font-size: 1.25rem;
    font-weight: 700;
    color: var(--text-primary);
    margin: 0 0 4px 0;
}

.banner-text p {
    margin: 0;
    font-size: 0.875rem;
    color: var(--text-muted);
}

.banner-actions {
    display: flex;
    gap: 10px;
}

.btn-banner-action {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: var(--brand-primary);
    color: #ffffff;
    padding: 8px 16px;
    border-radius: var(--radius-md);
    font-size: 0.875rem;
    font-weight: 600;
    text-decoration: none;
    transition: transform 0.15s ease, opacity 0.15s ease;
}

.btn-banner-action:hover {
    transform: translateY(-1px);
    opacity: 0.95;
}

.btn-secondary-banner {
    background: var(--bg-surface);
    color: var(--text-primary);
    border: 1px solid var(--border-color);
}

/* Admin Insights */
.admin-insights-row {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: var(--space-4);
}

.insights-card {
    background: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    overflow: hidden;
}

.leaderboard-list {
    display: flex;
    flex-direction: column;
}

.leaderboard-item {
    display: flex;
    align-items: center;
    padding: 10px 16px;
    border-bottom: 1px solid var(--border-color);
    gap: 12px;
}

.leaderboard-item:last-child {
    border-bottom: none;
}

.leader-rank {
    font-size: 0.813rem;
    font-weight: 700;
    color: var(--text-muted);
    width: 24px;
}

.leader-info {
    flex: 1;
}

.leader-name {
    font-size: 0.875rem;
    font-weight: 600;
    color: var(--text-primary);
}

.leader-sub {
    font-size: 0.75rem;
    color: var(--text-muted);
}

.leader-stats {
    text-align: right;
    font-size: 0.813rem;
}

.leader-txns {
    font-weight: 700;
    color: var(--brand-primary);
    margin-right: 4px;
}

.leader-items {
    color: var(--text-muted);
    font-size: 0.75rem;
}

.badge-volume {
    background: rgba(59, 130, 246, 0.1);
    color: #3b82f6;
    padding: 4px 8px;
    border-radius: 4px;
    font-weight: 600;
    font-size: 0.75rem;
}

.stat-danger {
    border-color: rgba(239, 68, 68, 0.3);
}

.stat-danger .stat-icon-wrapper {
    background: rgba(239, 68, 68, 0.1);
    color: #ef4444;
}

/* 4-column Stat KPI row */
.stats-row {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: var(--space-3);
}

.stat-card {
    background: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    padding: var(--space-3) var(--space-4);
    display: flex;
    align-items: center;
    gap: var(--space-3);
    box-shadow: var(--shadow-sm);
    transition: all var(--transition-normal);
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-md);
    border-color: var(--brand-primary);
}

.stat-icon-wrapper {
    width: 42px;
    height: 42px;
    border-radius: var(--radius-md);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.stat-icon-primary {
    background: rgba(45, 95, 63, 0.1);
    color: var(--brand-primary);
}

[data-theme="dark"] .stat-icon-primary {
    background: rgba(127, 184, 154, 0.15);
    color: #7fb89a;
}

.stat-icon-success {
    background: rgba(16, 185, 129, 0.1);
    color: #10b981;
}

.stat-icon-warning {
    background: rgba(245, 158, 11, 0.1);
    color: #f59e0b;
}

.stat-icon-info {
    background: rgba(59, 130, 246, 0.1);
    color: #3b82f6;
}

.stat-info {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.stat-label {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--text-muted);
    text-transform: uppercase;
    letter-spacing: 0.05em;
    margin-bottom: 2px;
}

.stat-value {
    font-size: 1.3rem;
    font-weight: 700;
    color: var(--text-primary);
    line-height: 1.2;
}

.stat-sub {
    font-size: 0.719rem;
    color: var(--text-muted);
    margin-top: 2px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* 2-column Dashboard Rows */
.dashboard-row {
    display: grid;
    gap: var(--space-4);
}

.charts-row {
    grid-template-columns: repeat(2, 1fr);
}

.bottom-row {
    grid-template-columns: 1.3fr 1fr;
}

.chart-card {
    display: flex;
    flex-direction: column;
}

.card-header {
    padding: var(--space-3) var(--space-4);
    border-bottom: 1px solid var(--border-color);
    background: var(--bg-subtle);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.card-title {
    font-size: 0.938rem;
    font-weight: 600;
    color: var(--text-primary);
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
}

.live-pill {
    font-size: 0.688rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    padding: 2px 8px;
    border-radius: var(--radius-full);
    background: rgba(45, 95, 63, 0.1);
    color: var(--brand-primary);
}

.chart-container {
    height: 220px;
    padding: var(--space-3) var(--space-4);
    position: relative;
    background: var(--bg-surface);
}

.chart-wrapper {
    position: relative;
    height: 100%;
}

.chart-overlay {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    background: rgba(255, 255, 255, 0.8);
    gap: 8px;
    font-size: 0.813rem;
    color: var(--text-muted);
}

/* Transactions list */
.transactions-card {
    display: flex;
    flex-direction: column;
}

.btn-view-all {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 0.813rem;
    font-weight: 500;
    color: var(--brand-primary);
    text-decoration: none;
    transition: opacity var(--transition-fast);
}

.btn-view-all:hover {
    opacity: 0.8;
}

.transactions-list {
    max-height: 220px;
    overflow-y: auto;
    padding: var(--space-3);
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.transaction-item {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    padding: 8px 12px;
    border-radius: var(--radius-md);
    background: var(--bg-subtle);
    border: 1px solid var(--border-light);
    transition: all var(--transition-fast);
}

.transaction-item:hover {
    background: var(--border-light);
    transform: translateX(2px);
}

.transaction-icon {
    width: 32px;
    height: 32px;
    border-radius: var(--radius-md);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.transaction-stock_in .transaction-icon {
    background: rgba(16, 185, 129, 0.15);
    color: #10b981;
}

.transaction-stock_out .transaction-icon {
    background: rgba(239, 68, 68, 0.15);
    color: #ef4444;
}

.transaction-details {
    flex: 1;
    min-width: 0;
}

.transaction-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 2px;
}

.transaction-product {
    font-weight: 600;
    font-size: 0.844rem;
    color: var(--text-primary);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.transaction-quantity {
    font-weight: 600;
    font-size: 0.813rem;
}

.transaction-quantity.stock_in {
    color: #10b981;
}

.transaction-quantity.stock_out {
    color: #ef4444;
}

.transaction-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 0.75rem;
    color: var(--text-muted);
}

.empty-state-compact {
    text-align: center;
    padding: var(--space-6);
    color: var(--text-muted);
}

.empty-state-compact h4 {
    font-size: 0.875rem;
    margin: 8px 0 4px;
    color: var(--text-secondary);
}

.empty-state-compact p {
    font-size: 0.75rem;
    margin: 0;
}

/* Quick Actions 2x2 grid */
.quick-actions-card {
    display: flex;
    flex-direction: column;
}

.quick-actions-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: var(--space-3);
    padding: var(--space-3);
}

.action-card {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    padding: var(--space-3);
    background: var(--bg-subtle);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    text-decoration: none;
    transition: all var(--transition-fast);
}

.action-card:hover {
    background: var(--bg-surface);
    border-color: var(--brand-primary);
    transform: translateY(-2px);
    box-shadow: var(--shadow-sm);
}

.action-icon {
    width: 36px;
    height: 36px;
    border-radius: var(--radius-md);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.action-icon-primary {
    background: rgba(45, 95, 63, 0.1);
    color: var(--brand-primary);
}

.action-icon-success {
    background: rgba(16, 185, 129, 0.1);
    color: #10b981;
}

.action-icon-info {
    background: rgba(59, 130, 246, 0.1);
    color: #3b82f6;
}

.action-icon-muted {
    background: rgba(100, 116, 139, 0.1);
    color: #64748b;
}

.action-info {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.action-title {
    font-size: 0.844rem;
    font-weight: 600;
    color: var(--text-primary);
    line-height: 1.2;
}

.action-desc {
    font-size: 0.719rem;
    color: var(--text-muted);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Responsive */
@media (max-width: 1024px) {
    .stats-row {
        grid-template-columns: repeat(2, 1fr);
    }

    .charts-row,
    .bottom-row {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .admin-insights-row {
        grid-template-columns: 1fr;
        gap: var(--space-3);
    }

    .banner-content {
        flex-direction: column;
        align-items: flex-start;
        gap: var(--space-3);
    }

    .banner-actions {
        width: 100%;
        flex-direction: column;
        gap: var(--space-2);
    }

    .btn-banner-action {
        width: 100%;
        justify-content: center;
    }
}

@media (max-width: 600px) {
    .stats-row {
        grid-template-columns: 1fr;
    }

    .quick-actions-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 520px) {
    .stats-row {
        grid-template-columns: 1fr;
    }
}
</style>
