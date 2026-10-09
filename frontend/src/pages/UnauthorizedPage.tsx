import { Link } from 'react-router-dom';

export function UnauthorizedPage() {
  return (
    <div className="flex flex-col items-center justify-center gap-4 py-24 text-center">
      <h1 className="text-3xl font-bold text-gray-900">403 — Unauthorized</h1>
      <p className="max-w-md text-gray-600">
        You don&apos;t have permission to view this page. If you believe this is a mistake,
        contact your IT administrator.
      </p>
      <Link to="/dashboard" className="text-brand-600 hover:underline">
        Back to dashboard
      </Link>
    </div>
  );
}

export default UnauthorizedPage;
