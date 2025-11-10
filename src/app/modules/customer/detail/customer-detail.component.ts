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
import { MatTabsModule } from '@angular/material/tabs';
import { MatTooltipModule } from '@angular/material/tooltip';
import { CustomerService } from '../../../core/services/customer.service';
import { Customer, Booking } from '../../../core/models';

@Component({
    selector: 'app-customer-detail',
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
        MatTabsModule,
        MatTooltipModule,
    ],
    templateUrl: './customer-detail.component.html',
    styleUrls: ['./customer-detail.component.scss'],
})
export class CustomerDetailComponent implements OnInit {
    customer: Customer | null = null;
    loading = false;
    error: string | null = null;
    
    bookingsDataSource: MatTableDataSource<Booking> = new MatTableDataSource<Booking>([]);
    bookingsDisplayedColumns: string[] = [
        'booking_number',
        'service',
        'staff',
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
        private customerService: CustomerService,
        private snackBar: MatSnackBar
    ) {}

    ngOnInit(): void {
        const id = this.route.snapshot.paramMap.get('id');
        if (id) {
            this.loadCustomer(Number(id));
        }
    }

    loadCustomer(id: number): void {
        this.loading = true;
        this.error = null;

        this.customerService.getCustomer(id).subscribe({
            next: (response) => {
                this.customer = response.data || response;
                
                // Load bookings if available (set paginator after view init)
                if (this.customer && (this.customer as any).bookings) {
                    this.bookingsDataSource.data = (this.customer as any).bookings || [];
                    setTimeout(() => {
                        if (this.bookingsPaginator) {
                            this.bookingsDataSource.paginator = this.bookingsPaginator;
                        }
                    });
                }
                
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading customer:', error);
                this.error = error.error?.message || 'Failed to load customer details';
                this.loading = false;
            },
        });
    }

    getInitials(customer: Customer): string {
        const firstName = customer.first_name || '';
        const lastName = customer.last_name || '';
        
        if (firstName && lastName) {
            return (firstName[0] + lastName[0]).toUpperCase();
        }
        return '?';
    }

    getFullName(customer: Customer): string {
        if (customer.first_name || customer.last_name) {
            return `${customer.first_name || ''} ${customer.last_name || ''}`.trim();
        }
        return 'N/A';
    }

    getStatusColor(isGlobal: boolean | undefined): string {
        return isGlobal ? 'accent' : 'primary';
    }

    // Helper methods for accessing optional properties
    getIsGlobal(): boolean | undefined {
        return this.customer ? (this.customer as any).is_global : undefined;
    }

    getEmailVerifiedAt(): any {
        return this.customer ? (this.customer as any).email_verified_at : null;
    }

    getSecondaryPhone(): string | null {
        return this.customer ? (this.customer as any).secondary_phone : null;
    }

    getCompany(): string | null {
        return this.customer ? (this.customer as any).company : null;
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

    deleteCustomer(): void {
        if (!this.customer) return;
        
        if (confirm('Are you sure you want to delete this customer?')) {
            this.customerService.deleteCustomer(this.customer.id).subscribe({
                next: () => {
                    this.snackBar.open('Customer deleted successfully', 'Close', {
                        duration: 3000,
                        panelClass: ['success-snackbar'],
                    });
                    this.router.navigate(['/customers']);
                },
                error: (error) => {
                    console.error('Error deleting customer:', error);
                    this.snackBar.open(
                        'Failed to delete customer',
                        'Close',
                        { duration: 3000, panelClass: ['error-snackbar'] }
                    );
                },
            });
        }
    }
}
