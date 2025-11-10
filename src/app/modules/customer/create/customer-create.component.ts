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
import { CustomerService } from '../../../core/services/customer.service';

@Component({
    selector: 'app-customer-create',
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
    ],
    template: `
        <div class="flex flex-col w-full min-h-screen bg-gradient-to-br from-slate-50 via-blue-50 to-purple-50 dark:from-gray-900 dark:to-gray-800 p-6">
            <!-- Header -->
            <div class="mb-6 animate-fade-in">
                <h2 class="text-4xl font-bold bg-gradient-to-r from-blue-600 via-purple-600 to-pink-600 bg-clip-text text-transparent mb-2">
                    Create Customer
                </h2>
                <p class="text-gray-600 dark:text-gray-400">Fill in the customer details below</p>
            </div>

            <!-- Form Card -->
            <div class="flex-1">
                <mat-card class="shadow-xl animate-slide-up">
                    <form (ngSubmit)="onSubmit()" class="p-6 space-y-6">
                        <!-- Personal Information -->
                        <div class="mb-6">
                            <h3 class="text-xl font-semibold text-gray-800 dark:text-gray-200 mb-4 flex items-center gap-2">
                                <mat-icon class="text-blue-600">person</mat-icon>
                                Personal Information
                            </h3>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- First Name -->
                                <mat-form-field appearance="outline" class="w-full">
                                    <mat-label>First Name*</mat-label>
                                    <input
                                        matInput
                                        [(ngModel)]="form.first_name"
                                        name="first_name"
                                        required
                                        minlength="2"
                                        maxlength="255"
                                        placeholder="John"
                                    />
                                    <mat-icon matPrefix>badge</mat-icon>
                                    <mat-hint>Minimum 2 characters</mat-hint>
                                </mat-form-field>

                                <!-- Last Name -->
                                <mat-form-field appearance="outline" class="w-full">
                                    <mat-label>Last Name*</mat-label>
                                    <input
                                        matInput
                                        [(ngModel)]="form.last_name"
                                        name="last_name"
                                        required
                                        minlength="2"
                                        maxlength="255"
                                        placeholder="Doe"
                                    />
                                    <mat-icon matPrefix>badge</mat-icon>
                                    <mat-hint>Minimum 2 characters</mat-hint>
                                </mat-form-field>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-4">
                                <!-- Gender -->
                                <mat-form-field appearance="outline" class="w-full">
                                    <mat-label>Gender</mat-label>
                                    <mat-select [(ngModel)]="form.gender" name="gender">
                                        <mat-option [value]="null">Not specified</mat-option>
                                        <mat-option value="male">Male</mat-option>
                                        <mat-option value="female">Female</mat-option>
                                        <mat-option value="other">Other</mat-option>
                                        <mat-option value="prefer_not_to_say">Prefer not to say</mat-option>
                                    </mat-select>
                                    <mat-icon matPrefix>wc</mat-icon>
                                </mat-form-field>

                                <!-- Date of Birth -->
                                <mat-form-field appearance="outline" class="w-full">
                                    <mat-label>Date of Birth</mat-label>
                                    <input
                                        matInput
                                        [(ngModel)]="form.date_of_birth"
                                        name="date_of_birth"
                                        type="date"
                                        [max]="maxDate"
                                        [min]="minDate"
                                    />
                                    <mat-icon matPrefix>calendar_today</mat-icon>
                                </mat-form-field>
                            </div>
                        </div>

                        <!-- Contact Information -->
                        <div class="mb-6">
                            <h3 class="text-xl font-semibold text-gray-800 dark:text-gray-200 mb-4 flex items-center gap-2">
                                <mat-icon class="text-purple-600">contact_mail</mat-icon>
                                Contact Information
                            </h3>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Email -->
                                <mat-form-field appearance="outline" class="w-full">
                                    <mat-label>Email</mat-label>
                                    <input
                                        matInput
                                        [(ngModel)]="form.email"
                                        name="email"
                                        type="email"
                                        maxlength="255"
                                        placeholder="john.doe@example.com"
                                    />
                                    <mat-icon matPrefix>email</mat-icon>
                                    <mat-hint>Optional, must be a valid email if provided</mat-hint>
                                </mat-form-field>

                                <!-- Phone -->
                                <mat-form-field appearance="outline" class="w-full">
                                    <mat-label>Phone</mat-label>
                                    <input
                                        matInput
                                        [(ngModel)]="form.phone"
                                        name="phone"
                                        type="tel"
                                        maxlength="20"
                                        placeholder="+1234567890"
                                    />
                                    <mat-icon matPrefix>phone</mat-icon>
                                    <mat-hint>Optional, format: +1234567890</mat-hint>
                                </mat-form-field>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-4">
                                <!-- Secondary Phone -->
                                <mat-form-field appearance="outline" class="w-full">
                                    <mat-label>Secondary Phone</mat-label>
                                    <input
                                        matInput
                                        [(ngModel)]="form.secondary_phone"
                                        name="secondary_phone"
                                        type="tel"
                                        maxlength="20"
                                        placeholder="+1234567890"
                                    />
                                    <mat-icon matPrefix>phone</mat-icon>
                                    <mat-hint>Optional alternative phone number</mat-hint>
                                </mat-form-field>
                            </div>
                        </div>

                        <!-- Additional Information -->
                        <div class="mb-6">
                            <h3 class="text-xl font-semibold text-gray-800 dark:text-gray-200 mb-4 flex items-center gap-2">
                                <mat-icon class="text-pink-600">info</mat-icon>
                                Additional Information
                            </h3>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Customer Number -->
                                <mat-form-field appearance="outline" class="w-full">
                                    <mat-label>Customer Number</mat-label>
                                    <input
                                        matInput
                                        [(ngModel)]="form.customer_number"
                                        name="customer_number"
                                        maxlength="50"
                                        placeholder="CUST-001"
                                    />
                                    <mat-icon matPrefix>tag</mat-icon>
                                    <mat-hint>Optional customer reference number</mat-hint>
                                </mat-form-field>

                                <!-- Tenant Status -->
                                <mat-form-field appearance="outline" class="w-full">
                                    <mat-label>Status</mat-label>
                                    <mat-select [(ngModel)]="form.tenant_status" name="tenant_status">
                                        <mat-option value="active">Active</mat-option>
                                        <mat-option value="inactive">Inactive</mat-option>
                                        <mat-option value="suspended">Suspended</mat-option>
                                    </mat-select>
                                    <mat-icon matPrefix>toggle_on</mat-icon>
                                    <mat-hint>Customer status in tenant</mat-hint>
                                </mat-form-field>
                            </div>

                            <!-- Tenant Notes -->
                            <mat-form-field appearance="outline" class="w-full mt-4">
                                <mat-label>Notes</mat-label>
                                <textarea
                                    matInput
                                    [(ngModel)]="form.tenant_notes"
                                    name="tenant_notes"
                                    rows="4"
                                    maxlength="1000"
                                    placeholder="Add any additional notes about this customer..."
                                ></textarea>
                                <mat-icon matPrefix>note</mat-icon>
                                <mat-hint>Optional notes (max 1000 characters)</mat-hint>
                            </mat-form-field>

                            <!-- Global Customer Checkbox -->
                            <div class="mt-4 p-4 bg-gray-50 dark:bg-gray-800/50 rounded-lg">
                                <mat-checkbox [(ngModel)]="form.is_global" name="is_global" color="primary">
                                    <span class="ml-2">Global Customer</span>
                                </mat-checkbox>
                                <p class="text-sm text-gray-500 dark:text-gray-400 mt-2 ml-8">
                                    A global customer is not tied to a specific tenant and can be used across all tenants.
                                </p>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="flex flex-col sm:flex-row gap-4 pt-4">
                            <button
                                type="button"
                                mat-stroked-button
                                routerLink="/customers"
                                class="flex-1"
                            >
                                <mat-icon>cancel</mat-icon>
                                <span class="ml-2">Cancel</span>
                            </button>
                            
                            <button
                                type="submit"
                                mat-flat-button
                                color="primary"
                                [disabled]="loading || !form.first_name || !form.last_name"
                                class="flex-1 bg-gradient-to-r from-blue-600 via-purple-600 to-pink-600 hover:from-blue-700 hover:via-purple-700 hover:to-pink-700 transition-all shadow-lg hover:shadow-xl"
                            >
                                <span *ngIf="loading" class="inline-flex items-center">
                                    <mat-spinner diameter="16" mode="indeterminate" class="inline-block mr-2"></mat-spinner>
                                    <span>Saving...</span>
                                </span>
                                <span *ngIf="!loading" class="inline-flex items-center">
                                    <mat-icon>save</mat-icon>
                                    <span class="ml-2">Save Customer</span>
                                </span>
                            </button>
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
export class CustomerCreateComponent implements OnInit {
    loading = false;

    form = {
        first_name: '',
        last_name: '',
        email: '',
        phone: '',
        secondary_phone: '',
        date_of_birth: '',
        gender: null as string | null,
        is_global: false,
        tenant_status: 'active',
        tenant_notes: '',
        customer_number: ''
    };

    // Date limits for date of birth
    maxDate: string;
    minDate: string = '1900-01-01';

    constructor(
        private customerService: CustomerService,
        private router: Router,
        private snackBar: MatSnackBar
    ) {
        // Set max date to today
        const today = new Date();
        this.maxDate = today.toISOString().split('T')[0];
    }

    ngOnInit(): void {
        // Component initialized
    }

    onSubmit(): void {
        // Validate required fields
        if (!this.form.first_name || !this.form.last_name) {
            this.snackBar.open('Please fill in first name and last name', 'Close', {
                duration: 4000,
                panelClass: ['error-snackbar']
            });
            return;
        }

        // Validate email format if provided
        if (this.form.email && !this.isValidEmail(this.form.email)) {
            this.snackBar.open('Please enter a valid email address', 'Close', {
                duration: 4000,
                panelClass: ['error-snackbar']
            });
            return;
        }

        this.loading = true;

        // Prepare data for API
        const customerData: any = {
            first_name: this.form.first_name.trim(),
            last_name: this.form.last_name.trim(),
            email: this.form.email.trim() || null,
            phone: this.form.phone.trim() || null,
            secondary_phone: this.form.secondary_phone.trim() || null,
            date_of_birth: this.form.date_of_birth || null,
            gender: this.form.gender || null,
            is_global: this.form.is_global,
        };

        // Add tenant-specific fields if not global
        if (!this.form.is_global) {
            if (this.form.tenant_status) {
                customerData.tenant_status = this.form.tenant_status;
            }
            if (this.form.tenant_notes) {
                customerData.tenant_notes = this.form.tenant_notes.trim();
            }
            if (this.form.customer_number) {
                customerData.customer_number = this.form.customer_number.trim();
            }
        }

        console.log('Sending customer data:', customerData);

        this.customerService.createCustomer(customerData).subscribe({
            next: (response) => {
                console.log('Customer created successfully:', response);
                this.loading = false;

                this.snackBar.open(
                    response.message || 'Customer created successfully!',
                    'Close',
                    {
                        duration: 5000,
                        panelClass: ['success-snackbar']
                    }
                );

                setTimeout(() => {
                    this.router.navigate(['/customers']);
                }, 1500);
            },
            error: (error) => {
                console.error('Error creating customer:', error);
                console.error('Validation errors:', error.error?.errors);
                this.loading = false;

                // Show detailed validation errors
                let errorMessage = error.error?.message || 'Failed to create customer. Please try again.';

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

    private isValidEmail(email: string): boolean {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return emailRegex.test(email);
    }
}
