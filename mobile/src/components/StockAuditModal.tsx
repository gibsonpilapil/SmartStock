import React, { useState, useEffect } from 'react';
import {
  Modal,
  View,
  Text,
  TextInput,
  TouchableOpacity,
  StyleSheet,
  ActivityIndicator,
  KeyboardAvoidingView,
  ScrollView,
  Platform,
} from 'react-native';
import { Product } from '../types/product';
import { ProductService } from '../services/product';
import { useTheme } from '../theme/ThemeContext';
import { useToast } from './ui/Toast';
import { AppIcon } from './ui/AppIcon';
import * as Haptics from 'expo-haptics';
import { useKeyboardHeight } from '../hooks/useKeyboardHeight';

type Props = {
  visible: boolean;
  product: Product | null;
  onClose: () => void;
  onSuccess: (updatedProduct: Product) => void;
};

export default function StockAuditModal({ visible, product, onClose, onSuccess }: Props) {
  const { colors } = useTheme();
  const toast = useToast();
  const { keyboardHeight } = useKeyboardHeight();
  const [physicalCount, setPhysicalCount] = useState<string>('');
  const [notes, setNotes] = useState<string>('');
  const [isSubmitting, setIsSubmitting] = useState<boolean>(false);

  useEffect(() => {
    if (product) {
      setPhysicalCount(product.quantity != null ? product.quantity.toString() : '0');
      setNotes('');
    }
  }, [product]);

  if (!visible || !product) return null;

  const currentSystemCount = product.quantity || 0;
  // An emptied field must stay invalid: parseInt('') || 0 used to turn a
  // cleared input into a real 0, so submitting mid-edit zeroed the
  // product's stock via the audit endpoint.
  const trimmedCount = physicalCount.trim();
  const countedNum = trimmedCount === '' ? NaN : parseInt(trimmedCount, 10);
  const discrepancy = isNaN(countedNum) ? 0 : countedNum - currentSystemCount;

  const handleSubmit = async () => {
    if (isNaN(countedNum) || countedNum < 0) {
      toast.show('Please enter the counted quantity (0 or higher)', 'error');
      return;
    }

    setIsSubmitting(true);
    try {
      const res = await ProductService.auditProduct(product.id, countedNum, notes);
      try {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
      } catch {}
      toast.show(
        discrepancy === 0
          ? 'Count verified! 0 discrepancy.'
          : `Stock adjusted by ${discrepancy > 0 ? '+' : ''}${discrepancy} ${product.unit}`,
        'success'
      );
      onSuccess(res.product);
      onClose();
    } catch (err: any) {
      toast.show('Failed to save audit count', 'error');
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <Modal animationType="fade" transparent visible={visible} onRequestClose={onClose}>
      <KeyboardAvoidingView
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
        style={[styles.backdrop, Platform.OS === 'android' && { paddingBottom: keyboardHeight }]}
      >
        <View style={[styles.modalCard, { backgroundColor: colors.surface, borderColor: colors.border }]}>
          <View style={styles.header}>
            <View style={styles.headerTitleRow}>
              <AppIcon name="clipboard-outline" size={20} color={colors.primary} />
              <Text style={[styles.title, { color: colors.textPrimary }]}>Physical Shelf Audit</Text>
            </View>
            <TouchableOpacity onPress={onClose}>
              <AppIcon name="close" size={22} color={colors.textMuted} />
            </TouchableOpacity>
          </View>

          <ScrollView keyboardShouldPersistTaps="handled" bounces={false}>
            <View style={styles.body}>
              <Text style={[styles.productName, { color: colors.textPrimary }]}>{product.name}</Text>
              <Text style={[styles.productCategory, { color: colors.textMuted }]}>
                Unit: {product.unit || 'pcs'} • Barcode: {product.barcode || 'N/A'}
              </Text>

              <View style={styles.countsRow}>
                <View style={[styles.countBox, { backgroundColor: (colors as any).surfaceAlt || '#f1f5f9' }]}>
                  <Text style={[styles.countLabel, { color: colors.textMuted }]}>System Recorded</Text>
                  <Text style={[styles.countVal, { color: colors.textPrimary }]}>{currentSystemCount}</Text>
                </View>

                <View
                  style={[
                    styles.countBox,
                    discrepancy === 0
                      ? styles.boxMatch
                      : discrepancy > 0
                      ? styles.boxSurplus
                      : styles.boxDeficit,
                  ]}
                >
                  <Text style={styles.countLabel}>Discrepancy</Text>
                  <Text style={styles.countVal}>
                    {discrepancy > 0 ? `+${discrepancy}` : discrepancy}
                  </Text>
                </View>
              </View>

              <View style={styles.inputGroup}>
                <Text style={[styles.inputLabel, { color: colors.textPrimary }]}>Actual Physical Shelf Count:</Text>
                <TextInput
                  style={[styles.textInput, { backgroundColor: (colors as any).surfaceAlt || '#f8fafc', color: colors.textPrimary, borderColor: colors.border }]}
                  keyboardType="number-pad"
                  value={physicalCount}
                  onChangeText={setPhysicalCount}
                  placeholder="Enter counted quantity"
                  placeholderTextColor={colors.textPlaceholder}
                />
              </View>

              <View style={styles.inputGroup}>
                <Text style={[styles.inputLabel, { color: colors.textPrimary }]}>Audit Notes (Optional):</Text>
                <TextInput
                  style={[styles.textInput, { backgroundColor: (colors as any).surfaceAlt || '#f8fafc', color: colors.textPrimary, borderColor: colors.border }]}
                  value={notes}
                  onChangeText={setNotes}
                  placeholder="e.g. Month-end inventory verification"
                  placeholderTextColor={colors.textPlaceholder}
                />
              </View>
            </View>

            <View style={[styles.footer, { borderTopColor: colors.border }]}>
              <TouchableOpacity style={[styles.btn, styles.cancelBtn]} onPress={onClose}>
                <Text style={[styles.cancelBtnText, { color: colors.textMuted }]}>Cancel</Text>
              </TouchableOpacity>

              <TouchableOpacity
                style={[styles.btn, styles.saveBtn, { backgroundColor: colors.primary }]}
                disabled={isSubmitting}
                onPress={handleSubmit}
              >
                {isSubmitting ? (
                  <ActivityIndicator color="#ffffff" size="small" />
                ) : (
                  <Text style={styles.saveBtnText}>Save & Reconcile</Text>
                )}
              </TouchableOpacity>
            </View>
          </ScrollView>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

const styles = StyleSheet.create({
  backdrop: {
    flex: 1,
    backgroundColor: 'rgba(15, 23, 42, 0.65)',
    justifyContent: 'center',
    alignItems: 'center',
    padding: 20,
  },
  modalCard: {
    width: '100%',
    maxWidth: 420,
    borderRadius: 16,
    borderWidth: 1,
    overflow: 'hidden',
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.15,
    shadowRadius: 12,
    elevation: 8,
  },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    padding: 16,
    borderBottomWidth: 1,
    borderBottomColor: 'rgba(0,0,0,0.06)',
  },
  headerTitleRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  title: {
    fontSize: 16,
    fontWeight: '700',
  },
  body: {
    padding: 16,
  },
  productName: {
    fontSize: 16,
    fontWeight: '700',
    marginBottom: 2,
  },
  productCategory: {
    fontSize: 12,
    marginBottom: 14,
  },
  countsRow: {
    flexDirection: 'row',
    gap: 10,
    marginBottom: 16,
  },
  countBox: {
    flex: 1,
    padding: 12,
    borderRadius: 10,
    alignItems: 'center',
  },
  boxMatch: {
    backgroundColor: 'rgba(16, 185, 129, 0.12)',
  },
  boxSurplus: {
    backgroundColor: 'rgba(59, 130, 246, 0.12)',
  },
  boxDeficit: {
    backgroundColor: 'rgba(239, 68, 68, 0.12)',
  },
  countLabel: {
    fontSize: 11,
    fontWeight: '600',
    marginBottom: 4,
  },
  countVal: {
    fontSize: 18,
    fontWeight: '800',
  },
  inputGroup: {
    marginBottom: 12,
  },
  inputLabel: {
    fontSize: 13,
    fontWeight: '600',
    marginBottom: 6,
  },
  textInput: {
    borderWidth: 1,
    borderRadius: 8,
    paddingHorizontal: 12,
    paddingVertical: 9,
    fontSize: 14,
  },
  footer: {
    flexDirection: 'row',
    justifyContent: 'flex-end',
    gap: 10,
    padding: 14,
    borderTopWidth: 1,
  },
  btn: {
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderRadius: 8,
    alignItems: 'center',
    justifyContent: 'center',
  },
  cancelBtn: {
    backgroundColor: 'transparent',
  },
  cancelBtnText: {
    fontWeight: '600',
    fontSize: 14,
  },
  saveBtn: {
    minWidth: 130,
  },
  saveBtnText: {
    color: '#ffffff',
    fontWeight: '700',
    fontSize: 14,
  },
});
