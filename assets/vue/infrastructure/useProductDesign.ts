import { useApi } from './useApi.ts';

type DesignChoice = { designId?: string | null } & Record<string, unknown>;

export function useProductDesign() {
    const api = useApi();

    const designProduct = (id: string, { designId, ...payload }: DesignChoice) => (designId != null
        ? api.post(`/api/products/${id}/attach-design`, { designId, ...payload })
        : api.post(`/api/products/${id}/design`, payload));

    return { designProduct };
}
