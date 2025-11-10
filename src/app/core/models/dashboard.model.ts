export interface DashboardStats {
    total_bookings?: number;
    total_revenue?: number;
    total_customers?: number;
    total_staff?: number;
    bookings_today?: number;
    bookings_upcoming?: number;
    bookings_completed?: number;
    bookings_cancelled?: number;
    bookings_this_month?: number;
    revenue_today?: number;
    revenue_this_month?: number;
    revenue_this_year?: number;
    top_services?: TopService[];
    top_staff?: TopStaff[];
    recent_bookings?: any[];
    upcoming_bookings?: any[];
}

export interface TopService {
    service_id: number;
    service_name: string;
    total_bookings: number;
    total_revenue: number;
}

export interface TopStaff {
    staff_id: number;
    staff_name: string;
    total_bookings: number;
    total_revenue: number;
    rating?: number;
}

export interface DashboardContext {
    user: any;
    tenant: any;
    permissions: string[];
    roles: string[];
    settings: any;
}

export interface Notification {
    id: number;
    type: string;
    title: string;
    message: string;
    data?: any;
    read_at?: string;
    created_at: string;
}

export interface StaffDashboard {
    today_bookings: any[];
    upcoming_bookings: any[];
    completed_today: number;
    revenue_today: number;
    schedule: any[];
    performance: StaffPerformance;
}

export interface StaffPerformance {
    total_bookings: number;
    completed_bookings: number;
    cancelled_bookings: number;
    no_show_bookings: number;
    total_revenue: number;
    average_rating: number;
    utilization_rate: number;
}
