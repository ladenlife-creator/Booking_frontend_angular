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
import { AdminService } from '../../../core/services/admin.service';
import { LocationBarComponent } from '../../../../../../components/location-bar/location-bar.component';

@Component({
  selector: 'app-tenant-list',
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
  templateUrl: './tenant-list.component.html',
  styleUrls: ['./tenant-list.component.scss']
})
export class TenantListComponent implements OnInit {
  displayedColumns: string[] = [
    'name',
    'domain',
    'business_type',
    'owner',
    'email',
    'phone',
    'status',
    'subscription',
    'actions'
  ];
  dataSource: MatTableDataSource<any>;
  loading = false;

  @ViewChild(MatPaginator) paginator!: MatPaginator;
  @ViewChild(MatSort) sort!: MatSort;

  constructor(private adminService: AdminService) {
    this.dataSource = new MatTableDataSource<any>([]);
  }

  ngOnInit(): void {
    this.loadTenants();
  }

  loadTenants(): void {
    this.loading = true;
    this.adminService.getTenants().subscribe({
      next: (response) => {
        console.log('✅ Tenants API Response:', response);
        
        // Process response - can be in data array or directly
        let tenantsData = [];
        if (Array.isArray(response.data)) {
          tenantsData = response.data;
        } else if (Array.isArray(response)) {
          tenantsData = response;
        } else if (response?.data && typeof response.data === 'object') {
          // Check if data is paginated or direct array
          if (Array.isArray(response.data)) {
            tenantsData = response.data;
          } else {
            tenantsData = [response.data];
          }
        }
        
        console.log('✅ Tenants Data to display:', tenantsData);
        console.log('✅ Tenants count:', tenantsData.length);
        
        this.dataSource.data = tenantsData;
        this.dataSource.paginator = this.paginator;
        this.dataSource.sort = this.sort;
        
        this.loading = false;
      },
      error: (error) => {
        console.error('❌ Error loading tenants:', error);
        console.error('❌ Error details:', {
          status: error.status,
          statusText: error.statusText,
          message: error.message,
          error: error.error
        });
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

  getInitials(tenant: any): string {
    const name = tenant.name || '';
    const parts = name.split(' ');
    if (parts.length >= 2) {
      return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return name.charAt(0).toUpperCase() || '?';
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
    return colors[businessType] || 'default';
  }

  deleteTenant(id: number): void {
    if (confirm('Are you sure you want to delete this tenant? This action cannot be undone.')) {
      // TODO: Implement delete tenant method in AdminService
      console.warn('Delete tenant not implemented yet');
    }
  }
}
