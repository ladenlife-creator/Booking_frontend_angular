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
            const customerName = this.getCustomerName(data).toLowerCase();
            const staffName = this.getStaffName(data).toLowerCase();
            const searchMatch = !searchFilter || 
                data.booking_number?.toLowerCase().includes(searchFilter) ||
                customerName.includes(searchFilter) ||
                staffName.includes(searchFilter) ||
                data.service?.name?.toLowerCase().includes(searchFilter);
            
            // Status filter
            const statusSlug = this.getStatusSlug(data.status);
            const statusMatch = !statusFilter || 
                statusSlug.toLowerCase() === statusFilter.toLowerCase();
            
            return searchMatch && statusMatch;
        };
        
        // Trigger filter update
        this.dataSource.filter = searchFilter || ' ';
        
        if (this.dataSource.paginator) {
            this.dataSource.paginator.firstPage();
        }
    }

    getStatusSlug(status: any): string {
        if (!status) return 'pending';
        if (typeof status === 'string') return status;
        return (status as any).slug || (status as any).name?.toLowerCase() || 'pending';
    }

    getStatusLabel(status: any): string {
        const statusSlug = this.getStatusSlug(status);
        const labels: { [key: string]: string } = {
            pending: 'Pendente',
            confirmed: 'Confirmado',
            completed: 'Concluído',
            cancelled: 'Cancelado',
            no_show: 'Não Compareceu',
        };
        return labels[statusSlug] || statusSlug;
    }

    getStatusColor(status: any): string {
        const statusSlug = this.getStatusSlug(status);
        const colors: { [key: string]: string } = {
            pending: 'warn',      // Amarelo/Laranja para pendente
            confirmed: 'primary',   // Azul para confirmado
            completed: 'accent',   // Verde para concluído
            cancelled: 'default',  // Cinza para cancelado
            no_show: 'warn',       // Amarelo/Laranja para não compareceu
        };
        return colors[statusSlug] || 'default';
    }

    getStatusColorClass(status: any): string {
        const statusSlug = this.getStatusSlug(status);
        const classes: { [key: string]: string } = {
            pending: 'bg-yellow-100 text-yellow-800 border-yellow-300',
            confirmed: 'bg-blue-100 text-blue-800 border-blue-300',
            completed: 'bg-green-100 text-green-800 border-green-300',
            cancelled: 'bg-red-100 text-red-800 border-red-300',
            no_show: 'bg-gray-100 text-gray-800 border-gray-300',
        };
        return classes[statusSlug] || 'bg-gray-100 text-gray-800 border-gray-300';
    }

    getStaffName(booking: Booking): string {
        if (booking.staff) {
            // Try user name first
            if (booking.staff.user?.name) {
                return booking.staff.user.name;
            }
            // Then try first_name and last_name
            const fullName = `${booking.staff.first_name || ''} ${booking.staff.last_name || ''}`.trim();
            if (fullName) {
                return fullName;
            }
            // Finally, use email
            if (booking.staff.email) {
                return booking.staff.email;
            }
        }
        return '-';
    }

    getCustomerName(booking: Booking): string {
        if (booking.customer) {
            const fullName = `${booking.customer.first_name || ''} ${booking.customer.last_name || ''}`.trim();
            if (fullName) {
                return fullName;
            }
            // Use email if no name
            if (booking.customer.email) {
                return booking.customer.email;
            }
        }
        return '-';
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
        if (confirm('Tem certeza que deseja cancelar esta reserva?')) {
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
        if (confirm('Tem certeza que deseja eliminar esta reserva?')) {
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
