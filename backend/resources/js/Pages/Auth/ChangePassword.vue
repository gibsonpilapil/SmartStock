<template>
    <Head title="Change Password — SmartStock" />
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

            <!-- Elevated Password Change Card -->
            <div class="auth-card">
                <div class="auth-card-header">
                    <h2 class="auth-title">Password Change Required</h2>
                    <p class="auth-subtitle">Please set a new secure password before proceeding</p>
                </div>

                <div class="notice-box">
                    <Icon name="shield-alert" :size="20" class="notice-icon" />
                    <p class="notice-text">
                        Your password was recently reset by a System Administrator. To ensure account security, you must create a new password before continuing.
                    </p>
                </div>

                <!-- Error Alert -->
                <div v-if="$page.props.errors && Object.keys($page.props.errors).length > 0" class="alert alert-danger">
                    <Icon name="alert-triangle" :size="18" class="alert-icon" />
                    <div class="alert-text">
                        <div v-for="(error, key) in $page.props.errors" :key="key">{{ error }}</div>
                    </div>
                </div>

                <form @submit.prevent="submit" class="auth-form">
                    <div class="form-field">
                        <label class="field-label" for="current_password">Current / Temporary Password</label>
                        <div class="input-container">
                            <span class="field-icon">
                                <Icon name="lock" :size="18" />
                            </span>
                            <input
                                id="current_password"
                                type="password"
                                v-model="form.current_password"
                                required
                                placeholder="Enter current or temporary password"
                                class="text-input"
                            >
                        </div>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="password">New Password</label>
                        <div class="input-container">
                            <span class="field-icon">
                                <Icon name="key" :size="18" />
                            </span>
                            <input
                                id="password"
                                type="password"
                                v-model="form.password"
                                required
                                minlength="8"
                                placeholder="At least 8 characters (not 'password')"
                                class="text-input"
                            >
                        </div>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="password_confirmation">Confirm New Password</label>
                        <div class="input-container">
                            <span class="field-icon">
                                <Icon name="check" :size="18" />
                            </span>
                            <input
                                id="password_confirmation"
                                type="password"
                                v-model="form.password_confirmation"
                                required
                                minlength="8"
                                placeholder="Confirm new password"
                                class="text-input"
                            >
                        </div>
                    </div>

                    <button type="submit" class="submit-button" :disabled="form.processing">
                        <span v-if="!form.processing" class="btn-text">Update Password & Continue</span>
                        <span v-else class="btn-loading">
                            <span class="spinner-circle"></span>
                            <span>Saving...</span>
                        </span>
                    </button>
                </form>

                <div class="form-footer">
                    <Link href="/logout" method="post" as="button" class="logout-link">
                        Sign Out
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
import { Head, Link, useForm } from '@inertiajs/vue3';
import Icon from '@Components/UI/Icon.vue';

export default {
    components: {
        Head,
        Link,
        Icon,
    },
    props: {
        user: Object,
    },
    setup() {
        const form = useForm({
            current_password: '',
            password: '',
            password_confirmation: '',
        });

        function submit() {
            form.put('/change-password', {
                onSuccess: () => {
                    form.reset();
                },
                onFinish: () => {
                    form.reset('password', 'password_confirmation', 'current_password');
                },
            });
        }

        return {
            form,
            submit,
        };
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
    position: relative;
    z-index: 10;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.brand-header {
    text-align: center;
    margin-bottom: 24px;
}

.logo-box {
    position: relative;
    display: inline-flex;
    margin-bottom: 12px;
}

.logo-glow {
    position: absolute;
    inset: -6px;
    background: radial-gradient(circle, rgba(255, 255, 255, 0.8) 0%, transparent 70%);
    border-radius: 20px;
    filter: blur(8px);
}

.logo-icon-wrap {
    position: relative;
    width: 54px;
    height: 54px;
    background: #ffffff;
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.15), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
}

.brand-logo-img {
    width: 34px;
    height: 34px;
    object-fit: contain;
}

.brand-name {
    font-size: 24px;
    font-weight: 800;
    color: #ffffff;
    letter-spacing: 2px;
    margin: 0 0 4px 0;
    text-shadow: 0 2px 4px rgba(0, 0, 0, 0.15);
}

.brand-tagline {
    font-size: 13px;
    color: #f0fdf4;
    font-weight: 500;
    margin: 0;
    letter-spacing: 0.3px;
    opacity: 0.9;
}

.auth-card {
    width: 100%;
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border: 1px solid rgba(255, 255, 255, 0.8);
    border-radius: 24px;
    padding: 32px;
    box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.12), 0 0 0 1px rgba(255, 255, 255, 0.5) inset;
}

.auth-card-header {
    text-align: center;
    margin-bottom: 20px;
}

.auth-title {
    font-size: 20px;
    font-weight: 700;
    color: #0f172a;
    margin: 0 0 6px 0;
}

.auth-subtitle {
    font-size: 13px;
    color: #64748b;
    margin: 0;
}

.notice-box {
    display: flex;
    gap: 12px;
    background: #fffbeb;
    border: 1px solid #fde68a;
    border-radius: 12px;
    padding: 12px 14px;
    margin-bottom: 20px;
    color: #92400e;
}

.notice-icon {
    flex-shrink: 0;
    margin-top: 2px;
}

.notice-text {
    font-size: 13px;
    line-height: 1.5;
    margin: 0;
}

.alert {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 14px;
    border-radius: 12px;
    font-size: 13px;
    margin-bottom: 18px;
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

.auth-form {
    display: flex;
    flex-direction: column;
    gap: 16px;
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
    border-color: #10b981;
    background: #ffffff;
    box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.12);
}

.field-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 42px;
    color: #94a3b8;
}

.text-input {
    flex: 1;
    border: none;
    background: transparent;
    padding: 12px 14px 12px 0;
    font-size: 14px;
    color: #0f172a;
    outline: none;
}

.submit-button {
    margin-top: 8px;
    width: 100%;
    padding: 13px;
    border-radius: 12px;
    border: none;
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: #ffffff;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25);
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    justify-content: center;
}

.submit-button:hover:not(:disabled) {
    background: linear-gradient(135deg, #059669 0%, #047857 100%);
    box-shadow: 0 6px 16px rgba(16, 185, 129, 0.35);
    transform: translateY(-1px);
}

.submit-button:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.btn-loading {
    display: flex;
    align-items: center;
    gap: 8px;
}

.spinner-circle {
    width: 16px;
    height: 16px;
    border: 2px solid rgba(255, 255, 255, 0.3);
    border-top-color: #ffffff;
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

.form-footer {
    margin-top: 20px;
    text-align: center;
}

.logout-link {
    background: none;
    border: none;
    color: #64748b;
    font-size: 13px;
    cursor: pointer;
    text-decoration: underline;
}

.logout-link:hover {
    color: #0f172a;
}

.page-footer {
    margin-top: 24px;
    text-align: center;
    font-size: 12px;
    color: #ffffff;
    opacity: 0.85;
}
</style>
