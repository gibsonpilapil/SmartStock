// Check authentication on page load
checkAuth();

let currentEditRow = null;

function showAddProductModal() {
    document.getElementById('addProductModal').classList.add('active');
}

function addProduct(e) {
    e.preventDefault();
    
    const name = document.getElementById('addProductName').value;
    const category = document.getElementById('addProductCategory').value;
    const quantity = document.getElementById('addProductQuantity').value;
    const unit = document.getElementById('addProductUnit').value;
    const price = document.getElementById('addProductPrice').value;
    
    const totalPrice = quantity * price;
    const status = quantity > 50 ? 'High' : quantity > 20 ? 'Medium' : 'Low';
    const statusClass = quantity > 50 ? 'status-high' : quantity > 20 ? 'status-medium' : 'status-low';
    
    const tbody = document.getElementById('dashboardTableBody');
    
    const newRow = `
        <tr>
            <td><input type="radio" name="product"></td>
            <td>⭕</td>
            <td>${name}</td>
            <td>${category}</td>
            <td>${quantity}</td>
            <td>₱${price}</td>
            <td>₱${totalPrice}</td>
            <td>${unit}</td>
            <td><span class="status-badge ${statusClass}">${status}</span></td>
            <td>
                <div class="action-buttons">
                    <button class="btn-icon" onclick="editProduct(this)" title="Edit">✏️</button>
                    <button class="btn-icon" onclick="viewProduct(this)" title="View">👁️</button>
                    <button class="btn-icon" onclick="deleteProduct(this)" title="Delete">🗑️</button>
                </div>
            </td>
        </tr>
    `;
    
    tbody.insertAdjacentHTML('beforeend', newRow);
    
    // Save to storage
    saveProduct({name, category, quantity, unit, price, totalPrice, status});
    
    closeModal('addProductModal');
    e.target.reset();
    alert('Product added successfully!');
}

function editProduct(btn) {
    const row = btn.closest('tr');
    const cells = row.cells;
    
    let offset = row.querySelector('input[type="radio"]') ? 2 : 0;
    
    currentEditRow = row;
    
    document.getElementById('editProductName').value = cells[offset + 1].textContent;
    document.getElementById('editProductCategory').value = cells[offset + 2].textContent;
    document.getElementById('editProductQuantity').value = cells[offset + 3].textContent;
    document.getElementById('editProductPrice').value = cells[offset + 4].textContent.replace('₱', '');
    document.getElementById('editProductUnit').value = cells[offset + 6].textContent;
    
    document.getElementById('editProductModal').classList.add('active');
}

function updateProduct(e) {
    e.preventDefault();
    
    if(!currentEditRow) return;
    
    const name = document.getElementById('editProductName').value;
    const category = document.getElementById('editProductCategory').value;
    const quantity = document.getElementById('editProductQuantity').value;
    const unit = document.getElementById('editProductUnit').value;
    const price = document.getElementById('editProductPrice').value;
    
    const totalPrice = quantity * price;
    const status = quantity > 50 ? 'High' : quantity > 20 ? 'Medium' : 'Low';
    const statusClass = quantity > 50 ? 'status-high' : quantity > 20 ? 'status-medium' : 'status-low';
    
    const cells = currentEditRow.cells;
    let offset = currentEditRow.querySelector('input[type="radio"]') ? 2 : 0;
    
    cells[offset + 1].textContent = name;
    cells[offset + 2].textContent = category;
    cells[offset + 3].textContent = quantity;
    cells[offset + 4].textContent = `₱${price}`;
    cells[offset + 5].textContent = `₱${totalPrice}`;
    cells[offset + 6].textContent = unit;
    cells[offset + 7].innerHTML = `<span class="status-badge ${statusClass}">${status}</span>`;
    
    closeModal('editProductModal');
    alert('Product updated successfully!');
}

function viewProduct(btn) {
    const row = btn.closest('tr');
    const cells = row.cells;
    
    let offset = row.querySelector('input[type="radio"]') ? 2 : 0;
    
    const details = `
        <div class="detail-row">
            <span class="detail-label">Product Name:</span>
            <span>${cells[offset + 1].textContent}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Category:</span>
            <span>${cells[offset + 2].textContent}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Quantity:</span>
            <span>${cells[offset + 3].textContent}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Unit Price:</span>
            <span>${cells[offset + 4].textContent}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Total Price:</span>
            <span>${cells[offset + 5].textContent}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Unit:</span>
            <span>${cells[offset + 6].textContent}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Status:</span>
            <span>${cells[offset + 7].textContent}</span>
        </div>
    `;
    
    document.getElementById('productDetails').innerHTML = details;
    document.getElementById('viewProductModal').classList.add('active');
}

function deleteProduct(btn) {
    if(confirm('Are you sure you want to delete this product?')) {
        const row = btn.closest('tr');
        row.remove();
        alert('Product deleted successfully!');
    }
}

// In-memory storage for products (you can replace with actual storage)
function saveProduct(product) {
    // This would typically save to a database or local storage
    console.log('Product saved:', product);
}