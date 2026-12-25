<template>
    <div class="dashboard">
        <Header :is-syncing="isSyncing" :last-synced="lastSyncedText" />
        <Toaster />
        <CommandPalette />

        <div class="main-content">
            <!-- Page Content -->
            <slot />
        </div>
    </div>
</template>

<script>
import { ref, onMounted, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import Header from './Header.vue';
import Toaster from '@Components/UI/Toaster.vue';
import CommandPalette from '@Components/UI/CommandPalette.vue';

export default {
    components: {
        Header,
        Toaster,
        CommandPalette,
    },
    setup() {
        const isSyncing = ref(false);
        const lastSyncedText = ref('Just now');
        let pollTimer = null;
        let lastSyncTime = Date.now();

        function shouldPauseSync() {
            // 1. Pause if tab is not visible
            if (typeof document !== 'undefined' && document.visibilityState === 'hidden') {
                return true;
            }

            // 2. Pause if user is currently typing in an input, textarea, or interacting with a select
            const activeElem = document.activeElement;
            if (activeElem) {
                const tagName = activeElem.tagName?.toLowerCase();
                if (['input', 'textarea', 'select'].includes(tagName)) {
                    return true;
                }
                if (activeElem.isContentEditable) {
                    return true;
                }
            }

            // 3. Pause if any open modal / backdrop is detected on the page
            if (document.querySelector('.modal-backdrop, .dialog-overlay, .modal-open')) {
                return true;
            }

            return false;
        }

        function triggerLiveSync() {
            if (shouldPauseSync()) {
                return;
            }

            isSyncing.value = true;
            router.reload({
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => {
                    isSyncing.value = false;
                    lastSyncTime = Date.now();
                    lastSyncedText.value = 'Just now';
                },
                onError: () => {
                    isSyncing.value = false;
                }
            });
        }

        onMounted(() => {
            // Poll every 12 seconds
            pollTimer = setInterval(() => {
                triggerLiveSync();
            }, 12000);
        });

        onUnmounted(() => {
            if (pollTimer) {
                clearInterval(pollTimer);
                pollTimer = null;
            }
        });

        return {
            isSyncing,
            lastSyncedText,
        };
    },
};
</script>

<style scoped>
.dashboard {
    min-height: 100vh;
    max-width: 100vw;
    overflow-x: hidden;
    background: var(--bg-body);
    color: var(--text-primary);
}
.main-content {
    padding: var(--space-6);
    max-width: 1200px;
    margin: 0 auto;
}

@media (max-width: 768px) {
    .main-content {
        padding: var(--space-3);
    }
}
</style>
