export type FarmSummary = {
    id: number;
    code: string;
    name: string;
};

export type User = {
    id: number;
    name: string;
    email: string;
    phone?: string | null;
    job_title?: string | null;
    is_active: boolean;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    roles: string[];
    permissions: string[];
    farms: FarmSummary[];
    hasAllFarmsAccess: boolean;
};
