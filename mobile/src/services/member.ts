import { AuthService } from './auth';
import { Sale } from './pos';

export interface MemberProfile {
  id: number;
  user_id?: number | null;
  name: string;
  slp_id: string | null;
  contact_number: string | null;
  points_balance: number;
  credit_balance: number;
  total_points_earned: number;
  status: string;
}

export type MemberHistoryItem = Sale;

export interface MemberMeResponse {
  member: MemberProfile;
  history: {
    data: MemberHistoryItem[];
    current_page: number;
    last_page: number;
  };
}

export class MemberService {
  static async getMe(): Promise<MemberMeResponse> {
    return AuthService.apiRequest<MemberMeResponse>('/member/me', 'GET');
  }

  static async getMembers(search?: string): Promise<MemberProfile[]> {
    const endpoint = search ? `/members?search=${encodeURIComponent(search)}` : '/members';
    return AuthService.apiRequest<MemberProfile[]>(endpoint, 'GET');
  }

  static async lookup(code: string): Promise<MemberProfile> {
    return AuthService.apiRequest<MemberProfile>(`/members/lookup?code=${encodeURIComponent(code)}`, 'GET');
  }
}
