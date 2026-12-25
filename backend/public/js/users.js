// Check authentication on page load
checkAuth();

let currentEditRow = null;

function showAddUserModal() {
    document.getElementById('addUserModal').classList.add('active');
}

function addUser(e) {
    e.preventDefault();
    
    const name = document.getElementById('addUserName').value;
    const role = document.getElementById('addUserRole').value;
    const contact = document.getElementById('addUserContact').value;
    const email = document.getElementById('addUserEmail').value;
    const status = document.getElementById('addUserStatus').value;
    
    const statusClass = status === 'Active' ? 'status-high' : 'status-medium';
    
    const tbody = document.getElementById('usersTableBody');
    const newRow = `
        <tr>
            <td>
                <div class="user-info">
                    <div class="user-mini-avatar"></div>
                    <span>${name}</span>
                </div>
            </td>
            <td>${role}</td>
            <td>${contact}</td>
            <td>${email}</td>
            <td><span class="status-badge ${statusClass}">${status}</span></td>
            <td>
                <div class="action-buttons">
                    <button class="btn-icon" onclick="editUser(this)" title="Edit">✏️</button>
                    <button class="btn-icon" onclick="deleteUser(this)" title="Delete">🗑️</button>
                </div>
            </td>
        </tr>
    `;
    
    tbody.insertAdjacentHTML('beforeend', newRow);
    closeModal('addUserModal');
    e.target.reset();
    alert('User added successfully!');
}

function editUser(btn) {
    const row = btn.closest('tr');
    const cells = row.cells;
    
    currentEditRow = row;
    
    const name = cells[0].querySelector('.user-info span').textContent;
    const role = cells[1].textContent;
    const contact = cells[2].textContent;
    const email = cells[3].textContent;
    const status = cells[4].textContent.trim();
    
    document.getElementById('editUserName').value = name;
    document.getElementById('editUserRole').value = role;
    document.getElementById('editUserContact').value = contact;
    document.getElementById('editUserEmail').value = email;
    document.getElementById('editUserStatus').value = status;
    
    document.getElementById('editUserModal').classList.add('active');
}

function updateUser(e) {
    e.preventDefault();
    
    if(!currentEditRow) return;
    
    const name = document.getElementById('editUserName').value;
    const role = document.getElementById('editUserRole').value;
    const contact = document.getElementById('editUserContact').value;
    const email = document.getElementById('editUserEmail').value;
    const status = document.getElementById('editUserStatus').value;
    
    const statusClass = status === 'Active' ? 'status-high' : 'status-medium';
    
    const cells = currentEditRow.cells;
    
    cells[0].querySelector('.user-info span').textContent = name;
    cells[1].textContent = role;
    cells[2].textContent = contact;
    cells[3].textContent = email;
    cells[4].innerHTML = `<span class="status-badge ${statusClass}">${status}</span>`;
    
    closeModal('editUserModal');
    alert('User updated successfully!');
}

function deleteUser(btn) {
    if(confirm('Are you sure you want to delete this user?')) {
        const row = btn.closest('tr');
        row.remove();
        alert('User deleted successfully!');
    }
}