import AsyncStorage from '@react-native-async-storage/async-storage';
import { User, LoginCredentials, RegisterData } from '../types/user';
import { StorageService } from './storage';
import { API_BASE_URL, ENDPOINTS } from '../config/api';
import { HOME_ROUTE } from '../permissions';
import { RootStackParamList } from '../types/navigation';

const AUTH_KEYS = {
  USER: '@auth_user',
  TOKEN: '@auth_token',
  IS_LOGGED_IN: '@auth_is_logged_in',
} as const;

interface ApiWrappedResponse<T> {
  success: boolean;
  message?: string;
  errors?: Record<string, string[]>;
  data?: T;
}

export type AuthEventType =
  | 'login'
  | 'change'
  | 'session_expired'
  | 'password_change_required'
  | 'logout';

export interface AuthStateEvent {
  user: User | null;
  forced: boolean;
  type: AuthEventType;
}

export type AuthListener = (event: AuthStateEvent) => void;

export class AuthService {
  private static listeners: Set<AuthListener> = new Set();

  static subscribe(listener: AuthListener): () => void {
    this.listeners.add(listener);
    return () => {
      this.listeners.delete(listener);
    };
  }

  static addListener(listener: AuthListener): () => void {
    return this.subscribe(listener);
  }

  static emitAuthEvent(event: AuthStateEvent): void {
    for (const listener of Array.from(this.listeners)) {
      try {
        listener(event);
      } catch (error) {
        console.error('Error in auth listener:', error);
      }
    }
  }
  // Login
  static async login(credentials: LoginCredentials): Promise<{ user: User; token: string }> {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 45000);

    try {
      const response = await fetch(`${API_BASE_URL}${ENDPOINTS.LOGIN}`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
        body: JSON.stringify({
          email: credentials.email.trim().toLowerCase(),
          password: credentials.password,
        }),
        signal: controller.signal,
      });

      clearTimeout(timeout);
      const result: ApiWrappedResponse<{ user: User; token: string; token_type: string }> = await response.json();

      if (!response.ok || !result.success) {
        const firstError = result.errors
          ? (Object.values(result.errors).flat()[0] as string)
          : null;
        throw new Error(firstError || result.message || 'Invalid email or password');
      }

      const { user, token } = result.data!;
      user.must_change_password = Boolean(user.must_change_password);

      // Per the client spec (src/permissions.ts), Admin is web-console
      // only. Without this guard an Admin login "succeeded" and landed
      // on a tab-less Settings screen — signed in but stranded.
      if (user.role === 'Admin') {
        throw new Error('Admin accounts use the SmartStock web console. Please sign in from a browser.');
      }

      // Check if this is a different user than before
      const previousUser = await this.getCurrentUser();
      if (previousUser && previousUser.id !== user.id) {
        const { StorageService } = require('./storage');
        await StorageService.clearCurrentUserData();
      }

      // Save to storage
      await AsyncStorage.setItem(AUTH_KEYS.USER, JSON.stringify(user));
      await AsyncStorage.setItem(AUTH_KEYS.TOKEN, token);
      await AsyncStorage.setItem(AUTH_KEYS.IS_LOGGED_IN, 'true');

      const isForced = Boolean(user.must_change_password);

      // Automatically register push token for physical devices ONLY if NOT forced
      if (!isForced) {
        try {
          const { PushService } = require('./push');
          PushService.register().catch((err: any) => {
            console.log('Background push registration notice:', err?.message || err);
          });
        } catch (pushErr) {
          // Silently ignore push registration errors on simulators/emulators
        }
      }

      this.emitAuthEvent({
        user,
        forced: isForced,
        type: 'login',
      });

      return { user, token };
    } catch (error: any) {
      clearTimeout(timeout);
      console.error('Login error:', error);
      if (error.name === 'AbortError') {
        throw new Error(`Server at ${API_BASE_URL} is taking longer to respond. If it was idle, please tap Sign In once more.`);
      }
      throw new Error(error.message || 'Network error. Please check your connection.');
    }
  }

  // Register (note: backend does not have register endpoint yet — will fail gracefully)
  static async register(data: RegisterData): Promise<{ user: User; token: string }> {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);

    try {
      const apiData = {
        name: data.name,
        email: data.email,
        password: data.password,
        password_confirmation: data.password_confirmation,
        phone: data.phone || null,
        role: data.role || 'Staff',
      };

      const response = await fetch(`${API_BASE_URL}${ENDPOINTS.REGISTER}`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
        body: JSON.stringify(apiData),
        signal: controller.signal,
      });

      clearTimeout(timeout);
      const result: ApiWrappedResponse<{ user: User; token: string; token_type: string }> = await response.json();

      if (!response.ok || !result.success) {
        throw new Error(result.message || 'Registration failed');
      }

      const { user, token } = result.data!;

      // Save to storage
      await AsyncStorage.setItem(AUTH_KEYS.USER, JSON.stringify(user));
      await AsyncStorage.setItem(AUTH_KEYS.TOKEN, token);
      await AsyncStorage.setItem(AUTH_KEYS.IS_LOGGED_IN, 'true');

      return { user, token };
    } catch (error: any) {
      clearTimeout(timeout);
      console.error('Registration error:', error);
      if (error.name === 'AbortError') {
        throw new Error(`Cannot reach server at ${API_BASE_URL}. Ensure backend is running with --host=0.0.0.0.`);
      }
      throw new Error(error.message || 'Network error. Please check your connection.');
    }
  }

  // Logout
  static async logout(): Promise<void> {
    try {
      const token = await AsyncStorage.getItem(AUTH_KEYS.TOKEN);
      
      // Call backend logout
      if (token) {
        await fetch(`${API_BASE_URL}${ENDPOINTS.LOGOUT}`, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'Authorization': `Bearer ${token}`,
          },
        });
      }
    } catch (error) {
      console.error('Logout error:', error);
    } finally {
      // Clear user-specific data from storage
      await StorageService.clearCurrentUserData();
      
      // Clear auth data
      await AsyncStorage.multiRemove([
        AUTH_KEYS.USER,
        AUTH_KEYS.TOKEN,
        AUTH_KEYS.IS_LOGGED_IN,
      ]);

      this.emitAuthEvent({
        user: null,
        forced: false,
        type: 'logout',
      });
    }
  }

  // Check if logged in
  static async isLoggedIn(): Promise<boolean> {
    const value = await AsyncStorage.getItem(AUTH_KEYS.IS_LOGGED_IN);
    const token = await AsyncStorage.getItem(AUTH_KEYS.TOKEN);
    return value === 'true' && token !== null;
  }

  // Check if forced password change is active
  static async isForcedPasswordChange(): Promise<boolean> {
    const user = await this.getCurrentUser();
    return Boolean(user?.must_change_password);
  }

  // Get current user
  static async getCurrentUser(): Promise<User | null> {
    const userData = await AsyncStorage.getItem(AUTH_KEYS.USER);
    return userData ? JSON.parse(userData) : null;
  }

  // Refresh current user state from GET /me
  static async fetchCurrentUser(): Promise<User | null> {
    const token = await this.getToken();
    if (!token) return null;

    const data = await this.apiRequest<User>(ENDPOINTS.ME, 'GET');
    if (data && typeof data === 'object' && data.id) {
      const cached = await this.getCurrentUser();
      const merged: User = {
        ...(cached || {}),
        ...data,
        must_change_password: Boolean(data.must_change_password),
      };
      await AsyncStorage.setItem(AUTH_KEYS.USER, JSON.stringify(merged));
      return merged;
    }
    return null;
  }

  // Update password (used for forced change and ordinary settings change)
  static async updatePassword(payload: {
    current_password: string;
    password: string;
    password_confirmation: string;
  }): Promise<User> {
    const headers = await this.getAuthHeaders();
    const response = await fetch(`${API_BASE_URL}${ENDPOINTS.USER_PASSWORD}`, {
      method: 'PUT',
      headers,
      body: JSON.stringify(payload),
    });

    if (response.status === 401) {
      // Clear this user's caches FIRST, while @auth_user still identifies
      // them — once the auth keys are gone the per-user cache keys can no
      // longer be derived and the cached data is orphaned on the device.
      try {
        const { StorageService } = require('./storage');
        await StorageService.clearCurrentUserData();
      } catch {}
      await AsyncStorage.multiRemove([
        AUTH_KEYS.USER,
        AUTH_KEYS.TOKEN,
        AUTH_KEYS.IS_LOGGED_IN,
      ]);
      this.emitAuthEvent({
        user: null,
        forced: false,
        type: 'session_expired',
      });
      throw new Error('Session expired. Please log in again.');
    }

    const result = await response.json();

    if (!response.ok || !result.success) {
      const firstError = result.errors
        ? (Object.values(result.errors).flat()[0] as string)
        : null;
      throw new Error(firstError || result.message || 'Failed to update password');
    }

    // Backend may return data: freshUser, or legacy response with no data payload
    let freshUser: User | null = null;
    if (result.data && typeof result.data === 'object' && result.data.id) {
      freshUser = {
        ...result.data,
        must_change_password: Boolean(result.data.must_change_password),
      };
    } else {
      // Legacy response has no data; refresh GET /me safely
      try {
        freshUser = await this.fetchCurrentUser();
      } catch (err) {
        console.warn('Failed to refresh user after password update:', err);
      }
    }

    // Never clear forced flag just because no payload; check verified freshUser
    if (freshUser && !freshUser.must_change_password) {
      await AsyncStorage.setItem(AUTH_KEYS.USER, JSON.stringify(freshUser));
      // Safe to register push notifications now that forced state is resolved
      try {
        const { PushService } = require('./push');
        PushService.register().catch((err: any) => {
          console.log('Push registration notice after password update:', err?.message || err);
        });
      } catch {}

      this.emitAuthEvent({
        user: freshUser,
        forced: false,
        type: 'change',
      });

      return freshUser;
    }

    // If still forced or couldn't verify, preserve existing user and throw
    throw new Error('Password updated on server, but state verification could not be completed.');
  }

  // Resolve target route from auth state
  static resolveAuthRoute(isLoggedIn: boolean, user: User | null): keyof RootStackParamList {
    if (!isLoggedIn || !user) {
      return 'Login';
    }
    if (user.must_change_password) {
      return 'ChangePassword';
    }
    // A stored Admin session (written by an older app version, before
    // login() learned to refuse Admin) must not restore into the
    // tab-less Settings home — Admin is web-console only.
    if (user.role === 'Admin') {
      return 'Login';
    }
    const home = (user.role && HOME_ROUTE[user.role]) ? HOME_ROUTE[user.role] : 'Dashboard';
    return home as keyof RootStackParamList;
  }

  // Get auth token
  static async getToken(): Promise<string | null> {
    return await AsyncStorage.getItem(AUTH_KEYS.TOKEN);
  }

  // Get auth headers (for other API calls)
  static async getAuthHeaders(): Promise<Record<string, string>> {
    const token = await this.getToken();
    return {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      ...(token && { 'Authorization': `Bearer ${token}` }),
    };
  }

  // Generic API request helper - unwraps backend { success, data } response
  static async apiRequest<T>(
    endpoint: string,
    method: string = 'GET',
    body: any = null,
    timeoutMs: number = 30000
  ): Promise<T> {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);

    try {
      const headers = await this.getAuthHeaders();
      const config: RequestInit = {
        method,
        headers,
        signal: controller.signal,
      };

      if (body) {
        config.body = JSON.stringify(body);
      }

      const response = await fetch(`${API_BASE_URL}${endpoint}`, config);
      clearTimeout(timer);

      if (response.status === 401) {
        // Same ordering as the other 401 path: clear the per-user caches
        // while @auth_user still identifies the user.
        try {
          const { StorageService } = require('./storage');
          await StorageService.clearCurrentUserData();
        } catch {}
        await AsyncStorage.multiRemove([
          AUTH_KEYS.USER,
          AUTH_KEYS.TOKEN,
          AUTH_KEYS.IS_LOGGED_IN,
        ]);
        this.emitAuthEvent({
          user: null,
          forced: false,
          type: 'session_expired',
        });
        throw new Error('Session expired. Please log in again.');
      }

      if (response.status === 403) {
        let errorData: any = null;
        try {
          errorData = await response.clone().json();
        } catch {}

        if (errorData?.code === 'PASSWORD_CHANGE_REQUIRED') {
          const cachedUser = await this.getCurrentUser();
          if (cachedUser) {
            cachedUser.must_change_password = true;
            await AsyncStorage.setItem(AUTH_KEYS.USER, JSON.stringify(cachedUser));
            this.emitAuthEvent({
              user: cachedUser,
              forced: true,
              type: 'password_change_required',
            });
          }
          throw new Error(errorData.message || 'Password change required before accessing this resource.');
        }
      }

      const result = await response.json();

      if (!response.ok || !result.success) {
        const firstError = result.errors
          ? (Object.values(result.errors).flat()[0] as string)
          : null;
        throw new Error(firstError || result.message || 'Request failed');
      }

      // Backend wraps everything in { success: true, data: <actual_data> }
      return result.data as T;
    } catch (error: any) {
      clearTimeout(timer);
      console.error(`API request error on ${endpoint}:`, error.message || error);
      throw new Error(error.message || 'Network error');
    }
  }
}