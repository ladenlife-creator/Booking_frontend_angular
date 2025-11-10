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
import { MatTabsModule } from '@angular/material/tabs';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatDividerModule } from '@angular/material/divider';
import { AdminService } from '../../../core/services/admin.service';
import { catchError, of } from 'rxjs';

@Component({
    selector: 'app-tenant-detail',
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
        MatTabsModule,
        MatTooltipModule,
        MatDividerModule,
    ],
    templateUrl: './tenant-detail.component.html',
    styleUrls: ['./tenant-detail.component.scss'],
})
export class TenantDetailComponent implements OnInit {
    tenant: any = null;
    loading = false;
    error: string | null = null;

    usersDataSource: MatTableDataSource<any> = new MatTableDataSource<any>([]);
    usersDisplayedColumns: string[] = ['name', 'email', 'role', 'status', 'actions'];

    @ViewChild(MatPaginator) usersPaginator!: MatPaginator;

    constructor(
        private route: ActivatedRoute,
        private router: Router,
        private adminService: AdminService,
        private snackBar: MatSnackBar
    ) {}

    ngOnInit(): void {
        const id = this.route.snapshot.paramMap.get('id');
        if (id) {
            this.loadTenant(Number(id));
        }
    }

    loadTenant(id: number): void {
        this.loading = true;
        this.error = null;

        this.adminService.getTenant(id).pipe(
            catchError((error) => {
                console.error('Error loading tenant:', error);
                this.error = error.error?.message || 'Failed to load tenant details';
                this.loading = false;
                
                // Handle specific error codes
                if (error.status === 401 || error.status === 403) {
                    this.error = 'Access Denied. You do not have permission to view this tenant.';
                } else if (error.status === 404) {
                    this.error = 'Tenant not found.';
                }
                
                return of(null);
            })
        ).subscribe({
            next: (response) => {
                if (response) {
                    this.tenant = response.data || response;
                    
                    // Load users if available
                    if (this.tenant && (this.tenant as any).users) {
                        this.usersDataSource.data = (this.tenant as any).users || [];
                        setTimeout(() => {
                            if (this.usersPaginator) {
                                this.usersDataSource.paginator = this.usersPaginator;
                            }
                        });
                    }
                }
                this.loading = false;
            },
        });
    }

    getInitials(tenant: any): string {
        const name = tenant?.name || '';
        const parts = name.split(' ');
        if (parts.length >= 2) {
            return (parts[0][0] + parts[1][0]).toUpperCase();
        }
        return name.charAt(0).toUpperCase() || '?';
    }

    getFullName(tenant: any): string {
        return tenant?.name || 'N/A';
    }

    getStatusColor(isActive: boolean | undefined): string {
        return isActive !== false ? 'primary' : 'default';
    }

    getBusinessTypeColor(businessType: string): string {
        const colors: { [key: string]: string } = {
            salon: 'primary',
            clinic: 'accent',
            office: 'primary',
            restaurant: 'accent',
            fitness: 'primary',
            other: 'default'
        };
        return colors[businessType?.toLowerCase()] || 'default';
    }

    getIsActive(): boolean {
        return this.tenant?.is_active !== false;
    }

    getDomain(): string {
        return this.tenant?.domain || '-';
    }

    getWebsite(): string {
        return this.tenant?.website || null;
    }

    getEmail(): string {
        return this.tenant?.email || '-';
    }

    getPhone(): string {
        return this.tenant?.phone || '-';
    }

    getOwnerName(): string {
        return this.tenant?.owner?.name || this.tenant?.owner_id || '-';
    }

    getOwnerEmail(): string {
        return this.tenant?.owner?.email || '-';
    }

    getTrialEndsAt(): string | null {
        return this.tenant?.trial_ends_at || null;
    }

    getSubscriptionEndsAt(): string | null {
        return this.tenant?.subscription_ends_at || null;
    }

    getCreatedAt(): string | null {
        return this.tenant?.created_at || null;
    }

    getUpdatedAt(): string | null {
        return this.tenant?.updated_at || null;
    }

    getDescription(): string {
        return this.tenant?.description || '-';
    }

    getUsers(): any[] {
        return (this.tenant as any)?.users || [];
    }

    hasUsers(): boolean {
        return this.getUsers().length > 0;
    }

    getUsersCount(): number {
        return this.getUsers().length;
    }

    toggleTenantStatus(): void {
        if (!this.tenant) return;

        const newStatus = !this.tenant.is_active;
        this.adminService.updateTenant(this.tenant.id, {
            is_active: newStatus
        }).subscribe({
            next: (response) => {
                this.tenant.is_active = newStatus;
                this.snackBar.open(
                    `Tenant ${newStatus ? 'activated' : 'deactivated'} successfully`,
                    'Close',
                    { duration: 3000 }
                );
            },
            error: (error) => {
                console.error('Error updating tenant status:', error);
                this.snackBar.open(
                    'Failed to update tenant status',
                    'Close',
                    { duration: 3000 }
                );
            }
        });
    }

    deleteTenant(): void {
        if (!this.tenant) return;

        if (confirm('Are you sure you want to delete this tenant? This action cannot be undone.')) {
            this.adminService.deleteTenant(this.tenant.id).subscribe({
                next: () => {
                    this.snackBar.open('Tenant deleted successfully', 'Close', { duration: 3000 });
                    this.router.navigate(['/admin/tenants']);
                },
                error: (error) => {
                    console.error('Error deleting tenant:', error);
                    this.snackBar.open(
                        'Failed to delete tenant',
                        'Close',
                        { duration: 3000 }
                    );
                }
            });
        }
    }

    retry(): void {
        const id = this.route.snapshot.paramMap.get('id');
        if (id) {
            this.loadTenant(Number(id));
        }
    }
}

