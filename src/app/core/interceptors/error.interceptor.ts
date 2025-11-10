import { HttpInterceptorFn, HttpErrorResponse } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { AuthService } from '../services/auth.service';

export const errorInterceptor: HttpInterceptorFn = (req, next) => {
    const router = inject(Router);
    const authService = inject(AuthService);

    return next(req).pipe(
        catchError((error: HttpErrorResponse) => {
            if (error.status === 401) {
                // Unauthorized - redirect to login
                authService.logout();
                router.navigate(['/sign-in']);
            } else if (error.status === 403) {
                // Forbidden - show error or redirect
                console.error('Access forbidden:', error.error);
            } else if (error.status === 404) {
                // Not found
                console.error('Resource not found:', error.error);
            } else if (error.status === 422) {
                // Validation error
                console.error('Validation error:', error.error);
            } else if (error.status >= 500) {
                // Server error
                console.error('Server error:', error.error);
            }

            return throwError(() => error);
        })
    );
};
