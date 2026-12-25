checkAuth();

let currentStockType = 'in';
let currentEditRow = null;
let currentStockRow = null;

function showStockModal(type, btn) {
    currentStockType = type;
    const modal = document.getElementById('stockModal');
    const title = document.getElementById('stockModalTitle');
    const subtitle = document.getElementById('stockModalSubtitle');
    const label = document.getElementById('stockQuantityLabel');
    const submitBtn = document.getElementById('stockSubmitBtn');
    const productNameInput = document.getElementById('stockProductName');
    const statusInput = document.getElementById('stockStatus');
    
    // Clear the currentStockRow when opening fresh
    if (!btn) {
        currentStockRow = null;
    }
    
    if (type === 'in') {
        title.textContent = '⭕ Adjust Stock Level - Stock In';
        subtitle.textContent = 'Add items to the inventory';
        label.textContent = 'Quantity to add';
        submitBtn.textContent = 'Add Stock';
        document.getElementById('stockInBtn').classList.add('active');
        document.getElementById('stockOutBtn').classList.remove('active');
        
        // For Stock In: Make product name editable and clear it
        productNameInput.readOnly = false;
        productNameInput.removeAttribute('readonly');
        productNameInput.value = '';
        productNameInput.placeholder = 'Enter product name';
        statusInput.value = 'Enter product name first';
        statusInput.readOnly = true;
    } else {
        title.textContent = '⭕ Adjust Stock Level - Stock Out';
        subtitle.textContent = 'Remove items from the inventory';
        label.textContent = 'Quantity to remove';
        submitBtn.textContent = 'Remove Stock';
        document.getElementById('stockOutBtn').classList.add('active');
        document.getElementById('stockInBtn').classList.remove('active');
        
        // For Stock Out: Also make it editable
        productNameInput.readOnly = false;
        productNameInput.removeAttribute('readonly');
        statusInput.readOnly = true;
        
        if(btn) {
            // Pre-fill from clicked row
            currentStockRow = btn.closest('tr');
            const cells = currentStockRow.cells;
            const productName = cells[0].textContent;
            const currentQty = parseInt(cells[2].textContent);
            
            productNameInput.value = productName;
            statusInput.value = `Current: ${currentQty} pcs`;
        } else {
            // Manual stock out
            productNameInput.value = '';
            productNameInput.placeholder = 'Enter product name';
            statusInput.value = 'Enter product name first';
        }
    }
    
    document.getElementById('stockQuantity').value = 10;
    document.getElementById('stockNote').value = '';
    
    modal.classList.add('active');
}

function setStockType(type) {
    currentStockType = type;
    const label = document.getElementById('stockQuantityLabel');
    const submitBtn = document.getElementById('stockSubmitBtn');
    const productNameInput = document.getElementById('stockProductName');
    const statusInput = document.getElementById('stockStatus');
    
    document.getElementById('stockInBtn').classList.remove('active');
    document.getElementById('stockOutBtn').classList.remove('active');
    
    if (type === 'in') {
        label.textContent = 'Quantity to add';
        submitBtn.textContent = 'Add Stock';
        document.getElementById('stockInBtn').classList.add('active');
        
        // Make product name editable for Stock In
        productNameInput.removeAttribute('readonly');
        productNameInput.value = '';
        productNameInput.placeholder = 'Enter product name';
        statusInput.value = 'New Product';
    } else {
        label.textContent = 'Quantity to remove';
        submitBtn.textContent = 'Remove Stock';
        document.getElementById('stockOutBtn').classList.add('active');
        
        // Make product name editable for Stock Out too
        productNameInput.removeAttribute('readonly');
        productNameInput.value = '';
        productNameInput.placeholder = 'Enter product name';
        statusInput.value = 'Enter product name first';
    }
}

function adjustQuantity(delta) {
    const input = document.getElementById('stockQuantity');
    const newValue = parseInt(input.value) + delta;
    if (newValue >= 1) {
        input.value = newValue;
        
        // Update status preview for both Stock In and Stock Out
        if (currentStockType === 'in') {
            updateStockInStatus();
        } else {
            updateStockOutStatus();
        }
    }
}

function updateStockInStatus() {
    const quantity = parseInt(document.getElementById('stockQuantity').value);
    const statusInput = document.getElementById('stockStatus');
    const productName = document.getElementById('stockProductName').value.trim();
    
    if (!productName) {
        statusInput.value = 'Enter product name first';
        return;
    }
    
    // Check if product exists
    const existingRow = findProductRow(productName);
    
    if (existingRow) {
        const currentQty = parseInt(existingRow.cells[2].textContent);
        const newQty = currentQty + quantity;
        const status = getStatusText(newQty);
        statusInput.value = `Current: ${currentQty} → New: ${newQty} (${status})`;
    } else {
        const status = getStatusText(quantity);
        statusInput.value = `New Product - Will be ${status}`;
    }
}

function updateStockOutStatus() {
    const quantity = parseInt(document.getElementById('stockQuantity').value);
    const statusInput = document.getElementById('stockStatus');
    const productName = document.getElementById('stockProductName').value.trim();
    
    if (!productName) {
        statusInput.value = 'Enter product name first';
        return;
    }
    
    // Check if product exists
    const existingRow = findProductRow(productName);
    
    if (existingRow) {
        const currentQty = parseInt(existingRow.cells[2].textContent);
        const newQty = currentQty - quantity;
        
        if (newQty < 0) {
            statusInput.value = `⚠️ Insufficient stock! (Available: ${currentQty})`;
        } else {
            const status = getStatusText(newQty);
            statusInput.value = `Current: ${currentQty} → New: ${newQty} (${status})`;
        }
    } else {
        statusInput.value = `⚠️ Product not found in inventory`;
    }
}

function getStatusText(quantity) {
    if (quantity > 50) return 'High';
    if (quantity > 20) return 'Medium';
    return 'Low';
}

function findProductRow(productName) {
    const rows = document.querySelectorAll('#inventoryTableBody tr');
    for (let row of rows) {
        if (row.cells[0].textContent.trim().toLowerCase() === productName.toLowerCase()) {
            return row;
        }
    }
    return null;
}

// Add event listener to product name input for Stock In and Stock Out
document.addEventListener('DOMContentLoaded', function() {
    const productNameInput = document.getElementById('stockProductName');
    if (productNameInput) {
        productNameInput.addEventListener('input', function() {
            if (currentStockType === 'in') {
                updateStockInStatus();
            } else if (currentStockType === 'out') {
                updateStockOutStatus();
            }
        });
    }
    
    const quantityInput = document.getElementById('stockQuantity');
    if (quantityInput) {
        quantityInput.addEventListener('input', function() {
            if (currentStockType === 'in') {
                updateStockInStatus();
            } else if (currentStockType === 'out') {
                updateStockOutStatus();
            }
        });
    }
});

function processStock(e) {
    e.preventDefault();
    
    const quantity = parseInt(document.getElementById('stockQuantity').value);
    const note = document.getElementById('stockNote').value;
    const productName = document.getElementById('stockProductName').value.trim();
    
    if (!productName) {
        alert('Please enter a product name!');
        return;
    }
    
    if(currentStockType === 'out') {
        // Find the product row
        const productRow = findProductRow(productName);
        
        if (!productRow) {
            alert(`Product "${productName}" not found in inventory!`);
            return;
        }
        
        const cells = productRow.cells;
        const currentQty = parseInt(cells[2].textContent);
        const newQty = currentQty - quantity;
        
        if(newQty < 0) {
            alert(`Cannot remove more items than available!\nAvailable: ${currentQty} pcs\nRequested: ${quantity} pcs`);
            return;
        }
        
        // Update quantity
        cells[2].textContent = newQty;
        
        // Update total price
        const unitPrice = parseFloat(cells[3].textContent.replace('₱', ''));
        cells[4].textContent = `₱${newQty * unitPrice}`;
        
        // Update status
        const status = getStatusText(newQty);
        const statusClass = newQty > 50 ? 'status-high' : newQty > 20 ? 'status-medium' : 'status-low';
        cells[6].innerHTML = `<span class="status-badge ${statusClass}">${status}</span>`;
        
        // Record transaction
        recordTransaction(productName, 'Stock Out', quantity, note);
        
        alert(`Successfully removed ${quantity} pcs of ${productName}!`);
        
    } else if(currentStockType === 'in') {
        // Check if product already exists
        const existingRow = findProductRow(productName);
        
        if (existingRow) {
            // Update existing product
            const cells = existingRow.cells;
            const currentQty = parseInt(cells[2].textContent);
            const newQty = currentQty + quantity;
            
            cells[2].textContent = newQty;
            
            // Update total price
            const unitPrice = parseFloat(cells[3].textContent.replace('₱', ''));
            cells[4].textContent = `₱${newQty * unitPrice}`;
            
            // Update status
            const status = getStatusText(newQty);
            const statusClass = newQty > 50 ? 'status-high' : newQty > 20 ? 'status-medium' : 'status-low';
            cells[6].innerHTML = `<span class="status-badge ${statusClass}">${status}</span>`;
            
            alert(`Successfully added ${quantity} pcs to ${productName}!`);
        } else {
            // Create new product (simplified - in real app you'd need category, price, etc.)
            alert(`Product "${productName}" doesn't exist yet. In a full implementation, you would add category and price fields to create a new product.`);
            
            // Optionally, you could add a new row here with default values
            // addNewProductRow(productName, quantity);
        }
        
        // Record transaction
        recordTransaction(productName, 'Stock In', quantity, note);
    }
    
    closeModal('stockModal');
}

function editInventoryProduct(btn) {
    const row = btn.closest('tr');
    const cells = row.cells;
    
    currentEditRow = row;
    
    document.getElementById('editProductName').value = cells[0].textContent;
    document.getElementById('editProductCategory').value = cells[1].textContent;
    document.getElementById('editProductQuantity').value = cells[2].textContent;
    document.getElementById('editProductPrice').value = cells[3].textContent.replace('₱', '');
    document.getElementById('editProductUnit').value = cells[5].textContent;
    
    document.getElementById('editProductModal').classList.add('active');
}

function updateInventoryProduct(e) {
    e.preventDefault();
    
    if(!currentEditRow) return;
    
    const name = document.getElementById('editProductName').value;
    const category = document.getElementById('editProductCategory').value;
    const quantity = document.getElementById('editProductQuantity').value;
    const unit = document.getElementById('editProductUnit').value;
    const price = document.getElementById('editProductPrice').value;
    
    const totalPrice = quantity * price;
    const status = getStatusText(quantity);
    const statusClass = quantity > 50 ? 'status-high' : quantity > 20 ? 'status-medium' : 'status-low';
    
    const cells = currentEditRow.cells;
    
    cells[0].textContent = name;
    cells[1].textContent = category;
    cells[2].textContent = quantity;
    cells[3].textContent = `₱${price}`;
    cells[4].textContent = `₱${totalPrice}`;
    cells[5].textContent = unit;
    cells[6].innerHTML = `<span class="status-badge ${statusClass}">${status}</span>`;
    
    closeModal('editProductModal');
    alert('Product updated successfully!');
}

function viewInventoryProduct(btn) {
    const row = btn.closest('tr');
    const cells = row.cells;
    
    const details = `
        <div class="detail-row">
            <span class="detail-label">Product Name:</span>
            <span>${cells[0].textContent}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Category:</span>
            <span>${cells[1].textContent}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Quantity:</span>
            <span>${cells[2].textContent}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Unit Price:</span>
            <span>${cells[3].textContent}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Total Price:</span>
            <span>${cells[4].textContent}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Unit:</span>
            <span>${cells[5].textContent}</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Status:</span>
            <span>${cells[6].textContent}</span>
        </div>
    `;
    
    document.getElementById('productDetails').innerHTML = details;
    document.getElementById('viewProductModal').classList.add('active');
}

function deleteInventoryProduct(btn) {
    if(confirm('Are you sure you want to delete this product?')) {
        const row = btn.closest('tr');
        row.remove();
        alert('Product deleted successfully!');
    }
}

function recordTransaction(product, type, quantity, note) {
    // This would typically save to transaction history
    console.log('Transaction recorded:', {product, type, quantity, note});
}