export interface Settings {
    business?: BusinessSettings;
    booking?: BookingSettings;
    notifications?: NotificationSettings;
    integrations?: IntegrationSettings;
}

export interface BusinessSettings {
    business_name?: string;
    business_email?: string;
    business_phone?: string;
    business_address?: string;
    business_logo?: string;
    business_description?: string;
    business_website?: string;
    timezone?: string;
    currency?: string;
    date_format?: string;
    time_format?: string;
    language?: string;
}

export interface BookingSettings {
    min_booking_notice?: number;
    max_booking_advance?: number;
    booking_interval?: number;
    allow_cancellation?: boolean;
    cancellation_notice?: number;
    require_deposit?: boolean;
    deposit_percentage?: number;
    auto_confirm?: boolean;
    send_confirmation_email?: boolean;
    send_reminder_email?: boolean;
    reminder_hours_before?: number;
    allow_online_payment?: boolean;
    buffer_time?: number;
}

export interface NotificationSettings {
    email_notifications?: boolean;
    sms_notifications?: boolean;
    push_notifications?: boolean;
    booking_created?: boolean;
    booking_confirmed?: boolean;
    booking_cancelled?: boolean;
    booking_rescheduled?: boolean;
    booking_reminder?: boolean;
    payment_received?: boolean;
    staff_assigned?: boolean;
}

export interface IntegrationSettings {
    google_calendar?: boolean;
    google_calendar_api_key?: string;
    stripe_enabled?: boolean;
    stripe_public_key?: string;
    stripe_secret_key?: string;
    paypal_enabled?: boolean;
    paypal_client_id?: string;
    paypal_secret?: string;
    twilio_enabled?: boolean;
    twilio_account_sid?: string;
    twilio_auth_token?: string;
    twilio_phone_number?: string;
}
