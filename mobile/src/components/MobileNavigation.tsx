import React, { useState, useEffect } from 'react';
import {
  View,
  Text,
  StyleSheet,
  TouchableOpacity,
  Modal,
  Animated,
  Dimensions,
  ScrollView,
  Image,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useNavigation, CommonActions } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { RootStackParamList } from '../types/navigation';
import { AuthService } from '../services/auth';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { AppIcon } from './ui/AppIcon';
import { VISIBLE_TABS, AppRoute } from '../permissions';

type NavigationProp = NativeStackNavigationProp<RootStackParamList>;

interface MobileNavigationProps {
  visible: boolean;
  onClose: () => void;
  userInfo: {
    name: string;
    role: string;
    avatar?: string;
  };
}

type RouteName = keyof RootStackParamList;

interface MenuItem {
  icon: keyof typeof import('@expo/vector-icons').Ionicons.glyphMap;
  label: string;
  route: RouteName;
}

const { width, height } = Dimensions.get('window');

const MobileNavigation: React.FC<MobileNavigationProps> = ({ visible, onClose, userInfo }) => {
  const insets = useSafeAreaInsets();
  const navigation = useNavigation<NavigationProp>();
  const { colors } = useTheme();
  const styles = createStyles(colors);
  const navState = navigation.getState();
  const activeRoute = navState?.routes[navState.index]?.name;
  const [slideAnim] = useState(new Animated.Value(-width));

  useEffect(() => {
    if (visible) {
      Animated.timing(slideAnim, {
        toValue: 0,
        duration: 300,
        useNativeDriver: true,
      }).start();
    } else {
      Animated.timing(slideAnim, {
        toValue: -width,
        duration: 300,
        useNativeDriver: true,
      }).start();
    }
  }, [visible]);

const menuItems: MenuItem[] = [
  { icon: 'grid-outline', label: 'Dashboard', route: 'Dashboard' },
  { icon: 'cube-outline', label: 'Inventory', route: 'Products' },
  { icon: 'swap-vertical-outline', label: 'Transactions', route: 'Transactions' },
  { icon: 'bar-chart-outline', label: 'Reports', route: 'Reports' },
  { icon: 'people-outline', label: 'My SLP', route: 'MemberHome' },
  { icon: 'settings-outline', label: 'Settings', route: 'Settings' },
];

  const handleNavigation = (route: RouteName) => {
    onClose();
    (navigation as any).navigate(route);
  };

  const handleLogout = async () => {
    onClose();
    try {
      await AuthService.logout();
      // Use CommonActions.reset to clear the entire navigation state
      navigation.dispatch(
        CommonActions.reset({
          index: 0,
          routes: [{ name: 'Login' }],
        })
      );
    } catch (error) {
      console.error('Logout error:', error);
    }
  };

  return (
    <Modal
      visible={visible}
      transparent
      animationType="none"
      onRequestClose={onClose}
    >
      <View style={styles.overlay}>
        <TouchableOpacity style={styles.overlayBackground} onPress={onClose} />
        
        <Animated.View style={[styles.drawer, { transform: [{ translateX: slideAnim }] }]}>
          <View style={[styles.drawerHeader, { paddingTop: Math.max(insets.top, 20) + 12 }]}>
            <View style={styles.logoSection}>
              <Image
                source={require('../../assets/logo.png')}
                style={styles.drawerLogo}
                resizeMode="contain"
              />
              <View>
                <Text style={styles.brandName}>SMARTSTOCK</Text>
                <Text style={styles.brandSubtitle}>Inventory & Sales Management</Text>
              </View>
            </View>
            <TouchableOpacity onPress={onClose} style={styles.closeBtn} hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}>
              <AppIcon name="close" size={18} color={colors.textSecondary} />
            </TouchableOpacity>
          </View>

          <View style={styles.userSection}>
            <View style={styles.userAvatar}>
              <Text style={styles.userAvatarText}>
                {userInfo.name?.charAt(0).toUpperCase() || 'U'}
              </Text>
            </View>
            <View style={styles.userInfoContainer}>
              <Text style={styles.userName}>{userInfo.name || 'User'}</Text>
              <Text style={styles.userRole}>{userInfo.role || 'Staff'}</Text>
            </View>
          </View>

          <ScrollView style={styles.menuList} showsVerticalScrollIndicator={false}>
            {menuItems
              .filter((item) =>
                !userInfo.role ||
                VISIBLE_TABS[userInfo.role as keyof typeof VISIBLE_TABS]?.includes(item.route as AppRoute)
              )
              .map((item, index) => {
              const isActive = item.route === activeRoute;
              return (
              <TouchableOpacity
                key={index}
                style={[styles.menuItem, isActive && styles.menuItemActive]}
                onPress={() => handleNavigation(item.route)}
                activeOpacity={0.7}
              >
                <View style={styles.menuIcon}>
                  <AppIcon
                    name={item.icon}
                    size={20}
                    color={isActive ? colors.textOnHeader : colors.textSecondary}
                  />
                </View>
                <Text style={[styles.menuLabel, isActive && styles.menuLabelActive]}>{item.label}</Text>
                <Text style={styles.menuArrow}>›</Text>
              </TouchableOpacity>
              );
            })}
          </ScrollView>

          <View style={styles.drawerFooter}>
            <TouchableOpacity 
              style={styles.logoutBtn} 
              onPress={handleLogout}
              activeOpacity={0.8}
            >
              <AppIcon name="log-out-outline" size={18} color={colors.dangerText} />
              <Text style={styles.logoutText}>Logout</Text>
            </TouchableOpacity>
          </View>
        </Animated.View>
      </View>
    </Modal>
  );
};

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
  overlay: {
    flex: 1,
    flexDirection: 'row',
  },
  overlayBackground: {
    flex: 1,
    backgroundColor: colors.overlay,
  },
  drawer: {
    position: 'absolute',
    left: 0,
    top: 0,
    bottom: 0,
    width: width * 0.8,
    maxWidth: 320,
    backgroundColor: colors.surface,
    shadowColor: '#000',
    shadowOffset: { width: 2, height: 0 },
    shadowOpacity: 0.25,
    shadowRadius: 10,
    elevation: 10,
  },
  drawerHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    padding: 20,
    paddingTop: 50,
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
    backgroundColor: colors.surfaceAlt,
  },
  logoSection: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  drawerLogo: {
    width: 42,
    height: 42,
    marginRight: 12,
  },
  logoIcon: {
    fontSize: 32,
    marginRight: 12,
  },
  logoBadge: {
    width: 40,
    height: 40,
    borderRadius: 10,
    backgroundColor: colors.primary,
    justifyContent: 'center',
    alignItems: 'center',
    marginRight: 12,
  },
  brandName: {
    fontSize: 18,
    fontWeight: '700',
    color: colors.primary,
    letterSpacing: 1,
  },
  brandSubtitle: {
    fontSize: 10,
    color: colors.textMuted,
  },
  closeBtn: {
    width: 32,
    height: 32,
    borderRadius: 16,
    backgroundColor: colors.surfaceAlt,
    justifyContent: 'center',
    alignItems: 'center',
  },
  closeBtnText: {
    fontSize: 16,
    color: colors.textSecondary,
    fontWeight: '600',
  },
  userSection: {
    flexDirection: 'row',
    alignItems: 'center',
    padding: 20,
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
    backgroundColor: colors.surface,
  },
  userAvatar: {
    width: 48,
    height: 48,
    borderRadius: 24,
    backgroundColor: colors.primary,
    justifyContent: 'center',
    alignItems: 'center',
    marginRight: 12,
  },
  userAvatarText: {
    fontSize: 20,
    fontWeight: '700',
    color: colors.textOnHeader,
  },
  userInfoContainer: {
    flex: 1,
  },
  userName: {
    fontSize: 16,
    fontWeight: '600',
    color: colors.textPrimary,
  },
  userRole: {
    fontSize: 12,
    color: colors.textMuted,
    marginTop: 2,
  },
  menuList: {
    flex: 1,
    paddingVertical: 8,
    backgroundColor: colors.surface,
  },
  menuItem: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: 14,
    paddingHorizontal: 20,
    marginHorizontal: 12,
    marginVertical: 2,
    borderRadius: 10,
  },
  menuItemActive: {
    backgroundColor: colors.primary,
  },
  menuIcon: {
    fontSize: 20,
    marginRight: 16,
    width: 32,
    textAlign: 'center',
  },
  menuLabel: {
    flex: 1,
    fontSize: 16,
    color: colors.textSecondary,
    fontWeight: '500',
  },
  menuLabelActive: {
    color: colors.textOnHeader,
    fontWeight: '700',
  },
  menuArrow: {
    fontSize: 24,
    color: colors.textPlaceholder,
    fontWeight: '300',
  },
  drawerFooter: {
    padding: 20,
    borderTopWidth: 1,
    borderTopColor: colors.border,
    backgroundColor: colors.surface,
  },
  logoutBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 14,
    backgroundColor: colors.dangerBg,
    borderRadius: 12,
  },
  logoutIcon: {
    fontSize: 18,
    marginRight: 8,
  },
  logoutText: {
    fontSize: 16,
    fontWeight: '600',
    color: colors.dangerText,
  },
});

export default MobileNavigation;