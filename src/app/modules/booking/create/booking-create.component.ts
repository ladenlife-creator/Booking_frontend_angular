import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Router, RouterModule } from '@angular/router';
import { forkJoin } from 'rxjs';
import { catchError } from 'rxjs/operators';
import { of } from 'rxjs';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { BookingService } from '../../../core/services/booking.service';
import { CustomerService } from '../../../core/services/customer.service';
import { ServiceService } from '../../../core/services/service.service';
import { StaffService } from '../../../core/services/staff.service';
import { AuthService } from '../../../core/services/auth.service';
import { PublicTenantService } from '../../../core/services/public-tenant.service';

@Component({
  selector: 'app-booking-create',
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
          Create New Booking
        </h2>
        <p class="text-gray-600 dark:text-gray-400">Fill in the details below to create a new booking</p>
      </div>

      <!-- Form Card -->
      <div class="flex-1">
        <mat-card class="shadow-xl animate-slide-up">
          <form (ngSubmit)="onSubmit()" class="p-6 space-y-6">
            <!-- Loading Indicator -->
            <div *ngIf="loadingData" class="flex items-center justify-center p-8">
              <mat-spinner diameter="40"></mat-spinner>
              <span class="ml-4 text-gray-600 dark:text-gray-400">Loading data...</span>
            </div>

            <div *ngIf="!loadingData">
              <!-- First Row: Tenant, Customer, Service -->
              <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <!-- Tenant -->
                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Tenant*</mat-label>
                  <mat-select [(ngModel)]="form.tenant_id" name="tenant_id" required [disabled]="loadingData">
                    <mat-option *ngIf="loadingData" disabled>
                      <span class="text-gray-400">Loading tenants...</span>
                    </mat-option>
                    <mat-option *ngIf="!loadingData && tenants.length === 0" disabled>
                      <span class="text-orange-600">No tenants available</span>
                    </mat-option>
                    <mat-option *ngFor="let tenant of tenants" [value]="tenant.id">
                      <div class="flex flex-col py-1">
                        <span class="font-medium">{{ getTenantDisplayName(tenant) }}</span>
                        <span class="text-xs text-gray-500 mt-1">
                          <span *ngIf="tenant.domain">{{ tenant.domain }}</span>
                          <span *ngIf="tenant.business_type && tenant.domain"> • </span>
                          <span *ngIf="tenant.business_type">{{ tenant.business_type | titlecase }}</span>
                          <span *ngIf="tenant.email && (tenant.domain || tenant.business_type)"> • </span>
                          <span *ngIf="tenant.email">{{ tenant.email }}</span>
                        </span>
                      </div>
                    </mat-option>
                  </mat-select>
                  <mat-icon matPrefix>domain</mat-icon>
                  <mat-hint *ngIf="!loadingData && tenants.length === 0" class="text-orange-600">
                    No tenants found. Please create a tenant first.
                  </mat-hint>
                  <mat-hint *ngIf="tenants.length > 0">
                    Select a tenant ({{ tenants.length }} available)
                  </mat-hint>
                </mat-form-field>

                <!-- Customer -->
                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Customer</mat-label>
                  <mat-select [(ngModel)]="form.customer_id" name="customer_id" required>
                    <mat-option *ngFor="let customer of customers" [value]="customer.id">
                      {{ getCustomerDisplayName(customer) }}
                    </mat-option>
                  </mat-select>
                  <mat-icon matPrefix>person</mat-icon>
                  <mat-hint *ngIf="customers.length === 0" class="text-orange-600">
                    No customers found. Please create a customer first.
                  </mat-hint>
                </mat-form-field>

                <!-- Service -->
                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Service</mat-label>
                  <mat-select [(ngModel)]="form.service_id" name="service_id" required (selectionChange)="onServiceChange()">
                    <mat-option *ngFor="let service of services" [value]="service.id">
                      {{ service.name }}
                      <span *ngIf="service.price" class="text-gray-500"> - {{ service.price | currency:'EUR':'symbol':'1.2-2' }}</span>
                    </mat-option>
                  </mat-select>
                  <mat-icon matPrefix>room_service</mat-icon>
                  <mat-hint *ngIf="services.length === 0" class="text-orange-600">
                    No services found. Please create a service first.
                  </mat-hint>
                </mat-form-field>
              </div>

              <!-- Second Row: Staff, Start Time -->
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Staff -->
                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Staff*</mat-label>
                  <mat-select [(ngModel)]="form.staff_id" name="staff_id" required>
                    <mat-option *ngFor="let staff of staffMembers" [value]="staff.id">
                      {{ getStaffDisplayName(staff) }}
                    </mat-option>
                  </mat-select>
                  <mat-icon matPrefix>badge</mat-icon>
                  <mat-hint *ngIf="staffMembers.length === 0" class="text-orange-600">
                    No staff members available. Please create a staff member first.
                  </mat-hint>
                  <mat-hint *ngIf="staffMembers.length > 0">
                    Select a staff member (required)
                  </mat-hint>
                </mat-form-field>

                <!-- Start Time -->
                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Start Time</mat-label>
                  <input 
                    matInput 
                    [(ngModel)]="form.start_time" 
                    name="start_time" 
                    type="datetime-local"
                    required>
                  <mat-icon matPrefix>schedule</mat-icon>
                </mat-form-field>
              </div>

              <!-- Third Row: Duration & Price -->
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Duration -->
                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Duration (minutes)</mat-label>
                  <input 
                    matInput 
                    [(ngModel)]="form.duration" 
                    name="duration" 
                    type="number"
                    min="15"
                    max="480"
                    placeholder="60">
                  <mat-icon matPrefix>timer</mat-icon>
                  <mat-hint>15-480 minutes</mat-hint>
                </mat-form-field>

                <!-- Price -->
                <mat-form-field appearance="outline" class="w-full">
                  <mat-label>Price</mat-label>
                  <input 
                    matInput 
                    [(ngModel)]="form.price" 
                    name="price" 
                    type="number"
                    step="0.01"
                    placeholder="0.00">
                  <mat-icon matPrefix>attach_money</mat-icon>
                </mat-form-field>
              </div>

              <!-- Customer Notes -->
              <mat-form-field appearance="outline" class="w-full">
                <mat-label>Customer Notes</mat-label>
                <textarea 
                  matInput 
                  [(ngModel)]="form.customer_notes" 
                  name="customer_notes" 
                  rows="4"
                  placeholder="Add any special notes or requirements..."></textarea>
                <mat-icon matPrefix>note</mat-icon>
              </mat-form-field>

              <!-- Checkboxes -->
              <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 p-4 bg-gray-50 dark:bg-gray-800/50 rounded-lg">
                <mat-checkbox [(ngModel)]="form.send_confirmation" name="send_confirmation" color="primary">
                  <span class="ml-2">Send Confirmation Email</span>
                </mat-checkbox>

                <mat-checkbox [(ngModel)]="form.auto_confirm" name="auto_confirm" color="primary">
                  <span class="ml-2">Auto Confirm Booking</span>
                </mat-checkbox>
              </div>

              <!-- Action Buttons -->
              <div class="flex flex-col sm:flex-row gap-4 pt-4">
                <button 
                  type="button" 
                  mat-stroked-button 
                  routerLink="/bookings"
                  class="flex-1">
                  <mat-icon>cancel</mat-icon>
                  <span class="ml-2">Cancel</span>
                </button>
                
                <button 
                  type="submit" 
                  mat-flat-button 
                  color="primary"
                  [disabled]="loading || !form.tenant_id || !form.customer_id || !form.service_id || !form.start_time || !form.staff_id"
                  class="flex-1 bg-gradient-to-r from-blue-600 via-purple-600 to-pink-600 hover:from-blue-700 hover:via-purple-700 hover:to-pink-700 transition-all shadow-lg hover:shadow-xl">
                  <span *ngIf="loading" class="inline-flex items-center">
                    <mat-spinner diameter="16" mode="indeterminate" class="inline-block mr-2"></mat-spinner>
                    <span>Saving...</span>
                  </span>
                  <span *ngIf="!loading" class="inline-flex items-center">
                    <mat-icon>save</mat-icon>
                    <span class="ml-2">Save Booking</span>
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
      from {
        opacity: 0;
      }
      to {
        opacity: 1;
      }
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

    mat-spinner {
      display: inline-block;
    }

    ::ng-deep mat-spinner svg {
      width: 16px !important;
      height: 16px !important;
    }
  `]
})
export class BookingCreateComponent implements OnInit {
  loading = false;
  loadingData = true;
  
  tenants: any[] = [];
  customers: any[] = [];
  services: any[] = [];
  staffMembers: any[] = [];

  form = {
    tenant_id: null as number | null,
    customer_id: null as number | null,
    staff_id: null as number | null,
    service_id: null as number | null,
    start_time: '',
    duration: 60,
    price: 0,
    customer_notes: '',
    send_confirmation: false,
    auto_confirm: false
  };

  constructor(
    private bookingService: BookingService,
    private customerService: CustomerService,
    private serviceService: ServiceService,
    private staffService: StaffService,
    private authService: AuthService,
    private publicTenantService: PublicTenantService,
    private router: Router,
    private snackBar: MatSnackBar
  ) {}

  ngOnInit(): void {
    this.loadFormData();
  }

  loadFormData(): void {
    this.loadingData = true;
    
    console.log('🔄 Loading form data...');
    
    // Carregar todas as listas em paralelo usando forkJoin
    forkJoin({
      tenants: this.publicTenantService.getTenants().pipe(
        catchError(err => {
          console.error('❌ Error loading tenants:', err);
          console.error('❌ Error status:', err.status);
          console.error('❌ Error message:', err.message);
          console.error('❌ Error error:', err.error);
          
          // Show user-friendly error message
          this.snackBar.open(
            'Failed to load tenants. Please check your connection and try again.',
            'Close',
            {
              duration: 5000,
              panelClass: ['error-snackbar']
            }
          );
          
          return of({ data: [] });
        })
      ),
      customers: this.customerService.getCustomers().pipe(
        catchError(err => {
          console.warn('⚠️ Error loading customers:', err);
          return of({ data: [] });
        })
      ),
      services: this.serviceService.getServices().pipe(
        catchError(err => {
          console.warn('⚠️ Error loading services:', err);
          return of({ data: [] });
        })
      ),
      staff: this.staffService.getStaff().pipe(
        catchError(err => {
          console.warn('⚠️ Error loading staff:', err);
          return of({ data: [] });
        })
      )
    }).subscribe({
      next: (results) => {
        console.log('✅ All API responses:', results);
        
        // Process tenants - same simple logic as customers
        console.log('📦 Raw tenants response:', results.tenants);
        const tenantsData = results.tenants?.data || results.tenants;
        console.log('✅ Tenants data extracted:', tenantsData);
        
        // Simple processing like customers
        if (Array.isArray(tenantsData)) {
          this.tenants = tenantsData;
          console.log('✅ Tenants loaded as array:', this.tenants.length);
        } else {
          this.tenants = [];
          console.warn('⚠️ Tenants data is not an array:', typeof tenantsData);
        }
        
        console.log('✅ Final tenants array:', this.tenants);
        
        // Process customers
        if (Array.isArray(results.customers?.data)) {
          this.customers = results.customers.data;
        } else if (Array.isArray(results.customers)) {
          this.customers = results.customers;
        } else {
          this.customers = [];
        }
        console.log('✅ Customers loaded:', this.customers.length);
        
        // Process services
        if (Array.isArray(results.services?.data)) {
          this.services = results.services.data;
        } else if (Array.isArray(results.services)) {
          this.services = results.services;
        } else {
          this.services = [];
        }
        console.log('✅ Services loaded:', this.services.length);
        
        // Process staff
        if (Array.isArray(results.staff?.data)) {
          this.staffMembers = results.staff.data;
        } else if (Array.isArray(results.staff)) {
          this.staffMembers = results.staff;
        } else {
          this.staffMembers = [];
        }
        console.log('✅ Staff loaded:', this.staffMembers.length);
        
        // Final check - ensure tenants array is properly set
        if (!Array.isArray(this.tenants)) {
          console.error('❌ Tenants is not an array! Resetting...');
          this.tenants = [];
        }
        
        console.log('📋 Final tenants count:', this.tenants.length);
        console.log('📋 First tenant:', this.tenants[0]);
        
        // Auto-select tenant if only one is available
        if (this.tenants.length === 1 && !this.form.tenant_id) {
          this.form.tenant_id = this.tenants[0].id;
          console.log('✅ Auto-selected tenant:', this.tenants[0].id, this.tenants[0].name);
        }
        
        // Show warnings if no data (but don't show if it was an error already shown)
        if (this.tenants.length === 0) {
          // Only show if we got a response but it was empty (not an error)
          if (results.tenants && !results.tenants.error) {
            console.warn('⚠️ Got response but no tenants in data');
            this.snackBar.open('No tenants found. Please create a tenant first.', 'Close', {
              duration: 6000,
              panelClass: ['error-snackbar']
            });
          }
        }
        
        if (this.customers.length === 0) {
          console.warn('⚠️ No customers found');
        }
        
        if (this.services.length === 0) {
          console.warn('⚠️ No services found');
        }
        
        if (this.staffMembers.length === 0) {
          console.warn('⚠️ No staff members found (optional)');
        }
        
        this.loadingData = false;
      },
      error: (error) => {
        console.error('❌ Error loading form data:', error);
        this.loadingData = false;
        this.snackBar.open('Error loading form data. Please refresh the page.', 'Close', {
          duration: 5000,
          panelClass: ['error-snackbar']
        });
      }
    });
  }

  getTenantDisplayName(tenant: any): string {
    if (tenant.name) {
      return tenant.name;
    }
    if (tenant.domain) {
      return tenant.domain;
    }
    return `Tenant #${tenant.id}`;
  }

  getStaffDisplayName(staff: any): string {
    if (staff.user?.name) {
      return staff.user.name;
    }
    if (staff.first_name || staff.last_name) {
      return `${staff.first_name || ''} ${staff.last_name || ''}`.trim();
    }
    if (staff.title) {
      return staff.title;
    }
    return `Staff #${staff.id}`;
  }

  getCustomerDisplayName(customer: any): string {
    const name = customer.first_name && customer.last_name 
      ? `${customer.first_name} ${customer.last_name}`.trim()
      : customer.name || `Customer #${customer.id}`;
    
    if (customer.email) {
      return `${name} (${customer.email})`;
    }
    return name;
  }

  onServiceChange(): void {
    // Auto-preencher preço e duração quando um serviço for selecionado
    const selectedService = this.services.find(s => s.id === this.form.service_id);
    if (selectedService) {
      if (selectedService.price) {
        this.form.price = parseFloat(selectedService.price) || 0;
      }
      if (selectedService.duration) {
        this.form.duration = parseInt(selectedService.duration) || 60;
      }
      console.log('✅ Service selected:', selectedService.name, 'Price:', this.form.price, 'Duration:', this.form.duration);
    }
  }

  onSubmit() {
    if (!this.form.tenant_id || !this.form.customer_id || !this.form.service_id || !this.form.start_time) {
      this.snackBar.open('Please fill in all required fields', 'Close', {
        duration: 4000,
        panelClass: ['error-snackbar']
      });
      return;
    }

    // Validate staff_id is required
    if (!this.form.staff_id) {
      this.snackBar.open('Please select a staff member', 'Close', {
        duration: 4000,
        panelClass: ['error-snackbar']
      });
      return;
    }

    this.loading = true;
    
    // Convert datetime-local format to ISO string
    let startTime = this.form.start_time;
    if (startTime && !startTime.includes('T')) {
      // If it's already in a different format, ensure it's ISO
      startTime = new Date(startTime).toISOString();
    } else if (startTime) {
      // Convert datetime-local (YYYY-MM-DDTHH:mm) to ISO with timezone
      const date = new Date(startTime);
      startTime = date.toISOString();
    }
    
    const bookingData: any = {
      tenant_id: this.form.tenant_id,
      customer_id: this.form.customer_id,
      staff_id: this.form.staff_id,
      service_id: this.form.service_id,
      start_time: startTime,
      duration: this.form.duration || 60,
      price: this.form.price || 0,
      customer_notes: this.form.customer_notes || null,
      send_confirmation: this.form.send_confirmation ? 'true' : 'false',
      auto_confirm: this.form.auto_confirm ? 'true' : 'false'
    };

    console.log('Sending booking data:', bookingData);

    this.bookingService.createBooking(bookingData).subscribe({
      next: (response) => {
        console.log('Booking created successfully:', response);
        this.loading = false;
        
        this.snackBar.open(
          response.message || 'Booking created successfully!', 
          'Close', 
          {
            duration: 5000,
            panelClass: ['success-snackbar']
          }
        );

        setTimeout(() => {
          this.router.navigate(['/bookings']);
        }, 1500);
      },
      error: (error) => {
        console.error('Error creating booking:', error);
        console.error('Validation errors:', error.error?.errors);
        this.loading = false;
        
        // Show detailed validation errors
        let errorMessage = error.error?.message || 'Failed to create booking. Please try again.';
        
        if (error.error?.errors) {
          const errors = error.error.errors;
          const errorList = Object.keys(errors).map(key => {
            return `${key}: ${Array.isArray(errors[key]) ? errors[key].join(', ') : errors[key]}`;
          }).join('\n');
          errorMessage = `${errorMessage}\n${errorList}`;
        }
        
        this.snackBar.open(errorMessage, 'Close', {
          duration: 8000,
          panelClass: ['error-snackbar']
        });
      }
    });
  }
}
