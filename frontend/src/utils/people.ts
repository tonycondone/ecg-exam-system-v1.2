import type { UserRole } from '@/types';

/** Up to two initials for avatar tiles, e.g. "Ama Kofi Mensah" -> "AK". */
export function initials(name: string): string {
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase();
}

/** Display names; they match UserRole::label() on the backend. */
const ROLE_LABELS: Record<UserRole, string> = {
  superadmin: 'Superadmin (IT)',
  moderator: 'Exam Moderator',
  examiner: 'Examiner',
  invigilator: 'Invigilator',
};

/** "1 job role", "3 job roles". */
export function plural(n: number, one: string, many: string): string {
  return `${n} ${n === 1 ? one : many}`;
}

export function roleLabel(role: UserRole): string {
  return ROLE_LABELS[role];
}
