import { Component, OnInit, ViewEncapsulation } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatSelectModule } from '@angular/material/select';
import { MatDatepickerModule } from '@angular/material/datepicker';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatCardModule } from '@angular/material/card';
import { MatChipsModule } from '@angular/material/chips';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatMenuModule } from '@angular/material/menu';
import { MatButtonToggleModule } from '@angular/material/button-toggle';
import { FormsModule, ReactiveFormsModule } from '@angular/forms';
import { DateTime } from 'luxon';
import { Router } from '@angular/router';
import { BookingService } from '../../core/services/booking.service';
import { StaffService } from '../../core/services/staff.service';
import { LocationService } from '../../core/services/location.service';
import { Booking } from '../../core/models';
// LocationBarComponent import removed - using inline location bar in template

interface TimeSlot {
    time: string;
    hour: number;
}

interface ScheduleEvent {
    id: number;
    bookingId: number;
    title: string;
    customer: string;
    service: string;
    staff: string;
    startTime: string;
    endTime: string;
    status: 'confirmed' | 'pending' | 'completed' | 'cancelled';
    color: string;
}

interface DaySchedule {
    date: DateTime;
    dayName: string;
    dayNumber: number;
    isToday: boolean;
    events: ScheduleEvent[];
}

@Component({
    selector: 'app-schedule',
    standalone: true,
    imports: [
        CommonModule,
        RouterModule,
        MatButtonModule,
        MatIconModule,
        MatSelectModule,
        MatDatepickerModule,
        MatFormFieldModule,
        MatInputModule,
        MatCardModule,
        MatChipsModule,
        MatTooltipModule,
        MatProgressSpinnerModule,
        MatMenuModule,
        MatButtonToggleModule,
        FormsModule,
        ReactiveFormsModule,
    ],
    templateUrl: './schedule.component.html',
    styleUrls: ['./schedule.component.scss'],
    encapsulation: ViewEncapsulation.None,
})
export class ScheduleComponent implements OnInit {
    loading = false;
    viewMode: 'day' | 'week' | 'month' = 'week';
    currentDate: DateTime = DateTime.now();
    selectedStaffId: number | null = null;
    selectedLocationId: number | null = null;
    selectedStatus: string | null = null;

    // Time slots from 8 AM to 8 PM
    timeSlots: TimeSlot[] = [];
    weekDays: DaySchedule[] = [];

    // Data from API
    staffList: any[] = [];
    locationList: any[] = [];
    bookings: Booking[] = [];

    // Status options
    statusOptions = [
        { value: null, label: 'Todos os Status' },
        { value: 'confirmed', label: 'Confirmado' },
        { value: 'pending', label: 'Pendente' },
        { value: 'completed', label: 'Concluído' },
        { value: 'cancelled', label: 'Cancelado' },
    ];

    constructor(
        private bookingService: BookingService,
        private staffService: StaffService,
        private locationService: LocationService,
        private router: Router
    ) {}

    ngOnInit(): void {
        this.generateTimeSlots();
        this.loadStaffMembers();
        this.loadLocations();
        this.loadBookings();
    }

    loadStaffMembers(): void {
        this.staffService.getStaff().subscribe({
            next: (response) => {
                this.staffList = response.data || response || [];
            },
            error: (error) => {
                console.error('Error loading staff:', error);
            },
        });
    }

    loadLocations(): void {
        this.locationService.getLocations().subscribe({
            next: (response) => {
                this.locationList = response.data || response || [];
            },
            error: (error) => {
                console.error('Error loading locations:', error);
            },
        });
    }

    loadBookings(): void {
        this.loading = true;
        this.generateWeekDays();

        const startOfWeek = this.currentDate.startOf('week');
        const endOfWeek = this.currentDate.endOf('week');

        const params: any = {
            start_date: startOfWeek.toISODate(),
            end_date: endOfWeek.toISODate(),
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
                this.bookings = response.data || response || [];
                this.distributeEvents();
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading bookings:', error);
                this.bookings = [];
                this.distributeEvents();
                this.loading = false;
            },
        });
    }

    generateTimeSlots(): void {
        for (let hour = 8; hour <= 20; hour++) {
            this.timeSlots.push({
                time: `${hour.toString().padStart(2, '0')}:00`,
                hour: hour,
            });
        }
    }

    generateWeekDays(): void {
        const startOfWeek = this.currentDate.startOf('week');
        this.weekDays = [];

        for (let i = 0; i < 7; i++) {
            const date = startOfWeek.plus({ days: i });
            this.weekDays.push({
                date: date,
                dayName: date.toFormat('EEE'),
                dayNumber: date.day,
                isToday: date.hasSame(DateTime.now(), 'day'),
                events: [],
            });
        }
    }

    distributeEvents(): void {
        // Clear events from all days
        this.weekDays.forEach((day) => {
            day.events = [];
        });

        // Convert bookings to schedule events and distribute by date
        this.bookings.forEach((booking) => {
            if (!booking.start_time) return;

            const bookingDate = DateTime.fromISO(booking.start_time);
            const dayIndex = bookingDate.diff(this.currentDate.startOf('week'), 'days').days;

            if (dayIndex >= 0 && dayIndex < 7) {
                const event = this.convertBookingToEvent(booking);
                this.weekDays[dayIndex].events.push(event);
            }
        });

        // Sort events by start time
        this.weekDays.forEach((day) => {
            day.events.sort((a, b) => a.startTime.localeCompare(b.startTime));
        });
    }

    convertBookingToEvent(booking: Booking): ScheduleEvent {
        const startDate = DateTime.fromISO(booking.start_time);
        const endDate = booking.end_time ? DateTime.fromISO(booking.end_time) : startDate.plus({ hours: 1 });

        const statusSlug = this.getStatusSlug(booking.status);
        const color = this.getStatusColorHex(statusSlug);

        return {
            id: booking.id,
            bookingId: booking.id,
            title: booking.service?.name || 'Unknown Service',
            customer: this.getCustomerName(booking),
            service: booking.service?.name || 'Unknown Service',
            staff: this.getStaffName(booking),
            startTime: startDate.toFormat('HH:mm'),
            endTime: endDate.toFormat('HH:mm'),
            status: statusSlug as 'confirmed' | 'pending' | 'completed' | 'cancelled',
            color: color,
        };
    }

    getStatusSlug(status: any): string {
        if (!status) return 'pending';
        if (typeof status === 'string') return status;
        return (status as any).slug || (status as any).name?.toLowerCase() || 'pending';
    }

    getStatusColorHex(statusSlug: string): string {
        const colors: Record<string, string> = {
            confirmed: '#10b981', // green
            pending: '#f59e0b', // yellow
            completed: '#6b7280', // gray
            cancelled: '#ef4444', // red
        };
        return colors[statusSlug] || '#9ca3af';
    }

    getCustomerName(booking: Booking): string {
        if (booking.customer) {
            return `${booking.customer.first_name || ''} ${booking.customer.last_name || ''}`.trim() || 'Unknown Customer';
        }
        return 'Unknown Customer';
    }

    getStaffName(booking: Booking): string {
        if (booking.staff) {
            if (booking.staff.user?.name) {
                return booking.staff.user.name;
            }
            return `${booking.staff.first_name || ''} ${booking.staff.last_name || ''}`.trim() || 'Unknown Staff';
        }
        return 'Unknown Staff';
    }

    previousWeek(): void {
        this.currentDate = this.currentDate.minus({ weeks: 1 });
        this.loadBookings();
    }

    nextWeek(): void {
        this.currentDate = this.currentDate.plus({ weeks: 1 });
        this.loadBookings();
    }

    goToToday(): void {
        this.currentDate = DateTime.now();
        this.loadBookings();
    }

    changeViewMode(mode: 'day' | 'week' | 'month'): void {
        this.viewMode = mode;
        if (mode === 'week') {
            this.loadBookings();
        }
    }

    onFilterChange(): void {
        this.loadBookings();
    }

    getEventPosition(event: ScheduleEvent): any {
        const [startHour, startMinute] = event.startTime.split(':').map(Number);
        const [endHour, endMinute] = event.endTime.split(':').map(Number);

        const startOffset = (startHour - 8) * 60 + startMinute;
        const duration = (endHour - startHour) * 60 + (endMinute - startMinute);

        return {
            top: `${(startOffset / 60) * 80}px`,
            height: `${(duration / 60) * 80 - 4}px`,
        };
    }

    getStatusColor(status: string): string {
        const colors: Record<string, string> = {
            confirmed: 'bg-green-100 text-green-800 border-green-300',
            pending: 'bg-yellow-100 text-yellow-800 border-yellow-300',
            completed: 'bg-gray-100 text-gray-800 border-gray-300',
            cancelled: 'bg-red-100 text-red-800 border-red-300',
        };
        return colors[status] || colors.pending;
    }

    onEventClick(event: ScheduleEvent): void {
        // Navigate to booking detail
        this.router.navigate(['/bookings', event.bookingId]);
    }

    createNewEvent(day: DaySchedule, timeSlot: TimeSlot): void {
        // Navigate to create booking with date and time pre-filled
        const dateTime = day.date.set({ hour: timeSlot.hour, minute: 0 });
        this.router.navigate(['/bookings/create'], {
            queryParams: {
                date: dateTime.toISODate(),
                time: timeSlot.time,
            },
        });
    }

    get weekRange(): string {
        const start = this.weekDays[0]?.date.toFormat('dd MMM');
        const end = this.weekDays[6]?.date.toFormat('dd MMM yyyy');
        return `${start} - ${end}`;
    }
}
