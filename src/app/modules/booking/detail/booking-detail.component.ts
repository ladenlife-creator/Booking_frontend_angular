import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, Router, RouterModule } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatChipsModule } from '@angular/material/chips';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { BookingService } from '../../../core/services/booking.service';
import { Booking, BookingStatus } from '../../../core/models';

@Component({
    selector: 'app-booking-detail',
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
    ],
    template: `
        <div class="flex flex-col w-full min-h-screen bg-gradient-to-br from-slate-50 via-blue-50 to-purple-50 dark:from-gray-900 dark:to-gray-800 p-6">
            <!-- Header with Back Button -->
            <div class="mb-6 flex items-center gap-4">
                <button
                    mat-icon-button
                    routerLink="/bookings"
                    class="mb-2"
                >
                    <mat-icon>arrow_back</mat-icon>
                </button>
                <div class="flex-1">
                    <h2 class="text-4xl font-bold bg-gradient-to-r from-blue-600 via-purple-600 to-pink-600 bg-clip-text text-transparent mb-2">
                        Booking Details
                    </h2>
                    <p class="text-gray-600 dark:text-gray-400" *ngIf="booking">
                        Booking #{{ booking.booking_number }}
                    </p>
                </div>
            </div>

            <!-- Loading State -->
            <div *ngIf="loading" class="flex items-center justify-center p-12">
                <mat-spinner diameter="50"></mat-spinner>
                <span class="ml-4 text-gray-600 dark:text-gray-400">Loading booking details...</span>
            </div>

            <!-- Error State -->
            <div *ngIf="error && !loading" class="p-6">
                <mat-card class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800">
                    <div class="p-6 text-center">
                        <mat-icon class="text-red-600 text-6xl mb-4">error_outline</mat-icon>
                        <h3 class="text-xl font-semibold text-red-800 dark:text-red-200 mb-2">Error Loading Booking</h3>
                        <p class="text-red-600 dark:text-red-400 mb-4">{{ error }}</p>
                        <button mat-stroked-button color="warn" routerLink="/bookings">
                            <mat-icon>arrow_back</mat-icon>
                            <span class="ml-2">Back to Bookings</span>
                        </button>
                    </div>
                </mat-card>
            </div>

            <!-- Booking Details -->
            <div *ngIf="booking && !loading" class="space-y-6">
                <!-- Status Card -->
                <mat-card class="shadow-lg">
                    <div class="p-6">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-2xl font-semibold text-gray-800 dark:text-gray-200">Status</h3>
                            <mat-chip [class]="getStatusColorClass(booking.status?.slug || booking.status)">
                                {{ booking.status?.name || booking.status }}
                            </mat-chip>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
                            <div>
                                <p class="text-sm text-gray-500 dark:text-gray-400">Booking Number</p>
                                <p class="text-lg font-semibold">{{ booking.booking_number }}</p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500 dark:text-gray-400">Created At</p>
                                <p class="text-lg font-semibold">{{ booking.created_at | date: 'short' }}</p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500 dark:text-gray-400">Last Updated</p>
                                <p class="text-lg font-semibold">{{ booking.updated_at | date: 'short' }}</p>
                            </div>
                        </div>
                    </div>
                </mat-card>

                <!-- Main Information Grid -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Customer Information -->
                    <mat-card class="shadow-lg">
                        <div class="p-6">
                            <div class="flex items-center gap-3 mb-4">
                                <mat-icon class="text-blue-600">person</mat-icon>
                                <h3 class="text-xl font-semibold text-gray-800 dark:text-gray-200">Customer</h3>
                            </div>
                            <div *ngIf="booking.customer" class="space-y-3">
                                <div>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Name</p>
                                    <p class="text-lg font-semibold">
                                        {{ booking.customer.first_name }} {{ booking.customer.last_name }}
                                    </p>
                                </div>
                                <div *ngIf="booking.customer.email">
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Email</p>
                                    <p class="text-lg">{{ booking.customer.email }}</p>
                                </div>
                                <div *ngIf="booking.customer.phone">
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Phone</p>
                                    <p class="text-lg">{{ booking.customer.phone }}</p>
                                </div>
                            </div>
                        </div>
                    </mat-card>

                    <!-- Service Information -->
                    <mat-card class="shadow-lg">
                        <div class="p-6">
                            <div class="flex items-center gap-3 mb-4">
                                <mat-icon class="text-purple-600">room_service</mat-icon>
                                <h3 class="text-xl font-semibold text-gray-800 dark:text-gray-200">Service</h3>
                            </div>
                            <div *ngIf="booking.service" class="space-y-3">
                                <div>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Name</p>
                                    <p class="text-lg font-semibold">{{ booking.service.name }}</p>
                                </div>
                                <div *ngIf="booking.service.description">
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Description</p>
                                    <p class="text-lg">{{ booking.service.description }}</p>
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <p class="text-sm text-gray-500 dark:text-gray-400">Duration</p>
                                        <p class="text-lg">{{ booking.service.duration || booking.duration }} min</p>
                                    </div>
                                    <div>
                                        <p class="text-sm text-gray-500 dark:text-gray-400">Price</p>
                                        <p class="text-lg font-semibold">{{ booking.service.price || booking.price | currency:'EUR':'symbol':'1.2-2' }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </mat-card>

                    <!-- Staff Information -->
                    <mat-card class="shadow-lg" *ngIf="booking.staff">
                        <div class="p-6">
                            <div class="flex items-center gap-3 mb-4">
                                <mat-icon class="text-pink-600">badge</mat-icon>
                                <h3 class="text-xl font-semibold text-gray-800 dark:text-gray-200">Staff</h3>
                            </div>
                            <div class="space-y-3">
                                <div>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Name</p>
                                    <p class="text-lg font-semibold">
                                        <span *ngIf="booking.staff.user">
                                            {{ booking.staff.user.name }}
                                        </span>
                                        <span *ngIf="!booking.staff.user && booking.staff.first_name">
                                            {{ booking.staff.first_name }} {{ booking.staff.last_name }}
                                        </span>
                                        <span *ngIf="!booking.staff.user && !booking.staff.first_name">
                                            Staff #{{ booking.staff.id }}
                                        </span>
                                    </p>
                                </div>
                                <div *ngIf="booking.staff.title">
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Title</p>
                                    <p class="text-lg">{{ booking.staff.title }}</p>
                                </div>
                            </div>
                        </div>
                    </mat-card>

                    <!-- Location Information -->
                    <mat-card class="shadow-lg" *ngIf="booking.location">
                        <div class="p-6">
                            <div class="flex items-center gap-3 mb-4">
                                <mat-icon class="text-green-600">location_on</mat-icon>
                                <h3 class="text-xl font-semibold text-gray-800 dark:text-gray-200">Location</h3>
                            </div>
                            <div class="space-y-3">
                                <div>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Name</p>
                                    <p class="text-lg font-semibold">{{ booking.location.name }}</p>
                                </div>
                                <div *ngIf="booking.location.address">
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Address</p>
                                    <p class="text-lg">{{ booking.location.address }}</p>
                                    <p *ngIf="booking.location.city || booking.location.state" class="text-lg">
                                        {{ booking.location.city }}<span *ngIf="booking.location.city && booking.location.state">, </span>{{ booking.location.state }}
                                    </p>
                                    <p *ngIf="booking.location.postal_code" class="text-lg">{{ booking.location.postal_code }}</p>
                                </div>
                            </div>
                        </div>
                    </mat-card>
                </div>

                <!-- Date & Time Information -->
                <mat-card class="shadow-lg">
                    <div class="p-6">
                        <div class="flex items-center gap-3 mb-4">
                            <mat-icon class="text-indigo-600">schedule</mat-icon>
                            <h3 class="text-xl font-semibold text-gray-800 dark:text-gray-200">Date & Time</h3>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <p class="text-sm text-gray-500 dark:text-gray-400">Start Time</p>
                                <p class="text-lg font-semibold">{{ booking.start_time | date: 'medium' }}</p>
                            </div>
                            <div *ngIf="booking.end_time">
                                <p class="text-sm text-gray-500 dark:text-gray-400">End Time</p>
                                <p class="text-lg font-semibold">{{ booking.end_time | date: 'medium' }}</p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500 dark:text-gray-400">Duration</p>
                                <p class="text-lg font-semibold">{{ booking.duration }} minutes</p>
                            </div>
                        </div>
                    </div>
                </mat-card>

                <!-- Payment Information -->
                <mat-card class="shadow-lg">
                    <div class="p-6">
                        <div class="flex items-center gap-3 mb-4">
                            <mat-icon class="text-green-600">attach_money</mat-icon>
                            <h3 class="text-xl font-semibold text-gray-800 dark:text-gray-200">Payment</h3>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <p class="text-sm text-gray-500 dark:text-gray-400">Price</p>
                                <p class="text-lg font-semibold">{{ booking.price | currency:'EUR':'symbol':'1.2-2' }}</p>
                            </div>
                            <div *ngIf="booking.deposit_paid">
                                <p class="text-sm text-gray-500 dark:text-gray-400">Deposit Paid</p>
                                <p class="text-lg font-semibold">{{ booking.deposit_paid | currency:'EUR':'symbol':'1.2-2' }}</p>
                            </div>
                            <div *ngIf="booking.total_paid">
                                <p class="text-sm text-gray-500 dark:text-gray-400">Total Paid</p>
                                <p class="text-lg font-semibold">{{ booking.total_paid | currency:'EUR':'symbol':'1.2-2' }}</p>
                            </div>
                        </div>
                    </div>
                </mat-card>

                <!-- Notes -->
                <mat-card class="shadow-lg" *ngIf="booking.customer_notes || booking.staff_notes || booking.notes">
                    <div class="p-6">
                        <div class="flex items-center gap-3 mb-4">
                            <mat-icon class="text-amber-600">note</mat-icon>
                            <h3 class="text-xl font-semibold text-gray-800 dark:text-gray-200">Notes</h3>
                        </div>
                        <div class="space-y-4">
                            <div *ngIf="booking.customer_notes">
                                <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">Customer Notes</p>
                                <p class="text-lg whitespace-pre-wrap">{{ booking.customer_notes }}</p>
                            </div>
                            <div *ngIf="booking.staff_notes">
                                <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">Staff Notes</p>
                                <p class="text-lg whitespace-pre-wrap">{{ booking.staff_notes }}</p>
                            </div>
                            <div *ngIf="booking.notes && !booking.customer_notes">
                                <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">Notes</p>
                                <p class="text-lg whitespace-pre-wrap">{{ booking.notes }}</p>
                            </div>
                        </div>
                    </div>
                </mat-card>

                <!-- Actions -->
                <div class="flex flex-col sm:flex-row gap-4">
                    <button
                        mat-flat-button
                        color="primary"
                        [routerLink]="['/bookings', booking.id, 'edit']"
                        class="flex-1"
                    >
                        <mat-icon>edit</mat-icon>
                        <span class="ml-2">Edit Booking</span>
                    </button>
                    <button
                        mat-stroked-button
                        *ngIf="booking.status?.slug === 'pending' || booking.status === 'pending'"
                        (click)="confirmBooking()"
                        class="flex-1"
                    >
                        <mat-icon>check_circle</mat-icon>
                        <span class="ml-2">Confirm Booking</span>
                    </button>
                    <button
                        mat-stroked-button
                        *ngIf="(booking.status?.slug === 'confirmed' || booking.status === 'confirmed') && (booking.status?.slug !== 'completed' && booking.status !== 'completed')"
                        (click)="completeBooking()"
                        class="flex-1"
                    >
                        <mat-icon>done</mat-icon>
                        <span class="ml-2">Mark as Completed</span>
                    </button>
                    <button
                        mat-stroked-button
                        color="warn"
                        *ngIf="booking.status?.slug !== 'cancelled' && booking.status !== 'cancelled' && booking.status?.slug !== 'completed' && booking.status !== 'completed'"
                        (click)="cancelBooking()"
                        class="flex-1"
                    >
                        <mat-icon>cancel</mat-icon>
                        <span class="ml-2">Cancel Booking</span>
                    </button>
                </div>
            </div>
        </div>
    `,
    styles: [`
        mat-card {
            border-radius: 12px;
            transition: all 0.3s ease;
        }

        mat-card:hover {
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
        }

        mat-chip {
            font-weight: 600;
            padding: 8px 16px;
        }
    `]
})
export class BookingDetailComponent implements OnInit {
    booking: Booking | null = null;
    loading = false;
    error: string | null = null;
    bookingId!: number;

    constructor(
        private route: ActivatedRoute,
        private router: Router,
        private bookingService: BookingService,
        private snackBar: MatSnackBar
    ) {}

    ngOnInit(): void {
        this.route.params.subscribe(params => {
            this.bookingId = +params['id'];
            if (this.bookingId) {
                this.loadBooking();
            }
        });
    }

    loadBooking(): void {
        this.loading = true;
        this.error = null;

        this.bookingService.getBooking(this.bookingId).subscribe({
            next: (response) => {
                this.booking = response.data || response;
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading booking:', error);
                this.error = error.error?.message || 'Failed to load booking details';
                this.loading = false;
                
                this.snackBar.open(this.error, 'Close', {
                    duration: 5000,
                    panelClass: ['error-snackbar']
                });
            }
        });
    }

    getStatusColorClass(status: string): string {
        const colors: { [key: string]: string } = {
            'pending': 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200',
            'confirmed': 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200',
            'completed': 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
            'cancelled': 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
            'no_show': 'bg-orange-100 text-orange-800 dark:bg-orange-900 dark:text-orange-200',
        };
        return colors[status?.toLowerCase()] || 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200';
    }

    confirmBooking(): void {
        if (!this.booking) return;
        
        this.bookingService.confirmBooking(this.booking.id).subscribe({
            next: () => {
                this.snackBar.open('Booking confirmed successfully', 'Close', {
                    duration: 3000,
                    panelClass: ['success-snackbar']
                });
                this.loadBooking();
            },
            error: (error) => {
                console.error('Error confirming booking:', error);
                this.snackBar.open(error.error?.message || 'Failed to confirm booking', 'Close', {
                    duration: 5000,
                    panelClass: ['error-snackbar']
                });
            }
        });
    }

    completeBooking(): void {
        if (!this.booking) return;
        
        this.bookingService.completeBooking(this.booking.id).subscribe({
            next: () => {
                this.snackBar.open('Booking marked as completed', 'Close', {
                    duration: 3000,
                    panelClass: ['success-snackbar']
                });
                this.loadBooking();
            },
            error: (error) => {
                console.error('Error completing booking:', error);
                this.snackBar.open(error.error?.message || 'Failed to complete booking', 'Close', {
                    duration: 5000,
                    panelClass: ['error-snackbar']
                });
            }
        });
    }

    cancelBooking(): void {
        if (!this.booking) return;
        
        if (confirm('Are you sure you want to cancel this booking?')) {
            this.bookingService.cancelBooking(this.booking.id).subscribe({
                next: () => {
                    this.snackBar.open('Booking cancelled successfully', 'Close', {
                        duration: 3000,
                        panelClass: ['success-snackbar']
                    });
                    this.loadBooking();
                },
                error: (error) => {
                    console.error('Error cancelling booking:', error);
                    this.snackBar.open(error.error?.message || 'Failed to cancel booking', 'Close', {
                        duration: 5000,
                        panelClass: ['error-snackbar']
                    });
                }
            });
        }
    }
}
