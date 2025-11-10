import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatSelectModule } from '@angular/material/select';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatChipsModule } from '@angular/material/chips';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatButtonToggleModule } from '@angular/material/button-toggle';
import { FormsModule } from '@angular/forms';
import { BookingService } from '../../../core/services/booking.service';
import { StaffService } from '../../../core/services/staff.service';
import { LocationService } from '../../../core/services/location.service';
import { Booking } from '../../../core/models';

interface CalendarDay {
    date: Date;
    bookings: Booking[];
    isCurrentMonth: boolean;
    isToday: boolean;
}

@Component({
    selector: 'app-booking-calendar',
    standalone: true,
    imports: [
        CommonModule,
        RouterModule,
        MatCardModule,
        MatButtonModule,
        MatIconModule,
        MatSelectModule,
        MatFormFieldModule,
        MatChipsModule,
        MatProgressSpinnerModule,
        MatTooltipModule,
        MatButtonToggleModule,
        FormsModule,
    ],
    templateUrl: './booking-calendar.component.html',
    styleUrls: ['./booking-calendar.component.scss'],
})
export class BookingCalendarComponent implements OnInit {
    currentDate: Date = new Date();
    calendarDays: CalendarDay[] = [];
    selectedDate: Date | null = null;
    viewMode: 'month' | 'week' | 'day' = 'month';
    loading = false;
    
    // Filters
    selectedStaffId: number | null = null;
    selectedLocationId: number | null = null;
    selectedStatus: string | null = null;
    
    // Data
    staffMembers: any[] = [];
    locations: any[] = [];
    bookings: Booking[] = [];
    
    // Status options
    statusOptions = [
        { value: null, label: 'All Status' },
        { value: 'confirmed', label: 'Confirmed' },
        { value: 'pending', label: 'Pending' },
        { value: 'completed', label: 'Completed' },
        { value: 'cancelled', label: 'Cancelled' },
    ];

    constructor(
        private bookingService: BookingService,
        private staffService: StaffService,
        private locationService: LocationService
    ) {}

    ngOnInit(): void {
        this.loadStaffMembers();
        this.loadLocations();
        this.loadCalendarData();
    }

    loadStaffMembers(): void {
        this.staffService.getStaff().subscribe({
            next: (response) => {
                this.staffMembers = response.data || response || [];
            },
            error: (error) => {
                console.error('Error loading staff:', error);
            },
        });
    }

    loadLocations(): void {
        this.locationService.getLocations().subscribe({
            next: (response) => {
                this.locations = response.data || response || [];
            },
            error: (error) => {
                console.error('Error loading locations:', error);
            },
        });
    }

    loadCalendarData(): void {
        this.loading = true;
        
        const startDate = this.getStartOfMonth(this.currentDate);
        const endDate = this.getEndOfMonth(this.currentDate);
        
        const params: any = {
            start_date: this.formatDate(startDate),
            end_date: this.formatDate(endDate),
            view: this.viewMode,
        };
        
        if (this.selectedStaffId) {
            params.staff_id = this.selectedStaffId;
        }
        
        if (this.selectedLocationId) {
            params.location_id = this.selectedLocationId;
        }
        
        if (this.selectedStatus) {
            params.status = this.selectedStatus;
        }

        this.bookingService.getCalendarData(params).subscribe({
            next: (response) => {
                console.log('Calendar API Response:', response);
                
                // Handle different response structures
                let bookingsData: any[] = [];
                
                console.log('Response structure:', {
                    hasData: !!response?.data,
                    hasEvents: !!response?.events,
                    isArray: Array.isArray(response),
                    hasBookings: !!response?.bookings,
                    keys: Object.keys(response || {})
                });
                
                if (response?.data?.events) {
                    // Backend returns { data: { events: [...] } }
                    bookingsData = Array.isArray(response.data.events) ? response.data.events : [response.data.events];
                } else if (response?.events) {
                    // Direct events array
                    bookingsData = Array.isArray(response.events) ? response.events : [response.events];
                } else if (response?.data) {
                    // Check if data is an array or has nested structure
                    if (Array.isArray(response.data)) {
                        bookingsData = response.data;
                    } else if (response.data.events) {
                        bookingsData = Array.isArray(response.data.events) ? response.data.events : [response.data.events];
                    } else {
                        bookingsData = [response.data];
                    }
                } else if (response?.bookings) {
                    bookingsData = Array.isArray(response.bookings) ? response.bookings : [response.bookings];
                } else if (Array.isArray(response)) {
                    bookingsData = response;
                }
                
                // Convert calendar events format to booking format if needed
                this.bookings = bookingsData.map((item: any) => {
                    // If it's already in booking format, return as is
                    if (item.start_time || item.booking_date) {
                        return item;
                    }
                    // If it's in calendar event format, convert it
                    if (item.start) {
                        return {
                            id: item.id,
                            booking_number: item.extendedProps?.booking_number || item.booking_number,
                            start_time: item.start,
                            end_time: item.end,
                            customer: item.extendedProps?.customer || {
                                first_name: item.extendedProps?.customer_name?.split(' ')[0] || '',
                                last_name: item.extendedProps?.customer_name?.split(' ').slice(1).join(' ') || '',
                            },
                            service: {
                                name: item.extendedProps?.service_name || item.title?.split(' - ')[0] || 'Unknown',
                            },
                            staff: item.extendedProps?.staff || {},
                            status: {
                                slug: item.extendedProps?.status_slug || item.status || 'pending',
                                name: item.extendedProps?.status || 'Pending',
                            },
                        };
                    }
                    return item;
                });
                
                console.log('Processed bookings:', this.bookings);
                this.generateCalendar();
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading calendar data:', error);
                console.error('Error details:', {
                    status: error.status,
                    statusText: error.statusText,
                    message: error.message,
                    error: error.error
                });
                // Fallback: try to get bookings with regular endpoint
                this.loadBookingsFallback(startDate, endDate);
            },
        });
    }

    loadBookingsFallback(startDate: Date, endDate: Date): void {
        const params: any = {
            start_date: this.formatDate(startDate),
            end_date: this.formatDate(endDate),
        };
        
        if (this.selectedStaffId) {
            params.staff_id = this.selectedStaffId;
        }
        
        if (this.selectedLocationId) {
            params.location_id = this.selectedLocationId;
        }
        
        if (this.selectedStatus) {
            params.status = this.selectedStatus;
        }

        this.bookingService.getBookings(params).subscribe({
            next: (response) => {
                console.log('Fallback bookings response:', response);
                
                // Handle different response structures
                if (response?.data) {
                    this.bookings = Array.isArray(response.data) ? response.data : [response.data];
                } else if (Array.isArray(response)) {
                    this.bookings = response;
                } else {
                    this.bookings = [];
                }
                
                console.log('Fallback bookings processed:', this.bookings);
                this.generateCalendar();
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading bookings:', error);
                console.error('Error details:', {
                    status: error.status,
                    statusText: error.statusText,
                    message: error.message,
                    error: error.error
                });
                this.bookings = [];
                this.generateCalendar();
                this.loading = false;
            },
        });
    }

    generateCalendar(): void {
        const year = this.currentDate.getFullYear();
        const month = this.currentDate.getMonth();
        
        const firstDay = new Date(year, month, 1);
        const lastDay = new Date(year, month + 1, 0);
        const startDate = new Date(firstDay);
        startDate.setDate(startDate.getDate() - startDate.getDay()); // Start from Sunday
        
        const endDate = new Date(lastDay);
        endDate.setDate(endDate.getDate() + (6 - endDate.getDay())); // End on Saturday
        
        this.calendarDays = [];
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        
        for (let d = new Date(startDate); d <= endDate; d.setDate(d.getDate() + 1)) {
            const date = new Date(d);
            const dateStr = this.formatDate(date);
            
            const dayBookings = this.bookings.filter((booking) => {
                if (!booking.start_time) {
                    return false;
                }
                const bookingDate = new Date(booking.start_time);
                if (isNaN(bookingDate.getTime())) {
                    return false;
                }
                return this.formatDate(bookingDate) === dateStr;
            });
            
            const dayDate = new Date(date);
            dayDate.setHours(0, 0, 0, 0);
            
            this.calendarDays.push({
                date: new Date(date),
                bookings: dayBookings,
                isCurrentMonth: date.getMonth() === month,
                isToday: dayDate.getTime() === today.getTime(),
            });
        }
    }

    getStartOfMonth(date: Date): Date {
        return new Date(date.getFullYear(), date.getMonth(), 1);
    }

    getEndOfMonth(date: Date): Date {
        return new Date(date.getFullYear(), date.getMonth() + 1, 0);
    }

    formatDate(date: Date): string {
        return date.toISOString().split('T')[0];
    }

    previousMonth(): void {
        this.currentDate = new Date(this.currentDate.getFullYear(), this.currentDate.getMonth() - 1, 1);
        this.loadCalendarData();
    }

    nextMonth(): void {
        this.currentDate = new Date(this.currentDate.getFullYear(), this.currentDate.getMonth() + 1, 1);
        this.loadCalendarData();
    }

    goToToday(): void {
        this.currentDate = new Date();
        this.loadCalendarData();
    }

    onFilterChange(): void {
        this.loadCalendarData();
    }

    getStatusColor(status: any): string {
        if (!status) return 'default';
        
        let statusSlug: string;
        if (typeof status === 'string') {
            statusSlug = status;
        } else if (status && typeof status === 'object') {
            statusSlug = (status as any).slug || (status as any).name?.toLowerCase() || 'pending';
        } else {
            statusSlug = 'pending';
        }
        
        const colors: { [key: string]: string } = {
            confirmed: 'primary',
            pending: 'accent',
            completed: 'primary',
            cancelled: 'warn',
            'no_show': 'warn',
        };
        
        return colors[statusSlug] || 'default';
    }

    getStatusName(status: any): string {
        if (!status) return 'Unknown';
        if (typeof status === 'string') {
            return status;
        }
        if (status && typeof status === 'object') {
            return (status as any).name || (status as any).slug || 'Unknown';
        }
        return 'Unknown';
    }

    getDayName(date: Date): string {
        const days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        return days[date.getDay()];
    }

    getMonthYear(): string {
        return this.currentDate.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
    }

    onViewModeChange(): void {
        this.loadCalendarData();
    }

    getBookingTime(booking: Booking): string {
        const date = new Date(booking.start_time);
        return date.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });
    }

    getCustomerName(booking: Booking): string {
        if (booking.customer) {
            return `${booking.customer.first_name || ''} ${booking.customer.last_name || ''}`.trim() || 'Unknown Customer';
        }
        return 'Unknown Customer';
    }

    getServiceName(booking: Booking): string {
        return booking.service?.name || 'Unknown Service';
    }

    getBookingColor(booking: Booking): string {
        const status = booking.status;
        let statusSlug: string;
        
        if (!status) {
            statusSlug = 'pending';
        } else if (typeof status === 'string') {
            statusSlug = status;
        } else if (status && typeof status === 'object') {
            statusSlug = (status as any).slug || (status as any).name?.toLowerCase() || 'pending';
        } else {
            statusSlug = 'pending';
        }
        
        const colors: { [key: string]: string } = {
            confirmed: '#3b82f6', // blue
            pending: '#eab308', // yellow
            completed: '#10b981', // green
            cancelled: '#ef4444', // red
            'no_show': '#ef4444', // red
        };
        
        return colors[statusSlug] || '#9ca3af'; // gray default
    }

    getBookingTextColor(booking: Booking): string {
        const status = booking.status;
        let statusSlug: string;
        
        if (!status) {
            statusSlug = 'pending';
        } else if (typeof status === 'string') {
            statusSlug = status;
        } else if (status && typeof status === 'object') {
            statusSlug = (status as any).slug || (status as any).name?.toLowerCase() || 'pending';
        } else {
            statusSlug = 'pending';
        }
        
        // Use white text for darker backgrounds, black for lighter
        const darkBackgrounds = ['confirmed', 'cancelled', 'no_show'];
        return darkBackgrounds.includes(statusSlug) ? '#ffffff' : '#000000';
    }

    getBookingTooltip(booking: Booking): string {
        const customer = this.getCustomerName(booking);
        const service = this.getServiceName(booking);
        const time = this.getBookingTime(booking);
        const status = this.getStatusName(booking.status);
        const staff = booking.staff ? 
            `${booking.staff.first_name || ''} ${booking.staff.last_name || ''}`.trim() || 
            booking.staff.user?.name || 'Unknown Staff' : 'No Staff';
        
        return `${time} - ${customer}\n${service}\nStaff: ${staff}\nStatus: ${status}`;
    }
}
