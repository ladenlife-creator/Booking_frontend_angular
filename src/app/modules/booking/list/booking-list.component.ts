import { Component, OnInit, ViewChild } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule } from '@angular/router';
import { MatTableModule, MatTableDataSource } from '@angular/material/table';
import { MatPaginatorModule, MatPaginator } from '@angular/material/paginator';
import { MatSortModule, MatSort } from '@angular/material/sort';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatChipsModule } from '@angular/material/chips';
import { MatMenuModule } from '@angular/material/menu';
import { MatTooltipModule } from '@angular/material/tooltip';
import { FormsModule } from '@angular/forms';
import { BookingService } from '../../../core/services/booking.service';
import { Booking, BookingStatus } from '../../../core/models';
import { LocationBarComponent } from '../../../../../../components/location-bar/location-bar.component';

@Component({
    selector: 'app-booking-list',
    standalone: true,
    imports: [
        CommonModule,
        RouterModule,
        MatTableModule,
        MatPaginatorModule,
        MatSortModule,
        MatButtonModule,
        MatIconModule,
        MatFormFieldModule,
        MatInputModule,
        MatSelectModule,
        MatChipsModule,
        MatMenuModule,
        MatTooltipModule,
        FormsModule,
        LocationBarComponent,
    ],
    templateUrl: './booking-list.component.html',
    styleUrls: ['./booking-list.component.scss'],
})
export class BookingListComponent implements OnInit {
    displayedColumns: string[] = [
        'booking_number',
        'customer',
        'service',
        'staff',
        'booking_date',
        'start_time',
        'status',
        'price',
        'actions',
    ];
    dataSource: MatTableDataSource<Booking>;
    loading = false;
    statuses = Object.values(BookingStatus);
    selectedStatus: string = '';

    @ViewChild(MatPaginator) paginator!: MatPaginator;
    @ViewChild(MatSort) sort!: MatSort;

    constructor(private bookingService: BookingService) {
        this.dataSource = new MatTableDataSource<Booking>([]);
    }

    ngOnInit(): void {
        this.loadBookings();
    }

    loadBookings(): void {
        this.loading = true;
        this.bookingService.getBookings().subscribe({
            next: (response) => {
                this.dataSource.data = response.data || response;
                this.dataSource.paginator = this.paginator;
                this.dataSource.sort = this.sort;
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading bookings:', error);
                this.loading = false;
            },
        });
    }

    applyFilter(event: Event): void {
        const filterValue = (event.target as HTMLInputElement).value;
        this.updateFilters(filterValue.trim().toLowerCase(), this.selectedStatus);
    }

    onStatusChange(status: string): void {
        this.selectedStatus = status;
        const currentFilter = this.dataSource.filter || '';
        this.updateFilters(currentFilter, status);
    }

    private updateFilters(searchFilter: string, statusFilter: string): void {
        this.dataSource.filterPredicate = (data: Booking, filter: string) => {
            // Search filter
            const searchMatch = !searchFilter || 
                data.booking_number?.toLowerCase().includes(searchFilter) ||
                data.customer?.first_name?.toLowerCase().includes(searchFilter) ||
                data.customer?.last_name?.toLowerCase().includes(searchFilter) ||
                data.service?.name?.toLowerCase().includes(searchFilter);
            
            // Status filter
            const statusMatch = !statusFilter || 
                data.status?.toLowerCase() === statusFilter.toLowerCase();
            
            return searchMatch && statusMatch;
        };
        
        // Trigger filter update
        this.dataSource.filter = searchFilter || ' ';
        
        if (this.dataSource.paginator) {
            this.dataSource.paginator.firstPage();
        }
    }

    getStatusColor(status: string): string {
        const colors: { [key: string]: string } = {
            pending: 'warn',
            confirmed: 'primary',
            completed: 'accent',
            cancelled: 'default',
            no_show: 'warn',
        };
        return colors[status] || 'default';
    }

    confirmBooking(id: number): void {
        this.bookingService.confirmBooking(id).subscribe({
            next: () => {
                this.loadBookings();
            },
            error: (error) => {
                console.error('Error confirming booking:', error);
            },
        });
    }

    cancelBooking(id: number): void {
        if (confirm('Are you sure you want to cancel this booking?')) {
            this.bookingService.cancelBooking(id).subscribe({
                next: () => {
                    this.loadBookings();
                },
                error: (error) => {
                    console.error('Error cancelling booking:', error);
                },
            });
        }
    }

    completeBooking(id: number): void {
        this.bookingService.completeBooking(id).subscribe({
            next: () => {
                this.loadBookings();
            },
            error: (error) => {
                console.error('Error completing booking:', error);
            },
        });
    }

    deleteBooking(id: number): void {
        if (confirm('Are you sure you want to delete this booking?')) {
            this.bookingService.deleteBooking(id).subscribe({
                next: () => {
                    this.loadBookings();
                },
                error: (error) => {
                    console.error('Error deleting booking:', error);
                },
            });
        }
    }
}
