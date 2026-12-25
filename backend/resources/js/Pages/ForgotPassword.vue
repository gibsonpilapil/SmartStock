<template>
    <Head title="Reset Password — SmartStock" />
    <div class="login-page">
        <!-- Ambient Radial Background Lighting Orbs -->
        <div class="ambient-glow glow-1"></div>
        <div class="ambient-glow glow-2"></div>
        <div class="ambient-glow glow-3"></div>

        <div class="login-wrapper">
            <!-- Centered Brand Identity -->
            <div class="brand-header">
                <div class="logo-box">
                    <div class="logo-glow"></div>
                    <div class="logo-icon-wrap">
                        <img src="/images/logo.png" alt="SmartStock Logo" class="brand-logo-img" />
                    </div>
                </div>
                <h1 class="brand-name">SMARTSTOCK</h1>
                <p class="brand-tagline">Cloud Inventory & Sales Management System</p>
            </div>

            <!-- Elevated Reset Card -->
            <div class="auth-card">
                <div class="auth-card-header">
                    <h2 class="auth-title">Password Recovery</h2>
                    <p class="auth-subtitle">Admin-assisted recovery process</p>
                </div>

                <div class="recovery-box">
                    <div class="recovery-badge">
                        <Icon name="shield-check" :size="24" />
                        <span>Admin Verification Required</span>
                    </div>

                    <p class="recovery-text">
                        Automated password reset via email or SMS is disabled for security.
                    </p>

                    <div class="steps-card">
                        <h4 class="steps-title">To recover your account:</h4>
                        <ol class="steps-list">
                            <li>Contact your system <strong>Administrator</strong> directly.</li>
                            <li>Provide your account email and verify your identity.</li>
                            <li>The Administrator will issue a secure temporary password.</li>
                            <li>Log in and you will be immediately prompted to set your new personal password.</li>
                        </ol>
                    </div>
                </div>

                <div class="form-footer">
                    <Link href="/login" class="back-link">
                        ← Back to Sign In
                    </Link>
                </div>
            </div>

            <!-- Page Footer -->
            <div class="page-footer">
                <span>© 2026 SmartStock System • Inventory Management Platform</span>
            </div>
        </div>
    </div>
</template>

<script>
import { Head, Link } from '@inertiajs/vue3';
import Icon from '@Components/UI/Icon.vue';

export default {
    components: {
        Head,
        Link,
        Icon,
    },
};
</script>

<style scoped>
.login-page {
    min-height: 100vh;
    width: 100%;
    background: linear-gradient(135deg, #1e6642 0%, #2e8b5d 28%, #46ac79 60%, #68c898 86%, #8ce4b5 100%);
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
    color: #0f172a;
    overflow: hidden;
}

.ambient-glow {
    position: absolute;
    border-radius: 50%;
    pointer-events: none;
}

.glow-1 {
    width: 650px;
    height: 650px;
    top: -150px;
    left: -100px;
    background: radial-gradient(circle, rgba(255, 255, 255, 0.4) 0%, transparent 65%);
}

.glow-2 {
    width: 550px;
    height: 550px;
    bottom: -120px;
    right: -100px;
    background: radial-gradient(circle, rgba(209, 250, 229, 0.45) 0%, transparent 65%);
}

.glow-3 {
    width: 450px;
    height: 450px;
    top: 50%;
    left: 80%;
    transform: translateY(-50%);
    background: radial-gradient(circle, rgba(167, 243, 208, 0.3) 0%, transparent 65%);
}

.login-wrapper {
    width: 100%;
    max-width: 450px;
    display: flex;
    flex-direction: column;
    align-items: center;
    position: relative;
    z-index: 10;
}

.brand-header {
    text-align: center;
    margin-bottom: 24px;
}

.logo-box {
    position: relative;
    display: inline-block;
    margin-bottom: 12px;
}

.logo-glow {
    position: absolute;
    inset: -10px;
    background: #a7f3d0;
    filter: blur(28px);
    opacity: 0.65;
    border-radius: 24px;
}

.logo-icon-wrap {
    position: relative;
    z-index: 2;
}

.brand-logo-img {
    width: 72px;
    height: 72px;
    object-fit: contain;
    filter: drop-shadow(0 6px 16px rgba(0, 0, 0, 0.16));
}

.brand-icon-svg {
    width: 60px;
    height: 60px;
    filter: drop-shadow(0 6px 16px rgba(0, 0, 0, 0.12));
}

.brand-name {
    font-size: 30px;
    font-weight: 800;
    letter-spacing: 3px;
    color: #ffffff;
    margin: 0 0 6px 0;
    text-shadow: 0 2px 8px rgba(0, 0, 0, 0.12);
}

.brand-tagline {
    font-size: 14px;
    color: #f0fdf4;
    font-weight: 450;
    margin: 0;
    text-shadow: 0 1px 4px rgba(0, 0, 0, 0.1);
}

.auth-card {
    width: 100%;
    background: #ffffff;
    border-radius: 22px;
    padding: 38px 34px;
    border: 1px solid rgba(255, 255, 255, 0.85);
    box-shadow: 
        0 10px 20px -3px rgba(16, 54, 34, 0.1),
        0 25px 50px -12px rgba(16, 54, 34, 0.22);
}

.auth-card-header {
    margin-bottom: 24px;
    text-align: center;
}

.auth-title {
    font-size: 22px;
    font-weight: 800;
    color: #0f172a;
    letter-spacing: -0.4px;
    margin: 0 0 6px 0;
}

.auth-subtitle {
    font-size: 13.5px;
    color: #64748b;
    margin: 0;
    line-height: 1.4;
}

.alert {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 16px;
    border-radius: 12px;
    margin-bottom: 20px;
    font-size: 13px;
    line-height: 1.5;
}

.alert-success {
    background-color: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #166534;
}

.recovery-box {
    display: flex;
    flex-direction: column;
    gap: 16px;
    margin-bottom: 20px;
}

.recovery-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    border-radius: 9999px;
    color: #065f46;
    font-size: 13px;
    font-weight: 600;
}

.recovery-text {
    font-size: 14px;
    color: #475569;
    line-height: 1.5;
    margin: 0;
}

.steps-card {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 16px;
    text-align: left;
}

.steps-title {
    font-size: 13px;
    font-weight: 700;
    color: #1e293b;
    margin: 0 0 10px 0;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.steps-list {
    margin: 0;
    padding-left: 20px;
    font-size: 13.5px;
    color: #334155;
    line-height: 1.6;
}

.steps-list li {
    margin-bottom: 6px;
}

.steps-list li:last-child {
    margin-bottom: 0;
}

.alert-icon {
    flex-shrink: 0;
    margin-top: 1px;
}

.alert-text {
    flex: 1;
}

.auth-form {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.form-field {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.field-label {
    font-size: 13px;
    font-weight: 600;
    color: #334155;
    letter-spacing: 0.1px;
}

.input-container {
    position: relative;
    display: flex;
    align-items: center;
    background: #f8fafc;
    border: 1.5px solid #e2e8f0;
    border-radius: 12px;
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}

.input-container:hover {
    border-color: #cbd5e1;
}

.input-container:focus-within {
    background: #ffffff;
    border-color: #2d7a52;
    box-shadow: 0 0 0 3.5px rgba(45, 122, 82, 0.14);
}

.field-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    padding-left: 14px;
    color: #94a3b8;
}

.text-input {
    flex: 1;
    border: none;
    background: transparent;
    padding: 12px 14px;
    font-size: 14px;
    color: #0f172a;
    outline: none;
}

.text-input::placeholder {
    color: #94a3b8;
}

.submit-button {
    width: 100%;
    margin-top: 4px;
    background: linear-gradient(135deg, #2d7a52 0%, #3ca870 100%);
    color: #ffffff;
    border: none;
    border-radius: 12px;
    padding: 13px 20px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    box-shadow: 0 4px 14px rgba(45, 122, 82, 0.28);
    display: flex;
    align-items: center;
    justify-content: center;
}

.submit-button:hover:not(:disabled) {
    background: linear-gradient(135deg, #256b47 0%, #349663 100%);
    box-shadow: 0 6px 18px rgba(45, 122, 82, 0.38);
    transform: translateY(-1px);
}

.submit-button:disabled {
    opacity: 0.7;
    cursor: not-allowed;
}

.btn-loading {
    display: flex;
    align-items: center;
    gap: 10px;
}

.spinner-circle {
    width: 16px;
    height: 16px;
    border: 2px solid rgba(255, 255, 255, 0.35);
    border-top-color: #ffffff;
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

.form-footer {
    margin-top: 22px;
    text-align: center;
}

.back-link {
    color: #2d7a52;
    text-decoration: none;
    font-size: 13.5px;
    font-weight: 600;
    transition: color 0.15s ease;
}

.back-link:hover {
    color: #1e593e;
    text-decoration: underline;
}

.page-footer {
    margin-top: 24px;
    text-align: center;
    font-size: 12.5px;
    color: rgba(255, 255, 255, 0.9);
    font-weight: 450;
    text-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
}

@media (max-width: 480px) {
    .login-page {
        padding: 24px 16px;
    }
    .auth-card {
        padding: 30px 22px;
    }
}
</style>