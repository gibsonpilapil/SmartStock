<template>
    <AppLayout>
        <Head title="Add SLP Member" />
        <div class="page-header">
            <div class="header-titles">
                <h1>Add SLP Member</h1>
                <p class="header-sub">Register a new Sustainable Livelihood Program member and create their mobile credentials</p>
            </div>
            <Link href="/members" class="btn-cancel">← Back to Members</Link>
        </div>

        <div class="card">
            <form @submit.prevent="submit" class="product-form">
                <h3 class="form-section-title"><Icon name="user" :size="18" /> Member Details</h3>
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Member Full Name *</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="user" :size="16" /></span>
                            <input
                                type="text"
                                v-model="form.name"
                                class="form-input"
                                placeholder="e.g. Maria Santos"
                                required
                            />
                        </div>
                        <div v-if="form.errors.name" class="error-message">{{ form.errors.name }}</div>
                    </div>

                    <div v-if="form.role === 'Member'" class="form-group">
                        <label class="form-label">SLP ID</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="id-card" :size="16" /></span>
                            <input
                                type="text"
                                v-model="form.slp_id"
                                class="form-input"
                                placeholder="e.g. SLP-001"
                            />
                        </div>
                        <div v-if="form.errors.slp_id" class="error-message">{{ form.errors.slp_id }}</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Contact Number</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="phone" :size="16" /></span>
                            <input
                                type="text"
                                v-model="form.contact_number"
                                class="form-input"
                                placeholder="09123456789"
                            />
                        </div>
                        <div v-if="form.errors.contact_number" class="error-message">{{ form.errors.contact_number }}</div>
                    </div>

                    <div v-if="form.role === 'Member'" class="form-group">
                        <label class="form-label">Member Barcode</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="scan" :size="16" /></span>
                            <input
                                type="text"
                                v-model="form.barcode"
                                class="form-input"
                                placeholder="Scannable at POS (optional)"
                            />
                        </div>
                        <small class="text-muted">Used to quickly scan and look up member at the point of sale.</small>
                        <div v-if="form.errors.barcode" class="error-message">{{ form.errors.barcode }}</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Role *</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="users" :size="16" /></span>
                            <select v-model="form.role" class="form-input" required>
                                <option value="Member">Member (SLP Customer / Loyalty)</option>
                                <option value="Cashier">Cashier (POS Register Mobile Access)</option>
                                <option value="Staff">Staff (Inventory & POS Mobile Access)</option>
                                <option v-if="$page.props.auth?.role === 'Admin'" value="Manager">Manager (Store Manager / Web Portal Access)</option>
                            </select>
                        </div>
                        <div v-if="form.errors.role" class="error-message">{{ form.errors.role }}</div>
                        <small v-if="form.role === 'Manager'" class="text-muted" style="display: block; margin-top: 4px;">
                            Store Managers have Web Portal access to manage their own store inventory, sales, cashiers, and staff.
                        </small>
                        <small v-else-if="form.role !== 'Member'" class="text-muted" style="display: block; margin-top: 4px;">
                            Staff accounts (Cashier/Staff) receive register access and do not earn customer loyalty points or hold store credit.
                        </small>
                    </div>

                    <div v-if="form.role === 'Manager'" class="form-group">
                        <label class="form-label">Store / Branch Name (Optional)</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="home" :size="16" /></span>
                            <input
                                type="text"
                                v-model="form.store_name"
                                class="form-input"
                                placeholder="e.g. Barangay Alpha SLP Store"
                            />
                        </div>
                        <small class="text-muted">The name of the store or branch this manager operates. Displayed on cashier registers and receipts.</small>
                        <div v-if="form.errors.store_name" class="error-message">{{ form.errors.store_name }}</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="activity" :size="16" /></span>
                            <select v-model="form.status" class="form-input">
                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>
                            </select>
                        </div>
                        <div v-if="form.errors.status" class="error-message">{{ form.errors.status }}</div>
                    </div>
                </div>

                <h3 class="form-section-title"><Icon name="smartphone" :size="18" /> Mobile App Login Credentials</h3>
                <p class="form-section-sub">Credentials for the member to log in to the SmartStock mobile app (My SLP).</p>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Login Email Address *</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="mail" :size="16" /></span>
                            <input
                                type="email"
                                v-model="form.email"
                                class="form-input"
                                placeholder="member@smart.stock"
                                required
                            />
                        </div>
                        <div v-if="form.errors.email" class="error-message">{{ form.errors.email }}</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Temporary Password *</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="lock" :size="16" /></span>
                            <input
                                type="password"
                                v-model="form.password"
                                class="form-input"
                                placeholder="Minimum 6 characters"
                                required
                            />
                        </div>
                        <small class="text-muted">Member can change this after first login on the mobile app.</small>
                        <div v-if="form.errors.password" class="error-message">{{ form.errors.password }}</div>
                    </div>
                </div>

                <div class="form-actions">
                    <Link href="/members" class="btn-cancel">Cancel</Link>
                    <button type="submit" class="btn-submit" :disabled="form.processing">
                        <span v-if="!form.processing"><Icon name="plus" :size="16" /> Save & Create Account</span>
                        <span v-else>
                            <div class="spinner"></div>
                            Saving...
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
    setup() {
        const form = useForm({
            name: '',
            slp_id: '',
            contact_number: '',
            barcode: '',
            role: 'Member',
            status: 'Active',
            email: '',
            password: '',
            store_name: '',
        });

        function submit() {
            form.post('/members');
        }

        return { form, submit };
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

.card {
    overflow: visible;
}

.product-form {
    padding: var(--space-6);
}

.form-section-title {
    font-size: 1rem;
    font-weight: 700;
    color: var(--gray-800);
    margin-bottom: var(--space-3);
    display: flex;
    align-items: center;
    gap: var(--space-2);
}

.form-section-sub {
    color: var(--text-muted);
    font-size: 0.875rem;
    margin-bottom: var(--space-5);
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: var(--space-5);
    margin-bottom: var(--space-6);
}

.form-group {
    display: flex;
    flex-direction: column;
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
    background: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    transition: var(--transition-normal);
    overflow: hidden;
    width: 100%;
}

.input-wrapper:focus-within {
    border-color: var(--brand-primary);
    box-shadow: 0 0 0 3px var(--focus-ring);
}

.input-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding-left: var(--space-3);
    padding-right: var(--space-1);
    color: var(--text-muted);
    flex-shrink: 0;
    pointer-events: none;
}

.form-input {
    flex: 1;
    border: none;
    background: transparent;
    outline: none;
    font-size: 0.875rem;
    color: var(--text-primary);
    padding: var(--space-3);
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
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

.text-muted {
    font-size: 0.813rem;
    color: var(--text-muted);
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: var(--space-4);
    padding-top: var(--space-5);
    border-top: 1px solid var(--border-color);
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

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        gap: var(--space-3);
        align-items: flex-start;
    }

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
