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
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { StaffService } from '../../../core/services/staff.service';
import { ServiceService } from '../../../core/services/service.service';
import { LocationService } from '../../../core/services/location.service';
import { forkJoin } from 'rxjs';
import { catchError } from 'rxjs/operators';
import { of } from 'rxjs';

@Component({
  selector: 'app-staff-create',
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
    MatSnackBarModule
  ],
  template: `
    <div class="flex flex-col w-full min-h-screen bg-gradient-to-br from-slate-50 via-blue-50 to-purple-50 dark:from-gray-900 dark:to-gray-800 p-6">
      <!-- Header -->
      <div class="mb-6 animate-fade-in">
        <h2 class="text-4xl font-bold bg-gradient-to-r from-blue-600 via-purple-600 to-pink-600 bg-clip-text text-transparent mb-2">
          Create Staff Member
        </h2>
        <p class="text-gray-600 dark:text-gray-400">Fill in the details below to create a new staff member</p>
      </div>

      <!-- Form Card -->
      <div class="flex-1">
        <mat-card class="shadow-xl animate-slide-up">
          <form (ngSubmit)="onSubmit()" class="p-6 space-y-6">
            <div *ngIf="loadingData" class="flex items-center justify-center p-8">
              <mat-spinner diameter="40"></mat-spinner>
              <span class="ml-4 text-gray-600 dark:text-gray-400">Loading data...</span>
            </div>

            <div *ngIf="!loadingData">
              <!-- Name & Email -->
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Name *</mat-label>
                  <input 
                    matInput 
                    [(ngModel)]="form.name" 
                    name="name" 
                    required
                    placeholder="John Doe">
                  <mat-icon matPrefix>person</mat-icon>
                </mat-form-field>

                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Email *</mat-label>
                  <input 
                    matInput 
                    type="email"
                    [(ngModel)]="form.email" 
                    name="email" 
                    required
                    placeholder="john.doe@example.com">
                  <mat-icon matPrefix>email</mat-icon>
                </mat-form-field>
              </div>

              <!-- Phone & Title -->
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Phone</mat-label>
                  <input 
                    matInput 
                    [(ngModel)]="form.phone" 
                    name="phone" 
                    placeholder="+1234567890">
                  <mat-icon matPrefix>phone</mat-icon>
                </mat-form-field>

                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Title *</mat-label>
                  <input 
                    matInput 
                    [(ngModel)]="form.title" 
                    name="title" 
                    required
                    placeholder="Massage Therapist, Hair Stylist, etc.">
                  <mat-icon matPrefix>badge</mat-icon>
                </mat-form-field>
              </div>

              <!-- Bio -->
              <mat-form-field appearance="outline" class="w-full">
                <mat-label>Bio</mat-label>
                <textarea 
                  matInput 
                  [(ngModel)]="form.bio" 
                  name="bio" 
                  rows="4"
                  placeholder="Brief description about the staff member..."></textarea>
                <mat-icon matPrefix>description</mat-icon>
              </mat-form-field>

              <!-- Experience & Rates -->
              <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Experience (years)</mat-label>
                  <input 
                    matInput 
                    type="number"
                    min="0"
                    max="50"
                    [(ngModel)]="form.experience_years" 
                    name="experience_years">
                  <mat-icon matPrefix>star</mat-icon>
                </mat-form-field>

                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Hourly Rate</mat-label>
                  <input 
                    matInput 
                    type="number"
                    step="0.01"
                    min="0"
                    [(ngModel)]="form.hourly_rate" 
                    name="hourly_rate">
                  <mat-icon matPrefix>attach_money</mat-icon>
                </mat-form-field>

                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Commission Rate (%)</mat-label>
                  <input 
                    matInput 
                    type="number"
                    step="0.1"
                    min="0"
                    max="100"
                    [(ngModel)]="form.commission_rate" 
                    name="commission_rate">
                  <mat-icon matPrefix>percent</mat-icon>
                </mat-form-field>
              </div>

              <!-- Services & Locations -->
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Services</mat-label>
                  <mat-select [(ngModel)]="form.service_ids" name="service_ids" multiple>
                    <mat-option *ngFor="let service of services" [value]="service.id">
                      {{ service.name }}
                    </mat-option>
                  </mat-select>
                  <mat-icon matPrefix>room_service</mat-icon>
                  <mat-hint>Select services this staff can provide</mat-hint>
                </mat-form-field>

                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Locations</mat-label>
                  <mat-select [(ngModel)]="form.location_ids" name="location_ids" multiple>
                    <mat-option *ngFor="let location of locations" [value]="location.id">
                      {{ location.name }}
                    </mat-option>
                  </mat-select>
                  <mat-icon matPrefix>location_on</mat-icon>
                  <mat-hint>Select locations where staff works</mat-hint>
                </mat-form-field>
              </div>

              <!-- Checkboxes -->
              <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 p-4 bg-gray-50 dark:bg-gray-800/50 rounded-lg">
                <mat-checkbox [(ngModel)]="form.is_active" name="is_active" color="primary" [checked]="true">
                  <span class="ml-2">Active</span>
                </mat-checkbox>

                <mat-checkbox [(ngModel)]="form.is_bookable" name="is_bookable" color="primary" [checked]="true">
                  <span class="ml-2">Available for Booking</span>
                </mat-checkbox>
              </div>

              <!-- Action Buttons -->
              <div class="flex flex-col sm:flex-row gap-4 pt-4">
                <button 
                  type="button" 
                  mat-stroked-button 
                  routerLink="/staff"
                  class="flex-1">
                  <mat-icon>cancel</mat-icon>
                  <span class="ml-2">Cancel</span>
                </button>
                
                <button 
                  type="submit" 
                  mat-flat-button 
                  color="primary"
                  [disabled]="loading || !form.name || !form.email || !form.title"
                  class="flex-1 bg-gradient-to-r from-blue-600 via-purple-600 to-pink-600 hover:from-blue-700 hover:via-purple-700 hover:to-pink-700 transition-all shadow-lg hover:shadow-xl">
                  <span *ngIf="loading" class="inline-flex items-center">
                    <mat-spinner diameter="16" mode="indeterminate" class="inline-block mr-2"></mat-spinner>
                    <span>Creating...</span>
                  </span>
                  <span *ngIf="!loading" class="inline-flex items-center">
                    <mat-icon>save</mat-icon>
                    <span class="ml-2">Create Staff</span>
                  </span>
                </button>
              </div>
            </div>
          </form>
        </mat-card>
      </div>
    </div>
  `,
  styles: [`
    :host {
      display: flex;
      flex-direction: column;
      flex: 1 1 auto;
    }

    mat-card {
      border-radius: 16px;
      border: 1px solid rgba(0, 0, 0, 0.05);
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
      transition: all 0.3s ease;
    }

    mat-card:hover {
      border-color: rgba(59, 130, 246, 0.2);
      box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
    }

    mat-form-field {
      width: 100%;
    }

    .animate-fade-in {
      animation: fade-in 0.5s ease-out;
    }

    .animate-slide-up {
      animation: slide-up 0.6s ease-out;
      animation-fill-mode: both;
    }

    @keyframes fade-in {
      from { opacity: 0; }
      to { opacity: 1; }
    }

    @keyframes slide-up {
      from {
        opacity: 0;
        transform: translateY(20px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    ::ng-deep .success-snackbar {
      background-color: #10b981 !important;
      color: white !important;
    }

    ::ng-deep .error-snackbar {
      background-color: #ef4444 !important;
      color: white !important;
    }

    button[disabled] {
      opacity: 0.6;
      cursor: not-allowed;
    }
  `]
})
export class StaffCreateComponent implements OnInit {
  loading = false;
  loadingData = true;
  
  services: any[] = [];
  locations: any[] = [];

  form = {
    name: '',
    email: '',
    phone: '',
    title: '',
    bio: '',
    experience_years: 0,
    hourly_rate: null as number | null,
    commission_rate: null as number | null,
    service_ids: [] as number[],
    location_ids: [] as number[],
    is_active: true,
    is_bookable: true
  };

  constructor(
    private staffService: StaffService,
    private serviceService: ServiceService,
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
      services: this.serviceService.getServices().pipe(
        catchError(err => {
          console.warn('Error loading services:', err);
          return of({ data: [] });
        })
      ),
      locations: this.locationService.getLocations().pipe(
        catchError(err => {
          console.warn('Error loading locations:', err);
          return of({ data: [] });
        })
      )
    }).subscribe({
      next: (results) => {
        this.services = results.services?.data || results.services || [];
        this.locations = results.locations?.data || results.locations || [];
        this.loadingData = false;
      },
      error: (error) => {
        console.error('Error loading form data:', error);
        this.loadingData = false;
      }
    });
  }

  onSubmit() {
    if (!this.form.name || !this.form.email || !this.form.title) {
      this.snackBar.open('Please fill in all required fields (Name, Email, Title)', 'Close', {
        duration: 4000,
        panelClass: ['error-snackbar']
      });
      return;
    }

    this.loading = true;

    const staffData = {
      name: this.form.name,
      email: this.form.email,
      phone: this.form.phone || null,
      title: this.form.title,
      bio: this.form.bio || null,
      experience_years: this.form.experience_years || 0,
      hourly_rate: this.form.hourly_rate || null,
      commission_rate: this.form.commission_rate || null,
      service_ids: this.form.service_ids.length > 0 ? this.form.service_ids : null,
      location_ids: this.form.location_ids.length > 0 ? this.form.location_ids : null,
      is_active: this.form.is_active,
      is_bookable: this.form.is_bookable
    };

    console.log('Sending staff data:', staffData);

    this.staffService.createStaff(staffData).subscribe({
      next: (response) => {
        console.log('Staff created successfully:', response);
        this.loading = false;
        
        this.snackBar.open(
          response.message || 'Staff member created successfully!', 
          'Close', 
          {
            duration: 5000,
            panelClass: ['success-snackbar']
          }
        );

        setTimeout(() => {
          this.router.navigate(['/staff']);
        }, 1500);
      },
      error: (error) => {
        console.error('Error creating staff:', error);
        this.loading = false;
        
        const errorMessage = error.error?.message || error.message || 'Failed to create staff member. Please try again.';
        const errors = error.error?.errors;
        
        let fullMessage = errorMessage;
        if (errors) {
          const errorList = Object.values(errors).flat().join(', ');
          fullMessage = `${errorMessage}: ${errorList}`;
        }
        
        this.snackBar.open(fullMessage, 'Close', {
          duration: 6000,
          panelClass: ['error-snackbar']
        });
      }
    });
  }
}
