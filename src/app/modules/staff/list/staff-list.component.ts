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
import { MatDividerModule } from '@angular/material/divider';
import { StaffService } from '../../../core/services/staff.service';
import { Router } from '@angular/router';
import { LocationBarComponent } from '../../../../../../components/location-bar/location-bar.component';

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
    MatProgressSpinnerModule,
    MatDividerModule,
    LocationBarComponent
  ],
  templateUrl: './staff-list.component.html',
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
        
        // Handle different response structures
        let staffData: any[] = [];
        
        try {
          if (Array.isArray(response)) {
            // Response is directly an array
            staffData = response;
          } else if (response?.data) {
            // Response has data property (Laravel Collection or array)
            if (Array.isArray(response.data)) {
              staffData = response.data;
            } else if (response.data && typeof response.data === 'object') {
              // Laravel Collection - convert to array
              staffData = Object.values(response.data);
            } else if (response.data?.data && Array.isArray(response.data.data)) {
              // Nested data structure
              staffData = response.data.data;
            }
          }
          
          console.log('✅ Staff Data to display:', staffData);
          
          // Ensure we have an array
          if (!Array.isArray(staffData)) {
            console.warn('⚠️ Staff data is not an array, defaulting to empty array. Response:', response);
            staffData = [];
          }
        } catch (e) {
          console.error('❌ Error parsing staff data:', e);
          staffData = [];
        }
        
        this.dataSource.data = staffData;
        
        // Set paginator and sort after view init
        setTimeout(() => {
          if (this.paginator) {
            this.dataSource.paginator = this.paginator;
          }
          if (this.sort) {
            this.dataSource.sort = this.sort;
          }
        });
        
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
          // Don't redirect here to avoid infinite loop
        } else if (error.status === 401) {
          this.errorMessage = 'Unauthorized';
          this.errorDetails = 'Please log in to access staff information.';
        } else {
          this.errorMessage = error.error?.message || 'Failed to load staff members';
          this.errorDetails = error.error?.code || error.message || 'An unexpected error occurred.';
        }
        
        // Always set loading to false, even on error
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
