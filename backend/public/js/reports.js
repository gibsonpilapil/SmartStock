// Check authentication on page load
checkAuth();

function updateChart() {
    const period = document.getElementById('reportPeriod').value;
    alert(`Chart updated to show ${period} product sales data`);
    // In a real application, this would fetch new data and redraw the chart
}

function exportReport() {
    const period = document.getElementById('reportPeriod').value;
    
    let csvContent = 'Most Sales Product Report - ' + period + '\n\n';
    csvContent += 'Top Selling Products by Units Sold\n';
    csvContent += 'Rank,Product Name,Category,Units Sold,Revenue\n';
    csvContent += '1,Coke,Softdrinks,450 pcs,₱9000\n';
    csvContent += '2,Sprite,Softdrinks,380 pcs,₱7600\n';
    csvContent += '3,Royal,Softdrinks,320 pcs,₱6400\n';
    csvContent += '4,NESCAFE 3-in-1,Coffee,250 pcs,₱2000\n';
    csvContent += '5,Noodles,Instant,200 pcs,₱3000\n';
    csvContent += '\nTotal Units Sold: 1600 pcs\n';
    csvContent += 'Total Revenue: ₱28000\n';
    
    // Create download link
    const blob = new Blob([csvContent], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `most_sales_product_${new Date().toISOString().split('T')[0]}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    window.URL.revokeObjectURL(url);
    
    alert('Product sales report exported successfully!');
}