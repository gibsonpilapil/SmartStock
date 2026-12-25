import React, { useState, useEffect } from 'react';
import {
  View,
  Text,
  StyleSheet,
  ScrollView,
  TouchableOpacity,
  TextInput,
  Alert,
  Modal,
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  Image,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useNavigation } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { RootStackParamList } from '../types/navigation';
import MainLayout from '../components/MainLayout';
import { AuthService } from '../services/auth';
import { ENDPOINTS } from '../config/api';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { useToast } from '../components/ui/Toast';
import { AppIcon } from '../components/ui/AppIcon';
import { useKeyboardHeight } from '../hooks/useKeyboardHeight';

type SettingsScreenNavigationProp = NativeStackNavigationProp<RootStackParamList, 'Settings'>;

const SettingsScreen: React.FC = () => {
  const insets = useSafeAreaInsets();
  const { colors, mode, setMode } = useTheme();
  const toast = useToast();
  const styles = createStyles(colors);
  const navigation = useNavigation<SettingsScreenNavigationProp>();
  const { keyboardHeight } = useKeyboardHeight();
  const [userName, setUserName] = useState<string>('');
  const [userEmail, setUserEmail] = useState<string>('');
  const [userRole, setUserRole] = useState<string>('');

  // Edit modals
  const [showNameModal, setShowNameModal] = useState<boolean>(false);
  const [showPasswordModal, setShowPasswordModal] = useState<boolean>(false);
  const [newName, setNewName] = useState<string>('');
  const [currentPassword, setCurrentPassword] = useState<string>('');
  const [newPassword, setNewPassword] = useState<string>('');
  const [confirmPassword, setConfirmPassword] = useState<string>('');
  const [loading, setLoading] = useState<boolean>(false);
  const [nameLoading, setNameLoading] = useState<boolean>(false);

  useEffect(() => {
    loadUserInfo();
  }, []);

  const loadUserInfo = async () => {
    const user = await AuthService.getCurrentUser();
    if (user) {
      setUserName(user.name);
      setUserEmail(user.email);
      setUserRole(user.role);
    }
  };

  const handleUpdateName = async () => {
    if (!newName.trim()) {
      toast.show('Name cannot be empty', 'error');
      return;
    }

    setNameLoading(true);
    try {
      // Via apiRequest: the raw fetch this replaces had no 401 handling
      // (a stale token surfaced a raw server error instead of bouncing
      // to login) and no timeout (a stalled connection hung the save).
      await AuthService.apiRequest(ENDPOINTS.USER_PROFILE, 'PUT', { name: newName.trim() });

      setUserName(newName.trim());
      setShowNameModal(false);
      setNewName('');
      toast.show('Name updated successfully', 'success');
    } catch (error: any) {
      toast.show(error.message || 'Failed to update name', 'error');
    } finally {
      setNameLoading(false);
    }
  };

  const handleUpdatePassword = async () => {
    if (!currentPassword || !newPassword || !confirmPassword) {
      toast.show('Please fill in all fields', 'error');
      return;
    }

    if (newPassword.length < 8) {
      toast.show('New password must be at least 8 characters', 'error');
      return;
    }

    if (newPassword !== confirmPassword) {
      toast.show('Passwords do not match', 'error');
      return;
    }

    setLoading(true);
    try {
      await AuthService.updatePassword({
        current_password: currentPassword,
        password: newPassword,
        password_confirmation: confirmPassword,
      });

      setShowPasswordModal(false);
      setCurrentPassword('');
      setNewPassword('');
      setConfirmPassword('');
      Alert.alert('Success', 'Password updated successfully');
    } catch (error: any) {
      Alert.alert('Error', error.message || 'Failed to update password');
    } finally {
      setLoading(false);
    }
  };

  const handleLogout = () => {
    Alert.alert(
      'Logout',
      'Are you sure you want to logout?',
      [
        { text: 'Cancel', style: 'cancel' },
        { 
          text: 'Logout', 
          style: 'destructive',
          onPress: async () => {
            await AuthService.logout();
            navigation.reset({
              index: 0,
              routes: [{ name: 'Login' }],
            });
          }
        },
      ]
    );
  };

  return (
    <MainLayout title="Settings" activeRoute="Settings">
      <ScrollView 
        style={styles.scrollView}
        contentContainerStyle={styles.scrollContent}
        showsVerticalScrollIndicator={false}
      >
        {/* Profile Section */}
        <View style={styles.section}>
          <Text style={styles.sectionTitle}>Profile</Text>
          <View style={styles.card}>
            <View style={styles.profileHeader}>
              <View style={styles.avatar}>
                <Text style={styles.avatarText}>{userName ? userName.charAt(0).toUpperCase() : 'U'}</Text>
              </View>
              <View style={styles.profileInfo}>
                <Text style={styles.profileName}>{userName}</Text>
                <Text style={styles.profileEmail}>{userEmail}</Text>
                <View style={styles.roleBadge}>
                  <AppIcon name="shield-checkmark" size={11} color={colors.primary} style={{ marginRight: 4 }} />
                  <Text style={styles.roleText}>{userRole}</Text>
                </View>
              </View>
            </View>
          </View>
        </View>

        {/* Account Settings */}
        <View style={styles.section}>
          <Text style={styles.sectionTitle}>Account</Text>
          <View style={styles.card}>
            <TouchableOpacity 
              style={styles.menuItem}
              onPress={() => {
                setNewName(userName);
                setShowNameModal(true);
              }}
              activeOpacity={0.7}
            >
              <View style={[styles.menuIconWrap, { backgroundColor: colors.primary + '14' }]}>
                <AppIcon name="create-outline" size={18} color={colors.primary} />
              </View>
              <Text style={styles.menuLabel}>Change Name</Text>
              <AppIcon name="chevron-forward" size={16} color={colors.textPlaceholder} />
            </TouchableOpacity>
            <View style={styles.menuDivider} />
            <TouchableOpacity 
              style={styles.menuItem}
              onPress={() => setShowPasswordModal(true)}
              activeOpacity={0.7}
            >
              <View style={[styles.menuIconWrap, { backgroundColor: colors.info + '14' }]}>
                <AppIcon name="lock-closed-outline" size={18} color={colors.info} />
              </View>
              <Text style={styles.menuLabel}>Change Password</Text>
              <AppIcon name="chevron-forward" size={16} color={colors.textPlaceholder} />
            </TouchableOpacity>
          </View>
        </View>

        {/* Appearance */}
        <View style={styles.section}>
          <Text style={styles.sectionTitle}>Appearance</Text>
          <View style={styles.card}>
            <View style={styles.themeRow}>
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                <View style={[styles.menuIconWrap, { backgroundColor: colors.warning + '18' }]}>
                  <AppIcon name={mode === 'dark' ? 'moon-outline' : 'sunny-outline'} size={18} color={colors.warning} />
                </View>
                <Text style={styles.themeLabel}>Theme</Text>
              </View>
              <View style={styles.themeSwitch}>
                <TouchableOpacity
                  style={[styles.themeOption, mode === 'light' && styles.themeOptionActive]}
                  onPress={() => setMode('light')}
                  activeOpacity={0.7}
                >
                  <AppIcon name="sunny-outline" size={13} color={mode === 'light' ? '#FFFFFF' : colors.textMuted} style={{ marginRight: 4 }} />
                  <Text style={[styles.themeOptionText, mode === 'light' && styles.themeOptionTextActive]}>Light</Text>
                </TouchableOpacity>
                <TouchableOpacity
                  style={[styles.themeOption, mode === 'dark' && styles.themeOptionActive]}
                  onPress={() => setMode('dark')}
                  activeOpacity={0.7}
                >
                  <AppIcon name="moon-outline" size={13} color={mode === 'dark' ? '#FFFFFF' : colors.textMuted} style={{ marginRight: 4 }} />
                  <Text style={[styles.themeOptionText, mode === 'dark' && styles.themeOptionTextActive]}>Dark</Text>
                </TouchableOpacity>
              </View>
            </View>
          </View>
        </View>

        {/* App Info */}
        <View style={styles.section}>
          <Text style={styles.sectionTitle}>About</Text>
          <View style={styles.card}>
            <View style={styles.aboutHeader}>
              <Image
                source={require('../../assets/logo.png')}
                style={styles.aboutLogo}
                resizeMode="contain"
              />
              <Text style={styles.aboutTitle}>SmartStock</Text>
              <Text style={styles.aboutSubtitle}>Cloud Inventory & Sales Management</Text>
            </View>
            <View style={styles.menuDivider} />
            <View style={styles.infoRow}>
              <Text style={styles.infoLabel}>App Name</Text>
              <Text style={styles.infoValue}>SmartStock Inventory</Text>
            </View>
            <View style={styles.menuDivider} />
            <View style={styles.infoRow}>
              <Text style={styles.infoLabel}>Version</Text>
              <Text style={styles.infoValue}>1.0.0</Text>
            </View>
          </View>
        </View>

        {/* Logout */}
        <View style={styles.section}>
          <TouchableOpacity style={styles.logoutBtn} onPress={handleLogout} activeOpacity={0.7}>
            <AppIcon name="log-out-outline" size={18} color="#dc2626" />
            <Text style={styles.logoutText}>Log Out</Text>
          </TouchableOpacity>
        </View>
      </ScrollView>

      {/* Change Name Modal */}
      <Modal
        visible={showNameModal}
        transparent
        animationType="slide"
        statusBarTranslucent={true}
        onRequestClose={() => setShowNameModal(false)}
      >
        <KeyboardAvoidingView
          behavior={Platform.OS === 'ios' ? 'padding' : undefined}
          style={{ flex: 1 }}
        >
          <TouchableOpacity
            style={[styles.sheetOverlay, Platform.OS === 'android' && { paddingBottom: keyboardHeight }]}
            activeOpacity={1}
            onPress={() => setShowNameModal(false)}
          >
            <TouchableOpacity
              style={[
                styles.sheetModalContent,
                { paddingBottom: insets.bottom > 0 ? insets.bottom + 12 : 28 },
              ]}
              activeOpacity={1}
            >
              <View style={styles.sheetHandle} />
              <Text style={styles.modalTitle}>Change Name</Text>
              <Text style={styles.modalSubtitle}>Update your display name</Text>
              
              <Text style={styles.inputLabel}>New Name</Text>
              <TextInput
                style={styles.modalInput}
                placeholder="Enter new name"
                placeholderTextColor={colors.textPlaceholder}
                value={newName}
                onChangeText={setNewName}
                autoFocus
              />

              <View style={styles.modalActions}>
                <TouchableOpacity 
                  style={styles.modalCancelBtn}
                  onPress={() => setShowNameModal(false)}
                >
                  <Text style={styles.modalCancelText}>Cancel</Text>
                </TouchableOpacity>
                <TouchableOpacity 
                  style={styles.modalSaveBtn}
                  onPress={handleUpdateName}
                  disabled={nameLoading}
                >
                  {nameLoading ? (
                    <ActivityIndicator size="small" color="#fff" />
                  ) : (
                    <Text style={styles.modalSaveText}>Save</Text>
                  )}
                </TouchableOpacity>
              </View>
            </TouchableOpacity>
          </TouchableOpacity>
        </KeyboardAvoidingView>
      </Modal>

      {/* Change Password Modal */}
      <Modal
        visible={showPasswordModal}
        transparent
        animationType="slide"
        statusBarTranslucent={true}
        onRequestClose={() => setShowPasswordModal(false)}
      >
        <KeyboardAvoidingView
          behavior={Platform.OS === 'ios' ? 'padding' : undefined}
          style={{ flex: 1 }}
        >
          <TouchableOpacity
            style={[styles.sheetOverlay, Platform.OS === 'android' && { paddingBottom: keyboardHeight }]}
            activeOpacity={1}
            onPress={() => setShowPasswordModal(false)}
          >
            <TouchableOpacity
              style={[
                styles.sheetModalContent,
                { paddingBottom: insets.bottom > 0 ? insets.bottom + 12 : 28 },
              ]}
              activeOpacity={1}
            >
              <View style={styles.sheetHandle} />
              <Text style={styles.modalTitle}>Change Password</Text>
              <Text style={styles.modalSubtitle}>Enter your current and new password</Text>
              
              <Text style={styles.inputLabel}>Current Password</Text>
              <TextInput
                style={styles.modalInput}
                placeholder="Enter current password"
                placeholderTextColor={colors.textPlaceholder}
                value={currentPassword}
                onChangeText={setCurrentPassword}
                secureTextEntry
              />

              <Text style={styles.inputLabel}>New Password</Text>
              <TextInput
                style={styles.modalInput}
                placeholder="Enter new password (min 6 characters)"
                placeholderTextColor={colors.textPlaceholder}
                value={newPassword}
                onChangeText={setNewPassword}
                secureTextEntry
              />

              <Text style={styles.inputLabel}>Confirm Password</Text>
              <TextInput
                style={styles.modalInput}
                placeholder="Confirm new password"
                placeholderTextColor={colors.textPlaceholder}
                value={confirmPassword}
                onChangeText={setConfirmPassword}
                secureTextEntry
              />

              <View style={styles.modalActions}>
                <TouchableOpacity 
                  style={styles.modalCancelBtn}
                  onPress={() => setShowPasswordModal(false)}
                >
                  <Text style={styles.modalCancelText}>Cancel</Text>
                </TouchableOpacity>
                <TouchableOpacity 
                  style={styles.modalSaveBtn}
                  onPress={handleUpdatePassword}
                  disabled={loading}
                >
                  {loading ? (
                    <ActivityIndicator size="small" color="#fff" />
                  ) : (
                    <Text style={styles.modalSaveText}>Update</Text>
                  )}
                </TouchableOpacity>
              </View>
            </TouchableOpacity>
          </TouchableOpacity>
        </KeyboardAvoidingView>
      </Modal>
    </MainLayout>
  );
};

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
  scrollView: { flex: 1, backgroundColor: colors.background },
  scrollContent: { padding: 16, paddingBottom: 140 },
  section: { marginBottom: 14 },
  sectionTitle: {
    fontSize: 11,
    fontWeight: '700',
    textTransform: 'uppercase',
    letterSpacing: 0.8,
    color: colors.textMuted,
    marginBottom: 6,
    marginLeft: 4,
  },
  card: {
    backgroundColor: colors.surface,
    borderRadius: 14,
    padding: 14,
    borderWidth: 1,
    borderColor: colors.border,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.04,
    shadowRadius: 3,
    elevation: 1,
  },
  profileHeader: { flexDirection: 'row', alignItems: 'center' },
  avatar: {
    width: 50,
    height: 50,
    borderRadius: 25,
    backgroundColor: colors.primary,
    justifyContent: 'center',
    alignItems: 'center',
    marginRight: 12,
  },
  avatarText: { fontSize: 20, fontWeight: '700', color: '#ffffff' },
  profileInfo: { flex: 1 },
  profileName: { fontSize: 16, fontWeight: '700', color: colors.textPrimary, marginBottom: 2 },
  profileEmail: { fontSize: 12, color: colors.textMuted, marginBottom: 5 },
  roleBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.successBg,
    paddingHorizontal: 8,
    paddingVertical: 3,
    borderRadius: 12,
    alignSelf: 'flex-start',
  },
  roleText: { fontSize: 11, fontWeight: '700', color: colors.success },
  menuItem: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: 10,
  },
  menuIconWrap: {
    width: 32,
    height: 32,
    borderRadius: 8,
    justifyContent: 'center',
    alignItems: 'center',
    marginRight: 12,
  },
  menuLabel: { flex: 1, fontSize: 15, color: colors.textPrimary, fontWeight: '600' },
  themeLabel: { fontSize: 15, color: colors.textPrimary, fontWeight: '600' },
  menuDivider: { height: 1, backgroundColor: colors.borderLight, marginVertical: 2 },
  aboutHeader: {
    alignItems: 'center',
    paddingVertical: 12,
  },
  aboutLogo: {
    width: 64,
    height: 64,
    marginBottom: 8,
  },
  aboutTitle: {
    fontSize: 18,
    fontWeight: '800',
    color: colors.primary,
    letterSpacing: 0.5,
  },
  aboutSubtitle: {
    fontSize: 12,
    color: colors.textMuted,
    marginTop: 2,
    textAlign: 'center',
  },
  infoRow: { flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 10 },
  infoLabel: { fontSize: 14, color: colors.textMuted, fontWeight: '500' },
  infoValue: { fontSize: 14, color: colors.textPrimary, fontWeight: '600' },
  logoutBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    paddingVertical: 13,
    backgroundColor: colors.dangerBg,
    borderWidth: 1,
    borderColor: '#ef444430',
    borderRadius: 12,
  },
  logoutText: { fontSize: 15, fontWeight: '700', color: '#dc2626' },
  // Modal styles
  sheetOverlay: {
    flex: 1,
    backgroundColor: colors.overlay,
    justifyContent: 'flex-end',
  },
  sheetModalContent: {
    backgroundColor: colors.surface,
    borderTopLeftRadius: 24,
    borderTopRightRadius: 24,
    paddingHorizontal: 24,
    paddingTop: 12,
    borderWidth: 1,
    borderColor: colors.border,
    shadowColor: '#000000',
    shadowOffset: { width: 0, height: -4 },
    shadowOpacity: 0.1,
    shadowRadius: 12,
    elevation: 10,
  },
  sheetHandle: {
    width: 36,
    height: 4,
    backgroundColor: colors.border,
    borderRadius: 2,
    alignSelf: 'center',
    marginBottom: 16,
  },
  modalTitle: { fontSize: 18, fontWeight: '700', color: colors.textPrimary, marginBottom: 4 },
  modalSubtitle: { fontSize: 13, color: colors.textMuted, marginBottom: 20 },
  inputLabel: { fontSize: 14, fontWeight: '600', color: colors.textSecondary, marginBottom: 8 },
  modalInput: {
    backgroundColor: colors.surfaceAlt, borderWidth: 1, borderColor: colors.border,
    borderRadius: 10, paddingHorizontal: 14, paddingVertical: 12,
    fontSize: 15, color: colors.textPrimary, marginBottom: 16,
  },
  modalActions: { flexDirection: 'row', gap: 12, marginTop: 8 },
  modalCancelBtn: {
    flex: 1, paddingVertical: 14, borderRadius: 10,
    backgroundColor: colors.surfaceAlt, alignItems: 'center',
  },
  modalCancelText: { fontSize: 16, fontWeight: '600', color: colors.textSecondary },
  modalSaveBtn: {
    flex: 1, paddingVertical: 14, borderRadius: 10,
    backgroundColor: colors.primary, alignItems: 'center',
  },
  modalSaveText: { fontSize: 16, fontWeight: '600', color: '#ffffff' },
  themeRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingVertical: 4,
  },
  themeSwitch: {
    flexDirection: 'row',
    backgroundColor: colors.surfaceAlt,
    borderRadius: 10,
    padding: 3,
  },
  themeOption: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: 7,
    paddingHorizontal: 12,
    borderRadius: 8,
  },
  themeOptionActive: {
    backgroundColor: colors.primary,
  },
  themeOptionText: {
    fontSize: 13,
    fontWeight: '600',
    color: colors.textMuted,
  },
  themeOptionTextActive: {
    color: colors.textOnHeader,
  },
});

export default SettingsScreen;