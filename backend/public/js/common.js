// =====================================================
// NAVIGATION FUNCTIONS
// =====================================================
function goToDashboard() { window.location.href = 'dashboard.html'; }
function goToInventory() { window.location.href = 'inventory.html'; }
function goToTransactions() { window.location.href = 'transactions.html'; }
function goToUsers() { window.location.href = 'users.html'; }
function goToReports() { window.location.href = 'reports.html'; }
function goToSettings() { window.location.href = 'settings.html'; }

// Handle user avatar click → go to settings
document.addEventListener('DOMContentLoaded', () => {
    const userAvatar = document.querySelector('.user-avatar');
    if (userAvatar) {
        userAvatar.addEventListener('click', () => {
            goToSettings();
        });
    }
});

// =====================================================
// AUTH CHECK & LOGOUT
// =====================================================
function logout() {
    if (confirm('Are you sure you want to logout?')) {
        sessionStorage.clear();
        window.location.href = 'login.html';
    }
}

function checkAuth() {
    const isLoggedIn = sessionStorage.getItem('isLoggedIn');
    if (!isLoggedIn) window.location.href = 'login.html';
}

// =====================================================
// BASIC SEARCH (TABLE FILTERING)
// =====================================================
function clearSearchHighlight() {
    document.querySelectorAll('.inventory-table tbody tr').forEach(row => {
        row.style.display = '';
        row.style.backgroundColor = '';
    });
}

function performSearchBasic() {
    const term = document.getElementById('globalSearch')?.value.toLowerCase();
    if (!term) return clearSearchHighlight();

    document.querySelectorAll('.inventory-table tbody tr').forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(term) ? '' : 'none';
        row.style.backgroundColor = text.includes(term) ? '#fff3cd' : '';
    });
}

// Clear highlight on empty search
document.getElementById('globalSearch')?.addEventListener('input', e => {
    if (!e.target.value) clearSearchHighlight();
});

// =====================================================
// ADVANCED GLOBAL SEARCH (DEBOUNCED + HIGHLIGHT)
// =====================================================
let searchTimeout;
const searchInput = document.getElementById('globalSearch');

if (searchInput) {
    searchInput.addEventListener('keyup', () => {
        clearTimeout(searchTimeout);

        const query = searchInput.value.trim();
        if (query.length === 0) {
            showAllRows();
            removeNoResultsMessage();
            return;
        }
        if (query.length < 2) return;

        searchTimeout = setTimeout(() => {
            performSearch(query);
        }, 300);
    });
}

function performSearch(query) {
    const searchLower = query.toLowerCase();
    const tables = document.querySelectorAll('.inventory-table tbody');

    tables.forEach(tbody => {
        const rows = tbody.querySelectorAll('tr:not(.no-results-message)');
        let found = 0;

        rows.forEach(row => {
            const text = row.textContent.toLowerCase();

            if (text.includes(searchLower)) {
                row.style.display = '';
                found++;
                highlightText(row, query);
            } else {
                row.style.display = 'none';
            }
        });

        found === 0 ? showNoResultsMessage(tbody, query) : removeNoResultsMessage();
    });
}

function showAllRows() {
    document.querySelectorAll('.inventory-table tbody tr').forEach(row => {
        row.style.display = '';
        removeHighlights(row);
    });
}

function showNoResultsMessage(tbody, query) {
    removeNoResultsMessage();

    const colCount = tbody.querySelector('tr')?.children.length || 8;

    const tr = document.createElement('tr');
    tr.className = 'no-results-message';
    tr.innerHTML = `
        <td colspan="${colCount}" style="text-align:center; padding:40px; background:#f8f9fa;">
            <div style="font-size:48px;">🔍</div>
            <div style="font-size:18px; color:#666;">No results found</div>
            <div style="font-size:14px; color:#999;">No matches for "${escapeHtml(query)}"</div>
        </td>
    `;
    tbody.appendChild(tr);
}

function removeNoResultsMessage() {
    document.querySelectorAll('.no-results-message').forEach(el => el.remove());
}

function highlightText(row, query) {
    removeHighlights(row);
    const searchLower = query.toLowerCase();

    row.querySelectorAll('td').forEach(cell => {
        if (cell.querySelector('.action-buttons')) return;

        const text = cell.textContent;
        const index = text.toLowerCase().indexOf(searchLower);

        if (index !== -1) {
            const before = escapeHtml(text.substring(0, index));
            const match = escapeHtml(text.substring(index, index + query.length));
            const after = escapeHtml(text.substring(index + query.length));

            cell.innerHTML = `${before}<mark style="background:#fff3cd; padding:2px 4px;">${match}</mark>${after}`;
        }
    });
}

function removeHighlights(row) {
    row.querySelectorAll('mark').forEach(mark => {
        const parent = mark.parentNode;
        parent.textContent = parent.textContent;
    });
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// ESC clears search
searchInput?.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        searchInput.value = '';
        showAllRows();
        removeNoResultsMessage();
        searchInput.blur();
    }
});

// =====================================================
// NOTIFICATIONS PANEL
// =====================================================
function toggleNotifications() {
    const panel = document.getElementById('notificationPanel');
    if (!panel) return;

    const show = panel.style.display === 'none' || panel.style.display === '';
    panel.style.display = show ? 'block' : 'none';

    if (show) loadNotifications();
}

function closeNotifications() {
    const panel = document.getElementById('notificationPanel');
    if (panel) panel.style.display = 'none';
}

// Load Notifications
function loadNotifications() {
    fetch('/notifications')
        .then(res => res.json())
        .then(data => data.success && displayNotifications(data.notifications))
        .catch(() => {
            document.getElementById('notificationContent').innerHTML = `
                <div style="text-align:center; padding:20px; color:#d9534f;">
                    <div style="font-size:24px;">⚠️</div>
                    <div>Failed to load notifications</div>
                </div>
            `;
        });
}

function displayNotifications(notifications) {
    const content = document.getElementById('notificationContent');
    if (!content) return;

    if (!notifications.length) {
        content.innerHTML = `
            <div style="text-align:center; padding:40px; color:#999;">
                <div style="font-size:48px;">🔕</div>
                <div>No notifications</div>
            </div>
        `;
        return;
    }

    content.innerHTML = notifications.map(n => `
        <div class="notification-item ${n.priority || ''}" onclick="window.location='${n.link}'">
            <div style="display:flex; gap:10px;">
                <span style="font-size:20px;">${n.icon}</span>
                <div>
                    <strong>${n.title}</strong>
                    <div style="font-size:13px; color:#666;">${n.message}</div>
                    <div class="notification-time">${n.time}</div>
                </div>
            </div>
        </div>
    `).join('');
}

// Update unread count every 30s
setInterval(updateNotificationCount, 30000);

function updateNotificationCount() {
    fetch('/notifications/count')
        .then(res => res.json())
        .then(data => {
            const badge = document.getElementById('notificationBadge');
            if (badge) {
                badge.textContent = data.count;
                badge.style.display = data.count > 0 ? 'flex' : 'none';
            }
        });
}

// Close notification panel when clicking outside
document.addEventListener('click', e => {
    const panel = document.getElementById('notificationPanel');
    const btn = document.getElementById('notificationBtn');

    if (panel && btn && !panel.contains(e.target) && !btn.contains(e.target)) {
        panel.style.display = 'none';
    }
});

// =====================================================
// MODAL CONTROL
// =====================================================
function closeModal(id) {
    const modal = document.getElementById(id);
    modal?.classList.remove('active');
}

window.onclick = e => {
    if (e.target.classList.contains('modal')) {
        e.target.classList.remove('active');
    }
};

// =====================================================
// KEYBOARD SHORTCUTS
// =====================================================
document.addEventListener('keydown', e => {
    // Ctrl + K → Focus search
    if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
        e.preventDefault();
        searchInput?.focus();
        searchInput?.select();
    }

    // ESC → close modals + notifications
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal').forEach(modal => modal.style.display = 'none');
        closeNotifications();
    }
});
