interface SpinnerProps {
  label?: string;
  size?: 'sm' | 'md' | 'lg';
}

const sizeClasses: Record<Required<SpinnerProps>['size'], string> = {
  sm: 'h-4 w-4 border-2',
  md: 'h-8 w-8 border-2',
  lg: 'h-12 w-12 border-4',
};

export function Spinner({ label = 'Loading…', size = 'md' }: SpinnerProps) {
  return (
    <div className="flex flex-col items-center justify-center gap-2 p-6" role="status">
      <span
        className={`animate-spin rounded-full border-brand-600 border-t-transparent ${sizeClasses[size]}`}
        aria-hidden="true"
      />
      <span className="text-sm text-gray-500">{label}</span>
    </div>
  );
}
