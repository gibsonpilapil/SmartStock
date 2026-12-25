// src/components/ui/AppIcon.tsx
// Thin wrapper over Ionicons so call sites stay theme-clean.
// Usage: <AppIcon name="grid-outline" size={22} color={colors.primary} />

import React from 'react';
import { StyleProp, TextStyle } from 'react-native';
import { Ionicons } from '@expo/vector-icons';

type AppIconProps = {
  name: keyof typeof Ionicons.glyphMap;
  size?: number;
  color?: string;
  style?: StyleProp<TextStyle>;
};

export const AppIcon: React.FC<AppIconProps> = ({ name, size = 20, color = '#374151', style }) => {
  return <Ionicons name={name} size={size} color={color} style={style} />;
};
