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
import { ServiceService } from '../../../core/services/service.service';
import { Service, Booking } from '../../../core/models';

@Component({
    selector: 'app-service-detail',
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
    templateUrl: './service-detail.component.html',
    styleUrls: ['./service-detail.component.scss'],
})
export class ServiceDetailComponent implements OnInit {
    service: Service | null = null;
    loading = false;
    error: string | null = null;
    
    bookingsDataSource: MatTableDataSource<Booking> = new MatTableDataSource<Booking>([]);
    bookingsDisplayedColumns: string[] = [
        'booking_number',
        'customer',
        'booking_date',
        'start_time',
        'status',
        'price',
        'actions',
    ];

    @ViewChild(MatPaginator) bookingsPaginator!: MatPaginator;

    constructor(
        private route: ActivatedRoute,
        private router: Router,
        private serviceService: ServiceService,
        private snackBar: MatSnackBar
    ) {}

    ngOnInit(): void {
        const id = this.route.snapshot.paramMap.get('id');
        if (id) {
            this.loadService(Number(id));
        }
    }

    loadService(id: number): void {
        this.loading = true;
        this.error = null;

        this.serviceService.getService(id).subscribe({
            next: (response) => {
                this.service = response.data || response;
                
                // Load bookings if available
                if (this.service && (this.service as any).bookings) {
                    this.bookingsDataSource.data = (this.service as any).bookings || [];
                    setTimeout(() => {
                        if (this.bookingsPaginator) {
                            this.bookingsDataSource.paginator = this.bookingsPaginator;
                        }
                    });
                }
                
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading service:', error);
                this.error = error.error?.message || 'Failed to load service details';
                this.loading = false;
            },
        });
    }

    formatDuration(duration: number): string {
        const hours = Math.floor(duration / 60);
        const minutes = duration % 60;
        
        if (hours > 0) {
            return minutes > 0 ? `${hours}h ${minutes}m` : `${hours}h`;
        }
        return `${minutes}m`;
    }

    // Helper methods for accessing optional properties
    getBookings(): any[] | null {
        return this.service ? (this.service as any).bookings : null;
    }

    hasBookings(): boolean {
        const bookings = this.getBookings();
        return bookings !== null && bookings !== undefined && bookings.length > 0;
    }

    getBookingsCount(): number {
        const bookings = this.getBookings();
        return bookings ? bookings.length : 0;
    }

    getBookingStatusColor(status: string): string {
        const colors: { [key: string]: string } = {
            pending: 'warn',
            confirmed: 'primary',
            completed: 'accent',
            cancelled: 'default',
            no_show: 'warn',
        };
        return colors[status?.toLowerCase()] || 'default';
    }

    toggleServiceStatus(): void {
        if (!this.service) return;
        
        const action = this.service.is_active ? 'deactivate' : 'activate';
        if (confirm(`Are you sure you want to ${action} this service?`)) {
            this.serviceService.updateService(this.service.id, { is_active: !this.service.is_active }).subscribe({
                next: () => {
                    this.snackBar.open(`Service ${action}d successfully`, 'Close', {
                        duration: 3000,
                        panelClass: ['success-snackbar'],
                    });
                    this.loadService(this.service!.id);
                },
                error: (error) => {
                    console.error(`Error ${action}ing service:`, error);
                    this.snackBar.open(
                        `Failed to ${action} service`,
                        'Close',
                        { duration: 3000, panelClass: ['error-snackbar'] }
                    );
                },
            });
        }
    }

    deleteService(): void {
        if (!this.service) return;
        
        if (confirm('Are you sure you want to delete this service?')) {
            this.serviceService.deleteService(this.service.id).subscribe({
                next: () => {
                    this.snackBar.open('Service deleted successfully', 'Close', {
                        duration: 3000,
                        panelClass: ['success-snackbar'],
                    });
                    this.router.navigate(['/services']);
                },
                error: (error) => {
                    console.error('Error deleting service:', error);
                    this.snackBar.open(
                        'Failed to delete service',
                        'Close',
                        { duration: 3000, panelClass: ['error-snackbar'] }
                    );
                },
            });
        }
    }
}
