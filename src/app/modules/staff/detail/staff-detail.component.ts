import { Component, OnInit, ViewChild } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, Router, RouterModule } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatChipsModule } from '@angular/material/chips';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { MatTableModule, MatTableDataSource } from '@angular/material/table';
import { MatPaginatorModule, MatPaginator } from '@angular/material/paginator';
import { MatTooltipModule } from '@angular/material/tooltip';
import { StaffService } from '../../../core/services/staff.service';
import { Staff, Booking } from '../../../core/models';

@Component({
    selector: 'app-staff-detail',
    standalone: true,
    imports: [
        CommonModule,
        RouterModule,
        MatCardModule,
        MatButtonModule,
        MatIconModule,
        MatChipsModule,
        MatProgressSpinnerModule,
        MatSnackBarModule,
        MatTableModule,
        MatPaginatorModule,
        MatTooltipModule,
    ],
    templateUrl: './staff-detail.component.html',
    styleUrls: ['./staff-detail.component.scss'],
})
export class StaffDetailComponent implements OnInit {
    staff: Staff | null = null;
    loading = false;
    error: string | null = null;
    
    bookingsDataSource: MatTableDataSource<Booking> = new MatTableDataSource<Booking>([]);
    bookingsDisplayedColumns: string[] = [
        'booking_number',
        'customer',
        'service',
        'booking_date',
        'start_time',
        'status',
        'price',
        'actions',
    ];

    @ViewChild(MatPaginator) bookingsPaginator!: MatPaginator;

    constructor(
        public route: ActivatedRoute,
        private router: Router,
        private staffService: StaffService,
        private snackBar: MatSnackBar
    ) {}

    ngOnInit(): void {
        const id = this.route.snapshot.paramMap.get('id');
        if (id) {
            this.loadStaff(Number(id));
        }
    }

    retry(): void {
        const id = this.route.snapshot.paramMap.get('id');
        if (id) {
            this.loadStaff(Number(id));
        }
    }

    loadStaff(id: number): void {
        this.loading = true;
        this.error = null;

        this.staffService.getStaffMember(id).subscribe({
            next: (response) => {
                this.staff = response.data || response;
                
                // Load bookings if available
                if (this.staff && (this.staff as any).bookings) {
                    const bookings = Array.isArray((this.staff as any).bookings) 
                        ? (this.staff as any).bookings 
                        : [];
                    this.bookingsDataSource.data = bookings;
                    setTimeout(() => {
                        if (this.bookingsPaginator) {
                            this.bookingsDataSource.paginator = this.bookingsPaginator;
                        }
                    });
                } else {
                    this.bookingsDataSource.data = [];
                }
                
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading staff:', error);
                
                // Handle specific error cases
                if (error.status === 403 && error.error?.code === 'UNAUTHORIZED_ROLE') {
                    this.error = 'Access denied: Your user role does not have permission to view this staff member.';
                    // Don't redirect to avoid infinite loop if staff list also has 403
                    this.loading = false;
                    return;
                } else if (error.status === 401) {
                    this.error = 'Unauthorized: Please log in to access staff information.';
                } else if (error.status === 404) {
                    this.error = 'Staff member not found.';
                    // Only redirect if not already on staff list
                    if (!this.router.url.includes('/staff') || this.router.url.includes('/staff/')) {
                        this.snackBar.open('Staff member not found. Redirecting...', 'Close', {
                            duration: 2000,
                            panelClass: ['error-snackbar'],
                        });
                        setTimeout(() => {
                            this.router.navigate(['/staff']);
                        }, 1000);
                    }
                    this.loading = false;
                    return;
                } else {
                    this.error = error.error?.message || error.error?.error || 'Failed to load staff details';
                }
                
                // Always set loading to false
                this.loading = false;
            },
        });
    }

    getInitials(staff: Staff): string {
        if (staff.user?.name) {
            const parts = staff.user.name.split(' ');
            if (parts.length >= 2) {
                return (parts[0][0] + parts[1][0]).toUpperCase();
            }
            return staff.user.name.charAt(0).toUpperCase();
        }
        if (staff.first_name || staff.last_name) {
            return ((staff.first_name?.[0] || '') + (staff.last_name?.[0] || '')).toUpperCase();
        }
        return '?';
    }

    getFullName(staff: Staff): string {
        if (staff.user?.name) {
            return staff.user.name;
        }
        if (staff.first_name || staff.last_name) {
            return `${staff.first_name || ''} ${staff.last_name || ''}`.trim();
        }
        return 'N/A';
    }

    getSpecialties(specialties: any): string[] {
        if (!specialties) return [];
        if (Array.isArray(specialties)) return specialties;
        if (typeof specialties === 'string') {
            try {
                const parsed = JSON.parse(specialties);
                return Array.isArray(parsed) ? parsed : [];
            } catch {
                return [specialties];
            }
        }
        return [];
    }

    getCertifications(certifications: any): string[] {
        if (!certifications) return [];
        if (Array.isArray(certifications)) return certifications;
        if (typeof certifications === 'string') {
            try {
                const parsed = JSON.parse(certifications);
                return Array.isArray(parsed) ? parsed : [];
            } catch {
                return [certifications];
            }
        }
        return [];
    }

    // Helper methods for accessing staff properties
    getStaffSpecialties(): string[] {
        if (!this.staff) return [];
        return this.getSpecialties((this.staff as any).specialties);
    }

    getStaffCertifications(): string[] {
        if (!this.staff) return [];
        return this.getCertifications((this.staff as any).certifications);
    }

    getIsBookable(): boolean {
        return this.staff ? (this.staff as any).is_bookable : false;
    }

    // Helper methods for accessing optional properties
    getBookings(): any[] | null {
        return this.staff ? (this.staff as any).bookings : null;
    }

    hasBookings(): boolean {
        const bookings = this.getBookings();
        return bookings !== null && bookings !== undefined && bookings.length > 0;
    }

    getHourlyRate(): number | null {
        return this.staff ? (this.staff as any).hourly_rate : null;
    }

    getCommissionRate(): number | null {
        return this.staff ? (this.staff as any).commission_rate : null;
    }

    getEmployeeId(): string | null {
        return this.staff ? (this.staff as any).employee_id : null;
    }

    getHireDate(): string | null {
        return this.staff ? (this.staff as any).hire_date : null;
    }

    getMaxBookingsPerDay(): number | null {
        return this.staff ? (this.staff as any).max_bookings_per_day : null;
    }

    getBookingStatusColor(status: any): string {
        // Handle both enum string and object with slug/name
        let statusValue = status;
        if (typeof status === 'object' && status !== null) {
            statusValue = status.slug || status.name || status;
        }
        if (typeof statusValue !== 'string') {
            statusValue = String(statusValue);
        }
        
        const colors: { [key: string]: string } = {
            pending: 'warn',
            confirmed: 'primary',
            completed: 'accent',
            cancelled: 'default',
            no_show: 'warn',
            rescheduled: 'accent',
        };
        return colors[statusValue.toLowerCase()] || 'default';
    }

    getBookingStatusName(status: any): string {
        if (!status) return 'Unknown';
        if (typeof status === 'object' && status !== null) {
            return status.name || status.slug || String(status);
        }
        return String(status);
    }

    toggleStaffStatus(): void {
        if (!this.staff) return;
        
        const action = this.staff.is_active ? 'deactivate' : 'activate';
        if (confirm(`Are you sure you want to ${action} this staff member?`)) {
            this.staffService.updateStaff(this.staff.id, { is_active: !this.staff.is_active }).subscribe({
                next: () => {
                    this.snackBar.open(`Staff member ${action}d successfully`, 'Close', {
                        duration: 3000,
                        panelClass: ['success-snackbar'],
                    });
                    this.loadStaff(this.staff!.id);
                },
                error: (error) => {
                    console.error(`Error ${action}ing staff:`, error);
                    this.snackBar.open(
                        `Failed to ${action} staff member`,
                        'Close',
                        { duration: 3000, panelClass: ['error-snackbar'] }
                    );
                },
            });
        }
    }

    deleteStaff(): void {
        if (!this.staff) return;
        
        if (confirm('Are you sure you want to delete this staff member?')) {
            this.staffService.deleteStaff(this.staff.id).subscribe({
                next: () => {
                    this.snackBar.open('Staff member deleted successfully', 'Close', {
                        duration: 3000,
                        panelClass: ['success-snackbar'],
                    });
                    this.router.navigate(['/staff']);
                },
                error: (error) => {
                    console.error('Error deleting staff:', error);
                    this.snackBar.open(
                        'Failed to delete staff member',
                        'Close',
                        { duration: 3000, panelClass: ['error-snackbar'] }
                    );
                },
            });
        }
    }
}
