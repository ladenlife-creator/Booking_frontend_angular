import { Component } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';

@Component({
    selector: 'app-unauthorized',
    standalone: true,
    imports: [CommonModule, RouterLink, MatButtonModule, MatIconModule],
    template: `
        <div class="flex flex-col items-center justify-center min-h-screen bg-gray-50">
            <div class="text-center">
                <mat-icon class="text-6xl text-red-500 mb-4">block</mat-icon>
                <h1 class="text-4xl font-bold text-gray-900 mb-4">403</h1>
                <h2 class="text-2xl font-semibold text-gray-700 mb-4">Acesso Negado</h2>
                <p class="text-gray-600 mb-8 max-w-md">
                    Você não tem permissão para acessar esta página. 
                    Entre em contato com o administrador se acredita que isso é um erro.
                </p>
                <button 
                    mat-raised-button 
                    color="primary" 
                    routerLink="/dashboard"
                    class="mr-4">
                    <mat-icon>home</mat-icon>
                    Ir para Dashboard
                </button>
                <button 
                    mat-button 
                    (click)="goBack()"
                    class="ml-4">
                    <mat-icon>arrow_back</mat-icon>
                    Voltar
                </button>
            </div>
        </div>
    `,
})
export class UnauthorizedComponent {
    goBack(): void {
        window.history.back();
    }
}
