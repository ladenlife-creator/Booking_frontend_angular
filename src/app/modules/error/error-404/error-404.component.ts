import { Component } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule } from '@angular/router';
@Component({
    selector: 'app-error-404',
    standalone: true,
    imports: [CommonModule, RouterModule],
    template: '<div class="flex flex-col items-center justify-center h-screen"><h1 class="text-6xl font-bold mb-4">404</h1><p class="text-xl mb-8">Page not found</p><a routerLink="/dashboard" class="text-blue-600 hover:underline">Go to Dashboard</a></div>',
})
export class Error404Component {}
