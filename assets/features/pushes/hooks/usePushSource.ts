import { useEffect } from 'react';
import { SW_PATH } from '../constants';
import { setSourceChecksum } from '../store/slice';
import { endpointChecksum } from '../utils';
import { useAppDispatch } from '../../../shared/store/hooks';

/**
 * Publishes the checksum of this device's push subscription for the X-Push-Source header,
 * so the server skips this device when it fans out a push about the user's own action.
 */
export function usePushSource(): void {
  const dispatch = useAppDispatch();

  useEffect(() => {
    if (!('serviceWorker' in navigator)) return;

    navigator.serviceWorker
      .getRegistration(SW_PATH)
      .then((reg) => reg?.pushManager.getSubscription())
      .then((sub) => {
        if (sub) dispatch(setSourceChecksum(endpointChecksum(sub.endpoint)));
      })
      .catch(() => {});
  }, [dispatch]);
}
