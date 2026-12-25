import React, { useState, useEffect, useMemo, useDeferredValue } from 'react';
import {
  View,
  Text,
  StyleSheet,
  TouchableOpacity,
  TextInput,
  Modal,
  FlatList,
  ScrollView,
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
} from 'react-native';
import DateTimePicker from '@react-native-community/datetimepicker';
import { useNavigation } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { RootStackParamList } from '../types/navigation';
import { Product } from '../types/product';
import { ProductService } from '../services/product';
import { PurchaseService } from '../services/purchase';
import { StorageService } from '../services/storage';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { AppIcon } from '../components/ui/AppIcon';
import { useToast } from '../components/ui/Toast';
import { formatNumber } from '../utils/helpers';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useKeyboardHeight } from '../hooks/useKeyboardHeight';
import { useScreenGuard } from '../hooks/useScreenGuard';
import * as Haptics from 'expo-haptics';

interface CartItem {
  key: string;
  product: Product;
  quantity: number;
  cost_per_unit: number;
  subtotal: number;
}

type RecordPurchaseScreenNavigationProp = NativeStackNavigationProp<RootStackParamList, 'RecordPurchase'>;

export default function RecordPurchaseScreen() {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const styles = createStyles(colors, insets);
  const navigation = useNavigation<RecordPurchaseScreenNavigationProp>();
  const toast = useToast();
  const { keyboardHeight } = useKeyboardHeight();
  useScreenGuard('Products');

  const [products, setProducts] = useState<Product[]>([]);
  const [loadingProducts, setLoadingProducts] = useState<boolean>(true);
  const [isSubmitting, setIsSubmitting] = useState<boolean>(false);

  // Cart & Draft Items
  const [cartItems, setCartItems] = useState<CartItem[]>([]);
  const [selectedProduct, setSelectedProduct] = useState<Product | null>(null);
  const [draftQty, setDraftQty] = useState<string>('');
  const [draftCost, setDraftCost] = useState<string>('');

  // Modals
  const [productPickerVisible, setProductPickerVisible] = useState<boolean>(false);
  const [packCalculatorVisible, setPackCalculatorVisible] = useState<boolean>(false);
  const [showDatePicker, setShowDatePicker] = useState<boolean>(false);

  // Pack Calculator States
  const [packs, setPacks] = useState<string>('');
  const [pcsPerPack, setPcsPerPack] = useState<string>('');
  const [packTotalCost, setPackTotalCost] = useState<string>('');

  // Session Details
  const [supplier, setSupplier] = useState<string>('');
  const [otherCosts, setOtherCosts] = useState<string>('');
  const [purchaseDate, setPurchaseDate] = useState<string>(() => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  });
  const [notes, setNotes] = useState<string>('');

  // Product Search inside picker
  const [productSearch, setProductSearch] = useState<string>('');
  const deferredProductSearch = useDeferredValue(productSearch);

  useEffect(() => {
    loadProducts();
  }, []);

  const loadProducts = async () => {
    setLoadingProducts(true);
    try {
      const cached = await StorageService.getProducts();
      if (cached && cached.length > 0) {
        setProducts(cached);
      }
      const data = await ProductService.getProducts();
      setProducts(Array.isArray(data) ? data : []);
      await StorageService.saveProducts(data);
    } catch {
      toast.show('Failed to fetch product list', 'error');
    } finally {
      setLoadingProducts(false);
    }
  };

  const filteredProducts = useMemo(() => {
    const q = deferredProductSearch.trim().toLowerCase();
    if (!q) return products;
    return products.filter((p) =>
      p.name.toLowerCase().includes(q) ||
      (p.barcode && p.barcode.toLowerCase().includes(q))
    );
  }, [products, deferredProductSearch]);

  // Calculations
  const draftSubtotal = useMemo(() => {
    const q = parseFloat(draftQty) || 0;
    const c = parseFloat(draftCost) || 0;
    return q * c;
  }, [draftQty, draftCost]);

  const itemsSubtotal = useMemo(() => {
    return cartItems.reduce((sum, item) => sum + item.subtotal, 0);
  }, [cartItems]);

  const otherCostsVal = parseFloat(otherCosts) || 0;
  const grandTotal = itemsSubtotal + otherCostsVal;

  // Pack Calculator Calculation
  const computedPack = useMemo(() => {
    const p = parseFloat(packs) || 0;
    const perPack = parseFloat(pcsPerPack) || 0;
    const cost = parseFloat(packTotalCost) || 0;
    const totalQty = p * perPack;
    const unitCost = totalQty > 0 ? cost / totalQty : 0;
    return {
      totalQty,
      unitCost,
    };
  }, [packs, pcsPerPack, packTotalCost]);

  const handleApplyPackCalculator = () => {
    if (computedPack.totalQty <= 0) return;
    setDraftQty(computedPack.totalQty.toString());
    setDraftCost(computedPack.unitCost.toFixed(2));
    setPackCalculatorVisible(false);
    setPacks('');
    setPcsPerPack('');
    setPackTotalCost('');
  };

  const handleAddToCart = () => {
    if (!selectedProduct) {
      toast.show('Please select a product first', 'error');
      return;
    }
    const q = parseFloat(draftQty);
    if (!draftQty || isNaN(q) || q <= 0) {
      toast.show('Please enter a valid quantity greater than 0', 'error');
      return;
    }
    const c = parseFloat(draftCost);
    if (draftCost === '' || isNaN(c) || c < 0) {
      toast.show('Please enter a valid unit cost', 'error');
      return;
    }

    try {
      Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Light);
    } catch {}

    const newItem: CartItem = {
      key: `${selectedProduct.id}-${Date.now()}`,
      product: selectedProduct,
      quantity: q,
      cost_per_unit: c,
      subtotal: q * c,
    };

    setCartItems((prev) => [...prev, newItem]);
    setSelectedProduct(null);
    setDraftQty('');
    setDraftCost('');
  };

  const handleRemoveCartItem = (key: string) => {
    setCartItems((prev) => prev.filter((item) => item.key !== key));
  };

  const handleEditCartItem = (item: CartItem) => {
    setSelectedProduct(item.product);
    setDraftQty(item.quantity.toString());
    setDraftCost(item.cost_per_unit.toString());
    setCartItems((prev) => prev.filter((i) => i.key !== item.key));
  };

  const handleSavePurchase = async () => {
    if (cartItems.length === 0) {
      toast.show('Please add at least one item to the list', 'error');
      return;
    }

    setIsSubmitting(true);
    try {
      const payload = {
        supplier: supplier.trim() || undefined,
        purchase_date: purchaseDate,
        other_costs: otherCostsVal > 0 ? otherCostsVal : undefined,
        notes: notes.trim() || undefined,
        items: cartItems.map((item) => ({
          product_id: item.product.id,
          quantity: item.quantity,
          cost_per_unit: item.cost_per_unit,
        })),
      };

      await PurchaseService.recordPurchase(payload);

      try {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
      } catch {}

      toast.show('Kompra / Stock In recorded successfully!', 'success');

      // Refresh product cache
      try {
        const freshProducts = await ProductService.getProducts();
        await StorageService.saveProducts(freshProducts);
      } catch {}

      navigation.goBack();
    } catch (error: any) {
      const msg = error?.message || 'Failed to record purchase';
      toast.show(msg, 'error');
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <View style={styles.container}>
      {/* Header */}
      <View style={styles.header}>
        <TouchableOpacity
          style={styles.backBtn}
          onPress={() => navigation.goBack()}
          hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}
        >
          <AppIcon name="arrow-back-outline" size={24} color={colors.textPrimary} />
        </TouchableOpacity>
        <Text style={styles.headerTitle}>Record Restock (Kompra)</Text>
        <View style={{ width: 36 }} />
      </View>

      <KeyboardAvoidingView
        style={{ flex: 1 }}
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
      >
        <ScrollView
          contentContainerStyle={[
            styles.scrollContent,
            { paddingBottom: Math.max(insets.bottom, 16) + 40 + (Platform.OS === 'android' ? keyboardHeight : 0) }
          ]}
          keyboardShouldPersistTaps="handled"
          showsVerticalScrollIndicator={false}
        >
          {/* SECTION 1: Add Item */}
          <View style={styles.card}>
            <Text style={styles.cardHeaderTitle}>ADD PRODUCT TO RESTOCK</Text>

            {/* Product Selector */}
            <Text style={styles.label}>Product *</Text>
            <TouchableOpacity
              style={styles.pickerBtn}
              onPress={() => setProductPickerVisible(true)}
              activeOpacity={0.8}
            >
              {selectedProduct ? (
                <View style={{ flex: 1 }}>
                  <Text style={styles.pickerSelectedName}>{selectedProduct.name}</Text>
                  <Text style={styles.pickerSelectedMeta}>
                    Unit: {selectedProduct.unit} • Current Stock: {selectedProduct.quantity}
                  </Text>
                </View>
              ) : (
                <Text style={styles.pickerPlaceholder}>Tap to select product…</Text>
              )}
              <AppIcon name="chevron-forward" size={18} color={colors.textSecondary} />
            </TouchableOpacity>

            {/* Pack Splitter Trigger */}
            {selectedProduct && (
              <TouchableOpacity
                style={styles.packSplitterBtn}
                onPress={() => setPackCalculatorVisible(true)}
                activeOpacity={0.8}
              >
                <AppIcon name="calculator-outline" size={16} color={colors.primary} />
                <Text style={styles.packSplitterBtnText}>Pack / Bulk Calculator</Text>
              </TouchableOpacity>
            )}

            {/* Qty & Cost Row */}
            <View style={styles.twoColRow}>
              <View style={{ flex: 1 }}>
                <Text style={styles.label}>
                  Qty {selectedProduct ? `(${selectedProduct.unit})` : ''} *
                </Text>
                <TextInput
                  style={styles.input}
                  placeholder="0"
                  placeholderTextColor="#9ca3af"
                  keyboardType="numeric"
                  value={draftQty}
                  onChangeText={setDraftQty}
                />
              </View>

              <View style={{ flex: 1 }}>
                <Text style={styles.label}>Cost / Unit (₱) *</Text>
                <TextInput
                  style={styles.input}
                  placeholder="0.00"
                  placeholderTextColor="#9ca3af"
                  keyboardType="decimal-pad"
                  value={draftCost}
                  onChangeText={setDraftCost}
                />
              </View>
            </View>

            {/* Live Subtotal */}
            {draftSubtotal > 0 && (
              <View style={styles.draftSubtotalRow}>
                <Text style={styles.draftSubtotalLabel}>Item Subtotal:</Text>
                <Text style={styles.draftSubtotalValue}>₱{formatNumber(draftSubtotal)}</Text>
              </View>
            )}

            {/* Add to List Button */}
            <TouchableOpacity
              style={styles.addToListBtn}
              onPress={handleAddToCart}
              activeOpacity={0.8}
            >
              <AppIcon name="add-circle-outline" size={20} color={colors.primary} />
              <Text style={styles.addToListBtnText}>Add to Restock List</Text>
            </TouchableOpacity>
          </View>

          {/* SECTION 2: Cart Items List */}
          {cartItems.length > 0 && (
            <View style={[styles.card, { marginTop: 16 }]}>
              <Text style={styles.cardHeaderTitle}>
                ITEMS TO RESTOCK ({cartItems.length})
              </Text>

              {cartItems.map((item) => (
                <TouchableOpacity
                  key={item.key}
                  style={styles.cartItemRow}
                  onPress={() => handleEditCartItem(item)}
                  activeOpacity={0.7}
                >
                  <View style={{ flex: 1 }}>
                    <Text style={styles.cartItemName}>{item.product.name}</Text>
                    <Text style={styles.cartItemMeta}>
                      {item.quantity} {item.product.unit} × ₱{formatNumber(item.cost_per_unit)}
                    </Text>
                    <View style={{ flexDirection: 'row', alignItems: 'center', marginTop: 2 }}>
                      <AppIcon name="cube-outline" size={12} color={colors.textMuted} style={{ marginRight: 4 }} />
                      <Text style={styles.cartItemStockPreview}>
                        New stock: {item.product.quantity + item.quantity} {item.product.unit}
                      </Text>
                    </View>
                  </View>

                  <View style={{ alignItems: 'flex-end', marginRight: 10 }}>
                    <Text style={styles.cartItemSubtotal}>₱{formatNumber(item.subtotal)}</Text>
                  </View>

                  <TouchableOpacity
                    onPress={() => handleRemoveCartItem(item.key)}
                    hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}
                    style={styles.removeCartBtn}
                  >
                    <AppIcon name="trash-outline" size={18} color={colors.danger} />
                  </TouchableOpacity>
                </TouchableOpacity>
              ))}

              <View style={styles.itemsSubtotalRow}>
                <Text style={styles.itemsSubtotalLabel}>Items Subtotal</Text>
                <Text style={styles.itemsSubtotalValue}>₱{formatNumber(itemsSubtotal)}</Text>
              </View>
            </View>
          )}

          {/* SECTION 3: Session Details */}
          <View style={[styles.card, { marginTop: 16 }]}>
            <Text style={styles.cardHeaderTitle}>PURCHASE & SUPPLIER DETAILS</Text>

            {/* Supplier */}
            <Text style={styles.label}>Supplier (Optional)</Text>
            <TextInput
              style={styles.input}
              placeholder="e.g. Puregold, Public Market, Local Vendor"
              placeholderTextColor="#9ca3af"
              value={supplier}
              onChangeText={setSupplier}
            />

            {/* Date Picker */}
            <Text style={[styles.label, { marginTop: 12 }]}>Purchase Date</Text>
            <TouchableOpacity
              style={styles.pickerBtn}
              onPress={() => setShowDatePicker(true)}
              activeOpacity={0.8}
            >
              <Text style={styles.pickerSelectedName}>{purchaseDate}</Text>
              <AppIcon name="calendar-outline" size={18} color={colors.textSecondary} />
            </TouchableOpacity>

            {/* Other Costs */}
            <Text style={[styles.label, { marginTop: 12 }]}>
              Other Costs / Freight (Gas, fare, handling - Optional)
            </Text>
            <TextInput
              style={styles.input}
              placeholder="0.00"
              placeholderTextColor="#9ca3af"
              keyboardType="decimal-pad"
              value={otherCosts}
              onChangeText={setOtherCosts}
            />

            {/* Notes */}
            <Text style={[styles.label, { marginTop: 12 }]}>Notes (Optional)</Text>
            <TextInput
              style={[styles.input, { height: 75, textAlignVertical: 'top' }]}
              placeholder="e.g. Price increased by 5%, purchased with bulk discount"
              placeholderTextColor="#9ca3af"
              multiline
              numberOfLines={3}
              value={notes}
              onChangeText={setNotes}
            />

            {/* Grand Total Box */}
            <View style={styles.grandTotalCard}>
              <Text style={styles.grandTotalLabel}>Total Purchase Cost</Text>
              <Text style={styles.grandTotalValue}>₱{formatNumber(grandTotal)}</Text>
            </View>
          </View>

          {/* Save Button */}
          <TouchableOpacity
            style={[
              styles.saveBtn,
              (isSubmitting || cartItems.length === 0) && styles.saveBtnDisabled,
            ]}
            onPress={handleSavePurchase}
            disabled={isSubmitting || cartItems.length === 0}
            activeOpacity={0.8}
          >
            {isSubmitting ? (
              <ActivityIndicator size="small" color="#FFFFFF" />
            ) : (
              <Text style={styles.saveBtnText}>
                {cartItems.length === 0
                  ? 'Add items to restock list'
                  : `Confirm & Restock (${cartItems.length} item${cartItems.length > 1 ? 's' : ''})`}
              </Text>
            )}
          </TouchableOpacity>

          <View style={{ height: 40 }} />
        </ScrollView>
      </KeyboardAvoidingView>

      {/* Date Picker Native Modal */}
      {showDatePicker && (
        <DateTimePicker
          value={new Date(purchaseDate + 'T00:00:00')}
          mode="date"
          display={Platform.OS === 'ios' ? 'spinner' : 'default'}
          themeVariant={colors.background === '#0E1512' ? 'dark' : 'light'}
          textColor={colors.textPrimary}
          maximumDate={new Date()}
          onChange={(_event, selectedDate) => {
            setShowDatePicker(Platform.OS === 'ios');
            if (selectedDate) {
              const d = selectedDate;
              setPurchaseDate(
                `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
              );
            }
          }}
        />
      )}

      {/* Product Selection Modal */}
      <Modal
        visible={productPickerVisible}
        animationType="slide"
        presentationStyle="pageSheet"
        onRequestClose={() => setProductPickerVisible(false)}
      >
        <View style={[styles.modalContainer, { paddingTop: insets.top }]}>
          <View style={styles.modalHeader}>
            <Text style={styles.modalTitle}>Select Product</Text>
            <TouchableOpacity
              onPress={() => setProductPickerVisible(false)}
              hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}
            >
              <Text style={styles.modalCloseText}>Cancel</Text>
            </TouchableOpacity>
          </View>

          <View style={styles.searchBar}>
            <AppIcon name="search-outline" size={18} color={colors.textSecondary} />
            <TextInput
              style={styles.searchInput}
              placeholder="Search product name or barcode…"
              placeholderTextColor="#9ca3af"
              value={productSearch}
              onChangeText={setProductSearch}
              autoFocus
            />
            {productSearch.length > 0 && (
              <TouchableOpacity onPress={() => setProductSearch('')}>
                <AppIcon name="close-circle" size={18} color={colors.textSecondary} />
              </TouchableOpacity>
            )}
          </View>

          {loadingProducts ? (
            <View style={styles.centerLoading}>
              <ActivityIndicator size="large" color={colors.primary} />
            </View>
          ) : (
            <FlatList
              data={filteredProducts}
              keyExtractor={(item) => item.id.toString()}
              keyboardShouldPersistTaps="handled"
              contentContainerStyle={{ paddingHorizontal: 16, paddingBottom: 30 }}
              renderItem={({ item }) => (
                <TouchableOpacity
                  style={styles.productOptionRow}
                  onPress={() => {
                    setSelectedProduct(item);
                    setProductPickerVisible(false);
                    setProductSearch('');
                  }}
                  activeOpacity={0.7}
                >
                  <View style={{ flex: 1 }}>
                    <Text style={styles.productOptionName}>{item.name}</Text>
                    <Text style={styles.productOptionMeta}>
                      Unit: {item.unit} • Current: {item.quantity} in stock
                    </Text>
                  </View>
                  <Text style={styles.productOptionPrice}>₱{formatNumber(item.unit_price)}</Text>
                </TouchableOpacity>
              )}
              ListEmptyComponent={
                <View style={styles.emptyContainer}>
                  <AppIcon name="cube-outline" size={40} color={colors.textSecondary} />
                  <Text style={styles.emptyText}>No products found</Text>
                </View>
              }
            />
          )}
        </View>
      </Modal>

      {/* Pack / Bulk Calculator Modal */}
      <Modal
        visible={packCalculatorVisible}
        transparent
        animationType="fade"
        onRequestClose={() => setPackCalculatorVisible(false)}
      >
        <KeyboardAvoidingView
          behavior={Platform.OS === 'ios' ? 'padding' : undefined}
          style={[styles.calcModalOverlay, Platform.OS === 'android' && { paddingBottom: keyboardHeight }]}
        >
          <View style={styles.calcModalCard}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: 4 }}>
              <AppIcon name="cube-outline" size={18} color={colors.primary} />
              <Text style={styles.calcModalTitle}>Pack / Bulk Splitter</Text>
            </View>
            <Text style={styles.calcModalSubtitle}>
              Convert bulk purchase of{' '}
              <Text style={{ fontWeight: '700', color: colors.textPrimary }}>
                {selectedProduct?.name}
              </Text>{' '}
              into individual{' '}
              <Text style={{ fontWeight: '700', color: colors.primary }}>
                {selectedProduct?.unit}
              </Text>
            </Text>

            <Text style={styles.label}>Packs / Boxes Purchased</Text>
            <TextInput
              style={styles.input}
              placeholder="e.g. 2"
              placeholderTextColor="#9ca3af"
              keyboardType="numeric"
              value={packs}
              onChangeText={setPacks}
            />

            <Text style={[styles.label, { marginTop: 10 }]}>
              {selectedProduct?.unit || 'Units'} per Pack / Box
            </Text>
            <TextInput
              style={styles.input}
              placeholder="e.g. 24"
              placeholderTextColor="#9ca3af"
              keyboardType="numeric"
              value={pcsPerPack}
              onChangeText={setPcsPerPack}
            />

            <Text style={[styles.label, { marginTop: 10 }]}>
              Total Cost for All Packs (₱)
            </Text>
            <TextInput
              style={styles.input}
              placeholder="e.g. 1200.00"
              placeholderTextColor="#9ca3af"
              keyboardType="decimal-pad"
              value={packTotalCost}
              onChangeText={setPackTotalCost}
            />

            {computedPack.totalQty > 0 && (
              <View style={styles.calcPreviewBox}>
                <Text style={styles.calcPreviewHeader}>Calculated Results:</Text>
                <View style={styles.calcPreviewRow}>
                  <Text style={styles.calcPreviewLabel}>Total Quantity:</Text>
                  <Text style={styles.calcPreviewValue}>
                    {computedPack.totalQty} {selectedProduct?.unit}
                  </Text>
                </View>
                <View style={styles.calcPreviewRow}>
                  <Text style={styles.calcPreviewLabel}>Cost / Unit:</Text>
                  <Text style={styles.calcPreviewValue}>
                    ₱{computedPack.unitCost.toFixed(2)}
                  </Text>
                </View>
              </View>
            )}

            <View style={styles.calcActions}>
              <TouchableOpacity
                style={styles.calcCancelBtn}
                onPress={() => setPackCalculatorVisible(false)}
              >
                <Text style={styles.calcCancelBtnText}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={[
                  styles.calcApplyBtn,
                  computedPack.totalQty <= 0 && { opacity: 0.5 },
                ]}
                disabled={computedPack.totalQty <= 0}
                onPress={handleApplyPackCalculator}
              >
                <Text style={styles.calcApplyBtnText}>Apply</Text>
              </TouchableOpacity>
            </View>
          </View>
        </KeyboardAvoidingView>
      </Modal>
    </View>
  );
}

const createStyles = (colors: ThemeColors, insets: any) =>
  StyleSheet.create({
    container: {
      flex: 1,
      backgroundColor: colors.background,
    },
    header: {
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'space-between',
      paddingHorizontal: 16,
      paddingTop: Math.max(insets.top, 16) + 4,
      paddingBottom: 12,
      backgroundColor: colors.surface,
      borderBottomWidth: 1,
      borderBottomColor: colors.border,
    },
    backBtn: {
      padding: 6,
    },
    headerTitle: {
      fontSize: 17,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    scrollContent: {
      padding: 16,
    },
    card: {
      backgroundColor: colors.surface,
      borderRadius: 12,
      borderWidth: 1,
      borderColor: colors.border,
      padding: 16,
    },
    cardHeaderTitle: {
      fontSize: 12,
      fontWeight: '700',
      color: colors.textSecondary,
      letterSpacing: 1.2,
      marginBottom: 14,
    },
    label: {
      fontSize: 13,
      fontWeight: '600',
      color: colors.textSecondary,
      marginBottom: 6,
    },
    input: {
      backgroundColor: colors.surfaceAlt,
      borderWidth: 1,
      borderColor: colors.border,
      borderRadius: 10,
      paddingHorizontal: 14,
      paddingVertical: 12,
      fontSize: 15,
      color: colors.textPrimary,
    },
    pickerBtn: {
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'space-between',
      backgroundColor: colors.surfaceAlt,
      borderWidth: 1,
      borderColor: colors.border,
      borderRadius: 10,
      paddingHorizontal: 14,
      paddingVertical: 12,
    },
    pickerPlaceholder: {
      fontSize: 15,
      color: '#9ca3af',
    },
    pickerSelectedName: {
      fontSize: 15,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    pickerSelectedMeta: {
      fontSize: 12,
      color: colors.textSecondary,
      marginTop: 2,
    },
    packSplitterBtn: {
      flexDirection: 'row',
      alignItems: 'center',
      alignSelf: 'flex-start',
      gap: 6,
      backgroundColor: colors.surfaceAlt,
      borderWidth: 1,
      borderColor: colors.primary,
      borderRadius: 8,
      paddingHorizontal: 10,
      paddingVertical: 6,
      marginTop: 8,
      marginBottom: 6,
    },
    packSplitterBtnText: {
      fontSize: 12,
      fontWeight: '700',
      color: colors.primary,
    },
    twoColRow: {
      flexDirection: 'row',
      gap: 12,
      marginTop: 10,
    },
    draftSubtotalRow: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      marginTop: 12,
      paddingTop: 8,
      borderTopWidth: 1,
      borderTopColor: colors.borderLight,
    },
    draftSubtotalLabel: {
      fontSize: 13,
      fontWeight: '600',
      color: colors.textSecondary,
    },
    draftSubtotalValue: {
      fontSize: 16,
      fontWeight: '800',
      color: colors.primary,
    },
    addToListBtn: {
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'center',
      gap: 8,
      backgroundColor: colors.surfaceAlt,
      borderWidth: 1.5,
      borderColor: colors.primary,
      borderRadius: 10,
      paddingVertical: 12,
      marginTop: 14,
    },
    addToListBtnText: {
      fontSize: 15,
      fontWeight: '700',
      color: colors.primary,
    },
    cartItemRow: {
      flexDirection: 'row',
      alignItems: 'center',
      paddingVertical: 10,
      borderBottomWidth: 1,
      borderBottomColor: colors.borderLight,
    },
    cartItemName: {
      fontSize: 14,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    cartItemMeta: {
      fontSize: 12,
      color: colors.textSecondary,
      marginTop: 2,
    },
    cartItemStockPreview: {
      fontSize: 11,
      fontWeight: '600',
      color: colors.primary,
      marginTop: 2,
    },
    cartItemSubtotal: {
      fontSize: 14,
      fontWeight: '800',
      color: colors.textPrimary,
    },
    removeCartBtn: {
      padding: 6,
    },
    itemsSubtotalRow: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      paddingTop: 12,
      marginTop: 4,
    },
    itemsSubtotalLabel: {
      fontSize: 14,
      fontWeight: '700',
      color: colors.textSecondary,
    },
    itemsSubtotalValue: {
      fontSize: 16,
      fontWeight: '800',
      color: colors.primary,
    },
    grandTotalCard: {
      backgroundColor: colors.surfaceAlt,
      borderRadius: 10,
      borderWidth: 1,
      borderColor: colors.border,
      padding: 14,
      marginTop: 16,
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
    },
    grandTotalLabel: {
      fontSize: 15,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    grandTotalValue: {
      fontSize: 20,
      fontWeight: '800',
      color: colors.primary,
    },
    saveBtn: {
      backgroundColor: colors.primary,
      borderRadius: 12,
      paddingVertical: 16,
      alignItems: 'center',
      marginTop: 20,
    },
    saveBtnDisabled: {
      opacity: 0.5,
    },
    saveBtnText: {
      color: '#FFFFFF',
      fontSize: 16,
      fontWeight: '700',
    },
    modalContainer: {
      flex: 1,
      backgroundColor: colors.background,
    },
    modalHeader: {
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'space-between',
      paddingHorizontal: 16,
      paddingVertical: 14,
      borderBottomWidth: 1,
      borderBottomColor: colors.border,
    },
    modalTitle: {
      fontSize: 17,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    modalCloseText: {
      fontSize: 15,
      fontWeight: '600',
      color: colors.primary,
    },
    searchBar: {
      flexDirection: 'row',
      alignItems: 'center',
      backgroundColor: colors.surface,
      borderRadius: 10,
      borderWidth: 1,
      borderColor: colors.border,
      margin: 16,
      paddingHorizontal: 12,
      paddingVertical: 10,
      gap: 8,
    },
    searchInput: {
      flex: 1,
      fontSize: 15,
      color: colors.textPrimary,
    },
    productOptionRow: {
      flexDirection: 'row',
      alignItems: 'center',
      backgroundColor: colors.surface,
      borderRadius: 10,
      borderWidth: 1,
      borderColor: colors.border,
      padding: 14,
      marginBottom: 8,
    },
    productOptionName: {
      fontSize: 15,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    productOptionMeta: {
      fontSize: 12,
      color: colors.textSecondary,
      marginTop: 2,
    },
    productOptionPrice: {
      fontSize: 15,
      fontWeight: '800',
      color: colors.primary,
    },
    centerLoading: {
      paddingTop: 60,
      alignItems: 'center',
    },
    emptyContainer: {
      paddingTop: 60,
      alignItems: 'center',
      gap: 10,
    },
    emptyText: {
      fontSize: 14,
      color: colors.textSecondary,
    },
    calcModalOverlay: {
      flex: 1,
      backgroundColor: 'rgba(0,0,0,0.5)',
      justifyContent: 'center',
      alignItems: 'center',
      padding: 20,
    },
    calcModalCard: {
      width: '100%',
      maxWidth: 400,
      backgroundColor: colors.surface,
      borderRadius: 16,
      borderWidth: 1,
      borderColor: colors.border,
      padding: 20,
    },
    calcModalTitle: {
      fontSize: 18,
      fontWeight: '800',
      color: colors.textPrimary,
      marginBottom: 4,
    },
    calcModalSubtitle: {
      fontSize: 13,
      color: colors.textSecondary,
      lineHeight: 18,
      marginBottom: 14,
    },
    calcPreviewBox: {
      backgroundColor: colors.surfaceAlt,
      borderRadius: 10,
      borderWidth: 1,
      borderColor: colors.border,
      padding: 12,
      marginTop: 14,
    },
    calcPreviewHeader: {
      fontSize: 12,
      fontWeight: '700',
      color: colors.textSecondary,
      marginBottom: 6,
    },
    calcPreviewRow: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      marginTop: 4,
    },
    calcPreviewLabel: {
      fontSize: 13,
      color: colors.textSecondary,
    },
    calcPreviewValue: {
      fontSize: 14,
      fontWeight: '800',
      color: colors.primary,
    },
    calcActions: {
      flexDirection: 'row',
      justifyContent: 'flex-end',
      gap: 12,
      marginTop: 18,
    },
    calcCancelBtn: {
      paddingVertical: 10,
      paddingHorizontal: 16,
      borderRadius: 8,
      backgroundColor: colors.surfaceAlt,
    },
    calcCancelBtnText: {
      fontSize: 14,
      fontWeight: '600',
      color: colors.textSecondary,
    },
    calcApplyBtn: {
      paddingVertical: 10,
      paddingHorizontal: 16,
      borderRadius: 8,
      backgroundColor: colors.primary,
    },
    calcApplyBtnText: {
      fontSize: 14,
      fontWeight: '600',
      color: '#FFFFFF',
    },
  });
