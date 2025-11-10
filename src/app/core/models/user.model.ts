export interface User {
    id: number;
    name: string;
    email: string;
    email_verified_at?: string;
    phone?: string;
    avatar?: string;
    role?: string;
    roles?: Role[];
    permissions?: Permission[];
    tenant_id?: number;
    tenants?: Tenant[];
    created_at: string;
    updated_at: string;
}

export interface Role {
    id: number;
    name: string;
    display_name?: string;
    description?: string;
    permissions?: Permission[];
    created_at: string;
    updated_at: string;
}

export interface Permission {
    id: number;
    name: string;
    display_name?: string;
    description?: string;
    created_at: string;
    updated_at: string;
}

export interface Tenant {
    id: number;
    name: string;
    slug: string;
    domain?: string;
    logo?: string;
    description?: string;
    status: string;
    settings?: any;
    created_at: string;
    updated_at: string;
}
