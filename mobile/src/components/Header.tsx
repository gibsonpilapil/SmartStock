import React, { useState, useEffect } from 'react';
import {
  View,
  Text,
  StyleSheet,
  TouchableOpacity,
  AppState,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { NotificationService } from '../services/notification';
import { AuthService } from '../services/auth';
import NotificationPanel from './NotificationPanel';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { AppIcon } from '../components/ui/AppIcon';

import { useNavigation } from '@react-navigation/native';

interface HeaderProps {
  title?: string;
  showBack?: boolean;
  onBack?: () => void;
}

const Header: React.FC<HeaderProps> = ({ 
  title = 'Dashboard',
  showBack = false,
  onBack,
}) => {
  const insets = useSafeAreaInsets();
  const navigation = useNavigation();
  const { colors } = useTheme();
  const styles = createStyles(colors);
  const [notificationCount, setNotificationCount] = useState<number>(0);
  const [notificationPanelVisible, setNotificationPanelVisible] = useState<boolean>(false);
  const [isMember, setIsMember] = useState<boolean>(false);

  useEffect(() => {
    let isMounted = true;
    let timer: NodeJS.Timeout | null = null;

    AuthService.getCurrentUser().then((user) => {
      if (!isMounted) return;
      if (user?.role === 'Member') {
        setIsMember(true);
      } else {
        fetchNotificationCount();
        timer = setInterval(() => {
          if (AppState.currentState === 'active') {
            fetchNotificationCount();
          }
        }, 30000); // Poll every 30s only when app is active
      }
    });

    return () => {
      isMounted = false;
      if (timer) clearInterval(timer);
    };
  }, []);

  const fetchNotificationCount = async () => {
    try {
      const count = await NotificationService.getCount();
      setNotificationCount(count);
    } catch {
      // Ignore background network error
    }
  };

  const handleOpenNotifications = () => {
    setNotificationPanelVisible(true);
    setNotificationCount(0);
    NotificationService.markAllAsRead();
  };

  const handleBack = () => {
    if (onBack) {
      onBack();
    } else {
      navigation.goBack();
    }
  };

  return (
    <>
      <View style={[styles.container, { paddingTop: Math.max(insets.top, 16) + 8 }]}>
        <View style={styles.titleContainer}>
          {showBack && (
            <TouchableOpacity
              style={styles.backButton}
              onPress={handleBack}
              activeOpacity={0.7}
            >
              <AppIcon name="arrow-back" size={22} color={colors.textPrimary} />
            </TouchableOpacity>
          )}
          <Text style={styles.title} numberOfLines={1}>{title}</Text>
        </View>

        {!isMember && (
          <TouchableOpacity 
            style={styles.notificationBtn} 
            onPress={handleOpenNotifications}
            activeOpacity={0.7}
          >
            <AppIcon name="notifications-outline" size={20} color={colors.textPrimary} />
            {notificationCount > 0 && (
              <View style={styles.badge}>
                <Text style={styles.badgeText}>{notificationCount > 99 ? '99+' : notificationCount}</Text>
              </View>
            )}
          </TouchableOpacity>
        )}
      </View>

      {!isMember && (
        <NotificationPanel
          visible={notificationPanelVisible}
          onClose={() => setNotificationPanelVisible(false)}
        />
      )}
    </>
  );
};

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
  container: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: 20,
    paddingBottom: 14,
    backgroundColor: colors.surface,
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.05,
    shadowRadius: 3,
    elevation: 2,
  },
  titleContainer: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  backButton: {
    width: 36,
    height: 36,
    borderRadius: 10,
    backgroundColor: colors.surfaceAlt,
    alignItems: 'center',
    justifyContent: 'center',
  },
  title: {
    fontSize: 20,
    fontWeight: '800',
    color: colors.primary,
    letterSpacing: 0.3,
  },
  notificationBtn: {
    width: 38,
    height: 38,
    borderRadius: 12,
    backgroundColor: colors.surfaceAlt,
    justifyContent: 'center',
    alignItems: 'center',
    position: 'relative',
  },
  badge: {
    position: 'absolute',
    top: -2,
    right: -2,
    backgroundColor: colors.danger,
    borderRadius: 9,
    minWidth: 18,
    height: 18,
    paddingHorizontal: 4,
    justifyContent: 'center',
    alignItems: 'center',
    borderWidth: 1.5,
    borderColor: colors.surface,
  },
  badgeText: {
    color: '#FFFFFF',
    fontSize: 9,
    fontWeight: '700',
  },
});

export default Header;