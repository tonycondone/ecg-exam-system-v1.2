export interface AuditLog {
  id: number;
  user_id: number;
  user_name?: string;
  action: string;
  auditable_type: string;
  auditable_id: number;
  changes: Record<string, unknown> | null;
  created_at: string;
}
