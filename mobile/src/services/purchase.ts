import { AuthService } from './auth';
import { Product } from '../types/product';

export interface PurchaseItemPayload {
  product_id: number;
  quantity: number;
  cost_per_unit: number;
}

export interface CreatePurchasePayload {
  supplier?: string;
  purchase_date: string;
  other_costs?: number;
  notes?: string;
  items: PurchaseItemPayload[];
}

export interface PurchaseItem {
  id: number;
  purchase_id: number;
  product_id: number;
  quantity: number;
  cost_per_unit: number;
  subtotal: number;
  product?: Product;
}

export interface Purchase {
  id: number;
  user_id: number;
  supplier?: string | null;
  purchase_date: string;
  other_costs: number;
  total_cost: number;
  notes?: string | null;
  created_at: string;
  user?: {
    id: number;
    name: string;
    role: string;
  };
  items?: PurchaseItem[];
}

export class PurchaseService {
  static async getPurchases(search?: string): Promise<Purchase[]> {
    const endpoint = search ? `/purchases?search=${encodeURIComponent(search)}` : '/purchases';
    return AuthService.apiRequest<Purchase[]>(endpoint, 'GET');
  }

  static async recordPurchase(payload: CreatePurchasePayload): Promise<Purchase> {
    return AuthService.apiRequest<Purchase>('/purchases', 'POST', payload);
  }
}
