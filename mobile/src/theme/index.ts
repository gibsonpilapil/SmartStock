// src/theme/index.ts
// Single source of truth for the app's design system.
// Colors are split into light/dark palettes with identical keys,
// so any screen can switch themes without conditional styling.

export const lightColors = {
  // Surfaces
  background: '#F6F8F7',
  surface: '#FFFFFF',
  surfaceAlt: '#F3F4F6',
  headerBg: '#2D5F3F',

  // Borders
  border: '#E5E7EB',
  borderLight: '#F3F4F6',

  // Text
  textPrimary: '#1F2937',
  textSecondary: '#374151',
  textMuted: '#6B7280',
  textPlaceholder: '#9CA3AF',
  textOnHeader: '#FFFFFF',

  // Brand
  primary: '#2D5F3F',
  primaryDark: '#234A32',
  primaryLight: '#7FB89A',

  // Status
  success: '#16A34A',
  warning: '#D97706',
  danger: '#DC2626',
  info: '#2563EB',

  // Status badge pairs
  successBg: '#DCFCE7',
  successText: '#15803D',
  warningBg: '#FEF3C7',
  warningText: '#B45309',
  dangerBg: '#FEE2E2',
  dangerText: '#B91C1C',
  infoBg: '#DBEAFE',
  infoText: '#1D4ED8',

  // Misc
  overlay: 'rgba(0, 0, 0, 0.45)',
  inputBg: '#FFFFFF',
  skeleton: '#E5E7EB',
};

export const darkColors = {
  // Surfaces
  background: '#0E1512',
  surface: '#18211C',
  surfaceAlt: '#1F2B24',
  headerBg: '#141D18',

  // Borders
  border: '#2B3A31',
  borderLight: '#22302A',

  // Text
  textPrimary: '#ECF2EE',
  textSecondary: '#C4D2CA',
  textMuted: '#8BA295',
  textPlaceholder: '#64766D',
  textOnHeader: '#FFFFFF',

  // Brand
  primary: '#4A9169',
  primaryDark: '#3A7554',
  primaryLight: '#6FB894',

  // Status
  success: '#34D399',
  warning: '#FBBF24',
  danger: '#F87171',
  info: '#60A5FA',

  // Status badge pairs (translucent surfaces)
  successBg: 'rgba(52, 211, 153, 0.15)',
  successText: '#6EE7B7',
  warningBg: 'rgba(251, 191, 36, 0.15)',
  warningText: '#FCD34D',
  dangerBg: 'rgba(248, 113, 113, 0.15)',
  dangerText: '#FCA5A5',
  infoBg: 'rgba(96, 165, 250, 0.15)',
  infoText: '#93C5FD',

  // Misc
  overlay: 'rgba(0, 0, 0, 0.65)',
  inputBg: '#1F2B24',
  skeleton: '#22302A',
};

export type ThemeColors = typeof lightColors;

export const spacing = {
  xs: 4,
  sm: 8,
  md: 12,
  lg: 16,
  xl: 20,
  xxl: 24,
  xxxl: 32,
} as const;

export const radius = {
  sm: 8,
  md: 12,
  lg: 16,
  round: 999,
} as const;

export const shadow = (colors: ThemeColors) => ({
  sm: {
    shadowColor: '#000000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.06,
    shadowRadius: 2,
    elevation: 1,
  },
  md: {
    shadowColor: '#000000',
    shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.1,
    shadowRadius: 6,
    elevation: 3,
  },
  drawer: {
    shadowColor: colors.primary,
    shadowOffset: { width: 2, height: 0 },
    shadowOpacity: 0.25,
    shadowRadius: 10,
    elevation: 10,
  },
});

export const typography = {
  title: { fontSize: 20, fontWeight: '700' as const },
  heading: { fontSize: 16, fontWeight: '700' as const },
  body: { fontSize: 14, fontWeight: '400' as const },
  caption: { fontSize: 12, fontWeight: '500' as const },
  tiny: { fontSize: 10, fontWeight: '600' as const },
};
