import { useEffect, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useOutletContext, useParams, useSearchParams } from 'react-router-dom';
import { addDirectorate, addJobRole, fetchOrganisation, updateDirectorate, updateJobRole } from '@/api/admin';
import { createSubject } from '@/api/taxonomy';
import type { LayoutContext } from '@/components/AppLayout';
import type { ApiError } from '@/types';

type FieldErrors = Partial<Record<'directorate' | 'jobRole' | 'name', string>>;

const firstError = (err: unknown, field: string): string => {
  const apiError = err as ApiError;
  return apiError.errors?.[field]?.[0] ?? apiError.message;
};

/** The shared frame: a white box with a heading, fields, and Cancel / save. */
function FormFrame({
  title,
  backTo,
  submitLabel,
  saving,
  onSubmit,
  children,
}: {
  title: string;
  backTo: string;
  submitLabel: string;
  saving: boolean;
  onSubmit: (event: FormEvent) => void;
  children: ReactNode;
}) {
  return (
    <form className="box org-form" onSubmit={onSubmit} noValidate>
      <div className="box-head">
        <h2>{title}</h2>
      </div>
      <div className="org-form-body">{children}</div>
      <div className="org-form-actions">
        <Link className="btn ghost small" to={backTo}>
          Cancel
        </Link>
        <button type="submit" className="btn small" disabled={saving}>
          {saving ? 'Saving...' : submitLabel}
        </button>
      </div>
    </form>
  );
}

function useOrganisation() {
  return useQuery({ queryKey: ['admin', 'organisation'], queryFn: fetchOrganisation });
}

/**
 * Add a job role (/job-roles/new?directorate=<id>, which is preselected) or
 * edit one (/job-roles/:id/edit). A job role stays in its directorate.
 */
export function JobRoleFormPage() {
  const { notify } = useOutletContext<LayoutContext>();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [params] = useSearchParams();
  const { id } = useParams();
  const { data: directorates = [], isLoading } = useOrganisation();

  const existingDirectorate = id
    ? directorates.find((d) => d.job_roles.some((r) => String(r.id) === id))
    : undefined;
  const existing = existingDirectorate?.job_roles.find((r) => String(r.id) === id);
  // Back to wherever the job role was reached from.
  const backTo = id || !params.get('directorate') ? '/job-roles' : '/directorates';

  const [directorateId, setDirectorateId] = useState(params.get('directorate') ?? '');
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [subjects, setSubjects] = useState('');
  const [errors, setErrors] = useState<FieldErrors>({});
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (existing && existingDirectorate) {
      setDirectorateId(String(existingDirectorate.id));
      setName(existing.name);
      setDescription(existing.description ?? '');
    }
  }, [existing, existingDirectorate]);

  const directorate = directorates.find((d) => String(d.id) === directorateId);

  const onSubmit = async (event: FormEvent) => {
    event.preventDefault();
    const next: FieldErrors = {};
    if (!directorate) next.directorate = 'Choose the directorate this job role belongs to.';
    if (!name.trim()) next.name = 'Enter the job role’s name.';
    setErrors(next);
    if (Object.keys(next).length || !directorate) return;

    setSaving(true);
    if (existing) {
      try {
        await updateJobRole(directorate.id, existing.id, { name: name.trim(), description: description.trim() || null });
      } catch (err) {
        setErrors({ name: firstError(err, 'name') });
        setSaving(false);
        return;
      }
      void queryClient.invalidateQueries({ queryKey: ['admin'] });
      notify(`${name.trim()} was saved.`);
      navigate(backTo);
      return;
    }

    let role: { id: number; name: string };
    try {
      role = await addJobRole(directorate.id, name.trim(), description.trim());
    } catch (err) {
      setErrors({ name: firstError(err, 'name') });
      setSaving(false);
      return;
    }

    // Subjects are optional; a failed one doesn't undo the job role.
    const names = [...new Set(subjects.split('\n').map((s) => s.trim()).filter(Boolean))];
    const failed: string[] = [];
    for (const subject of names) {
      try {
        await createSubject(role.id, subject);
      } catch {
        failed.push(subject);
      }
    }

    void queryClient.invalidateQueries({ queryKey: ['admin'] });
    void queryClient.invalidateQueries({ queryKey: ['taxonomy'] });
    notify(
      failed.length
        ? `${role.name} was added to ${directorate.name}, but these subjects weren't: ${failed.join(', ')}.`
        : `${role.name} was added to ${directorate.name}.`,
    );
    navigate(backTo);
  };

  if (isLoading) return <p className="muted">Loading...</p>;
  if (id && !existing) return <p className="notice">That job role no longer exists.</p>;

  const others = directorate?.job_roles.filter((r) => r.id !== existing?.id) ?? [];

  return (
    <FormFrame
      title={existing ? `Edit ${existing.name}` : 'Add job role'}
      backTo={backTo}
      submitLabel={existing ? 'Save changes' : 'Add job role'}
      saving={saving}
      onSubmit={(event) => void onSubmit(event)}
    >
      <div className="field">
        <label htmlFor="jr-directorate">
          Directorate <i aria-hidden="true">*</i>
        </label>
        <select
          id="jr-directorate"
          className="select input"
          value={directorateId}
          disabled={Boolean(existing)}
          onChange={(event) => setDirectorateId(event.target.value)}
        >
          <option value="">Choose a directorate</option>
          {directorates.map((d) => (
            <option key={d.id} value={String(d.id)}>
              {d.name}
            </option>
          ))}
        </select>
        {errors.directorate && <p className="error-text">{errors.directorate}</p>}
        {existing && <p className="under">A job role stays in the directorate it was created in.</p>}
      </div>

      <div className="field">
        <label htmlFor="jr-name">
          Job role <i aria-hidden="true">*</i>
        </label>
        <input
          id="jr-name"
          className="input"
          autoFocus
          placeholder="Lineman"
          value={name}
          onChange={(event) => setName(event.target.value)}
        />
        {errors.name && <p className="error-text">{errors.name}</p>}
        {!existing && others.length > 0 && !errors.name && (
          <p className="under">
            Already in {directorate?.name}: {others.map((r) => r.name).join(', ')}.
          </p>
        )}
      </div>

      <div className="field">
        <label htmlFor="jr-description">Description</label>
        <input
          id="jr-description"
          className="input"
          placeholder="Optional"
          value={description}
          onChange={(event) => setDescription(event.target.value)}
        />
      </div>

      {!existing && (
        <div className="field">
          <label htmlFor="jr-subjects">Subjects</label>
          <textarea
            id="jr-subjects"
            className="input org-textarea"
            rows={4}
            placeholder={'Safety\nWorking at height'}
            value={subjects}
            onChange={(event) => setSubjects(event.target.value)}
          />
          <p className="under">Optional. One per line. Questions for this job role are filed under these.</p>
        </div>
      )}
    </FormFrame>
  );
}

/**
 * Add a subject (/subjects/new?job_role=<id>): the job role and its
 * directorate are preselected; either can be changed.
 */
export function SubjectFormPage() {
  const { notify } = useOutletContext<LayoutContext>();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [params] = useSearchParams();
  const { data: directorates = [], isLoading } = useOrganisation();

  const [directorateId, setDirectorateId] = useState('');
  const [jobRoleId, setJobRoleId] = useState(params.get('job_role') ?? '');
  const [name, setName] = useState('');
  const [errors, setErrors] = useState<FieldErrors>({});
  const [saving, setSaving] = useState(false);

  // Once the organisation loads, pick the directorate of the preselected job role.
  useEffect(() => {
    if (directorateId || !jobRoleId) return;
    const owner = directorates.find((d) => d.job_roles.some((r) => String(r.id) === jobRoleId));
    if (owner) setDirectorateId(String(owner.id));
  }, [directorates, directorateId, jobRoleId]);

  const directorate = directorates.find((d) => String(d.id) === directorateId);
  const jobRole = directorate?.job_roles.find((r) => String(r.id) === jobRoleId);

  const onSubmit = async (event: FormEvent) => {
    event.preventDefault();
    const next: FieldErrors = {};
    if (!directorate) next.directorate = 'Choose a directorate.';
    else if (!jobRole) next.jobRole = 'Choose the job role this subject is for.';
    if (!name.trim()) next.name = 'Enter the subject’s name.';
    setErrors(next);
    if (Object.keys(next).length || !jobRole) return;

    setSaving(true);
    try {
      await createSubject(jobRole.id, name.trim());
    } catch (err) {
      setErrors({ name: firstError(err, 'name') });
      setSaving(false);
      return;
    }
    void queryClient.invalidateQueries({ queryKey: ['admin'] });
    void queryClient.invalidateQueries({ queryKey: ['taxonomy'] });
    notify(`${name.trim()} was added to ${jobRole.name}.`);
    navigate('/job-roles');
  };

  if (isLoading) return <p className="muted">Loading...</p>;

  return (
    <FormFrame
      title="Add subject"
      backTo="/job-roles"
      submitLabel="Add subject"
      saving={saving}
      onSubmit={(event) => void onSubmit(event)}
    >
      <div className="org-form-pair">
        <div className="field">
          <label htmlFor="s-directorate">
            Directorate <i aria-hidden="true">*</i>
          </label>
          <select
            id="s-directorate"
            className="select input"
            value={directorateId}
            onChange={(event) => {
              setDirectorateId(event.target.value);
              setJobRoleId('');
            }}
          >
            <option value="">Choose a directorate</option>
            {directorates.map((d) => (
              <option key={d.id} value={String(d.id)}>
                {d.name}
              </option>
            ))}
          </select>
          {errors.directorate && <p className="error-text">{errors.directorate}</p>}
        </div>
        <div className="field">
          <label htmlFor="s-job-role">
            Job role <i aria-hidden="true">*</i>
          </label>
          <select
            id="s-job-role"
            className="select input"
            value={jobRoleId}
            disabled={!directorate}
            onChange={(event) => setJobRoleId(event.target.value)}
          >
            <option value="">
              {!directorate
                ? 'Choose a directorate first'
                : directorate.job_roles.length === 0
                  ? 'This directorate has no job roles yet'
                  : 'Choose a job role'}
            </option>
            {directorate?.job_roles.map((r) => (
              <option key={r.id} value={String(r.id)}>
                {r.name}
              </option>
            ))}
          </select>
          {errors.jobRole && <p className="error-text">{errors.jobRole}</p>}
        </div>
      </div>

      <div className="field">
        <label htmlFor="s-name">
          Subject <i aria-hidden="true">*</i>
        </label>
        <input
          id="s-name"
          className="input"
          autoFocus
          placeholder="Working at height"
          value={name}
          onChange={(event) => setName(event.target.value)}
        />
        {errors.name && <p className="error-text">{errors.name}</p>}
        {jobRole && jobRole.subjects.length > 0 && !errors.name && (
          <p className="under">
            Already in {jobRole.name}: {jobRole.subjects.map((s) => s.name).join(', ')}.
          </p>
        )}
      </div>
    </FormFrame>
  );
}

/** Add a directorate (/directorates/new) or edit one (/directorates/:id/edit). */
export function DirectorateFormPage() {
  const { notify } = useOutletContext<LayoutContext>();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const { id } = useParams();
  const editing = Boolean(id);

  const { data: directorates = [], isLoading } = useQuery({
    queryKey: ['admin', 'organisation'],
    queryFn: fetchOrganisation,
    enabled: editing,
  });
  const existing = directorates.find((d) => String(d.id) === id);

  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [errors, setErrors] = useState<FieldErrors>({});
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (existing) {
      setName(existing.name);
      setDescription(existing.description ?? '');
    }
  }, [existing]);

  const onSubmit = async (event: FormEvent) => {
    event.preventDefault();
    if (!name.trim()) {
      setErrors({ name: 'Enter the directorate’s name.' });
      return;
    }
    setSaving(true);
    try {
      if (existing) {
        await updateDirectorate(existing.id, { name: name.trim(), description: description.trim() || null });
      } else {
        await addDirectorate(name.trim(), description.trim());
      }
    } catch (err) {
      setErrors({ name: firstError(err, 'name') });
      setSaving(false);
      return;
    }
    void queryClient.invalidateQueries({ queryKey: ['admin'] });
    notify(existing ? `${name.trim()} was saved.` : `${name.trim()} was added.`);
    navigate('/directorates');
  };

  if (editing && isLoading) return <p className="muted">Loading...</p>;
  if (editing && !existing) return <p className="notice">That directorate no longer exists.</p>;

  return (
    <FormFrame
      title={existing ? `Edit ${existing.name}` : 'Add directorate'}
      backTo="/directorates"
      submitLabel={existing ? 'Save changes' : 'Add directorate'}
      saving={saving}
      onSubmit={(event) => void onSubmit(event)}
    >
      <div className="field">
        <label htmlFor="d-name">
          Name <i aria-hidden="true">*</i>
        </label>
        <input
          id="d-name"
          className="input"
          autoFocus
          placeholder="Distribution Directorate"
          value={name}
          onChange={(event) => setName(event.target.value)}
        />
        {errors.name && <p className="error-text">{errors.name}</p>}
      </div>
      <div className="field">
        <label htmlFor="d-description">Description</label>
        <input
          id="d-description"
          className="input"
          placeholder="What this directorate does, in a few words"
          value={description}
          onChange={(event) => setDescription(event.target.value)}
        />
      </div>
    </FormFrame>
  );
}
