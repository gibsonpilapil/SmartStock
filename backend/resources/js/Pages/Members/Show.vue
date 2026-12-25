<template>
    <AppLayout>
        <Head title="Member Details" />
        <div class="page-header">
            <div class="header-titles">
                <h1>{{ member.name }}</h1>
                <p class="header-sub">SLP ID: {{ member.slp_id || 'N/A' }} • {{ member.contact_number || 'No contact' }}</p>
            </div>
            <div class="header-actions">
                <Link :href="`/members/${member.id}/edit`" class="btn-submit">
                    <Icon name="pencil" :size="16" /> Edit
                </Link>
            </div>
        </div>

        <div v-if="$page.props.flash?.success" class="alert alert-success">{{ $page.props.flash?.success }}</div>

        <div class="cards-row">
            <div class="card stat-card">
                <div class="stat-label">Points Balance</div>
                <div class="stat-value">{{ member.points_balance }}</div>
                <div class="stat-sub">1 point = ₱{{ rates.earn_per_peso }} spent</div>
            </div>
            <div class="card stat-card">
                <div class="stat-label">Store Credit</div>
                <div class="stat-value">₱{{ formatNumber(member.credit_balance) }}</div>
                <div class="stat-sub">Auto-applied at next purchase</div>
            </div>
            <div class="card stat-card">
                <div class="stat-label">Total Earned</div>
                <div class="stat-value">{{ member.total_points_earned }}</div>
                <div class="stat-sub">All-time points</div>
            </div>
        </div>

        <div class="card redeem-card">
            <div class="card-header">
                <h3 class="card-title"><Icon name="gift" /> Redeem Points</h3>
            </div>
            <form @submit.prevent="redeem" class="redeem-form">
                <p class="text-muted">Rate: {{ rates.redeem_points }} points = ₱{{ rates.redeem_peso }} credit.</p>
                <div class="form-group">
                    <label class="form-label">Points to redeem (max {{ member.points_balance }})</label>
                    <input v-model.number="redeemPoints" type="number" min="1" :max="member.points_balance" class="form-input" />
                </div>
                <p class="text-muted" v-if="redeemPoints > 0">
                    → ₱{{ formatNumber(previewCredit) }} store credit
                </p>
                <button type="submit" class="btn-submit" :disabled="redeemPoints < 1 || redeemPoints > member.points_balance || redeeming">
                    <span v-if="!redeeming">Redeem to Store Credit</span>
                    <span v-else>
                        <div class="spinner"></div>
                        Redeeming...
                    </span>
                </button>
            </form>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><Icon name="history" /> Point History</h3>
            </div>
            <div class="table-responsive">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Points</th>
                            <th>Value (₱)</th>
                            <th>Reference</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="t in member.point_transactions" :key="t.id">
                            <td class="text-xs text-muted">{{ formatDate(t.created_at) }}</td>
                            <td>
                                <span class="status-badge" :class="t.type === 'earn' ? 'badge-success' : 'badge-warning'">
                                    {{ t.type }}
                                </span>
                            </td>
                            <td>{{ t.points }}</td>
                            <td>₱{{ formatNumber(t.value) }}</td>
                            <td>{{ t.reference || '—' }}</td>
                            <td>{{ t.notes || '—' }}</td>
                        </tr>
                        <tr v-if="member.point_transactions.length === 0">
                            <td colspan="6" class="text-center text-muted">No point activity yet.</td>
                        </tr>
                    </tbody>
                </table>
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
    props: { member: Object, rates: Object },
    data() {
        return { redeemPoints: 0, redeeming: false };
    },
    computed: {
        previewCredit() {
            const per = this.rates.redeem_points || 100;
            const peso = this.rates.redeem_peso || 5;
            return ((this.redeemPoints || 0) / per) * peso;
        },
    },
    methods: {
        formatNumber(v) {
            return Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },
        formatDate(v) {
            return new Date(v).toLocaleString('en-PH');
        },
        redeem() {
            this.redeeming = true;
            this.$inertia.post(`/members/${this.member.id}/redeem`, { points: this.redeemPoints }, {
                onFinish: () => (this.redeeming = false),
            });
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
}

.cards-row {
    display: flex;
    gap: var(--space-5);
    flex-wrap: wrap;
    margin-bottom: var(--space-6);
}

.stat-card {
    flex: 1;
    min-width: 180px;
    padding: var(--space-5) var(--space-6);
    background: var(--bg-surface);
    border-radius: var(--radius-lg);
    border: 1px solid var(--border-color);
    box-shadow: var(--shadow-sm);
}

.stat-label {
    color: var(--text-muted);
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.stat-value {
    font-size: 1.75rem;
    font-weight: 700;
    color: var(--brand-primary);
    margin: var(--space-1) 0;
}

.stat-sub {
    color: var(--text-muted);
    font-size: 0.75rem;
}

.redeem-card {
    max-width: 520px;
    margin-bottom: var(--space-6);
}

.redeem-form {
    padding: var(--space-5) var(--space-6);
}

.form-group {
    display: flex;
    flex-direction: column;
    margin-bottom: var(--space-4);
}

.form-label {
    display: block;
    margin-bottom: var(--space-2);
    font-weight: 600;
    color: var(--gray-700);
    font-size: 0.875rem;
}

.form-input {
    width: 100%;
    padding: var(--space-3);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    font-size: 0.875rem;
    background: var(--bg-surface);
    color: var(--text-primary);
    transition: var(--transition-normal);
    box-sizing: border-box;
}

.form-input:focus {
    outline: none;
    border-color: var(--brand-primary);
    box-shadow: 0 0 0 3px var(--focus-ring);
}

.text-muted {
    font-size: 0.875rem;
    color: var(--text-muted);
}

.badge-success {
    background: var(--badge-high-bg);
    color: var(--badge-high-fg);
}

.badge-warning {
    background: var(--badge-medium-bg);
    color: var(--badge-medium-fg);
}

.spinner {
    display: inline-block;
    width: 16px;
    height: 16px;
    border: 2px solid transparent;
    border-top: 2px solid white;
    border-radius: var(--radius-full);
    animation: spin 1s linear infinite;
    margin-right: var(--space-2);
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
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

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        gap: var(--space-3);
        align-items: flex-start;
    }

    .cards-row {
        gap: var(--space-4);
    }
}
</style>
