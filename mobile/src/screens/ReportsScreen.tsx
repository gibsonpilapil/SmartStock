import React, { useState, useEffect, useCallback, useRef } from 'react';
import {
  View,
  Text,
  StyleSheet,
  ScrollView,
  TouchableOpacity,
  Dimensions,
  RefreshControl,
  ActivityIndicator,
} from 'react-native';
import { useNavigation } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { RootStackParamList } from '../types/navigation';
import { AuthService } from '../services/auth';
import { StorageService } from '../services/storage';
import MainLayout from '../components/MainLayout';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { AppIcon } from '../components/ui/AppIcon';
import { useScreenGuard } from '../hooks/useScreenGuard';
import { formatNumber, formatCurrency } from '../utils/helpers';

type ReportsScreenNavigationProp = NativeStackNavigationProp<RootStackParamList, 'Reports'>;

const { width } = Dimensions.get('window');

interface TopProduct {
  id?: number;
  product_id?: number;
  product?: {
    id: number;
    name: string;
    category?: {
      id: number;
      name: string;
    };
  };
  total_sold: number;
  revenue: number;
  transaction_count?: number;
}

interface DetailedSale {
  product_id?: number;
  product?: {
    id: number;
    name: string;
    category?: {
      id: number;
      name: string;
    };
  };
  total_sold: number;
  transaction_count: number;
  revenue: number;
}

interface PeriodReportData {
  totalRevenue: number;
  topProducts: TopProduct[];
  detailedSales: DetailedSale[];
}

const ReportsScreen: React.FC = () => {
  const { colors } = useTheme();
  const styles = createStyles(colors);
  const navigation = useNavigation<ReportsScreenNavigationProp>();
  useScreenGuard('Reports');
  
  const [selectedPeriod, setSelectedPeriod] = useState<string>('daily');
  const selectedPeriodRef = useRef<string>('daily');
  
  const [totalRevenue, setTotalRevenue] = useState<number>(0);
  const [topProducts, setTopProducts] = useState<TopProduct[]>([]);
  const [detailedSales, setDetailedSales] = useState<DetailedSale[]>([]);
  
  const [loading, setLoading] = useState<boolean>(false);
  const [refreshing, setRefreshing] = useState<boolean>(false);

  // In-memory cache for daily, weekly, monthly reports
  const periodCache = useRef<Record<string, PeriodReportData>>({});

  // Where the numbers on screen came from: live server data, the last
  // synced server report (offline), or nothing yet.
  const [dataSource, setDataSource] = useState<'server' | 'cache' | 'none'>('server');
  const [lastSynced, setLastSynced] = useState<string | null>(null);

  const periods = [
    { value: 'daily', label: 'Daily' },
    { value: 'weekly', label: 'Weekly' },
    { value: 'monthly', label: 'Monthly' },
  ];

  const applyReport = (data: PeriodReportData) => {
    setTotalRevenue(data.totalRevenue);
    setTopProducts(data.topProducts);
    setDetailedSales(data.detailedSales);
  };

  useEffect(() => {
    selectedPeriodRef.current = selectedPeriod;
    fetchReportForPeriod(selectedPeriod);
  }, [selectedPeriod]);

  const fetchReportForPeriod = async (period: string) => {
    // 1. Instant: the last SERVER report persisted for this period, if
    // any. (The old code computed an "offline report" from local
    // stock_out transactions x current prices — the pre-unification
    // math that counted waste/audit movements as revenue and disagreed
    // with the official reports. The device never caches real Sales,
    // so a local estimate cannot be made correct; showing the last
    // synced server figures, labelled as such, is the honest fallback.)
    let hadCache = false;
    if (periodCache.current[period]) {
      hadCache = true;
      if (selectedPeriodRef.current === period) {
        applyReport(periodCache.current[period]);
        setDataSource('cache');
      }
    } else {
      const stored = await StorageService.getReport(period);
      if (stored?.data) {
        hadCache = true;
        periodCache.current[period] = stored.data;
        if (selectedPeriodRef.current === period) {
          applyReport(stored.data);
          setDataSource('cache');
          setLastSynced(stored.syncedAt ?? null);
        }
      }
    }

    // 2. Fetch fresh period data from the backend (Sale-based totals).
    try {
      const data = await AuthService.apiRequest<any>(`/reports?period=${period}`);

      const freshData: PeriodReportData = {
        totalRevenue: typeof data?.totalRevenue === 'number' ? data.totalRevenue : (Number(data?.totalRevenue) || 0),
        topProducts: Array.isArray(data?.topProducts) ? data.topProducts : [],
        detailedSales: Array.isArray(data?.detailedSales) ? data.detailedSales : [],
      };

      periodCache.current[period] = freshData;
      const syncedAt = new Date().toISOString();
      await StorageService.saveReport(period, { data: freshData, syncedAt });

      // Only apply to state if user is still on this period
      if (selectedPeriodRef.current === period) {
        applyReport(freshData);
        setDataSource('server');
        setLastSynced(syncedAt);
      }
    } catch (error) {
      console.log('Backend reports API unavailable for:', period);
      if (selectedPeriodRef.current === period && !hadCache) {
        setDataSource('none');
      }
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  };

  const onRefresh = useCallback(async () => {
    setRefreshing(true);
    await fetchReportForPeriod(selectedPeriod);
  }, [selectedPeriod]);

  const handlePeriodChange = (newPeriod: string) => {
    if (newPeriod !== selectedPeriod) {
      setSelectedPeriod(newPeriod);
    }
  };

  return (
    <MainLayout title="Reports" activeRoute="Reports">
      <ScrollView
        style={styles.scrollView}
        contentContainerStyle={styles.scrollContent}
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={onRefresh} />
        }
      >
        {/* Period Selector Tabs */}
        <View style={styles.periodSelector}>
          {periods.map((period) => {
            const isActive = selectedPeriod === period.value;
            return (
              <TouchableOpacity
                key={period.value}
                style={[
                  styles.periodBtn,
                  isActive && styles.periodBtnActive,
                ]}
                onPress={() => handlePeriodChange(period.value)}
                activeOpacity={0.7}
              >
                <Text style={[
                  styles.periodBtnText,
                  isActive && styles.periodBtnTextActive,
                ]}>
                  {period.label}
                </Text>
              </TouchableOpacity>
            );
          })}
        </View>

            {/* Total Revenue Card */}
            <View style={styles.section}>
              <View style={styles.revenueCard}>
                <View style={styles.revenueHeaderRow}>
                  <View style={[styles.revenueIconWrap, { backgroundColor: colors.primary + '18' }]}>
                    <AppIcon name="wallet-outline" size={20} color={colors.primary} />
                  </View>
                  <Text style={styles.revenueLabel}>Total Revenue</Text>
                </View>
                <Text style={styles.revenueAmount}>{formatCurrency(totalRevenue)}</Text>
                <View style={styles.revenuePeriodBadge}>
                  <Text style={styles.revenuePeriodText}>
                    {selectedPeriod.charAt(0).toUpperCase() + selectedPeriod.slice(1)} Summary
                  </Text>
                </View>
              </View>
            </View>

            {dataSource !== 'server' && (
              <View style={styles.section}>
                <View style={styles.offlineBadge}>
                  <Text style={styles.offlineBadgeText}>
                    {dataSource === 'cache'
                      ? `Offline — showing the last synced report${lastSynced ? ` from ${new Date(lastSynced).toLocaleString()}` : ''}. Figures may be outdated; pull to refresh to retry.`
                      : 'Offline — no synced report stored for this period yet. Connect to the internet to load the official figures.'}
                  </Text>
                </View>
              </View>
            )}

            {/* Top 5 Products */}
            <View style={styles.section}>
              <View style={styles.sectionHeader}>
                <Text style={styles.sectionTitle}>Top Selling Products</Text>
                {topProducts.length > 0 && (
                  <Text style={styles.sectionMeta}>{topProducts.length} items</Text>
                )}
              </View>

              {topProducts.length === 0 ? (
                <View style={styles.emptyState}>
                  <View style={styles.emptyIconWrap}>
                    <AppIcon name="bar-chart-outline" size={36} color={colors.textPlaceholder} />
                  </View>
                  <Text style={styles.emptyTitle}>No Sales Recorded</Text>
                  <Text style={styles.emptyText}>Sales recorded in this period will appear here.</Text>
                </View>
              ) : (
                <View style={styles.topProductsList}>
                  {topProducts.slice(0, 5).map((item, index) => {
                    const rankStyle = index === 0 ? styles.rank1 : index === 1 ? styles.rank2 : index === 2 ? styles.rank3 : styles.rankOther;
                    const productName = item.product?.name || 'Unknown Product';
                    const categoryName = item.product?.category?.name || 'Uncategorized';

                    return (
                      <View key={item.product_id || index} style={[styles.topProductItem, index === topProducts.length - 1 && { borderBottomWidth: 0 }]}>
                        <View style={[styles.rankBadge, rankStyle]}>
                          <Text style={styles.rankText}>{index + 1}</Text>
                        </View>
                        <View style={styles.productInfo}>
                          <Text style={styles.productName} numberOfLines={1}>
                            {productName}
                          </Text>
                          <Text style={styles.productCategory}>
                            {categoryName}
                          </Text>
                        </View>
                        <View style={styles.productStats}>
                          <Text style={styles.productSold}>{item.total_sold} sold</Text>
                          <Text style={styles.productRevenue}>{formatCurrency(item.revenue)}</Text>
                        </View>
                      </View>
                    );
                  })}
                </View>
              )}
            </View>

            {/* Detailed Sales Report */}
            <View style={styles.section}>
              <View style={styles.sectionHeader}>
                <Text style={styles.sectionTitle}>Detailed Sales Breakdown</Text>
              </View>

              {detailedSales.length === 0 ? (
                <View style={styles.emptyState}>
                  <View style={styles.emptyIconWrap}>
                    <AppIcon name="clipboard-outline" size={36} color={colors.textPlaceholder} />
                  </View>
                  <Text style={styles.emptyTitle}>No Detailed Data</Text>
                  <Text style={styles.emptyText}>Transactions recorded in this period will appear here.</Text>
                </View>
              ) : (
                <View style={styles.tableCard}>
                  {/* Table Header */}
                  <View style={styles.tableHeader}>
                    <Text style={[styles.tableHeaderText, { flex: 2 }]}>Product</Text>
                    <Text style={[styles.tableHeaderText, { flex: 1, textAlign: 'center' }]}>Sold</Text>
                    <Text style={[styles.tableHeaderText, { flex: 1, textAlign: 'center' }]}>Orders</Text>
                    <Text style={[styles.tableHeaderText, { flex: 1.5, textAlign: 'right' }]}>Revenue</Text>
                  </View>
                  
                  {/* Table Rows */}
                  {detailedSales.map((item, index) => (
                    <View key={item.product_id || index} style={[styles.tableRow, index % 2 === 1 && styles.tableRowAlt]}>
                      <View style={{ flex: 2 }}>
                        <Text style={styles.tableCellText} numberOfLines={1}>{item.product?.name || 'N/A'}</Text>
                        <Text style={styles.tableCellSub}>{item.product?.category?.name || 'Uncategorized'}</Text>
                      </View>
                      <Text style={[styles.tableCellText, { flex: 1, textAlign: 'center' }]}>{item.total_sold}</Text>
                      <Text style={[styles.tableCellText, { flex: 1, textAlign: 'center' }]}>{item.transaction_count}</Text>
                      <Text style={[styles.tableCellText, styles.tableCellRevenue, { flex: 1.5, textAlign: 'right' }]}>
                        {formatCurrency(item.revenue)}
                      </Text>
                    </View>
                  ))}
                </View>
              )}
            </View>
      </ScrollView>
    </MainLayout>
  );
};

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
  loadingContainer: {
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 60,
    backgroundColor: colors.background,
  },
  loadingText: {
    marginTop: 12,
    fontSize: 14,
    color: colors.textMuted,
  },
  scrollView: {
    flex: 1,
    backgroundColor: colors.background,
  },
  scrollContent: {
    padding: 16,
    paddingBottom: 100,
  },
  periodSelector: {
    flexDirection: 'row',
    backgroundColor: colors.surface,
    borderRadius: 14,
    padding: 4,
    marginBottom: 16,
    borderWidth: 1,
    borderColor: colors.border,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.04,
    shadowRadius: 3,
    elevation: 1,
  },
  periodBtn: {
    flex: 1,
    paddingVertical: 9,
    borderRadius: 10,
    alignItems: 'center',
  },
  periodBtnActive: {
    backgroundColor: colors.primary,
    shadowColor: colors.primary,
    shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.2,
    shadowRadius: 4,
    elevation: 2,
  },
  periodBtnText: {
    fontSize: 13,
    fontWeight: '600',
    color: colors.textMuted,
  },
  periodBtnTextActive: {
    color: '#ffffff',
    fontWeight: '700',
  },
  section: {
    marginBottom: 20,
  },
  sectionHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 12,
  },
  sectionTitle: {
    fontSize: 16,
    fontWeight: '700',
    color: colors.textPrimary,
  },
  sectionMeta: {
    fontSize: 12,
    color: colors.textMuted,
    fontWeight: '500',
  },
  revenueCard: {
    backgroundColor: colors.surface,
    borderRadius: 16,
    padding: 20,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: colors.border,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.04,
    shadowRadius: 3,
    elevation: 1,
  },
  revenueHeaderRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    marginBottom: 8,
  },
  revenueIconWrap: {
    width: 32,
    height: 32,
    borderRadius: 8,
    justifyContent: 'center',
    alignItems: 'center',
  },
  revenueLabel: {
    fontSize: 14,
    fontWeight: '600',
    color: colors.textSecondary,
  },
  revenueAmount: {
    fontSize: 32,
    fontWeight: '800',
    color: colors.primary,
    marginBottom: 8,
  },
  revenuePeriodBadge: {
    backgroundColor: colors.surfaceAlt,
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: 10,
    borderWidth: 1,
    borderColor: colors.border,
  },
  revenuePeriodText: {
    fontSize: 12,
    color: colors.textMuted,
    fontWeight: '600',
  },
  offlineBadge: {
    backgroundColor: colors.surfaceAlt,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 10,
    paddingHorizontal: 12,
    paddingVertical: 8,
  },
  offlineBadgeText: {
    fontSize: 12,
    color: colors.textMuted,
    fontWeight: '600',
  },
  topProductsList: {
    backgroundColor: colors.surface,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: colors.border,
    overflow: 'hidden',
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.04,
    shadowRadius: 3,
    elevation: 1,
  },
  topProductItem: {
    flexDirection: 'row',
    alignItems: 'center',
    padding: 12,
    borderBottomWidth: 1,
    borderBottomColor: colors.borderLight,
  },
  rankBadge: {
    width: 28,
    height: 28,
    borderRadius: 14,
    justifyContent: 'center',
    alignItems: 'center',
    marginRight: 10,
    flexShrink: 0,
  },
  rank1: { backgroundColor: '#f59e0b' },
  rank2: { backgroundColor: '#94a3b8' },
  rank3: { backgroundColor: '#d97706' },
  rankOther: { backgroundColor: colors.primary },
  rankText: {
    fontSize: 12,
    fontWeight: '800',
    color: '#ffffff',
  },
  productInfo: {
    flex: 1,
    marginRight: 8,
  },
  productName: {
    fontSize: 14,
    fontWeight: '700',
    color: colors.textPrimary,
    marginBottom: 2,
  },
  productCategory: {
    fontSize: 11,
    color: colors.textMuted,
  },
  productStats: {
    alignItems: 'flex-end',
  },
  productSold: {
    fontSize: 12,
    fontWeight: '600',
    color: colors.textSecondary,
  },
  productRevenue: {
    fontSize: 13,
    fontWeight: '700',
    color: colors.primary,
    marginTop: 2,
  },
  emptyState: {
    backgroundColor: colors.surface,
    borderRadius: 14,
    padding: 30,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: colors.border,
  },
  emptyIconWrap: {
    width: 56,
    height: 56,
    borderRadius: 28,
    backgroundColor: colors.surfaceAlt,
    justifyContent: 'center',
    alignItems: 'center',
    marginBottom: 10,
  },
  emptyTitle: {
    fontSize: 15,
    fontWeight: '700',
    color: colors.textPrimary,
    marginBottom: 4,
  },
  emptyText: {
    fontSize: 12,
    color: colors.textMuted,
    textAlign: 'center',
    maxWidth: 240,
  },
  tableCard: {
    backgroundColor: colors.surface,
    borderRadius: 14,
    overflow: 'hidden',
    borderWidth: 1,
    borderColor: colors.border,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.04,
    shadowRadius: 3,
    elevation: 1,
  },
  tableHeader: {
    flexDirection: 'row',
    backgroundColor: colors.surfaceAlt,
    paddingVertical: 10,
    paddingHorizontal: 12,
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
  },
  tableHeaderText: {
    fontSize: 11,
    fontWeight: '700',
    color: colors.textMuted,
    textTransform: 'uppercase',
    letterSpacing: 0.3,
  },
  tableRow: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: 10,
    paddingHorizontal: 12,
    borderBottomWidth: 1,
    borderBottomColor: colors.borderLight,
  },
  tableRowAlt: {
    backgroundColor: colors.surfaceAlt + '60',
  },
  tableCellText: {
    fontSize: 13,
    color: colors.textPrimary,
    fontWeight: '600',
  },
  tableCellSub: {
    fontSize: 10,
    color: colors.textPlaceholder,
    marginTop: 1,
  },
  tableCellRevenue: {
    fontWeight: '700',
    color: colors.primary,
  },
});

export default ReportsScreen;