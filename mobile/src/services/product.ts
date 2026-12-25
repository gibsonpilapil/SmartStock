import { AuthService } from './auth';
import { Product } from '../types/product';

export type { Product };

export interface Category {
  id: number;
  name: string;
  products_count?: number;
  created_at?: string;
  updated_at?: string;
}

export class ProductService {
  static async getProducts(): Promise<Product[]> {
    return AuthService.apiRequest<Product[]>('/products', 'GET');
  }

  static async getProduct(id: number): Promise<Product> {
    return AuthService.apiRequest<Product>(`/products/${id}`, 'GET');
  }

  static async createProduct(data: any): Promise<Product> {
    return AuthService.apiRequest<Product>('/products', 'POST', data);
  }

  static async updateProduct(id: number, data: any): Promise<Product> {
    return AuthService.apiRequest<Product>(`/products/${id}`, 'PUT', data);
  }

  static async deleteProduct(id: number): Promise<{ message: string }> {
    return AuthService.apiRequest<{ message: string }>(`/products/${id}`, 'DELETE');
  }

  static async getLowStockProducts(): Promise<Product[]> {
    return AuthService.apiRequest<Product[]>('/products/low-stock/alert', 'GET');
  }

  static async getCategories(): Promise<Category[]> {
    try {
      return await AuthService.apiRequest<Category[]>('/categories', 'GET');
    } catch {
      // No invented fallback: the old code returned six hard-coded
      // categories (ids 1-6) when the request failed, so products created
      // offline were silently filed under whatever real category happened
      // to own those ids — or rejected. An empty list is honest: the
      // picker shows nothing and the cashier retries when back online.
      return [];
    }
  }

  /**
   * Look up a product by scanned barcode.
   * Backend: exact match -> leading-zero-stripped -> partial name -> 404.
   */
  static async findByBarcode(code: string): Promise<Product> {
    return AuthService.apiRequest<Product>(
      `/products/barcode/${encodeURIComponent(code.trim())}`,
      'GET'
    );
  }

  /**
   * Submit physical inventory audit count and reconcile discrepancy.
   */
  static async auditProduct(
    id: number,
    physicalCount: number,
    notes?: string
  ): Promise<{ product: Product; discrepancy: number; system_count: number; physical_count: number }> {
    return AuthService.apiRequest(
      `/products/${id}/audit`,
      'POST',
      { physical_count: physicalCount, notes }
    );
  }

  /**
   * Log expired or damaged product as waste/discard.
   */
  static async logWaste(id: number, quantity: number, reason: string): Promise<Product> {
    return AuthService.apiRequest<Product>(
      `/products/${id}/waste`,
      'POST',
      { quantity, reason }
    );
  }

  /**
   * Retrieve list of low/out-of-stock products with calculated suggested restock amounts.
   */
  static async getRestockList(): Promise<any[]> {
    return AuthService.apiRequest<any[]>('/products/restock-list', 'GET');
  }
}