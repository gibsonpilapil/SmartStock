import React, { useState, useCallback, useEffect } from 'react';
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
import { useNavigation, useFocusEffect } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { RootStackParamList } from '../types/navigation';
import { Product } from '../types/product';
import { DashboardData, StockStatus, CategoryDistribution, Transaction } from '../types/dashboard';
import { StorageService } from '../services/storage';
import { ProductService } from '../services/product';
import { TransactionService } from '../services/transaction';
import { AuthService } from '../services/auth';
import { 
  formatNumber, 
  formatTime, 
  formatCurrency,
  getCategoryName,
} from '../utils/helpers';
import MainLayout from '../components/MainLayout';
import RapidBarcodeScanner from '../components/RapidBarcodeScanner';
import { SkeletonCard } from '../components/ui/SkeletonCard';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { AppIcon } from '../components/ui/AppIcon';
import { useScreenGuard } from '../hooks/useScreenGuard';
import { canAccess } from '../permissions';

type DashboardScreenNavigationProp = NativeStackNavigationProp<RootStackParamList, 'Dashboard'>;

const { width } = Dimensions.get('window');

const DashboardScreen: React.FC = () => {
  const { colors } = useTheme();
  const styles = createStyles(colors);
  const navigation = useNavigation<DashboardScreenNavigationProp>();
  useScreenGuard('Dashboard');
  const [isLoading, setIsLoading] = useState<boolean>(true);
  const [initialLoaded, setInitialLoaded] = useState<boolean>(false);
  const [refreshing, setRefreshing] = useState<boolean>(false);
  const [userRole, setUserRole] = useState<string | null>(null);
  const [userName, setUserName] = useState<string>('Staff');
  const [rapidScannerVisible, setRapidScannerVisible] = useState<boolean>(false);
  const [dashboardData, setDashboardData] = useState<DashboardData>({
    totalItems: 0,
    totalValue: 0,
    lowStockItems: 0,
    todayTransactions: 0,
    expiringItems: 0,
    stockStatus: {
      in_stock: 0,
      low_stock: 0,
      out_of_stock: 0,
    },
    categories: [],
    recentTransactions: [],
  });

  useEffect(() => {
    AuthService.getCurrentUser().then(user => {
      if (user?.role) setUserRole(user.role);
      if (user?.name) setUserName(user.name);
    });
  }, []);

  useFocusEffect(
    useCallback(() => {
      loadDashboardData(!initialLoaded);
      setInitialLoaded(true);
    }, [initialLoaded])
  );

  const loadDashboardData = async (showLoading: boolean = false) => {
    const currentUser = await AuthService.getCurrentUser();
    if (!currentUser?.role || !canAccess(currentUser.role as any, 'Dashboard')) {
      setIsLoading(false);
      setRefreshing(false);
      return;
    }

    // 1. Instant cache load
    try {
      const [cachedProducts, cachedTxns] = await Promise.all([
        StorageService.getProducts(),
        StorageService.getTransactions(),
      ]);

      if ((cachedProducts && cachedProducts.length > 0) || (cachedTxns && cachedTxns.length > 0)) {
        const cachedMetrics = calculateDashboardMetrics(cachedProducts || [], cachedTxns || []);
        setDashboardData(cachedMetrics);
        setIsLoading(false);
      } else if (showLoading) {
        setIsLoading(true);
      }
    } catch {
      if (showLoading) setIsLoading(true);
    }

    // 2. Fresh background fetch in parallel. A failed fetch must NOT be
    // treated as "empty": the old code caught each error into [] and then
    // SAVED that over the good cache, zeroing the whole dashboard (and
    // the stored products/transactions) whenever the server was
    // unreachable — e.g. a Render cold start. Only data that actually
    // arrived is saved and shown; the rest falls back to the cache.
    const [productsResult, txnsResult] = await Promise.allSettled([
      ProductService.getProducts(),
      TransactionService.getTransactions(),
    ]);

    const apiProducts = productsResult.status === 'fulfilled' ? productsResult.value : null;
    const apiTxnsResponse = txnsResult.status === 'fulfilled' ? txnsResult.value : null;

    if (apiProducts === null && apiTxnsResponse === null) {
      console.log('API unavailable, keeping current dashboard metrics');
      setIsLoading(false);
      setRefreshing(false);
      return;
    }

    try {
      const transactions = apiTxnsResponse === null
        ? await StorageService.getTransactions()
        : (Array.isArray(apiTxnsResponse)
          ? apiTxnsResponse
          : (apiTxnsResponse as any)?.data || []);
      const products = apiProducts === null
        ? await StorageService.getProducts()
        : apiProducts;

      if (apiProducts !== null) {
        await StorageService.saveProducts(apiProducts);
      }
      if (apiTxnsResponse !== null) {
        await StorageService.saveTransactions(transactions);
      }

      const freshMetrics = calculateDashboardMetrics(products, transactions);
      setDashboardData(freshMetrics);
    } catch (error) {
      console.log('API unavailable, keeping current dashboard metrics');
    } finally {
      setIsLoading(false);
      setRefreshing(false);
    }
  };
const calculateDashboardMetrics = (products: Product[], transactions: any[]): DashboardData => {
  // Ensure transactions is an array
  const txns = Array.isArray(transactions) ? transactions : [];
  
  const totalItems = products.length;

  const totalValue = products.reduce((total, product) => {
    return total + ((product.quantity || 0) * (product.unit_price || 0));
  }, 0);

  const lowStockItems = products.filter(p => {
    const threshold = p.min_stock || 10;
    return (p.quantity || 0) < threshold;
  }).length;

  // Products expired or expiring within 7 days
  const expiringItems = products.filter(p => {
    if (!p.expiry_date) return false;
    const expiry = new Date(p.expiry_date);
    const diffDays = Math.ceil((expiry.getTime() - Date.now()) / (1000 * 60 * 60 * 24));
    return diffDays <= 7;
  }).length;

  const stockStatus: StockStatus = {
    in_stock: products.filter(p => {
      const threshold = p.min_stock || 10;
      return (p.quantity || 0) >= threshold;
    }).length,
    low_stock: products.filter(p => {
      const threshold = p.min_stock || 10;
      return (p.quantity || 0) > 0 && (p.quantity || 0) < threshold;
    }).length,
    out_of_stock: products.filter(p => (p.quantity || 0) === 0).length,
  };

  const categoryMap = new Map<string, number>();
  products.forEach(product => {
    const catName = getCategoryName(product.category);
    const count = categoryMap.get(catName) || 0;
    categoryMap.set(catName, count + 1);
  });
  
  const categories: CategoryDistribution[] = Array.from(categoryMap.entries())
    .map(([name, count]) => ({ name, count }))
    .sort((a, b) => b.count - a.count);

  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const todayTransactions = txns.filter(t => {
    if (!t.created_at) return false;
    const transactionDate = new Date(t.created_at);
    return transactionDate >= today;
  }).length;

  const recentTransactions = txns
    .filter(t => t.created_at)
    .sort((a, b) => new Date(b.created_at).getTime() - new Date(a.created_at).getTime())
    .slice(0, 10);

  return {
    totalItems,
    totalValue,
    lowStockItems,
    todayTransactions,
    expiringItems,
    stockStatus,
    categories,
    recentTransactions,
  };
};

  const onRefresh = useCallback(async () => {
    setRefreshing(true);
    await loadDashboardData();
  }, []);

  const getTransactionIcon = (type: string): string => {
    return type === 'stock_in' ? 'arrow-down-circle' : 'arrow-up-circle';
  };

  const getTransactionColor = (type: string): string => {
    return type === 'stock_in' ? '#10b981' : '#ef4444';
  };

  const hasProducts = dashboardData.totalItems > 0;
  const hasTransactions = dashboardData.recentTransactions.length > 0;

  if (isLoading && !refreshing && !initialLoaded) {
    return (
      <MainLayout title="Dashboard" activeRoute="Dashboard">
        <View style={styles.skeletonContainer}>
          <SkeletonCard height={90} borderRadius={16} />
          <View style={styles.skeletonGrid}>
            <SkeletonCard width="48%" height={100} />
            <SkeletonCard width="48%" height={100} />
            <SkeletonCard width="48%" height={100} />
            <SkeletonCard width="48%" height={100} />
          </View>
          <SkeletonCard height={140} borderRadius={16} />
          <SkeletonCard height={200} borderRadius={16} />
        </View>
      </MainLayout>
    );
  }

  return (
    <MainLayout title="Dashboard" activeRoute="Dashboard">
      <ScrollView
        style={styles.scrollView}
        contentContainerStyle={styles.scrollContent}
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={onRefresh} />
        }
      >
        {/* Cashier Shift Barcode POS Action Card */}
        {userRole === 'Cashier' && (
          <View style={[styles.cashierHeroCard, { backgroundColor: colors.surface, borderColor: colors.border }]}>
            <View style={styles.cashierHeroContent}>
              <View>
                <View style={styles.shiftPill}>
                  <View style={styles.shiftDot} />
                  <Text style={styles.shiftPillText}>CASHIER ACTIVE SHIFT</Text>
                </View>
                <Text style={[styles.cashierGreeting, { color: colors.textPrimary }]}>
                  Hello, {userName}
                </Text>
                <Text style={[styles.cashierSub, { color: colors.textMuted }]}>
                  {dashboardData.todayTransactions} stock movements recorded today
                </Text>
              </View>
            </View>

            <TouchableOpacity
              style={[styles.rapidPosBtn, { backgroundColor: colors.primary }]}
              activeOpacity={0.8}
              onPress={() => navigation.navigate('POS')}
            >
              <AppIcon name="cart-outline" size={22} color="#ffffff" />
              <Text style={styles.rapidPosBtnText}>Open Mobile POS Register</Text>
            </TouchableOpacity>
          </View>
        )}



        {/* Quick Stats */}
        <View style={styles.section}>
          <View style={styles.sectionHeader}>
            <Text style={styles.sectionTitle}>Overview</Text>
            <View style={styles.liveBadge}>
              <View style={styles.liveDot} />
              <Text style={styles.liveBadgeText}>Live</Text>
            </View>
          </View>

          <View style={styles.statsGrid}>
            <TouchableOpacity 
              style={[styles.statCard, { borderTopColor: colors.primary, borderTopWidth: 3 }]} 
              onPress={() => navigation.navigate('Products')}
              activeOpacity={0.7}
            >
              <View style={[styles.statIconBadge, { backgroundColor: colors.primary + '18' }]}>
                <AppIcon name="cube-outline" size={20} color={colors.primary} />
              </View>
              <Text style={styles.statValue}>{dashboardData.totalItems}</Text>
              <Text style={styles.statLabel}>Total Products</Text>
            </TouchableOpacity>

            <View style={[styles.statCard, { borderTopColor: colors.success, borderTopWidth: 3 }]}>
              <View style={[styles.statIconBadge, { backgroundColor: colors.success + '18' }]}>
                <AppIcon name="wallet-outline" size={20} color={colors.success} />
              </View>
              <Text style={styles.statValue}>{formatCurrency(dashboardData.totalValue)}</Text>
              <Text style={styles.statLabel}>Total Value</Text>
            </View>

            <TouchableOpacity 
              style={[styles.statCard, { borderTopColor: colors.warning, borderTopWidth: 3 }]} 
              onPress={() => navigation.navigate('Products')}
              activeOpacity={0.7}
            >
              <View style={[styles.statIconBadge, { backgroundColor: colors.warning + '18' }]}>
                <AppIcon name="warning-outline" size={20} color={colors.warning} />
              </View>
              <Text style={[styles.statValue, { color: dashboardData.lowStockItems > 0 ? colors.danger : colors.success }]}>
                {dashboardData.lowStockItems}
              </Text>
              <Text style={styles.statLabel}>Low Stock</Text>
            </TouchableOpacity>

            <TouchableOpacity 
              style={[styles.statCard, { borderTopColor: colors.danger, borderTopWidth: 3 }]} 
              onPress={() => navigation.navigate('Products')}
              activeOpacity={0.7}
            >
              <View style={[styles.statIconBadge, { backgroundColor: colors.danger + '18' }]}>
                <AppIcon name="time-outline" size={20} color={colors.danger} />
              </View>
              <Text style={[styles.statValue, { color: dashboardData.expiringItems > 0 ? colors.danger : colors.success }]}>
                {dashboardData.expiringItems}
              </Text>
              <Text style={styles.statLabel}>Expiring Soon</Text>
            </TouchableOpacity>
          </View>

          {/* Today's Activity Banner */}
          <TouchableOpacity 
            style={styles.activityBanner}
            onPress={() => navigation.navigate('Transactions')}
            activeOpacity={0.7}
          >
            <View style={styles.activityLeft}>
              <View style={[styles.statIconBadge, { backgroundColor: colors.info + '18' }]}>
                <AppIcon name="swap-vertical-outline" size={20} color={colors.info} />
              </View>
              <View>
                <Text style={styles.activityTitle}>Today's Transactions</Text>
                <Text style={styles.activitySubtitle}>Stock movements recorded</Text>
              </View>
            </View>
            <View style={styles.activityRight}>
              <Text style={styles.activityCount}>{dashboardData.todayTransactions}</Text>
              <AppIcon name="chevron-forward" size={16} color={colors.textPlaceholder} />
            </View>
          </TouchableOpacity>
        </View>

        {/* Stock Status */}
        {hasProducts && (
          <View style={styles.section}>
            <View style={styles.sectionHeader}>
              <Text style={styles.sectionTitle}>Stock Status</Text>
            </View>
            <View style={styles.stockStatusCard}>
              {(['in_stock', 'low_stock', 'out_of_stock'] as const).map((key) => {
                const value = dashboardData.stockStatus[key];
                const percentage = dashboardData.totalItems > 0 ? (value / dashboardData.totalItems) * 100 : 0;
                const barColor = key === 'in_stock' ? colors.success : key === 'low_stock' ? colors.warning : colors.danger;
                const label = key === 'in_stock' ? 'In Stock' : key === 'low_stock' ? 'Low Stock' : 'Out of Stock';
                
                return (
                  <View key={key} style={styles.stockStatusItem}>
                    <View style={styles.stockStatusHeader}>
                      <View style={styles.stockStatusLabelWrap}>
                        <View style={[styles.statusDot, { backgroundColor: barColor }]} />
                        <Text style={styles.stockStatusLabel}>{label}</Text>
                      </View>
                      <Text style={styles.stockStatusValue}>{value} items ({percentage.toFixed(0)}%)</Text>
                    </View>
                    <View style={styles.progressBar}>
                      <View style={[styles.progressFill, { width: Math.max(percentage, 2) + '%' as any, backgroundColor: barColor }]} />
                    </View>
                  </View>
                );
              })}
            </View>
          </View>
        )}

        {/* Categories */}
        {dashboardData.categories.length > 0 && (
          <View style={styles.section}>
            <View style={styles.sectionHeader}>
              <Text style={styles.sectionTitle}>Categories</Text>
              <Text style={styles.sectionMeta}>{dashboardData.categories.length} total</Text>
            </View>
            <View style={styles.categoriesGrid}>
              {dashboardData.categories.map((category, index) => (
                <View key={index} style={styles.categoryCard}>
                  <View style={styles.categoryHeader}>
                    <Text style={styles.categoryName}>{category.name}</Text>
                    <Text style={styles.categoryCount}>{category.count} items</Text>
                  </View>
                  <View style={styles.categoryBar}>
                    <View style={[styles.categoryBarFill, { width: Math.min((category.count / Math.max(...dashboardData.categories.map(c => c.count), 1)) * 100, 100) + '%' as any }]} />
                  </View>
                </View>
              ))}
            </View>
          </View>
        )}

        {/* Recent Transactions */}
        <View style={styles.section}>
          <View style={styles.sectionHeader}>
            <Text style={styles.sectionTitle}>Recent Activity</Text>
            {hasTransactions && (
              <TouchableOpacity onPress={() => navigation.navigate('Transactions')} hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}>
                <Text style={styles.viewAllText}>View All →</Text>
              </TouchableOpacity>
            )}
          </View>
          {!hasTransactions ? (
            <View style={styles.emptyState}>
              <View style={styles.emptyIconWrap}><AppIcon name="clipboard-outline" size={36} color={colors.textPlaceholder} /></View>
              <Text style={styles.emptyTitle}>No transactions yet</Text>
              <Text style={styles.emptyText}>Stock ins and outs will show up here.</Text>
            </View>
          ) : (
            dashboardData.recentTransactions.slice(0, 5).map((transaction) => (
              <View key={transaction.id} style={styles.transactionItem}>
                <View style={[styles.transactionIcon, { backgroundColor: getTransactionColor(transaction.type) + '18' }]}>
                  <AppIcon
                    name={transaction.type === 'stock_in' ? 'arrow-down' : 'arrow-up'}
                    size={16}
                    color={getTransactionColor(transaction.type)}
                  />
                </View>
                <View style={styles.transactionDetails}>
                  <View style={styles.transactionTopRow}>
                    <Text style={styles.transactionProduct} numberOfLines={1}>{transaction.product?.name || 'Unknown'}</Text>
                    <Text style={[styles.transactionQty, { color: getTransactionColor(transaction.type) }]}>
                      {transaction.type === 'stock_in' ? '+' : '-'}{Math.abs(transaction.quantity)} {transaction.product?.unit || 'pcs'}
                    </Text>
                  </View>
                  <View style={styles.transactionBottomRow}>
                    <Text style={styles.transactionTypeLabel}>
                      {transaction.type === 'stock_in' ? 'Stock In' : 'Stock Out'}
                    </Text>
                    <Text style={styles.transactionTime}>{formatTime(transaction.created_at)}</Text>
                  </View>
                </View>
              </View>
            ))
          )}
        </View>

        {/* Quick Actions */}
        <View style={styles.section}>
          <View style={styles.sectionHeader}>
            <Text style={styles.sectionTitle}>Quick Shortcuts</Text>
          </View>
          <View style={styles.quickActions}>
            <TouchableOpacity style={styles.actionCard} onPress={() => navigation.navigate('Products')} activeOpacity={0.7}>
              <View style={[styles.actionIconWrap, { backgroundColor: colors.primary + '18' }]}>
                <AppIcon name="add-circle-outline" size={22} color={colors.primary} />
              </View>
              <Text style={styles.actionTitle}>Add Product</Text>
              <Text style={styles.actionDesc}>Create new item</Text>
            </TouchableOpacity>

            <TouchableOpacity style={styles.actionCard} onPress={() => navigation.navigate('Products')} activeOpacity={0.7}>
              <View style={[styles.actionIconWrap, { backgroundColor: colors.info + '18' }]}>
                <AppIcon name="cube-outline" size={22} color={colors.info} />
              </View>
              <Text style={styles.actionTitle}>Inventory</Text>
              <Text style={styles.actionDesc}>{dashboardData.totalItems} items</Text>
            </TouchableOpacity>

            <TouchableOpacity style={styles.actionCard} onPress={() => navigation.navigate('Transactions')} activeOpacity={0.7}>
              <View style={[styles.actionIconWrap, { backgroundColor: colors.success + '18' }]}>
                <AppIcon name="swap-vertical-outline" size={22} color={colors.success} />
              </View>
              <Text style={styles.actionTitle}>Transactions</Text>
              <Text style={styles.actionDesc}>Record stock</Text>
            </TouchableOpacity>

            <TouchableOpacity style={styles.actionCard} onPress={() => navigation.navigate('Reports')} activeOpacity={0.7}>
              <View style={[styles.actionIconWrap, { backgroundColor: colors.warning + '18' }]}>
                <AppIcon name="bar-chart-outline" size={22} color={colors.warning} />
              </View>
              <Text style={styles.actionTitle}>Reports</Text>
              <Text style={styles.actionDesc}>View metrics</Text>
            </TouchableOpacity>
          </View>
        </View>
      </ScrollView>

      {/* Rapid Continuous Barcode POS Scanner Modal */}
      <RapidBarcodeScanner
        visible={rapidScannerVisible}
        onClose={() => setRapidScannerVisible(false)}
        onComplete={() => {
          loadDashboardData();
        }}
      />
    </MainLayout>
  );
};

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
  skeletonContainer: {
    padding: 16,
    gap: 12,
    backgroundColor: colors.background,
  },
  skeletonGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
    gap: 10,
    marginVertical: 4,
  },
  cashierHeroCard: {
    borderRadius: 16,
    borderWidth: 1,
    padding: 16,
    marginBottom: 20,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.06,
    shadowRadius: 6,
    elevation: 2,
  },
  cashierHeroContent: {
    marginBottom: 14,
  },
  shiftPill: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: 'rgba(16, 185, 129, 0.15)',
    paddingHorizontal: 8,
    paddingVertical: 3,
    borderRadius: 12,
    alignSelf: 'flex-start',
    marginBottom: 6,
    gap: 5,
  },
  shiftDot: {
    width: 6,
    height: 6,
    borderRadius: 3,
    backgroundColor: '#10b981',
  },
  shiftPillText: {
    fontSize: 10,
    fontWeight: '800',
    color: '#10b981',
    letterSpacing: 0.5,
  },
  cashierGreeting: {
    fontSize: 18,
    fontWeight: '800',
    marginBottom: 2,
  },
  cashierSub: {
    fontSize: 13,
  },
  rapidPosBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 12,
    paddingHorizontal: 16,
    borderRadius: 12,
    gap: 8,
  },
  rapidPosBtnText: {
    color: '#ffffff',
    fontSize: 15,
    fontWeight: '700',
  },
  loadingContainer: {
    flex: 1,
    justifyContent: 'center',
    alignItems: 'center',
  },
  loadingText: {
    marginTop: 12,
    fontSize: 15,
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
    letterSpacing: 0.2,
  },
  sectionMeta: {
    fontSize: 12,
    color: colors.textMuted,
    fontWeight: '500',
  },
  liveBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.successBg,
    paddingHorizontal: 8,
    paddingVertical: 3,
    borderRadius: 12,
    gap: 5,
  },
  liveDot: {
    width: 6,
    height: 6,
    borderRadius: 3,
    backgroundColor: colors.success,
  },
  liveBadgeText: {
    fontSize: 11,
    fontWeight: '700',
    color: colors.success,
    textTransform: 'uppercase',
  },
  statsGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 10,
    marginBottom: 10,
  },
  statCard: {
    width: (width - 42) / 2,
    padding: 14,
    borderRadius: 14,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.04,
    shadowRadius: 3,
    elevation: 1,
  },
  statIconBadge: {
    width: 36,
    height: 36,
    borderRadius: 10,
    justifyContent: 'center',
    alignItems: 'center',
    marginBottom: 8,
  },
  statValue: {
    fontSize: 18,
    fontWeight: '800',
    color: colors.textPrimary,
    marginBottom: 2,
  },
  statLabel: {
    fontSize: 11,
    fontWeight: '600',
    color: colors.textMuted,
    textTransform: 'uppercase',
    letterSpacing: 0.3,
  },
  activityBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    backgroundColor: colors.surface,
    padding: 14,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: colors.border,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.04,
    shadowRadius: 3,
    elevation: 1,
  },
  activityLeft: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
  },
  activityTitle: {
    fontSize: 14,
    fontWeight: '600',
    color: colors.textPrimary,
  },
  activitySubtitle: {
    fontSize: 11,
    color: colors.textMuted,
    marginTop: 1,
  },
  activityRight: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  activityCount: {
    fontSize: 18,
    fontWeight: '700',
    color: colors.info,
  },
  stockStatusCard: {
    backgroundColor: colors.surface,
    borderRadius: 14,
    padding: 16,
    borderWidth: 1,
    borderColor: colors.border,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.04,
    shadowRadius: 3,
    elevation: 1,
  },
  stockStatusItem: {
    marginBottom: 14,
  },
  stockStatusHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 6,
  },
  stockStatusLabelWrap: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  statusDot: {
    width: 8,
    height: 8,
    borderRadius: 4,
  },
  stockStatusLabel: {
    fontSize: 13,
    fontWeight: '600',
    color: colors.textSecondary,
  },
  stockStatusValue: {
    fontSize: 12,
    fontWeight: '600',
    color: colors.textMuted,
  },
  progressBar: {
    height: 6,
    backgroundColor: colors.surfaceAlt,
    borderRadius: 3,
    overflow: 'hidden',
  },
  progressFill: {
    height: '100%',
    borderRadius: 3,
  },
  categoriesGrid: {
    gap: 8,
  },
  categoryCard: {
    backgroundColor: colors.surface,
    borderRadius: 12,
    padding: 12,
    borderWidth: 1,
    borderColor: colors.border,
  },
  categoryHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 6,
  },
  categoryName: {
    fontSize: 13,
    fontWeight: '600',
    color: colors.textSecondary,
  },
  categoryCount: {
    fontSize: 12,
    fontWeight: '700',
    color: colors.primary,
  },
  categoryBar: {
    height: 5,
    backgroundColor: colors.surfaceAlt,
    borderRadius: 2.5,
    overflow: 'hidden',
  },
  categoryBarFill: {
    height: '100%',
    backgroundColor: colors.primary,
    borderRadius: 2.5,
  },
  viewAllText: {
    fontSize: 13,
    fontWeight: '600',
    color: colors.primary,
  },
  emptyState: {
    backgroundColor: colors.surface,
    borderRadius: 14,
    padding: 28,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: colors.border,
  },
  emptyIconWrap: {
    marginBottom: 8,
  },
  emptyTitle: {
    fontSize: 14,
    fontWeight: '600',
    color: colors.textSecondary,
    marginBottom: 4,
  },
  emptyText: {
    fontSize: 12,
    color: colors.textMuted,
    textAlign: 'center',
  },
  transactionItem: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: 12,
    padding: 12,
    marginBottom: 8,
    borderWidth: 1,
    borderColor: colors.border,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.03,
    shadowRadius: 2,
    elevation: 1,
  },
  transactionIcon: {
    width: 36,
    height: 36,
    borderRadius: 10,
    justifyContent: 'center',
    alignItems: 'center',
    marginRight: 10,
  },
  transactionDetails: {
    flex: 1,
  },
  transactionTopRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 2,
  },
  transactionProduct: {
    fontSize: 13,
    fontWeight: '600',
    color: colors.textPrimary,
    flex: 1,
    marginRight: 8,
  },
  transactionQty: {
    fontSize: 13,
    fontWeight: '700',
  },
  transactionBottomRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  transactionTypeLabel: {
    fontSize: 11,
    color: colors.textMuted,
  },
  transactionTime: {
    fontSize: 11,
    color: colors.textPlaceholder,
  },
  quickActions: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 10,
  },
  actionCard: {
    flexBasis: '47.5%',
    flexGrow: 1,
    minWidth: 140,
    padding: 14,
    backgroundColor: colors.surface,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: colors.border,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.04,
    shadowRadius: 3,
    elevation: 1,
  },
  actionIconWrap: {
    width: 38,
    height: 38,
    borderRadius: 10,
    justifyContent: 'center',
    alignItems: 'center',
    marginBottom: 8,
  },
  actionTitle: {
    fontSize: 13,
    fontWeight: '700',
    color: colors.textPrimary,
    marginBottom: 2,
  },
  actionDesc: {
    fontSize: 11,
    color: colors.textMuted,
  },
});

export default DashboardScreen;