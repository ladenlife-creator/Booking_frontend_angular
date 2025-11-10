import { Component, OnInit } from '@angular/core';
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
import { MatChipsModule } from '@angular/material/chips';
import { forkJoin, of } from 'rxjs';
import { catchError } from 'rxjs/operators';
import { ServiceService } from '../../../core/services/service.service';
import { StaffService } from '../../../core/services/staff.service';
import { LocationService } from '../../../core/services/location.service';
import { ServiceCategory, Staff, Location } from '../../../core/models';

@Component({
    selector: 'app-service-create',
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
        MatChipsModule,
    ],
    templateUrl: './service-create.component.html',
    styleUrls: ['./service-create.component.scss'],
})
export class ServiceCreateComponent implements OnInit {
    loading = false;
    loadingData = false;
    
    categories: ServiceCategory[] = [];
    staffMembers: Staff[] = [];
    locations: Location[] = [];
    
    form = {
        service_category_id: null as number | null,
        name: '',
        description: '',
        duration: 60,
        price: 0,
        deposit_amount: 0,
        buffer_time_before: 0,
        buffer_time_after: 0,
        requires_consultation: false,
        is_active: true,
        sort_order: 0,
        staff_ids: [] as number[],
        location_ids: [] as number[],
    };

    constructor(
        private serviceService: ServiceService,
        private staffService: StaffService,
        private locationService: LocationService,
        private router: Router,
        private snackBar: MatSnackBar
    ) {}

    ngOnInit(): void {
        this.loadFormData();
    }

    loadFormData(): void {
        this.loadingData = true;

        forkJoin({
            categories: this.serviceService.getCategories({ active_only: true }).pipe(
                catchError((err) => {
                    console.warn('Error loading categories:', err);
                    return of({ data: [] });
                })
            ),
            staff: this.staffService.getStaff({ active_only: true }).pipe(
                catchError((err) => {
                    console.warn('Error loading staff:', err);
                    return of({ data: [] });
                })
            ),
            locations: this.locationService.getLocations({ active_only: true }).pipe(
                catchError((err) => {
                    console.warn('Error loading locations:', err);
                    return of({ data: [] });
                })
            ),
        }).subscribe({
            next: (results) => {
                this.categories = results.categories.data || results.categories || [];
                this.staffMembers = results.staff.data || results.staff || [];
                this.locations = results.locations.data || results.locations || [];
                this.loadingData = false;
            },
            error: (error) => {
                console.error('Error loading form data:', error);
                this.snackBar.open(
                    'Failed to load form data. Please try again.',
                    'Close',
                    {
                        duration: 5000,
                        panelClass: ['error-snackbar'],
                    }
                );
                this.loadingData = false;
            },
        });
    }

    onSubmit(): void {
        if (!this.isFormValid()) {
            this.snackBar.open(
                'Please fill in all required fields.',
                'Close',
                {
                    duration: 3000,
                    panelClass: ['error-snackbar'],
                }
            );
            return;
        }

        this.loading = true;

        const serviceData = {
            service_category_id: this.form.service_category_id,
            name: this.form.name.trim(),
            description: this.form.description.trim() || null,
            duration: this.form.duration,
            price: this.form.price,
            deposit_amount: this.form.deposit_amount || 0,
            buffer_time_before: this.form.buffer_time_before || 0,
            buffer_time_after: this.form.buffer_time_after || 0,
            requires_consultation: this.form.requires_consultation,
            is_active: this.form.is_active,
            sort_order: this.form.sort_order || 0,
            staff_ids: this.form.staff_ids,
            location_ids: this.form.location_ids,
        };

        this.serviceService.createService(serviceData).subscribe({
            next: (response) => {
                this.loading = false;
                this.snackBar.open(
                    'Service created successfully!',
                    'Close',
                    {
                        duration: 3000,
                        panelClass: ['success-snackbar'],
                    }
                );
                this.router.navigate(['/services']);
            },
            error: (error) => {
                this.loading = false;
                console.error('Error creating service:', error);
                const errorMessage =
                    error.error?.message ||
                    'Failed to create service. Please try again.';
                this.snackBar.open(errorMessage, 'Close', {
                    duration: 5000,
                    panelClass: ['error-snackbar'],
                });
            },
        });
    }

    isFormValid(): boolean {
        return !!(
            this.form.service_category_id &&
            this.form.name.trim() &&
            this.form.duration > 0 &&
            this.form.price >= 0
        );
    }

    formatDuration(minutes: number): string {
        const hours = Math.floor(minutes / 60);
        const mins = minutes % 60;
        if (hours > 0) {
            return mins > 0 ? `${hours}h ${mins}m` : `${hours}h`;
        }
        return `${mins}m`;
    }

    getStaffDisplayName(staff: Staff): string {
        return `${staff.first_name} ${staff.last_name}`;
    }

    getLocationDisplayName(location: Location): string {
        return location.name;
    }

    getStaffById(id: number): Staff | undefined {
        return this.staffMembers.find(s => s.id === id);
    }

    getLocationById(id: number): Location | undefined {
        return this.locations.find(l => l.id === id);
    }

    getStaffName(id: number): string {
        const staff = this.getStaffById(id);
        return staff ? this.getStaffDisplayName(staff) : 'Unknown';
    }

    getLocationName(id: number): string {
        const location = this.getLocationById(id);
        return location ? this.getLocationDisplayName(location) : 'Unknown';
    }
}
