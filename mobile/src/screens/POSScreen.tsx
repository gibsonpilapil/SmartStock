import React, { useState, useEffect, useMemo, useRef } from 'react';
import {
  View,
  Text,
  StyleSheet,
  TouchableOpacity,
  TextInput,
  FlatList,
  Modal,
  ScrollView,
  ActivityIndicator,
  Alert,
  Share,
  Platform,
  KeyboardAvoidingView,
} from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import * as Haptics from 'expo-haptics';
import { useNavigation, useRoute, RouteProp } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { RootStackParamList } from '../types/navigation';
import MainLayout from '../components/MainLayout';
import { Product } from '../types/product';
import { ProductService } from '../services/product';
import { StorageService } from '../services/storage';
import { POSService, Sale } from '../services/pos';
import { AuthService } from '../services/auth';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { AppIcon } from '../components/ui/AppIcon';
import { useToast } from '../components/ui/Toast';
import { formatNumber, formatTime } from '../utils/helpers';
import { ReceiptModal } from '../components/ReceiptModal';
import { useScreenGuard } from '../hooks/useScreenGuard';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useKeyboardHeight } from '../hooks/useKeyboardHeight';

type POSScreenNavigationProp = NativeStackNavigationProp<RootStackParamList, 'POS'>;
type POSScreenRouteProp = RouteProp<RootStackParamList, 'POS'>;

interface CartItem {
  product: Product;
  quantity: number;
}

const POSScreen: React.FC = () => {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const styles = createStyles(colors, insets);
  const navigation = useNavigation<POSScreenNavigationProp>();
  const route = useRoute<POSScreenRouteProp>();
  const toast = useToast();
  const { keyboardHeight } = useKeyboardHeight();
  useScreenGuard('POS');

  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<string[]>([]);
  const [selectedCategory, setSelectedCategory] = useState<string | null>(null);
  const [search, setSearch] = useState<string>('');
  const [cart, setCart] = useState<CartItem[]>([]);
  const [editingQty, setEditingQty] = useState<Record<number, string>>({});
  const [cameraActive, setCameraActive] = useState<boolean>(false);
  const [cartSheetOpen, setCartSheetOpen] = useState<boolean>(false);
  const [receiptModalOpen, setReceiptModalOpen] = useState<boolean>(false);
  const [lastSale, setLastSale] = useState<Sale | null>(null);
  const [historyModalOpen, setHistoryModalOpen] = useState<boolean>(false);
  const [shiftSales, setShiftSales] = useState<Sale[]>([]);
  const [loadingHistory, setLoadingHistory] = useState<boolean>(false);
  const [selectedReceiptSale, setSelectedReceiptSale] = useState<Sale | null>(null);
  const [receiptModalVisible, setReceiptModalVisible] = useState<boolean>(false);
  const [isSubmitting, setIsSubmitting] = useState<boolean>(false);
  const [isLoading, setIsLoading] = useState<boolean>(true);

  // Payment State
  const [paymentMethod, setPaymentMethod] = useState<'cash' | 'gcash' | 'maya' | 'card'>('cash');
  const [discountType, setDiscountType] = useState<'none' | 'senior_pwd' | '5_pct' | '10_pct'>('none');
  const [seniorName, setSeniorName] = useState<string>('');
  const [seniorId, setSeniorId] = useState<string>('');
  const [amountTendered, setAmountTendered] = useState<string>('');
  const [paymentReference, setPaymentReference] = useState<string>('');

  const [permission, requestPermission] = useCameraPermissions();
  const lastScannedTime = useRef<number>(0);
  const lastScannedBarcode = useRef<string>('');

  const [storeName, setStoreName] = useState<string>('SmartStock');

  useEffect(() => {
    loadProducts();
    loadStoreName();
  }, []);

  const loadStoreName = async () => {
    try {
      const user = await AuthService.getCurrentUser();
      if (user?.store_name) {
        setStoreName(user.store_name);
      }
    } catch {
      // Keep default 'SmartStock'
    }
  };

  const loadProducts = async () => {
    setIsLoading(true);
    try {
      // 1. Cache load
      const cached = await StorageService.getProducts();
      if (cached && cached.length > 0) {
        setProducts(cached);
        extractCategories(cached);
        setIsLoading(false);
      }

      // 2. Network fetch
      const apiProds = await ProductService.getProducts();
      setProducts(apiProds);
      extractCategories(apiProds);
      await StorageService.saveProducts(apiProds);
    } catch (err) {
      console.log('Failed to fetch products');
    } finally {
      setIsLoading(false);
    }
  };

  const extractCategories = (list: Product[]) => {
    const cats = Array.from(
      new Set(
        list
          .map((p) =>
            typeof p.category === 'object'
              ? (p.category as any)?.name
              : p.category || 'Other'
          )
          .filter(Boolean)
      )
    );
    setCategories(cats);
  };

  // Filtered Products
  const filteredProducts = useMemo(() => {
    let list = products;
    if (selectedCategory) {
      list = list.filter((p) => {
        const catName =
          typeof p.category === 'object'
            ? (p.category as any)?.name
            : p.category || 'Other';
        return catName === selectedCategory;
      });
    }
    if (search.trim()) {
      const q = search.toLowerCase().trim();
      list = list.filter(
        (p) =>
          p.name.toLowerCase().includes(q) ||
          (p.barcode && p.barcode.toLowerCase().includes(q))
      );
    }
    return list;
  }, [products, selectedCategory, search]);

  // Cart Calculations
  const subtotal = useMemo(() => {
    return cart.reduce((sum, it) => sum + it.quantity * (it.product.unit_price || 0), 0);
  }, [cart]);

  const discountAmount = useMemo(() => {
    if (discountType === 'senior_pwd') return subtotal * 0.2;
    if (discountType === '5_pct') return subtotal * 0.05;
    if (discountType === '10_pct') return subtotal * 0.1;
    return 0;
  }, [subtotal, discountType]);

  const grandTotal = useMemo(() => {
    return Math.max(0, subtotal - discountAmount);
  }, [subtotal, discountAmount]);

  const taxAmount = useMemo(() => {
    return grandTotal * (12 / 112);
  }, [grandTotal]);

  const totalCartCount = useMemo(() => {
    return cart.reduce((sum, it) => sum + it.quantity, 0);
  }, [cart]);

  const parsedTendered = parseFloat(amountTendered) || 0;
  const changeDue = parsedTendered - grandTotal;

  // Cart Operations
  const addToCart = (product: Product) => {
    if ((product.quantity || 0) <= 0) {
      toast.show('Item is out of stock', 'error');
      try {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error);
      } catch {}
      return;
    }

    setCart((prev) => {
      const existing = prev.find((it) => it.product.id === product.id);
      if (existing) {
        if (existing.quantity < (product.quantity || 0)) {
          try {
            Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Light);
          } catch {}
          return prev.map((it) =>
            it.product.id === product.id ? { ...it, quantity: it.quantity + 1 } : it
          );
        } else {
          toast.show(`Max stock reached (${product.quantity})`, 'error');
          return prev;
        }
      }
      try {
        Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Medium);
      } catch {}
      return [...prev, { product, quantity: 1 }];
    });
  };

  const handleQuantityTextChange = (productId: number, text: string) => {
    const cleaned = text.replace(/[^0-9]/g, '');
    setEditingQty((prev) => ({ ...prev, [productId]: cleaned }));
    if (cleaned !== '') {
      const num = parseInt(cleaned, 10);
      if (num > 0) {
        setCart((prev) =>
          prev.map((it) => {
            if (it.product.id === productId) {
              const max = it.product.quantity || 999;
              if (num > max) {
                toast.show(`Only ${max} available`, 'error');
                return { ...it, quantity: max };
              }
              return { ...it, quantity: num };
            }
            return it;
          })
        );
      }
    }
  };

  const handleQuantityBlur = (productId: number) => {
    const raw = editingQty[productId];
    if (raw !== undefined) {
      if (!raw || parseInt(raw, 10) <= 0) {
        setCart((prev) =>
          prev.map((it) => (it.product.id === productId ? { ...it, quantity: 1 } : it))
        );
      }
      setEditingQty((prev) => {
        const next = { ...prev };
        delete next[productId];
        return next;
      });
    }
  };

  const updateQuantity = (productId: number, delta: number) => {
    setEditingQty((prev) => {
      const next = { ...prev };
      delete next[productId];
      return next;
    });
    setCart((prev) =>
      prev
        .map((it) => {
          if (it.product.id === productId) {
            const newQty = it.quantity + delta;
            const max = it.product.quantity || 999;
            if (newQty <= 0) return null;
            if (newQty > max) {
              toast.show(`Only ${max} available`, 'error');
              return it;
            }
            return { ...it, quantity: newQty };
          }
          return it;
        })
        .filter(Boolean) as CartItem[]
    );
  };

  const removeItem = (productId: number) => {
    setEditingQty((prev) => {
      const next = { ...prev };
      delete next[productId];
      return next;
    });
    setCart((prev) => prev.filter((it) => it.product.id !== productId));
  };

  const clearCart = () => {
    setEditingQty({});
    setCart([]);
    setDiscountType('none');
    setSeniorName('');
    setSeniorId('');
    setAmountTendered('');
  };

  useEffect(() => {
    if (route.params?.clearCart) {
      clearCart();
      navigation.setParams({ clearCart: undefined });
    } else if (route.params?.updatedCart) {
      setCart(route.params.updatedCart);
      navigation.setParams({ updatedCart: undefined });
    }
  }, [route.params?.clearCart, route.params?.updatedCart]);

  // Camera Barcode Scanning Handler
  const handleBarcodeScanned = async ({ data }: { data: string }) => {
    const code = (data || '').trim();
    if (!code) return;
    const now = Date.now();
    // 3-second cooldown on scanning the exact same barcode
    if (lastScannedBarcode.current === code && now - lastScannedTime.current < 3000) {
      return;
    }
    // General 800ms debounce between different barcodes
    if (now - lastScannedTime.current < 800) {
      return;
    }
    lastScannedBarcode.current = code;
    lastScannedTime.current = now;

    // Fast local match first (instant, no network)
    const localMatch = products.find(
      (p) => p.barcode && p.barcode.toLowerCase() === code.toLowerCase()
    );

    if (localMatch) {
      addToCart(localMatch);
      toast.show(`Added: ${localMatch.name}`, 'success');
      try {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
      } catch {}
      return;
    }

    // Fallback to backend lookup (handles large/partially-loaded catalogs,
    // leading-zero padding, and items not yet in local memory)
    try {
      const product = await ProductService.findByBarcode(code);
      addToCart(product);
      toast.show(`Added: ${product.name}`, 'success');
      try {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
      } catch {}
    } catch {
      toast.show(`No product matching barcode: ${code}`, 'error');
      try {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error);
      } catch {}
    }
  };

  // Checkout Submission
  const handleCheckout = async () => {
    if (cart.length === 0) return;
    // Senior/PWD: the 20% statutory discount requires the customer's
    // name AND ID number on the sale (the server enforces this too) —
    // this inline flow used to send an optional ID only, recording
    // undocumented discounts.
    if (discountType === 'senior_pwd' && !seniorName.trim()) {
      toast.show('Please enter the Senior/PWD customer name', 'error');
      return;
    }
    if (discountType === 'senior_pwd' && !seniorId.trim()) {
      toast.show('Please enter the Senior/PWD ID number', 'error');
      return;
    }
    if (paymentMethod === 'cash' && changeDue < 0) {
      toast.show('Amount tendered is less than total', 'error');
      return;
    }

    setIsSubmitting(true);
    try {
      const payload = {
        items: cart.map((it) => ({
          product_id: it.product.id,
          quantity: it.quantity,
        })),
        payment_method: paymentMethod,
        payment_reference: paymentReference || undefined,
        discount_type: (discountType === '5_pct' || discountType === '10_pct')
          ? ('percentage' as const)
          : discountType,
        discount_rate:
          discountType === 'senior_pwd' ? 20 : discountType === '5_pct' ? 5 : discountType === '10_pct' ? 10 : 0,
        customer_name: discountType === 'senior_pwd' ? seniorName.trim() : undefined,
        // Only a senior sale sends an ID at all — a typed ID must not
        // leak onto walk-in/member sales when the discount is switched.
        customer_id_no: discountType === 'senior_pwd' ? seniorId.trim() : undefined,
        amount_tendered: paymentMethod === 'cash' ? parsedTendered : grandTotal,
      };

      const sale = await POSService.checkout(payload);
      const saleWithStore = { ...sale, store_name: sale.store_name || storeName };

      // 1. Optimistically deduct stock in local products state immediately
      setProducts((prev) =>
        prev.map((p) => {
          const itemInCart = cart.find((it) => it.product.id === p.id);
          if (itemInCart) {
            const remaining = Math.max(0, (p.quantity || 0) - itemInCart.quantity);
            return { ...p, quantity: remaining };
          }
          return p;
        })
      );

      setLastSale(saleWithStore);
      clearCart();

      // 2. Smooth modal transition without native modal animation clash
      setCartSheetOpen(false);
      setTimeout(() => {
        setReceiptModalOpen(true);
        try {
          Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
        } catch {}
      }, 180);

      toast.show(`Sale #${sale.invoice_no} completed!`, 'success');

      // 3. Deferred background refresh so it doesn't cause UI frame drops during transition
      setTimeout(() => {
        loadProducts();
      }, 800);
    } catch (err: any) {
      toast.show(err?.message || 'Checkout failed', 'error');
    } finally {
      setIsSubmitting(false);
    }
  };

  // Share Digital Receipt
  const handleShareReceipt = async () => {
    if (!lastSale) return;
    try {
      const text = `CAPSTONE STORE SALE RECEIPT\n` +
        `Invoice: ${lastSale.invoice_no}\n` +
        `Date: ${new Date(lastSale.created_at).toLocaleString()}\n` +
        `------------------------\n` +
        `TOTAL: ₱${formatNumber(lastSale.total_amount)}\n` +
        `Payment (${lastSale.payment_method?.toUpperCase()}): ₱${formatNumber(lastSale.amount_tendered)}\n` +
        `Change: ₱${formatNumber(lastSale.change_amount)}\n` +
        `------------------------\n` +
        `Thank you for your purchase!`;
      await Share.share({ message: text });
    } catch {}
  };

  const openHistoryModal = async () => {
    setHistoryModalOpen(true);
    setLoadingHistory(true);
    try {
      const salesData = await POSService.getSales();
      setShiftSales(Array.isArray(salesData) ? salesData : []);
    } catch {
      toast.show('Failed to load shift sales', 'error');
    } finally {
      setLoadingHistory(false);
    }
  };

  const handleViewReceipt = (sale: Sale) => {
    setSelectedReceiptSale(sale);
    setReceiptModalVisible(true);
  };

  const renderProductItem = ({ item }: { item: Product }) => {
    const isOut = (item.quantity || 0) <= 0;
    const inCart = cart.find((it) => it.product.id === item.id);
    const categoryName = typeof item.category === 'object' ? (item.category as any)?.name : item.category || '';

    return (
      <TouchableOpacity
        style={[
          styles.productCard,
          isOut && styles.productCardOut,
          inCart && styles.productCardActive,
        ]}
        onPress={() => addToCart(item)}
        activeOpacity={0.7}
        disabled={isOut}
      >
        <View style={styles.cardHeader}>
          {categoryName ? (
            <View style={styles.categoryChipWrap}>
              <Text style={styles.categoryChipText} numberOfLines={1}>
                {categoryName}
              </Text>
            </View>
          ) : (
            <Text style={styles.productSku}>{item.barcode || 'NO-SKU'}</Text>
          )}

          <View
            style={[
              styles.stockPill,
              {
                backgroundColor: isOut
                  ? 'rgba(239, 68, 68, 0.12)'
                  : (item.quantity || 0) <= (item.min_stock || 5)
                  ? 'rgba(245, 158, 11, 0.12)'
                  : 'rgba(16, 185, 129, 0.12)',
              },
            ]}
          >
            <Text
              style={[
                styles.stockPillText,
                {
                  color: isOut
                    ? colors.danger
                    : (item.quantity || 0) <= (item.min_stock || 5)
                    ? '#d97706'
                    : colors.success,
                },
              ]}
            >
              {item.quantity} {item.unit || 'pcs'}
            </Text>
          </View>
        </View>

        <Text style={styles.productName} numberOfLines={2}>
          {item.name}
        </Text>

        <View style={styles.cardFooter}>
          <View style={styles.priceWrap}>
            <Text style={styles.productPrice}>₱{formatNumber(item.unit_price || 0)}</Text>
            {item.unit && <Text style={styles.unitLabel}>/ {item.unit}</Text>}
          </View>

          <View style={[styles.addIconCircle, inCart && styles.addIconActive]}>
            {inCart ? (
              <Text style={styles.cartQtyBadgeText}>{inCart.quantity}</Text>
            ) : (
              <AppIcon name="add" size={16} color="#FFFFFF" />
            )}
          </View>
        </View>
      </TouchableOpacity>
    );
  };

  return (
    <MainLayout
      title={`POS Register • ${storeName}`}
      hideBottomNav={true}
      showBack={true}
      onBack={() => navigation.navigate('Dashboard')}
    >
      <View style={styles.container}>
        {/* Store Identifier Header Bar */}
        <View style={styles.storeHeaderBar}>
          <View style={styles.storeBadge}>
            <AppIcon name="storefront-outline" size={14} color={colors.primary} />
            <Text style={styles.storeBadgeText} numberOfLines={1}>{storeName}</Text>
          </View>
          <Text style={styles.headerSubtitle}>POS Terminal</Text>
        </View>

        {/* Top Control Bar */}
        <View style={styles.topControlBar}>
          <View style={styles.searchBar}>
            <AppIcon name="search-outline" size={18} color={colors.textMuted} />
            <TextInput
              style={styles.searchInput}
              placeholder="Search product / SKU..."
              placeholderTextColor={colors.textPlaceholder}
              value={search}
              onChangeText={setSearch}
            />
            {search !== '' && (
              <TouchableOpacity onPress={() => setSearch('')}>
                <AppIcon name="close-circle-outline" size={16} color={colors.textPlaceholder} />
              </TouchableOpacity>
            )}
          </View>

          <TouchableOpacity
            style={styles.historyBtn}
            onPress={openHistoryModal}
            activeOpacity={0.8}
            accessibilityLabel="Shift Sales History"
          >
            <AppIcon name="receipt-outline" size={20} color={colors.textPrimary} />
          </TouchableOpacity>

          <TouchableOpacity
            style={[styles.scannerToggleBtn, cameraActive && styles.scannerToggleBtnActive]}
            onPress={async () => {
              if (!permission?.granted) {
                const res = await requestPermission();
                if (!res.granted) {
                  Alert.alert('Camera Access', 'Camera permission required for barcode scanner');
                  return;
                }
              }
              setCameraActive(!cameraActive);
            }}
          >
            <AppIcon
              name={cameraActive ? 'camera' : 'barcode-outline'}
              size={20}
              color="#FFFFFF"
            />
          </TouchableOpacity>
        </View>

        {/* Embedded Camera Viewfinder if Active */}
        {cameraActive && (
          <View style={styles.cameraBox}>
            <CameraView
              style={StyleSheet.absoluteFillObject}
              facing="back"
              barcodeScannerSettings={{
                barcodeTypes: ['ean13', 'ean8', 'upc_a', 'upc_e', 'code128', 'code39', 'qr'],
              }}
              onBarcodeScanned={handleBarcodeScanned}
            />
            <View style={styles.scannerOverlay}>
              <View style={styles.scanTargetBox} />
              <Text style={styles.scanInstruction}>Point camera at product barcode</Text>
            </View>
            <TouchableOpacity
              style={styles.closeCameraBtn}
              onPress={() => setCameraActive(false)}
            >
              <AppIcon name="close" size={16} color="#FFFFFF" />
            </TouchableOpacity>
          </View>
        )}

        {/* Category Filter Chips */}
        <View style={styles.categoriesScrollWrap}>
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.categoryChips}>
            <TouchableOpacity
              style={[styles.catChip, selectedCategory === null && styles.catChipActive]}
              onPress={() => setSelectedCategory(null)}
            >
              <Text style={[styles.catChipText, selectedCategory === null && styles.catChipTextActive]}>
                All ({products.length})
              </Text>
            </TouchableOpacity>
            {categories.map((cat) => (
              <TouchableOpacity
                key={cat}
                style={[styles.catChip, selectedCategory === cat && styles.catChipActive]}
                onPress={() => setSelectedCategory(cat)}
              >
                <Text style={[styles.catChipText, selectedCategory === cat && styles.catChipTextActive]}>
                  {cat}
                </Text>
              </TouchableOpacity>
            ))}
          </ScrollView>
        </View>

        {/* Products Grid */}
        <FlatList
          data={filteredProducts}
          renderItem={renderProductItem}
          keyExtractor={(item) => item.id.toString()}
          numColumns={2}
          columnWrapperStyle={styles.columnWrapper}
          contentContainerStyle={styles.gridContainer}
          showsVerticalScrollIndicator={false}
          ListEmptyComponent={
            <View style={styles.emptyState}>
              <AppIcon name="cube-outline" size={48} color={colors.textPlaceholder} />
              <Text style={styles.emptyStateText}>No products found</Text>
            </View>
          }
        />

        {/* Floating Cart Action Bar */}
        {cart.length > 0 && (
          <TouchableOpacity
            style={styles.floatingCartBar}
            onPress={() => {
              navigation.navigate('Checkout', {
                cart: cart.map(item => ({
                  product: {
                    id: item.product.id,
                    name: item.product.name,
                    unit_price: item.product.unit_price,
                    unit: item.product.unit,
                    quantity: item.product.quantity || 0,
                    barcode: item.product.barcode,
                  },
                  quantity: item.quantity,
                })),
              });
            }}
            activeOpacity={0.9}
          >
            <View style={styles.floatingCartLeft}>
              <View style={styles.floatingCartBadge}>
                <Text style={styles.floatingBadgeText}>{totalCartCount}</Text>
              </View>
              <View style={styles.floatingCartTitleWrap}>
                <Text style={styles.floatingCartTitle}>Proceed to Checkout</Text>
                <Text style={styles.floatingCartSub}>{totalCartCount} {totalCartCount === 1 ? 'item' : 'items'} • Member & Discounts</Text>
              </View>
            </View>
            <View style={styles.floatingCartRight}>
              <Text style={styles.floatingCartTotal}>₱{formatNumber(subtotal)}</Text>
              <AppIcon name="chevron-forward" size={18} color="#FFFFFF" />
            </View>
          </TouchableOpacity>
        )}

        {/* Slide-Up Cart & Payment Sheet Modal */}
        <Modal
          visible={cartSheetOpen}
          animationType="slide"
          transparent={true}
          onRequestClose={() => setCartSheetOpen(false)}
        >
          <KeyboardAvoidingView
            style={[styles.modalOverlay, Platform.OS === 'android' && { paddingBottom: keyboardHeight }]}
            behavior={Platform.OS === 'ios' ? 'padding' : undefined}
          >
            <View style={styles.cartSheetContainer}>
              <View style={styles.sheetDragHandle} />

              <View style={styles.sheetHeader}>
                <View>
                  <Text style={styles.sheetTitle}>Register Ticket</Text>
                  <Text style={styles.sheetSub}>{totalCartCount} items in active sale</Text>
                </View>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
                  <TouchableOpacity onPress={clearCart} style={styles.clearTicketBtn}>
                    <AppIcon name="trash-outline" size={16} color={colors.danger} />
                    <Text style={styles.clearTicketText}>Clear</Text>
                  </TouchableOpacity>
                  <TouchableOpacity onPress={() => setCartSheetOpen(false)} style={styles.closeSheetBtn}>
                    <AppIcon name="close" size={20} color={colors.textSecondary} />
                  </TouchableOpacity>
                </View>
              </View>

              <ScrollView
                style={styles.cartItemsScroll}
                showsVerticalScrollIndicator={false}
                keyboardShouldPersistTaps="handled"
              >
                {cart.map((it) => (
                  <View key={it.product.id} style={styles.cartItemRow}>
                    <View style={styles.cartItemInfo}>
                      <Text style={styles.cartItemName} numberOfLines={2}>
                        {it.product.name}
                      </Text>
                      <Text style={styles.cartItemPrice}>
                        ₱{formatNumber(it.product.unit_price || 0)} / {it.product.unit || 'pc'}
                      </Text>
                    </View>

                    <View style={styles.cartItemSteppers}>
                      <TouchableOpacity
                        style={styles.stepBtn}
                        onPress={() => updateQuantity(it.product.id, -1)}
                      >
                        <Text style={styles.stepBtnText}>-</Text>
                      </TouchableOpacity>
                      <TextInput
                        style={styles.stepQtyInput}
                        value={editingQty[it.product.id] !== undefined ? editingQty[it.product.id] : String(it.quantity)}
                        onChangeText={(text) => handleQuantityTextChange(it.product.id, text)}
                        onBlur={() => handleQuantityBlur(it.product.id)}
                        keyboardType="number-pad"
                        selectTextOnFocus
                        maxLength={4}
                      />
                      <TouchableOpacity
                        style={styles.stepBtn}
                        onPress={() => updateQuantity(it.product.id, 1)}
                      >
                        <Text style={styles.stepBtnText}>+</Text>
                      </TouchableOpacity>
                    </View>

                    <Text style={styles.cartItemSubtotal}>
                      ₱{formatNumber(it.quantity * (it.product.unit_price || 0))}
                    </Text>

                    <TouchableOpacity
                      style={styles.itemDeleteBtn}
                      onPress={() => removeItem(it.product.id)}
                    >
                      <AppIcon name="close-circle-outline" size={20} color={colors.textPlaceholder} />
                    </TouchableOpacity>
                  </View>
                ))}

                {/* Discounts Section */}
                <View style={styles.sectionBox}>
                  <Text style={styles.sectionBoxTitle}>Discounts / Special ID</Text>
                  <View style={styles.discountRow}>
                    <TouchableOpacity
                      style={[styles.discBtn, discountType === 'none' && styles.discBtnActive]}
                      onPress={() => setDiscountType('none')}
                    >
                      <Text style={[styles.discBtnText, discountType === 'none' && styles.discBtnTextActive]}>
                        None
                      </Text>
                    </TouchableOpacity>
                    <TouchableOpacity
                      style={[styles.discBtn, discountType === 'senior_pwd' && styles.discBtnActive]}
                      onPress={() => setDiscountType('senior_pwd')}
                    >
                      <Text style={[styles.discBtnText, discountType === 'senior_pwd' && styles.discBtnTextActive]}>
                        Senior / PWD{'\n'}(20%)
                      </Text>
                    </TouchableOpacity>
                    <TouchableOpacity
                      style={[styles.discBtn, discountType === '5_pct' && styles.discBtnActive]}
                      onPress={() => setDiscountType('5_pct')}
                    >
                      <Text style={[styles.discBtnText, discountType === '5_pct' && styles.discBtnTextActive]}>
                        5% Promo
                      </Text>
                    </TouchableOpacity>
                  </View>

                  {discountType === 'senior_pwd' && (
                    <>
                      <TextInput
                        style={styles.seniorInput}
                        placeholder="Senior / PWD Customer Name *"
                        placeholderTextColor={colors.textPlaceholder}
                        value={seniorName}
                        onChangeText={setSeniorName}
                      />
                      <TextInput
                        style={styles.seniorInput}
                        placeholder="Enter Senior / PWD Booklet ID No. *"
                        placeholderTextColor={colors.textPlaceholder}
                        value={seniorId}
                        onChangeText={setSeniorId}
                      />
                    </>
                  )}
                </View>

                {/* Payment Method */}
                <View style={styles.sectionBox}>
                  <Text style={styles.sectionBoxTitle}>Payment Method</Text>
                  <View style={styles.paymentMethodsRow}>
                    <TouchableOpacity
                      style={[styles.payMethodBtn, paymentMethod === 'cash' && styles.payMethodBtnActive]}
                      onPress={() => {
                        setPaymentMethod('cash');
                        setAmountTendered(grandTotal.toString());
                      }}
                    >
                      <AppIcon name="cash-outline" size={18} color={paymentMethod === 'cash' ? '#FFFFFF' : colors.textMuted} />
                      <Text style={[styles.payMethodText, paymentMethod === 'cash' && styles.payMethodTextActive]}>Cash</Text>
                    </TouchableOpacity>

                    <TouchableOpacity
                      style={[styles.payMethodBtn, paymentMethod === 'gcash' && styles.payMethodBtnActive]}
                      onPress={() => setPaymentMethod('gcash')}
                    >
                      <AppIcon name="phone-portrait-outline" size={18} color={paymentMethod === 'gcash' ? '#FFFFFF' : colors.textMuted} />
                      <Text style={[styles.payMethodText, paymentMethod === 'gcash' && styles.payMethodTextActive]}>GCash</Text>
                    </TouchableOpacity>

                    <TouchableOpacity
                      style={[styles.payMethodBtn, paymentMethod === 'maya' && styles.payMethodBtnActive]}
                      onPress={() => setPaymentMethod('maya')}
                    >
                      <AppIcon name="wallet-outline" size={18} color={paymentMethod === 'maya' ? '#FFFFFF' : colors.textMuted} />
                      <Text style={[styles.payMethodText, paymentMethod === 'maya' && styles.payMethodTextActive]}>Maya</Text>
                    </TouchableOpacity>

                    <TouchableOpacity
                      style={[styles.payMethodBtn, paymentMethod === 'card' && styles.payMethodBtnActive]}
                      onPress={() => setPaymentMethod('card')}
                    >
                      <AppIcon name="card-outline" size={18} color={paymentMethod === 'card' ? '#FFFFFF' : colors.textMuted} />
                      <Text style={[styles.payMethodText, paymentMethod === 'card' && styles.payMethodTextActive]}>Card</Text>
                    </TouchableOpacity>
                  </View>

                  {paymentMethod === 'cash' ? (
                    <View style={styles.tenderWrap}>
                      <Text style={styles.tenderLabel}>Cash Tendered:</Text>
                      <TextInput
                        style={styles.tenderInput}
                        keyboardType="numeric"
                        value={amountTendered}
                        onChangeText={setAmountTendered}
                      />
                      <View style={styles.quickBillsRow}>
                        <TouchableOpacity style={styles.billChip} onPress={() => setAmountTendered(grandTotal.toString())}>
                          <Text style={styles.billChipText}>Exact</Text>
                        </TouchableOpacity>
                        <TouchableOpacity style={styles.billChip} onPress={() => setAmountTendered('100')}>
                          <Text style={styles.billChipText}>₱100</Text>
                        </TouchableOpacity>
                        <TouchableOpacity style={styles.billChip} onPress={() => setAmountTendered('500')}>
                          <Text style={styles.billChipText}>₱500</Text>
                        </TouchableOpacity>
                        <TouchableOpacity style={styles.billChip} onPress={() => setAmountTendered('1000')}>
                          <Text style={styles.billChipText}>₱1,000</Text>
                        </TouchableOpacity>
                      </View>

                      <View style={styles.changeDueBox}>
                        <Text style={styles.changeDueLabel}>Change Due:</Text>
                        <Text style={[styles.changeDueValue, { color: changeDue >= 0 ? colors.success : colors.danger }]}>
                          {changeDue >= 0 ? `₱${formatNumber(changeDue)}` : 'Insufficient Cash'}
                        </Text>
                      </View>
                    </View>
                  ) : (
                    <TextInput
                      style={styles.seniorInput}
                      placeholder="Enter E-Wallet Reference No. (Optional)"
                      placeholderTextColor={colors.textPlaceholder}
                      value={paymentReference}
                      onChangeText={setPaymentReference}
                    />
                  )}
                </View>

                {/* Subtotal & Discount Breakdown */}
                <View style={styles.breakdownBox}>
                  <View style={styles.breakdownRow}>
                    <Text style={styles.breakdownLabel}>Subtotal</Text>
                    <Text style={styles.breakdownVal}>₱{formatNumber(subtotal)}</Text>
                  </View>
                  {discountAmount > 0 && (
                    <View style={styles.breakdownRow}>
                      <Text style={[styles.breakdownLabel, { color: '#d97706' }]}>
                        Discount ({discountType === 'senior_pwd' ? 'Senior 20%' : '5%'})
                      </Text>
                      <Text style={[styles.breakdownVal, { color: '#d97706', fontWeight: '700' }]}>
                        -₱{formatNumber(discountAmount)}
                      </Text>
                    </View>
                  )}
                  <View style={styles.breakdownRow}>
                    <Text style={styles.breakdownLabel}>VAT (12% Included)</Text>
                    <Text style={styles.breakdownVal}>₱{formatNumber(taxAmount)}</Text>
                  </View>
                </View>
              </ScrollView>

              {/* Sheet Bottom Grand Total & Charge Button */}
              <View style={styles.sheetFooter}>
                <View style={styles.sheetTotalRow}>
                  <Text style={styles.sheetTotalLabel}>TOTAL DUE</Text>
                  <Text style={styles.sheetTotalValue}>₱{formatNumber(grandTotal)}</Text>
                </View>
                <TouchableOpacity
                  style={[styles.chargeBtn, isSubmitting && styles.chargeBtnDisabled]}
                  onPress={handleCheckout}
                  disabled={isSubmitting}
                >
                  {isSubmitting ? (
                    <ActivityIndicator color="#FFFFFF" />
                  ) : (
                    <Text style={styles.chargeBtnText}>Charge Sale ₱{formatNumber(grandTotal)}</Text>
                  )}
                </TouchableOpacity>
              </View>
            </View>
          </KeyboardAvoidingView>
        </Modal>

        {/* Digital Receipt Modal */}
        <Modal
          visible={receiptModalOpen && lastSale !== null}
          animationType="fade"
          transparent={true}
          onRequestClose={() => setReceiptModalOpen(false)}
        >
          <View style={styles.modalOverlay}>
            <View style={styles.receiptContainer}>
              <View style={styles.receiptHeader}>
                <AppIcon name="checkmark-circle" size={48} color={colors.success} />
                <Text style={styles.receiptTitle}>Payment Successful!</Text>
                <Text style={styles.receiptInvoice}>{lastSale?.invoice_no}</Text>
              </View>

              <View style={styles.receiptDetails}>
                <View style={styles.receiptRow}>
                  <Text style={styles.receiptLabel}>Total Amount:</Text>
                  <Text style={styles.receiptValue}>₱{formatNumber(lastSale?.total_amount || 0)}</Text>
                </View>
                <View style={styles.receiptRow}>
                  <Text style={styles.receiptLabel}>Payment Method:</Text>
                  <Text style={styles.receiptValue}>{lastSale?.payment_method?.toUpperCase()}</Text>
                </View>
                <View style={styles.receiptRow}>
                  <Text style={styles.receiptLabel}>Change Given:</Text>
                  <Text style={styles.receiptValue}>₱{formatNumber(lastSale?.change_amount || 0)}</Text>
                </View>
              </View>

              <View style={styles.receiptActions}>
                <TouchableOpacity
                  style={styles.receiptViewBtn}
                  onPress={() => {
                    setReceiptModalOpen(false);
                    if (lastSale) handleViewReceipt(lastSale);
                  }}
                >
                  <AppIcon name="document-text-outline" size={16} color="#FFFFFF" />
                  <Text style={styles.receiptViewBtnText}>View Slip</Text>
                </TouchableOpacity>
                <TouchableOpacity style={styles.shareBtn} onPress={handleShareReceipt}>
                  <AppIcon name="share-social-outline" size={16} color="#FFFFFF" />
                  <Text style={styles.shareBtnText}>Share</Text>
                </TouchableOpacity>
                <TouchableOpacity style={styles.doneBtn} onPress={() => setReceiptModalOpen(false)}>
                  <Text style={styles.doneBtnText}>New Sale</Text>
                </TouchableOpacity>
              </View>
            </View>
          </View>
        </Modal>

        {/* Recent Shift Sales History Modal */}
        <Modal
          visible={historyModalOpen}
          animationType="slide"
          presentationStyle="pageSheet"
          statusBarTranslucent={true}
          onRequestClose={() => setHistoryModalOpen(false)}
        >
          <View style={styles.historyModalContainer}>
            <View style={styles.historyModalHeader}>
              <View>
                <Text style={styles.historyModalTitle}>Recent Shift Sales</Text>
                <Text style={styles.historyModalSubtitle}>
                  {shiftSales.length} {shiftSales.length === 1 ? 'transaction' : 'transactions'} recorded today
                </Text>
              </View>
              <TouchableOpacity
                onPress={() => setHistoryModalOpen(false)}
                style={styles.historyCloseBtn}
                hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}
              >
                <AppIcon name="close" size={20} color={colors.textSecondary} />
              </TouchableOpacity>
            </View>

            {loadingHistory ? (
              <View style={styles.historyLoadingBox}>
                <ActivityIndicator size="large" color={colors.primary} />
                <Text style={styles.historyLoadingText}>Loading shift sales...</Text>
              </View>
            ) : shiftSales.length === 0 ? (
              <View style={styles.historyEmptyBox}>
                <AppIcon name="receipt-outline" size={48} color={colors.textPlaceholder} />
                <Text style={styles.historyEmptyTitle}>No Shift Sales Yet</Text>
                <Text style={styles.historyEmptyText}>
                  Sales completed during your active cashier shift will appear here. Click any sale to view its full receipt.
                </Text>
              </View>
            ) : (
              <FlatList
                data={shiftSales}
                keyExtractor={(item) => item.id.toString()}
                contentContainerStyle={styles.historyListContent}
                showsVerticalScrollIndicator={false}
                renderItem={({ item }) => (
                  <TouchableOpacity
                    style={styles.historyItemCard}
                    activeOpacity={0.7}
                    onPress={() => handleViewReceipt(item)}
                  >
                    <View style={styles.historyIconBox}>
                      <AppIcon name="receipt-outline" size={20} color={colors.primary} />
                    </View>
                    <View style={styles.historyItemInfo}>
                      <View style={styles.historyItemTopRow}>
                        <Text style={styles.historyInvoiceNo}>{item.invoice_no}</Text>
                        <Text style={styles.historyItemAmount}>₱{formatNumber(item.total_amount)}</Text>
                      </View>
                      <View style={styles.historyItemBottomRow}>
                        <Text style={styles.historyItemMeta} numberOfLines={1}>
                          {item.customer_name || 'Walk-in'} • {item.items?.length || 0} items
                        </Text>
                        <View style={styles.historyMethodBadge}>
                          <Text style={styles.historyMethodText}>{item.payment_method?.toUpperCase() || 'CASH'}</Text>
                        </View>
                      </View>
                      <Text style={styles.historyTimeText}>{formatTime(item.created_at)}</Text>
                    </View>
                    <View style={styles.historyViewReceiptBtn}>
                      <Text style={styles.historyViewReceiptText}>Receipt</Text>
                      <AppIcon name="chevron-forward" size={14} color={colors.primary} />
                    </View>
                  </TouchableOpacity>
                )}
              />
            )}
          </View>
        </Modal>

        {/* Full Digital Thermal Receipt Modal */}
        <ReceiptModal
          visible={receiptModalVisible}
          sale={selectedReceiptSale}
          onClose={() => setReceiptModalVisible(false)}
        />
      </View>
    </MainLayout>
  );
};

const createStyles = (colors: ThemeColors, insets: { top: number; bottom: number }) =>
  StyleSheet.create({
    container: {
      flex: 1,
      backgroundColor: colors.background,
    },
    storeHeaderBar: {
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'space-between',
      paddingHorizontal: 16,
      paddingTop: 10,
      paddingBottom: 2,
    },
    storeBadge: {
      flexDirection: 'row',
      alignItems: 'center',
      backgroundColor: colors.surfaceAlt,
      borderWidth: 1,
      borderColor: colors.border,
      paddingHorizontal: 10,
      paddingVertical: 4,
      borderRadius: 12,
      gap: 6,
    },
    storeBadgeText: {
      fontSize: 12,
      fontWeight: '700',
      color: colors.primary,
    },
    headerSubtitle: {
      fontSize: 12,
      color: colors.textMuted,
      fontWeight: '500',
    },
    topControlBar: {
      flexDirection: 'row',
      alignItems: 'center',
      paddingHorizontal: 16,
      paddingTop: 12,
      paddingBottom: 8,
      gap: 10,
    },
    searchBar: {
      flex: 1,
      flexDirection: 'row',
      alignItems: 'center',
      backgroundColor: colors.surface,
      borderWidth: 1,
      borderColor: colors.border,
      borderRadius: 10,
      paddingHorizontal: 12,
      height: 44,
      gap: 8,
    },
    searchInput: {
      flex: 1,
      fontSize: 14,
      color: colors.textPrimary,
    },
    historyBtn: {
      width: 44,
      height: 44,
      borderRadius: 10,
      backgroundColor: colors.surface,
      borderWidth: 1,
      borderColor: colors.border,
      alignItems: 'center',
      justifyContent: 'center',
    },
    scannerToggleBtn: {
      width: 44,
      height: 44,
      borderRadius: 10,
      backgroundColor: colors.primary,
      alignItems: 'center',
      justifyContent: 'center',
    },
    scannerToggleBtnActive: {
      backgroundColor: colors.danger,
    },
    cameraBox: {
      height: 180,
      marginHorizontal: 16,
      borderRadius: 14,
      overflow: 'hidden',
      marginBottom: 10,
      position: 'relative',
    },
    scannerOverlay: {
      ...StyleSheet.absoluteFillObject,
      alignItems: 'center',
      justifyContent: 'center',
      backgroundColor: 'rgba(0,0,0,0.3)',
    },
    scanTargetBox: {
      width: 220,
      height: 90,
      borderWidth: 2,
      borderColor: '#10b981',
      borderRadius: 8,
      backgroundColor: 'rgba(16, 185, 129, 0.05)',
    },
    scanInstruction: {
      color: '#FFFFFF',
      fontSize: 12,
      fontWeight: '600',
      marginTop: 8,
    },
    closeCameraBtn: {
      position: 'absolute',
      top: 10,
      right: 10,
      width: 28,
      height: 28,
      borderRadius: 14,
      backgroundColor: 'rgba(0,0,0,0.6)',
      alignItems: 'center',
      justifyContent: 'center',
    },
    categoriesScrollWrap: {
      paddingHorizontal: 16,
      marginBottom: 10,
    },
    categoryChips: {
      gap: 8,
    },
    catChip: {
      paddingHorizontal: 14,
      paddingVertical: 7,
      borderRadius: 20,
      backgroundColor: colors.surface,
      borderWidth: 1,
      borderColor: colors.border,
    },
    catChipActive: {
      backgroundColor: colors.primary,
      borderColor: colors.primary,
    },
    catChipText: {
      fontSize: 12,
      fontWeight: '600',
      color: colors.textSecondary,
    },
    catChipTextActive: {
      color: '#FFFFFF',
    },
    gridContainer: {
      paddingHorizontal: 16,
      paddingBottom: 90 + Math.max(insets.bottom, 16),
    },
    columnWrapper: {
      gap: 12,
      marginBottom: 12,
    },
    productCard: {
      flex: 1,
      maxWidth: '48.5%',
      backgroundColor: colors.surface,
      borderWidth: 1,
      borderColor: colors.border,
      borderRadius: 14,
      padding: 12,
      minHeight: 142,
      justifyContent: 'space-between',
      elevation: 2,
      shadowColor: '#000',
      shadowOffset: { width: 0, height: 1 },
      shadowOpacity: 0.06,
      shadowRadius: 4,
    },
    productCardActive: {
      borderColor: colors.primary,
      borderWidth: 1.5,
    },
    productCardOut: {
      opacity: 0.5,
      backgroundColor: colors.surfaceAlt,
      borderStyle: 'dashed',
    },
    cardHeader: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      marginBottom: 6,
    },
    categoryChipWrap: {
      backgroundColor: 'rgba(45, 95, 63, 0.08)',
      paddingHorizontal: 7,
      paddingVertical: 3,
      borderRadius: 5,
      maxWidth: 80,
    },
    categoryChipText: {
      fontSize: 9,
      fontWeight: '800',
      color: colors.primary,
      textTransform: 'uppercase',
    },
    productSku: {
      fontSize: 10,
      color: colors.textPlaceholder,
    },
    stockPill: {
      paddingHorizontal: 7,
      paddingVertical: 3,
      borderRadius: 5,
    },
    stockPillText: {
      fontSize: 10,
      fontWeight: '700',
    },
    productName: {
      fontSize: 13,
      fontWeight: '700',
      color: colors.textPrimary,
      marginBottom: 8,
      minHeight: 34,
    },
    cardFooter: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      borderTopWidth: 1,
      borderTopColor: colors.borderLight,
      paddingTop: 6,
    },
    priceWrap: {
      flexDirection: 'row',
      alignItems: 'baseline',
      gap: 2,
    },
    productPrice: {
      fontSize: 15,
      fontWeight: '800',
      color: colors.primary,
    },
    unitLabel: {
      fontSize: 10,
      color: colors.textMuted,
    },
    addIconCircle: {
      width: 26,
      height: 26,
      borderRadius: 7,
      backgroundColor: colors.primary,
      alignItems: 'center',
      justifyContent: 'center',
    },
    addIconActive: {
      backgroundColor: colors.primary,
    },
    cartQtyBadgeText: {
      color: '#FFFFFF',
      fontSize: 11,
      fontWeight: '800',
    },
    emptyState: {
      alignItems: 'center',
      justifyContent: 'center',
      paddingVertical: 40,
    },
    emptyStateText: {
      marginTop: 8,
      color: colors.textMuted,
      fontSize: 14,
    },
    floatingCartBar: {
      position: 'absolute',
      bottom: Math.max(insets.bottom, 12),
      left: 16,
      right: 16,
      backgroundColor: colors.primary,
      borderRadius: 16,
      paddingHorizontal: 16,
      paddingVertical: 12,
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      shadowColor: '#000',
      shadowOffset: { width: 0, height: 4 },
      shadowOpacity: 0.25,
      shadowRadius: 8,
      elevation: 6,
    },
    floatingCartLeft: {
      flex: 1,
      flexDirection: 'row',
      alignItems: 'center',
      gap: 10,
    },
    floatingCartBadge: {
      width: 28,
      height: 28,
      borderRadius: 14,
      backgroundColor: '#FFFFFF',
      alignItems: 'center',
      justifyContent: 'center',
    },
    floatingBadgeText: {
      color: colors.primary,
      fontSize: 13,
      fontWeight: '900',
    },
    floatingCartTitleWrap: {
      flex: 1,
    },
    floatingCartTitle: {
      color: '#FFFFFF',
      fontSize: 14,
      fontWeight: '800',
    },
    floatingCartSub: {
      color: 'rgba(255,255,255,0.85)',
      fontSize: 11,
      fontWeight: '500',
    },
    floatingCartRight: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 6,
    },
    floatingCartTotal: {
      color: '#FFFFFF',
      fontSize: 16,
      fontWeight: '900',
    },
    modalOverlay: {
      flex: 1,
      backgroundColor: 'rgba(0,0,0,0.6)',
      justifyContent: 'flex-end',
    },
    cartSheetContainer: {
      backgroundColor: colors.surface,
      borderTopLeftRadius: 22,
      borderTopRightRadius: 22,
      maxHeight: '85%',
      paddingHorizontal: 18,
      paddingTop: 12,
      paddingBottom: 24,
    },
    sheetDragHandle: {
      width: 36,
      height: 4,
      borderRadius: 2,
      backgroundColor: colors.border,
      alignSelf: 'center',
      marginBottom: 12,
    },
    sheetHeader: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      marginBottom: 12,
      borderBottomWidth: 1,
      borderBottomColor: colors.borderLight,
      paddingBottom: 10,
    },
    sheetTitle: {
      fontSize: 18,
      fontWeight: '800',
      color: colors.textPrimary,
    },
    sheetSub: {
      fontSize: 12,
      color: colors.textMuted,
    },
    clearTicketBtn: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 4,
      paddingVertical: 4,
      paddingHorizontal: 8,
      borderRadius: 6,
      backgroundColor: 'rgba(239, 68, 68, 0.08)',
    },
    clearTicketText: {
      color: colors.danger,
      fontSize: 12,
      fontWeight: '700',
    },
    closeSheetBtn: {
      padding: 4,
    },
    cartItemsScroll: {
      maxHeight: 320,
    },
    cartItemRow: {
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'space-between',
      paddingVertical: 10,
      borderBottomWidth: 1,
      borderBottomColor: colors.borderLight,
      gap: 8,
    },
    cartItemInfo: {
      flex: 1,
    },
    cartItemName: {
      fontSize: 13,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    cartItemPrice: {
      fontSize: 11,
      color: colors.textMuted,
    },
    cartItemSteppers: {
      flexDirection: 'row',
      alignItems: 'center',
      backgroundColor: colors.surfaceAlt,
      borderRadius: 6,
      borderWidth: 1,
      borderColor: colors.border,
    },
    stepBtn: {
      width: 28,
      height: 28,
      alignItems: 'center',
      justifyContent: 'center',
    },
    stepBtnText: {
      fontSize: 16,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    stepQtyText: {
      width: 24,
      textAlign: 'center',
      fontSize: 13,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    stepQtyInput: {
      minWidth: 32,
      paddingHorizontal: 2,
      paddingVertical: Platform.OS === 'ios' ? 4 : 0,
      textAlign: 'center',
      fontSize: 13,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    cartItemSubtotal: {
      fontSize: 13,
      fontWeight: '800',
      color: colors.textPrimary,
      minWidth: 55,
      textAlign: 'right',
    },
    itemDeleteBtn: {
      padding: 2,
    },
    sectionBox: {
      marginTop: 14,
      padding: 12,
      backgroundColor: colors.surfaceAlt,
      borderRadius: 10,
      borderWidth: 1,
      borderColor: colors.border,
    },
    sectionBoxTitle: {
      fontSize: 12,
      fontWeight: '700',
      color: colors.textMuted,
      marginBottom: 8,
    },
    discountRow: {
      flexDirection: 'row',
      gap: 6,
    },
    discBtn: {
      flex: 1,
      minHeight: 46,
      justifyContent: 'center',
      alignItems: 'center',
      paddingHorizontal: 4,
      borderRadius: 8,
      borderWidth: 1,
      borderColor: colors.border,
      backgroundColor: colors.surface,
    },
    discBtnActive: {
      backgroundColor: colors.primary,
      borderColor: colors.primary,
    },
    discBtnText: {
      fontSize: 11,
      fontWeight: '600',
      color: colors.textSecondary,
      textAlign: 'center',
    },
    discBtnTextActive: {
      color: '#FFFFFF',
      fontWeight: '700',
    },
    seniorInput: {
      backgroundColor: colors.surface,
      borderWidth: 1,
      borderColor: '#f59e0b',
      borderRadius: 8,
      paddingHorizontal: 10,
      paddingVertical: 8,
      fontSize: 12,
      color: colors.textPrimary,
      marginTop: 8,
    },
    paymentMethodsRow: {
      flexDirection: 'row',
      gap: 8,
    },
    payMethodBtn: {
      flex: 1,
      alignItems: 'center',
      paddingVertical: 8,
      borderRadius: 8,
      borderWidth: 1,
      borderColor: colors.border,
      backgroundColor: colors.surface,
      gap: 4,
    },
    payMethodBtnActive: {
      backgroundColor: colors.primary,
      borderColor: colors.primary,
    },
    payMethodText: {
      fontSize: 11,
      fontWeight: '700',
      color: colors.textSecondary,
    },
    payMethodTextActive: {
      color: '#FFFFFF',
    },
    tenderWrap: {
      marginTop: 10,
    },
    tenderLabel: {
      fontSize: 12,
      fontWeight: '600',
      color: colors.textMuted,
      marginBottom: 4,
    },
    tenderInput: {
      backgroundColor: colors.surface,
      borderWidth: 1,
      borderColor: colors.border,
      borderRadius: 8,
      paddingHorizontal: 12,
      paddingVertical: 8,
      fontSize: 18,
      fontWeight: '800',
      color: colors.textPrimary,
    },
    quickBillsRow: {
      flexDirection: 'row',
      gap: 6,
      marginTop: 8,
    },
    billChip: {
      flex: 1,
      alignItems: 'center',
      paddingVertical: 6,
      borderRadius: 6,
      backgroundColor: colors.surface,
      borderWidth: 1,
      borderColor: colors.border,
    },
    billChipText: {
      fontSize: 11,
      fontWeight: '700',
      color: colors.textSecondary,
    },
    changeDueBox: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      marginTop: 10,
      paddingTop: 8,
      borderTopWidth: 1,
      borderTopColor: colors.borderLight,
    },
    changeDueLabel: {
      fontSize: 13,
      fontWeight: '700',
      color: colors.textSecondary,
    },
    changeDueValue: {
      fontSize: 16,
      fontWeight: '900',
    },
    breakdownBox: {
      marginTop: 12,
      padding: 12,
      backgroundColor: colors.surfaceAlt,
      borderRadius: 10,
      borderWidth: 1,
      borderColor: colors.border,
    },
    breakdownRow: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      paddingVertical: 3,
    },
    breakdownLabel: {
      fontSize: 12,
      color: colors.textMuted,
    },
    breakdownVal: {
      fontSize: 12,
      fontWeight: '600',
      color: colors.textPrimary,
    },
    sheetFooter: {
      marginTop: 14,
      borderTopWidth: 1,
      borderTopColor: colors.borderLight,
      paddingTop: 12,
    },
    sheetTotalRow: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      marginBottom: 10,
    },
    sheetTotalLabel: {
      fontSize: 14,
      fontWeight: '800',
      color: colors.textSecondary,
    },
    sheetTotalValue: {
      fontSize: 22,
      fontWeight: '900',
      color: colors.primary,
    },
    chargeBtn: {
      backgroundColor: colors.primary,
      borderRadius: 12,
      paddingVertical: 14,
      alignItems: 'center',
    },
    chargeBtnDisabled: {
      opacity: 0.5,
    },
    chargeBtnText: {
      color: '#FFFFFF',
      fontSize: 16,
      fontWeight: '800',
    },
    receiptContainer: {
      backgroundColor: colors.surface,
      borderRadius: 16,
      padding: 24,
      marginHorizontal: 20,
      marginBottom: 'auto',
      marginTop: 'auto',
      alignItems: 'center',
    },
    receiptHeader: {
      alignItems: 'center',
      marginBottom: 16,
    },
    receiptTitle: {
      fontSize: 18,
      fontWeight: '800',
      color: colors.textPrimary,
      marginTop: 8,
    },
    receiptInvoice: {
      fontSize: 13,
      fontWeight: '700',
      color: colors.primary,
      marginTop: 2,
    },
    receiptDetails: {
      width: '100%',
      backgroundColor: colors.surfaceAlt,
      borderRadius: 10,
      padding: 14,
      marginBottom: 18,
    },
    receiptRow: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      paddingVertical: 6,
    },
    receiptLabel: {
      fontSize: 13,
      color: colors.textMuted,
    },
    receiptValue: {
      fontSize: 13,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    receiptActions: {
      flexDirection: 'row',
      gap: 10,
      width: '100%',
    },
    receiptViewBtn: {
      flex: 1,
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'center',
      gap: 6,
      backgroundColor: '#10b981',
      paddingVertical: 12,
      borderRadius: 10,
    },
    receiptViewBtnText: {
      color: '#FFFFFF',
      fontSize: 14,
      fontWeight: '700',
    },
    shareBtn: {
      flex: 1,
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'center',
      gap: 6,
      backgroundColor: '#3b82f6',
      paddingVertical: 12,
      borderRadius: 10,
    },
    shareBtnText: {
      color: '#FFFFFF',
      fontSize: 14,
      fontWeight: '700',
    },
    doneBtn: {
      flex: 1,
      alignItems: 'center',
      justifyContent: 'center',
      backgroundColor: colors.primary,
      paddingVertical: 12,
      borderRadius: 10,
    },
    doneBtnText: {
      color: '#FFFFFF',
      fontSize: 14,
      fontWeight: '700',
    },
    historyModalContainer: {
      flex: 1,
      backgroundColor: colors.surfaceAlt,
    },
    historyModalHeader: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      paddingHorizontal: 16,
      paddingTop: Math.max(insets.top, 16) + 8,
      paddingBottom: 16,
      backgroundColor: colors.surface,
      borderBottomWidth: 1,
      borderBottomColor: colors.border,
    },
    historyModalTitle: {
      fontSize: 18,
      fontWeight: '800',
      color: colors.textPrimary,
    },
    historyModalSubtitle: {
      fontSize: 12,
      color: colors.textMuted,
      marginTop: 2,
    },
    historyCloseBtn: {
      width: 36,
      height: 36,
      borderRadius: 18,
      backgroundColor: colors.surfaceAlt,
      alignItems: 'center',
      justifyContent: 'center',
    },
    historyLoadingBox: {
      padding: 40,
      alignItems: 'center',
      justifyContent: 'center',
      gap: 12,
    },
    historyLoadingText: {
      fontSize: 14,
      color: colors.textMuted,
    },
    historyEmptyBox: {
      padding: 40,
      alignItems: 'center',
      justifyContent: 'center',
    },
    historyEmptyTitle: {
      fontSize: 17,
      fontWeight: '700',
      color: colors.textSecondary,
      marginTop: 12,
      marginBottom: 6,
    },
    historyEmptyText: {
      fontSize: 13,
      color: colors.textMuted,
      textAlign: 'center',
      lineHeight: 18,
    },
    historyListContent: {
      padding: 16,
      paddingBottom: 40,
    },
    historyItemCard: {
      flexDirection: 'row',
      alignItems: 'center',
      backgroundColor: colors.surface,
      borderRadius: 14,
      padding: 14,
      marginBottom: 10,
      borderWidth: 1,
      borderColor: colors.border,
      gap: 12,
    },
    historyIconBox: {
      width: 40,
      height: 40,
      borderRadius: 10,
      backgroundColor: colors.primary + '15',
      alignItems: 'center',
      justifyContent: 'center',
    },
    historyItemInfo: {
      flex: 1,
    },
    historyItemTopRow: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
    },
    historyInvoiceNo: {
      fontSize: 14,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    historyItemAmount: {
      fontSize: 15,
      fontWeight: '800',
      color: colors.primary,
    },
    historyItemBottomRow: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      marginTop: 3,
    },
    historyItemMeta: {
      fontSize: 12,
      color: colors.textMuted,
      flex: 1,
      marginRight: 6,
    },
    historyMethodBadge: {
      backgroundColor: colors.surfaceAlt,
      paddingHorizontal: 6,
      paddingVertical: 2,
      borderRadius: 6,
    },
    historyMethodText: {
      fontSize: 10,
      fontWeight: '700',
      color: colors.textSecondary,
    },
    historyTimeText: {
      fontSize: 11,
      color: colors.textPlaceholder,
      marginTop: 3,
    },
    historyViewReceiptBtn: {
      flexDirection: 'row',
      alignItems: 'center',
      backgroundColor: colors.primary + '15',
      paddingHorizontal: 8,
      paddingVertical: 6,
      borderRadius: 8,
      gap: 2,
    },
    historyViewReceiptText: {
      fontSize: 12,
      fontWeight: '700',
      color: colors.primary,
    },
  });

export default POSScreen;
