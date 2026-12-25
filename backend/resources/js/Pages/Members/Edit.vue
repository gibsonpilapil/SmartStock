<template>
    <AppLayout>
        <Head :title="`Edit ${member.name}`" />
        <div class="page-header">
            <div class="header-titles">
                <h1>Edit Member</h1>
                <p class="header-sub">{{ member.name }}</p>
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

                    <div class="form-group">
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

                    <div class="form-group">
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
                        <div v-if="form.errors.barcode" class="error-message">{{ form.errors.barcode }}</div>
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

                <div class="form-actions">
                    <div v-if="$page.props.auth?.role === 'Admin'" class="left-action">
                        <button type="button" @click="confirmOpen = true" class="btn-delete">
                            <Icon name="trash-2" :size="16" /> Delete Member
                        </button>
                    </div>
                    <div class="right-actions">
                        <Link href="/members" class="btn-cancel">Cancel</Link>
                        <button type="submit" class="btn-submit" :disabled="form.processing">
                            <span v-if="!form.processing"><Icon name="check" :size="16" /> Save Changes</span>
                            <span v-else>
                                <div class="spinner"></div>
                                Saving...
                            </span>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Delete Confirmation -->
        <ConfirmDialog
            :open="confirmOpen"
            title="Delete Member"
            :message="`Are you sure you want to delete '${member.name}'? This action cannot be undone.`"
            confirm-text="Delete"
            @confirm="confirmDelete"
            @cancel="confirmOpen = false"
        />
    </AppLayout>
</template>

<script>
import { Link, useForm } from '@inertiajs/vue3';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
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
        member: Object,
    },
    setup(props) {
        const form = useForm({
            name: props.member.name,
            slp_id: props.member.slp_id || '',
            contact_number: props.member.contact_number || '',
            barcode: props.member.barcode || '',
            status: props.member.status,
        });

        const confirmOpen = ref(false);

        function submit() {
            form.put(`/members/${props.member.id}`);
        }

        function confirmDelete() {
            router.delete(`/members/${props.member.id}`);
            confirmOpen.value = false;
        }

        return { form, confirmOpen, submit, confirmDelete };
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

.form-actions {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: var(--space-5);
    border-top: 1px solid var(--border-color);
}

.left-action {
    flex: 0 0 auto;
}

.right-actions {
    display: flex;
    gap: var(--space-4);
}

.btn-delete {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    background: var(--status-error);
    color: white;
    border: none;
    padding: var(--space-3) var(--space-5);
    border-radius: var(--radius-md);
    font-size: 0.875rem;
    font-weight: 500;
    cursor: pointer;
    transition: var(--transition-normal);
}

.btn-delete:hover {
    background: #dc2626;
    transform: translateY(-1px);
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

    .left-action,
    .right-actions {
        width: 100%;
    }

    .right-actions {
        flex-direction: column;
        gap: var(--space-3);
    }

    .btn-cancel,
    .btn-submit,
    .btn-delete {
        width: 100%;
        justify-content: center;
    }
}
</style>
