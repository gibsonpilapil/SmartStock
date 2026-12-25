import React, { useState, useEffect } from 'react';
import { NavigationContainer, DefaultTheme, DarkTheme, createNavigationContainerRef } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { ActivityIndicator, View } from 'react-native';
import { StatusBar } from 'expo-status-bar';
import LoginScreen from './src/screens/LoginScreen';
import ChangePasswordScreen from './src/screens/ChangePasswordScreen';
import DashboardScreen from './src/screens/DashboardScreen';
import POSScreen from './src/screens/POSScreen';
import ProductsScreen from './src/screens/ProductsScreen';
import TransactionScreen from './src/screens/TransactionScreen';
import ReportsScreen from './src/screens/ReportsScreen';
import MemberHomeScreen from './src/screens/MemberHomeScreen';
import CheckoutScreen from './src/screens/CheckoutScreen';
import RecordPurchaseScreen from './src/screens/RecordPurchaseScreen';
import SettingsScreen from './src/screens/SettingsScreen';
import { RootStackParamList } from './src/types/navigation';
import { AuthService } from './src/services/auth';
import { User } from './src/types/user';
import { ThemeProvider, useTheme } from './src/theme/ThemeContext';
import { ToastProvider } from './src/components/ui/Toast';
import { SafeAreaProvider } from 'react-native-safe-area-context';

const Stack = createNativeStackNavigator<RootStackParamList>();
export const navigationRef = createNavigationContainerRef<RootStackParamList>();

export const AppContent: React.FC = () => {
  const { colors, mode } = useTheme();
  const [isLoading, setIsLoading] = useState(true);
  const [user, setUser] = useState<User | null>(null);
  const [isLoggedIn, setIsLoggedIn] = useState<boolean>(false);
  const [isForced, setIsForced] = useState<boolean>(false);

  const navTheme = {
    ...(mode === 'dark' ? DarkTheme : DefaultTheme),
    colors: {
      ...(mode === 'dark' ? DarkTheme.colors : DefaultTheme.colors),
      background: colors.background,
      card: colors.surface,
      text: colors.textPrimary,
      border: colors.border,
      primary: colors.primary,
    },
  };

  useEffect(() => {
    checkAuthState();
  }, []);

  useEffect(() => {
    const unsubscribe = AuthService.subscribe((event) => {
      if (event.type === 'password_change_required') {
        setUser(event.user);
        setIsForced(true);
        setIsLoggedIn(true);
      } else if (event.type === 'session_expired' || event.type === 'logout') {
        setUser(null);
        setIsLoggedIn(false);
        setIsForced(false);
      } else if (event.type === 'change') {
        setUser(event.user);
        setIsForced(false);
        setIsLoggedIn(true);
      } else if (event.type === 'login') {
        setUser(event.user);
        setIsLoggedIn(true);
        setIsForced(event.forced);
      }
    });

    return () => {
      unsubscribe();
    };
  }, []);

  const checkAuthState = async () => {
    try {
      const loggedIn = await AuthService.isLoggedIn();
      if (loggedIn) {
        let currentUser = await AuthService.getCurrentUser();
        try {
          const freshUser = await AuthService.fetchCurrentUser();
          if (freshUser) {
            currentUser = freshUser;
          }
        } catch (fetchError) {
          // If session was revoked (401 clears storage), isLoggedIn() is false
          const stillLoggedIn = await AuthService.isLoggedIn();
          if (!stillLoggedIn) {
            setUser(null);
            setIsLoggedIn(false);
            setIsForced(false);
            return;
          }
          // Server network failures don't silently clear forced flag
          console.warn('Could not refresh user from backend on startup:', fetchError);
        }

        if (currentUser) {
          const forced = Boolean(currentUser.must_change_password);
          setUser(currentUser);
          setIsLoggedIn(true);
          setIsForced(forced);
        } else {
          setUser(null);
          setIsLoggedIn(false);
          setIsForced(false);
        }
      } else {
        setUser(null);
        setIsLoggedIn(false);
        setIsForced(false);
      }
    } catch (error) {
      console.error('Error checking auth state:', error);
      setUser(null);
      setIsLoggedIn(false);
      setIsForced(false);
    } finally {
      setIsLoading(false);
    }
  };

  if (isLoading) {
    return (
      <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: colors.background }}>
        <ActivityIndicator size="large" color={colors.primary} />
      </View>
    );
  }

  const initialRoute = AuthService.resolveAuthRoute(isLoggedIn, user);

  return (
    <View style={{ flex: 1, backgroundColor: colors.background }}>
      <StatusBar style={mode === 'dark' ? 'light' : 'dark'} />
      <NavigationContainer
        ref={navigationRef}
        theme={navTheme}
      >
        <Stack.Navigator
          screenOptions={{
            headerShown: false,
            animation: 'fade',
            contentStyle: { backgroundColor: colors.background },
          }}
          initialRouteName={initialRoute}
        >
          {!isLoggedIn || !user ? (
            <Stack.Group key="auth" navigationKey="auth">
              <Stack.Screen name="Login" component={LoginScreen} />
            </Stack.Group>
          ) : isForced ? (
            <Stack.Group key="forced" navigationKey="forced">
              <Stack.Screen
                name="ChangePassword"
                component={ChangePasswordScreen}
                options={{ gestureEnabled: false }}
              />
            </Stack.Group>
          ) : (
            <Stack.Group
              key={`app-${user.role || 'Staff'}`}
              navigationKey={`app-${user.role || 'Staff'}`}
            >
              {user.role === 'Member' ? (
                <>
                  <Stack.Screen name="MemberHome" component={MemberHomeScreen} />
                  <Stack.Screen name="Settings" component={SettingsScreen} />
                </>
              ) : (
                <>
                  <Stack.Screen name="Dashboard" component={DashboardScreen} />
                  <Stack.Screen name="POS" component={POSScreen} />
                  <Stack.Screen name="Checkout" component={CheckoutScreen} />
                  <Stack.Screen name="Products" component={ProductsScreen} />
                  <Stack.Screen name="RecordPurchase" component={RecordPurchaseScreen} />
                  <Stack.Screen name="Transactions" component={TransactionScreen} />
                  <Stack.Screen name="Reports" component={ReportsScreen} />
                  <Stack.Screen name="MemberHome" component={MemberHomeScreen} />
                  <Stack.Screen name="Settings" component={SettingsScreen} />
                </>
              )}
            </Stack.Group>
          )}
        </Stack.Navigator>
      </NavigationContainer>
    </View>
  );
}

export default function App(): React.JSX.Element {
  return (
    <SafeAreaProvider>
      <ThemeProvider>
        <ToastProvider>
          <AppContent />
        </ToastProvider>
      </ThemeProvider>
    </SafeAreaProvider>
  );
}