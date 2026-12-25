import { AuthService } from './auth';

export interface POSCartItem {
  product_id: number;
  quantity: number;
}

export interface POSCheckoutPayload {
  items: POSCartItem[];
  payment_method: 'cash' | 'gcash' | 'maya' | 'card';
  payment_reference?: string;
  discount_type?: 'none' | 'percentage' | 'fixed' | 'senior_pwd';
  discount_rate?: number;
  customer_name?: string;
  customer_id_no?: string;
  amount_tendered: number;
  notes?: string;
  member_id?: number | null;
}

export interface SaleItem {
  id: number;
  sale_id: number;
  product_id: number;
  product_name: string;
  quantity: number;
  unit_price: number;
  subtotal: number;
}

export interface Sale {
  id: number;
  invoice_no: string;
  user_id: number;
  customer_name?: string;
  customer_id_no?: string;
  subtotal: number;
  discount_type: string;
  discount_rate: number;
  discount_amount: number;
  tax_amount: number;
  total_amount: number;
  payment_method: string;
  payment_reference?: string;
  amount_tendered: number;
  change_amount: number;
  notes?: string;
  member_id?: number | null;
  status: string;
  store_name?: string;
  created_at: string;
  items?: SaleItem[];
  user?: {
    id: number;
    name: string;
  };
}

export class POSService {
  /**
   * Complete a multi-item POS checkout transaction
   */
  static async checkout(payload: POSCheckoutPayload): Promise<Sale> {
    return AuthService.apiRequest<Sale>('/pos/checkout', 'POST', payload);
  }

  /**
   * Get shift or recent sales history
   */
  static async getSales(search?: string): Promise<Sale[]> {
    const endpoint = search ? `/pos/sales?search=${encodeURIComponent(search)}` : '/pos/sales';
    return AuthService.apiRequest<Sale[]>(endpoint, 'GET');
  }

  /**
   * Get specific invoice details
   */
  static async getSale(id: number): Promise<Sale> {
    return AuthService.apiRequest<Sale>(`/pos/sales/${id}`, 'GET');
  }
}
