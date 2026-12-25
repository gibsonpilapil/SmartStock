import React, { useState, useEffect, useCallback } from 'react';
import {
  View,
  Text,
  StyleSheet,
  ScrollView,
  RefreshControl,
  ActivityIndicator,
  TouchableOpacity,
} from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import MainLayout from '../components/MainLayout';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { AppIcon } from '../components/ui/AppIcon';
import { ReceiptModal } from '../components/ReceiptModal';
import { MemberService, MemberProfile, MemberHistoryItem } from '../services/member';
import { Sale } from '../services/pos';
import { formatCurrency, formatTime } from '../utils/helpers';
import { useToast } from '../components/ui/Toast';

const MemberHomeScreen: React.FC = () => {
  const { colors } = useTheme();
  const styles = createStyles(colors);
  const toast = useToast();

  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [profile, setProfile] = useState<MemberProfile | null>(null);
  const [history, setHistory] = useState<MemberHistoryItem[]>([]);
  const [selectedSale, setSelectedSale] = useState<Sale | null>(null);

  const load = useCallback(async (showLoading: boolean) => {
    try {
      if (showLoading) setLoading(true);
      const res = await MemberService.getMe();
      setProfile(res.member);
      setHistory(res.history?.data ?? []);
    } catch (err: any) {
      toast.show(err?.message || 'Could not load your SLP profile', 'error');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => {
    load(true);
  }, [load]);

  useFocusEffect(
    useCallback(() => {
      load(false);
    }, [load])
  );

  const onRefresh = () => {
    setRefreshing(true);
    load(false);
  };

  if (loading) {
    return (
      <MainLayout title="My SLP" activeRoute="MemberHome">
        <View style={styles.center}>
          <ActivityIndicator size="large" color={colors.primary} />
        </View>
      </MainLayout>
    );
  }

  return (
    <MainLayout title="My SLP" activeRoute="MemberHome">
      <ScrollView
        style={styles.container}
        contentContainerStyle={styles.content}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={colors.primary} />}
      >
        {profile && (
          <View style={styles.headerCard}>
            <View style={styles.avatar}>
              <Text style={styles.avatarText}>{profile.name?.charAt(0).toUpperCase() || 'M'}</Text>
            </View>
            <Text style={styles.name}>{profile.name}</Text>
            {profile.slp_id && <Text style={styles.subtitle}>SLP ID: {profile.slp_id}</Text>}
            <Text style={[styles.status, profile.status === 'Active' ? styles.statusActive : styles.statusInactive]}>
              {profile.status}
            </Text>
          </View>
        )}

        <View style={styles.statRow}>
          <View style={styles.statCard}>
            <AppIcon name="wallet-outline" size={22} color={colors.primary} />
            <Text style={styles.statValue}>{formatCurrency(profile?.credit_balance ?? 0)}</Text>
            <Text style={styles.statLabel}>Store Credit</Text>
          </View>
          <View style={styles.statCard}>
            <AppIcon name="star-outline" size={22} color={colors.primary} />
            <Text style={styles.statValue}>{profile?.points_balance ?? 0}</Text>
            <Text style={styles.statLabel}>Loyalty Points</Text>
          </View>
        </View>

        <Text style={styles.sectionTitle}>Purchase History</Text>

        {history.length === 0 ? (
          <View style={styles.emptyCard}>
            <AppIcon name="receipt-outline" size={32} color={colors.textPlaceholder} />
            <Text style={styles.emptyText}>No purchases yet</Text>
          </View>
        ) : (
          history.map((sale) => (
            <TouchableOpacity
              key={sale.id}
              style={styles.historyCard}
              onPress={() => setSelectedSale(sale)}
              activeOpacity={0.7}
            >
              <View style={styles.historyLeft}>
                <Text style={styles.invoice}>{sale.invoice_no}</Text>
                <Text style={styles.historyDate}>
                  {formatTime(sale.created_at)}
                  {sale.items && sale.items.length > 0
                    ? ` • ${sale.items.length} ${sale.items.length === 1 ? 'item' : 'items'}`
                    : ''}
                </Text>
              </View>
              <View style={styles.historyRight}>
                <View style={styles.amountCol}>
                  <Text style={styles.historyAmount}>{formatCurrency(sale.total_amount)}</Text>
                  {sale.total_amount > 0 && (
                    <Text style={styles.pointsEarnedText}>
                      +{Math.floor(sale.total_amount)} pts
                    </Text>
                  )}
                </View>
                <AppIcon name="chevron-forward" size={16} color={colors.textMuted} />
              </View>
            </TouchableOpacity>
          ))
        )}
      </ScrollView>

      {/* Full Digital Receipt Modal for Member */}
      <ReceiptModal
        visible={selectedSale !== null}
        sale={selectedSale}
        onClose={() => setSelectedSale(null)}
      />
    </MainLayout>
  );
};

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
    container: { flex: 1, backgroundColor: colors.background },
    content: { padding: 16, paddingBottom: 32 },
    center: { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: colors.background },
    headerCard: {
      alignItems: 'center',
      backgroundColor: colors.surface,
      borderRadius: 16,
      padding: 20,
      borderWidth: 1,
      borderColor: colors.border,
      marginBottom: 16,
    },
    avatar: {
      width: 56,
      height: 56,
      borderRadius: 28,
      backgroundColor: colors.primary,
      justifyContent: 'center',
      alignItems: 'center',
      marginBottom: 10,
    },
    avatarText: { fontSize: 22, fontWeight: '700', color: colors.textOnHeader },
    name: { fontSize: 18, fontWeight: '700', color: colors.textPrimary },
    subtitle: { fontSize: 13, color: colors.textMuted, marginTop: 2 },
    status: {
      marginTop: 8,
      fontSize: 11,
      fontWeight: '700',
      paddingHorizontal: 10,
      paddingVertical: 3,
      borderRadius: 999,
      overflow: 'hidden',
    },
    statusActive: { backgroundColor: colors.successBg, color: colors.success },
    statusInactive: { backgroundColor: colors.dangerBg, color: colors.dangerText },
    statRow: { flexDirection: 'row', gap: 12, marginBottom: 20 },
    statCard: {
      flex: 1,
      backgroundColor: colors.surface,
      borderRadius: 14,
      padding: 16,
      alignItems: 'center',
      borderWidth: 1,
      borderColor: colors.border,
    },
    statValue: { fontSize: 18, fontWeight: '800', color: colors.textPrimary, marginTop: 8 },
    statLabel: { fontSize: 11, color: colors.textMuted, marginTop: 2 },
    sectionTitle: {
      fontSize: 15,
      fontWeight: '700',
      color: colors.textSecondary,
      marginBottom: 10,
    },
    historyCard: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      backgroundColor: colors.surface,
      borderRadius: 12,
      padding: 14,
      marginBottom: 8,
      borderWidth: 1,
      borderColor: colors.border,
    },
    historyLeft: {
      flex: 1,
      paddingRight: 10,
    },
    invoice: { fontSize: 14, fontWeight: '700', color: colors.textPrimary },
    historyDate: { fontSize: 12, color: colors.textMuted, marginTop: 3 },
    historyRight: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 8,
    },
    amountCol: {
      alignItems: 'flex-end',
    },
    historyAmount: { fontSize: 15, fontWeight: '800', color: colors.primary },
    pointsEarnedText: {
      fontSize: 11,
      fontWeight: '700',
      color: colors.success,
      marginTop: 2,
    },
    emptyCard: {
      alignItems: 'center',
      justifyContent: 'center',
      backgroundColor: colors.surface,
      borderRadius: 12,
      padding: 32,
      borderWidth: 1,
      borderColor: colors.border,
    },
    emptyText: { fontSize: 13, color: colors.textMuted, marginTop: 8 },
  });

export default MemberHomeScreen;
