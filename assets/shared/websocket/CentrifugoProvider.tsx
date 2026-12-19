import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useRef,
  useState,
  type ReactNode,
} from 'react';
import { Centrifuge } from 'centrifuge';
import { useAppSelector, useAppDispatch } from '../store/hooks';
import { setCentrifugoConfig } from '../store/authSlice';
import { authApi } from '../../features/auth/store/api';

const CentrifugeContext = createContext<Centrifuge | null>(null);

export function useCentrifuge(): Centrifuge | null {
  return useContext(CentrifugeContext);
}

interface CentrifugoProviderProps {
  children: ReactNode;
}

export function CentrifugoProvider({ children }: CentrifugoProviderProps) {
  const dispatch = useAppDispatch();
  const centrifugoConfig = useAppSelector((state) => state.auth.centrifugoConfig);
  const user = useAppSelector((state) => state.auth.user);
  const clientRef = useRef<Centrifuge | null>(null);
  const [client, setClient] = useState<Centrifuge | null>(null);

  // Goes through the API so that an expired session sends the user to the login page.
  const fetchNewToken = useCallback(async () => {
    const config = await dispatch(
      authApi.endpoints.getCentrifugoConnection.initiate(undefined, {
        forceRefetch: true,
        subscribe: false,
      }),
    ).unwrap();

    return config.token;
  }, [dispatch]);

  // Clear centrifugo config when logged out
  useEffect(() => {
    if (!user && centrifugoConfig) {
      dispatch(setCentrifugoConfig(null));
    }
  }, [user, centrifugoConfig, dispatch]);

  // Create/swap centrifuge client when centrifugo config changes
  useEffect(() => {
    // Disconnect previous client
    if (clientRef.current) {
      clientRef.current.disconnect();
      clientRef.current = null;
    }

    if (!centrifugoConfig) {
      setClient(null);
      return;
    }

    // Append Centrifugo WebSocket endpoint path to the base URL
    const baseUrl = centrifugoConfig.url.replace(/\/+$/, '');
    const wsUrl = `${baseUrl}/connection/websocket`;

    const instance = new Centrifuge(wsUrl, {
      token: centrifugoConfig.token,
      getToken: () => fetchNewToken(),
    });

    clientRef.current = instance;
    setClient(instance);
    instance.connect();

    return () => {
      instance.disconnect();
      if (clientRef.current === instance) {
        clientRef.current = null;
      }
    };
  }, [centrifugoConfig, fetchNewToken]);

  return <CentrifugeContext.Provider value={client}>{children}</CentrifugeContext.Provider>;
}
