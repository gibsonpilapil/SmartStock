import React, { useState, useEffect, useRef } from 'react';
import {
  View,
  Text,
  TextInput,
  TouchableOpacity,
  StyleSheet,
  ScrollView,
  KeyboardAvoidingView,
  Platform,
  ActivityIndicator,
  BackHandler,
  Alert,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useNavigation } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { RootStackParamList } from '../types/navigation';
import { AuthService } from '../services/auth';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { AppIcon } from '../components/ui/AppIcon';
import { useToast } from '../components/ui/Toast';
import { HOME_ROUTE, AppRoute } from '../permissions';

type ChangePasswordNavProp = NativeStackNavigationProp<RootStackParamList, 'ChangePassword'>;

const ChangePasswordScreen: React.FC = () => {
  const insets = useSafeAreaInsets();
  const { colors, mode } = useTheme();
  const toast = useToast();
  const navigation = useNavigation<ChangePasswordNavProp>();
  const styles = createStyles(colors, mode);

  const [currentPassword, setCurrentPassword] = useState<string>('');
  const [newPassword, setNewPassword] = useState<string>('');
  const [confirmPassword, setConfirmPassword] = useState<string>('');

  const [showCurrent, setShowCurrent] = useState<boolean>(false);
  const [showNew, setShowNew] = useState<boolean>(false);
  const [showConfirm, setShowConfirm] = useState<boolean>(false);

  const [loading, setLoading] = useState<boolean>(false);
  const [logoutLoading, setLogoutLoading] = useState<boolean>(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  // Lock navigation to this screen - prevent hardware back button
  useEffect(() => {
    const onBackPress = () => {
      // Prevent Android hardware back button
      return true;
    };
    const backSubscription = BackHandler.addEventListener('hardwareBackPress', onBackPress);

    return () => {
      backSubscription.remove();
    };
  }, []);

  const validate = (): string | null => {
    if (!currentPassword.trim()) {
      return 'Please enter your temporary or current password';
    }
    if (!newPassword) {
      return 'Please enter your new password';
    }
    if (newPassword.length < 8) {
      return 'New password must be at least 8 characters long';
    }
    if (newPassword.toLowerCase().trim() === 'password') {
      return 'The new password cannot be the temporary default "password"';
    }
    if (newPassword === currentPassword) {
      return 'The new password must be different from your current password';
    }
    if (newPassword !== confirmPassword) {
      return 'New password and confirmation do not match';
    }
    return null;
  };

  const handleUpdate = async () => {
    if (loading || logoutLoading) return; // Prevent double submits

    setErrorMessage(null);
    const validationError = validate();
    if (validationError) {
      setErrorMessage(validationError);
      return;
    }

    setLoading(true);
    try {
      const updatedUser = await AuthService.updatePassword({
        current_password: currentPassword,
        password: newPassword,
        password_confirmation: confirmPassword,
      });

      toast.show('Password changed successfully!', 'success');

      try {
        if (navigation.isFocused()) {
          const home: AppRoute = HOME_ROUTE[updatedUser.role as keyof typeof HOME_ROUTE] ?? 'Dashboard';
          navigation.reset({
            index: 0,
            routes: [{ name: home as keyof RootStackParamList }],
          });
        }
      } catch {}
    } catch (error: any) {
      setErrorMessage(error.message || 'Failed to update password. Please try again.');
    } finally {
      setLoading(false);
    }
  };

  const handleLogout = () => {
    if (loading || logoutLoading) return;

    Alert.alert(
      'Sign Out',
      'Are you sure you want to sign out? You will need to change your temporary password next time you sign in.',
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Sign Out',
          style: 'destructive',
          onPress: async () => {
            setLogoutLoading(true);
            try {
              await AuthService.logout();
              try {
                if (navigation.isFocused()) {
                  navigation.reset({
                    index: 0,
                    routes: [{ name: 'Login' }],
                  });
                }
              } catch {}
            } catch (err: any) {
              setLogoutLoading(false);
              toast.show('Error during sign out', 'error');
            }
          },
        },
      ]
    );
  };

  return (
    <KeyboardAvoidingView
      behavior={Platform.OS === 'ios' ? 'padding' : 'height'}
      style={[styles.container, { paddingTop: insets.top, paddingBottom: insets.bottom }]}
    >
      <ScrollView
        contentContainerStyle={styles.scrollContent}
        keyboardShouldPersistTaps="handled"
        showsVerticalScrollIndicator={false}
      >
        <View style={styles.header}>
          <View style={styles.badgeContainer}>
            <AppIcon name="lock-closed" size={32} color="#FFFFFF" />
          </View>
          <Text style={styles.title}>Password Change Required</Text>
          <Text style={styles.subtitle}>
            Your temporary password must be replaced before accessing your account.
          </Text>
        </View>

        <View style={styles.formCard}>
          {errorMessage && (
            <View style={styles.alertError}>
              <AppIcon name="alert-circle" size={18} color="#FFFFFF" />
              <Text style={styles.alertErrorText}>{errorMessage}</Text>
            </View>
          )}

          {/* Current / Temporary Password */}
          <View style={styles.inputGroup}>
            <Text style={styles.label}>Current / Temporary Password</Text>
            <View style={styles.inputWrapper}>
              <AppIcon name="key-outline" size={18} color={colors.textMuted} style={styles.inputIcon} />
              <TextInput
                style={styles.input}
                placeholder="Enter current or temporary password"
                placeholderTextColor={colors.textPlaceholder}
                value={currentPassword}
                onChangeText={setCurrentPassword}
                secureTextEntry={!showCurrent}
                autoCapitalize="none"
                editable={!loading && !logoutLoading}
              />
              <TouchableOpacity
                onPress={() => setShowCurrent(!showCurrent)}
                hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}
                accessibilityLabel={showCurrent ? 'Hide current password' : 'Show current password'}
              >
                <AppIcon
                  name={showCurrent ? 'eye-off-outline' : 'eye-outline'}
                  size={18}
                  color={colors.textPlaceholder}
                />
              </TouchableOpacity>
            </View>
          </View>

          {/* New Password */}
          <View style={styles.inputGroup}>
            <Text style={styles.label}>New Password (min 8 characters)</Text>
            <View style={styles.inputWrapper}>
              <AppIcon name="lock-closed-outline" size={18} color={colors.textMuted} style={styles.inputIcon} />
              <TextInput
                style={styles.input}
                placeholder="Enter new password"
                placeholderTextColor={colors.textPlaceholder}
                value={newPassword}
                onChangeText={setNewPassword}
                secureTextEntry={!showNew}
                autoCapitalize="none"
                editable={!loading && !logoutLoading}
              />
              <TouchableOpacity
                onPress={() => setShowNew(!showNew)}
                hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}
                accessibilityLabel={showNew ? 'Hide new password' : 'Show new password'}
              >
                <AppIcon
                  name={showNew ? 'eye-off-outline' : 'eye-outline'}
                  size={18}
                  color={colors.textPlaceholder}
                />
              </TouchableOpacity>
            </View>
          </View>

          {/* Confirm Password */}
          <View style={styles.inputGroup}>
            <Text style={styles.label}>Confirm New Password</Text>
            <View style={styles.inputWrapper}>
              <AppIcon name="shield-checkmark-outline" size={18} color={colors.textMuted} style={styles.inputIcon} />
              <TextInput
                style={styles.input}
                placeholder="Re-enter new password"
                placeholderTextColor={colors.textPlaceholder}
                value={confirmPassword}
                onChangeText={setConfirmPassword}
                secureTextEntry={!showConfirm}
                autoCapitalize="none"
                editable={!loading && !logoutLoading}
              />
              <TouchableOpacity
                onPress={() => setShowConfirm(!showConfirm)}
                hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}
                accessibilityLabel={showConfirm ? 'Hide confirmation password' : 'Show confirmation password'}
              >
                <AppIcon
                  name={showConfirm ? 'eye-off-outline' : 'eye-outline'}
                  size={18}
                  color={colors.textPlaceholder}
                />
              </TouchableOpacity>
            </View>
          </View>

          {/* Update Button */}
          <TouchableOpacity
            style={[styles.submitButton, loading && styles.buttonDisabled]}
            onPress={handleUpdate}
            disabled={loading || logoutLoading}
            activeOpacity={0.8}
            accessibilityRole="button"
            accessibilityLabel="Update Password"
          >
            {loading ? (
              <View style={styles.loadingRow}>
                <ActivityIndicator size="small" color="#FFFFFF" />
                <Text style={styles.submitButtonText}>Updating Password...</Text>
              </View>
            ) : (
              <Text style={styles.submitButtonText}>Set New Password</Text>
            )}
          </TouchableOpacity>

          {/* Sign Out Alternative */}
          <TouchableOpacity
            style={styles.logoutButton}
            onPress={handleLogout}
            disabled={loading || logoutLoading}
            activeOpacity={0.7}
            accessibilityRole="button"
            accessibilityLabel="Sign Out"
          >
            {logoutLoading ? (
              <ActivityIndicator size="small" color={colors.textSecondary} />
            ) : (
              <View style={styles.logoutRow}>
                <AppIcon name="log-out-outline" size={16} color={colors.textSecondary} />
                <Text style={styles.logoutText}>Sign Out & Return to Login</Text>
              </View>
            )}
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
      backgroundColor: mode === 'dark' ? colors.background : '#1E3E2B',
    },
    scrollContent: {
      flexGrow: 1,
      justifyContent: 'center',
      paddingHorizontal: 20,
      paddingVertical: 24,
    },
    header: {
      alignItems: 'center',
      marginBottom: 24,
    },
    badgeContainer: {
      width: 64,
      height: 64,
      borderRadius: 32,
      backgroundColor: '#E06A3B',
      alignItems: 'center',
      justifyContent: 'center',
      marginBottom: 16,
      shadowColor: '#000',
      shadowOffset: { width: 0, height: 4 },
      shadowOpacity: 0.2,
      shadowRadius: 6,
      elevation: 4,
    },
    title: {
      fontSize: 22,
      fontWeight: '800',
      color: '#FFFFFF',
      textAlign: 'center',
      marginBottom: 8,
    },
    subtitle: {
      fontSize: 14,
      color: 'rgba(255, 255, 255, 0.85)',
      textAlign: 'center',
      paddingHorizontal: 16,
      lineHeight: 20,
    },
    formCard: {
      backgroundColor: colors.surface,
      borderRadius: 20,
      padding: 24,
      borderWidth: 1,
      borderColor: colors.border,
      shadowColor: '#000',
      shadowOffset: { width: 0, height: 4 },
      shadowOpacity: 0.1,
      shadowRadius: 10,
      elevation: 3,
    },
    alertError: {
      flexDirection: 'row',
      alignItems: 'center',
      backgroundColor: '#EF4444',
      padding: 12,
      borderRadius: 10,
      marginBottom: 16,
      gap: 8,
    },
    alertErrorText: {
      flex: 1,
      color: '#FFFFFF',
      fontSize: 13,
      fontWeight: '600',
    },
    inputGroup: {
      marginBottom: 16,
    },
    label: {
      fontSize: 13,
      fontWeight: '600',
      color: colors.textSecondary,
      marginBottom: 6,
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
    inputIcon: {
      marginRight: 10,
    },
    input: {
      flex: 1,
      fontSize: 14,
      color: colors.textPrimary,
      paddingVertical: 12,
    },
    submitButton: {
      backgroundColor: colors.primary,
      paddingVertical: 14,
      borderRadius: 12,
      alignItems: 'center',
      justifyContent: 'center',
      marginTop: 8,
      shadowColor: colors.primary,
      shadowOffset: { width: 0, height: 2 },
      shadowOpacity: 0.2,
      shadowRadius: 4,
      elevation: 2,
    },
    buttonDisabled: {
      opacity: 0.6,
    },
    loadingRow: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 8,
    },
    submitButtonText: {
      color: '#FFFFFF',
      fontSize: 15,
      fontWeight: '700',
    },
    logoutButton: {
      marginTop: 16,
      paddingVertical: 10,
      alignItems: 'center',
      justifyContent: 'center',
    },
    logoutRow: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 6,
    },
    logoutText: {
      fontSize: 13,
      fontWeight: '600',
      color: colors.textSecondary,
    },
  });

export default ChangePasswordScreen;
