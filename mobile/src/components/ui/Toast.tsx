// src/components/ui/Toast.tsx
// Lightweight non-blocking feedback system.
// Usage inside any component: const toast = useToast(); toast.show('Saved', 'success');

import React, { useState, useEffect, useRef, createContext, useContext, useCallback } from 'react';
import {
  View,
  Text,
  StyleSheet,
  Animated,
  Dimensions,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { AppIcon } from './AppIcon';
import { useTheme } from '../../theme/ThemeContext';

export type ToastType = 'success' | 'error' | 'info';

interface ToastData {
  id: number;
  message: string;
  type: ToastType;
}

interface ToastContextValue {
  show: (message: string, type?: ToastType) => void;
}

const ToastContext = createContext<ToastContextValue>({ show: () => {} });

export const useToast = () => useContext(ToastContext);

const ICONS: Record<ToastType, keyof typeof import('@expo/vector-icons').Ionicons.glyphMap> = {
  success: 'checkmark-circle',
  error: 'alert-circle',
  info: 'information-circle',
};

export const ToastProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const { colors } = useTheme();
  const [toast, setToast] = useState<ToastData | null>(null);
  const anim = useRef(new Animated.Value(0)).current;
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const idRef = useRef(0);

  const show = useCallback((message: string, type: ToastType = 'info') => {
    if (timer.current) clearTimeout(timer.current);
    setToast({ id: ++idRef.current, message, type });
    Animated.timing(anim, { toValue: 1, duration: 200, useNativeDriver: true }).start();
    timer.current = setTimeout(() => {
      Animated.timing(anim, { toValue: 0, duration: 200, useNativeDriver: true }).start(() =>
        setToast(null)
      );
    }, 2500);
  }, [anim]);

  useEffect(() => () => { if (timer.current) clearTimeout(timer.current); }, []);

  const insets = useSafeAreaInsets();
  const typeColor =
    toast?.type === 'success' ? colors.success
    : toast?.type === 'error' ? colors.danger
    : colors.info;

  return (
    <ToastContext.Provider value={{ show }}>
      {children}
      {toast && (
        <Animated.View
          pointerEvents="none"
          style={[
            styles.container,
            {
              top: insets.top + 8,
              opacity: anim,
              transform: [{
                translateY: anim.interpolate({ inputRange: [0, 1], outputRange: [-20, 0] }),
              }],
            },
          ]}
        >
          <View style={[styles.toast, { backgroundColor: colors.surface }, shadowStyle]}>
            <View style={[styles.iconWrap, { backgroundColor: typeColor + '20' }]}>
              <AppIcon name={ICONS[toast.type]} size={16} color={typeColor} />
            </View>
            <Text style={[styles.message, { color: colors.textPrimary }]} numberOfLines={2}>
              {toast.message}
            </Text>
          </View>
        </Animated.View>
      )}
    </ToastContext.Provider>
  );
};

const shadowStyle = {
  shadowColor: '#000000',
  shadowOffset: { width: 0, height: 4 },
  shadowOpacity: 0.15,
  shadowRadius: 12,
  elevation: 8,
};

const styles = StyleSheet.create({
  container: {
    position: 'absolute',
    left: 16,
    right: 16,
    zIndex: 9999,
    alignItems: 'center',
  },
  toast: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: 14,
    paddingVertical: 10,
    borderRadius: 12,
    maxWidth: Dimensions.get('window').width - 32,
    borderWidth: 1,
    borderColor: 'rgba(0,0,0,0.06)',
  },
  iconWrap: {
    width: 28,
    height: 28,
    borderRadius: 14,
    justifyContent: 'center',
    alignItems: 'center',
    marginRight: 10,
  },
  message: {
    flexShrink: 1,
    fontSize: 14,
    fontWeight: '500',
  },
});
