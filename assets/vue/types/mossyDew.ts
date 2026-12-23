export interface MossyDewLink {
    linked: boolean;
    projectId: string | null;
    syncedAt: string | null;
    error: 'unreachable' | 'refused' | 'rejected' | 'failed' | null;
}

export interface MossyDewProject {
    id: string;
    name: string;
    color: string;
}
