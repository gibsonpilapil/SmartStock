// src/components/ui/BottomSheetPicker.tsx
// Slides a full-width bottom sheet panel up from the bottom with grab handle and backdrop dismiss.

import React from 'react';
import {
  View,
  Text,
  Modal,
  TouchableOpacity,
  StyleSheet,
  ScrollView,
  Platform,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useTheme } from '../../theme/ThemeContext';
import { ThemeColors } from '../../theme';
import { AppIcon } from './AppIcon';

interface BottomSheetPickerProps {
  visible: boolean;
  title: string;
  options: string[];
  selected?: string;
  onSelect: (value: string) => void;
  onClose: () => void;
}

export const BottomSheetPicker: React.FC<BottomSheetPickerProps> = ({
  visible,
  title,
  options,
  selected,
  onSelect,
  onClose,
}) => {
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const styles = createStyles(colors);

  const handleSelect = (value: string) => {
    onSelect(value);
    onClose();
  };

  if (!visible) return null;

  return (
    <Modal
      visible={visible}
      transparent
      animationType="slide"
      statusBarTranslucent={true}
      onRequestClose={onClose}
    >
      <TouchableOpacity
        style={styles.sheetOverlay}
        activeOpacity={1}
        onPress={onClose}
      >
        <TouchableOpacity
          style={[
            styles.sheetContainer,
            { paddingBottom: insets.bottom > 0 ? insets.bottom + 12 : 28 },
          ]}
          activeOpacity={1}
        >
          <View style={styles.sheetHandle} />
          <View style={styles.sheetContent}>
            <Text style={styles.sheetTitle}>{title}</Text>
            <ScrollView
              style={styles.sheetScroll}
              showsVerticalScrollIndicator={false}
              nestedScrollEnabled
            >
              {options.map((opt) => {
                const isActive = opt === selected;
                return (
                  <TouchableOpacity
                    key={opt}
                    style={[styles.sheetOption, isActive && styles.sheetOptionActive]}
                    onPress={() => handleSelect(opt)}
                    activeOpacity={0.7}
                  >
                    <Text style={[styles.sheetOptionText, isActive && styles.sheetOptionTextActive]}>
                      {opt}
                    </Text>
                    {isActive && <AppIcon name="checkmark" size={18} color={colors.primary} />}
                  </TouchableOpacity>
                );
              })}
            </ScrollView>
          </View>
        </TouchableOpacity>
      </TouchableOpacity>
    </Modal>
  );
};

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
    sheetOverlay: {
      flex: 1,
      backgroundColor: colors.overlay,
      justifyContent: 'flex-end',
    },
    sheetContainer: {
      backgroundColor: colors.surface,
      borderTopLeftRadius: 24,
      borderTopRightRadius: 24,
      borderWidth: 1,
      borderColor: colors.border,
      maxHeight: '70%',
      shadowColor: '#000000',
      shadowOffset: { width: 0, height: -4 },
      shadowOpacity: 0.1,
      shadowRadius: 12,
      elevation: 10,
    },
    sheetHandle: {
      width: 36,
      height: 4,
      backgroundColor: colors.border,
      borderRadius: 2,
      alignSelf: 'center',
      marginTop: 12,
      marginBottom: 6,
    },
    sheetContent: {
      paddingHorizontal: 20,
      paddingTop: 8,
    },
    sheetTitle: {
      fontSize: 15,
      fontWeight: '700',
      color: colors.textPrimary,
      marginBottom: 12,
    },
    sheetScroll: {
      maxHeight: 320,
    },
    sheetOption: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      paddingVertical: 14,
      paddingHorizontal: 12,
      borderRadius: 10,
      marginBottom: 4,
      borderBottomWidth: 1,
      borderBottomColor: colors.borderLight,
    },
    sheetOptionActive: {
      backgroundColor: colors.primary + '14',
    },
    sheetOptionText: {
      fontSize: 15,
      color: colors.textPrimary,
      fontWeight: '500',
    },
    sheetOptionTextActive: {
      color: colors.primary,
      fontWeight: '700',
    },
  });
