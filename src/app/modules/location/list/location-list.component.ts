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
import { MatDividerModule } from '@angular/material/divider';
import { MatTabsModule } from '@angular/material/tabs';
import { FormsModule } from '@angular/forms';
import { GoogleMapsModule } from '@angular/google-maps';
import { LocationService } from '../../../core/services/location.service';
import { Location } from '../../../core/models';
import { LocationBarComponent } from '../../../../../../components/location-bar/location-bar.component';

@Component({
    selector: 'app-location-list',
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
        MatDividerModule,
        MatTabsModule,
        FormsModule,
        GoogleMapsModule,
        LocationBarComponent,
    ],
    templateUrl: './location-list.component.html',
    styleUrls: ['./location-list.component.scss'],
})
export class LocationListComponent implements OnInit {
    displayedColumns: string[] = [
        'name',
        'address',
        'city',
        'phone',
        'status',
        'actions',
    ];
    dataSource: MatTableDataSource<Location>;
    loading = false;
    selectedStatus: string = '';
    viewMode: 'list' | 'map' = 'list';

    // Map properties
    mapOptions: google.maps.MapOptions = {
        center: { lat: -25.965, lng: 32.589 }, // Default center (Maputo, Mozambique)
        zoom: 12,
        mapTypeId: 'satellite', // Satellite view by default
        mapTypeControl: true,
        mapTypeControlOptions: {
            mapTypeIds: ['roadmap', 'satellite', 'hybrid', 'terrain'],
            position: 1, // TOP_RIGHT
        },
        streetViewControl: true,
        fullscreenControl: true,
        zoomControl: true,
        zoomControlOptions: {
            position: 6, // RIGHT_CENTER
        },
        disableDefaultUI: false,
        clickableIcons: true,
        keyboardShortcuts: true,
        gestureHandling: 'cooperative',
        draggable: true,
        scrollwheel: true,
        tilt: 0,
    };
    mapMarkers: google.maps.MarkerOptions[] = [];

    @ViewChild(MatPaginator) paginator!: MatPaginator;
    @ViewChild(MatSort) sort!: MatSort;

    googleMapsLoaded = false;

    constructor(private locationService: LocationService) {
        this.dataSource = new MatTableDataSource<Location>([]);
        this.checkGoogleMapsLoaded();
    }

    ngOnInit(): void {
        this.loadLocations();
    }

    checkGoogleMapsLoaded(): void {
        // Check if Google Maps is loaded
        const checkInterval = setInterval(() => {
            const googleMaps = (window as any).google;
            if (googleMaps && googleMaps.maps) {
                this.googleMapsLoaded = true;
                clearInterval(checkInterval);
            }
        }, 100);

        // Stop checking after 10 seconds
        setTimeout(() => {
            clearInterval(checkInterval);
            if (!this.googleMapsLoaded) {
                console.warn('Google Maps API not loaded. Please check your API key in index.html');
            }
        }, 10000);
    }

    loadLocations(): void {
        this.loading = true;
        this.locationService.getLocations().subscribe({
            next: (response) => {
                const locations = response.data || response;
                this.dataSource.data = locations;
                this.dataSource.paginator = this.paginator;
                this.dataSource.sort = this.sort;
                this.updateMapMarkers(locations);
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading locations:', error);
                this.loading = false;
            },
        });
    }

    updateMapMarkers(locations: Location[]): void {
        this.mapMarkers = locations
            .filter((location) => location.latitude && location.longitude)
            .map((location) => ({
                position: {
                    lat: location.latitude!,
                    lng: location.longitude!,
                },
                label: {
                    text: location.name,
                    color: '#ffffff',
                },
                title: location.name,
                info: this.getLocationInfo(location),
            }));

        // Update map center if we have locations
        if (this.mapMarkers.length > 0) {
            const firstMarker = this.mapMarkers[0];
            if (firstMarker.position) {
                this.mapOptions = {
                    ...this.mapOptions,
                    center: firstMarker.position,
                };
            }
        }
    }

    getLocationInfo(location: Location): string {
        const parts: string[] = [];
        if (location.address || location.address_line1) {
            parts.push(location.address || location.address_line1);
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
        return parts.join(', ') || location.name;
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
        this.dataSource.filterPredicate = (data: Location, filter: string) => {
            // Search filter
            const searchMatch =
                !searchFilter ||
                data.name?.toLowerCase().includes(searchFilter) ||
                data.city?.toLowerCase().includes(searchFilter) ||
                data.address?.toLowerCase().includes(searchFilter) ||
                data.address_line1?.toLowerCase().includes(searchFilter) ||
                data.description?.toLowerCase().includes(searchFilter);

            // Status filter
            const statusMatch =
                !statusFilter ||
                (statusFilter === 'active' && data.is_active) ||
                (statusFilter === 'inactive' && !data.is_active);

            return searchMatch && statusMatch;
        };

        // Trigger filter update
        this.dataSource.filter = searchFilter || ' ';

        if (this.dataSource.paginator) {
            this.dataSource.paginator.firstPage();
        }
    }

    getStatusColor(isActive: boolean): string {
        return isActive ? 'primary' : 'default';
    }

    getStatusText(isActive: boolean): string {
        return isActive ? 'Active' : 'Inactive';
    }

    getFullAddress(location: Location): string {
        const parts: string[] = [];
        if (location.address || location.address_line1) {
            parts.push(location.address || location.address_line1);
        }
        if (location.address_line2) {
            parts.push(location.address_line2);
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
        return parts.join(', ') || 'No address';
    }

    onMarkerClick(event: any): void {
        // You can add custom behavior when a marker is clicked
        console.log('Marker clicked:', event);
    }

    deleteLocation(id: number): void {
        if (confirm('Are you sure you want to delete this location?')) {
            this.locationService.deleteLocation(id).subscribe({
                next: () => {
                    this.loadLocations();
                },
                error: (error) => {
                    console.error('Error deleting location:', error);
                },
            });
        }
    }
}
