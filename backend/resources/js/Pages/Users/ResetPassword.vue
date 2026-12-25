<template>
    <AppLayout>
        <Head :title="`Reset Password — ${targetUser.name}`" />

        <div class="page-header">
            <div>
                <h1>Reset User Password</h1>
                <p class="header-sub">Admin-assisted credential recovery and security reset</p>
            </div>
            <div class="header-actions">
                <Link href="/users" class="btn-secondary">
                    <Icon name="arrow-left" :size="16" /> Back to Users
                </Link>
            </div>
        </div>

        <div class="reset-card-container">
            <div class="card reset-card">
                <div class="card-header border-b">
                    <div class="flex items-center gap-3">
                        <div class="icon-wrap warning">
                            <Icon name="shield-alert" :size="24" />
                        </div>
                        <div>
                            <h3 class="card-title text-base">Authorized Recovery Action</h3>
                            <p class="text-xs text-muted">Strict verification required before password replacement</p>
                        </div>
                    </div>
                </div>

                <div class="card-body">
                    <!-- Target Account Summary -->
                    <div class="target-summary">
                        <h4 class="summary-label">Target Account</h4>
                        <div class="summary-grid">
                            <div class="summary-item">
                                <span class="item-label">Full Name</span>
                                <span class="item-value font-semibold">{{ targetUser.name }}</span>
                            </div>
                            <div class="summary-item">
                                <span class="item-label">Email Address</span>
                                <span class="item-value">{{ targetUser.email }}</span>
                            </div>
                            <div class="summary-item">
                                <span class="item-label">System Role</span>
                                <span class="item-value">{{ targetUser.role }}</span>
                            </div>
                            <div class="summary-item">
                                <span class="item-label">Status</span>
                                <span class="item-value">{{ targetUser.status }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Warning Notice -->
                    <div class="alert alert-warning">
                        <Icon name="alert-circle" :size="20" class="flex-shrink-0" />
                        <div class="alert-content">
                            <h5 class="alert-heading">Recovery Effect & Constraints</h5>
                            <ul class="alert-list">
                                <li>The target user's password will be reset to temporary default: <code>password</code></li>
                                <li>All active mobile and API tokens for this user will be immediately revoked.</li>
                                <li>The user will be blocked from accessing business functions until they replace the temporary password.</li>
                            </ul>
                        </div>
                    </div>

                    <!-- Errors -->
                    <div v-if="$page.props.errors && Object.keys($page.props.errors).length > 0" class="alert alert-danger">
                        <Icon name="alert-triangle" :size="18" class="flex-shrink-0" />
                        <div>
                            <div v-for="(error, key) in $page.props.errors" :key="key">{{ error }}</div>
                        </div>
                    </div>

                    <!-- Confirmation Form -->
                    <form @submit.prevent="submit" class="reset-form">
                        <div class="form-group checkbox-group">
                            <label class="checkbox-label">
                                <input
                                    type="checkbox"
                                    v-model="form.confirmed_identity"
                                    required
                                    class="checkbox-input"
                                >
                                <span class="checkbox-text">
                                    I confirm that I have directly verified the identity of <strong>{{ targetUser.name }}</strong> ({{ targetUser.email }}) and authorized this credential reset.
                                </span>
                            </label>
                            <span v-if="form.errors.confirmed_identity" class="error-msg">
                                {{ form.errors.confirmed_identity }}
                            </span>
                        </div>

                        <div class="form-group">
                            <label class="field-label" for="admin_password">
                                Your Administrator Password <span class="text-danger">*</span>
                            </label>
                            <p class="field-help">Confirm your own password to verify administrative authority for this change.</p>
                            <input
                                id="admin_password"
                                type="password"
                                v-model="form.admin_password"
                                required
                                placeholder="Enter your Admin password"
                                class="form-control"
                                :class="{ 'is-invalid': form.errors.admin_password }"
                            >
                            <span v-if="form.errors.admin_password" class="error-msg">
                                {{ form.errors.admin_password }}
                            </span>
                        </div>

                        <div class="form-actions">
                            <Link href="/users" class="btn-cancel">
                                Cancel
                            </Link>
                            <button
                                type="submit"
                                class="btn-danger-submit"
                                :disabled="form.processing || !form.confirmed_identity"
                            >
                                <Icon name="rotate-ccw" :size="16" />
                                <span v-if="!form.processing">Authorize Reset to Temporary Password</span>
                                <span v-else>Processing Reset...</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@Layouts/AppLayout.vue';
import Icon from '@Components/UI/Icon.vue';

export default {
    components: {
        AppLayout,
        Head,
        Link,
        Icon,
    },
    props: {
        targetUser: Object,
    },
    setup(props) {
        const form = useForm({
            admin_password: '',
            confirmed_identity: false,
        });

        function submit() {
            form.post(`/users/${props.targetUser.id}/reset-password`, {
                onSuccess: () => {
                    form.reset();
                },
                onFinish: () => {
                    form.reset('admin_password');
                },
            });
        }

        return {
            form,
            submit,
        };
    },
};
</script>

<style scoped>
.reset-card-container {
    max-width: 640px;
    margin: 20px auto 40px auto;
}

.reset-card {
    background: #ffffff;
    border-radius: 12px;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
    border: 1px solid #e2e8f0;
}

.icon-wrap.warning {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    background: #fef3c7;
    color: #d97706;
    display: flex;
    align-items: center;
    justify-content: center;
}

.target-summary {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 16px;
    margin-bottom: 20px;
}

.summary-label {
    font-size: 11px;
    text-transform: uppercase;
    font-weight: 700;
    color: #64748b;
    margin: 0 0 12px 0;
    letter-spacing: 0.5px;
}

.summary-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.summary-item {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.item-label {
    font-size: 12px;
    color: #64748b;
}

.item-value {
    font-size: 13.5px;
    color: #0f172a;
}

.alert {
    display: flex;
    gap: 12px;
    padding: 14px;
    border-radius: 10px;
    margin-bottom: 20px;
}

.alert-warning {
    background: #fffbeb;
    border: 1px solid #fde68a;
    color: #92400e;
}

.alert-danger {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
}

.alert-heading {
    font-size: 13px;
    font-weight: 700;
    margin: 0 0 6px 0;
}

.alert-list {
    margin: 0;
    padding-left: 18px;
    font-size: 12.5px;
    line-height: 1.5;
}

.alert-list code {
    background: rgba(0, 0, 0, 0.06);
    padding: 1px 5px;
    border-radius: 4px;
    font-weight: 700;
}

.reset-form {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.checkbox-group {
    background: #fdf2f8;
    border: 1px solid #fbcfe8;
    border-radius: 10px;
    padding: 14px;
}

.checkbox-label {
    display: flex;
    gap: 10px;
    cursor: pointer;
    font-size: 13px;
    color: #831843;
    line-height: 1.5;
}

.checkbox-input {
    margin-top: 3px;
    width: 18px;
    height: 18px;
    accent-color: #be185d;
    cursor: pointer;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.field-label {
    font-size: 13px;
    font-weight: 600;
    color: #1e293b;
}

.field-help {
    font-size: 12px;
    color: #64748b;
    margin: 0;
}

.form-control {
    padding: 10px 14px;
    border: 1.5px solid #cbd5e1;
    border-radius: 8px;
    font-size: 14px;
    outline: none;
    transition: all 0.2s;
}

.form-control:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}

.form-control.is-invalid {
    border-color: #ef4444;
}

.error-msg {
    font-size: 12px;
    color: #dc2626;
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 8px;
}

.btn-cancel {
    padding: 10px 18px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #ffffff;
    color: #475569;
    font-size: 13.5px;
    font-weight: 500;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
}

.btn-cancel:hover {
    background: #f1f5f9;
}

.btn-danger-submit {
    padding: 10px 20px;
    border: none;
    border-radius: 8px;
    background: #dc2626;
    color: #ffffff;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
}

.btn-danger-submit:hover:not(:disabled) {
    background: #b91c1c;
}

.btn-danger-submit:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.btn-secondary {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #ffffff;
    color: #475569;
    font-size: 13px;
    font-weight: 500;
    text-decoration: none;
}

.btn-secondary:hover {
    background: #f8fafc;
}
</style>
