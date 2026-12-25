import React, { useState, useMemo, useEffect, useCallback } from 'react';
import {
  View,
  Text,
  StyleSheet,
  TouchableOpacity,
  TextInput,
  Dimensions,
  FlatList,
  ScrollView,
  RefreshControl,
  Alert,
  ActivityIndicator,
} from 'react-native';
import { useNavigation } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { RootStackParamList } from '../types/navigation';
import { Product } from '../types/product';
import { StorageService } from '../services/storage';
import { ProductService } from '../services/product';
import { AuthService } from '../services/auth';
import { formatNumber, getStatusColor, getStatusText, useDebounce } from '../utils/helpers';
import MainLayout from '../components/MainLayout';
import ProductsCRUD from '../components/ProductsCRUD';
import StockAuditModal from '../components/StockAuditModal';
import { SkeletonCard } from '../components/ui/SkeletonCard';
import { useTheme } from '../theme/ThemeContext';
import { useToast } from '../components/ui/Toast';
import { ThemeColors } from '../theme';
import { AppIcon } from '../components/ui/AppIcon';
import { useScreenGuard } from '../hooks/useScreenGuard';

type ProductsScreenNavigationProp = NativeStackNavigationProp<RootStackParamList, 'Products'>;

const { width } = Dimensions.get('window');

// The API merges a duplicate product add (same barcode/name) into the
// existing product and returns that same product (same id). Local list
// copies must therefore dedupe / upsert by id, never blindly append —
// otherwise the merged product renders twice until the next full reload.
const dedupeProductsById = (list: Product[]): Product[] => {
  const seen = new Set<number>();
  return list.filter((p) => {
    if (seen.has(p.id)) return false;
    seen.add(p.id);
    return true;
  });
};

const ProductsScreen: React.FC = () => {
  const { colors } = useTheme();
  const toast = useToast();
  const styles = createStyles(colors);
  const navigation = useNavigation<ProductsScreenNavigationProp>();
  useScreenGuard('Products');
  
  const [products, setProducts] = useState<Product[]>([]);
  const [userRole, setUserRole] = useState<string | null>(null);
  const [search, setSearch] = useState<string>('');
  const [activeFilter, setActiveFilter] = useState<'all' | 'low' | 'expiring' | 'expired'>('all');
  const [currentPage, setCurrentPage] = useState<number>(1);
  const [crudVisible, setCrudVisible] = useState<boolean>(false);
  const [crudMode, setCrudMode] = useState<'create' | 'edit' | 'view'>('create');
  const [selectedProduct, setSelectedProduct] = useState<Product | null>(null);
  const [auditModalVisible, setAuditModalVisible] = useState<boolean>(false);
  const [auditProductTarget, setAuditProductTarget] = useState<Product | null>(null);
  const [isLoading, setIsLoading] = useState<boolean>(true);
  const [refreshing, setRefreshing] = useState<boolean>(false);

  const isManager = userRole === 'Manager' || userRole === 'Admin';

  const itemsPerPage = 10;

  useEffect(() => {
    AuthService.getCurrentUser().then((user) => {
      if (user?.role) setUserRole(user.role);
    });
    loadProducts();
  }, []);

  const loadProducts = async () => {
    // 1. Instant cache load (0ms delay)
    try {
      const cached = await StorageService.getProducts();
      if (cached && cached.length > 0) {
        // Heal caches written before the create-upsert fix, which could
        // hold the same product id twice after a server-side merge.
        const dedupedCached = dedupeProductsById(cached);
        setProducts(dedupedCached);
        if (dedupedCached.length !== cached.length) {
          await StorageService.saveProducts(dedupedCached);
        }
        setIsLoading(false);
      }
    } catch {
      // Continue to API fetch
    }

    // 2. Background fresh revalidation
    try {
      const apiProducts = dedupeProductsById(await ProductService.getProducts());
      setProducts(apiProducts);
      await StorageService.saveProducts(apiProducts);
    } catch (error) {
      console.log('API unavailable, using cache');
    } finally {
      setIsLoading(false);
    }
  };

  const debouncedSearch = useDebounce(search, 250);

  const filteredProducts = useMemo(() => {
    let filtered = products;

    if (activeFilter === 'low') {
      filtered = filtered.filter(p => (p.quantity || 0) < (p.min_stock || 10));
    } else if (activeFilter === 'expiring') {
      filtered = filtered.filter(p => {
        if (!p.expiry_date) return false;
        const days = Math.ceil((new Date(p.expiry_date).getTime() - Date.now()) / (1000 * 60 * 60 * 24));
        return days >= 0 && days <= 7;
      });
    } else if (activeFilter === 'expired') {
      filtered = filtered.filter(p => {
        if (!p.expiry_date) return false;
        const days = Math.ceil((new Date(p.expiry_date).getTime() - Date.now()) / (1000 * 60 * 60 * 24));
        return days < 0;
      });
    }

    if (debouncedSearch) {
      const searchTerm = debouncedSearch.toLowerCase().trim();
      filtered = filtered.filter(product => {
        const nameMatch = (product.name || '').toLowerCase().includes(searchTerm);
        let categoryName = '';
        if (typeof product.category === 'string') {
          categoryName = product.category;
        } else if (product.category && typeof product.category === 'object') {
          categoryName = (product.category as any).name || '';
        }
        const categoryMatch = categoryName.toLowerCase().includes(searchTerm);
        const barcodeMatch = (product.barcode || '').toLowerCase().includes(searchTerm);
        
        return nameMatch || categoryMatch || barcodeMatch;
      });
    }
    return filtered;
  }, [products, debouncedSearch, activeFilter]);

  const totalValue = useMemo(() => {
    return products.reduce((total, product) => {
      return total + ((product.quantity || 0) * (product.unit_price || 0));
    }, 0);
  }, [products]);

  const lowStockCount = useMemo(() => {
    return products.filter(p => (p.quantity || 0) < (p.min_stock || 10)).length;
  }, [products]);

  const expiringCount = useMemo(() => {
    return products.filter(p => {
      if (!p.expiry_date) return false;
      const days = Math.ceil((new Date(p.expiry_date).getTime() - Date.now()) / (1000 * 60 * 60 * 24));
      return days >= 0 && days <= 7;
    }).length;
  }, [products]);

  const expiredCount = useMemo(() => {
    return products.filter(p => {
      if (!p.expiry_date) return false;
      const days = Math.ceil((new Date(p.expiry_date).getTime() - Date.now()) / (1000 * 60 * 60 * 24));
      return days < 0;
    }).length;
  }, [products]);

  const totalPages = Math.ceil(filteredProducts.length / itemsPerPage);

  const paginatedProducts = useMemo(() => {
    const start = (currentPage - 1) * itemsPerPage;
    const end = start + itemsPerPage;
    return filteredProducts.slice(start, end);
  }, [filteredProducts, currentPage]);

  const handleCreate = () => {
    setCrudMode('create');
    setSelectedProduct(null);
    setCrudVisible(true);
  };

  const handleEdit = (product: Product) => {
    setCrudMode('edit');
    setSelectedProduct(product);
    setCrudVisible(true);
  };

  const handleView = (product: Product) => {
    setCrudMode('view');
    setSelectedProduct(product);
    setCrudVisible(true);
  };

  const handleAudit = (product: Product) => {
    setAuditProductTarget(product);
    setAuditModalVisible(true);
  };

  const handleDelete = (productId: number) => {
    Alert.alert(
      'Delete Product',
      'Are you sure you want to delete this product?',
      [
        { text: 'Cancel', style: 'cancel' },
        { 
          text: 'Delete', 
          style: 'destructive',
          onPress: async () => {
            try {
              await ProductService.deleteProduct(productId);
              const updatedProducts = products.filter(p => p.id !== productId);
              setProducts(updatedProducts);
              await StorageService.saveProducts(updatedProducts);
              toast.show('Product deleted', 'success');
            } catch (error: any) {
              toast.show(error.message || 'Failed to delete product', 'error');
            }
          }
        },
      ]
    );
  };

  const handleSave = async (productData: Product) => {
    try {
      // The category id must be a real one from the server. ProductsCRUD
      // guarantees one before calling this (PR H); the old last-resort
      // categoryMap invented ids 1-10 by name, silently misfiling
      // products whenever the store's real ids differed.
      const categoryId = productData.category_id
        ? productData.category_id
        : typeof productData.category === 'object' && (productData.category as any)?.id
          ? (productData.category as any).id
          : 0;

      if (!categoryId) {
        toast.show('Please choose a valid category — if none are listed, reconnect and reopen the form', 'error');
        return;
      }

      const apiData: any = {
        name: productData.name,
        category_id: categoryId,
        quantity: productData.quantity,
        unit: productData.unit,
        unit_price: productData.unit_price,
        max_stock: productData.max_stock,
        min_stock: productData.min_stock,
        description: productData.description,
      };

      if (productData.expiry_date) {
        apiData.expiry_date = productData.expiry_date;
      }
      if (productData.barcode) {
        apiData.barcode = productData.barcode;
      }

      if (crudMode === 'create') {
        const newProduct = await ProductService.createProduct(apiData);
        // If the server merged this add into an existing product (same
        // barcode/name), the response carries that product's id — replace
        // its row in place instead of prepending a duplicate row.
        const wasMerged = products.some(p => p.id === newProduct.id);
        const nextProducts = wasMerged
          ? products.map(p => p.id === newProduct.id ? newProduct : p)
          : [newProduct, ...products];
        setProducts(nextProducts);
        await StorageService.saveProducts(nextProducts);
        toast.show(
          wasMerged
            ? `Stock added to existing product '${newProduct.name}'`
            : 'Product added successfully',
          'success'
        );
      } else if (crudMode === 'edit') {
        const updatedProduct = await ProductService.updateProduct(productData.id, apiData);
        setProducts(prev => prev.map(p => p.id === updatedProduct.id ? updatedProduct : p));
        await StorageService.saveProducts(products.map(p => p.id === updatedProduct.id ? updatedProduct : p));
        toast.show('Product updated successfully', 'success');
      }
      
      setCrudVisible(false);
    } catch (error: any) {
      toast.show(error.message || 'Failed to save product', 'error');
    }
  };

  const onRefresh = useCallback(async () => {
    setRefreshing(true);
    await loadProducts();
    setRefreshing(false);
  }, []);

  const renderProduct = ({ item }: { item: Product }) => {
    const quantity = item.quantity || 0;
    const unitPrice = item.unit_price || 0;
    const maxStock = item.max_stock || 100;
    const minStock = item.min_stock || 10;
    const statusColor = getStatusColor(quantity, minStock, maxStock);
    const statusText = getStatusText(quantity, minStock, maxStock);
    const stockPercentage = maxStock > 0 ? (quantity / maxStock) * 100 : 0;
    const categoryName = typeof item.category === 'object' 
      ? (item.category as any)?.name || 'Uncategorized'
      : item.category || 'Uncategorized'; 
    const expiryInfo = (() => {
      if (!item.expiry_date) return null;
      const days = Math.ceil((new Date(item.expiry_date).getTime() - Date.now()) / (1000 * 60 * 60 * 24));
      if (days < 0) return { label: `Expired ${Math.abs(days)}d ago`, color: colors.danger };
      if (days <= 7) return { label: days === 0 ? 'Expires today' : `${days}d left`, color: colors.warning };
      return { label: item.expiry_date.substring(0, 10), color: colors.textMuted };
    })();

    return (
      <TouchableOpacity 
        style={styles.productCard}
        onPress={() => handleView(item)}
        activeOpacity={0.7}
      >
        <View style={styles.productHeader}>
          <View style={{ flex: 1 }}>
            <Text style={styles.productName} numberOfLines={1}>{item.name || 'Unknown'}</Text>
            <Text style={styles.productCategory}>{categoryName}</Text>
          </View>
          <View style={[styles.statusBadge, { backgroundColor: statusColor + '20' }]}>
            <Text style={[styles.statusText, { color: statusColor }]}>{statusText}</Text>
          </View>
        </View>
        
        <View style={styles.stockBar}>
          <View style={[styles.stockBarFill, { width: Math.min(stockPercentage, 100) + '%' as any, backgroundColor: statusColor }]} />
        </View>

        <View style={styles.productDetails}>
          <View style={styles.detailRow}>
            <Text style={styles.detailLabel}>Stock:</Text>
            <Text style={styles.detailValue}>{quantity} {item.unit || 'pcs'}</Text>
          </View>
          <View style={styles.detailRow}>
            <Text style={styles.detailLabel}>Price:</Text>
            <Text style={styles.detailValue}>₱{formatNumber(unitPrice)}</Text>
          </View>
          <View style={styles.detailRow}>
            <Text style={styles.detailLabel}>Total Value:</Text>
            <Text style={styles.detailValue}>₱{formatNumber(quantity * unitPrice)}</Text>
          </View>
          {expiryInfo && (
            <View style={styles.detailRow}>
              <Text style={styles.detailLabel}>Expiry:</Text>
              <Text style={[styles.detailValue, { color: expiryInfo.color }]}>{expiryInfo.label}</Text>
            </View>
          )}
        </View>
        
        <View style={styles.productActions}>
          <TouchableOpacity style={[styles.actionBtn, styles.auditBtn]} onPress={() => handleAudit(item)} activeOpacity={0.7}>
            <AppIcon name="clipboard-outline" size={13} color={colors.primary} />
            <Text style={[styles.actionBtnText, { color: colors.primary, fontWeight: '700' }]}>Audit</Text>
          </TouchableOpacity>

          {isManager ? (
            <>
              <TouchableOpacity style={styles.actionBtn} onPress={() => handleEdit(item)} activeOpacity={0.7}>
                <AppIcon name="create-outline" size={13} color={colors.textSecondary} />
                <Text style={styles.actionBtnText}>Edit</Text>
              </TouchableOpacity>
              <TouchableOpacity style={styles.actionBtn} onPress={() => handleView(item)} activeOpacity={0.7}>
                <AppIcon name="eye-outline" size={13} color={colors.textSecondary} />
                <Text style={styles.actionBtnText}>View</Text>
              </TouchableOpacity>
              <TouchableOpacity style={styles.deleteIconBtn} onPress={() => handleDelete(item.id)} activeOpacity={0.7}>
                <AppIcon name="trash-outline" size={15} color="#dc2626" />
              </TouchableOpacity>
            </>
          ) : (
            <TouchableOpacity style={[styles.actionBtn, styles.viewDetailsBtn]} onPress={() => handleView(item)} activeOpacity={0.7}>
              <AppIcon name="eye-outline" size={14} color={colors.primary} />
              <Text style={[styles.actionBtnText, { color: colors.primary, fontWeight: '700' }]}>View</Text>
            </TouchableOpacity>
          )}
        </View>
      </TouchableOpacity>
    );
  };

  if (isLoading && products.length === 0) {
    return (
      <MainLayout title="Products" activeRoute="Products">
        <View style={{ flex: 1, padding: 16, gap: 12, backgroundColor: colors.background }}>
          <SkeletonCard height={44} borderRadius={10} />
          <SkeletonCard height={120} borderRadius={14} />
          <SkeletonCard height={120} borderRadius={14} />
          <SkeletonCard height={120} borderRadius={14} />
        </View>
      </MainLayout>
    );
  }

  return (
    <MainLayout title="Products" activeRoute="Products">
      <View style={styles.content}>
        <View style={styles.topBar}>
          <Text style={styles.productCount}>{products.length} {products.length === 1 ? 'item' : 'items'}</Text>
          {isManager ? (
            <View style={styles.topBarActions}>
              <TouchableOpacity
                style={styles.restockBtn}
                onPress={() => navigation.navigate('RecordPurchase')}
                activeOpacity={0.8}
              >
                <View style={styles.addBtnInner}>
                  <AppIcon name="cube-outline" size={15} color={colors.primary} />
                  <Text style={styles.restockBtnText} numberOfLines={1}>Restock</Text>
                </View>
              </TouchableOpacity>

              <TouchableOpacity 
                style={styles.addBtn} 
                onPress={handleCreate}
                activeOpacity={0.8}
              >
                <View style={styles.addBtnInner}>
                  <AppIcon name="add" size={16} color="#FFFFFF" />
                  <Text style={styles.addBtnText} numberOfLines={1}>Add Product</Text>
                </View>
              </TouchableOpacity>
            </View>
          ) : (
            <View style={styles.viewOnlyBadge}>
              <AppIcon name="eye-outline" size={13} color={colors.textMuted} style={{ marginRight: 4 }} />
              <Text style={styles.viewOnlyBadgeText}>{userRole || 'Cashier'}</Text>
            </View>
          )}
        </View>

        {/* 4 Overview / Quick Filter Cards */}
        <View style={styles.filterCardsGrid}>
          <TouchableOpacity
            style={[styles.filterCard, activeFilter === 'all' && styles.filterCardActiveAll]}
            onPress={() => { setActiveFilter('all'); setCurrentPage(1); }}
            activeOpacity={0.7}
          >
            <View style={[styles.filterCardIconWrap, { backgroundColor: colors.primary + '18' }]}>
              <AppIcon name="cube-outline" size={16} color={colors.primary} />
            </View>
            <View style={styles.filterCardTextCol}>
              <Text style={styles.filterCardCount}>{products.length}</Text>
              <Text style={styles.filterCardLabel} numberOfLines={1}>All Items</Text>
            </View>
          </TouchableOpacity>

          <TouchableOpacity
            style={[styles.filterCard, activeFilter === 'low' && styles.filterCardActiveLow]}
            onPress={() => { setActiveFilter('low'); setCurrentPage(1); }}
            activeOpacity={0.7}
          >
            <View style={[styles.filterCardIconWrap, { backgroundColor: '#f59e0b18' }]}>
              <AppIcon name="warning-outline" size={16} color="#d97706" />
            </View>
            <View style={styles.filterCardTextCol}>
              <Text style={[styles.filterCardCount, lowStockCount > 0 && { color: '#d97706' }]}>{lowStockCount}</Text>
              <Text style={styles.filterCardLabel} numberOfLines={1}>Low Stock</Text>
            </View>
          </TouchableOpacity>

          <TouchableOpacity
            style={[styles.filterCard, activeFilter === 'expiring' && styles.filterCardActiveExpiring]}
            onPress={() => { setActiveFilter('expiring'); setCurrentPage(1); }}
            activeOpacity={0.7}
          >
            <View style={[styles.filterCardIconWrap, { backgroundColor: '#3b82f618' }]}>
              <AppIcon name="time-outline" size={16} color="#2563eb" />
            </View>
            <View style={styles.filterCardTextCol}>
              <Text style={[styles.filterCardCount, expiringCount > 0 && { color: '#2563eb' }]}>{expiringCount}</Text>
              <Text style={styles.filterCardLabel} numberOfLines={1}>Expiring</Text>
            </View>
          </TouchableOpacity>

          <TouchableOpacity
            style={[styles.filterCard, activeFilter === 'expired' && styles.filterCardActiveExpired]}
            onPress={() => { setActiveFilter('expired'); setCurrentPage(1); }}
            activeOpacity={0.7}
          >
            <View style={[styles.filterCardIconWrap, { backgroundColor: '#ef444418' }]}>
              <AppIcon name="alert-circle-outline" size={16} color="#dc2626" />
            </View>
            <View style={styles.filterCardTextCol}>
              <Text style={[styles.filterCardCount, expiredCount > 0 && { color: '#dc2626' }]}>{expiredCount}</Text>
              <Text style={styles.filterCardLabel} numberOfLines={1}>Expired</Text>
            </View>
          </TouchableOpacity>
        </View>

        {products.length > 0 && (
          <View style={styles.searchContainer}>
            <AppIcon name="search-outline" size={16} color={colors.textMuted} style={{ marginRight: 8 }} />
            <TextInput
              style={styles.searchInput}
              placeholder="Search by name, category, or barcode..."
              placeholderTextColor="#9ca3af"
              value={search}
              onChangeText={setSearch}
            />
            {search !== '' && (
              <TouchableOpacity onPress={() => setSearch('')}>
                <AppIcon name="close-circle-outline" size={18} color={colors.textPlaceholder} />
              </TouchableOpacity>
            )}
          </View>
        )}

        <FlatList<Product>
          data={paginatedProducts}
          renderItem={renderProduct}
          keyExtractor={(item) => item.id.toString()}
          contentContainerStyle={styles.listContent}
          showsVerticalScrollIndicator={false}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} />}
          ListEmptyComponent={
            <View style={styles.emptyState}>
              <View style={{ marginBottom: 16 }}><AppIcon name="cube-outline" size={56} color={colors.textMuted} /></View>
              <Text style={styles.emptyTitle}>No Products Found</Text>
              <Text style={styles.emptyText}>No inventory items match your search or filter</Text>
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

      <ProductsCRUD
        visible={crudVisible}
        mode={crudMode}
        product={selectedProduct}
        onClose={() => setCrudVisible(false)}
        onSave={handleSave}
      />

      {/* Stock Physical Audit Reconciliation Modal */}
      <StockAuditModal
        visible={auditModalVisible}
        product={auditProductTarget}
        onClose={() => {
          setAuditModalVisible(false);
          setAuditProductTarget(null);
        }}
        onSuccess={(updatedProduct) => {
          setProducts(prev => prev.map(p => p.id === updatedProduct.id ? updatedProduct : p));
          StorageService.saveProducts(products.map(p => p.id === updatedProduct.id ? updatedProduct : p));
        }}
      />
    </MainLayout>
  );
};

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
  filterCardsGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 8,
    marginBottom: 12,
  },
  filterCard: {
    width: (width - 40) / 2,
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: 9,
    paddingHorizontal: 10,
    borderRadius: 12,
    backgroundColor: colors.surface,
    borderWidth: 1.5,
    borderColor: colors.border,
    gap: 8,
  },
  filterCardActiveAll: {
    borderColor: colors.primary,
    backgroundColor: colors.primary + '0c',
  },
  filterCardActiveLow: {
    borderColor: '#d97706',
    backgroundColor: '#f59e0b0c',
  },
  filterCardActiveExpiring: {
    borderColor: '#2563eb',
    backgroundColor: '#3b82f60c',
  },
  filterCardActiveExpired: {
    borderColor: '#dc2626',
    backgroundColor: '#ef44440c',
  },
  filterCardIconWrap: {
    width: 32,
    height: 32,
    borderRadius: 8,
    justifyContent: 'center',
    alignItems: 'center',
  },
  filterCardTextCol: {
    flex: 1,
  },
  filterCardCount: {
    fontSize: 15,
    fontWeight: '800',
    color: colors.textPrimary,
    lineHeight: 18,
  },
  filterCardLabel: {
    fontSize: 11,
    fontWeight: '600',
    color: colors.textMuted,
    lineHeight: 14,
  },
  auditBtn: {
    backgroundColor: colors.primary + '12',
    borderWidth: 1,
    borderColor: colors.primary + '30',
  },
  loadingContainer: { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: colors.background },
  loadingText: { marginTop: 12, fontSize: 15, color: colors.textMuted },
  content: { flex: 1, padding: 16, backgroundColor: colors.background },
  topBar: { 
    flexDirection: 'row', 
    justifyContent: 'space-between', 
    alignItems: 'center', 
    marginBottom: 12,
    gap: 8,
  },
  productCount: { fontSize: 13, color: colors.textMuted, fontWeight: '600', flexShrink: 0 },
  topBarActions: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    flexShrink: 1,
  },
  restockBtn: {
    backgroundColor: colors.surfaceAlt,
    borderWidth: 1,
    borderColor: colors.primary,
    paddingHorizontal: 10,
    paddingVertical: 7,
    borderRadius: 8,
    flexShrink: 1,
  },
  restockBtnText: {
    color: colors.primary,
    fontWeight: '600',
    fontSize: 13,
  },
  addBtn: { 
    backgroundColor: colors.primary, 
    paddingHorizontal: 10, 
    paddingVertical: 7, 
    borderRadius: 8,
    flexShrink: 1,
  },
  addBtnInner: { flexDirection: 'row', alignItems: 'center', gap: 4 },
  addBtnText: { color: '#ffffff', fontWeight: '700', fontSize: 13 },
  viewOnlyBadge: {
    backgroundColor: colors.surfaceAlt,
    borderWidth: 1,
    borderColor: colors.border,
    paddingHorizontal: 12,
    paddingVertical: 6,
    borderRadius: 8,
  },
  viewOnlyBadgeText: { fontSize: 12, fontWeight: '600', color: colors.textMuted },
  searchContainer: {
    flexDirection: 'row', alignItems: 'center', backgroundColor: colors.surface,
    borderRadius: 12, paddingHorizontal: 12, marginBottom: 12, borderWidth: 1, borderColor: colors.border,
  },
  searchInput: { flex: 1, paddingVertical: 10, fontSize: 14, color: colors.textPrimary },
  statsRow: {
    flexDirection: 'row', justifyContent: 'space-between', backgroundColor: colors.surface,
    borderRadius: 14, padding: 12, marginBottom: 12, borderWidth: 1, borderColor: colors.border, gap: 8,
  },
  statItem: { flex: 1, alignItems: 'center', paddingVertical: 4 },
  statValue: { fontSize: 16, fontWeight: '800', color: colors.textPrimary, marginBottom: 1 },
  statLabel: { fontSize: 11, fontWeight: '600', color: colors.textMuted, textTransform: 'uppercase', letterSpacing: 0.2 },
  listContent: { paddingBottom: 96, flexGrow: 1 },
  productCard: {
    backgroundColor: colors.surface, borderRadius: 14, padding: 14, marginBottom: 10,
    borderWidth: 1, borderColor: colors.border,
    shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.04, shadowRadius: 3, elevation: 1,
  },
  productHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: 10 },
  productName: { fontSize: 15, fontWeight: '700', color: colors.textPrimary, marginBottom: 2 },
  productCategory: { fontSize: 12, color: colors.textMuted },
  statusBadge: { paddingHorizontal: 8, paddingVertical: 3, borderRadius: 8 },
  statusText: { fontSize: 10, fontWeight: '700', textTransform: 'uppercase', letterSpacing: 0.3 },
  stockBar: { height: 5, backgroundColor: colors.surfaceAlt, borderRadius: 2.5, marginBottom: 10, overflow: 'hidden' },
  stockBarFill: { height: '100%', borderRadius: 2.5 },
  productDetails: { marginBottom: 10, gap: 3 },
  detailRow: { flexDirection: 'row', justifyContent: 'space-between' },
  detailLabel: { fontSize: 12, color: colors.textMuted },
  detailValue: { fontSize: 12, fontWeight: '600', color: colors.textPrimary },
  productActions: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    borderTopWidth: 1,
    borderTopColor: colors.borderLight,
    paddingTop: 10,
  },
  actionBtn: {
    flex: 1,
    height: 36,
    flexDirection: 'row',
    justifyContent: 'center',
    alignItems: 'center',
    gap: 4,
    backgroundColor: colors.surfaceAlt,
    paddingHorizontal: 6,
    borderRadius: 8,
  },
  viewDetailsBtn: {
    backgroundColor: colors.primary + '12',
    borderWidth: 1,
    borderColor: colors.primary + '30',
  },
  deleteIconBtn: {
    width: 36,
    height: 36,
    justifyContent: 'center',
    alignItems: 'center',
    backgroundColor: colors.dangerBg,
    borderRadius: 8,
  },
  actionBtnText: { fontSize: 12, fontWeight: '600', color: colors.textSecondary },
  emptyState: { alignItems: 'center', justifyContent: 'center', padding: 40 },
  emptyTitle: { fontSize: 18, fontWeight: '700', color: colors.textSecondary, marginBottom: 6 },
  emptyText: { fontSize: 13, color: colors.textMuted, textAlign: 'center', lineHeight: 18, marginBottom: 20 },
  emptyAddBtn: { backgroundColor: colors.primary, paddingHorizontal: 20, paddingVertical: 12, borderRadius: 10 },
  emptyAddBtnText: { color: '#ffffff', fontWeight: '700', fontSize: 14 },
  pagination: { flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 14, paddingVertical: 12, paddingBottom: 84 },
  pageBtn: { paddingHorizontal: 14, paddingVertical: 8, backgroundColor: colors.surfaceAlt, borderRadius: 8, borderWidth: 1, borderColor: colors.border },
  pageBtnDisabled: { opacity: 0.4 },
  pageBtnText: { fontSize: 13, color: colors.textSecondary, fontWeight: '600' },
  pageInfo: { fontSize: 13, fontWeight: '700', color: colors.textSecondary },
});

export default ProductsScreen;