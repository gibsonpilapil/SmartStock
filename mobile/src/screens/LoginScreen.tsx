import React, { useState, useRef, useEffect } from 'react';
import {
  View,
  Text,
  TextInput,
  TouchableOpacity,
  StyleSheet,
  ScrollView,
  KeyboardAvoidingView,
  Platform,
  Animated,
  ActivityIndicator,
  Image,
  Alert,
} from 'react-native';
import { useNavigation } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { RootStackParamList } from '../types/navigation';
import { HOME_ROUTE, AppRoute } from '../permissions';
import { AuthService } from '../services/auth';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { AppIcon } from '../components/ui/AppIcon';

type LoginScreenNavigationProp = NativeStackNavigationProp<RootStackParamList, 'Login'>;

interface AlertState {
  message: string;
  type: 'success' | 'error';
}

const LoginScreen: React.FC = () => {
  const { colors, mode } = useTheme();
  const styles = createStyles(colors, mode);
  const navigation = useNavigation<LoginScreenNavigationProp>();
  const [email, setEmail] = useState<string>('');
  const [password, setPassword] = useState<string>('');
  const [showPassword, setShowPassword] = useState<boolean>(false);
  const [loading, setLoading] = useState<boolean>(false);
  const [alert, setAlert] = useState<AlertState | null>(null);
  const timerRef = useRef<NodeJS.Timeout | null>(null);

  useEffect(() => {
    return () => {
      if (timerRef.current) {
        clearTimeout(timerRef.current);
      }
    };
  }, []);

  const scaleValue = new Animated.Value(1);

  const animateButton = (): void => {
    Animated.sequence([
      Animated.timing(scaleValue, {
        toValue: 0.95,
        duration: 100,
        useNativeDriver: true,
      }),
      Animated.timing(scaleValue, {
        toValue: 1,
        duration: 100,
        useNativeDriver: true,
      }),
    ]).start();
  };

  const validateForm = (): boolean => {
    if (!email || !password) {
      setAlert({ message: 'Please fill in all required fields', type: 'error' });
      return false;
    }

    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(email)) {
      setAlert({ message: 'Please enter a valid email address', type: 'error' });
      return false;
    }

    if (password.length < 6) {
      setAlert({ message: 'Password must be at least 6 characters', type: 'error' });
      return false;
    }

    return true;
  };

  const handleSubmit = async (): Promise<void> => {
    animateButton();
    
    if (!validateForm()) return;

    setLoading(true);
    setAlert(null);

    try {
      const { user } = await AuthService.login({
        email,
        password,
      });

      if (user.must_change_password) {
        setAlert({
          message: 'Temporary password detected. Password change required.',
          type: 'error',
        });
      } else {
        setAlert({ message: `Welcome back, ${user.name}!`, type: 'success' });
      }

      timerRef.current = setTimeout(() => {
        try {
          if (navigation.isFocused()) {
            const targetRoute = AuthService.resolveAuthRoute(true, user);
            navigation.reset({
              index: 0,
              routes: [{ name: targetRoute }],
            });
          }
        } catch {
          // Handled by root auth state navigator transition
        }
      }, 1000);
    } catch (error: any) {
      setAlert({ 
        message: error.message || 'Invalid credentials. Please try again.', 
        type: 'error' 
      });
    } finally {
      setLoading(false);
    }
  };

  const handleForgotPassword = (): void => {
    Alert.alert(
      'Password Recovery',
      'To reset your password, please contact your store Administrator directly.\n\nYour Admin will verify your identity and set a temporary recovery password. You will be prompted to change it when you log in.',
      [{ text: 'Understood', style: 'default' }]
    );
  };

  return (
    <KeyboardAvoidingView 
      behavior={Platform.OS === 'ios' ? 'padding' : 'height'}
      style={styles.container}
    >
      <ScrollView 
        contentContainerStyle={styles.scrollContent}
        showsVerticalScrollIndicator={false}
      >
        <View style={styles.headerSection}>
          <View style={styles.logoContainer}>
            <Image
              source={require('../../assets/logo.png')}
              style={styles.logoImage}
              resizeMode="contain"
            />
          </View>
          <Text style={styles.brandTitle}>SMARTSTOCK</Text>
          <Text style={styles.brandSubtitle}>Inventory & Sales Management</Text>
        </View>

        <View style={styles.formContainer}>
          <Text style={styles.formTitle}>Sign In</Text>
          <Text style={styles.formSub}>Enter your credentials to manage inventory</Text>

          {alert && (
            <View style={[
              styles.alert,
              alert.type === 'success' ? styles.alertSuccess : styles.alertError
            ]}>
              <AppIcon
                name={alert.type === 'success' ? 'checkmark-circle' : 'alert-circle'}
                size={18}
                color="#FFFFFF"
              />
              <Text style={styles.alertMessage}>{alert.message}</Text>
            </View>
          )}

          <View style={styles.inputGroup}>
            <Text style={styles.formLabel}>Email Address</Text>
            <View style={styles.inputWrapper}>
              <AppIcon name="mail-outline" size={18} color={colors.textMuted} style={{ marginRight: 10 }} />
              <TextInput
                style={styles.formInput}
                placeholder="manager@smart.stock"
                placeholderTextColor={colors.textPlaceholder}
                value={email}
                onChangeText={setEmail}
                keyboardType="email-address"
                autoCapitalize="none"
              />
            </View>
          </View>

          <View style={styles.inputGroup}>
            <Text style={styles.formLabel}>Password</Text>
            <View style={styles.inputWrapper}>
              <AppIcon name="lock-closed-outline" size={18} color={colors.textMuted} style={{ marginRight: 10 }} />
              <TextInput
                style={styles.formInput}
                placeholder="Enter password"
                placeholderTextColor={colors.textPlaceholder}
                value={password}
                onChangeText={setPassword}
                secureTextEntry={!showPassword}
              />
              <TouchableOpacity 
                onPress={() => setShowPassword(!showPassword)}
                hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}
              >
                <AppIcon 
                  name={showPassword ? 'eye-off-outline' : 'eye-outline'} 
                  size={18} 
                  color={colors.textPlaceholder} 
                />
              </TouchableOpacity>
            </View>
          </View>

          <Animated.View style={[styles.buttonContainer, { transform: [{ scale: scaleValue }] }]}>
            <TouchableOpacity
              style={styles.loginButton}
              onPress={handleSubmit}
              disabled={loading}
              activeOpacity={0.8}
            >
              {loading ? (
                <View style={styles.loadingContent}>
                  <ActivityIndicator size="small" color="#fff" />
                  <Text style={styles.buttonText}>Signing in...</Text>
                </View>
              ) : (
                <Text style={styles.buttonText}>Sign In</Text>
              )}
            </TouchableOpacity>
          </Animated.View>

          <TouchableOpacity
            style={styles.forgotButton}
            onPress={handleForgotPassword}
            disabled={loading}
            activeOpacity={0.7}
            accessibilityRole="button"
            accessibilityLabel="Forgot Password"
          >
            <Text style={styles.forgotButtonText}>Forgot Password? Contact Admin</Text>
          </TouchableOpacity>
        </View>
      </ScrollView>
    </KeyboardAvoidingView>
  );
};

const createStyles = (colors: ThemeColors, mode: 'light' | 'dark') =>
  StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: mode === 'dark' ? colors.background : '#2D5F3F',
  },
  scrollContent: {
    flexGrow: 1,
  },
  headerSection: {
    alignItems: 'center',
    justifyContent: 'center',
    paddingTop: 60,
    paddingBottom: 36,
    paddingHorizontal: 20,
  },
  logoContainer: {
    marginBottom: 16,
    alignItems: 'center',
    justifyContent: 'center',
  },
  logoImage: {
    width: 88,
    height: 88,
  },
  storeIconBadge: {
    width: 72,
    height: 72,
    borderRadius: 20,
    backgroundColor: mode === 'dark' ? colors.surfaceAlt : 'rgba(255, 255, 255, 0.18)',
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.25)',
    justifyContent: 'center',
    alignItems: 'center',
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.15,
    shadowRadius: 8,
    elevation: 4,
  },
  brandTitle: {
    fontSize: 22,
    fontWeight: '800',
    color: '#FFFFFF',
    marginBottom: 4,
    letterSpacing: 1.5,
  },
  brandSubtitle: {
    fontSize: 13,
    color: 'rgba(255, 255, 255, 0.8)',
    fontWeight: '500',
  },
  formContainer: {
    flex: 1,
    backgroundColor: colors.surface,
    padding: 24,
    borderTopLeftRadius: 28,
    borderTopRightRadius: 28,
    borderWidth: 1,
    borderColor: colors.border,
  },
  formTitle: {
    fontSize: 22,
    fontWeight: '700',
    color: colors.textPrimary,
    marginBottom: 4,
  },
  formSub: {
    fontSize: 13,
    color: colors.textMuted,
    marginBottom: 20,
  },
  alert: {
    flexDirection: 'row',
    alignItems: 'center',
    padding: 12,
    borderRadius: 10,
    marginBottom: 16,
    gap: 8,
  },
  alertSuccess: {
    backgroundColor: '#10b981',
  },
  alertError: {
    backgroundColor: '#ef4444',
  },
  alertMessage: {
    flex: 1,
    fontSize: 13,
    color: '#fff',
    fontWeight: '500',
  },
  inputGroup: {
    marginBottom: 16,
  },
  formLabel: {
    marginBottom: 6,
    fontWeight: '600',
    color: colors.textSecondary,
    fontSize: 13,
  },
  inputWrapper: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.inputBg,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 12,
    paddingHorizontal: 12,
  },
  formInput: {
    flex: 1,
    fontSize: 14,
    color: colors.textPrimary,
    paddingVertical: 12,
  },
  buttonContainer: {
    marginTop: 8,
    marginBottom: 20,
  },
  loginButton: {
    backgroundColor: colors.primary,
    paddingVertical: 14,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
    shadowColor: colors.primary,
    shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.2,
    shadowRadius: 4,
    elevation: 2,
  },
  loadingContent: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  buttonText: {
    color: '#fff',
    fontSize: 15,
    fontWeight: '700',
  },
  forgotButton: {
    alignItems: 'center',
    paddingVertical: 10,
    marginTop: 4,
  },
  forgotButtonText: {
    color: colors.textMuted,
    fontSize: 13,
    fontWeight: '600',
    textDecorationLine: 'underline',
  },
});

export default LoginScreen;