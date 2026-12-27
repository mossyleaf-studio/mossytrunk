import { useApi } from '../useApi.ts';

const api = useApi();

export const saveLanguage = (language: string) => api.put('/api/me/language', { language }, []);
