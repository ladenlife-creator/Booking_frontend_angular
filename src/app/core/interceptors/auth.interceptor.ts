import { HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { AuthService } from '../services/auth.service';

export const authInterceptor: HttpInterceptorFn = (req, next) => {
    const authService = inject(AuthService);
    const token = authService.getToken();
    const tenant = authService.getCurrentTenant();

    if (token) {
        req = req.clone({
            setHeaders: {
                Authorization: `Bearer ${token}`,
            },
        });
    }

    if (tenant) {
        req = req.clone({
            setHeaders: {
                'X-Tenant-ID': tenant.id.toString(),
            },
        });
    }

    return next(req);
};
