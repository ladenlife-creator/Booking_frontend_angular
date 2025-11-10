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
import { GoogleMapsModule } from '@angular/google-maps';
import { LocationService } from '../../../core/services/location.service';
import { Location, Booking } from '../../../core/models';

@Component({
    selector: 'app-location-detail',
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
        GoogleMapsModule,
    ],
    templateUrl: './location-detail.component.html',
    styleUrls: ['./location-detail.component.scss'],
})
export class LocationDetailComponent implements OnInit {
    location: Location | null = null;
    loading = false;
    error: string | null = null;
    
    bookingsDataSource: MatTableDataSource<Booking> = new MatTableDataSource<Booking>([]);
    bookingsDisplayedColumns: string[] = [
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

    // Map properties
    mapOptions: google.maps.MapOptions = {
        center: { lat: -25.965, lng: 32.589 },
        zoom: 15,
        mapTypeId: 'satellite',
        mapTypeControl: true,
        mapTypeControlOptions: {
            mapTypeIds: ['roadmap', 'satellite', 'hybrid', 'terrain'],
            position: 1,
        },
        streetViewControl: true,
        fullscreenControl: true,
        zoomControl: true,
    };
    mapMarker: google.maps.MarkerOptions | null = null;
    googleMapsLoaded = false;

    @ViewChild(MatPaginator) bookingsPaginator!: MatPaginator;

    constructor(
        private route: ActivatedRoute,
        private router: Router,
        private locationService: LocationService,
        private snackBar: MatSnackBar
    ) {}

    ngOnInit(): void {
        const id = this.route.snapshot.paramMap.get('id');
        if (id) {
            this.loadLocation(Number(id));
        }
        this.checkGoogleMapsLoaded();
    }

    checkGoogleMapsLoaded(): void {
        if (typeof google !== 'undefined' && google.maps) {
            this.googleMapsLoaded = true;
        } else {
            const checkInterval = setInterval(() => {
                if (typeof google !== 'undefined' && google.maps) {
                    this.googleMapsLoaded = true;
                    clearInterval(checkInterval);
                }
            }, 100);
            
            setTimeout(() => {
                if (!this.googleMapsLoaded) {
                    clearInterval(checkInterval);
                }
            }, 10000);
        }
    }

    loadLocation(id: number): void {
        this.loading = true;
        this.error = null;

        this.locationService.getLocation(id).subscribe({
            next: (response) => {
                this.location = response.data || response;
                
                // Update map center and marker if coordinates are available
                if (this.location && this.location.latitude && this.location.longitude) {
                    this.mapOptions = {
                        ...this.mapOptions,
                        center: { lat: this.location.latitude, lng: this.location.longitude },
                    };
                    this.mapMarker = {
                        position: { lat: this.location.latitude, lng: this.location.longitude },
                        title: this.location.name,
                        draggable: false,
                    };
                }
                
                // Load bookings if available
                if (this.location && (this.location as any).bookings) {
                    this.bookingsDataSource.data = (this.location as any).bookings || [];
                    setTimeout(() => {
                        if (this.bookingsPaginator) {
                            this.bookingsDataSource.paginator = this.bookingsPaginator;
                        }
                    });
                }
                
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading location:', error);
                this.error = error.error?.message || 'Failed to load location details';
                this.loading = false;
            },
        });
    }

    getInitials(location: Location): string {
        const name = location.name || '';
        const parts = name.split(' ');
        if (parts.length >= 2) {
            return (parts[0][0] + parts[1][0]).toUpperCase();
        }
        return name.charAt(0).toUpperCase() || '?';
    }

    getFullAddress(location: Location): string {
        const parts: string[] = [];
        if (location.address || location.address_line1) {
            parts.push(location.address || location.address_line1 || '');
        }
        if (location.city) {
            parts.push(location.city);
        }
        if (location.state) {
            parts.push(location.state);
        }
        if (location.postal_code) {
            parts.push(location.postal_code);
        }
        if (location.country) {
            parts.push(location.country);
        }
        return parts.join(', ');
    }

    // Helper methods for accessing optional properties
    getBookings(): any[] | null {
        return this.location ? (this.location as any).bookings : null;
    }

    hasBookings(): boolean {
        const bookings = this.getBookings();
        return bookings !== null && bookings !== undefined && bookings.length > 0;
    }

    getComputed(): any {
        return this.location ? (this.location as any).computed : null;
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

    toggleLocationStatus(): void {
        if (!this.location) return;
        
        const action = this.location.is_active ? 'deactivate' : 'activate';
        if (confirm(`Are you sure you want to ${action} this location?`)) {
            this.locationService.updateLocation(this.location.id, { is_active: !this.location.is_active }).subscribe({
                next: () => {
                    this.snackBar.open(`Location ${action}d successfully`, 'Close', {
                        duration: 3000,
                        panelClass: ['success-snackbar'],
                    });
                    this.loadLocation(this.location!.id);
                },
                error: (error) => {
                    console.error(`Error ${action}ing location:`, error);
                    this.snackBar.open(
                        `Failed to ${action} location`,
                        'Close',
                        { duration: 3000, panelClass: ['error-snackbar'] }
                    );
                },
            });
        }
    }

    deleteLocation(): void {
        if (!this.location) return;
        
        if (confirm('Are you sure you want to delete this location?')) {
            this.locationService.deleteLocation(this.location.id).subscribe({
                next: () => {
                    this.snackBar.open('Location deleted successfully', 'Close', {
                        duration: 3000,
                        panelClass: ['success-snackbar'],
                    });
                    this.router.navigate(['/locations']);
                },
                error: (error) => {
                    console.error('Error deleting location:', error);
                    this.snackBar.open(
                        'Failed to delete location',
                        'Close',
                        { duration: 3000, panelClass: ['error-snackbar'] }
                    );
                },
            });
        }
    }
}
