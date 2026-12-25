import React, { useState, useEffect, useRef } from 'react';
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
} from 'react-native';
import { Product, ProductsCRUDProps } from '../types/product';
import { ProductService, Category } from '../services/product';
import { useTheme } from '../theme/ThemeContext';
import { useToast } from '../components/ui/Toast';
import { ThemeColors } from '../theme';
import { AppIcon } from './ui/AppIcon';
import { CameraView, useCameraPermissions } from 'expo-camera';
import * as Haptics from 'expo-haptics';
import DateTimePicker from '@react-native-community/datetimepicker';
import { Platform } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useKeyboardHeight } from '../hooks/useKeyboardHeight';

// Weight/volume units that need an additional amount input
const WEIGHT_VOLUME_UNITS = ['kg', 'g', 'liters', 'ml'];

// Count/piece units that don't need amount
const COUNT_UNITS = ['pcs', 'packs', 'boxes', 'bottles', 'cans', 'slices'];

const ALL_UNITS = [...WEIGHT_VOLUME_UNITS, ...COUNT_UNITS];

const ProductsCRUD: React.FC<ProductsCRUDProps> = ({ 
  visible, 
  mode, 
  product, 
  onClose, 
  onSave,
}) => {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const { keyboardHeight } = useKeyboardHeight();
  const styles = createStyles(colors, insets);
  const toast = useToast();
  const formScrollRef = useRef<ScrollView>(null);
  const inputPositions = useRef<Record<string, number>>({});

  const scrollToInput = (key: string) => {
    setTimeout(() => {
      const y = inputPositions.current[key];
      if (y !== undefined && formScrollRef.current) {
        formScrollRef.current.scrollTo({ y: Math.max(0, y - 40), animated: true });
      }
    }, 150);
  };
  const [loading, setLoading] = useState<boolean>(false);
  const [categories, setCategories] = useState<Category[]>([]);
  const [formData, setFormData] = useState({
    name: '',
    category: '',
    category_id: 1,
    quantity: '',
    unit: '',
    unit_amount: '', // For weight/volume: the 1 in "2 1kg"
    unit_price: '',
    max_stock: '',
    min_stock: '',
    description: '',
    barcode: '',
    expiry_date: '',
  });
  const [showCategoryPicker, setShowCategoryPicker] = useState<boolean>(false);
  const [showUnitPicker, setShowUnitPicker] = useState<boolean>(false);
  const [showExpiryPicker, setShowExpiryPicker] = useState<boolean>(false);
  const [showScanner, setShowScanner] = useState<boolean>(false);
  const [permission, requestPermission] = useCameraPermissions();
  const lastScannedTime = useRef<number>(0);
  const lastScannedBarcode = useRef<string>('');
  const [formErrors, setFormErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    // Load categories dynamically from backend
    ProductService.getCategories()
      .then((loadedCats) => {
        if (loadedCats && loadedCats.length > 0) {
          setCategories(loadedCats);
        }
      })
      .catch(() => {});
  }, []);

  const isWeightVolumeUnit = (unit: string): boolean => {
    return WEIGHT_VOLUME_UNITS.includes(unit);
  };

  const handleBarcodeScanned = ({ data }: { data: string }) => {
    const code = (data || '').trim();
    if (!code) return;
    const now = Date.now();
    if (lastScannedBarcode.current === code && now - lastScannedTime.current < 3000) return;
    if (now - lastScannedTime.current < 800) return;
    lastScannedBarcode.current = code;
    lastScannedTime.current = now;

    try {
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
    } catch {}

    setFormData((prev) => ({ ...prev, barcode: code }));
    setShowScanner(false);
    toast.show(`Barcode scanned: ${code}`, 'success');
  };

  const toggleScanner = async () => {
    if (!showScanner) {
      if (!permission?.granted) {
        const res = await requestPermission();
        if (!res.granted) {
          Alert.alert('Camera Access', 'Camera permission is required to scan product barcodes.');
          return;
        }
      }
      setShowScanner(true);
    } else {
      setShowScanner(false);
    }
  };

  // Fill (edit/view) or clear (create) the form when the modal OPENS, not
  // when mode/product change. This component stays mounted while hidden,
  // so keying the reset off prop changes left the previous product's
  // values sitting in the fields on back-to-back opens (Add -> save -> Add
  // again showed the just-added product, because mode/product were already
  // 'create'/null and the effect never re-fired). Tracking the visible
  // rising edge also stops a late categories load from wiping a form the
  // user is halfway through typing.
  const wasVisibleRef = useRef(false);

  useEffect(() => {
    const justOpened = visible && !wasVisibleRef.current;
    wasVisibleRef.current = visible;
    if (!justOpened) {
      return;
    }

    setShowCategoryPicker(false);
    setShowUnitPicker(false);
    setShowExpiryPicker(false);
    setShowScanner(false);

    if ((mode === 'edit' || mode === 'view') && product) {
      const categoryName = typeof product.category === 'object' 
        ? (product.category as any)?.name || ''
        : product.category || '';
      
      const categoryId = product.category_id 
        ? product.category_id 
        : typeof product.category === 'object' 
          ? (product.category as any)?.id || 0 
          : categories.find(c => c.name.toLowerCase() === categoryName.toLowerCase())?.id || 0;

      // Parse unit to extract amount for weight/volume
      let unitAmount = '';
      let unitName = product.unit || '';
      
      if (product.unit && isWeightVolumeUnit(product.unit)) {
        unitAmount = (product as any).unit_amount || '';
      }

      setFormData({
        name: product.name || '',
        category: categoryName,
        category_id: categoryId,
        quantity: (product.quantity || 0).toString(),
        unit: unitName,
        unit_amount: unitAmount,
        unit_price: (product.unit_price || 0).toString(),
        max_stock: (product.max_stock || 0).toString(),
        min_stock: (product.min_stock || 0).toString(),
        description: product.description || '',
        barcode: product.barcode || '',
        expiry_date: product.expiry_date ? product.expiry_date.substring(0, 10) : '',
      });
    } else if (mode === 'create') {
      resetForm();
    }
  }, [visible, mode, product, categories]);

  const resetForm = () => {
    setFormData({
      name: '',
      category: '',
      category_id: categories[0]?.id || 0,
      quantity: '',
      unit: '',
      unit_amount: '',
      unit_price: '',
      max_stock: '',
      min_stock: '',
      description: '',
      barcode: '',
      expiry_date: '',
    });
    setFormErrors({});
  };

  const handleExpiryChange = (_event: any, selectedDate?: Date) => {
    setShowExpiryPicker(Platform.OS === 'ios');
    if (selectedDate) {
      setFormData((prev) => ({ ...prev, expiry_date: selectedDate.toISOString().substring(0, 10) }));
    }
  };

  const formatNumberSafe = (num: number | undefined | null): string => {
    if (num === undefined || num === null) return '0.00';
    const value = Number(num);
    if (isNaN(value)) return '0.00';
    return value.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  };

  const validateForm = (): boolean => {
    const errors: Record<string, string> = {};
    
    if (!formData.name.trim()) errors.name = 'Product name is required';
    if (!formData.category) errors.category = 'Category is required';
    if (!formData.quantity || parseInt(formData.quantity) < 0) errors.quantity = 'Valid quantity is required';
    if (!formData.unit) errors.unit = 'Unit is required';
    if (isWeightVolumeUnit(formData.unit) && !formData.unit_amount) {
      errors.unit_amount = 'Unit amount is required for weight/volume';
    }
    if (!formData.unit_price || parseFloat(formData.unit_price) <= 0) errors.unit_price = 'Valid price is required';
    
    setFormErrors(errors);
    return Object.keys(errors).length === 0;
  };

  const savingRef = useRef<boolean>(false);

  const handleSave = async () => {
    if (mode === 'view') return;
    // Re-entry guard: onSave performs the parent's async API call. It
    // used to be fired un-awaited after a fake 300ms delay, so a second
    // tap (or a slow network) could submit the same product twice.
    if (savingRef.current) return;

    if (!validateForm()) return;

    savingRef.current = true;
    setLoading(true);

    try {

      // Build the unit string
      let unitString = formData.unit;
      if (isWeightVolumeUnit(formData.unit) && formData.unit_amount) {
        unitString = `${formData.unit_amount}${formData.unit}`; // e.g., "1kg", "500ml"
      }

      const matchedCategory = categories.find(
        c => c.name.toLowerCase() === formData.category.toLowerCase()
      );
      // Never invent a category id: the old `|| 1` fallback filed new
      // products under whatever real category owned id 1 whenever the
      // category list had not loaded (e.g. offline).
      const chosenCatId = formData.category_id || matchedCategory?.id || 0;
      if (!chosenCatId) {
        toast.show('Please choose a category — if none are listed, reconnect and reopen this form', 'error');
        return;
      }

      const savedProduct: Product = {
        id: mode === 'create' ? Date.now() : product!.id,
        name: formData.name.trim(),
        category: { id: chosenCatId, name: formData.category },
        category_id: chosenCatId,
        quantity: parseInt(formData.quantity) || 0,
        unit: unitString,
        unit_price: parseFloat(formData.unit_price) || 0,
        max_stock: parseInt(formData.max_stock) || 100,
        min_stock: parseInt(formData.min_stock) || 10,
        description: formData.description.trim(),
        barcode: formData.barcode || undefined,
        expiry_date: formData.expiry_date || undefined,
        created_at: mode === 'create' ? new Date().toISOString() : product!.created_at,
      };

      await onSave(savedProduct);
    } catch (error) {
      toast.show('Failed to save product', 'error');
    } finally {
      savingRef.current = false;
      setLoading(false);
    }
  };

  const renderViewMode = () => {
    if (!product) return null;

    const categoryName = typeof product.category === 'object' 
      ? (product.category as any)?.name || 'Unknown'
      : product.category || 'Unknown';

    const quantity = product.quantity || 0;
    const unitPrice = product.unit_price || 0;
    const maxStock = product.max_stock || 0;
    const minStock = product.min_stock || 0;
    const totalValue = quantity * unitPrice;

    const getStatusColor = () => {
      if (quantity === 0) return '#ef4444';
      if (quantity <= minStock) return '#f97316';
      if (quantity <= maxStock * 0.5) return '#f59e0b';
      return '#10b981';
    };

    const getStatusText = () => {
      if (quantity === 0) return 'Out of Stock';
      if (quantity <= minStock) return 'Low Stock';
      if (quantity <= maxStock * 0.5) return 'Medium';
      return 'In Stock';
    };

    return (
      <ScrollView showsVerticalScrollIndicator={false}>
        <View style={styles.viewContainer}>
          <View style={styles.viewHeader}>
            <Text style={styles.viewTitle}>{product.name || 'Unknown'}</Text>
            <View style={[styles.statusBadge, { backgroundColor: getStatusColor() + '20' }]}>
              <Text style={[styles.statusBadgeText, { color: getStatusColor() }]}>
                {getStatusText()}
              </Text>
            </View>
          </View>

          <View style={styles.viewDetails}>
            <View style={styles.viewDetailRow}>
              <Text style={styles.viewDetailLabel}>Category</Text>
              <Text style={styles.viewDetailValue}>{categoryName}</Text>
            </View>
            <View style={styles.viewDetailRow}>
              <Text style={styles.viewDetailLabel}>Quantity</Text>
              <Text style={styles.viewDetailValue}>{quantity} × {product.unit || 'pcs'}</Text>
            </View>
            <View style={styles.viewDetailRow}>
              <Text style={styles.viewDetailLabel}>Unit Price</Text>
              <Text style={styles.viewDetailValue}>₱{formatNumberSafe(unitPrice)}</Text>
            </View>
            <View style={styles.viewDetailRow}>
              <Text style={styles.viewDetailLabel}>Total Value</Text>
              <Text style={styles.viewDetailValue}>₱{formatNumberSafe(totalValue)}</Text>
            </View>
            <View style={styles.viewDetailRow}>
              <Text style={styles.viewDetailLabel}>Min Stock</Text>
              <Text style={styles.viewDetailValue}>{minStock}</Text>
            </View>
            <View style={styles.viewDetailRow}>
              <Text style={styles.viewDetailLabel}>Max Stock</Text>
              <Text style={styles.viewDetailValue}>{maxStock}</Text>
            </View>
            {product.barcode ? (
              <View style={styles.viewDetailRow}>
                <Text style={styles.viewDetailLabel}>Barcode</Text>
                <Text style={styles.viewDetailValue}>{product.barcode}</Text>
              </View>
            ) : null}
            {product.description ? (
              <View style={styles.viewDetailRow}>
                <Text style={styles.viewDetailLabel}>Description</Text>
                <Text style={styles.viewDetailValue}>{product.description}</Text>
              </View>
            ) : null}
          </View>
        </View>
      </ScrollView>
    );
  };

const renderFormMode = () => (
  <ScrollView 
    ref={formScrollRef}
    showsVerticalScrollIndicator={false} 
    keyboardShouldPersistTaps="handled"
    contentContainerStyle={{ paddingBottom: Math.max(insets.bottom, 16) + 60 + (Platform.OS === 'android' ? keyboardHeight : 0) }}
  >
    <View style={styles.formContainer}>
      <View style={styles.inputGroup} onLayout={(e) => { inputPositions.current['name'] = e.nativeEvent.layout.y; }}>
        <Text style={styles.label}>Product Name *</Text>
        <TextInput
          style={[styles.input, formErrors.name && styles.inputError]}
          placeholder="Enter product name"
          placeholderTextColor="#9ca3af"
          value={formData.name}
          onFocus={() => scrollToInput('name')}
          onChangeText={(text) => {
            setFormData({...formData, name: text});
            if (formErrors.name) setFormErrors({...formErrors, name: ''});
          }}
        />
        {formErrors.name && <Text style={styles.errorText}>{formErrors.name}</Text>}
      </View>

      {/* Category Picker */}
      <View style={styles.inputGroup}>
        <Text style={styles.label}>Category *</Text>
        <TouchableOpacity 
          style={[styles.pickerButton, formErrors.category && styles.inputError]}
          onPress={() => setShowCategoryPicker(!showCategoryPicker)}
        >
          <Text style={formData.category ? styles.pickerText : styles.pickerPlaceholder}>
            {formData.category || 'Select category'}
          </Text>
          <Text style={{ color: colors.textSecondary }}>▼</Text>
        </TouchableOpacity>
        {formErrors.category && <Text style={styles.errorText}>{formErrors.category}</Text>}
        {showCategoryPicker && (
          <View style={styles.inlinePickerContainer}>
            <ScrollView style={styles.inlinePickerScroll} nestedScrollEnabled={true}>
              {categories.map((cat) => (
                <TouchableOpacity
                  key={cat.id || cat.name}
                  style={[
                    styles.inlinePickerItem,
                    formData.category_id === cat.id && styles.inlinePickerItemActive
                  ]}
                  onPress={() => {
                    setFormData({...formData, category: cat.name, category_id: cat.id});
                    setShowCategoryPicker(false);
                    if (formErrors.category) setFormErrors({...formErrors, category: ''});
                  }}
                >
                  <Text style={[
                    styles.inlinePickerItemText,
                    formData.category_id === cat.id && styles.inlinePickerItemTextActive
                  ]}>
                    {cat.name}
                  </Text>
                  {formData.category_id === cat.id && (
                    <AppIcon name="checkmark" size={16} color={colors.primary} />
                  )}
                </TouchableOpacity>
              ))}
            </ScrollView>
          </View>
        )}
      </View>

      <View style={styles.row}>
        <View style={[styles.inputGroup, { flex: 1, marginRight: 8 }]} onLayout={(e) => { inputPositions.current['quantity'] = e.nativeEvent.layout.y; }}>
          <Text style={styles.label}>Quantity *</Text>
          <TextInput
            style={[styles.input, formErrors.quantity && styles.inputError]}
            placeholder="0"
            placeholderTextColor="#9ca3af"
            value={formData.quantity}
            onFocus={() => scrollToInput('quantity')}
            onChangeText={(text) => {
              setFormData({...formData, quantity: text});
              if (formErrors.quantity) setFormErrors({...formErrors, quantity: ''});
            }}
            keyboardType="numeric"
          />
          {formErrors.quantity && <Text style={styles.errorText}>{formErrors.quantity}</Text>}
        </View>

        {/* Unit Picker */}
        <View style={[styles.inputGroup, { flex: 1, marginLeft: 8 }]}>
          <Text style={styles.label}>Unit *</Text>
          <TouchableOpacity 
            style={[styles.pickerButton, formErrors.unit && styles.inputError]}
            onPress={() => setShowUnitPicker(!showUnitPicker)}
          >
            <Text style={formData.unit ? styles.pickerText : styles.pickerPlaceholder}>
              {formData.unit || 'Select unit'}
            </Text>
            <Text style={{ color: colors.textSecondary }}>▼</Text>
          </TouchableOpacity>
          {formErrors.unit && <Text style={styles.errorText}>{formErrors.unit}</Text>}
          {showUnitPicker && (
            <View style={styles.inlinePickerContainer}>
              <ScrollView style={styles.inlinePickerScroll} nestedScrollEnabled={true}>
                <Text style={styles.pickerSectionTitle}>Weight/Volume</Text>
                {WEIGHT_VOLUME_UNITS.map((unit) => (
                  <TouchableOpacity
                    key={unit}
                    style={[
                      styles.inlinePickerItem,
                      formData.unit === unit && styles.inlinePickerItemActive
                    ]}
                    onPress={() => {
                      setFormData({...formData, unit: unit, unit_amount: ''});
                      setShowUnitPicker(false);
                      if (formErrors.unit) setFormErrors({...formErrors, unit: ''});
                    }}
                  >
                    <Text style={[
                      styles.inlinePickerItemText,
                      formData.unit === unit && styles.inlinePickerItemTextActive
                    ]}>
                      {unit}
                    </Text>
                    {formData.unit === unit && (
                      <AppIcon name="checkmark" size={16} color={colors.primary} />
                    )}
                  </TouchableOpacity>
                ))}
                <Text style={styles.pickerSectionTitle}>Count/Piece</Text>
                {COUNT_UNITS.map((unit) => (
                  <TouchableOpacity
                    key={unit}
                    style={[
                      styles.inlinePickerItem,
                      formData.unit === unit && styles.inlinePickerItemActive
                    ]}
                    onPress={() => {
                      setFormData({...formData, unit: unit, unit_amount: ''});
                      setShowUnitPicker(false);
                      if (formErrors.unit) setFormErrors({...formErrors, unit: ''});
                    }}
                  >
                    <Text style={[
                      styles.inlinePickerItemText,
                      formData.unit === unit && styles.inlinePickerItemTextActive
                    ]}>
                      {unit}
                    </Text>
                    {formData.unit === unit && (
                      <AppIcon name="checkmark" size={16} color={colors.primary} />
                    )}
                  </TouchableOpacity>
                ))}
              </ScrollView>
            </View>
          )}
        </View>
      </View>

        {/* Conditional Unit Amount Input for Weight/Volume */}
        {isWeightVolumeUnit(formData.unit) && (
          <View style={styles.inputGroup}>
            <Text style={styles.label}>Unit Amount *</Text>
            <View style={styles.unitAmountRow}>
              <TextInput
                style={[styles.input, { flex: 1 }, formErrors.unit_amount && styles.inputError]}
                placeholder="e.g., 1, 500, 2.5"
                placeholderTextColor="#9ca3af"
                value={formData.unit_amount}
                onChangeText={(text) => {
                  setFormData({...formData, unit_amount: text});
                  if (formErrors.unit_amount) setFormErrors({...formErrors, unit_amount: ''});
                }}
                keyboardType="decimal-pad"
              />
              <Text style={styles.unitLabel}>{formData.unit}</Text>
            </View>
            {formErrors.unit_amount && <Text style={styles.errorText}>{formErrors.unit_amount}</Text>}
            <Text style={styles.helpText}>
              Example: {formData.quantity || 0} {formData.unit_amount || '1'}{formData.unit} total
            </Text>
          </View>
        )}

        <View style={styles.row}>
          <View style={[styles.inputGroup, { flex: 1, marginRight: 8 }]} onLayout={(e) => { inputPositions.current['unit_price'] = e.nativeEvent.layout.y; }}>
            <Text style={styles.label}>Unit Price (₱) *</Text>
            <TextInput
              style={[styles.input, formErrors.unit_price && styles.inputError]}
              placeholder="0.00"
              placeholderTextColor="#9ca3af"
              value={formData.unit_price}
              onFocus={() => scrollToInput('unit_price')}
              onChangeText={(text) => {
                setFormData({...formData, unit_price: text});
                if (formErrors.unit_price) setFormErrors({...formErrors, unit_price: ''});
              }}
              keyboardType="decimal-pad"
            />
            {formErrors.unit_price && <Text style={styles.errorText}>{formErrors.unit_price}</Text>}
          </View>
          <View style={[styles.inputGroup, { flex: 1, marginLeft: 8 }]} onLayout={(e) => { inputPositions.current['min_stock'] = e.nativeEvent.layout.y; }}>
            <Text style={styles.label}>Min Stock</Text>
            <TextInput
              style={styles.input}
              placeholder="10"
              placeholderTextColor="#9ca3af"
              value={formData.min_stock}
              onFocus={() => scrollToInput('min_stock')}
              onChangeText={(text) => setFormData({...formData, min_stock: text})}
              keyboardType="numeric"
            />
          </View>
        </View>

        <View style={styles.inputGroup} onLayout={(e) => { inputPositions.current['max_stock'] = e.nativeEvent.layout.y; }}>
          <Text style={styles.label}>Max Stock</Text>
          <TextInput
            style={styles.input}
            placeholder="100"
            placeholderTextColor="#9ca3af"
            value={formData.max_stock}
            onFocus={() => scrollToInput('max_stock')}
            onChangeText={(text) => setFormData({...formData, max_stock: text})}
            keyboardType="numeric"
          />
        </View>

        {/* Expiry Date */}
        <View style={styles.inputGroup}>
          <Text style={styles.label}>Expiry Date</Text>
          <TouchableOpacity
            style={styles.pickerButton}
            onPress={() => setShowExpiryPicker(true)}
          >
            <Text style={formData.expiry_date ? styles.pickerText : styles.pickerPlaceholder}>
              {formData.expiry_date || 'Set expiry (optional)'}
            </Text>
            <AppIcon name="calendar-outline" size={18} color={colors.textSecondary} />
          </TouchableOpacity>
          {formData.expiry_date ? (
            <TouchableOpacity onPress={() => setFormData({...formData, expiry_date: ''})}>
              <Text style={styles.helpText}>Tap to clear expiry date</Text>
            </TouchableOpacity>
          ) : null}
        </View>
        {showExpiryPicker && (
          <DateTimePicker
            value={formData.expiry_date ? new Date(formData.expiry_date + 'T00:00:00') : new Date()}
            mode="date"
            display={Platform.OS === 'ios' ? 'spinner' : 'default'}
            themeVariant={colors.background === '#0E1512' ? 'dark' : 'light'}
            textColor={colors.textPrimary}
            onChange={handleExpiryChange}
          />
        )}

        <View style={styles.inputGroup} onLayout={(e) => { inputPositions.current['description'] = e.nativeEvent.layout.y; }}>
          <Text style={styles.label}>Description</Text>
          <TextInput
            style={[styles.input, styles.textArea]}
            placeholder="Product description (optional)"
            placeholderTextColor="#9ca3af"
            value={formData.description}
            onFocus={() => scrollToInput('description')}
            onChangeText={(text) => setFormData({...formData, description: text})}
            multiline
            numberOfLines={3}
          />
        </View>

        {/* Barcode */}
        <View style={styles.inputGroup} onLayout={(e) => { inputPositions.current['barcode'] = e.nativeEvent.layout.y; }}>
          <Text style={styles.label}>Barcode</Text>
          <View style={styles.barcodeInputRow}>
            <TextInput
              style={[styles.input, { flex: 1 }]}
              placeholder="Scan or enter barcode (optional)"
              placeholderTextColor="#9ca3af"
              value={formData.barcode}
              onFocus={() => scrollToInput('barcode')}
              onChangeText={(text) => setFormData({...formData, barcode: text})}
              autoCapitalize="none"
            />
            <TouchableOpacity
              style={[styles.barcodeScanBtn, showScanner && styles.barcodeScanBtnActive]}
              onPress={toggleScanner}
              activeOpacity={0.8}
            >
              <AppIcon name={showScanner ? 'close' : 'barcode-outline'} size={18} color="#FFFFFF" />
              <Text style={styles.barcodeScanBtnText}>{showScanner ? 'Close' : 'Scan'}</Text>
            </TouchableOpacity>
          </View>

          {/* Inline Scanner Viewfinder (Same as POS Screen) */}
          {showScanner && (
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
                onPress={() => setShowScanner(false)}
              >
                <AppIcon name="close" size={16} color="#FFFFFF" />
              </TouchableOpacity>
            </View>
          )}
        </View>

        <View style={styles.modalActions}>
          <TouchableOpacity style={styles.cancelBtn} onPress={onClose}>
            <Text style={styles.cancelBtnText}>Cancel</Text>
          </TouchableOpacity>
          <TouchableOpacity style={styles.saveBtn} onPress={handleSave} disabled={loading}>
            {loading ? (
              <ActivityIndicator size="small" color="#fff" />
            ) : (
              <Text style={styles.saveBtnText}>
                {mode === 'create' ? 'Create Product' : 'Update Product'}
              </Text>
            )}
          </TouchableOpacity>
        </View>
      </View>
    </ScrollView>
  );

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
              {mode === 'create' ? 'Add Product' : mode === 'edit' ? 'Edit Product' : 'Product Details'}
            </Text>
            <View style={{ width: 32 }} />
          </View>
          {mode === 'view' ? renderViewMode() : renderFormMode()}
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
};
const createStyles = (colors: ThemeColors, insets: { top: number; bottom: number }) =>
  StyleSheet.create({
  modalContainer: { flex: 1, backgroundColor: colors.background },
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
  modalCloseBtn: { fontSize: 24, color: colors.textSecondary, width: 32 },
  modalTitle: { fontSize: 18, fontWeight: '700', color: colors.textPrimary },
  formContainer: { padding: 20 },
  inputGroup: { marginBottom: 16 },
  label: { fontSize: 14, fontWeight: '600', color: colors.textSecondary, marginBottom: 8 },
  input: {
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 10,
    paddingHorizontal: 14,
    paddingVertical: 12,
    fontSize: 15,
    color: colors.textPrimary,
  },
  inputError: { borderColor: '#ef4444' },
  errorText: { color: colors.danger, fontSize: 12, marginTop: 4 },
  textArea: { height: 80, textAlignVertical: 'top' },
  row: { flexDirection: 'row' },
  pickerButton: {
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 10,
    paddingHorizontal: 14,
    paddingVertical: 12,
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  pickerText: { fontSize: 15, color: colors.textPrimary },
  pickerPlaceholder: { fontSize: 15, color: colors.textPlaceholder },
  pickerList: {
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 10,
    marginTop: 4,
    maxHeight: 200,
  },
  pickerItem: {
    paddingHorizontal: 14,
    paddingVertical: 12,
    borderBottomWidth: 1,
    borderBottomColor: colors.borderLight,
  },
  unitAmountRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  unitLabel: {
    fontSize: 16,
    fontWeight: '600',
    color: colors.textSecondary,
    minWidth: 40,
  },
  helpText: {
    fontSize: 12,
    color: colors.textPlaceholder,
    marginTop: 4,
    fontStyle: 'italic',
  },

  pickerItemText: { fontSize: 15, color: colors.textSecondary },
  modalActions: { flexDirection: 'row', gap: 12, marginTop: 20 },
  cancelBtn: {
    flex: 1,
    paddingVertical: 16,
    borderRadius: 10,
    backgroundColor: colors.surfaceAlt,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: colors.border,
  },
  cancelBtnText: { fontSize: 16, fontWeight: '600', color: colors.textSecondary },
  saveBtn: {
    flex: 1,
    paddingVertical: 16,
    borderRadius: 10,
    backgroundColor: colors.primary,
    alignItems: 'center',
  },
  saveBtnText: { fontSize: 16, fontWeight: '600', color: '#ffffff' },
  viewContainer: { padding: 20 },
  viewHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'flex-start',
    marginBottom: 24,
  },
  viewTitle: { fontSize: 24, fontWeight: '700', color: colors.textPrimary, flex: 1, marginRight: 12 },
  statusBadge: { paddingHorizontal: 10, paddingVertical: 4, borderRadius: 12 },
  statusBadgeText: { fontSize: 11, fontWeight: '600' },
  viewDetails: { backgroundColor: colors.surface, borderRadius: 12, padding: 16 },
  viewDetailRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    paddingVertical: 12,
    borderBottomWidth: 1,
    borderBottomColor: colors.borderLight,
  },

  inlinePickerContainer: {
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 10,
    marginTop: 6,
    overflow: 'hidden',
  },
  inlinePickerScroll: {
    maxHeight: 180,
  },
  inlinePickerItem: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingHorizontal: 14,
    paddingVertical: 11,
    borderBottomWidth: 1,
    borderBottomColor: colors.borderLight,
  },
  inlinePickerItemActive: {
    backgroundColor: 'rgba(45, 95, 63, 0.08)',
  },
  inlinePickerItemText: {
    fontSize: 14,
    color: colors.textPrimary,
  },
  inlinePickerItemTextActive: {
    color: colors.primary,
    fontWeight: '700',
  },
  pickerSectionTitle: {
    fontSize: 11,
    fontWeight: '700',
    color: colors.textPlaceholder,
    paddingHorizontal: 14,
    paddingVertical: 6,
    backgroundColor: colors.surfaceAlt,
    textTransform: 'uppercase',
    letterSpacing: 0.5,
  },

  viewDetailLabel: { fontSize: 14, color: colors.textMuted, fontWeight: '500' },
  viewDetailValue: { fontSize: 14, color: colors.textPrimary, fontWeight: '600', flex: 1, textAlign: 'right' },
  barcodeInputRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  barcodeScanBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.primary,
    paddingHorizontal: 16,
    height: 48,
    borderRadius: 10,
    gap: 6,
  },
  barcodeScanBtnActive: {
    backgroundColor: colors.danger,
  },
  barcodeScanBtnText: {
    color: '#ffffff',
    fontSize: 14,
    fontWeight: '700',
  },
  cameraBox: {
    height: 180,
    marginTop: 10,
    borderRadius: 14,
    overflow: 'hidden',
    position: 'relative',
    borderWidth: 1,
    borderColor: colors.border,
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
    backgroundColor: 'rgba(0,0,0,0.6)',
    width: 28,
    height: 28,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
  },
});

export default ProductsCRUD;