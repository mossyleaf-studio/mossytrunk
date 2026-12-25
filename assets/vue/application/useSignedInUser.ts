import { useSession, type Session } from '../infrastructure/useSession.ts';

export function useSignedInUser(): Session | null {
    return useSession();
}
