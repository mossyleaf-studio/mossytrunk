import { addDesignVariant, adjustRendition, archiveDesignVariant, declineDesign, removeDesignVariant, renameDesignVariant, withdrawRendition } from '../infrastructure/api/designs.ts';

export function useRenditionWrites() {
    return { decline: declineDesign, adjust: adjustRendition, withdraw: withdrawRendition };
}

export function useDesignVariantWrites() {
    return { addVariant: addDesignVariant, renameVariant: renameDesignVariant, archiveVariant: archiveDesignVariant, removeVariant: removeDesignVariant };
}
