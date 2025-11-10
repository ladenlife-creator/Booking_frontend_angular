import { Component, OnInit, ViewEncapsulation } from '@angular/core';
import { CommonModule } from '@angular/common';
import { Router, RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatTableModule } from '@angular/material/table';
import { MatPaginatorModule } from '@angular/material/paginator';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatChipsModule } from '@angular/material/chips';
import { MatMenuModule } from '@angular/material/menu';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { FormsModule } from '@angular/forms';
import { fuseAnimations } from '@fuse/animations';
import { UserManagementService } from '../../../core/services/user-management.service';

export interface User {
    id: number;
    name: string;
    identifier: string;
    identifier_type: string;
    phone?: string;
    gender?: string;
    avatar_url?: string;
    is_active: boolean;
    role_id: number;
    role?: {
        id: number;
        name: string;
        display_name?: string;
    };
    created_at: string;
    updated_at: string;
}

@Component({
    selector: 'app-user-list',
    templateUrl: './user-list.component.html',
    encapsulation: ViewEncapsulation.None,
    animations: fuseAnimations,
    standalone: true,
    imports: [
        CommonModule,
        RouterLink,
        MatButtonModule,
        MatIconModule,
        MatTableModule,
        MatPaginatorModule,
        MatFormFieldModule,
        MatInputModule,
        MatSelectModule,
        MatChipsModule,
        MatMenuModule,
        MatProgressSpinnerModule,
        FormsModule,
    ],
})
export class UserListComponent implements OnInit {
    displayedColumns: string[] = [
        'name',
        'identifier',
        'phone',
        'role',
        'status',
        'created_at',
        'actions'
    ];
    
    dataSource: User[] = [];
    loading = false;
    totalItems = 0;
    pageSize = 10;
    currentPage = 0;
    
    // Filters
    searchTerm = '';
    statusFilter = '';
    roleFilter = '';

    constructor(
        private _userService: UserManagementService,
        private _router: Router
    ) {}

    ngOnInit(): void {
        this.loadUsers();
    }

    loadUsers(): void {
        this.loading = true;
        
        const params: any = {
            page: this.currentPage + 1,
            limit: this.pageSize,
            sort: '-created_at'
        };

        if (this.searchTerm) {
            params.search = this.searchTerm;
        }

        if (this.statusFilter) {
            params.is_active = this.statusFilter === 'active';
        }

        if (this.roleFilter) {
            params.role_id = this.roleFilter;
        }

        this._userService.getUsers(params).subscribe({
            next: (response) => {
                this.dataSource = response.data || response;
                this.totalItems = response.total || 0;
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading users:', error);
                this.loading = false;
            }
        });
    }

    onSearch(): void {
        this.currentPage = 0;
        this.loadUsers();
    }

    onFilterChange(): void {
        this.currentPage = 0;
        this.loadUsers();
    }

    onPageChange(event: any): void {
        this.currentPage = event.pageIndex;
        this.pageSize = event.pageSize;
        this.loadUsers();
    }

    onEdit(user: User): void {
        this._router.navigate(['/users', user.id]);
    }

    onDelete(user: User): void {
        if (confirm(`Tem certeza que deseja excluir o usuário ${user.name}?`)) {
            this._userService.deleteUser(user.id).subscribe({
                next: () => {
                    this.loadUsers();
                },
                error: (error) => {
                    console.error('Error deleting user:', error);
                    alert('Erro ao excluir usuário');
                }
            });
        }
    }

    getStatusChipClass(isActive: boolean): string {
        return isActive ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800';
    }

    getStatusText(isActive: boolean): string {
        return isActive ? 'Ativo' : 'Inativo';
    }

    getRoleDisplayName(role: any): string {
        return role?.display_name || role?.name || 'N/A';
    }

    getRoleChipClass(roleId: number): string {
        const roleClasses: { [key: number]: string } = {
            1: 'bg-red-100 text-red-800', // Super Admin
            2: 'bg-blue-100 text-blue-800', // Customer
            3: 'bg-green-100 text-green-800', // Staff
            4: 'bg-yellow-100 text-yellow-800', // Manager
            5: 'bg-purple-100 text-purple-800', // Admin
        };
        return roleClasses[roleId] || 'bg-gray-100 text-gray-800';
    }
}