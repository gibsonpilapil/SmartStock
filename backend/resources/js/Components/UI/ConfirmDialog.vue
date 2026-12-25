<template>
    <transition name="confirm-fade">
        <div v-if="open" class="confirm-overlay" @click.self="cancel">
            <div class="confirm-dialog" role="alertdialog" aria-modal="true" :aria-label="title" ref="dialog">
                <div class="confirm-icon" :class="`confirm-icon-${tone}`">
                    <Icon :name="icon" :size="22" />
                </div>
                <h3 class="confirm-title">{{ title }}</h3>
                <p class="confirm-message">{{ message }}</p>
                <div class="confirm-buttons">
                    <button ref="cancelBtn" type="button" class="btn-cancel" @click="cancel">Cancel</button>
                    <button type="button" class="btn-confirm" :class="{ 'btn-confirm-danger': tone === 'danger' }" @click="confirm">
                        {{ confirmText }}
                    </button>
                </div>
            </div>
        </div>
    </transition>
</template>

<script>
import Icon from '@Components/UI/Icon.vue';

export default {
    name: 'ConfirmDialog',
    components: { Icon },
    props: {
        open: { type: Boolean, required: true },
        title: { type: String, default: 'Are you sure?' },
        message: { type: String, default: '' },
        confirmText: { type: String, default: 'Delete' },
        icon: { type: String, default: 'trash-2' },
        tone: { type: String, default: 'danger' }, // 'danger' | 'primary'
    },
    emits: ['confirm', 'cancel'],
    watch: {
        open(val) {
            if (val) {
                this.$nextTick(() => this.$refs.cancelBtn?.focus());
                document.addEventListener('keydown', this.onKey);
            } else {
                document.removeEventListener('keydown', this.onKey);
            }
        },
    },
    unmounted() {
        document.removeEventListener('keydown', this.onKey);
    },
    methods: {
        onKey(e) {
            if (e.key === 'Escape') this.cancel();
        },
        confirm() {
            this.$emit('confirm');
        },
        cancel() {
            this.$emit('cancel');
        },
    },
};
</script>

<style scoped>
.confirm-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.5);
    backdrop-filter: blur(2px);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 10001;
}

.confirm-dialog {
    background: var(--bg-surface);
    border-radius: var(--radius-xl);
    padding: var(--space-6);
    width: 90%;
    max-width: 400px;
    box-shadow: var(--shadow-lg);
    text-align: center;
}

.confirm-icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-bottom: var(--space-3);
}
.confirm-icon-danger {
    background: var(--badge-low-bg);
    color: var(--status-error);
}
.confirm-icon-primary {
    background: var(--bg-subtle);
    color: var(--brand-primary);
}

.confirm-title {
    font-size: 1.125rem;
    font-weight: 700;
    color: var(--text-primary);
    margin: 0 0 var(--space-2);
}

.confirm-message {
    font-size: 0.875rem;
    color: var(--text-muted);
    margin: 0 0 var(--space-5);
    line-height: 1.5;
}

.confirm-buttons {
    display: flex;
    justify-content: center;
    gap: var(--space-3);
}
.confirm-buttons > button {
    min-width: 110px;
}

.btn-confirm {
    background: var(--brand-primary);
    color: white;
    border: none;
    padding: 10px 20px;
    border-radius: var(--radius-md);
    cursor: pointer;
    font-weight: 600;
    transition: var(--transition-fast);
}
.btn-confirm:hover { background: var(--brand-primary-dark); }
.btn-confirm-danger { background: var(--status-error); }
.btn-confirm-danger:hover { filter: brightness(0.92); }

.confirm-fade-enter-active, .confirm-fade-leave-active { transition: opacity 150ms ease; }
.confirm-fade-enter-from, .confirm-fade-leave-to { opacity: 0; }

@media (max-width: 480px) {
    .confirm-dialog {
        width: 92%;
        padding: var(--space-4);
    }

    .confirm-buttons {
        flex-direction: column;
        gap: var(--space-2);
    }

    .btn-cancel,
    .btn-confirm {
        width: 100%;
        justify-content: center;
        min-height: 44px;
    }
}
</style>
