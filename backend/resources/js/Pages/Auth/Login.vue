<template>
    <Head title="Sign In — SmartStock" />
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

            <!-- Elevated Authentication Card -->
            <div class="auth-card">
                <div class="auth-card-header">
                    <h2 class="auth-title">Welcome Back</h2>
                    <p class="auth-subtitle">Sign in to access your inventory dashboard</p>
                </div>

                <!-- Flash / Success Alert -->
                <div v-if="$page.props.flash?.success" class="alert alert-success">
                    <Icon name="check-circle-2" :size="18" class="alert-icon" />
                    <div class="alert-text">{{ $page.props.flash?.success }}</div>
                </div>

                <!-- Error Alert -->
                <div v-if="$page.props.errors && Object.keys($page.props.errors).length > 0" class="alert alert-danger">
                    <Icon name="alert-triangle" :size="18" class="alert-icon" />
                    <div class="alert-text">
                        <div v-for="(error, key) in $page.props.errors" :key="key">{{ error }}</div>
                    </div>
                </div>

                <!-- Login Form -->
                <form @submit.prevent="submit" class="auth-form">
                    <div class="form-field">
                        <label class="field-label" for="email">Email Address</label>
                        <div class="input-container">
                            <span class="field-icon">
                                <Icon name="mail" :size="18" />
                            </span>
                            <input 
                                id="email"
                                type="email" 
                                name="email" 
                                placeholder="admin@smart.stock" 
                                v-model="form.email" 
                                required
                                autocomplete="email"
                                class="text-input"
                            >
                        </div>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="password">Password</label>
                        <div class="input-container">
                            <span class="field-icon">
                                <Icon name="lock" :size="18" />
                            </span>
                            <input 
                                id="password"
                                :type="showPassword ? 'text' : 'password'" 
                                name="password" 
                                placeholder="••••••••" 
                                v-model="form.password" 
                                required
                                autocomplete="current-password"
                                class="text-input"
                            >
                            <button 
                                type="button" 
                                class="password-toggle"
                                @click="showPassword = !showPassword"
                                tabindex="-1"
                                :aria-label="showPassword ? 'Hide password' : 'Show password'"
                            >
                                <Icon :name="showPassword ? 'eye-off' : 'eye'" :size="18" />
                            </button>
                        </div>
                    </div>

                    <div class="form-options">
                        <label class="remember-checkbox">
                            <input type="checkbox" v-model="form.remember" />
                            <span class="checkbox-custom"></span>
                            <span class="remember-text">Remember me on this device</span>
                        </label>
                    </div>

                    <button 
                        type="submit" 
                        class="submit-button" 
                        :disabled="form.processing"
                    >
                        <span v-if="!form.processing" class="btn-text">Sign In to Dashboard</span>
                        <span v-else class="btn-loading">
                            <span class="spinner-circle"></span>
                            <span>Authenticating...</span>
                        </span>
                    </button>

                    <div class="forgot-password-wrap">
                        <Link 
                            href="/forgot-password" 
                            class="forgot-link"
                        >
                            Forgot password?
                        </Link>
                    </div>
                </form>

                <!-- Security Badge -->
                <div class="auth-card-footer">
                    <div class="security-indicator">
                        <Icon name="shield-check" :size="15" />
                        <span>Protected by 256-bit Secure Encryption</span>
                    </div>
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
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import Icon from '@Components/UI/Icon.vue';

export default {
    components: {
        Head,
        Link,
        Icon,
    },
    setup() {
        const showPassword = ref(false);
        const form = useForm({
            email: '',
            password: '',
            remember: false,
        });

        function submit() {
            form.post('/login', {
                onFinish: () => {
                    form.password = '';
                }
            });
        }

        return {
            form,
            submit,
            showPassword,
        };
    },
};
</script>

<style scoped>
/* Base Page Container: Unified Full-Screen Radiant Emerald Background */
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

/* Ambient Radial Glow Lighting */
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

/* Main Centered Container */
.login-wrapper {
    width: 100%;
    max-width: 450px;
    display: flex;
    flex-direction: column;
    align-items: center;
    position: relative;
    z-index: 10;
}

/* Header Brand Styling */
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

/* Elevated Auth Card */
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
    margin-bottom: 26px;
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

/* Alerts */
.alert {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 16px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 13px;
    line-height: 1.4;
    animation: fadeIn 0.25s ease-in-out;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(-6px); }
    to { opacity: 1; transform: translateY(0); }
}

.alert-success {
    background-color: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #166534;
}

.alert-danger {
    background-color: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
}

.alert-icon {
    flex-shrink: 0;
    margin-top: 1px;
}

.alert-text {
    flex: 1;
}

/* Form Controls */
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

.label-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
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
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.02);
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

.password-toggle {
    background: none;
    border: none;
    padding: 10px 14px;
    color: #94a3b8;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: color 0.15s ease;
}

.password-toggle:hover {
    color: #334155;
}

.form-options {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: -2px;
}

.remember-checkbox {
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    user-select: none;
}

.remember-checkbox input {
    position: absolute;
    opacity: 0;
    cursor: pointer;
    height: 0;
    width: 0;
}

.checkbox-custom {
    width: 17px;
    height: 17px;
    border: 1.5px solid #cbd5e1;
    border-radius: 5px;
    background: #ffffff;
    display: inline-block;
    position: relative;
    transition: all 0.2s ease;
}

.remember-checkbox input:checked ~ .checkbox-custom {
    background-color: #2d7a52;
    border-color: #2d7a52;
}

.remember-checkbox input:checked ~ .checkbox-custom::after {
    content: '';
    position: absolute;
    left: 5px;
    top: 2px;
    width: 4px;
    height: 8px;
    border: solid white;
    border-width: 0 2px 2px 0;
    transform: rotate(45deg);
}

.remember-text {
    font-size: 13px;
    color: #475569;
    font-weight: 500;
}

.forgot-password-wrap {
    text-align: center;
    margin-top: 2px;
}

.forgot-link {
    font-size: 13px;
    color: #2d7a52;
    font-weight: 600;
    text-decoration: none;
    transition: color 0.15s ease;
}

.forgot-link:hover {
    color: #1e593e;
    text-decoration: underline;
}

/* Submit Button */
.submit-button {
    width: 100%;
    margin-top: 6px;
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

.submit-button:active:not(:disabled) {
    transform: translateY(0);
    box-shadow: 0 2px 6px rgba(45, 122, 82, 0.25);
}

.submit-button:disabled {
    opacity: 0.7;
    cursor: not-allowed;
    transform: none;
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

/* Card Footer */
.auth-card-footer {
    margin-top: 24px;
    padding-top: 18px;
    border-top: 1px solid #f1f5f9;
    text-align: center;
}

.security-indicator {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    color: #64748b;
    font-weight: 500;
}

.page-footer {
    margin-top: 24px;
    text-align: center;
    font-size: 12.5px;
    color: rgba(255, 255, 255, 0.9);
    font-weight: 450;
    text-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
}

/* Responsive */
@media (max-width: 480px) {
    .login-page {
        padding: 24px 16px;
    }

    .auth-card {
        padding: 30px 22px;
        border-radius: 18px;
    }

    .brand-name {
        font-size: 26px;
    }
}
</style>

