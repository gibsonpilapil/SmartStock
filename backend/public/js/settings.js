// Check authentication on page load
checkAuth();

// Load user settings on page load
window.addEventListener('DOMContentLoaded', function() {
    loadUserSettings();
});

function loadUserSettings() {
    // In a real application, this would fetch from a database
    const username = sessionStorage.getItem('username') || 'admin@ssct.edu.ph';
    
    // Update profile display
    document.getElementById('profileName').textContent = 'Admin User';
    document.getElementById('profileEmail').textContent = username;
    document.getElementById('profileRole').textContent = 'Admin';
    document.getElementById('profileContact').textContent = '+639-123-4567';
}

function saveSettings() {
    const name = document.getElementById('settingsName').value;
    const email = document.getElementById('settingsEmail').value;
    const phone = document.getElementById('settingsPhone').value;
    const currentPassword = document.getElementById('currentPassword').value;
    const newPassword = document.getElementById('settingsPassword').value;
    const confirmPassword = document.getElementById('confirmPassword').value;
    
    // Validate required fields
    if(!name || !email || !phone) {
        alert('Please fill in all required fields');
        return;
    }
    
    // Validate password if changing
    if(newPassword) {
        if(!currentPassword) {
            alert('Please enter your current password to change it');
            return;
        }
        
        if(newPassword !== confirmPassword) {
            alert('New passwords do not match');
            return;
        }
        
        if(newPassword.length < 6) {
            alert('Password must be at least 6 characters long');
            return;
        }
    }
    
    // Update profile display
    document.getElementById('profileName').textContent = name;
    document.getElementById('profileEmail').textContent = email;
    document.getElementById('profileContact').textContent = phone;
    
    // Show success message
    const msg = document.getElementById('settingsSuccessMessage');
    msg.classList.add('active');
    
    setTimeout(() => {
        msg.classList.remove('active');
    }, 3000);
    
    // Clear password fields
    document.getElementById('currentPassword').value = '';
    document.getElementById('settingsPassword').value = '';
    document.getElementById('confirmPassword').value = '';
}

function savePreferences() {
    const language = document.getElementById('systemLanguage').value;
    const timezone = document.getElementById('systemTimezone').value;
    const emailNotifications = document.getElementById('emailNotifications').checked;
    const lowStockAlerts = document.getElementById('lowStockAlerts').checked;
    
    // In a real application, this would save to a database
    console.log('Preferences saved:', {
        language,
        timezone,
        emailNotifications,
        lowStockAlerts
    });
    
    alert('Preferences saved successfully!');
}

function uploadProfilePicture() {
    // Create a file input element
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/*';
    
    input.onchange = function(e) {
        const file = e.target.files[0];
        if(file) {
            // In a real application, this would upload the file to a server
            alert('Profile picture updated! (This is a demo - no actual upload performed)');
        }
    };
    
    input.click();
}