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
import { MatSelectModule } from '@angular/material/select';
import { MatChipsModule } from '@angular/material/chips';
import { MatMenuModule } from '@angular/material/menu';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatDividerModule } from '@angular/material/divider';
import { FormsModule } from '@angular/forms';
import { ServiceService } from '../../../core/services/service.service';
import { Service } from '../../../core/models';

@Component({
    selector: 'app-service-list',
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
        MatSelectModule,
        MatChipsModule,
        MatMenuModule,
        MatTooltipModule,
        MatDividerModule,
        FormsModule,
    ],
    templateUrl: './service-list.component.html',
    styleUrls: ['./service-list.component.scss'],
})
export class ServiceListComponent implements OnInit {
    displayedColumns: string[] = [
        'name',
        'category',
        'duration',
        'price',
        'status',
        'actions',
    ];
    dataSource: MatTableDataSource<Service>;
    loading = false;
    selectedStatus: string = '';

    @ViewChild(MatPaginator) paginator!: MatPaginator;
    @ViewChild(MatSort) sort!: MatSort;

    constructor(private serviceService: ServiceService) {
        this.dataSource = new MatTableDataSource<Service>([]);
    }

    ngOnInit(): void {
        this.loadServices();
    }

    loadServices(): void {
        this.loading = true;
        this.serviceService.getServices().subscribe({
            next: (response) => {
                this.dataSource.data = response.data || response;
                this.dataSource.paginator = this.paginator;
                this.dataSource.sort = this.sort;
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading services:', error);
                this.loading = false;
            },
        });
    }

    applyFilter(event: Event): void {
        const filterValue = (event.target as HTMLInputElement).value;
        this.updateFilters(filterValue.trim().toLowerCase(), this.selectedStatus);
    }

    onStatusChange(status: string): void {
        this.selectedStatus = status;
        const currentFilter = this.dataSource.filter || '';
        this.updateFilters(currentFilter, status);
    }

    private updateFilters(searchFilter: string, statusFilter: string): void {
        this.dataSource.filterPredicate = (data: Service, filter: string) => {
            // Search filter
            const searchMatch = !searchFilter || 
                data.name?.toLowerCase().includes(searchFilter) ||
                data.category?.name?.toLowerCase().includes(searchFilter) ||
                data.description?.toLowerCase().includes(searchFilter);
            
            // Status filter
            const statusMatch = !statusFilter || 
                (statusFilter === 'active' && data.is_active) ||
                (statusFilter === 'inactive' && !data.is_active);
            
            return searchMatch && statusMatch;
        };
        
        // Trigger filter update
        this.dataSource.filter = searchFilter || ' ';
        
        if (this.dataSource.paginator) {
            this.dataSource.paginator.firstPage();
        }
    }

    getStatusColor(isActive: boolean): string {
        return isActive ? 'primary' : 'default';
    }

    getStatusText(isActive: boolean): string {
        return isActive ? 'Active' : 'Inactive';
    }

    formatDuration(duration: number): string {
        const hours = Math.floor(duration / 60);
        const minutes = duration % 60;
        
        if (hours > 0) {
            return minutes > 0 ? `${hours}h ${minutes}m` : `${hours}h`;
        }
        return `${minutes}m`;
    }

    toggleServiceStatus(id: number, isActive: boolean): void {
        const action = isActive ? 'deactivate' : 'activate';
        if (confirm(`Are you sure you want to ${action} this service?`)) {
            this.serviceService.updateService(id, { is_active: !isActive }).subscribe({
                next: () => {
                    this.loadServices();
                },
                error: (error) => {
                    console.error(`Error ${action}ing service:`, error);
                },
            });
        }
    }

    deleteService(id: number): void {
        if (confirm('Are you sure you want to delete this service?')) {
            this.serviceService.deleteService(id).subscribe({
                next: () => {
                    this.loadServices();
                },
                error: (error) => {
                    console.error('Error deleting service:', error);
                },
            });
        }
    }
}
