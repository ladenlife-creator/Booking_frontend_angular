import { Component, OnInit, AfterViewInit, ViewChild, ElementRef } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Router, RouterModule } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBarModule, MatSnackBar } from '@angular/material/snack-bar';
import { GoogleMapsModule } from '@angular/google-maps';
import { LocationService } from '../../../core/services/location.service';
import { Location } from '../../../core/models';

@Component({
    selector: 'app-location-create',
    standalone: true,
    imports: [
        CommonModule,
        FormsModule,
        RouterModule,
        MatCardModule,
        MatFormFieldModule,
        MatInputModule,
        MatSelectModule,
        MatIconModule,
        MatButtonModule,
        MatCheckboxModule,
        MatProgressSpinnerModule,
        MatSnackBarModule,
        GoogleMapsModule,
    ],
    templateUrl: './location-create.component.html',
    styleUrls: ['./location-create.component.scss'],
})
export class LocationCreateComponent implements OnInit, AfterViewInit {
    @ViewChild('addressInput') addressInput!: ElementRef<HTMLInputElement>;
    
    loading = false;
    googleMapsLoaded = false;
    
    form = {
        name: '',
        description: '',
        address: '',
        city: '',
        state: '',
        postal_code: '',
        country: 'MZ',
        latitude: null as number | null,
        longitude: null as number | null,
        phone: '',
        email: '',
        is_active: true,
        max_capacity: null as number | null,
    };

    // Map properties
    mapOptions: google.maps.MapOptions = {
        center: { lat: -25.965, lng: 32.589 }, // Maputo, Mozambique
        zoom: 15,
        mapTypeId: 'satellite',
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
        // High quality rendering
        styles: [],
        disableDoubleClickZoom: false,
        draggable: true,
        scrollwheel: true,
        tilt: 0,
        restriction: undefined,
    };

    mapMarker: google.maps.MarkerOptions | null = null;
    autocomplete: any = null;

    constructor(
        private locationService: LocationService,
        private router: Router,
        private snackBar: MatSnackBar
    ) {}

    ngOnInit(): void {
        this.checkGoogleMapsLoaded();
    }

    ngAfterViewInit(): void {
        // Initialize autocomplete after view is initialized
        setTimeout(() => {
            if (this.googleMapsLoaded) {
                this.initGoogleMaps();
            }
        }, 500);
    }

    checkGoogleMapsLoaded(): void {
        // Check if Google Maps is already loaded
        const googleMaps = (window as any).google;
        if (googleMaps && googleMaps.maps) {
            this.googleMapsLoaded = true;
            return;
        }

        // Wait for script to load
        const checkInterval = setInterval(() => {
            const googleMaps = (window as any).google;
            if (googleMaps && googleMaps.maps) {
                this.googleMapsLoaded = true;
                clearInterval(checkInterval);
                // Initialize after a short delay to ensure view is ready
                setTimeout(() => {
                    this.initGoogleMaps();
                }, 300);
            }
        }, 200);

        // Stop checking after 15 seconds
        setTimeout(() => {
            clearInterval(checkInterval);
            if (!this.googleMapsLoaded) {
                console.error('Google Maps API not loaded after 15 seconds');
                // Still show the map component - it might load later
                // The map component will handle the error internally
            }
        }, 15000);
    }

    initGoogleMaps(): void {
        if (!this.googleMapsLoaded) {
            return;
        }

        const googleMaps = (window as any).google;
        if (!googleMaps || !googleMaps.maps || !googleMaps.maps.places) {
            console.warn('Google Maps Places API not available');
            return;
        }

        // Initialize Google Places Autocomplete
        if (this.addressInput && this.addressInput.nativeElement) {
            try {
                this.autocomplete = new googleMaps.maps.places.Autocomplete(
                    this.addressInput.nativeElement,
                    {
                        types: ['address'],
                        componentRestrictions: { country: 'mz' }, // Restrict to Mozambique
                    }
                );

                this.autocomplete.addListener('place_changed', () => {
                    const place = this.autocomplete.getPlace();
                    if (place.geometry) {
                        this.onPlaceSelected(place);
                    }
                });
            } catch (error) {
                console.error('Error initializing Google Places Autocomplete:', error);
            }
        }
    }

    onPlaceSelected(place: any): void {
        // Fill address fields from Google Places
        const addressComponents = place.address_components || [];
        
        this.form.address = place.name || '';
        this.form.latitude = place.geometry.location.lat();
        this.form.longitude = place.geometry.location.lng();

        // Parse address components
        addressComponents.forEach((component: any) => {
            const type = component.types[0];
            
            switch (type) {
                case 'street_number':
                    this.form.address = `${component.long_name} ${this.form.address}`;
                    break;
                case 'route':
                    this.form.address = `${this.form.address} ${component.long_name}`.trim();
                    break;
                case 'locality':
                    this.form.city = component.long_name;
                    break;
                case 'administrative_area_level_1':
                    this.form.state = component.long_name;
                    break;
                case 'postal_code':
                    this.form.postal_code = component.long_name;
                    break;
                case 'country':
                    this.form.country = component.short_name;
                    break;
            }
        });

        // Update map marker
        this.updateMapMarker(this.form.latitude, this.form.longitude);
    }

    onMapClick(event: any): void {
        if (event.latLng) {
            const lat = event.latLng.lat();
            const lng = event.latLng.lng();
            
            this.form.latitude = lat;
            this.form.longitude = lng;
            
            this.updateMapMarker(lat, lng);
            this.reverseGeocode(lat, lng);
        }
    }

    updateMapMarker(lat: number, lng: number): void {
        this.mapMarker = {
            position: { lat, lng },
            label: {
                text: '📍',
                color: '#ffffff',
            },
            title: this.form.name || 'Selected Location',
            draggable: true,
        };

        // Update map center
        this.mapOptions = {
            ...this.mapOptions,
            center: { lat, lng },
        };
    }

    reverseGeocode(lat: number, lng: number): void {
        const googleMaps = (window as any).google;
        if (googleMaps && googleMaps.maps && googleMaps.maps.Geocoder) {
            const geocoder = new googleMaps.maps.Geocoder();
            
            geocoder.geocode({ location: { lat, lng } }, (results: any, status: any) => {
                if (status === 'OK' && results && results[0]) {
                    const addressComponents = results[0].address_components || [];
                    
                    // Fill address fields
                    addressComponents.forEach((component: any) => {
                        const type = component.types[0];
                        
                        switch (type) {
                            case 'street_number':
                                this.form.address = component.long_name;
                                break;
                            case 'route':
                                this.form.address = `${this.form.address} ${component.long_name}`.trim();
                                break;
                            case 'locality':
                                this.form.city = component.long_name;
                                break;
                            case 'administrative_area_level_1':
                                this.form.state = component.long_name;
                                break;
                            case 'postal_code':
                                this.form.postal_code = component.long_name;
                                break;
                            case 'country':
                                this.form.country = component.short_name;
                                break;
                        }
                    });

                    // Update address input if it exists
                    if (this.addressInput && this.addressInput.nativeElement) {
                        this.addressInput.nativeElement.value = results[0].formatted_address;
                    }
                }
            });
        }
    }

    onMarkerDragEnd(event: any): void {
        if (event.latLng) {
            const lat = event.latLng.lat();
            const lng = event.latLng.lng();
            
            this.form.latitude = lat;
            this.form.longitude = lng;
            
            this.reverseGeocode(lat, lng);
        }
    }

    onMapReady(): void {
        // Called when Google Map is fully loaded and ready
        this.googleMapsLoaded = true;
        console.log('Google Map is ready');
        
        // Initialize autocomplete after map is ready
        setTimeout(() => {
            this.initGoogleMaps();
        }, 300);
    }

    searchAddress(): void {
        if (!this.form.address.trim()) {
            return;
        }

        const googleMaps = (window as any).google;
        if (googleMaps && googleMaps.maps && googleMaps.maps.Geocoder) {
            const geocoder = new googleMaps.maps.Geocoder();
            
            geocoder.geocode({ address: this.form.address }, (results: any, status: any) => {
                if (status === 'OK' && results && results[0]) {
                    const location = results[0].geometry.location;
                    const lat = location.lat();
                    const lng = location.lng();
                    
                    this.form.latitude = lat;
                    this.form.longitude = lng;
                    
                    this.onPlaceSelected(results[0]);
                } else {
                    this.snackBar.open(
                        'Address not found. Please try a different address.',
                        'Close',
                        { duration: 3000 }
                    );
                }
            });
        }
    }

    onSubmit(): void {
        if (!this.isFormValid()) {
            this.snackBar.open(
                'Please fill in all required fields.',
                'Close',
                { duration: 3000, panelClass: ['error-snackbar'] }
            );
            return;
        }

        if (!this.form.latitude || !this.form.longitude) {
            this.snackBar.open(
                'Please select a location on the map or search for an address.',
                'Close',
                { duration: 3000, panelClass: ['error-snackbar'] }
            );
            return;
        }

        this.loading = true;

        const locationData = {
            name: this.form.name.trim(),
            description: this.form.description.trim() || null,
            address: this.form.address.trim(),
            city: this.form.city.trim(),
            state: this.form.state.trim() || null,
            postal_code: this.form.postal_code.trim(),
            country: this.form.country,
            latitude: this.form.latitude,
            longitude: this.form.longitude,
            phone: this.form.phone.trim() || null,
            email: this.form.email.trim() || null,
            is_active: this.form.is_active,
            max_capacity: this.form.max_capacity || null,
        };

        this.locationService.createLocation(locationData).subscribe({
            next: (response) => {
                this.loading = false;
                this.snackBar.open(
                    'Location created successfully!',
                    'Close',
                    { duration: 3000, panelClass: ['success-snackbar'] }
                );
                this.router.navigate(['/locations']);
            },
            error: (error) => {
                this.loading = false;
                console.error('Error creating location:', error);
                const errorMessage =
                    error.error?.message ||
                    'Failed to create location. Please try again.';
                this.snackBar.open(errorMessage, 'Close', {
                    duration: 5000,
                    panelClass: ['error-snackbar'],
                });
            },
        });
    }

    isFormValid(): boolean {
        return !!(
            this.form.name.trim() &&
            this.form.address.trim() &&
            this.form.city.trim() &&
            this.form.postal_code.trim()
        );
    }
}
