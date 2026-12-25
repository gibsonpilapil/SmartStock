import React, { useState, useEffect } from 'react';
import {
  View,
  Text,
  StyleSheet,
  TouchableOpacity,
  TextInput,
  Modal,
  ScrollView,
  ActivityIndicator,
  Alert,
  KeyboardAvoidingView,
  Platform,
} from 'react-native';
import { Product } from '../types/product';
import { Transaction } from '../types/dashboard';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { useToast } from '../components/ui/Toast';
import { AppIcon } from './ui/AppIcon';
import BarcodeScanner from './BarcodeScanner';
import { ProductService } from '../services/product';
import { formatNumber } from '../utils/helpers';
import * as Haptics from 'expo-haptics';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useKeyboardHeight } from '../hooks/useKeyboardHeight';

interface TransactionCRUDProps {
  visible: boolean;
  mode: 'create' | 'view';
  transaction: Transaction | null;
  products: Product[];
  onClose: () => void;
  onSave: (data: any) => void;
}

const TransactionCRUD: React.FC<TransactionCRUDProps> = ({
  visible,
  mode,
  transaction,
  products,
  onClose,
  onSave,
}) => {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const { keyboardHeight } = useKeyboardHeight();
  const toast = useToast();
  const styles = createStyles(colors, insets);
  const [loading, setLoading] = useState<boolean>(false);
  const [formData, setFormData] = useState({
    product_id: '',
    type: 'stock_out',
    quantity: '',
    notes: '',
  });
  const [showProductPicker, setShowProductPicker] = useState<boolean>(false);
  const [showScanner, setShowScanner] = useState<boolean>(false);
  const [showTypePicker, setShowTypePicker] = useState<boolean>(false);
  const [formErrors, setFormErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    if (mode === 'view' && transaction) {
      setFormData({
        product_id: transaction.product_id != null ? transaction.product_id.toString() : '',
        type: transaction.type,
        quantity: transaction.quantity != null ? transaction.quantity.toString() : '0',
        notes: transaction.notes || '',
      });
    } else if (mode === 'create') {
      resetForm();
    }
  }, [mode, transaction]);

  const resetForm = () => {
    setFormData({
      product_id: '',
      type: 'stock_out',
      quantity: '',
      notes: '',
    });
    setFormErrors({});
  };

  const validateForm = (): boolean => {
    const errors: Record<string, string> = {};
    if (!formData.product_id) errors.product_id = 'Product is required';
    if (!formData.type) errors.type = 'Type is required';
    if (!formData.quantity || parseInt(formData.quantity) <= 0) errors.quantity = 'Valid quantity is required';
    
    setFormErrors(errors);
    return Object.keys(errors).length === 0;
  };

  const handleSave = async () => {
    if (mode === 'view') return;
    if (!validateForm()) return;

    setLoading(true);
    try {
      await new Promise(resolve => setTimeout(resolve, 500));
      try {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
      } catch {}
      onSave(formData);
    } catch (error) {
      toast.show('Failed to save transaction', 'error');
    } finally {
      setLoading(false);
    }
  };

  const getSelectedProduct = () => {
    return products.find(p => p.id.toString() === formData.product_id);
  };

  const handleScan = async (barcode: string) => {
    try {
      const product = await ProductService.findByBarcode(barcode);
      setFormData({ ...formData, product_id: product.id.toString() });
      setFormErrors({});
    } catch (err: any) {
      const msg =
        err?.response?.data?.message ||
        'No product found for that barcode. Try a manual search.';
      toast.show(msg || 'Product not found', 'error');
    }
  };

  const handleManualBarcode = (barcode: string | undefined) => {
    if (barcode && barcode.trim()) handleScan(barcode.trim());
  };

  const renderViewMode = () => {
    if (!transaction) return null;

    return (
      <ScrollView showsVerticalScrollIndicator={false}>
        <View style={styles.viewContainer}>
          <View style={styles.viewHeader}>
            <View style={styles.viewIcon}>
              <AppIcon
                name={transaction.type === 'stock_in' ? 'arrow-down-circle' : 'arrow-up-circle'}
                size={26}
                color={transaction.type === 'stock_in' ? '#10b981' : '#ef4444'}
              />
            </View>
            <Text style={styles.viewTitle}>
              {transaction.type === 'stock_in' ? 'Stock In' : 'Stock Out'}
            </Text>
            <View style={[styles.typeBadge, { 
              backgroundColor: transaction.type === 'stock_in' ? '#d1fae5' : '#fee2e2' 
            }]}>
              <Text style={[styles.typeBadgeText, { 
                color: transaction.type === 'stock_in' ? '#059669' : '#dc2626' 
              }]}>
                #{transaction.id}
              </Text>
            </View>
          </View>

          <View style={styles.viewDetails}>
            <View style={styles.viewDetailRow}>
              <Text style={styles.viewDetailLabel}>Product</Text>
              <Text style={styles.viewDetailValue}>{transaction.product?.name || 'N/A'}</Text>
            </View>
            <View style={styles.viewDetailRow}>
              <Text style={styles.viewDetailLabel}>Quantity</Text>
              <Text style={[styles.viewDetailValue, { 
                color: transaction.type === 'stock_in' ? '#059669' : '#dc2626',
                fontWeight: '700' 
              }]}>
                {transaction.type === 'stock_in' ? '+' : '-'}{Math.abs(transaction.quantity)} {transaction.unit || 'pcs'}
              </Text>
            </View>
            <View style={styles.viewDetailRow}>
              <Text style={styles.viewDetailLabel}>Unit Price</Text>
              <Text style={styles.viewDetailValue}>₱{formatNumber(transaction.product?.unit_price || 0)}</Text>
            </View>
            <View style={styles.viewDetailRow}>
              <Text style={styles.viewDetailLabel}>Total Value</Text>
              <Text style={[styles.viewDetailValue, styles.totalValue]}>
                ₱{formatNumber((transaction.product?.unit_price || 0) * Math.abs(transaction.quantity))}
              </Text>
            </View>
            <View style={styles.viewDetailRow}>
              <Text style={styles.viewDetailLabel}>Processed by</Text>
              <Text style={styles.viewDetailValue}>{transaction.user?.name || 'N/A'}</Text>
            </View>
            <View style={styles.viewDetailRow}>
              <Text style={styles.viewDetailLabel}>Date & Time</Text>
              <Text style={styles.viewDetailValue}>
                {new Date(transaction.created_at).toLocaleString()}
              </Text>
            </View>
            {transaction.notes ? (
              <View style={styles.viewDetailRow}>
                <Text style={styles.viewDetailLabel}>Notes</Text>
                <Text style={styles.viewDetailValue}>{transaction.notes}</Text>
              </View>
            ) : null}
          </View>
        </View>
      </ScrollView>
    );
  };

  const renderFormMode = () => {
    const selectedProduct = getSelectedProduct();
    
    return (
      <ScrollView 
        showsVerticalScrollIndicator={false} 
        keyboardShouldPersistTaps="handled"
        contentContainerStyle={{ paddingBottom: Math.max(insets.bottom, 16) + 40 + (Platform.OS === 'android' ? keyboardHeight : 0) }}
      >
        <View style={styles.formContainer}>
          {/* Product Picker */}
          <View style={[styles.inputGroup, { zIndex: 999 }]}>
            <Text style={styles.label}>Product *</Text>
            <TouchableOpacity 
              style={[styles.pickerButton, formErrors.product_id && styles.inputError]}
              onPress={() => setShowProductPicker(!showProductPicker)}
            >
              <Text style={selectedProduct ? styles.pickerText : styles.pickerPlaceholder}>
                {selectedProduct 
                  ? `${selectedProduct.name} (${selectedProduct.quantity} ${selectedProduct.unit} available)`
                  : 'Select a product'}
              </Text>
              <Text>▼</Text>
            </TouchableOpacity>
            {formErrors.product_id && <Text style={styles.errorText}>{formErrors.product_id}</Text>}
            {showProductPicker && (
              <>
                <TouchableOpacity
                  style={styles.pickerOverlay}
                  onPress={() => setShowProductPicker(false)}
                  activeOpacity={1}
                />
                <View style={styles.pickerDropdown}>
                  <ScrollView style={{ maxHeight: 200 }} nestedScrollEnabled={true}>
                    {products.map((product) => (
                      <TouchableOpacity
                        key={product.id}
                        style={styles.pickerDropdownItem}
                        onPress={() => {
                          setFormData({...formData, product_id: product.id.toString()});
                          setShowProductPicker(false);
                        }}
                      >
                        <Text style={styles.pickerDropdownItemText}>
                          {product.name}
                        </Text>
                        <Text style={styles.pickerDropdownItemSub}>
                          {product.quantity} {product.unit} available
                        </Text>
                      </TouchableOpacity>
                    ))}
                  </ScrollView>
                </View>
              </>
            )}
          </View>

          {/* Scan button (manual-entry fallback for emulators) */}
          <View style={styles.inputGroup}>
            <Text style={styles.label}>Or Scan Barcode</Text>
            <View style={styles.scanRow}>
              <TouchableOpacity
                style={styles.scanBtn}
                onPress={() => setShowScanner(true)}
              >
                <AppIcon name="barcode-outline" size={16} color="#FFFFFF" />
                <Text style={styles.scanBtnText}>Scan Barcode</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={styles.manualScanBtn}
                onPress={() =>
                  Alert.prompt('Manual Barcode Entry', 'Enter barcode value:', handleManualBarcode)
                }
              >
                <Text style={styles.manualScanBtnText}>Type</Text>
              </TouchableOpacity>
            </View>
          </View>

          {/* Transaction Type */}
          <View style={styles.inputGroup}>
            <Text style={styles.label}>Transaction Type *</Text>
            <View style={styles.typeButtons}>
              <TouchableOpacity
                style={[
                  styles.typeBtn,
                  formData.type === 'stock_in' && styles.typeBtnActiveIn,
                ]}
                onPress={() => setFormData({...formData, type: 'stock_in'})}
              >
                <Text style={[styles.typeBtnText, formData.type === 'stock_in' && styles.typeBtnTextActive]}>
                  Stock In
                </Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={[
                  styles.typeBtn,
                  formData.type === 'stock_out' && styles.typeBtnActiveOut,
                ]}
                onPress={() => setFormData({...formData, type: 'stock_out'})}
              >
                <Text style={[styles.typeBtnText, formData.type === 'stock_out' && styles.typeBtnTextActive]}>
                  Stock Out
                </Text>
              </TouchableOpacity>
            </View>
            {formErrors.type && <Text style={styles.errorText}>{formErrors.type}</Text>}
          </View>

          {/* Quantity with Presets */}
          <View style={styles.inputGroup}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
              <Text style={styles.label}>Quantity *</Text>
              <View style={styles.qtyPresets}>
                <TouchableOpacity
                  style={styles.qtyChip}
                  onPress={() => {
                    const current = parseInt(formData.quantity) || 0;
                    setFormData({ ...formData, quantity: (current + 1).toString() });
                  }}
                >
                  <Text style={styles.qtyChipText}>+1</Text>
                </TouchableOpacity>
                <TouchableOpacity
                  style={styles.qtyChip}
                  onPress={() => {
                    const current = parseInt(formData.quantity) || 0;
                    setFormData({ ...formData, quantity: (current + 5).toString() });
                  }}
                >
                  <Text style={styles.qtyChipText}>+5</Text>
                </TouchableOpacity>
                <TouchableOpacity
                  style={styles.qtyChip}
                  onPress={() => {
                    const current = parseInt(formData.quantity) || 0;
                    setFormData({ ...formData, quantity: (current + 10).toString() });
                  }}
                >
                  <Text style={styles.qtyChipText}>+10</Text>
                </TouchableOpacity>
                <TouchableOpacity
                  style={styles.qtyChip}
                  onPress={() => {
                    const current = parseInt(formData.quantity) || 0;
                    setFormData({ ...formData, quantity: (current + 25).toString() });
                  }}
                >
                  <Text style={styles.qtyChipText}>+25</Text>
                </TouchableOpacity>
              </View>
            </View>
            <TextInput
              style={[styles.input, formErrors.quantity && styles.inputError]}
              placeholder="Enter quantity"
              placeholderTextColor="#9ca3af"
              value={formData.quantity}
              onChangeText={(text) => {
                setFormData({...formData, quantity: text});
                if (formErrors.quantity) setFormErrors({...formErrors, quantity: ''});
              }}
              keyboardType="numeric"
            />
            {formErrors.quantity && <Text style={styles.errorText}>{formErrors.quantity}</Text>}
          </View>

          {/* Notes & Quick Tags */}
          <View style={styles.inputGroup}>
            <Text style={styles.label}>Notes / Reason</Text>
            <View style={styles.notesPresets}>
              <TouchableOpacity
                style={styles.noteChip}
                onPress={() => setFormData({ ...formData, notes: '[POS Sale] Over-the-counter' })}
              >
                <Text style={styles.noteChipText}>Sale</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={styles.noteChip}
                onPress={() => setFormData({ ...formData, notes: '[Restock] Supplier delivery arrival' })}
              >
                <Text style={styles.noteChipText}>Restock</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={styles.noteChip}
                onPress={() => setFormData({ ...formData, notes: '[Waste / Discard] Expired / Damaged' })}
              >
                <Text style={styles.noteChipText}>Discard / Waste</Text>
              </TouchableOpacity>
            </View>
            <TextInput
              style={[styles.input, styles.textArea]}
              placeholder="Add any notes about this transaction"
              placeholderTextColor="#9ca3af"
              value={formData.notes}
              onChangeText={(text) => setFormData({...formData, notes: text})}
              multiline
              numberOfLines={2}
            />
          </View>

          {/* Preview */}
          {selectedProduct && formData.quantity && (
            <View style={styles.previewCard}>
              <Text style={styles.previewTitle}>Transaction Preview</Text>
              <Text style={styles.previewText}>
                {formData.type === 'stock_in' ? 'Adding' : 'Removing'} {formData.quantity} {selectedProduct.unit} of {selectedProduct.name}
              </Text>
              <Text style={styles.previewText}>
                Total Value: ₱{formatNumber((parseInt(formData.quantity) || 0) * selectedProduct.unit_price)}
              </Text>
            </View>
          )}

          <View style={styles.modalActions}>
            <TouchableOpacity style={styles.cancelBtn} onPress={onClose}>
              <Text style={styles.cancelBtnText}>Cancel</Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.saveBtn} onPress={handleSave} disabled={loading}>
              {loading ? (
                <ActivityIndicator size="small" color="#fff" />
              ) : (
                <Text style={styles.saveBtnText}>
                  {mode === 'create' ? 'Create Transaction' : 'Update'}
                </Text>
              )}
            </TouchableOpacity>
          </View>
        </View>
      </ScrollView>
    );
  };

  return (
    <Modal
      visible={visible}
      animationType="slide"
      presentationStyle="pageSheet"
      statusBarTranslucent={true}
      onRequestClose={onClose}
    >
      <KeyboardAvoidingView
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
        style={{ flex: 1 }}
      >
        <View style={styles.modalContainer}>
          <View style={styles.modalHeader}>
            <TouchableOpacity onPress={onClose}>
              <AppIcon name="close" size={20} color={colors.textSecondary} />
            </TouchableOpacity>
            <Text style={styles.modalTitle}>
              {mode === 'create' ? 'New Transaction' : 'Transaction Details'}
            </Text>
            <View style={{ width: 32 }} />
          </View>
          {mode === 'view' ? renderViewMode() : renderFormMode()}
        </View>
      </KeyboardAvoidingView>
      <BarcodeScanner
        visible={showScanner}
        onClose={() => setShowScanner(false)}
        onScanned={handleScan}
      />
    </Modal>
  );
};

const createStyles = (colors: ThemeColors, insets: { top: number; bottom: number }) =>
  StyleSheet.create({
  modalContainer: { flex: 1, backgroundColor: colors.background },
  modalHeader: {
    flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center',
    paddingHorizontal: 16, paddingTop: Math.max(insets.top, 16) + 8, paddingBottom: 16,
    backgroundColor: colors.surface, borderBottomWidth: 1, borderBottomColor: colors.border,
  },
  modalCloseBtn: { fontSize: 24, color: colors.textSecondary, width: 32 },
  modalTitle: { fontSize: 18, fontWeight: '700', color: colors.textPrimary },
  formContainer: { padding: 20 },
  inputGroup: { marginBottom: 16 },
  label: { fontSize: 14, fontWeight: '600', color: colors.textSecondary, marginBottom: 8 },
  input: {
    backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border,
    borderRadius: 10, paddingHorizontal: 14, paddingVertical: 12,
    fontSize: 15, color: colors.textPrimary,
  },
  inputError: { borderColor: '#ef4444' },
  errorText: { color: colors.danger, fontSize: 12, marginTop: 4 },
  textArea: { height: 80, textAlignVertical: 'top' },
  pickerButton: {
    backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border,
    borderRadius: 10, paddingHorizontal: 14, paddingVertical: 12,
    flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center',
  },
  pickerText: { fontSize: 14, color: colors.textPrimary, flex: 1 },
  pickerPlaceholder: { fontSize: 14, color: colors.textPlaceholder },
  pickerOverlay: { position: 'absolute', top: -500, left: -200, right: -200, bottom: -500, zIndex: 9999 },
  pickerDropdown: {
    position: 'absolute', top: '100%', left: 0, right: 0,
    backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border,
    borderRadius: 10, marginTop: 4, maxHeight: 200, zIndex: 10000,
    shadowColor: '#000', shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.15, shadowRadius: 8, elevation: 8, overflow: 'hidden',
  },
  pickerDropdownItem: {
    paddingHorizontal: 14, paddingVertical: 12,
    borderBottomWidth: 1, borderBottomColor: colors.borderLight,
  },
  pickerDropdownItemText: { fontSize: 15, color: colors.textSecondary },
  pickerDropdownItemSub: { fontSize: 12, color: colors.textPlaceholder, marginTop: 2 },
  qtyPresets: {
    flexDirection: 'row',
    gap: 6,
  },
  qtyChip: {
    backgroundColor: 'rgba(45, 95, 63, 0.1)',
    paddingHorizontal: 8,
    paddingVertical: 3,
    borderRadius: 6,
  },
  qtyChipText: {
    fontSize: 11,
    fontWeight: '700',
    color: colors.primary,
  },
  notesPresets: {
    flexDirection: 'row',
    gap: 6,
    marginBottom: 6,
  },
  noteChip: {
    backgroundColor: colors.surfaceAlt,
    borderWidth: 1,
    borderColor: colors.border,
    paddingHorizontal: 8,
    paddingVertical: 4,
    borderRadius: 6,
  },
  noteChipText: {
    fontSize: 11,
    fontWeight: '600',
    color: colors.textSecondary,
  },
  scanRow: { flexDirection: 'row', gap: 10, alignItems: 'center' },
  scanBtn: {
    flex: 1,
    backgroundColor: colors.primary,
    paddingVertical: 14,
    borderRadius: 10,
    alignItems: 'center',
  },
  scanBtnText: { fontSize: 15, fontWeight: '600', color: '#fff' },
  manualScanBtn: {
    paddingHorizontal: 14,
    paddingVertical: 12,
    backgroundColor: colors.surfaceAlt,
    borderRadius: 10,
    borderWidth: 1,
    borderColor: colors.border,
  },
  manualScanBtnText: { fontSize: 13, fontWeight: '600', color: colors.textPrimary },
  typeButtons: { flexDirection: 'row', gap: 10 },
  typeBtn: {
    flex: 1, paddingVertical: 14, borderRadius: 10, alignItems: 'center',
    borderWidth: 2, borderColor: colors.border, backgroundColor: colors.surface,
  },
  typeBtnActiveIn: { borderColor: '#10b981', backgroundColor: colors.successBg },
  typeBtnActiveOut: { borderColor: '#ef4444', backgroundColor: colors.dangerBg },
  typeBtnText: { fontSize: 14, fontWeight: '600', color: colors.textMuted },
  typeBtnTextActive: { color: colors.textPrimary },
  previewCard: {
    backgroundColor: '#f0fdf4', borderRadius: 10, padding: 16,
    marginBottom: 20, borderWidth: 1, borderColor: '#bbf7d0',
  },
  previewTitle: { fontSize: 16, fontWeight: '600', color: '#166534', marginBottom: 8 },
  previewText: { fontSize: 14, color: colors.textSecondary, marginBottom: 4 },
  modalActions: { flexDirection: 'row', gap: 12, marginTop: 20 },
  cancelBtn: {
    flex: 1, paddingVertical: 16, borderRadius: 10, backgroundColor: colors.surfaceAlt,
    alignItems: 'center', borderWidth: 1, borderColor: colors.border,
  },
  cancelBtnText: { fontSize: 16, fontWeight: '600', color: colors.textSecondary },
  saveBtn: {
    flex: 1, paddingVertical: 16, borderRadius: 10, backgroundColor: colors.primary,
    alignItems: 'center',
  },
  saveBtnText: { fontSize: 16, paddingHorizontal: 16, fontWeight: '600', color: '#ffffff' },
  viewContainer: { padding: 20 },
  viewHeader: { alignItems: 'center', marginBottom: 24 },
  viewIcon: { fontSize: 48, marginBottom: 8 },
  viewTitle: { fontSize: 22, fontWeight: '700', color: colors.textPrimary, marginBottom: 8 },
  typeBadge: { paddingHorizontal: 12, paddingVertical: 4, borderRadius: 12 },
  typeBadgeText: { fontSize: 12, fontWeight: '600' },
  viewDetails: { backgroundColor: colors.surface, borderRadius: 12, padding: 16 },
  viewDetailRow: {
    flexDirection: 'row', justifyContent: 'space-between',
    paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: colors.borderLight,
  },
  viewDetailLabel: { fontSize: 14, color: colors.textMuted, fontWeight: '500' },
  viewDetailValue: { fontSize: 14, color: colors.textPrimary, fontWeight: '600', textAlign: 'right', flex: 1 },
  totalValue: { fontWeight: '700', fontSize: 16, color: colors.primary },
});

export default TransactionCRUD;