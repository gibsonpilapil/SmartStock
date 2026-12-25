function login() {
    const username = document.getElementById('username').value;
    const password = document.getElementById('password').value;
    
    if(username && password) {
        // Store login state
        sessionStorage.setItem('isLoggedIn', 'true');
        sessionStorage.setItem('username', username);
        
        // Redirect to dashboard
        window.location.href = 'dashboard.html';
    } else {
        alert('Please enter username and password');
    }
}

function goToForgotPassword() {
    window.location.href = 'forgot-password.html';
}

// Handle Enter key for login
document.getElementById('password').addEventListener('keypress', function(e) {
    if(e.key === 'Enter') {
        login();
    }
});