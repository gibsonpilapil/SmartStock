import React from 'react';
import {
  View,
  StyleSheet,
} from 'react-native';
import Header from './Header';
import BottomNavBar from './BottomNavBar';
import { RootStackParamList } from '../types/navigation';
import { useTheme } from '../theme/ThemeContext';

interface MainLayoutProps {
  children: React.ReactNode;
  title?: string;
  activeRoute?: keyof RootStackParamList;
  hideBottomNav?: boolean;
  showBack?: boolean;
  onBack?: () => void;
}

const MainLayout: React.FC<MainLayoutProps> = ({ 
  children, 
  title,
  activeRoute,
  hideBottomNav = false,
  showBack = false,
  onBack,
}) => {
  const { colors } = useTheme();

  return (
    <View style={[styles.container, { backgroundColor: colors.background }]}>
      <Header title={title} showBack={showBack} onBack={onBack} />

      <View style={[styles.content, { backgroundColor: colors.background }]}>
        {children}
      </View>

      {!hideBottomNav && <BottomNavBar activeRoute={activeRoute} />}
    </View>
  );
};

const styles = StyleSheet.create({
  container: {
    flex: 1,
  },
  content: {
    flex: 1,
  },
});

export default MainLayout; 