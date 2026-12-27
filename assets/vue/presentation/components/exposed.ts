import type { DesignCollection } from '../../domain/design.ts';

export interface Validated {
    validate: () => boolean;
}

export interface Committed {
    commit: () => Promise<boolean>;
}

export interface DesignsModalsHandle {
    newDesign: (collectionId?: string) => void;
    openCollection: (target?: DesignCollection | null) => void;
    openRelease: () => void;
}
