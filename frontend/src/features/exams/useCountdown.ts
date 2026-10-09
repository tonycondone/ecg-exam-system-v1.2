import { useEffect, useRef, useState } from 'react';

/**
 * Counts down to a fixed expiry timestamp and invokes `onExpire` exactly
 * once when it is reached. Used by ExamTakingPage to auto-submit the
 * attempt when the exam's `duration_minutes` window closes.
 */
export function useCountdown(expiresAtIso: string | null | undefined, onExpire: () => void) {
  const [secondsRemaining, setSecondsRemaining] = useState<number>(() =>
    expiresAtIso ? Math.max(0, Math.floor((new Date(expiresAtIso).getTime() - Date.now()) / 1000)) : 0,
  );
  const hasExpiredRef = useRef(false);
  const onExpireRef = useRef(onExpire);
  onExpireRef.current = onExpire;

  useEffect(() => {
    if (!expiresAtIso) return;
    hasExpiredRef.current = false;

    const tick = () => {
      const remainingMs = new Date(expiresAtIso).getTime() - Date.now();
      const remainingSeconds = Math.max(0, Math.floor(remainingMs / 1000));
      setSecondsRemaining(remainingSeconds);

      if (remainingSeconds <= 0 && !hasExpiredRef.current) {
        hasExpiredRef.current = true;
        onExpireRef.current();
      }
    };

    tick();
    const intervalId = setInterval(tick, 1000);
    return () => clearInterval(intervalId);
  }, [expiresAtIso]);

  return secondsRemaining;
}
