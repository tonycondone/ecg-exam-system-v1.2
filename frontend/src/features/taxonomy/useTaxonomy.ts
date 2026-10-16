import { useQuery } from '@tanstack/react-query';
import { listDirectorates, listJobRoles, listSubjects } from '@/api/taxonomy';

/** Directorates, then the job roles in one, then the subjects in a job role. */
export function useDirectorates() {
  return useQuery({ queryKey: ['taxonomy', 'directorates'], queryFn: listDirectorates });
}

export function useJobRoles(directorateId: number | null | undefined) {
  return useQuery({
    queryKey: ['taxonomy', 'job-roles', directorateId],
    queryFn: () => listJobRoles(directorateId as number),
    enabled: !!directorateId,
  });
}

export function useSubjects(jobRoleId: number | null | undefined) {
  return useQuery({
    queryKey: ['taxonomy', 'subjects', jobRoleId],
    queryFn: () => listSubjects(jobRoleId as number),
    enabled: !!jobRoleId,
  });
}
