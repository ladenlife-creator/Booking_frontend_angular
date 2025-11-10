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
import { MatChipsModule } from '@angular/material/chips';
import { MatMenuModule } from '@angular/material/menu';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { StaffService } from '../../../core/services/staff.service';
import { Router } from '@angular/router';

@Component({
  selector: 'app-staff-list',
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
    MatChipsModule,
    MatMenuModule,
    MatTooltipModule,
    MatProgressSpinnerModule
  ],
  template: `
    <div class="flex flex-col w-full">
      <!-- Header -->
      <div class="flex items-center justify-between p-6 border-b">
        <div>
          <h2 class="text-4xl font-bold bg-gradient-to-r from-blue-600 via-purple-600 to-pink-600 bg-clip-text text-transparent mb-2">
            Staff
          </h2>
          <p class="text-gray-600 dark:text-gray-400">Manage all your staff members</p>
        </div>
        <button
          mat-flat-button
          color="primary"
          [routerLink]="['/staff/create']"
        >
          <mat-icon>add</mat-icon>
          <span class="ml-2">New Staff</span>
        </button>
      </div>

      <!-- Content -->
      <div class="flex flex-col flex-auto p-6">
        <!-- Filters -->
        <div class="flex items-center gap-4 mb-6">
          <mat-form-field class="flex-auto">
            <mat-label>Search</mat-label>
            <input
              matInput
              (keyup)="applyFilter($event)"
              placeholder="Search staff..."
            />
            <mat-icon matPrefix>search</mat-icon>
          </mat-form-field>
        </div>

        <!-- Loading -->
        <div *ngIf="loading" class="flex items-center justify-center py-12">
          <mat-spinner diameter="40"></mat-spinner>
          <span class="ml-4 text-gray-600 dark:text-gray-400">Loading staff...</span>
        </div>

        <!-- Table -->
        <div *ngIf="!loading" class="mat-elevation-z2 rounded overflow-hidden">
          <table mat-table [dataSource]="dataSource" matSort>
            <!-- Name Column -->
            <ng-container matColumnDef="name">
              <th mat-header-cell *matHeaderCellDef mat-sort-header>
                Name
              </th>
              <td mat-cell *matCellDef="let staff">
                <div class="flex items-center gap-3">
                  <div class="w-10 h-10 bg-gradient-to-br from-blue-500 to-purple-600 text-white rounded-full flex items-center justify-center font-semibold">
                    {{ getInitials(staff) }}
                  </div>
                  <div>
                    <div class="font-medium">{{ staff.user?.name || staff.name || 'N/A' }}</div>
                    <div class="text-sm text-gray-500">{{ staff.title || 'No title' }}</div>
                  </div>
                </div>
              </td>
            </ng-container>

            <!-- Title Column -->
            <ng-container matColumnDef="title">
              <th mat-header-cell *matHeaderCellDef mat-sort-header>
                Title
              </th>
              <td mat-cell *matCellDef="let staff">
                <div class="font-medium">{{ staff.title || '-' }}</div>
                <div *ngIf="staff.bio" class="text-xs text-gray-500 truncate max-w-xs" [matTooltip]="staff.bio">
                  {{ staff.bio }}
                </div>
              </td>
            </ng-container>

            <!-- Email Column -->
            <ng-container matColumnDef="email">
              <th mat-header-cell *matHeaderCellDef mat-sort-header>
                Email
              </th>
              <td mat-cell *matCellDef="let staff">
                <div>{{ staff.user?.identifier || staff.email || 'N/A' }}</div>
                <div *ngIf="staff.user?.phone || staff.phone" class="text-xs text-gray-500">
                  {{ staff.user?.phone || staff.phone }}
                </div>
              </td>
            </ng-container>

            <!-- Employee ID Column -->
            <ng-container matColumnDef="employee_id">
              <th mat-header-cell *matHeaderCellDef mat-sort-header>
                Employee ID
              </th>
              <td mat-cell *matCellDef="let staff">
                <span class="font-mono text-sm">{{ staff.employee_id || '-' }}</span>
                <div *ngIf="staff.hire_date" class="text-xs text-gray-500">
                  Hired: {{ staff.hire_date | date:'shortDate' }}
                </div>
              </td>
            </ng-container>

            <!-- Hourly Rate Column -->
            <ng-container matColumnDef="hourly_rate">
              <th mat-header-cell *matHeaderCellDef mat-sort-header>
                Rates
              </th>
              <td mat-cell *matCellDef="let staff">
                <div *ngIf="staff.hourly_rate" class="text-sm">
                  <span class="font-medium">{{ staff.hourly_rate | currency }}</span>/hr
                </div>
                <div *ngIf="staff.commission_rate" class="text-xs text-gray-500">
                  Commission: {{ staff.commission_rate }}%
                </div>
                <div *ngIf="!staff.hourly_rate && !staff.commission_rate" class="text-sm text-gray-400">
                  -
                </div>
              </td>
            </ng-container>

            <!-- Specialties Column -->
            <ng-container matColumnDef="specialties">
              <th mat-header-cell *matHeaderCellDef>
                Specialties
              </th>
              <td mat-cell *matCellDef="let staff">
                <div *ngIf="staff.specialties && getSpecialties(staff.specialties).length > 0" class="flex flex-wrap gap-1">
                  <mat-chip *ngFor="let specialty of getSpecialties(staff.specialties).slice(0, 2)" class="text-xs">
                    {{ specialty }}
                  </mat-chip>
                  <span *ngIf="getSpecialties(staff.specialties).length > 2" class="text-xs text-gray-500">
                    +{{ getSpecialties(staff.specialties).length - 2 }} more
                  </span>
                </div>
                <div *ngIf="staff.certifications && getCertifications(staff.certifications).length > 0" class="text-xs text-gray-500 mt-1">
                  {{ getCertifications(staff.certifications).length }} certification(s)
                </div>
                <span *ngIf="(!staff.specialties || getSpecialties(staff.specialties).length === 0) && (!staff.certifications || getCertifications(staff.certifications).length === 0)" class="text-sm text-gray-400">
                  -
                </span>
              </td>
            </ng-container>

            <!-- Status Column -->
            <ng-container matColumnDef="status">
              <th mat-header-cell *matHeaderCellDef mat-sort-header>
                Status
              </th>
              <td mat-cell *matCellDef="let staff">
                <mat-chip [color]="getStatusColor(staff.is_active)">
                  {{ staff.is_active ? 'Active' : 'Inactive' }}
                </mat-chip>
                <mat-chip *ngIf="staff.is_bookable" color="accent" class="ml-2">
                  Available
                </mat-chip>
              </td>
            </ng-container>

            <!-- Services Column -->
            <ng-container matColumnDef="services">
              <th mat-header-cell *matHeaderCellDef>
                Services
              </th>
              <td mat-cell *matCellDef="let staff">
                <span *ngIf="staff.services && staff.services.length > 0" class="text-sm text-gray-600">
                  {{ staff.services.length }} service(s)
                </span>
                <span *ngIf="!staff.services || staff.services.length === 0" class="text-sm text-gray-400">
                  No services
                </span>
              </td>
            </ng-container>

            <!-- Actions Column -->
            <ng-container matColumnDef="actions">
              <th mat-header-cell *matHeaderCellDef>Actions</th>
              <td mat-cell *matCellDef="let staff" (click)="$event.stopPropagation()">
                <button
                  mat-icon-button
                  [matMenuTriggerFor]="menu"
                  matTooltip="Actions"
                >
                  <mat-icon>more_vert</mat-icon>
                </button>
                <mat-menu #menu="matMenu">
                  <button
                    mat-menu-item
                    [routerLink]="['/staff', staff.id]"
                  >
                    <mat-icon>visibility</mat-icon>
                    <span>View</span>
                  </button>
                  <button
                    mat-menu-item
                    [routerLink]="['/staff', staff.id, 'edit']"
                  >
                    <mat-icon>edit</mat-icon>
                    <span>Edit</span>
                  </button>
                  <mat-divider></mat-divider>
                  <button
                    mat-menu-item
                    (click)="deleteStaff(staff.id)"
                    class="text-red-600"
                  >
                    <mat-icon>delete</mat-icon>
                    <span>Delete</span>
                  </button>
                </mat-menu>
              </td>
            </ng-container>

            <tr mat-header-row *matHeaderRowDef="displayedColumns"></tr>
            <tr
              mat-row
              *matRowDef="let row; columns: displayedColumns"
              class="hover:bg-gray-50 cursor-pointer"
              (click)="viewStaffDetail(row.id)"
              style="cursor: pointer;"
            ></tr>
          </table>

          <mat-paginator
            [pageSizeOptions]="[10, 25, 50, 100]"
            showFirstLastButtons
          ></mat-paginator>
        </div>

        <!-- Error State -->
        <div *ngIf="errorMessage" class="text-center py-12">
          <mat-icon class="text-6xl text-red-300 mb-4">error_outline</mat-icon>
          <h3 class="text-lg font-medium text-red-600 dark:text-red-400 mb-2">{{ errorMessage }}</h3>
          <p class="text-gray-500 dark:text-gray-400 mb-4">{{ errorDetails }}</p>
          <div class="flex gap-4 justify-center">
            <button 
              mat-stroked-button 
              (click)="loadStaff()">
              <mat-icon>refresh</mat-icon>
              <span class="ml-2">Retry</span>
            </button>
          </div>
        </div>

        <!-- Empty State -->
        <div *ngIf="!loading && !errorMessage && dataSource.data.length === 0" class="text-center py-12">
          <mat-icon class="text-6xl text-gray-300 mb-4">people</mat-icon>
          <h3 class="text-lg font-medium text-gray-900 dark:text-gray-200 mb-2">No staff members found</h3>
          <p class="text-gray-500 dark:text-gray-400 mb-4">Start by creating your first staff member</p>
          <button 
            mat-raised-button 
            color="primary" 
            [routerLink]="['/staff/create']">
            <mat-icon>person_add</mat-icon>
            New Staff Member
          </button>
        </div>
      </div>
    </div>
  `,
  styleUrls: ['./staff-list.component.scss']
})
export class StaffListComponent implements OnInit {
  displayedColumns: string[] = [
    'name',
    'title',
    'email',
    'employee_id',
    'hourly_rate',
    'specialties',
    'status',
    'services',
    'actions'
  ];
  dataSource: MatTableDataSource<any>;
  loading = false;
  errorMessage: string = '';
  errorDetails: string = '';

  @ViewChild(MatPaginator) paginator!: MatPaginator;
  @ViewChild(MatSort) sort!: MatSort;

  constructor(
    private staffService: StaffService,
    private router: Router
  ) {
    this.dataSource = new MatTableDataSource<any>([]);
  }

  ngOnInit(): void {
    this.loadStaff();
  }

  loadStaff(): void {
    this.loading = true;
    this.errorMessage = '';
    this.errorDetails = '';
    
    this.staffService.getStaff().subscribe({
      next: (response) => {
        console.log('✅ Staff API Response:', response);
        // Usar a mesma lógica do booking: response.data || response
        const staffData = response.data || response;
        console.log('✅ Staff Data to display:', staffData);
        
        this.dataSource.data = staffData;
        this.dataSource.paginator = this.paginator;
        this.dataSource.sort = this.sort;
        
        this.loading = false;
      },
      error: (error) => {
        console.error('❌ Error loading staff:', error);
        console.error('❌ Error details:', {
          status: error.status,
          statusText: error.statusText,
          message: error.message,
          error: error.error,
          url: error.url
        });
        
        // Tratar erro específico de UNAUTHORIZED_ROLE
        if (error.status === 403 && error.error?.code === 'UNAUTHORIZED_ROLE') {
          this.errorMessage = 'Access Denied';
          this.errorDetails = 'Your user role does not have permission to view staff members. Required roles: Owner (2), Admin (3), Staff (4), or Super Admin (5).';
        } else if (error.status === 401) {
          this.errorMessage = 'Unauthorized';
          this.errorDetails = 'Please log in to access staff information.';
        } else {
          this.errorMessage = error.error?.message || 'Failed to load staff members';
          this.errorDetails = error.error?.code || error.message || 'An unexpected error occurred.';
        }
        
        this.loading = false;
      }
    });
  }

  applyFilter(event: Event): void {
    const filterValue = (event.target as HTMLInputElement).value;
    this.dataSource.filter = filterValue.trim().toLowerCase();

    if (this.dataSource.paginator) {
      this.dataSource.paginator.firstPage();
    }
  }

  getInitials(staff: any): string {
    const name = staff.user?.name || staff.name || '';
    const parts = name.split(' ');
    if (parts.length >= 2) {
      return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return name.charAt(0).toUpperCase() || '?';
  }

  getStatusColor(isActive: boolean): string {
    return isActive ? 'primary' : 'default';
  }

  getSpecialties(specialties: any): string[] {
    if (!specialties) return [];
    if (Array.isArray(specialties)) return specialties;
    if (typeof specialties === 'string') {
      try {
        const parsed = JSON.parse(specialties);
        return Array.isArray(parsed) ? parsed : [];
      } catch {
        return [specialties];
      }
    }
    return [];
  }

  getCertifications(certifications: any): string[] {
    if (!certifications) return [];
    if (Array.isArray(certifications)) return certifications;
    if (typeof certifications === 'string') {
      try {
        const parsed = JSON.parse(certifications);
        return Array.isArray(parsed) ? parsed : [];
      } catch {
        return [certifications];
      }
    }
    return [];
  }

  viewStaffDetail(id: number): void {
    this.router.navigate(['/staff', id]);
  }

  deleteStaff(id: number): void {
    if (confirm('Are you sure you want to delete this staff member?')) {
      this.staffService.deleteStaff(id).subscribe({
        next: () => {
          this.loadStaff();
        },
        error: (error) => {
          console.error('Error deleting staff:', error);
          alert('Failed to delete staff member');
        }
      });
    }
  }
}
