# 📦 SmartStock: Mobile-Based Cloud Inventory and Sales Management System

> **Capstone Project**: *SmartStock: A Mobile-Based Cloud Inventory and Sales Management System with Smart Product Detection, Expiry Monitoring, and Push Notifications*  
> **Institution**: College of Computing & Information Sciences, Surigao del Norte State University (SNSU)  
> **Authors**: Gibson D. Pilapil Jr. & Patrick Mantilla  

A comprehensive cloud-connected inventory, Point of Sale (POS), and sales monitoring system designed for retail stores and Sustainable Livelihood Program (SLP) associations. Built with **Laravel 11**, **Vue 3 (Inertia.js)**, **TiDB Cloud Serverless MySQL**, and a cross-platform **React Native (Expo)** mobile application featuring live camera barcode scanning, expiration date monitoring, real-time push notifications, and standalone Android APK generation.

---

## 🚀 Live Production Deployment

SmartStock is fully deployed on zero-cost production cloud infrastructure:

| Component | Provider / Tier | Status | Details |
| :--- | :--- | :--- | :--- |
| **Web Console & API** | [Render.com](https://render.com) (Docker) | ✅ **LIVE** | [`https://smartstock-backend-k9z4.onrender.com`](https://smartstock-backend-k9z4.onrender.com) |
| **Cloud Database** | [TiDB Cloud](https://tidbcloud.com) (Serverless MySQL) | ✅ **ACTIVE** | Singapore (`ap-southeast-1`), TLS/SSL enabled |
| **Keep-Alive Bot** | [cron-job.org](https://cron-job.org) | ✅ **ACTIVE** | Pings `/up` every 10 mins (prevents idle cold starts) |
| **Mobile Standalone APK** | Local Gradle (`assembleRelease`) | ✅ **READY** | Automated 1-command build script |

> For complete deployment architecture and migration logs, see [DEPLOYMENT_PLAN.md](DEPLOYMENT_PLAN.md).

---

## 🔐 System Credentials & Access Control

### 1. Default Seeded Accounts
The cloud database comes pre-seeded with primary administrative accounts:

| Role | Email Address | Default Password | Portal Allowed |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin@smart.stock` | `password123` | **Web Console Only** (User audits, settings, full database management) |
| **Manager** | `manager@smart.stock` | `password123` | **Web Console + Mobile App** (Inventory, reports, member provisioning) |

### 2. Operational Roles (Dynamic Provisioning)
Operational accounts (**Cashier**, **Staff**, and **Member**) are **not hardcoded**. Store Managers create and provision them directly via the Web Portal:
1. Log into the Web Portal as **Manager** or **Admin**.
2. Navigate to **SLP Members > Add Member** (`/members/create`).
3. Fill in member details, select their role (`Cashier`, `Staff`, or `Member`), and assign a temporary password.
4. The system automatically creates their linked login credentials for the mobile app.

### 3. Portal Boundaries
- **Web Management Console**: Restricted strictly to **Admin** and **Manager**.
- **Mobile Application**: Restricted to **Manager**, **Cashier**, **Staff**, and **Member** (Admin accounts are blocked on mobile).

---

## 📁 Repository Structure

```text
├── backend/          # Laravel 11 Backend API & Inertia.js Vue 3 Web Application
│   ├── app/          # Controllers, Models, Middleware, and Console Commands
│   ├── database/     # Migrations, Seeders, and Factories
│   ├── docker/       # Production Nginx & Entrypoint configurations
│   ├── resources/    # Inertia.js Vue 3 pages and components
│   └── tests/        # PHPUnit automated feature and unit tests (23 tests)
└── mobile/           # React Native Expo Mobile Application (iOS & Android)
    ├── android/      # Prebuilt native Android Gradle project
    ├── scripts/      # Gradle SDK configuration scripts
    └── src/          # Screens, navigation, contexts, and API client
```

---

## 📱 Mobile App Setup & Testing

### Option A: Test via Expo Go (Fastest - No Build Needed)
The mobile app is pre-configured to communicate with the live cloud backend over HTTPS:
1. Open PowerShell / terminal in `mobile/`:
   ```bash
   cd mobile
   npm install
   npm start
   ```
2. Open the **Expo Go** app on your Android or iOS device.
3. Scan the terminal QR code. The app will launch and connect directly to the live cloud backend (no shared Wi-Fi required).

### Option B: Build Standalone Production Android APK
To compile a native standalone `.apk` directly on your machine:
```powershell
cd C:\capstone\mobile
npm run build:android
```
* **Output APK Location**: `mobile/android/app/build/outputs/apk/release/app-release.apk`
* Transfer this file to any Android device via USB, Google Drive, or Bluetooth to install and run without Expo Go.

### Option C: Local Offline Development
To point the mobile app to a local development machine:
1. Find your IPv4 address using `ipconfig`.
2. Edit `mobile/src/config/api.ts`:
   ```typescript
   export const API_BASE_URL = 'http://YOUR_LOCAL_IP:8000/api';
   ```

---

## 🌐 Local Backend Setup (`backend/`)

If you wish to run the backend locally using XAMPP/WAMP or native PHP:

### 1. Requirements
* **PHP 8.2 or 8.3** with `pdo_mysql`, `openssl`, `mbstring`, `curl` extensions
* **Composer**
* **Node.js (v18.x or v20.x LTS)**
* **MySQL Server**

### 2. Installation Steps
```bash
cd backend
composer install
npm install

# Configure environment
cp .env.example .env
php artisan key:generate

# Set your DB credentials in .env, then migrate & seed
php artisan migrate:fresh --seed
php artisan storage:link

# Compile Vue frontend assets
npm run build

# Start local server
php artisan serve --host=0.0.0.0 --port=8000
```
Open **`http://localhost:8000`** in your browser.

---

## ✨ Key System Features

* **Mobile Point of Sale (POS) Register**: Fast barcode scanning, live cart calculation, cash tendered / change calculator, and 20% Senior Citizen & PWD discounts.
* **Thermal Receipt Printing**: Printable thermal receipts generated directly on mobile via `expo-print`.
* **SLP Member Loyalty & Store Credits**: Sustainable Livelihood Program member profiles, loyalty point accumulation (1 point per ₱1 spent), and credit balance tracking.
* **Bulk Pack Splitter / Restocking ("Kompra")**: Convert bulk wholesale packs into retail individual units with automated purchase logs and stock updates.
* **Smart Expiration & Low Stock Monitoring**: Color-coded product status flags (`Expiring Soon`, `Expired`, `Low Stock`) with automated push notifications.
* **Web Management Analytics**: Real-time sales charts, top-performing products, stock movement logs, and CSV/Excel export.
* **Full Audit Trail**: Immutable activity logs tracking every user creation, voided sale, waste write-off, and inventory adjustment.

---

## 🧪 Automated Testing & Verification

SmartStock includes automated test suites covering both backend security policies and mobile client type-safety:

```bash
# Backend Test Suite (23 Feature & Unit Tests)
cd backend
php artisan test

# Mobile Client Type Check (0 TypeScript errors)
cd mobile
npx tsc --noEmit
```

---

## 🛠️ Troubleshooting & FAQ

* **Phone shows "Network request failed" in Expo Go**:
  * Ensure your device has an active internet connection to reach `https://smartstock-backend-k9z4.onrender.com`.
  * If testing locally, verify both phone and PC share the same Wi-Fi and firewall allows port 8000.
* **Web Browser shows White Screen**:
  * Press `Ctrl + F5` (Windows) to force-refresh and load the latest Inertia.js bundle.
* **Camera not scanning barcodes**:
  * Grant Camera permission when prompted, or enable it in Android Settings -> Apps -> SmartStock / Expo Go -> Permissions.
