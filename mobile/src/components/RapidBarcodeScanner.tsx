import React, { useState, useEffect, useRef } from 'react';
import {
  Modal,
  View,
  Text,
  TouchableOpacity,
  StyleSheet,
  ActivityIndicator,
  FlatList,
  Platform,
} from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import * as Haptics from 'expo-haptics';
import { useTheme } from '../theme/ThemeContext';
import { AppIcon } from './ui/AppIcon';
import { Product } from '../types/product';
import { ProductService } from '../services/product';
import { TransactionService } from '../services/transaction';
import { useToast } from './ui/Toast';
import { formatNumber } from '../utils/helpers';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

type ScannedItem = {
  product: Product;
  quantity: number;
};

type Props = {
  visible: boolean;
  onClose: () => void;
  onComplete: () => void;
};

export default function RapidBarcodeScanner({ visible, onClose, onComplete }: Props) {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const toast = useToast();
  const [permission, requestPermission] = useCameraPermissions();

  const [transactionType, setTransactionType] = useState<'stock_out' | 'stock_in'>('stock_out');
  const [scannedItems, setScannedItems] = useState<ScannedItem[]>([]);
  const [isProcessingScan, setIsProcessingScan] = useState<boolean>(false);
  const [isSubmitting, setIsSubmitting] = useState<boolean>(false);
  const lastScannedBarcode = useRef<string>('');
  const lastScannedTime = useRef<number>(0);

  useEffect(() => {
    if (visible) {
      setScannedItems([]);
      lastScannedBarcode.current = '';
      lastScannedTime.current = 0;
    }
  }, [visible]);

  const handleBarcodeScanned = async ({ data }: { data: string }) => {
    const code = (data || '').trim();
    if (!code || isProcessingScan) return;

    const now = Date.now();
    // Debounce duplicate reads of same barcode within 3 seconds
    if (lastScannedBarcode.current === code && now - lastScannedTime.current < 3000) {
      return;
    }

    lastScannedBarcode.current = code;
    lastScannedTime.current = now;
    setIsProcessingScan(true);

    try {
      try {
        Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Medium);
      } catch {}

      const product = await ProductService.findByBarcode(code);

      // Check stock limit for stock_out
      const existing = scannedItems.find(item => item.product.id === product.id);
      const currentQty = existing ? existing.quantity : 0;

      if (transactionType === 'stock_out' && (product.quantity || 0) <= currentQty) {
        try {
          Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error);
        } catch {}
        toast.show(`Cannot add more: '${product.name}' has only ${product.quantity} in stock`, 'error');
        return;
      }

      setScannedItems(prev => {
        const index = prev.findIndex(item => item.product.id === product.id);
        if (index > -1) {
          const updated = [...prev];
          updated[index] = {
            ...updated[index],
            quantity: updated[index].quantity + 1,
          };
          return updated;
        } else {
          return [{ product, quantity: 1 }, ...prev];
        }
      });

      toast.show(`Added: ${product.name} (+1)`, 'success');
    } catch (err: any) {
      try {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Warning);
      } catch {}
      toast.show(`Unrecognized Barcode: ${code}`, 'error');
    } finally {
      setTimeout(() => {
        setIsProcessingScan(false);
      }, 500);
    }
  };

  const adjustQuantity = (productId: number, delta: number) => {
    setScannedItems(prev => {
      return prev
        .map(item => {
          if (item.product.id === productId) {
            const newQty = item.quantity + delta;
            if (transactionType === 'stock_out' && newQty > (item.product.quantity || 0)) {
              toast.show(`Max available stock is ${item.product.quantity}`, 'error');
              return item;
            }
            return { ...item, quantity: newQty };
          }
          return item;
        })
        .filter(item => item.quantity > 0);
    });
  };

  const totalItemsCount = scannedItems.reduce((sum, item) => sum + item.quantity, 0);
  const totalValueSum = scannedItems.reduce(
    (sum, item) => sum + item.quantity * (item.product.unit_price || 0),
    0
  );

  const handleCheckout = async () => {
    if (scannedItems.length === 0) {
      toast.show('No items scanned yet', 'info');
      return;
    }

    setIsSubmitting(true);
    try {
      for (const item of scannedItems) {
        await TransactionService.createTransaction({
          product_id: item.product.id,
          type: transactionType,
          quantity: item.quantity,
          notes: `[Rapid POS Barcode Scanner] ${transactionType === 'stock_out' ? 'Sale' : 'Restock'}`,
        });
      }

      try {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
      } catch {}
      toast.show(
        `Successfully logged ${totalItemsCount} items (${transactionType === 'stock_out' ? 'Sold' : 'Stocked In'})!`,
        'success'
      );
      onComplete();
      onClose();
    } catch (error: any) {
      toast.show('Failed to complete transaction. Check network connection.', 'error');
    } finally {
      setIsSubmitting(false);
    }
  };

  if (!visible) return null;

  return (
    <Modal animationType="slide" transparent={false} visible={visible} onRequestClose={onClose}>
      <View style={[styles.container, { paddingTop: insets.top, paddingBottom: insets.bottom }]}>
        {/* Top Header Bar */}
        <View style={styles.topHeader}>
          <TouchableOpacity style={styles.closeBtn} onPress={onClose}>
            <AppIcon name="close" size={24} color="#ffffff" />
          </TouchableOpacity>
          
          <View style={styles.typeSelector}>
            <TouchableOpacity
              style={[
                styles.typeBtn,
                transactionType === 'stock_out' && styles.typeBtnActiveOut,
              ]}
              onPress={() => setTransactionType('stock_out')}
            >
              <Text style={styles.typeBtnText}>Stock Out (Sale)</Text>
            </TouchableOpacity>
            <TouchableOpacity
              style={[
                styles.typeBtn,
                transactionType === 'stock_in' && styles.typeBtnActiveIn,
              ]}
              onPress={() => setTransactionType('stock_in')}
            >
              <Text style={styles.typeBtnText}>Stock In (Restock)</Text>
            </TouchableOpacity>
          </View>
        </View>

        {/* Camera View Area */}
        <View style={styles.cameraContainer}>
          {!permission?.granted ? (
            <View style={styles.permissionBox}>
              <Text style={styles.permissionText}>Camera permission is required for rapid scanning.</Text>
              <TouchableOpacity style={styles.permButton} onPress={requestPermission}>
                <Text style={styles.permButtonText}>Grant Camera Permission</Text>
              </TouchableOpacity>
            </View>
          ) : (
            <>
              <CameraView
                style={StyleSheet.absoluteFill}
                barcodeScannerSettings={{
                  barcodeTypes: ['ean13', 'ean8', 'code39', 'code128', 'upc_a', 'upc_e', 'qr'],
                }}
                onBarcodeScanned={handleBarcodeScanned}
              />
              <View style={styles.overlayFrame} pointerEvents="none">
                <View style={styles.scanTarget}>
                  <View style={[styles.corner, styles.tl]} />
                  <View style={[styles.corner, styles.tr]} />
                  <View style={[styles.corner, styles.bl]} />
                  <View style={[styles.corner, styles.br]} />
                </View>
                <Text style={styles.cameraHelpText}>Continuous Scanner Active • Point at Barcodes</Text>
              </View>
            </>
          )}
        </View>

        {/* Scanned Cart Tray */}
        <View style={[styles.trayContainer, { backgroundColor: colors.surface }]}>
          <View style={styles.trayHeader}>
            <View>
              <Text style={[styles.trayTitle, { color: colors.textPrimary }]}>
                Scanned Items ({totalItemsCount})
              </Text>
              <Text style={[styles.traySubtitle, { color: colors.textMuted }]}>
                Total Value: ₱{formatNumber(totalValueSum)}
              </Text>
            </View>
            {scannedItems.length > 0 && (
              <TouchableOpacity onPress={() => setScannedItems([])}>
                <Text style={styles.clearBtnText}>Clear All</Text>
              </TouchableOpacity>
            )}
          </View>

          {scannedItems.length === 0 ? (
            <View style={styles.emptyTray}>
              <AppIcon name="barcode-outline" size={36} color={colors.textMuted} />
              <Text style={[styles.emptyTrayText, { color: colors.textMuted }]}>
                Scan physical barcodes to automatically add products to this session
              </Text>
            </View>
          ) : (
            <FlatList
              data={scannedItems}
              keyExtractor={item => item.product.id.toString()}
              style={styles.itemsList}
              renderItem={({ item }) => (
                <View style={[styles.itemCard, { backgroundColor: (colors as any).surfaceAlt || '#f8fafc', borderColor: colors.border }]}>
                  <View style={styles.itemInfo}>
                    <Text style={[styles.itemName, { color: colors.textPrimary }]} numberOfLines={1}>
                      {item.product.name}
                    </Text>
                    <Text style={[styles.itemPrice, { color: colors.textMuted }]}>
                      ₱{formatNumber(item.product.unit_price)} × {item.quantity} = ₱{formatNumber(item.quantity * item.product.unit_price)}
                    </Text>
                  </View>

                  <View style={styles.stepperContainer}>
                    <TouchableOpacity
                      style={styles.stepBtn}
                      onPress={() => adjustQuantity(item.product.id, -1)}
                    >
                      <Text style={styles.stepBtnText}>-</Text>
                    </TouchableOpacity>

                    <Text style={[styles.stepCount, { color: colors.textPrimary }]}>
                      {item.quantity}
                    </Text>

                    <TouchableOpacity
                      style={styles.stepBtn}
                      onPress={() => adjustQuantity(item.product.id, 1)}
                    >
                      <Text style={styles.stepBtnText}>+</Text>
                    </TouchableOpacity>

                    <TouchableOpacity
                      style={[styles.stepBtn, styles.stepPreset]}
                      onPress={() => adjustQuantity(item.product.id, 5)}
                    >
                      <Text style={styles.presetText}>+5</Text>
                    </TouchableOpacity>
                  </View>
                </View>
              )}
            />
          )}

          {/* Complete Button */}
          <TouchableOpacity
            style={[
              styles.checkoutBtn,
              scannedItems.length === 0 && styles.checkoutBtnDisabled,
              transactionType === 'stock_in' ? styles.btnInBg : styles.btnOutBg,
            ]}
            disabled={scannedItems.length === 0 || isSubmitting}
            onPress={handleCheckout}
          >
            {isSubmitting ? (
              <ActivityIndicator color="#ffffff" />
            ) : (
              <View style={styles.btnRow}>
                <AppIcon name="checkmark-circle" size={20} color="#ffffff" />
                <Text style={styles.checkoutBtnText}>
                  Complete {transactionType === 'stock_out' ? 'Stock Out' : 'Stock In'} ({totalItemsCount} Items)
                </Text>
              </View>
            )}
          </TouchableOpacity>
        </View>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: '#000000',
  },
  topHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: 16,
    paddingVertical: 10,
    zIndex: 10,
  },
  closeBtn: {
    width: 38,
    height: 38,
    borderRadius: 19,
    backgroundColor: 'rgba(255, 255, 255, 0.2)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  typeSelector: {
    flexDirection: 'row',
    backgroundColor: 'rgba(255, 255, 255, 0.15)',
    borderRadius: 20,
    padding: 3,
  },
  typeBtn: {
    paddingHorizontal: 12,
    paddingVertical: 6,
    borderRadius: 16,
  },
  typeBtnActiveOut: {
    backgroundColor: '#ef4444',
  },
  typeBtnActiveIn: {
    backgroundColor: '#10b981',
  },
  typeBtnText: {
    color: '#ffffff',
    fontSize: 12,
    fontWeight: '700',
  },
  cameraContainer: {
    height: 220,
    position: 'relative',
    backgroundColor: '#111827',
  },
  permissionBox: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    padding: 20,
  },
  permissionText: {
    color: '#ffffff',
    textAlign: 'center',
    marginBottom: 12,
  },
  permButton: {
    backgroundColor: '#10b981',
    paddingHorizontal: 16,
    paddingVertical: 8,
    borderRadius: 8,
  },
  permButtonText: {
    color: '#ffffff',
    fontWeight: '600',
  },
  overlayFrame: {
    ...StyleSheet.absoluteFillObject,
    alignItems: 'center',
    justifyContent: 'center',
  },
  scanTarget: {
    width: 220,
    height: 120,
    position: 'relative',
  },
  corner: {
    position: 'absolute',
    width: 24,
    height: 24,
    borderColor: '#10b981',
    borderWidth: 3,
  },
  tl: { top: 0, left: 0, borderRightWidth: 0, borderBottomWidth: 0 },
  tr: { top: 0, right: 0, borderLeftWidth: 0, borderBottomWidth: 0 },
  bl: { bottom: 0, left: 0, borderRightWidth: 0, borderTopWidth: 0 },
  br: { bottom: 0, right: 0, borderLeftWidth: 0, borderTopWidth: 0 },
  cameraHelpText: {
    color: '#ffffff',
    fontSize: 11,
    fontWeight: '600',
    marginTop: 8,
    backgroundColor: 'rgba(0,0,0,0.6)',
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: 6,
  },
  trayContainer: {
    flex: 1,
    borderTopLeftRadius: 20,
    borderTopRightRadius: 20,
    padding: 16,
  },
  trayHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'flex-start',
    marginBottom: 12,
  },
  trayTitle: {
    fontSize: 16,
    fontWeight: '700',
  },
  traySubtitle: {
    fontSize: 13,
    marginTop: 2,
  },
  clearBtnText: {
    color: '#ef4444',
    fontSize: 13,
    fontWeight: '600',
  },
  emptyTray: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 24,
    gap: 8,
  },
  emptyTrayText: {
    fontSize: 13,
    textAlign: 'center',
  },
  itemsList: {
    flex: 1,
  },
  itemCard: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    padding: 10,
    borderRadius: 10,
    borderWidth: 1,
    marginBottom: 8,
  },
  itemInfo: {
    flex: 1,
    marginRight: 8,
  },
  itemName: {
    fontSize: 14,
    fontWeight: '600',
    marginBottom: 2,
  },
  itemPrice: {
    fontSize: 12,
  },
  stepperContainer: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  stepBtn: {
    width: 28,
    height: 28,
    borderRadius: 6,
    backgroundColor: 'rgba(0,0,0,0.08)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  stepBtnText: {
    fontSize: 16,
    fontWeight: '700',
  },
  stepCount: {
    fontSize: 14,
    fontWeight: '700',
    minWidth: 20,
    textAlign: 'center',
  },
  stepPreset: {
    backgroundColor: 'rgba(59, 130, 246, 0.15)',
    paddingHorizontal: 4,
  },
  presetText: {
    fontSize: 11,
    fontWeight: '700',
    color: '#2563eb',
  },
  checkoutBtn: {
    paddingVertical: 14,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 10,
  },
  btnOutBg: {
    backgroundColor: '#ef4444',
  },
  btnInBg: {
    backgroundColor: '#10b981',
  },
  checkoutBtnDisabled: {
    opacity: 0.4,
  },
  btnRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  checkoutBtnText: {
    color: '#ffffff',
    fontSize: 15,
    fontWeight: '700',
  },
});
