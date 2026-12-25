import { ref } from 'vue';
import type { DesignBoard } from '../domain/design.ts';
import { createCollection, createDesign, deleteCollection, loadDesignBoard, saveCollection, setCollectionCurrent, validateCollection } from '../infrastructure/api/designs.ts';

export function useDesignBoard() {
    const board = ref<DesignBoard | null>(null);
    const loadError = ref<Error | null>(null);
    const load = () => loadDesignBoard(board, loadError);

    async function startCollection(name: string) {
        const created = await createCollection({ name });
        await load();
        return created;
    }

    return { board, loadError, load, createDesign, saveCollection, startCollection, removeCollection: deleteCollection, workOnCollection: setCollectionCurrent, validateCollection };
}
