<template>
    <div class="toaster" aria-live="polite">
        <transition-group name="toast">
            <div v-for="t in toasts" :key="t.id" class="toast" :class="`toast-${t.type}`">
                <span class="toast-icon">
                    <Icon :name="t.type === 'success' ? 'check-circle-2' : t.type === 'error' ? 'alert-triangle' : 'info'" :size="17" />
                </span>
                <span class="toast-message">{{ t.message }}</span>
                <button class="toast-close" @click="dismiss(t.id)" aria-label="Dismiss">
                    <Icon name="x" :size="14" />
                </button>
            </div>
        </transition-group>
    </div>
</template>

<script>
import Icon from '@Components/UI/Icon.vue';

let nextId = 1;

export default {
    name: 'Toaster',
    components: { Icon },
    data() {
        return {
            toasts: [],
        };
    },
    mounted() {
        const page = this.$inertia.page.props;
        // Show flash messages as toasts on initial load
        this.showFromPage(page);
        // And on every subsequent Inertia navigation
        this.removeRouterListener = this.$inertia.on('success', (event) => {
            this.showFromPage(event.detail.page.props);
        });
    },
    unmounted() {
        if (this.removeRouterListener) this.removeRouterListener();
    },
    methods: {
        showFromPage(page) {
            if (page.flash?.success) {
                this.push(page.flash.success, 'success');
            }
            if (page.flash?.error) {
                this.push(page.flash.error, 'error');
            }
            if (page.flash?.info) {
                this.push(page.flash.info, 'info');
            }
            const errors = page.errors || {};
            Object.values(errors).slice(0, 3).forEach((msg) => this.push(msg, 'error'));
        },
        push(message, type) {
            const id = nextId++;
            this.toasts.push({ id, message, type });
            setTimeout(() => this.dismiss(id), 4000);
        },
        dismiss(id) {
            this.toasts = this.toasts.filter((t) => t.id !== id);
        },
    },
};
</script>

<style scoped>
.toaster {
    position: fixed;
    top: 16px;
    right: 16px;
    z-index: 10000;
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
    max-width: 380px;
}

.toast {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    padding: var(--space-3) var(--space-4);
    border-radius: var(--radius-lg);
    background: var(--bg-surface);
    color: var(--text-primary);
    box-shadow: var(--shadow-lg);
    border: 1px solid var(--border-color);
    border-left-width: 4px;
}

.toast-success { border-left-color: var(--status-success); }
.toast-success .toast-icon { color: var(--status-success); }
.toast-error { border-left-color: var(--status-error); }
.toast-error .toast-icon { color: var(--status-error); }
.toast-info { border-left-color: var(--status-info); }
.toast-info .toast-icon { color: var(--status-info); }

.toast-message {
    flex: 1;
    font-size: 0.875rem;
    font-weight: 500;
}

.toast-close {
    background: none;
    border: none;
    cursor: pointer;
    color: var(--text-muted);
    padding: 2px;
    display: flex;
    align-items: center;
    border-radius: var(--radius-sm);
}
.toast-close:hover { color: var(--text-primary); }

.toast-enter-active, .toast-leave-active {
    transition: all 250ms ease;
}
.toast-enter-from {
    opacity: 0;
    transform: translateX(30px);
}
.toast-leave-to {
    opacity: 0;
    transform: translateY(-8px);
}
</style>
