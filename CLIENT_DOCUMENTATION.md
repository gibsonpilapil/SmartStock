# 📦 SmartStock System Overview & Client Documentation

**Project Title**: SmartStock: Mobile-Based Cloud Inventory and Sales Management System  
**Client/Domain**: Retail, MSMEs, Sustainable Livelihood Program (SLP) Associations  
**Technology**: Laravel 12 (PHP 8.3) + Vue 3 / Inertia.js + MySQL · React Native Expo SDK 54 (Android & iOS)  
**Current Release Status**: Feature Complete / Multi-Platform Verified  

---

## 🚀 1. Executive Summary

**SmartStock** is a cloud inventory and Point of Sale (POS) system designed to remove stock discrepancies, speed up store checkouts, monitor product expiration, and track SLP member credit accounts.

The system is two applications sharing one database and one API:
1. **Cloud Web Management Portal** (Laravel 12 + Vue 3 / Inertia.js + MySQL) — dashboards, inventory control, reports, member administration. **Admin and Manager only.**
2. **Mobile Operations App** (React Native / Expo) — POS register, barcode scanning, stock audit, member self-service. **Manager, Cashier, Staff, Member only.**

Public account registration is disabled (`POST /api/register` returns 403). All accounts are provisioned by a Manager from the web portal.

---

## 👥 2. Role-Based Access & Permissions

Each role has a single, enforced home surface. The web portal and the mobile app are segregated: an Admin cannot log into mobile, and a Cashier cannot log into the web console.

| Role | Surface | Key Capabilities |
| :--- | :--- | :--- |
| **Admin** | Web console only | User & category management, settings, all sales/financial reports, product add & edit. **View-only** on stock movements, product deletion, and waste logging. |
| **Manager** | Web console + mobile (no POS) | Owns inventory: create/edit/delete products, record stock in/out, restock & bulk purchase intake, record waste, delete stock logs, manage members, redeem loyalty points, all reports, void a sale. |
| **Cashier** | Mobile + web POS | Process POS checkout, barcode-scan cart building, view own shift sales history, view transaction history. |
| **Staff** | Mobile + web POS | Barcode price-check, shelf inventory browsing, stock-level monitoring, POS checkout. No reports, no dashboard analytics. |
| **Member** | Mobile only | Own credit balance, loyalty points, purchase history, receipts, account status. |

**Enforcement** — permissions are real gates, not hidden buttons:

- Web login (`LoginController::login`) and session middleware (`CheckLogin`) both reject any role outside `Admin, Manager`.
- Web POS routes sit behind `CheckPosAccess` (Cashier, Staff only); `POSController::checkout` additionally requires the acting role to be **Cashier**, so the same person cannot ring up sales and approve voids.
- Mobile login (`Api\AuthController::login`) rejects `Admin` and directs them to the web portal.
- Mobile tab visibility is defined in `mobile/src/permissions.ts`; each API route re-checks the role server-side.

---

## ✨ 3. Core Features & Capabilities

### 📱 A. Mobile Application (Point of Sale & Field Operations)

1. **Camera Barcode Scanning**
   - Native camera via `expo-camera`, continuous scan mode for rapid cart building.
   - Supported symbologies: EAN-13, EAN-8, UPC-A, UPC-E, Code 39, Code 128, QR.
   - Duplicate-scan throttling and debounce prevent one barcode registering many times at frame rate.

2. **Mobile Point of Sale (POS)**
   - Live product search, category filtering, quantity adjustment.
   - Payment methods: **Cash** (change calculated from amount tendered), **GCash**, **Maya**, **Card** (reference number required).
   - Discounts: none, percentage, fixed amount, or Senior/PWD.
   - Optional member selection applies SLP store credit before points are awarded.

3. **SLP Loyalty Accrual**
   - Members earn **1 point per ₱1** on a completed sale (`config/loyalty.php`).
   - **100 points converts to ₱5.00** store credit, applied to the member's next purchase.

4. **Smart Inventory & Expiration Monitoring**
   - Stock status badges: In Stock, Low Stock, Out of Stock, Expired.
   - Expiration date tracking per product with warning cues.

5. **Stock Audit & Count Adjustments**
   - On-device reconciliation against system quantity, with discrepancy reason capture.
   - Purchase recording with supplier name and per-item unit cost.

6. **Member Self-Service (SLP)**
   - Credit balance, points balance, purchase history with per-sale points earned.

7. **Adaptive UI**
   - Light and dark themes applied through `ThemeContext` across all ten screens.
   - Safe-area insets, keyboard-avoiding forms, scroll-safe filter rows.

8. **Push Notifications**
   - Expo push tokens registered per device (`PushTokenController`).
   - Alerts for low-stock and out-of-stock transitions, product expiry warnings, and member purchase activity.

---

### 💻 B. Cloud Web Portal (Management & Analytics)

1. **Executive Dashboard**
   - Today's revenue, active products, low-stock alerts, total transactions.
   - Chart.js visualizations for stock distribution and sales trend.

2. **Inventory Control**
   - Product and category CRUD, stock movement ledger, bulk restock / purchase intake, waste logging with reason.
   - CSV export for products and restock history.

3. **Sales & Reporting**
   - Sales history with receipt preview; sales voids restricted to Manager and Admin.
   - Reporting periods: daily, weekly, monthly.
   - Report sections: total revenue, top 5 products, detailed sales breakdown, SLP loyalty summary.
   - **Styled Excel export** (SpreadsheetML XML — branded headers, currency formatting, auto-fitted columns) plus a CSV option with UTF-8 BOM.

4. **Member & User Administration**
   - Provision member accounts with role selection (creates paired user + loyalty profile in one flow).
   - Redeem accumulated points into store credit.
   - User management with Admin-protection rules.

5. **Audit Trail & Reliability**
   - `ActivityLogger` records create / update / delete / waste / diagnostic events into a dedicated `activity_logs` table.
   - Pessimistic row locking (`lockForUpdate`) in POS checkout, purchases, members, and transactions to prevent overselling under concurrency.
   - Atomic `DB::transaction` wrapping of every stock and financial mutation.

---

## 🛡️ 4. Security & System Reliability

| Control | Implementation |
| :--- | :--- |
| **Authentication** | Sanctum personal access tokens (mobile, Bearer) and encrypted server sessions (web) |
| **Role guards** | Login-time role check + session middleware (web), per-request role check (API), route middleware groups |
| **Login throttling** | `throttle:10,1` on mobile `/api/login` and `/api/register` |
| **Account status** | Inactive accounts are rejected at login on both surfaces |
| **Input validation** | Server-side form requests and a shared `ValidationService`, with client-side pre-check |
| **Data integrity** | Stock and money mutations run inside database transactions; ledger tables (sales, sale items, purchases, purchase items) cascade from their parent, so a deleted user or sale does not silently orphan records |
| **Auditability** | Activity log entries for every create / update / delete / waste operation |

---

## 📊 5. Current System Status

| Area | Status |
| :--- | :--- |
| **Backend** | Laravel 12, 105 registered routes, running. |
| **Web portal** | Vue 3 + Inertia build passing. |
| **Mobile client** | `tsc --noEmit` exits 0 — zero TypeScript errors. |
| **Database** | Migrations and seeders configured. Scheduled command `products:check-expiry` runs daily at 09:00 for expiry warnings and push alerts. |
| **Automated tests** | Feature suite present (7 files) covering POS, role gating, member purchase flows, report export, and sales history. |
| **Readiness** | Ready for client demonstration and user acceptance testing (UAT). |

**Demonstration accounts** (seeded): `admin@smart.stock` and `manager@smart.stock`. Mobile-only roles are provisioned from the web portal's Member Management screen.

---

## 📌 6. Known Scope Boundaries

Stated plainly so expectations are correct:

- **No sales forecasting** — reporting is historical only.
- **No offline mode** — the mobile app requires a live network connection; the cart is in-memory only.
- **No supplier or unit master tables** — supplier is a free-text field on a purchase; unit is a per-product string (default `pcs`).
- **No store announcement feed** for members.
- **No login-attempt audit entry** — access attempts are throttled and validated, but not written to the activity log.
