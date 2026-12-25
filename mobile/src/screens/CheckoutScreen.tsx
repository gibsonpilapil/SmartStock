import React, { useState, useMemo, useEffect, useRef } from 'react';
import {
  View,
  Text,
  StyleSheet,
  TouchableOpacity,
  TextInput,
  ScrollView,
  ActivityIndicator,
  Alert,
  Modal,
  FlatList,
  Platform,
  KeyboardAvoidingView,
} from 'react-native';
import { useNavigation, useRoute, RouteProp } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { RootStackParamList } from '../types/navigation';
import { POSService, Sale } from '../services/pos';
import { MemberService, MemberProfile } from '../services/member';
import { formatNumber, formatTime, useDebounce } from '../utils/helpers';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { AppIcon } from '../components/ui/AppIcon';
import { useToast } from '../components/ui/Toast';
import { AuthService } from '../services/auth';
import { User } from '../types/user';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useKeyboardHeight } from '../hooks/useKeyboardHeight';
import * as Haptics from 'expo-haptics';
import * as Print from 'expo-print';
import { ReceiptModal, generateReceiptHtml } from '../components/ReceiptModal';

type CheckoutScreenNavigationProp = NativeStackNavigationProp<RootStackParamList, 'Checkout'>;
type CheckoutScreenRouteProp = RouteProp<RootStackParamList, 'Checkout'>;

export interface CheckoutCartItem {
  product: {
    id: number;
    name: string;
    unit_price: number;
    unit?: string;
    quantity: number;
    barcode?: string | null;
  };
  quantity: number;
}

const CheckoutScreen: React.FC = () => {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const styles = createStyles(colors, insets);
  const navigation = useNavigation<CheckoutScreenNavigationProp>();
  const route = useRoute<CheckoutScreenRouteProp>();
  const toast = useToast();
  const { keyboardHeight } = useKeyboardHeight();
  const checkoutScrollRef = useRef<ScrollView>(null);
  const inputPositions = useRef<Record<string, number>>({});

  const scrollToInput = (key: string) => {
    setTimeout(() => {
      const y = inputPositions.current[key];
      if (y !== undefined && checkoutScrollRef.current) {
        checkoutScrollRef.current.scrollTo({ y: Math.max(0, y - 60), animated: true });
      }
    }, 150);
  };
  const [currentStaffUser, setCurrentStaffUser] = useState<User | null>(null);

  useEffect(() => {
    AuthService.getCurrentUser().then(setCurrentStaffUser);
  }, []);

  const [cart, setCart] = useState<CheckoutCartItem[]>(route.params?.cart || []);
  const [editingQty, setEditingQty] = useState<Record<number, string>>({});

  useEffect(() => {
    if (route.params?.cart) {
      setCart(route.params.cart);
    }
  }, [route.params?.cart]);

  const handleQuantityTextChange = (productId: number, text: string) => {
    const cleaned = text.replace(/[^0-9]/g, '');
    setEditingQty((prev) => ({ ...prev, [productId]: cleaned }));
    if (cleaned !== '') {
      const num = parseInt(cleaned, 10);
      if (num > 0) {
        setCart((prev) =>
          prev.map((item) => {
            if (item.product.id === productId) {
              const maxStock =
                typeof item.product.quantity === 'number' && item.product.quantity > 0
                  ? item.product.quantity
                  : 999;
              if (num > maxStock) {
                toast.show(`Max stock reached (${maxStock} available)`, 'error');
                try {
                  Haptics.notificationAsync(Haptics.NotificationFeedbackType.Warning);
                } catch {}
                return { ...item, quantity: maxStock };
              }
              return { ...item, quantity: num };
            }
            return item;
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
          prev.map((item) => (item.product.id === productId ? { ...item, quantity: 1 } : item))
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
        .map((item) => {
          if (item.product.id === productId) {
            const newQty = item.quantity + delta;
            const maxStock =
              typeof item.product.quantity === 'number' && item.product.quantity > 0
                ? item.product.quantity
                : 999;
            if (delta > 0 && newQty > maxStock) {
              toast.show(`Max stock reached (${maxStock} available)`, 'error');
              try {
                Haptics.notificationAsync(Haptics.NotificationFeedbackType.Warning);
              } catch {}
              return item;
            }
            if (newQty <= 0) {
              try {
                Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Light);
              } catch {}
              return null;
            }
            try {
              Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Light);
            } catch {}
            return { ...item, quantity: newQty };
          }
          return item;
        })
        .filter(Boolean) as CheckoutCartItem[]
    );
  };

  const removeFromCart = (productId: number) => {
    try {
      Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Medium);
    } catch {}
    setEditingQty((prev) => {
      const next = { ...prev };
      delete next[productId];
      return next;
    });
    setCart((prev) => prev.filter((item) => item.product.id !== productId));
  };

  const handleClearCart = () => {
    Alert.alert(
      'Clear Cart',
      'Are you sure you want to remove all items from this order?',
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Clear All',
          style: 'destructive',
          onPress: () => {
            setEditingQty({});
            setCart([]);
            try {
              Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Medium);
            } catch {}
            toast.show('Cart cleared', 'info');
          },
        },
      ]
    );
  };

  const handleBack = () => {
    navigation.navigate('POS', {
      updatedCart: cart.map((it) => ({
        product: it.product,
        quantity: it.quantity,
      })),
    } as any);
  };

  // Form states
  const [paymentMethod, setPaymentMethod] = useState<'cash' | 'gcash' | 'maya' | 'card'>('cash');
  const [paymentReference, setPaymentReference] = useState<string>('');
  const [discountType, setDiscountType] = useState<'none' | 'senior_pwd' | '5_pct' | '10_pct'>('none');
  const [seniorId, setSeniorId] = useState<string>('');
  const [customerName, setCustomerName] = useState<string>('');
  const [amountTendered, setAmountTendered] = useState<string>('');
  const [notes, setNotes] = useState<string>('');

  // Member toggle & selection
  const [isMember, setIsMember] = useState<boolean>(false);
  const [selectedMember, setSelectedMember] = useState<MemberProfile | null>(null);
  const [memberSearch, setMemberSearch] = useState<string>('');
  const [memberList, setMemberList] = useState<MemberProfile[]>([]);
  const [memberPickerOpen, setMemberPickerOpen] = useState<boolean>(false);
  const [loadingMembers, setLoadingMembers] = useState<boolean>(false);

  // Submission & receipt states
  const [isCheckingOut, setIsCheckingOut] = useState<boolean>(false);
  const [completedSale, setCompletedSale] = useState<Sale | null>(null);
  const [receiptModalOpen, setReceiptModalOpen] = useState<boolean>(false);
  const [showFullReceipt, setShowFullReceipt] = useState<boolean>(false);
  const [isDirectPrinting, setIsDirectPrinting] = useState<boolean>(false);

  // Math totals
  const subtotal = useMemo(() => {
    return cart.reduce((sum, item) => sum + item.product.unit_price * item.quantity, 0);
  }, [cart]);

  const discountAmount = useMemo(() => {
    if (discountType === 'senior_pwd') return subtotal * 0.2;
    if (discountType === '5_pct') return subtotal * 0.05;
    if (discountType === '10_pct') return subtotal * 0.1;
    return 0;
  }, [subtotal, discountType]);

  const rawTotal = Math.max(0, subtotal - discountAmount);

  // Store credit deduction if member has credit
  const memberCreditAvailable = isMember && selectedMember ? Number(selectedMember.credit_balance || 0) : 0;
  const creditUsed = Math.min(memberCreditAvailable, rawTotal);
  const grandTotal = Math.max(0, rawTotal - creditUsed);

  // Expected points to earn (1 point per ₱1 spent on payable total)
  const expectedPoints = isMember && selectedMember ? Math.floor(grandTotal) : 0;

  const parsedTendered = parseFloat(amountTendered) || 0;
  const changeDue = Math.max(0, parsedTendered - grandTotal);

  // Debounced member search
  const debouncedMemberSearch = useDebounce(memberSearch, 300);

  useEffect(() => {
    if (memberPickerOpen) {
      loadMembers(debouncedMemberSearch);
    }
  }, [debouncedMemberSearch, memberPickerOpen]);

  // Pre-fill amount tendered for non-cash payment methods only
  useEffect(() => {
    if (paymentMethod !== 'cash') {
      setAmountTendered(grandTotal.toString());
    } else {
      setAmountTendered('');
    }
  }, [grandTotal, paymentMethod]);

  const loadMembers = async (search?: string) => {
    setLoadingMembers(true);
    try {
      const data = await MemberService.getMembers(search);
      const list = Array.isArray(data) ? data : [];
      // Defense-in-depth: Exclude the logged-in staff/cashier account from customer selection
      const filtered = currentStaffUser
        ? list.filter((m) => m.user_id !== currentStaffUser.id && m.name.toLowerCase() !== currentStaffUser.name?.toLowerCase())
        : list;
      setMemberList(filtered);
    } catch {
      setMemberList([]);
    } finally {
      setLoadingMembers(false);
    }
  };

  const handleCheckout = async () => {
    if (cart.length === 0) {
      toast.show('Cart is empty', 'error');
      return;
    }

    // Senior/PWD: name AND ID are both required for the statutory
    // discount (the server enforces this too). The name is the selected
    // member's, or the typed customer name for walk-ins.
    if (discountType === 'senior_pwd') {
      const effectiveName = isMember && selectedMember ? selectedMember.name : customerName.trim();
      if (!effectiveName) {
        toast.show('Please enter the Senior/PWD customer name', 'error');
        return;
      }
      if (!seniorId.trim()) {
        toast.show('Please enter Senior/PWD ID #', 'error');
        return;
      }
    }

    // Refresh the member's balances before the money checks: the picker
    // snapshot can be minutes old and another terminal may have moved
    // the credit since. The server recomputes credit itself at
    // checkout, but the tendered-amount check below must run against
    // current figures or the cashier collects the wrong cash amount.
    // Best-effort: on failure we proceed with the snapshot.
    let effectiveGrandTotal = grandTotal;
    if (isMember && selectedMember) {
      try {
        const fresh = selectedMember.slp_id
          ? await MemberService.lookup(selectedMember.slp_id)
          : (await MemberService.getMembers(selectedMember.name)).find((m) => m.id === selectedMember.id);
        if (fresh) {
          setSelectedMember(fresh);
          const freshCredit = Math.min(Number(fresh.credit_balance || 0), rawTotal);
          effectiveGrandTotal = Math.max(0, rawTotal - freshCredit);
        }
      } catch {}
    }

    if (paymentMethod === 'cash' && parsedTendered < effectiveGrandTotal) {
      toast.show(`Amount tendered (₱${formatNumber(parsedTendered)}) is less than total (₱${formatNumber(effectiveGrandTotal)})`, 'error');
      return;
    }

    if (['gcash', 'maya', 'card'].includes(paymentMethod) && !paymentReference.trim()) {
      toast.show(`Please enter ${paymentMethod.toUpperCase()} reference #`, 'error');
      return;
    }

    if (isMember && !selectedMember) {
      toast.show('Please select a member or toggle Member off', 'error');
      return;
    }

    setIsCheckingOut(true);
    try {
      const payload = {
        items: cart.map((i) => ({
          product_id: i.product.id,
          quantity: i.quantity,
        })),
        payment_method: paymentMethod,
        payment_reference: paymentReference.trim() || undefined,
        discount_type: (discountType === '5_pct' || discountType === '10_pct')
          ? 'percentage' as const
          : discountType,
        discount_rate:
          discountType === 'senior_pwd' ? 20 : discountType === '5_pct' ? 5 : discountType === '10_pct' ? 10 : 0,
        customer_name: isMember && selectedMember ? selectedMember.name : (customerName.trim() || undefined),
        customer_id_no: discountType === 'senior_pwd' ? seniorId.trim() : (selectedMember?.slp_id || undefined),
        amount_tendered: paymentMethod === 'cash' ? parsedTendered : effectiveGrandTotal,
        notes: notes.trim() || undefined,
        member_id: isMember && selectedMember ? selectedMember.id : null,
      };

      const sale = await POSService.checkout(payload);

      try {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
      } catch {}

      setCompletedSale(sale);
      setReceiptModalOpen(true);
      toast.show(`Sale #${sale.invoice_no} completed!`, 'success');
    } catch (error: any) {
      toast.show(error.message || 'Checkout failed', 'error');
      try {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error);
      } catch {}
    } finally {
      setIsCheckingOut(false);
    }
  };

  const handleOpenReceipt = () => {
    setReceiptModalOpen(false);
    setShowFullReceipt(true);
  };

  const handleCloseFullReceipt = () => {
    setShowFullReceipt(false);
    setReceiptModalOpen(true);
  };

  const handleDirectPrint = async () => {
    if (!completedSale || isDirectPrinting) return;
    setIsDirectPrinting(true);
    try {
      const html = generateReceiptHtml(completedSale);
      await Print.printAsync({ html });
    } catch (error) {
      console.error('Direct print error:', error);
      toast.show('Failed to print receipt', 'error');
    } finally {
      setIsDirectPrinting(false);
    }
  };

  const handleFinishAndReturn = () => {
    setReceiptModalOpen(false);
    setShowFullReceipt(false);
    navigation.navigate('POS', { clearCart: true } as any);
  };

  return (
    <View style={styles.container}>
      {/* Top Header */}
      <View style={styles.header}>
        <TouchableOpacity style={styles.backBtn} onPress={handleBack}>
          <AppIcon name="arrow-back" size={22} color={colors.textPrimary} />
        </TouchableOpacity>
        <Text style={styles.headerTitle}>POS Checkout</Text>
        <View style={{ width: 40 }} />
      </View>

      <KeyboardAvoidingView
        style={{ flex: 1 }}
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
      >
        <ScrollView
          ref={checkoutScrollRef}
          showsVerticalScrollIndicator={false}
          contentContainerStyle={[
            styles.scrollContent,
            { paddingBottom: Math.max(insets.bottom, 16) + 40 + (Platform.OS === 'android' ? keyboardHeight : 0) }
          ]}
          keyboardShouldPersistTaps="handled"
        >
        {/* Order Summary Card */}
        <View style={styles.card}>
          <View style={styles.rowBetween}>
            <Text style={styles.sectionTitle}>Cart Items ({cart.length})</Text>
            {cart.length > 0 && (
              <TouchableOpacity
                style={styles.clearCartBtn}
                onPress={handleClearCart}
                activeOpacity={0.7}
              >
                <AppIcon name="trash-outline" size={14} color={colors.danger} />
                <Text style={styles.clearCartText}>Clear</Text>
              </TouchableOpacity>
            )}
          </View>

          {cart.length === 0 ? (
            <View style={styles.emptyCartBox}>
              <AppIcon name="cart-outline" size={38} color={colors.textPlaceholder} />
              <Text style={styles.emptyCartTitle}>Cart is empty</Text>
              <Text style={styles.emptyCartSub}>All items have been removed from this sale.</Text>
              <TouchableOpacity
                style={styles.returnPosBtn}
                onPress={handleBack}
                activeOpacity={0.8}
              >
                <AppIcon name="arrow-back" size={16} color="#FFFFFF" />
                <Text style={styles.returnPosBtnText}>Return to POS Register</Text>
              </TouchableOpacity>
            </View>
          ) : (
            cart.map((item, idx) => (
              <View key={item.product.id || idx} style={styles.cartRow}>
                <View style={styles.cartItemInfo}>
                  <Text style={styles.productName} numberOfLines={1}>{item.product.name}</Text>
                  <Text style={styles.productSub}>
                    ₱{formatNumber(item.product.unit_price)} / {item.product.unit || 'pc'}
                  </Text>
                </View>

                {/* Quantity Stepper (- QTY +) */}
                <View style={styles.cartItemSteppers}>
                  <TouchableOpacity
                    style={styles.stepBtn}
                    onPress={() => updateQuantity(item.product.id, -1)}
                    activeOpacity={0.7}
                  >
                    <Text style={styles.stepBtnText}>-</Text>
                  </TouchableOpacity>
                  <TextInput
                    style={styles.stepQtyInput}
                    value={editingQty[item.product.id] !== undefined ? editingQty[item.product.id] : String(item.quantity)}
                    onChangeText={(text) => handleQuantityTextChange(item.product.id, text)}
                    onBlur={() => handleQuantityBlur(item.product.id)}
                    keyboardType="number-pad"
                    selectTextOnFocus
                    maxLength={4}
                  />
                  <TouchableOpacity
                    style={styles.stepBtn}
                    onPress={() => updateQuantity(item.product.id, 1)}
                    activeOpacity={0.7}
                  >
                    <Text style={styles.stepBtnText}>+</Text>
                  </TouchableOpacity>
                </View>

                {/* Item Subtotal */}
                <Text style={styles.cartItemSubtotal}>
                  ₱{formatNumber(item.product.unit_price * item.quantity)}
                </Text>

                {/* Delete Item */}
                <TouchableOpacity
                  style={styles.itemDeleteBtn}
                  onPress={() => removeFromCart(item.product.id)}
                  hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}
                >
                  <AppIcon name="close-circle-outline" size={20} color={colors.textPlaceholder} />
                </TouchableOpacity>
              </View>
            ))
          )}
        </View>

        {/* Member Loyalty Section */}
        <View style={styles.card}>
          <View style={styles.rowBetween}>
            <View>
              <Text style={styles.sectionTitle}>SLP Member Loyalty</Text>
              <Text style={styles.sectionSub}>Apply customer store credit & award points</Text>
            </View>
            <TouchableOpacity
              style={[styles.toggleBtn, isMember && styles.toggleBtnActive]}
              onPress={() => {
                const next = !isMember;
                setIsMember(next);
                if (!next) setSelectedMember(null);
              }}
              activeOpacity={0.8}
            >
              <Text style={[styles.toggleBtnText, isMember && styles.toggleBtnTextActive]}>
                {isMember ? 'Member' : 'Non-Member'}
              </Text>
            </TouchableOpacity>
          </View>

          {isMember && (
            <View style={styles.memberBox}>
              {selectedMember ? (
                <View style={styles.selectedMemberCard}>
                  <View style={{ flex: 1 }}>
                    <View style={styles.memberBadgeRow}>
                      <Text style={styles.selectedMemberName}>{selectedMember.name}</Text>
                      <View style={styles.pointsBadge}>
                        <AppIcon name="ribbon-outline" size={12} color="#854d0e" style={{ marginRight: 3 }} />
                        <Text style={styles.pointsBadgeText}>{selectedMember.points_balance} pts</Text>
                      </View>
                    </View>
                    <Text style={styles.selectedMemberMeta}>
                      SLP ID: {selectedMember.slp_id || 'N/A'} • Available Credit: ₱{formatNumber(selectedMember.credit_balance)}
                    </Text>
                    {creditUsed > 0 && (
                      <View style={{ flexDirection: 'row', alignItems: 'center', marginTop: 4 }}>
                        <AppIcon name="checkmark-circle-outline" size={13} color={colors.primary} style={{ marginRight: 4 }} />
                        <Text style={styles.creditAppliedNote}>
                          ₱{formatNumber(creditUsed)} store credit will be deducted (estimate)
                        </Text>
                      </View>
                    )}
                    {expectedPoints > 0 && (
                      <Text style={styles.pointsEarnedNote}>
                        + {expectedPoints} pts will be awarded on checkout (estimate)
                      </Text>
                    )}
                  </View>
                  <TouchableOpacity
                    style={styles.changeMemberBtn}
                    onPress={() => setMemberPickerOpen(true)}
                  >
                    <Text style={styles.changeMemberText}>Change</Text>
                  </TouchableOpacity>
                </View>
              ) : (
                <TouchableOpacity
                  style={styles.selectMemberBtn}
                  onPress={() => setMemberPickerOpen(true)}
                >
                  <AppIcon name="person-add-outline" size={20} color={colors.primary} />
                  <Text style={styles.selectMemberBtnText}>Select Registered Member</Text>
                </TouchableOpacity>
              )}
            </View>
          )}
        </View>

        {/* Discounts */}
        <View style={styles.card}>
          <Text style={styles.sectionTitle}>Apply Discount</Text>
          <View style={styles.discountRow}>
            <TouchableOpacity
              style={[styles.discBtn, discountType === 'none' && styles.discBtnActive]}
              onPress={() => setDiscountType('none')}
            >
              <Text style={[styles.discBtnText, discountType === 'none' && styles.discBtnTextActive]}>None</Text>
            </TouchableOpacity>
            <TouchableOpacity
              style={[styles.discBtn, discountType === 'senior_pwd' && styles.discBtnActive]}
              onPress={() => setDiscountType('senior_pwd')}
            >
              <Text style={[styles.discBtnText, discountType === 'senior_pwd' && styles.discBtnTextActive]}>Senior/PWD (20%)</Text>
            </TouchableOpacity>
            <TouchableOpacity
              style={[styles.discBtn, discountType === '5_pct' && styles.discBtnActive]}
              onPress={() => setDiscountType('5_pct')}
            >
              <Text style={[styles.discBtnText, discountType === '5_pct' && styles.discBtnTextActive]}>5% Off</Text>
            </TouchableOpacity>
            <TouchableOpacity
              style={[styles.discBtn, discountType === '10_pct' && styles.discBtnActive]}
              onPress={() => setDiscountType('10_pct')}
            >
              <Text style={[styles.discBtnText, discountType === '10_pct' && styles.discBtnTextActive]}>10% Off</Text>
            </TouchableOpacity>
          </View>

          {discountType === 'senior_pwd' && (
            <TextInput
              style={styles.input}
              placeholder="Senior / PWD ID Number *"
              placeholderTextColor="#9ca3af"
              value={seniorId}
              onChangeText={setSeniorId}
            />
          )}
        </View>

        {/* Payment Method */}
        <View style={styles.card}>
          <Text style={styles.sectionTitle}>Payment Method</Text>
          <View style={styles.paymentMethodsGrid}>
            {(['cash', 'gcash', 'maya', 'card'] as const).map((m) => (
              <TouchableOpacity
                key={m}
                style={[styles.payMethodBtn, paymentMethod === m && styles.payMethodBtnActive]}
                onPress={() => setPaymentMethod(m)}
              >
                <AppIcon
                  name={m === 'cash' ? 'cash-outline' : m === 'gcash' ? 'phone-portrait-outline' : m === 'maya' ? 'wallet-outline' : 'card-outline'}
                  size={20}
                  color={paymentMethod === m ? '#FFFFFF' : colors.textPrimary}
                />
                <Text style={[styles.payMethodText, paymentMethod === m && styles.payMethodTextActive]}>
                  {m.toUpperCase()}
                </Text>
              </TouchableOpacity>
            ))}
          </View>

          {paymentMethod === 'cash' ? (
            <View style={styles.cashTenderedBox} onLayout={(e) => { inputPositions.current['tendered'] = e.nativeEvent.layout.y; }}>
              <Text style={styles.label}>Amount Tendered (₱)</Text>
              <TextInput
                style={styles.tenderedInput}
                placeholder="0.00"
                placeholderTextColor="#9ca3af"
                keyboardType="decimal-pad"
                value={amountTendered}
                onFocus={() => scrollToInput('tendered')}
                onChangeText={setAmountTendered}
              />
              <View style={styles.quickDenomRow}>
                {[50, 100, 200, 500, 1000].map((d) => (
                  <TouchableOpacity
                    key={d}
                    style={styles.denomBtn}
                    onPress={() => setAmountTendered(d.toString())}
                  >
                    <Text style={styles.denomText}>₱{d}</Text>
                  </TouchableOpacity>
                ))}
              </View>
              <View style={styles.changeDueRow}>
                <Text style={styles.changeDueLabel}>Change Due:</Text>
                <Text style={[styles.changeDueValue, { color: changeDue < 0 ? colors.danger : colors.primary }]}>
                  ₱{formatNumber(changeDue)}
                </Text>
              </View>
            </View>
          ) : (
            <View style={styles.inputGroup} onLayout={(e) => { inputPositions.current['reference'] = e.nativeEvent.layout.y; }}>
              <Text style={styles.label}>{paymentMethod.toUpperCase()} Reference / Trace # *</Text>
              <TextInput
                style={styles.input}
                placeholder="e.g. 1029384756"
                placeholderTextColor="#9ca3af"
                value={paymentReference}
                onFocus={() => scrollToInput('reference')}
                onChangeText={setPaymentReference}
              />
            </View>
          )}

          {!isMember && (
            <View style={styles.inputGroup} onLayout={(e) => { inputPositions.current['customer'] = e.nativeEvent.layout.y; }}>
              <Text style={styles.label}>Customer Name (Optional)</Text>
              <TextInput
                style={styles.input}
                placeholder="Walk-in customer"
                placeholderTextColor="#9ca3af"
                value={customerName}
                onFocus={() => scrollToInput('customer')}
                onChangeText={setCustomerName}
              />
            </View>
          )}
        </View>

        {/* Payment Summary */}
        <View style={styles.summaryCard}>
          <View style={styles.summaryRow}>
            <Text style={styles.summaryLabel}>Subtotal</Text>
            <Text style={styles.summaryValue}>₱{formatNumber(subtotal)}</Text>
          </View>
          {discountAmount > 0 && (
            <View style={styles.summaryRow}>
              <Text style={styles.summaryLabel}>Discount</Text>
              <Text style={[styles.summaryValue, { color: colors.danger }]}>-₱{formatNumber(discountAmount)}</Text>
            </View>
          )}
          {creditUsed > 0 && (
            <View style={styles.summaryRow}>
              <Text style={styles.summaryLabel}>Store Credit Applied</Text>
              <Text style={[styles.summaryValue, { color: colors.primary }]}>-₱{formatNumber(creditUsed)}</Text>
            </View>
          )}
          <View style={[styles.summaryRow, styles.summaryTotalRow]}>
            <Text style={styles.summaryTotalLabel}>Final Amount Due</Text>
            <Text style={styles.summaryTotalValue}>₱{formatNumber(grandTotal)}</Text>
          </View>
        </View>

        <TouchableOpacity
          style={[styles.checkoutBtn, (isCheckingOut || cart.length === 0) && { opacity: 0.5 }]}
          onPress={handleCheckout}
          disabled={isCheckingOut || cart.length === 0}
          activeOpacity={0.85}
        >
          {isCheckingOut ? (
            <ActivityIndicator size="small" color="#FFFFFF" />
          ) : (
            <Text style={styles.checkoutBtnText}>
              {cart.length === 0 ? 'Cart is Empty' : `Complete Sale (₱${formatNumber(grandTotal)})`}
            </Text>
          )}
        </TouchableOpacity>
      </ScrollView>
      </KeyboardAvoidingView>

      {/* Member Selection Modal */}
      <Modal
        visible={memberPickerOpen}
        animationType="slide"
        presentationStyle="pageSheet"
        statusBarTranslucent={true}
        onRequestClose={() => setMemberPickerOpen(false)}
      >
        <View style={styles.modalContainer}>
          <View style={styles.modalHeader}>
            <TouchableOpacity onPress={() => setMemberPickerOpen(false)}>
              <AppIcon name="close" size={22} color={colors.textSecondary} />
            </TouchableOpacity>
            <Text style={styles.modalTitle}>Select SLP Member</Text>
            <View style={{ width: 32 }} />
          </View>

          <View style={styles.modalSearchBox}>
            <AppIcon name="search-outline" size={16} color={colors.textMuted} style={{ marginRight: 8 }} />
            <TextInput
              style={styles.modalSearchInput}
              placeholder="Search member name, SLP ID, barcode..."
              placeholderTextColor="#9ca3af"
              value={memberSearch}
              onChangeText={setMemberSearch}
            />
          </View>

          {loadingMembers ? (
            <View style={{ padding: 40, alignItems: 'center' }}>
              <ActivityIndicator size="large" color={colors.primary} />
            </View>
          ) : (
            <FlatList
              data={memberList}
              keyExtractor={(item) => item.id.toString()}
              contentContainerStyle={{ padding: 16 }}
              keyboardShouldPersistTaps="handled"
              renderItem={({ item }) => (
                <TouchableOpacity
                  style={styles.memberListItem}
                  onPress={() => {
                    setSelectedMember(item);
                    setMemberPickerOpen(false);
                    toast.show(`Selected: ${item.name}`, 'success');
                  }}
                >
                  <View style={{ flex: 1 }}>
                    <Text style={styles.memberListName}>{item.name}</Text>
                    <Text style={styles.memberListSub}>
                      SLP ID: {item.slp_id || 'N/A'} • {item.points_balance} pts • ₱{formatNumber(item.credit_balance)} credit
                    </Text>
                  </View>
                  <AppIcon name="chevron-forward" size={18} color={colors.textPlaceholder} />
                </TouchableOpacity>
              )}
              ListEmptyComponent={
                <View style={{ padding: 40, alignItems: 'center' }}>
                  <Text style={{ color: colors.textMuted, fontSize: 14 }}>No matching members found</Text>
                </View>
              }
            />
          )}
        </View>
      </Modal>

      {/* Digital Receipt Modal */}
      <Modal
        visible={receiptModalOpen && completedSale !== null}
        animationType="fade"
        transparent
        statusBarTranslucent={true}
        onRequestClose={handleFinishAndReturn}
      >
        <View style={styles.receiptOverlay}>
          <View style={styles.receiptCard}>
            <View style={styles.receiptHeader}>
              <AppIcon name="checkmark-circle" size={48} color={colors.success} />
              <Text style={styles.receiptSuccessText}>Payment Successful</Text>
              <Text style={styles.receiptInvoiceNo}>{completedSale?.invoice_no}</Text>
              <Text style={styles.receiptTime}>{formatTime(completedSale?.created_at || new Date().toISOString())}</Text>
            </View>

            <View style={styles.receiptDivider} />

            <View style={styles.receiptBody}>
              <View style={styles.receiptRow}>
                <Text style={styles.receiptLabel}>Total Paid</Text>
                <Text style={styles.receiptAmountLarge}>₱{formatNumber(completedSale?.total_amount || 0)}</Text>
              </View>
              <View style={styles.receiptRow}>
                <Text style={styles.receiptLabel}>Payment Method</Text>
                <Text style={styles.receiptValue}>{completedSale?.payment_method?.toUpperCase()}</Text>
              </View>
              {completedSale?.member_id && (
                <View style={styles.receiptRow}>
                  <Text style={styles.receiptLabel}>Member Points Earned</Text>
                  <Text style={[styles.receiptValue, { color: colors.primary, fontWeight: '800' }]}>
                    +{Math.floor(completedSale.total_amount)} pts
                  </Text>
                </View>
              )}
              <View style={styles.receiptRow}>
                <Text style={styles.receiptLabel}>Amount Tendered</Text>
                <Text style={styles.receiptValue}>₱{formatNumber(completedSale?.amount_tendered || 0)}</Text>
              </View>
              <View style={styles.receiptRow}>
                <Text style={styles.receiptLabel}>Change</Text>
                <Text style={styles.receiptValue}>₱{formatNumber(completedSale?.change_amount || 0)}</Text>
              </View>
            </View>

            <View style={styles.receiptActionsGroup}>
              <View style={styles.receiptActionButtonsRow}>
                <TouchableOpacity
                  style={styles.viewReceiptBtn}
                  onPress={handleOpenReceipt}
                  activeOpacity={0.8}
                >
                  <AppIcon name="document-text-outline" size={18} color="#FFFFFF" />
                  <Text style={styles.viewReceiptBtnText}>View Receipt</Text>
                </TouchableOpacity>

                <TouchableOpacity
                  style={styles.printReceiptBtn}
                  onPress={handleDirectPrint}
                  activeOpacity={0.8}
                  disabled={isDirectPrinting}
                >
                  {isDirectPrinting ? (
                    <ActivityIndicator size="small" color={colors.primary} />
                  ) : (
                    <>
                      <AppIcon name="print-outline" size={18} color={colors.primary} />
                      <Text style={styles.printReceiptBtnText}>Print</Text>
                    </>
                  )}
                </TouchableOpacity>
              </View>

              <TouchableOpacity style={styles.doneBtn} onPress={handleFinishAndReturn} activeOpacity={0.8}>
                <Text style={styles.doneBtnText}>Start New Sale</Text>
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>

      {/* Full Digital Thermal Receipt Modal */}
      <ReceiptModal
        visible={showFullReceipt}
        sale={completedSale}
        onClose={handleCloseFullReceipt}
      />
    </View>
  );
};

const createStyles = (colors: ThemeColors, insets: { top: number; bottom: number }) =>
  StyleSheet.create({
  container: { flex: 1, backgroundColor: colors.background },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: 16,
    paddingTop: Math.max(insets.top, 16) + 8,
    paddingBottom: 12,
    backgroundColor: colors.surface,
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
  },
  backBtn: { padding: 8 },
  headerTitle: { fontSize: 18, fontWeight: '800', color: colors.textPrimary },
  scrollContent: { padding: 16, paddingBottom: Math.max(insets.bottom, 16) + 32 },

  card: {
    backgroundColor: colors.surface,
    borderRadius: 14,
    padding: 16,
    borderWidth: 1,
    borderColor: colors.border,
    marginBottom: 14,
  },
  sectionTitle: { fontSize: 15, fontWeight: '800', color: colors.textPrimary },
  sectionSub: { fontSize: 12, color: colors.textMuted, marginTop: 2 },
  rowBetween: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 8 },

  cartRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingVertical: 10,
    borderBottomWidth: 1,
    borderBottomColor: colors.borderLight,
    gap: 6,
  },
  cartItemInfo: {
    flex: 1,
    minWidth: 0,
    marginRight: 6,
  },
  productName: { fontSize: 13, fontWeight: '700', color: colors.textPrimary },
  productSub: { fontSize: 11, color: colors.textMuted, marginTop: 2 },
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
    minWidth: 22,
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
    marginLeft: 6,
  },
  itemDeleteBtn: {
    padding: 4,
    marginLeft: 2,
  },
  clearCartBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    paddingVertical: 4,
    paddingHorizontal: 8,
    borderRadius: 6,
    backgroundColor: 'rgba(239, 68, 68, 0.08)',
  },
  clearCartText: {
    color: colors.danger,
    fontSize: 12,
    fontWeight: '700',
  },
  emptyCartBox: {
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 24,
  },
  emptyCartTitle: {
    fontSize: 15,
    fontWeight: '700',
    color: colors.textPrimary,
    marginTop: 8,
  },
  emptyCartSub: {
    fontSize: 12,
    color: colors.textMuted,
    marginTop: 4,
    textAlign: 'center',
    paddingHorizontal: 16,
  },
  returnPosBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    backgroundColor: colors.primary,
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderRadius: 8,
    marginTop: 14,
  },
  returnPosBtnText: {
    color: '#FFFFFF',
    fontSize: 13,
    fontWeight: '700',
  },

  toggleBtn: {
    paddingHorizontal: 14,
    paddingVertical: 8,
    borderRadius: 20,
    backgroundColor: colors.surfaceAlt,
    borderWidth: 1,
    borderColor: colors.border,
  },
  toggleBtnActive: {
    backgroundColor: colors.primary,
    borderColor: colors.primary,
  },
  toggleBtnText: { fontSize: 12, fontWeight: '700', color: colors.textMuted },
  toggleBtnTextActive: { color: '#FFFFFF' },

  memberBox: { marginTop: 14, paddingTop: 14, borderTopWidth: 1, borderTopColor: colors.borderLight },
  selectMemberBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 14,
    borderRadius: 10,
    borderWidth: 1.5,
    borderStyle: 'dashed',
    borderColor: colors.primary,
    gap: 8,
    backgroundColor: 'rgba(45, 95, 63, 0.05)',
  },
  selectMemberBtnText: { fontSize: 14, fontWeight: '700', color: colors.primary },
  selectedMemberCard: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    backgroundColor: 'rgba(45, 95, 63, 0.08)',
    borderRadius: 12,
    padding: 12,
    borderWidth: 1,
    borderColor: 'rgba(45, 95, 63, 0.25)',
  },
  memberBadgeRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  selectedMemberName: { fontSize: 15, fontWeight: '800', color: colors.textPrimary },
  pointsBadge: { backgroundColor: colors.primary, paddingHorizontal: 6, paddingVertical: 2, borderRadius: 6 },
  pointsBadgeText: { fontSize: 11, fontWeight: '800', color: '#FFFFFF' },
  selectedMemberMeta: { fontSize: 12, color: colors.textMuted, marginTop: 4 },
  creditAppliedNote: { fontSize: 12, fontWeight: '700', color: colors.primary, marginTop: 4 },
  pointsEarnedNote: { fontSize: 12, fontWeight: '700', color: '#0284c7', marginTop: 2 },
  changeMemberBtn: { paddingHorizontal: 10, paddingVertical: 6, backgroundColor: colors.surface, borderRadius: 8, borderWidth: 1, borderColor: colors.border },
  changeMemberText: { fontSize: 12, fontWeight: '700', color: colors.textPrimary },

  discountRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 10, marginBottom: 10 },
  discBtn: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 8, backgroundColor: colors.surfaceAlt, borderWidth: 1, borderColor: colors.border },
  discBtnActive: { backgroundColor: colors.primary, borderColor: colors.primary },
  discBtnText: { fontSize: 12, fontWeight: '600', color: colors.textMuted },
  discBtnTextActive: { color: '#FFFFFF', fontWeight: '700' },

  paymentMethodsGrid: { flexDirection: 'row', gap: 8, marginVertical: 12 },
  payMethodBtn: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 12,
    borderRadius: 10,
    backgroundColor: colors.surfaceAlt,
    borderWidth: 1,
    borderColor: colors.border,
    gap: 4,
  },
  payMethodBtnActive: { backgroundColor: colors.primary, borderColor: colors.primary },
  payMethodText: { fontSize: 11, fontWeight: '700', color: colors.textMuted },
  payMethodTextActive: { color: '#FFFFFF' },

  cashTenderedBox: { marginTop: 10 },
  label: { fontSize: 13, fontWeight: '700', color: colors.textSecondary, marginBottom: 6 },
  tenderedInput: {
    backgroundColor: colors.surfaceAlt,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 10,
    paddingHorizontal: 14,
    paddingVertical: 12,
    fontSize: 20,
    fontWeight: '800',
    color: colors.textPrimary,
  },
  quickDenomRow: { flexDirection: 'row', gap: 6, marginTop: 8 },
  denomBtn: { flex: 1, paddingVertical: 8, backgroundColor: colors.surfaceAlt, borderRadius: 8, alignItems: 'center', borderWidth: 1, borderColor: colors.border },
  denomText: { fontSize: 12, fontWeight: '700', color: colors.textPrimary },
  changeDueRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 12, paddingTop: 10, borderTopWidth: 1, borderTopColor: colors.borderLight },
  changeDueLabel: { fontSize: 14, fontWeight: '700', color: colors.textSecondary },
  changeDueValue: { fontSize: 18, fontWeight: '900' },

  inputGroup: { marginTop: 12 },
  input: {
    backgroundColor: colors.surfaceAlt,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 10,
    paddingHorizontal: 14,
    paddingVertical: 11,
    fontSize: 14,
    color: colors.textPrimary,
  },

  summaryCard: {
    backgroundColor: colors.surface,
    borderRadius: 14,
    padding: 16,
    borderWidth: 1,
    borderColor: colors.border,
    marginBottom: 20,
    gap: 8,
  },
  summaryRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  summaryLabel: { fontSize: 14, color: colors.textMuted },
  summaryValue: { fontSize: 14, fontWeight: '700', color: colors.textPrimary },
  summaryTotalRow: { borderTopWidth: 1, borderTopColor: colors.border, paddingTop: 10, marginTop: 4 },
  summaryTotalLabel: { fontSize: 16, fontWeight: '800', color: colors.textPrimary },
  summaryTotalValue: { fontSize: 20, fontWeight: '900', color: colors.primary },

  checkoutBtn: {
    backgroundColor: colors.primary,
    borderRadius: 14,
    paddingVertical: 16,
    alignItems: 'center',
    justifyContent: 'center',
  },
  checkoutBtnText: { color: '#FFFFFF', fontSize: 16, fontWeight: '800' },

  // Modal styles
  modalContainer: { flex: 1, backgroundColor: colors.surfaceAlt },
  modalHeader: {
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
  modalTitle: { fontSize: 17, fontWeight: '800', color: colors.textPrimary },
  modalSearchBox: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    margin: 16,
    paddingHorizontal: 12,
    borderRadius: 10,
    borderWidth: 1,
    borderColor: colors.border,
  },
  modalSearchInput: { flex: 1, paddingVertical: 10, fontSize: 14, color: colors.textPrimary },
  memberListItem: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    padding: 14,
    borderRadius: 12,
    marginBottom: 8,
    borderWidth: 1,
    borderColor: colors.border,
  },
  memberListName: { fontSize: 15, fontWeight: '700', color: colors.textPrimary },
  memberListSub: { fontSize: 12, color: colors.textMuted, marginTop: 2 },

  // Receipt Modal
  receiptOverlay: { flex: 1, backgroundColor: 'rgba(0,0,0,0.6)', justifyContent: 'center', alignItems: 'center', padding: 20 },
  receiptCard: { backgroundColor: colors.surface, borderRadius: 20, padding: 20, width: '100%', maxWidth: 400 },
  receiptHeader: { alignItems: 'center', marginBottom: 16 },
  receiptSuccessText: { fontSize: 18, fontWeight: '800', color: colors.textPrimary, marginTop: 8 },
  receiptInvoiceNo: { fontSize: 14, fontWeight: '700', color: colors.primary, marginTop: 4 },
  receiptTime: { fontSize: 12, color: colors.textMuted, marginTop: 2 },
  receiptDivider: { height: 1, backgroundColor: colors.border, marginVertical: 12 },
  receiptBody: { gap: 8, marginBottom: 20 },
  receiptRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  receiptLabel: { fontSize: 13, color: colors.textMuted },
  receiptValue: { fontSize: 13, fontWeight: '700', color: colors.textPrimary },
  receiptAmountLarge: { fontSize: 17, fontWeight: '900', color: colors.primary },
  receiptActionsGroup: { gap: 10 },
  receiptActionButtonsRow: { flexDirection: 'row', gap: 10 },
  viewReceiptBtn: {
    flex: 2,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.primary,
    paddingVertical: 13,
    borderRadius: 12,
    gap: 6,
  },
  viewReceiptBtnText: { color: '#FFFFFF', fontSize: 14, fontWeight: '800' },
  printReceiptBtn: {
    flex: 1.2,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.surfaceAlt,
    borderWidth: 1,
    borderColor: colors.border,
    paddingVertical: 13,
    borderRadius: 12,
    gap: 6,
  },
  printReceiptBtnText: { color: colors.primary, fontSize: 14, fontWeight: '700' },
  doneBtn: {
    backgroundColor: colors.surfaceAlt,
    borderWidth: 1,
    borderColor: colors.border,
    paddingVertical: 13,
    borderRadius: 12,
    alignItems: 'center',
  },
  doneBtnText: { color: colors.textPrimary, fontSize: 14, fontWeight: '700' },
});

export default CheckoutScreen;
