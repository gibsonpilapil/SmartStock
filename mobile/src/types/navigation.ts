export type RootStackParamList = {
  Login: undefined;
  ChangePassword: undefined;
  Dashboard: undefined;
  POS: { clearCart?: boolean; updatedCart?: Array<{ product: any; quantity: number }> } | undefined;
  Checkout: {
    cart: Array<{
      product: {
        id: number;
        name: string;
        unit_price: number;
        unit?: string;
        quantity: number;
        barcode?: string | null;
      };
      quantity: number;
    }>;
  };
  Products: undefined;
  ProductCreate: undefined;
  ProductEdit: { productId: number };
  ProductShow: { productId: number };
  RecordPurchase: undefined;
  Transactions: undefined;
  Reports: undefined;
  Settings: undefined;
  MemberHome: undefined;
};