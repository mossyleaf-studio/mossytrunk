declare module '@lucide/vue' {
    import type { FunctionalComponent, SVGAttributes } from 'vue';

    export type LucideIcon = FunctionalComponent<SVGAttributes & { size?: number | string; strokeWidth?: number | string }>;
    export const ArrowDown: LucideIcon;
    export const ArrowUp: LucideIcon;
    export const Ban: LucideIcon;
    export const Check: LucideIcon;
    export const ChevronDown: LucideIcon;
    export const ChevronRight: LucideIcon;
    export const CircleCheck: LucideIcon;
    export const Eye: LucideIcon;
    export const Hourglass: LucideIcon;
    export const Minus: LucideIcon;
    export const PackagePlus: LucideIcon;
    export const Pencil: LucideIcon;
    export const Plus: LucideIcon;
    export const RefreshCw: LucideIcon;
    export const Star: LucideIcon;
    export const Tag: LucideIcon;
    export const Tags: LucideIcon;
    export const Trash2: LucideIcon;
    export const TriangleAlert: LucideIcon;
    export const Undo2: LucideIcon;
    export const X: LucideIcon;
}
