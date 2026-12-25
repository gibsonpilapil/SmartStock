function backToLogin() {
    const phoneNumber = document.getElementById('phoneNumber').value;
    const verifyCode = document.getElementById('verifyCode').value;
    
    if(phoneNumber && verifyCode) {
        alert('Password reset link sent to your phone');
        window.location.href = 'login.html';
    } else {
        alert('Please enter phone number and verification code');
    }
}