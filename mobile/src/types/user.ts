export type UserRole = 'Admin' | 'Manager' | 'Cashier' | 'Staff' | 'Member';

export interface User {
  id: number;
  name: string;
  email: string;
  role: UserRole;
  phone?: string;
  avatar?: string;
  store_name?: string;
  created_at: string;
  updated_at?: string;
  must_change_password?: boolean;
}

export interface LoginCredentials {
  email: string;
  password: string;
}

export interface RegisterData {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
  phone?: string;
  role?: UserRole;
}
