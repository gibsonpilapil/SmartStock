import AsyncStorage from '@react-native-async-storage/async-storage';
import { AuthService } from './auth';
import { StorageService } from './storage';
import { Product } from '../types/product';

export interface Notification {
  id: string;
  type: 'low_stock' | 'stock_in' | 'stock_out' | 'expiring';
  title: string;
  message: string;
  time: string;
  icon?: string;
  priority?: 'high' | 'medium' | 'low';
  product_id?: number;
  product_name?: string;
  quantity?: number;
  category?: string;
  created_at?: string;
}

// The read watermark is per user, like every other StorageService key:
// a shared key let a second account on the same phone inherit the first
// account's read state (and vice versa).
const NOTIFICATIONS_LAST_READ_KEY_PREFIX = '@user_';

async function notificationsLastReadKey(): Promise<string> {
  const user = await AuthService.getCurrentUser().catch(() => null);
  return `${NOTIFICATIONS_LAST_READ_KEY_PREFIX}${user?.id ?? 0}_notifications_last_read`;
}

export class NotificationService {
  // Helper to build notifications from local products when offline
  private static async getLocalNotifications(): Promise<Notification[]> {
    try {
      const products = await StorageService.getProducts();
      const notifs: Notification[] = [];

      for (const p of products) {
        const qty = p.quantity || 0;
        const minStock = p.min_stock || 10;
        const categoryName = typeof p.category === 'object' ? (p.category as any)?.name : p.category;

        if (qty === 0 || p.status === 'out') {
          notifs.push({
            id: `low_stock_${p.id}`,
            type: 'low_stock',
            title: 'Out of Stock',
            message: `${p.name} is OUT OF STOCK (0 ${p.unit || 'pcs'} left)`,
            time: 'Recently',
            icon: 'alert-circle',
            priority: 'high',
            product_id: p.id,
            product_name: p.name,
            quantity: qty,
            category: categoryName || 'Uncategorized',
            created_at: new Date().toISOString(),
          });
        } else if (qty <= minStock || p.status === 'low') {
          notifs.push({
            id: `low_stock_${p.id}`,
            type: 'low_stock',
            title: 'Low Stock Alert',
            message: `${p.name} is running low (${qty} ${p.unit || 'pcs'} left)`,
            time: 'Recently',
            icon: 'warning-outline',
            priority: 'medium',
            product_id: p.id,
            product_name: p.name,
            quantity: qty,
            category: categoryName || 'Uncategorized',
            created_at: new Date().toISOString(),
          });
        }

        // Check expiring
        if (p.expiry_date) {
          const daysLeft = Math.ceil((new Date(p.expiry_date).getTime() - Date.now()) / (1000 * 60 * 60 * 24));
          if (daysLeft >= 0 && daysLeft <= 7) {
            notifs.push({
              id: `expiring_${p.id}`,
              type: 'expiring',
              title: 'Expiring Soon',
              message: `${p.name} expires ${daysLeft === 0 ? 'today' : `in ${daysLeft} days`}`,
              time: 'Expiry Alert',
              icon: 'time-outline',
              priority: daysLeft <= 2 ? 'high' : 'medium',
              product_id: p.id,
              product_name: p.name,
              quantity: qty,
              category: categoryName || 'Uncategorized',
              created_at: new Date().toISOString(),
            });
          }
        }
      }

      return notifs;
    } catch {
      return [];
    }
  }

  static async markAllAsRead(): Promise<void> {
    try {
      const now = new Date().toISOString();
      await AsyncStorage.setItem(await notificationsLastReadKey(), now);
      await AuthService.apiRequest('/notifications/read-all', 'POST').catch(() => {});
    } catch (error) {
      console.log('Error marking notifications as read:', error);
    }
  }

  static async getNotifications(): Promise<{ count: number; notifications: Notification[] }> {
    const user = await AuthService.getCurrentUser();
    if (user?.role === 'Member') {
      return { count: 0, notifications: [] };
    }

    try {
      const data = await AuthService.apiRequest<any>('/notifications');
      
      if (data && Array.isArray(data.notifications)) {
        return {
          count: typeof data.count === 'number' ? data.count : data.notifications.length,
          notifications: data.notifications,
        };
      }
      
      if (Array.isArray(data)) {
        return {
          count: data.length,
          notifications: data,
        };
      }
    } catch (error) {
      console.log('API notifications unavailable, using local calculation');
    }

    const localList = await this.getLocalNotifications();
    return { count: localList.length, notifications: localList };
  }

  static async getCount(): Promise<number> {
    const user = await AuthService.getCurrentUser();
    if (user?.role === 'Member') {
      return 0;
    }

    const lastRead = await AsyncStorage.getItem(await notificationsLastReadKey());
    
    try {
      const endpoint = lastRead ? `/notifications/count?last_read=${encodeURIComponent(lastRead)}` : '/notifications/count';
      const data = await AuthService.apiRequest<any>(endpoint);
      if (typeof data?.count === 'number') {
        return data.count;
      }
      if (typeof data?.low_stock_count === 'number') {
        return data.low_stock_count;
      }
    } catch (error) {
      // Fallback to local
    }

    const localList = await this.getLocalNotifications();
    if (lastRead) {
      const lastReadTime = new Date(lastRead).getTime();
      const unreadList = localList.filter(n => n.created_at && new Date(n.created_at).getTime() > lastReadTime);
      return unreadList.length;
    }
    return localList.length;
  }

  static getNotificationColor(notification: Notification): string {
    if (notification.priority === 'high' || notification.type === 'stock_out') return '#ef4444';
    if (notification.priority === 'medium' || notification.type === 'low_stock') return '#f59e0b';
    return '#10b981';
  }
}