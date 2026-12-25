<template>
    <div v-if="isOpen" class="command-palette-backdrop" @click="close">
        <div class="command-palette-modal" @click.stop>
            <div class="palette-input-wrapper">
                <Icon name="search" :size="18" class="palette-search-icon" />
                <input
                    ref="searchInput"
                    v-model="query"
                    type="text"
                    placeholder="Type a command or search pages... (Esc to close)"
                    class="palette-input"
                    @keydown.down.prevent="navigateResults(1)"
                    @keydown.up.prevent="navigateResults(-1)"
                    @keydown.enter.prevent="executeSelected"
                    @keydown.esc.prevent="close"
                />
                <span class="palette-kbd">ESC</span>
            </div>

            <div class="palette-results">
                <div v-if="filteredItems.length === 0" class="palette-empty">
                    <Icon name="search" :size="24" />
                    <span>No matching commands or pages found</span>
                </div>
                <div
                    v-for="(item, idx) in filteredItems"
                    :key="item.id"
                    class="palette-item"
                    :class="{ 'palette-item-selected': selectedIndex === idx }"
                    @mouseenter="selectedIndex = idx"
                    @click="executeItem(item)"
                >
                    <div class="item-icon-box">
                        <Icon :name="item.icon" :size="16" />
                    </div>
                    <div class="item-info">
                        <div class="item-title">{{ item.title }}</div>
                        <div class="item-desc">{{ item.description }}</div>
                    </div>
                    <div class="item-badge">{{ item.category }}</div>
                </div>
            </div>

            <div class="palette-footer">
                <div class="footer-tip"><span>↑↓</span> to navigate</div>
                <div class="footer-tip"><span>↵</span> to select</div>
                <div class="footer-tip"><span>Esc</span> to exit</div>
            </div>
        </div>
    </div>
</template>

<script>
import { router } from '@inertiajs/vue3';
import Icon from '@Components/UI/Icon.vue';

export default {
    name: 'CommandPalette',
    components: {
        Icon,
    },
    data() {
        return {
            isOpen: false,
            query: '',
            selectedIndex: 0,
            commands: [
                // Role-scoped: the palette used to offer every command to
                // every user (including a POS entry for roles that cannot
                // use it). Web POS is retired, so that entry is gone; the
                // rest declare the roles their routes actually admit.
                { id: 'dash', title: 'Dashboard', description: 'Overview & system analytics', icon: 'layout-dashboard', category: 'Navigation', url: '/dashboard', roles: ['Admin', 'Manager'] },
                { id: 'inv', title: 'Inventory Products', description: 'View and manage all items', icon: 'package', category: 'Navigation', url: '/products', roles: ['Admin', 'Manager'] },
                { id: 'new_prod', title: 'Add New Product', description: 'Create a new inventory item (Manager)', icon: 'plus', category: 'Action', url: '/products/create', roles: ['Admin', 'Manager'] },
                { id: 'txns', title: 'Transactions', description: 'Stock in & stock out history', icon: 'arrow-down-to-line', category: 'Navigation', url: '/transactions', roles: ['Admin', 'Manager'] },
                { id: 'new_txn', title: 'New Transaction', description: 'Record Stock In or Stock Out', icon: 'plus', category: 'Action', url: '/transactions/create', roles: ['Admin', 'Manager'] },
                { id: 'users', title: 'User Management', description: 'Manage accounts and roles (Admin/Manager)', icon: 'users', category: 'Navigation', url: '/users', roles: ['Admin', 'Manager'] },
                { id: 'reports', title: 'Analytics & Reports', description: 'Sales throughput and breakdowns', icon: 'bar-chart-3', category: 'Navigation', url: '/reports', roles: ['Admin', 'Manager'] },
                { id: 'settings', title: 'System Settings', description: 'Profile, push diagnostics, cache', icon: 'settings', category: 'Navigation', url: '/settings', roles: ['Admin', 'Manager'] },
                { id: 'restock', title: 'Export Restock List', description: 'Download CSV for low/out-of-stock items', icon: 'download', category: 'Quick Export', url: '/products/restock-export', external: true, roles: ['Admin', 'Manager'] },
            ],
        };
    },
    computed: {
        filteredItems() {
            const role = this.$page?.props?.auth?.role;
            const visible = this.commands.filter(item =>
                !item.roles || !role || item.roles.includes(role)
            );
            if (!this.query) return visible;
            const q = this.query.toLowerCase().trim();
            return visible.filter(item =>
                item.title.toLowerCase().includes(q) ||
                item.description.toLowerCase().includes(q) ||
                item.category.toLowerCase().includes(q)
            );
        }
    },
    mounted() {
        window.addEventListener('keydown', this.handleGlobalKeyDown);
    },
    beforeUnmount() {
        window.removeEventListener('keydown', this.handleGlobalKeyDown);
    },
    methods: {
        handleGlobalKeyDown(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                e.preventDefault();
                this.toggle();
            } else if (e.key === 'Escape' && this.isOpen) {
                this.close();
            }
        },
        toggle() {
            this.isOpen = !this.isOpen;
            if (this.isOpen) {
                this.query = '';
                this.selectedIndex = 0;
                this.$nextTick(() => {
                    if (this.$refs.searchInput) {
                        this.$refs.searchInput.focus();
                    }
                });
            }
        },
        close() {
            this.isOpen = false;
        },
        navigateResults(delta) {
            if (this.filteredItems.length === 0) return;
            this.selectedIndex = (this.selectedIndex + delta + this.filteredItems.length) % this.filteredItems.length;
        },
        executeSelected() {
            if (this.filteredItems.length > 0) {
                this.executeItem(this.filteredItems[this.selectedIndex]);
            }
        },
        executeItem(item) {
            this.close();
            if (item.external) {
                window.location.href = item.url;
            } else {
                router.visit(item.url);
            }
        }
    }
};
</script>

<style scoped>
.command-palette-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.65);
    backdrop-filter: blur(4px);
    z-index: 9999;
    display: flex;
    justify-content: center;
    align-items: flex-start;
    padding-top: 10vh;
}

.command-palette-modal {
    width: 100%;
    max-width: 600px;
    background: var(--bg-surface, #ffffff);
    border-radius: 12px;
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2), 0 10px 10px -5px rgba(0, 0, 0, 0.1);
    overflow: hidden;
    border: 1px solid var(--border-color, #e2e8f0);
    display: flex;
    flex-direction: column;
}

.palette-input-wrapper {
    display: flex;
    align-items: center;
    padding: 14px 18px;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    gap: 12px;
}

.palette-search-icon {
    color: var(--text-muted, #64748b);
}

.palette-input {
    flex: 1;
    border: none;
    outline: none;
    font-size: 1rem;
    color: var(--text-primary, #1e293b);
    background: transparent;
}

.palette-kbd {
    font-size: 0.75rem;
    padding: 2px 6px;
    background: var(--bg-subtle, #f1f5f9);
    border: 1px solid var(--border-color, #cbd5e1);
    border-radius: 4px;
    color: var(--text-muted, #64748b);
    font-weight: 600;
}

.palette-results {
    max-height: 340px;
    overflow-y: auto;
    padding: 8px;
}

.palette-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 36px 16px;
    color: var(--text-muted, #94a3b8);
    gap: 8px;
    font-size: 0.9rem;
}

.palette-item {
    display: flex;
    align-items: center;
    padding: 10px 12px;
    border-radius: 8px;
    cursor: pointer;
    gap: 12px;
    transition: background 0.15s ease;
}

.palette-item:hover,
.palette-item-selected {
    background: var(--bg-subtle, #eff6ff);
}

.item-icon-box {
    width: 32px;
    height: 32px;
    border-radius: 6px;
    background: var(--bg-subtle, #f1f5f9);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--brand-primary, #3b82f6);
}

.item-info {
    flex: 1;
}

.item-title {
    font-size: 0.938rem;
    font-weight: 600;
    color: var(--text-primary, #1e293b);
}

.item-desc {
    font-size: 0.781rem;
    color: var(--text-muted, #64748b);
}

.item-badge {
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--text-muted, #64748b);
    background: var(--bg-subtle, #f8fafc);
    border: 1px solid var(--border-color, #e2e8f0);
    padding: 2px 8px;
    border-radius: 4px;
}

.palette-footer {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 16px;
    padding: 10px 18px;
    background: var(--bg-subtle, #f8fafc);
    border-top: 1px solid var(--border-color, #e2e8f0);
    font-size: 0.75rem;
    color: var(--text-muted, #64748b);
}

.footer-tip span {
    font-weight: 700;
    color: var(--text-primary, #334155);
}

@media (max-width: 640px) {
    .command-palette-backdrop {
        padding: 16px;
        padding-top: 5vh;
    }

    .palette-footer {
        display: none; /* Hide keyboard navigation shortcut tips on mobile touchscreens */
    }

    .palette-kbd {
        display: none;
    }
}
</style>
