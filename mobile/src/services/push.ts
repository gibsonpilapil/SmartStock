import * as Notifications from 'expo-notifications';
import * as Device from 'expo-device';
import Constants from 'expo-constants';
import { Platform } from 'react-native';
import { AuthService } from './auth';
import { ENDPOINTS } from '../config/api';

Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldShowBanner: true,
    shouldShowList: true,
    shouldShowAlert: true,
    shouldPlaySound: true,
    shouldSetBadge: true,
  }),
});

export class PushService {
  /**
   * Call once after successful login.
   * Requests permission, grabs the Expo push token, and sends it to the backend.
   */
  static async register(): Promise<string | null> {
    if (!Device.isDevice) {
      console.log('Push notifications only work on physical devices');
      return null;
    }

    const { status: existingStatus } = await Notifications.getPermissionsAsync();
    let finalStatus = existingStatus;

    if (existingStatus !== 'granted') {
      const { status } = await Notifications.requestPermissionsAsync();
      finalStatus = status;
    }

    if (finalStatus !== 'granted') {
      alert('Notification permissions are needed to receive low-stock and expiry alerts!');
      return null;
    }

    // Get the Expo push token (project ID from app.json / eas.json)
    const projectId = Constants?.eas?.projectId ?? Constants?.manifest?.extra?.projectId;
    const tokenData = await Notifications.getExpoPushTokenAsync(
      projectId ? { projectId } : undefined
    );
    const expoPushToken = tokenData.data;

    // Save to backend
    await AuthService.apiRequest(ENDPOINTS.PUSH_TOKEN, 'POST', {
      token: expoPushToken,
      device_type: Platform.select({ android: 'android', ios: 'ios' }),
      device_name: Device.osName ?? 'unknown',
    });

    // Set up notification channel for Android
    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('stock-alerts', {
        name: 'Stock & Expiry Alerts',
        description: 'Notifications for low stock and soon-to-expire items',
        importance: Notifications.AndroidImportance.HIGH,
        sound: 'default',
        vibrationPattern: [0, 250, 500, 250],
        enableLights: true,
        lightColor: '#FF0000',
      });
    }

    return expoPushToken;
  }

  /**
   * Returns a listener you should clean up on unmount.
   * Fires when the user taps a notification (foreground or background-killed).
   */
  static addNotificationResponseListener(onNavigate: (data: any) => void) {
    return Notifications.addNotificationResponseReceivedListener(response => {
      const data = response?.notification?.request?.content?.data;
      if (data) onNavigate(data);
    });
  }
}
