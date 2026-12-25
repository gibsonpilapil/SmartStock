export interface Product {
  id: number;
  name: string;
  /**
   * On the API side this comes back as a nested object { id, name }.
   * On the mobile CRUD form it's stored as a string (category name).
   * Handle both at usage sites with typeof checks.
   */
  category: string | { id: number; name: string };
  category_id?: number;
  quantity: number;
  unit: string;
  unit_price: number;
  max_stock: number;
  min_stock: number;
  description?: string;
  status?: 'high' | 'medium' | 'low' | 'out';
  expiry_date?: string | null;
  expiry_status?: 'none' | 'ok' | 'expiring_soon' | 'expired';
  days_to_expiry?: number | null;
  barcode?: string | null;
  user_id?: number | null;
  last_notified_at?: string | null;
  created_at: string;
  updated_at?: string;
}

export interface ProductFormData {
  name: string;
  category: string;
  quantity: string;
  unit: string;
  unit_price: string;
  max_stock: string;
  min_stock: string;
  description: string;
  barcode?: string;
}

export interface ProductFormErrors {
  [key: string]: string | undefined;
}

export type CRUDMode = 'create' | 'edit' | 'view';

export interface ProductsCRUDProps {
  visible: boolean;
  mode: CRUDMode;
  product: Product | null;
  onClose: () => void;
  onSave: (product: Product) => void | Promise<void>;
}

export const CATEGORIES: string[] = [
  'Beverages',
  'Snacks',
  'Meals',
  'Desserts',
  'Supplies',
  'Others',
];

export const UNITS: string[] = [
  'pcs',
  'kg',
  'g',
  'liters',
  'ml',
  'packs',
  'boxes',
  'bottles',
  'cans',
  'slices',
];

export const ITEMS_PER_PAGE = 10;