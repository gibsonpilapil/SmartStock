<template>
    <AppLayout>
        <Head :title="`Edit User: ${user.name}`" />
        <div class="page-container">
            <div class="page-header">
                <h1>Edit User</h1>
                <div class="header-actions">
                    <Link href="/users" class="btn-cancel">
                        ← Back to Users
                    </Link>
                </div>
            </div>

            <div class="card form-card">
                <div class="card-header">
                    <h3 class="card-title"><Icon name="pencil" /> Edit: {{ user.name }}</h3>
                </div>
                
                <form @submit.prevent="submit" class="form-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Full Name *</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="user" :size="16" /></span>
                                <input type="text" v-model="form.name" class="form-input" placeholder="Enter full name" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Email Address *</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="mail" :size="16" /></span>
                                <input type="email" v-model="form.email" class="form-input" placeholder="Enter email address" required>
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Phone Number</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="phone" :size="16" /></span>
                                <input type="tel" v-model="form.phone" class="form-input" placeholder="Enter phone number">
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Role *</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="shield" :size="16" /></span>
                                <select v-model="form.role" class="form-input" required>
                                    <option value="">Select Role</option>
                                    <option value="Admin">Admin (Web App)</option>
                                    <option value="Manager">Manager (Web App)</option>
                                    <option value="Cashier">Cashier (Mobile App)</option>
                                    <option value="Staff">Staff (Legacy - maps to Cashier)</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Status *</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="check-circle-2" :size="16" /></span>
                                <select v-model="form.status" class="form-input" required>
                                    <option value="">Select Status</option>
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">New Password (leave blank to keep)</label>
                            <div class="input-wrapper">
                                <span class="input-icon"><Icon name="lock" :size="16" /></span>
                                <input type="password" v-model="form.password" class="form-input" placeholder="Min 8 characters">
                            </div>
                        </div>
                    </div>

                    <div class="form-group" v-if="form.password">
                        <label class="form-label">Confirm New Password *</label>
                        <div class="input-wrapper">
                            <span class="input-icon"><Icon name="lock" :size="16" /></span>
                            <input type="password" v-model="form.password_confirmation" class="form-input" placeholder="Re-enter new password" required>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn-submit" :disabled="processing">
                            <Icon name="check" :size="16" /> {{ processing ? 'Updating...' : 'Update User' }}
                        </button>
                        <Link href="/users" class="btn-cancel">
                            Cancel
                        </Link>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

<script>
import { Link } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@Layouts/AppLayout.vue';
import Icon from '@Components/UI/Icon.vue';

export default {
    components: {
        Link,
        AppLayout,
        Icon,
    },
    props: {
        user: Object,
    },
    setup(props) {
        const form = reactive({
            name: props.user.name,
            email: props.user.email,
            phone: props.user.phone || '',
            role: props.user.role,
            status: props.user.status,
            password: '',
            password_confirmation: '',
        });
        
        const processing = ref(false);
        
        function submit() {
            processing.value = true;
            router.put(`/users/${props.user.id}`, form, {
                onFinish: () => {
                    processing.value = false;
                }
            });
        }

        return {
            form,
            processing,
            submit,
        };
    },
};
</script>

<style scoped>
.page-container {
    max-width: 800px;
    margin: 0 auto;
}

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
}

.form-body {
    padding: var(--space-6);
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: var(--space-4);
    margin-bottom: var(--space-4);
}

.form-group {
    margin-bottom: var(--space-4);
}

.form-label {
    display: block;
    font-weight: 600;
    font-size: 0.875rem;
    color: var(--text-secondary);
    margin-bottom: var(--space-2);
}

.form-actions {
    display: flex;
    gap: var(--space-3);
    margin-top: var(--space-6);
    padding-top: var(--space-5);
    border-top: 1px solid var(--border-color);
}

@media (max-width: 768px) {
    .page-header {
        flex-direction: column;
        gap: var(--space-3);
        align-items: flex-start;
    }
    
    .form-row {
        grid-template-columns: 1fr !important;
    }
}
</style>
