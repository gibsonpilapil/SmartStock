import React, { useState, useMemo, useEffect, useCallback } from 'react';
import {
  View,
  Text,
  StyleSheet,
  TouchableOpacity,
  TextInput,
  FlatList,
  RefreshControl,
} from 'react-native';
import { useNavigation } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { RootStackParamList } from '../types/navigation';
import { POSService, Sale } from '../services/pos';
import { formatNumber, formatTime, useDebounce } from '../utils/helpers';
import MainLayout from '../components/MainLayout';
import { SkeletonCard } from '../components/ui/SkeletonCard';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { AppIcon } from '../components/ui/AppIcon';
import { ReceiptModal } from '../components/ReceiptModal';
import { useScreenGuard } from '../hooks/useScreenGuard';
import { useToast } from '../components/ui/Toast';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

type TransactionScreenNavigationProp = NativeStackNavigationProp<RootStackParamList, 'Transactions'>;

const TransactionScreen: React.FC = () => {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const styles = createStyles(colors, insets);
  const navigation = useNavigation<TransactionScreenNavigationProp>();
  const toast = useToast();
  useScreenGuard('Transactions');

  const [sales, setSales] = useState<Sale[]>([]);
  const [search, setSearch] = useState<string>('');
  const [currentPage, setCurrentPage] = useState<number>(1);
  const [selectedSale, setSelectedSale] = useState<Sale | null>(null);
  const [modalVisible, setModalVisible] = useState<boolean>(false);
  const [isLoading, setIsLoading] = useState<boolean>(true);
  const [refreshing, setRefreshing] = useState<boolean>(false);

  const itemsPerPage = 10;
  const isFirstMount = React.useRef(true);

  const loadSales = async (searchTerm?: string) => {
    try {
      const data = await POSService.getSales(searchTerm);
      setSales(Array.isArray(data) ? data : []);
    } catch (error: any) {
      console.log('Failed to fetch sales transactions:', error);
      const msg = error?.message?.includes('expired') || error?.message?.includes('Unauthenticated')
        ? 'Session expired. Please log in again.'
        : 'Failed to load transactions';
      toast.show(msg, 'error');
    } finally {
      setIsLoading(false);
    }
  };

  const debouncedSearch = useDebounce(search, 250);

  useEffect(() => {
    if (isFirstMount.current) {
      isFirstMount.current = false;
      loadSales();
      return;
    }
    loadSales(debouncedSearch);
    setCurrentPage(1);
  }, [debouncedSearch]);

  const onRefresh = useCallback(async () => {
    setRefreshing(true);
    await loadSales(debouncedSearch);
    setRefreshing(false);
  }, [debouncedSearch]);

  const totalPages = Math.ceil(sales.length / itemsPerPage);

  const paginatedSales = useMemo(() => {
    const start = (currentPage - 1) * itemsPerPage;
    const end = start + itemsPerPage;
    return sales.slice(start, end);
  }, [sales, currentPage]);

  const handleView = (sale: Sale) => {
    setSelectedSale(sale);
    setModalVisible(true);
  };

  const renderSale = ({ item }: { item: Sale }) => {
    const itemsCount = item.items?.length || 0;
    const totalQty = item.items?.reduce((sum, i) => sum + (i.quantity || 0), 0) || 0;
    const isCompleted = (item.status || 'completed').toLowerCase() === 'completed';

    return (
      <TouchableOpacity
        style={styles.card}
        onPress={() => handleView(item)}
        activeOpacity={0.7}
      >
        <View style={[styles.iconBox, { backgroundColor: isCompleted ? colors.primary + '18' : colors.danger + '18' }]}>
          <AppIcon
            name="receipt-outline"
            size={20}
            color={isCompleted ? colors.primary : colors.danger}
          />
        </View>
        <View style={styles.infoBox}>
          <View style={styles.rowBetween}>
            <Text style={styles.invoiceNo} numberOfLines={1}>{item.invoice_no}</Text>
            <Text style={styles.totalAmount}>₱{formatNumber(item.total_amount)}</Text>
          </View>
          <View style={styles.rowBetween}>
            <Text style={styles.customerText} numberOfLines={1}>
              {item.customer_name ? item.customer_name : 'Walk-in Customer'} • {itemsCount} {itemsCount === 1 ? 'item' : 'items'} ({totalQty} qty)
            </Text>
            <View style={[styles.methodBadge, { backgroundColor: colors.surfaceAlt }]}>
              <Text style={styles.methodText}>{item.payment_method?.toUpperCase() || 'CASH'}</Text>
            </View>
          </View>
          <View style={[styles.rowBetween, { marginTop: 4 }]}>
            <Text style={styles.cashierText}>
              Cashier: {item.user?.name || 'Staff'}
            </Text>
            <Text style={styles.timeText}>{formatTime(item.created_at)}</Text>
          </View>
        </View>
        <AppIcon name="chevron-forward" size={16} color={colors.textPlaceholder} style={{ marginLeft: 6 }} />
      </TouchableOpacity>
    );
  };

  if (isLoading && sales.length === 0) {
    return (
      <MainLayout title="Transactions" activeRoute="Transactions">
        <View style={{ padding: 16, gap: 12 }}>
          <SkeletonCard height={44} borderRadius={10} />
          <SkeletonCard height={80} borderRadius={12} />
          <SkeletonCard height={80} borderRadius={12} />
          <SkeletonCard height={80} borderRadius={12} />
        </View>
      </MainLayout>
    );
  }

  return (
    <MainLayout title="Transactions" activeRoute="Transactions">
      <View style={styles.content}>
        <View style={styles.topBar}>
          <Text style={styles.transactionCount}>{sales.length} POS sales recorded</Text>
        </View>

        <View style={styles.searchContainer}>
          <AppIcon name="search-outline" size={16} color={colors.textMuted} style={{ marginRight: 8 }} />
          <TextInput
            style={styles.searchInput}
            placeholder="Search by invoice # or customer..."
            placeholderTextColor="#9ca3af"
            value={search}
            onChangeText={setSearch}
          />
          {search !== '' && (
            <TouchableOpacity onPress={() => setSearch('')} style={{ padding: 4 }}>
              <AppIcon name="close-circle-outline" size={18} color={colors.textPlaceholder} />
            </TouchableOpacity>
          )}
        </View>

        <FlatList
          data={paginatedSales}
          renderItem={renderSale}
          keyExtractor={(item) => item.id.toString()}
          contentContainerStyle={styles.listContent}
          showsVerticalScrollIndicator={false}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} />}
          ListEmptyComponent={
            <View style={styles.emptyState}>
              <View style={{ marginBottom: 16 }}>
                <AppIcon name="receipt-outline" size={48} color={colors.textPlaceholder} />
              </View>
              <Text style={styles.emptyTitle}>No POS Transactions Found</Text>
              <Text style={styles.emptyText}>Completed sales from the POS register will appear here.</Text>
            </View>
          }
        />

        {totalPages > 1 && (
          <View style={styles.pagination}>
            <TouchableOpacity
              style={[styles.pageBtn, currentPage === 1 && styles.pageBtnDisabled]}
              onPress={() => setCurrentPage(p => Math.max(1, p - 1))}
              disabled={currentPage === 1}
            >
              <Text style={styles.pageBtnText}>← Previous</Text>
            </TouchableOpacity>
            <Text style={styles.pageInfo}>{currentPage} / {totalPages}</Text>
            <TouchableOpacity
              style={[styles.pageBtn, currentPage === totalPages && styles.pageBtnDisabled]}
              onPress={() => setCurrentPage(p => Math.min(totalPages, p + 1))}
              disabled={currentPage === totalPages}
            >
              <Text style={styles.pageBtnText}>Next →</Text>
            </TouchableOpacity>
          </View>
        )}
      </View>

      <ReceiptModal
        visible={modalVisible}
        sale={selectedSale}
        onClose={() => setModalVisible(false)}
      />
    </MainLayout>
  );
};

const createStyles = (colors: ThemeColors, insets: { top: number; bottom: number }) =>
  StyleSheet.create({
  content: { flex: 1, padding: 16, backgroundColor: colors.background },
  topBar: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
  transactionCount: { fontSize: 14, color: colors.textMuted, fontWeight: '600' },
  searchContainer: {
    flexDirection: 'row', alignItems: 'center', backgroundColor: colors.surface,
    borderRadius: 12, paddingHorizontal: 12, marginBottom: 12, borderWidth: 1, borderColor: colors.border,
  },
  searchInput: { flex: 1, paddingVertical: 10, fontSize: 14, color: colors.textPrimary },
  listContent: { paddingBottom: 96, flexGrow: 1 },
  card: {
    flexDirection: 'row', alignItems: 'center', backgroundColor: colors.surface,
    borderRadius: 14, padding: 14, marginBottom: 10, borderWidth: 1, borderColor: colors.border,
    shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.04, shadowRadius: 3, elevation: 1,
  },
  iconBox: {
    width: 40, height: 40, borderRadius: 10,
    justifyContent: 'center', alignItems: 'center', marginRight: 12,
  },
  infoBox: { flex: 1 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  invoiceNo: { fontSize: 14, fontWeight: '700', color: colors.textPrimary, flex: 1, marginRight: 8 },
  totalAmount: { fontSize: 15, fontWeight: '800', color: colors.textPrimary },
  customerText: { fontSize: 12, color: colors.textMuted, flex: 1, marginRight: 8, marginTop: 2 },
  methodBadge: { paddingHorizontal: 6, paddingVertical: 2, borderRadius: 6, marginTop: 2 },
  methodText: { fontSize: 10, fontWeight: '700', color: colors.textSecondary },
  cashierText: { fontSize: 11, color: colors.textPlaceholder },
  timeText: { fontSize: 11, color: colors.textPlaceholder },
  emptyState: { alignItems: 'center', justifyContent: 'center', padding: 40 },
  emptyTitle: { fontSize: 18, fontWeight: '700', color: colors.textSecondary, marginBottom: 6 },
  emptyText: { fontSize: 13, color: colors.textMuted, textAlign: 'center', lineHeight: 18 },
  pagination: { flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 14, paddingVertical: 12, paddingBottom: 84 },
  pageBtn: { paddingHorizontal: 14, paddingVertical: 8, backgroundColor: colors.surfaceAlt, borderRadius: 8, borderWidth: 1, borderColor: colors.border },
  pageBtnDisabled: { opacity: 0.4 },
  pageBtnText: { fontSize: 13, color: colors.textSecondary, fontWeight: '600' },
  pageInfo: { fontSize: 13, fontWeight: '700', color: colors.textSecondary },
});

export default TransactionScreen;
