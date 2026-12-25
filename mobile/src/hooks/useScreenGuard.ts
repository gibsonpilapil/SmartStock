import { useEffect } from 'react';
import { useNavigation } from '@react-navigation/native';
import { AuthService } from '../services/auth';
import { canAccess, HOME_ROUTE, AppRoute } from '../permissions';
import { RootStackParamList } from '../types/navigation';

/**
 * Client-side defense-in-depth: redirect to the user's home route if they
 * land on a screen their role is not allowed to view. The backend remains the
 * source of truth (every API enforces roles), but this prevents a deep link
 * or a stray navigation.navigate() from rendering a forbidden screen.
 */
export const useScreenGuard = (route: AppRoute) => {
  const navigation = useNavigation();

  useEffect(() => {
    let active = true;
    AuthService.isLoggedIn().then(async (loggedIn) => {
      if (!active) return;
      if (!loggedIn) {
        (navigation as any).reset({
          index: 0,
          routes: [{ name: 'Login' }],
        });
        return;
      }
      const user = await AuthService.getCurrentUser();
      if (!active || !user?.role) return;
      if (user.must_change_password) {
        (navigation as any).reset({
          index: 0,
          routes: [{ name: 'ChangePassword' }],
        });
        return;
      }
      if (!canAccess(user.role as any, route)) {
        const home = HOME_ROUTE[user.role as keyof typeof HOME_ROUTE] ?? 'Dashboard';
        (navigation as any).reset({
          index: 0,
          routes: [{ name: home as keyof RootStackParamList }],
        });
      }
    });
    return () => {
      active = false;
    };
  }, [navigation, route]);
};
