// Check authentication on page load
checkAuth();

function filterTransactions() {
    const searchTerm = document.getElementById('transactionSearch').value.toLowerCase();
    const filterType = document.getElementById('transactionFilter').value;
    const filterDate = document.getElementById('transactionDate').value;
    
    const tbody = document.getElementById('transactionTableBody');
    const rows = tbody.querySelectorAll('tr');
    
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        const dateCell = row.cells[0].textContent;
        
        const matchesSearch = text.includes(searchTerm);
        const matchesFilter = filterType === 'All Types' || text.includes(filterType.toLowerCase());
        
        let matchesDate = true;
        if(filterDate) {
            const rowDate = dateCell.split(' ')[0];
            matchesDate = rowDate === filterDate;
        }
        
        if(matchesSearch && matchesFilter && matchesDate) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

function exportTransactions() {
    const tbody = document.getElementById('transactionTableBody');
    const rows = tbody.querySelectorAll('tr');
    
    let csvContent = 'Date & Time,Product,Type,Quantity,User,Notes\n';
    
    rows.forEach(row => {
        if(row.style.display !== 'none') {
            const cells = row.cells;
            const type = cells[2].textContent.trim();
            const rowData = [
                cells[0].textContent,
                cells[1].textContent,
                type,
                cells[3].textContent,
                cells[4].textContent,
                cells[5].textContent
            ];
            csvContent += rowData.join(',') + '\n';
        }
    });
    
    // Create download link
    const blob = new Blob([csvContent], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `transactions_${new Date().toISOString().split('T')[0]}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    window.URL.revokeObjectURL(url);
    
    alert('Transactions exported successfully!');
}