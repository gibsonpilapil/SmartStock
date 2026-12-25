import React, { useState } from 'react';
import {
  Modal,
  View,
  Text,
  StyleSheet,
  TouchableOpacity,
  ScrollView,
  Share,
  Platform,
  ActivityIndicator,
  Image,
} from 'react-native';
import * as Print from 'expo-print';
import { Sale } from '../services/pos';
import { formatNumber } from '../utils/helpers';
import { useTheme } from '../theme/ThemeContext';
import { ThemeColors } from '../theme';
import { AppIcon } from './ui/AppIcon';

interface ReceiptModalProps {
  visible: boolean;
  sale: Sale | null;
  onClose: () => void;
}

export const ReceiptModal: React.FC<ReceiptModalProps> = ({
  visible,
  sale,
  onClose,
}) => {
  const { colors, mode } = useTheme();
  const styles = createStyles(colors, mode);
  const [isPrinting, setIsPrinting] = useState<boolean>(false);

  if (!sale) return null;

  const handlePrint = async () => {
    if (isPrinting) return;
    setIsPrinting(true);
    try {
      const html = generateReceiptHtml(sale);
      await Print.printAsync({ html });
    } catch (error) {
      console.error('Print receipt error:', error);
    } finally {
      setIsPrinting(false);
    }
  };

  const handleShare = async () => {
    try {
      const itemsList = sale.items && sale.items.length > 0
        ? sale.items.map(
            (it) => `• ${it.product_name} x${it.quantity} @ ₱${formatNumber(it.unit_price)} = ₱${formatNumber(it.subtotal)}`
          ).join('\n')
        : 'No line items recorded';

      const text =
        `${(sale.store_name || 'SMARTSTOCK').toUpperCase()} - SALES RECEIPT\n` +
        `================================\n` +
        `Invoice #: ${sale.invoice_no}\n` +
        `Date: ${formatReceiptDate(sale.created_at)}\n` +
        `Cashier: ${sale.user?.name || 'Staff'}\n` +
        `Customer: ${sale.customer_name || 'Walk-in Customer'}\n` +
        (sale.customer_id_no ? `Senior/PWD ID: ${sale.customer_id_no}\n` : '') +
        `================================\n` +
        `ITEMS:\n` +
        `${itemsList}\n` +
        `--------------------------------\n` +
        `Subtotal: ₱${formatNumber(sale.subtotal)}\n` +
        (sale.discount_amount > 0
          ? `Discount (${sale.discount_type}): -₱${formatNumber(sale.discount_amount)}\n`
          : '') +
        `TOTAL AMOUNT: ₱${formatNumber(sale.total_amount)}\n` +
        `Payment (${sale.payment_method?.toUpperCase()}): ₱${formatNumber(sale.amount_tendered)}\n` +
        `Change: ₱${formatNumber(sale.change_amount)}\n` +
        (sale.payment_reference ? `Reference: ${sale.payment_reference}\n` : '') +
        `================================\n` +
        `Thank you for your purchase!\nPlease keep this receipt for returns.`;

      await Share.share({
        message: text,
        title: `Receipt ${sale.invoice_no}`,
      });
    } catch {
      // User cancelled share
    }
  };

  const isCompleted = (sale.status || 'completed').toLowerCase() === 'completed';

  return (
    <Modal
      visible={visible}
      animationType="fade"
      transparent={true}
      onRequestClose={onClose}
    >
      <View style={styles.backdrop}>
        <View style={styles.modalCard}>
          {/* Header Controls */}
          <View style={styles.topControlRow}>
            <View style={styles.badgeRow}>
              <View
                style={[
                  styles.statusBadge,
                  { backgroundColor: isCompleted ? 'rgba(16, 185, 129, 0.15)' : 'rgba(239, 68, 68, 0.15)' },
                ]}
              >
                <Text
                  style={[
                    styles.statusBadgeText,
                    { color: isCompleted ? colors.success : colors.danger },
                  ]}
                >
                  {sale.status ? sale.status.toUpperCase() : 'COMPLETED'}
                </Text>
              </View>
            </View>
            <TouchableOpacity
              onPress={onClose}
              style={styles.closeIconButton}
              hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}
            >
              <AppIcon name="close" size={20} color={colors.textSecondary} />
            </TouchableOpacity>
          </View>

          {/* Scrollable Receipt Paper */}
          <ScrollView
            showsVerticalScrollIndicator={false}
            contentContainerStyle={styles.scrollContent}
          >
            <View style={styles.paper}>
              {/* Store Header */}
              <View style={styles.storeHeader}>
                <Image
                  source={require('../../assets/logo.png')}
                  style={styles.receiptLogo}
                  resizeMode="contain"
                />
                <Text style={styles.storeName}>{sale.store_name || 'SMARTSTOCK'}</Text>
                <Text style={styles.storeSub}>Smart Inventory & POS System</Text>
                <Text style={styles.receiptTag}>Cash Sale Slip</Text>
              </View>

              <Text style={styles.dividerLine}>
                ----------------------------------------
              </Text>

              {/* Meta Info */}
              <View style={styles.metaSection}>
                <View style={styles.metaRow}>
                  <Text style={styles.metaLabel}>Invoice:</Text>
                  <Text style={[styles.metaVal, styles.monoText]}>
                    {sale.invoice_no}
                  </Text>
                </View>
                <View style={styles.metaRow}>
                  <Text style={styles.metaLabel}>Date:</Text>
                  <Text style={styles.metaVal}>{formatReceiptDate(sale.created_at)}</Text>
                </View>
                <View style={styles.metaRow}>
                  <Text style={styles.metaLabel}>Cashier:</Text>
                  <Text style={styles.metaVal}>{sale.user?.name || 'Staff'}</Text>
                </View>
                <View style={styles.metaRow}>
                  <Text style={styles.metaLabel}>Customer:</Text>
                  <Text style={styles.metaVal}>
                    {sale.customer_name || 'Walk-in Customer'}
                  </Text>
                </View>
                {sale.customer_id_no ? (
                  <View style={styles.metaRow}>
                    <Text style={styles.metaLabel}>Senior/PWD ID:</Text>
                    <Text style={styles.metaVal}>{sale.customer_id_no}</Text>
                  </View>
                ) : null}
              </View>

              <Text style={styles.dividerLine}>
                ----------------------------------------
              </Text>

              {/* Items Section */}
              <View style={styles.itemsTable}>
                <View style={styles.tableHeaderRow}>
                  <Text style={[styles.colHeader, { flex: 2 }]}>ITEM</Text>
                  <Text style={[styles.colHeader, { width: 44, textAlign: 'center' }]}>QTY</Text>
                  <Text style={[styles.colHeader, { width: 70, textAlign: 'right' }]}>PRICE</Text>
                  <Text style={[styles.colHeader, { width: 75, textAlign: 'right' }]}>TOTAL</Text>
                </View>

                {sale.items && sale.items.length > 0 ? (
                  sale.items.map((item, idx) => (
                    <View key={item.id || idx} style={styles.itemRow}>
                      <View style={{ flex: 2, paddingRight: 4 }}>
                        <Text style={styles.itemName} numberOfLines={2}>
                          {item.product_name}
                        </Text>
                      </View>
                      <Text style={[styles.itemQty, styles.monoText]}>{item.quantity}</Text>
                      <Text style={[styles.itemPrice, styles.monoText]}>
                        ₱{formatNumber(item.unit_price)}
                      </Text>
                      <Text style={[styles.itemSubtotal, styles.monoText]}>
                        ₱{formatNumber(item.subtotal)}
                      </Text>
                    </View>
                  ))
                ) : (
                  <Text style={styles.emptyItemsText}>No items found</Text>
                )}
              </View>

              <Text style={styles.dividerLine}>
                ----------------------------------------
              </Text>

              {/* Financial Breakdown */}
              <View style={styles.breakdownSection}>
                <View style={styles.calcRow}>
                  <Text style={styles.calcLabel}>Subtotal</Text>
                  <Text style={[styles.calcVal, styles.monoText]}>
                    ₱{formatNumber(sale.subtotal)}
                  </Text>
                </View>

                {sale.discount_amount > 0 ? (
                  <View style={styles.calcRow}>
                    <Text style={[styles.calcLabel, { color: colors.danger }]}>
                      Discount ({sale.discount_type})
                    </Text>
                    <Text style={[styles.calcVal, styles.monoText, { color: colors.danger }]}>
                      -₱{formatNumber(sale.discount_amount)}
                    </Text>
                  </View>
                ) : null}

                {sale.tax_amount > 0 ? (
                  <View style={styles.calcRow}>
                    <Text style={styles.calcLabel}>Tax / VAT</Text>
                    <Text style={[styles.calcVal, styles.monoText]}>
                      ₱{formatNumber(sale.tax_amount)}
                    </Text>
                  </View>
                ) : null}

                <View style={[styles.calcRow, styles.totalRow]}>
                  <Text style={styles.totalLabel}>TOTAL AMOUNT</Text>
                  <Text style={[styles.totalVal, styles.monoText]}>
                    ₱{formatNumber(sale.total_amount)}
                  </Text>
                </View>

                <View style={[styles.calcRow, { marginTop: 6 }]}>
                  <Text style={styles.calcLabel}>
                    Paid ({sale.payment_method?.toUpperCase() || 'CASH'})
                  </Text>
                  <Text style={[styles.calcVal, styles.monoText]}>
                    ₱{formatNumber(sale.amount_tendered)}
                  </Text>
                </View>

                <View style={styles.calcRow}>
                  <Text style={styles.calcLabel}>Change</Text>
                  <Text style={[styles.calcVal, styles.monoText]}>
                    ₱{formatNumber(sale.change_amount)}
                  </Text>
                </View>

                {sale.payment_reference ? (
                  <View style={styles.calcRow}>
                    <Text style={styles.calcLabel}>Reference #</Text>
                    <Text style={[styles.calcVal, styles.monoText]}>
                      {sale.payment_reference}
                    </Text>
                  </View>
                ) : null}
              </View>

              <Text style={styles.dividerLine}>
                ----------------------------------------
              </Text>

              {/* Receipt Footer */}
              <View style={styles.receiptFooter}>
                <Text style={styles.footerNote}>Please keep this receipt for returns</Text>
                <Text style={styles.footerThanks}>Thank you for your purchase!</Text>
              </View>
            </View>
          </ScrollView>

          {/* Bottom Actions */}
          <View style={styles.actionsFooter}>
            <TouchableOpacity
              style={styles.printBtn}
              onPress={handlePrint}
              activeOpacity={0.8}
              disabled={isPrinting}
            >
              {isPrinting ? (
                <ActivityIndicator size="small" color="#FFFFFF" />
              ) : (
                <>
                  <AppIcon name="print-outline" size={18} color="#FFFFFF" />
                  <Text style={styles.printBtnText}>Print</Text>
                </>
              )}
            </TouchableOpacity>

            <TouchableOpacity
              style={styles.shareBtn}
              onPress={handleShare}
              activeOpacity={0.8}
            >
              <AppIcon name="share-social-outline" size={18} color={colors.textPrimary} />
              <Text style={styles.shareBtnText}>Share</Text>
            </TouchableOpacity>

            <TouchableOpacity
              style={styles.doneBtn}
              onPress={onClose}
              activeOpacity={0.8}
            >
              <Text style={styles.doneBtnText}>Close</Text>
            </TouchableOpacity>
          </View>
        </View>
      </View>
    </Modal>
  );
};

export const formatReceiptDate = (dateStr?: string): string => {
  if (!dateStr) return 'N/A';
  try {
    const d = new Date(dateStr);
    if (isNaN(d.getTime())) return dateStr;
    return d.toLocaleDateString(undefined, {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  } catch {
    return dateStr;
  }
};

const createStyles = (colors: ThemeColors, mode: string) =>
  StyleSheet.create({
    backdrop: {
      flex: 1,
      backgroundColor: 'rgba(0, 0, 0, 0.65)',
      justifyContent: 'center',
      alignItems: 'center',
      paddingHorizontal: 16,
      paddingVertical: 24,
    },
    modalCard: {
      width: '100%',
      maxWidth: 420,
      maxHeight: '92%',
      backgroundColor: mode === 'dark' ? colors.surface : '#FFFFFF',
      borderRadius: 18,
      overflow: 'hidden',
      borderWidth: 1,
      borderColor: colors.border,
      ...Platform.select({
        ios: {
          shadowColor: '#000000',
          shadowOffset: { width: 0, height: 8 },
          shadowOpacity: 0.25,
          shadowRadius: 18,
        },
        android: {
          elevation: 10,
        },
      }),
    },
    topControlRow: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      paddingHorizontal: 16,
      paddingTop: 14,
      paddingBottom: 8,
      borderBottomWidth: 1,
      borderBottomColor: colors.border,
      backgroundColor: colors.surfaceAlt,
    },
    badgeRow: {
      flexDirection: 'row',
      alignItems: 'center',
    },
    statusBadge: {
      paddingHorizontal: 10,
      paddingVertical: 3,
      borderRadius: 12,
    },
    statusBadgeText: {
      fontSize: 11,
      fontWeight: '700',
      letterSpacing: 0.5,
    },
    closeIconButton: {
      width: 32,
      height: 32,
      borderRadius: 16,
      backgroundColor: colors.surface,
      alignItems: 'center',
      justifyContent: 'center',
    },
    scrollContent: {
      padding: 16,
    },
    paper: {
      backgroundColor: mode === 'dark' ? '#1c2420' : '#fcfcfc',
      borderRadius: 12,
      padding: 16,
      borderWidth: 1,
      borderColor: mode === 'dark' ? 'rgba(255, 255, 255, 0.08)' : '#e5e7eb',
    },
    storeHeader: {
      alignItems: 'center',
      marginBottom: 6,
    },
    receiptLogo: {
      width: 48,
      height: 48,
      marginBottom: 2,
    },
    storeName: {
      fontSize: 20,
      fontWeight: '900',
      color: colors.primary,
      letterSpacing: 1.5,
      marginTop: 4,
    },
    storeSub: {
      fontSize: 11,
      color: colors.textMuted,
      marginTop: 2,
    },
    receiptTag: {
      fontSize: 10,
      textTransform: 'uppercase',
      letterSpacing: 1,
      color: colors.textSecondary,
      fontWeight: '600',
      marginTop: 4,
    },
    dividerLine: {
      textAlign: 'center',
      color: colors.border,
      letterSpacing: -1,
      fontSize: 12,
      marginVertical: 6,
    },
    metaSection: {
      gap: 3,
      paddingVertical: 4,
    },
    metaRow: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
    },
    metaLabel: {
      fontSize: 12,
      color: colors.textMuted,
    },
    metaVal: {
      fontSize: 12,
      fontWeight: '600',
      color: colors.textPrimary,
    },
    monoText: {
      fontFamily: Platform.OS === 'ios' ? 'Menlo' : 'monospace',
    },
    itemsTable: {
      paddingVertical: 4,
    },
    tableHeaderRow: {
      flexDirection: 'row',
      alignItems: 'center',
      paddingBottom: 6,
      borderBottomWidth: 1,
      borderBottomColor: colors.border,
      marginBottom: 6,
    },
    colHeader: {
      fontSize: 11,
      fontWeight: '700',
      color: colors.textMuted,
      letterSpacing: 0.5,
    },
    itemRow: {
      flexDirection: 'row',
      alignItems: 'flex-start',
      paddingVertical: 5,
    },
    itemName: {
      fontSize: 12,
      fontWeight: '600',
      color: colors.textPrimary,
    },
    itemQty: {
      width: 44,
      textAlign: 'center',
      fontSize: 12,
      color: colors.textSecondary,
    },
    itemPrice: {
      width: 70,
      textAlign: 'right',
      fontSize: 12,
      color: colors.textMuted,
    },
    itemSubtotal: {
      width: 75,
      textAlign: 'right',
      fontSize: 12,
      fontWeight: '700',
      color: colors.textPrimary,
    },
    emptyItemsText: {
      textAlign: 'center',
      fontSize: 12,
      color: colors.textMuted,
      paddingVertical: 8,
    },
    breakdownSection: {
      gap: 4,
      paddingVertical: 4,
    },
    calcRow: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
    },
    calcLabel: {
      fontSize: 12,
      color: colors.textMuted,
    },
    calcVal: {
      fontSize: 12,
      fontWeight: '600',
      color: colors.textPrimary,
    },
    totalRow: {
      borderTopWidth: 1,
      borderBottomWidth: 1,
      borderColor: colors.border,
      paddingVertical: 8,
      marginVertical: 4,
    },
    totalLabel: {
      fontSize: 14,
      fontWeight: '800',
      color: colors.textPrimary,
      letterSpacing: 0.5,
    },
    totalVal: {
      fontSize: 16,
      fontWeight: '900',
      color: colors.primary,
    },
    receiptFooter: {
      alignItems: 'center',
      paddingTop: 8,
      paddingBottom: 4,
      gap: 2,
    },
    footerNote: {
      fontSize: 11,
      color: colors.textMuted,
      fontStyle: 'italic',
    },
    footerThanks: {
      fontSize: 12,
      fontWeight: '700',
      color: colors.textPrimary,
      letterSpacing: 0.5,
      marginTop: 2,
    },
    actionsFooter: {
      flexDirection: 'row',
      gap: 8,
      padding: 12,
      borderTopWidth: 1,
      borderTopColor: colors.border,
      backgroundColor: colors.surfaceAlt,
    },
    printBtn: {
      flex: 1,
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'center',
      backgroundColor: colors.primary,
      paddingVertical: 12,
      borderRadius: 12,
      gap: 6,
    },
    printBtnText: {
      color: '#FFFFFF',
      fontSize: 14,
      fontWeight: '700',
    },
    shareBtn: {
      flex: 1,
      flexDirection: 'row',
      alignItems: 'center',
      justifyContent: 'center',
      backgroundColor: colors.surface,
      borderWidth: 1,
      borderColor: colors.border,
      paddingVertical: 12,
      borderRadius: 12,
      gap: 6,
    },
    shareBtnText: {
      color: colors.textPrimary,
      fontSize: 14,
      fontWeight: '700',
    },
    doneBtn: {
      paddingHorizontal: 16,
      alignItems: 'center',
      justifyContent: 'center',
      backgroundColor: colors.surface,
      borderWidth: 1,
      borderColor: colors.border,
      paddingVertical: 12,
      borderRadius: 12,
    },
    doneBtnText: {
      color: colors.textSecondary,
      fontSize: 14,
      fontWeight: '600',
    },
  });

export const escapeHtml = (str?: string): string => {
  if (!str) return '';
  return str
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
};

export const generateReceiptHtml = (sale: Sale): string => {
  const itemsRows = sale.items && sale.items.length > 0
    ? sale.items.map((item) => `
      <tr>
        <td style="padding: 4px 0; text-align: left; vertical-align: top; font-size: 11px;">
          ${escapeHtml(item.product_name)}
        </td>
        <td style="padding: 4px 0; text-align: center; vertical-align: top; font-size: 11px;">
          ${item.quantity}
        </td>
        <td style="padding: 4px 0; text-align: right; vertical-align: top; font-size: 11px;">
          ₱${formatNumber(item.unit_price)}
        </td>
        <td style="padding: 4px 0; text-align: right; vertical-align: top; font-size: 11px; font-weight: bold;">
          ₱${formatNumber(item.subtotal)}
        </td>
      </tr>
    `).join('')
    : `<tr><td colspan="4" style="text-align: center; padding: 8px 0; color: #666; font-size: 11px;">No line items recorded</td></tr>`;

  return `
    <!DOCTYPE html>
    <html>
      <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no" />
        <style>
          @page {
            margin: 4mm;
            size: auto;
          }
          body {
            font-family: 'Courier New', Courier, monospace;
            color: #000000;
            background: #ffffff;
            margin: 0;
            padding: 12px;
            font-size: 12px;
            line-height: 1.35;
          }
          .center { text-align: center; }
          .bold { font-weight: bold; }
          .store-name { font-size: 16px; font-weight: 900; letter-spacing: 1px; margin-bottom: 2px; }
          .sub-header { font-size: 11px; margin-bottom: 2px; color: #333; }
          .tag { font-size: 11px; font-weight: bold; margin-top: 4px; }
          .divider { border-top: 1px dashed #000; margin: 8px 0; }
          .double-divider { border-top: 2px dashed #000; margin: 8px 0; }
          .meta-row { display: flex; justify-content: space-between; margin-bottom: 3px; font-size: 11px; }
          table { width: 100%; border-collapse: collapse; margin: 6px 0; font-size: 11px; }
          th { border-bottom: 1px dashed #000; padding: 4px 0; font-size: 10px; font-weight: bold; }
          .calc-row { display: flex; justify-content: space-between; margin-bottom: 3px; font-size: 11px; }
          .total-row { display: flex; justify-content: space-between; font-size: 14px; font-weight: 900; margin: 4px 0; }
          .footer { text-align: center; margin-top: 14px; font-size: 11px; line-height: 1.4; }
        </style>
      </head>
      <body>
        <div class="center">
          <div class="store-name">${escapeHtml(sale.store_name || 'SMARTSTOCK')}</div>
          <div class="sub-header">Smart Inventory & POS System</div>
          <div class="tag">CASH SALE SLIP</div>
        </div>

        <div class="double-divider"></div>

        <div class="meta-row"><span>Invoice:</span><span class="bold">${escapeHtml(sale.invoice_no)}</span></div>
        <div class="meta-row"><span>Date:</span><span>${formatReceiptDate(sale.created_at)}</span></div>
        <div class="meta-row"><span>Cashier:</span><span>${escapeHtml(sale.user?.name || 'Staff')}</span></div>
        <div class="meta-row"><span>Customer:</span><span>${escapeHtml(sale.customer_name || 'Walk-in Customer')}</span></div>
        ${sale.customer_id_no ? `<div class="meta-row"><span>Senior/PWD ID:</span><span>${escapeHtml(sale.customer_id_no)}</span></div>` : ''}

        <div class="divider"></div>

        <table>
          <thead>
            <tr>
              <th style="text-align: left; width: 44%;">ITEM</th>
              <th style="text-align: center; width: 14%;">QTY</th>
              <th style="text-align: right; width: 20%;">PRICE</th>
              <th style="text-align: right; width: 22%;">TOTAL</th>
            </tr>
          </thead>
          <tbody>
            ${itemsRows}
          </tbody>
        </table>

        <div class="divider"></div>

        <div class="calc-row"><span>Subtotal</span><span>₱${formatNumber(sale.subtotal)}</span></div>
        ${sale.discount_amount > 0 ? `<div class="calc-row"><span>Discount (${escapeHtml(sale.discount_type)})</span><span>-₱${formatNumber(sale.discount_amount)}</span></div>` : ''}
        ${sale.tax_amount > 0 ? `<div class="calc-row"><span>Tax / VAT</span><span>₱${formatNumber(sale.tax_amount)}</span></div>` : ''}

        <div class="double-divider"></div>
        <div class="total-row"><span>TOTAL AMOUNT</span><span>₱${formatNumber(sale.total_amount)}</span></div>
        <div class="double-divider"></div>

        <div class="calc-row"><span>Paid (${escapeHtml(sale.payment_method?.toUpperCase() || 'CASH')})</span><span>₱${formatNumber(sale.amount_tendered)}</span></div>
        <div class="calc-row"><span>Change</span><span>₱${formatNumber(sale.change_amount)}</span></div>
        ${sale.payment_reference ? `<div class="calc-row"><span>Reference #</span><span>${escapeHtml(sale.payment_reference)}</span></div>` : ''}

        <div class="divider"></div>

        <div class="footer">
          <div>Please keep this receipt for returns</div>
          <div class="bold" style="margin-top: 4px;">Thank you for your purchase!</div>
        </div>
      </body>
    </html>
  `;
};
