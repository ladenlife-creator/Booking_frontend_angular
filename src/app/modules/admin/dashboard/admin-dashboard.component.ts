import { Component } from '@angular/core';
import { CommonModule } from '@angular/common';
@Component({
    selector: 'app-admin-dashboard',
    standalone: true,
    imports: [CommonModule],
    template: '<div class="p-6"><h2 class="text-4xl font-bold bg-gradient-to-r from-blue-600 via-purple-600 to-pink-600 bg-clip-text text-transparent mb-4">Admin Dashboard</h2><p class="text-gray-600 dark:text-gray-400">Admin dashboard will be here.</p></div>',
})
export class AdminDashboardComponent {}
