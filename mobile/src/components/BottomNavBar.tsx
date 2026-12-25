import React, { useState, useEffect } from 'react';
import {
  View,
  Text,
  StyleSheet,
  TouchableOpacity,
  Platform,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useNavigation, useNavigationState } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import * as Haptics from 'expo-haptics';
import { Ionicons } from '@expo/vector-icons';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { RootStackParamList } from '../types/navigation';
import { VISIBLE_TABS, AppRoute } from '../permissions';
import { AuthService } from '../services/auth';

type NavigationProp = NativeStackNavigationProp<RootStackParamList>;

interface TabItem {
  name: keyof RootStackParamList;
  label: string;
  activeIcon: keyof typeof Ionicons.glyphMap;
  inactiveIcon: keyof typeof Ionicons.glyphMap;
}

const TABS: TabItem[] = [
  {
    name: 'Dashboard',
    label: 'Dashboard',
    activeIcon: 'grid',
    inactiveIcon: 'grid-outline',
  },
  {
    name: 'Products',
    label: 'Inventory',
    activeIcon: 'cube',
    inactiveIcon: 'cube-outline',
  },
  {
    name: 'Transactions',
    label: 'Sales',
    activeIcon: 'receipt',
    inactiveIcon: 'receipt-outline',
  },
  {
    name: 'Reports',
    label: 'Reports',
    activeIcon: 'bar-chart',
    inactiveIcon: 'bar-chart-outline',
  },
  {
    name: 'MemberHome',
    label: 'My SLP',
    activeIcon: 'people',
    inactiveIcon: 'people-outline',
  },
  {
    name: 'Settings',
    label: 'Settings',
    activeIcon: 'settings',
    inactiveIcon: 'settings-outline',
  },
];

interface BottomNavBarProps {
  activeRoute?: keyof RootStackParamList;
}

const BottomNavBar: React.FC<BottomNavBarProps> = ({ activeRoute: propActiveRoute }) => {
  const { colors, mode } = useTheme();
  const insets = useSafeAreaInsets();
  const navigation = useNavigation<NavigationProp>();

  const [userRole, setUserRole] = useState<AppRoute | undefined>(undefined);
  useEffect(() => {
    AuthService.getCurrentUser().then((u) => {
      if (u?.role) setUserRole(u.role as AppRoute);
    });
  }, []);

  // Determine current active route from navigation state if not explicitly provided
  const stateRoute = useNavigationState((state) => {
    if (!state) return undefined;
    const current = state.routes[state.index];
    return current?.name as keyof RootStackParamList | undefined;
  });

  const activeRoute = propActiveRoute || stateRoute || 'Dashboard';

  const visibleTabs = userRole
    ? TABS.filter((t) => VISIBLE_TABS[userRole as keyof typeof VISIBLE_TABS].includes(t.name as AppRoute))
    : TABS;

  // Dynamically calculate bottom spacing depending on navigation type (gesture bar vs 3-button)
  const bottomMargin = insets.bottom > 0 ? insets.bottom : (Platform.OS === 'android' ? 16 : 12);

  const handlePress = (routeName: keyof RootStackParamList) => {
    if (activeRoute !== routeName) {
      try {
        Haptics.selectionAsync();
      } catch {
        // Haptics fallback for environments where it is unsupported
      }
      navigation.navigate(routeName as any);
    }
  };

  const styles = createStyles(colors, bottomMargin, mode);

  return (
    <View style={styles.navContainer}>
      {visibleTabs.map((tab) => {
        const isFocused = activeRoute === tab.name;
        const iconName = isFocused ? tab.activeIcon : tab.inactiveIcon;
        const iconColor = isFocused ? colors.primary : colors.textPlaceholder;
        const labelColor = isFocused ? colors.primary : colors.textMuted;

        return (
          <TouchableOpacity
            key={tab.name}
            style={styles.tabButton}
            activeOpacity={0.7}
            onPress={() => handlePress(tab.name)}
            accessibilityRole="button"
            accessibilityState={{ selected: isFocused }}
            accessibilityLabel={tab.label}
          >
            <Ionicons
              name={iconName}
              size={22}
              color={iconColor}
            />
            <Text
              style={[
                styles.tabLabel,
                { color: labelColor },
                isFocused && styles.tabLabelFocused,
              ]}
              numberOfLines={1}
              allowFontScaling={false}
            >
              {tab.label}
            </Text>
          </TouchableOpacity>
        );
      })}
    </View>
  );
};

const createStyles = (colors: ThemeColors, bottomMargin: number, mode: string) =>
  StyleSheet.create({
    navContainer: {
      position: 'absolute',
      bottom: bottomMargin,
      left: 16,
      right: 16,
      backgroundColor: mode === 'dark' ? 'rgba(24, 33, 28, 0.88)' : 'rgba(255, 255, 255, 0.88)',
      borderRadius: 20,
      height: 64,
      borderWidth: 1,
      borderColor: mode === 'dark' ? 'rgba(43, 58, 49, 0.7)' : 'rgba(229, 231, 235, 0.85)',
      overflow: 'hidden',
      ...Platform.select({
        ios: {
          shadowColor: '#000000',
          shadowOffset: { width: 0, height: 8 },
          shadowOpacity: 0.08,
          shadowRadius: 16,
        },
        android: {
          elevation: 0,
        },
      }),
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'space-around',
      paddingHorizontal: 4,
      paddingTop: 6,
      paddingBottom: 4,
    },
    tabButton: {
      flex: 1,
      alignItems: 'center',
      justifyContent: 'center',
      paddingVertical: 4,
      paddingHorizontal: 2,
    },
    tabLabel: {
      fontSize: 10,
      fontWeight: '600',
      letterSpacing: -0.2,
      marginTop: 2,
      marginBottom: 1,
      textAlign: 'center',
    },
    tabLabelFocused: {
      fontWeight: '700',
    },
  });

export default BottomNavBar;