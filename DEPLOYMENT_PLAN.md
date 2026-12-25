# 🚀 SmartStock Deployment Plan & Progress Status

Comprehensive, zero-cost production deployment for SmartStock Capstone project. Designed to remain alive, stable, and completely free through December defense.

---

## 📊 Deployment Progress Status

| Component | Target Service | Status | Live Details / Endpoints |
| :--- | :--- | :--- | :--- |
| **Database** | TiDB Cloud Serverless MySQL | ✅ **ACTIVE** | Singapore (`ap-southeast-1`), DB: `smartstock`, TLS/SSL enabled |
| **Backend & Web UI** | Render.com Docker Web Service | ✅ **LIVE** | [`https://smartstock-backend-k9z4.onrender.com`](https://smartstock-backend-k9z4.onrender.com) (45ms response) |
| **Keep-Alive Bot** | cron-job.org | ✅ **ACTIVE** | Pings `/up` every 10 mins (Prevents 15m idle sleep) |
| **Mobile UX / Keyboard** | Android Soft-Input & Modals | ✅ **HARDENED** | SchedApp bounded shift pattern applied; TypeScript: 0 errors |
| **Mobile Standalone APK** | Local Gradle Build (`assembleRelease`) | ⏳ **READY** | Pre-configured. Ready to run tomorrow morning via 1 command |

---

## 🗄️ Phase 1: Database (TiDB Cloud Serverless MySQL) — ✅ COMPLETE

- **Instance Name**: `smartstock-db`
- **Region**: Singapore (`ap-southeast-1`)
- **Host**: `gateway01.ap-southeast-1.prod.aws.tidbcloud.com`
- **Port**: `4000`
- **Database**: `smartstock`
- **User**: `3jFontinpjcBCrQ.root`
- **Networking**: `0.0.0.0/0` firewall rule configured (Public Endpoint enabled).
- **SSL**: `ca-certificates` configured in container (`/etc/ssl/certs/ca-certificates.crt`).

---

## 🌐 Phase 2: Backend & Web UI (Render.com) — ✅ COMPLETE & LIVE

- **Service Name**: `smartstock-backend`
- **Live URL**: `https://smartstock-backend-k9z4.onrender.com`
- **Health Endpoint**: `https://smartstock-backend-k9z4.onrender.com/up` (returns 200 in ~45ms)
- **Production Fixes Applied**:
  - `backend/.dockerignore`: Removed `docker/` entry so `entrypoint.sh` and `nginx.conf` copy properly into container.
  - `backend/app/Providers/AppServiceProvider.php`: Added `URL::forceScheme('https')` for production.
  - `backend/bootstrap/app.php`: Added `$middleware->trustProxies(at: '*')` to eliminate mixed-content blocking.
  - `backend/routes/web.php`: Moved `pos/{sale}/void` outside `check.pos` so Managers/Admins can void sales.
  - `backend/app/Http/Controllers/UserController.php`: Added self-delete guard preventing logged-in users from deleting own account.
  - `backend/app/Http/Controllers/MemberController.php`: Added automated audit logging on account creation.
  - Database migrations and seeders ran on deploy and persist in TiDB.

### 🔑 Seeded System Accounts
- **Default Password**: `password123`
- **Admin**: `admin@smart.stock` (Web Admin console only)
- **Manager**: `manager@smart.stock` (Web Admin + Mobile access)
- *Note*: Cashier, Staff, and Member credentials are provisioned dynamically by Manager via **SLP Members > Add Member** (`/members/create`).

---

## 🛡️ Phase 4: Long-Term Keep-Alive Bot — ✅ COMPLETE & ACTIVE

- **Platform**: cron-job.org
- **Job Name**: `activate every 10 minutes`
- **Target URL**: `https://smartstock-backend-k9z4.onrender.com/up`
- **Schedule**: Every 10 minutes (`*/10 * * * *`).
- **Function**: Automatically pings the backend before Render's 15-minute inactivity timer expires. Keeps backend 100% warm 24/7 with 0-second cold start for panel defense.

---

## 📱 Mobile Hardening & Build Prep — ✅ COMPLETE

Following audit against `C:\sched-app` (`SYSTEM_AUDIT.md`):
- **Android Soft Input**: Set `"softwareKeyboardLayoutMode": "pan"` in `mobile/app.json`.
- **Package Name**: Set `"package": "com.smartstock.app"` in `mobile/app.json`.
- **API Endpoint**: Updated `mobile/src/config/api.ts` to `https://smartstock-backend-k9z4.onrender.com/api`.
- **Double Keyboard Shift Fixes**:
  - `CheckoutScreen.tsx`: Wrapped in `KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined}`. Dynamic bottom scroll clearance (`paddingBottom: insets.bottom + 40 + keyboardHeight`) so Tendered Amount, Due, and "Complete Sale" button stay visible above keyboard.
  - `RecordPurchaseScreen.tsx`: Pack/Bulk Splitter modal wrapped with bounded vertical shift (`{ transform: [{ translateY: keyboardHeight > 0 ? -Math.min(keyboardHeight * 0.35, 100) : 0 }] }`).
  - `POSScreen.tsx`: Register Ticket bottom sheet wrapped with `KeyboardAvoidingView` and `keyboardShouldPersistTaps="handled"`.
- **Type Checking**: Verified with `npx tsc --noEmit` — **0 errors**.

---

## 🧪 Test Suite & Code Verification — ✅ ALL PASSING

- **Backend Automated Tests**: 23/23 tests passing (`php artisan test` in `backend/`).
  - Role boundaries, POS checkout, voiding, restock CSV export, member purchases, and audit trail fully verified.
- **Mobile TypeScript**: 0 errors (`npx tsc --noEmit` in `mobile/`).

---

## 🚀 Mobile Testing & Build Execution

### Option 1: Test Instantly via Expo Go (No Build Needed)
```powershell
cd C:\capstone\mobile
npm start
```
Scan terminal QR code in **Expo Go** on Android/iOS. App communicates directly with live cloud backend.

### Option 2: Build Standalone Production APK
Compile native production `.apk` directly on your machine:
```powershell
cd C:\capstone\mobile
npm run build:android
```

#### What this command does:
1. `npx expo prebuild --clean` (generates the native Android project from config).
2. `node scripts/write-local-properties.js` (automatically points Gradle to local Android SDK at `C:\Users\USER\AppData\Local\Android\Sdk`).
3. `cd android && gradlew assembleRelease` (compiles standalone production `.apk` using Java 17 Temurin).

#### Where to find the generated APK:
📁 `C:\capstone\mobile\android\app\build\outputs\apk\release\app-release.apk`
