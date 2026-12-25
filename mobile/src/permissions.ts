import { UserRole } from './types/user';

/**
 * Mobile tab/feature access per the client spec:
 *  - Manager: Dashboard, Inventory, Sales History, Reports, Settings (NO POS — least privilege)
 *  - Cashier: POS Register, Inventory (view), Sales History, Settings (NO Reports — shift data on Dashboard)
 *  - Staff: Inventory + barcode price-check only (no POS, no Dashboard, no Reports)
 *  - Member: own Credits/History only (no staff features)
 *  - Admin: Web console only (blocked from mobile login)
 */

export type AppRoute =
  | 'Dashboard'
  | 'POS'
  | 'Products'
  | 'Transactions'
  | 'Reports'
  | 'Settings'
  | 'MemberHome';

export const VISIBLE_TABS: Record<UserRole, AppRoute[]> = {
  Admin: [],
  Manager: ['Dashboard', 'Products', 'Transactions', 'Reports', 'Settings'],
  Cashier: ['Dashboard', 'POS', 'Products', 'Transactions', 'Settings'],
  Staff: ['Products', 'Transactions', 'Settings'],
  Member: ['MemberHome', 'Settings'],
};

/** Home screen each role lands on after login. */
export const HOME_ROUTE: Record<UserRole, AppRoute> = {
  Admin: 'Settings',
  Manager: 'Dashboard',
  Cashier: 'Dashboard',
  Staff: 'Products',
  Member: 'MemberHome',
};

export function canAccess(role: UserRole | undefined, route: AppRoute): boolean {
  if (!role) return false;
  return VISIBLE_TABS[role].includes(route);
}
