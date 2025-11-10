export interface ApiResponse<T = any> {
    data: T;
    message?: string;
    status?: string;
    code?: number;
}

export interface PaginatedResponse<T = any> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number;
    to: number;
    links?: PaginationLink[];
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface AuthResponse {
    access_token: string;
    token_type: string;
    expires_in: number;
    user: any;
}

export interface ValidationError {
    field: string;
    message: string;
}

export interface ErrorResponse {
    message: string;
    code?: string;
    errors?: ValidationError[];
    status?: number;
}
