export interface Booking {
    id: number;
    booking_number: string;
    customer_id: number;
    customer?: Customer;
    service_id: number;
    service?: Service;
    staff_id: number;
    staff?: Staff;
    location_id: number;
    location?: Location;
    booking_date: string;
    start_time: string;
    end_time: string;
    duration: number;
    status: BookingStatus;
    notes?: string;
    customer_notes?: string;
    internal_notes?: string;
    price: number;
    deposit?: number;
    payment_status: PaymentStatus;
    payment_method?: string;
    cancellation_reason?: string;
    cancelled_at?: string;
    cancelled_by?: number;
    confirmed_at?: string;
    completed_at?: string;
    no_show_at?: string;
    reminder_sent_at?: string;
    created_at: string;
    updated_at: string;
}

export enum BookingStatus {
    PENDING = 'pending',
    CONFIRMED = 'confirmed',
    CANCELLED = 'cancelled',
    COMPLETED = 'completed',
    NO_SHOW = 'no_show',
    RESCHEDULED = 'rescheduled',
}

export enum PaymentStatus {
    PENDING = 'pending',
    PAID = 'paid',
    PARTIALLY_PAID = 'partially_paid',
    REFUNDED = 'refunded',
    FAILED = 'failed',
}

export interface Customer {
    id: number;
    first_name: string;
    last_name: string;
    email: string;
    phone: string;
    date_of_birth?: string;
    gender?: string;
    notes?: string;
    addresses?: CustomerAddress[];
    total_bookings?: number;
    total_spent?: number;
    created_at: string;
    updated_at: string;
}

export interface CustomerAddress {
    id: number;
    customer_id: number;
    type: string;
    address_line1: string;
    address_line2?: string;
    city: string;
    state?: string;
    postal_code: string;
    country: string;
    is_default: boolean;
    created_at: string;
    updated_at: string;
}

export interface Service {
    id: number;
    name: string;
    description?: string;
    category_id?: number;
    category?: ServiceCategory;
    duration: number;
    price: number;
    deposit?: number;
    color?: string;
    image?: string;
    is_active: boolean;
    buffer_time?: number;
    max_capacity?: number;
    locations?: Location[];
    staff?: Staff[];
    created_at: string;
    updated_at: string;
}

export interface ServiceCategory {
    id: number;
    name: string;
    description?: string;
    color?: string;
    icon?: string;
    order?: number;
    is_active: boolean;
    services?: Service[];
    created_at: string;
    updated_at: string;
}

export interface Staff {
    id: number;
    user_id?: number;
    user?: any;
    first_name: string;
    last_name: string;
    email: string;
    phone?: string;
    avatar?: string;
    title?: string;
    bio?: string;
    color?: string;
    is_active: boolean;
    locations?: Location[];
    services?: Service[];
    schedules?: Schedule[];
    created_at: string;
    updated_at: string;
}

export interface Location {
    id: number;
    name: string;
    description?: string;
    address_line1?: string;
    address?: string;
    address_line2?: string;
    city: string;
    state?: string;
    postal_code: string;
    country: string;
    latitude?: number;
    longitude?: number;
    phone?: string;
    email?: string;
    timezone?: string;
    is_active: boolean;
    amenities?: string[];
    images?: string[];
    max_capacity?: number;
    staff?: Staff[];
    services?: Service[];
    created_at: string;
    updated_at: string;
}

export interface Schedule {
    id: number;
    entity_type: string;
    entity_id: number;
    day_of_week: number;
    start_time: string;
    end_time: string;
    is_available: boolean;
    breaks?: Break[];
    created_at: string;
    updated_at: string;
}

export interface Break {
    id: number;
    schedule_id: number;
    start_time: string;
    end_time: string;
    reason?: string;
    created_at: string;
    updated_at: string;
}

export interface AvailableSlot {
    date: string;
    time: string;
    staff_id: number;
    staff_name: string;
    available: boolean;
}
